<?php

namespace App\CalibrationSessions;

use App\Authorization\ApplicationCapability;
use App\Models\Calibration;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Gate;

/**
 * Coordinates ordinary internal calibration edits behind one outer transaction.
 * Structural, document, and lifecycle operations intentionally remain outside it.
 */
class SaveCalibrationSessionChanges
{
    public function __construct(
        private CalibrationSessionConnection $sessionConnection,
        private RecordCalibrationEnvironmentMeasurement $environment,
        private RecordCalibrationActivity $activities,
        private RecordCalibrationStandardUsage $standards,
        private RecordCalibrationSessionFields $fields,
        private RecordCalibrationTestResult $results,
    ) {}

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function save(
        int $calibrationId,
        array $changes,
        string $baselineToken,
        Connection $connection,
    ): array {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $connection = $this->sessionConnection->resolve($connection);
        $baseline = $this->decodeBaseline($baselineToken);

        if ($calibrationId < 1 || $baseline === null) {
            throw SaveCalibrationSessionChangesException::invalidBaseline();
        }

        return $connection->transaction(function () use ($connection, $calibrationId, $changes, $baseline): array {
            $session = $connection->table('calibration')
                ->where('calibration_id', $calibrationId)
                ->lockForUpdate()
                ->first();

            if ($session === null
                || (string) $session->calibration_method !== Calibration::METHOD_INTERNAL
                || (string) $session->session_status !== Calibration::STATUS_IN_PROGRESS
            ) {
                throw SaveCalibrationSessionChangesException::invalidSession();
            }

            $this->assertBaselineWithinTransaction($connection, $calibrationId, $baseline);

            $this->persist($connection, $calibrationId, $changes);

            return $this->capturePersistedState($connection, $calibrationId);
        });
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function encodeBaseline(array $state): string
    {
        $payload = base64_encode(json_encode(self::normalizeState($state), JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $payload, $this->signingKey());

        return $payload.'.'.$signature;
    }

    /**
     * @return array<string, mixed>
     */
    public function persistedState(int $calibrationId, Connection $connection): array
    {
        return $this->capturePersistedState(
            $this->sessionConnection->resolve($connection),
            $calibrationId,
        );
    }

    public function assertCurrentBaseline(
        int $calibrationId,
        string $baselineToken,
        Connection $connection,
    ): void {
        $connection = $this->sessionConnection->resolve($connection);
        $baseline = $this->decodeBaseline($baselineToken);

        if ($calibrationId < 1 || $baseline === null) {
            throw SaveCalibrationSessionChangesException::invalidBaseline();
        }

        $connection->transaction(function () use ($connection, $calibrationId, $baseline): void {
            $session = $connection->table('calibration')
                ->where('calibration_id', $calibrationId)
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw SaveCalibrationSessionChangesException::staleBaseline();
            }

            $this->assertBaselineWithinTransaction($connection, $calibrationId, $baseline);
        });
    }

    /**
     * Verify a baseline after the caller has acquired its authoritative session lock.
     * The method deliberately does not open a transaction or acquire a second lock.
     *
     * @param  array<string, mixed>  $baseline
     */
    public function assertBaselineWithinTransaction(Connection $connection, int $calibrationId, array $baseline): void
    {
        if (! hash_equals(
            $this->fingerprint($baseline),
            $this->fingerprint($this->capturePersistedState($connection, $calibrationId)),
        )) {
            throw SaveCalibrationSessionChangesException::staleBaseline();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function decodeBaseline(string $token): ?array
    {
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');

        if ($payload === '' || $signature === '' || ! hash_equals(
            hash_hmac('sha256', $payload, $this->signingKey()),
            $signature,
        )) {
            return null;
        }

        $decoded = json_decode((string) base64_decode($payload, true), true);

        return is_array($decoded) ? self::normalizeState($decoded) : null;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function normalizeState(array $state): array
    {
        $environment = [];
        foreach ((array) ($state['environment'] ?? []) as $key => $value) {
            $environment[(string) ((int) $key)] = self::nullableString($value);
        }
        ksort($environment, SORT_NATURAL);

        $activities = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) ($state['activities'] ?? []),
        )));
        sort($activities);

        $standards = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) ($state['standards'] ?? []),
        ));

        $results = [];
        foreach ((array) ($state['results'] ?? []) as $key => $value) {
            $results[(string) $key] = self::nullableString($value);
        }
        ksort($results, SORT_STRING);

        return [
            'calibration_date' => self::nullableString($state['calibration_date'] ?? null),
            'calibration_due' => self::nullableString($state['calibration_due'] ?? null),
            'resume' => self::nullableString($state['resume'] ?? null),
            'environment' => $environment,
            'activities' => $activities,
            'standards' => $standards,
            'results' => $results,
        ];
    }

    /**
     * Compare editable pending values with an authoritative saved state.
     * Empty cells that have never been persisted are intentionally omitted.
     *
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $baseline
     */
    public static function hasStateChanges(array $pending, array $baseline): bool
    {
        $pending = self::normalizeState($pending);
        $baseline = self::normalizeState($baseline);
        $pending['environment'] = array_filter(
            $pending['environment'],
            static fn (mixed $value, string $key): bool => $value !== null
                || array_key_exists($key, $baseline['environment']),
            ARRAY_FILTER_USE_BOTH,
        );
        $pending['results'] = array_filter(
            $pending['results'],
            static fn (mixed $value, string $key): bool => $value !== null
                || array_key_exists($key, $baseline['results']),
            ARRAY_FILTER_USE_BOTH,
        );

        return $pending !== $baseline;
    }

    /**
     * Determine whether a session has saved ordinary calibration progress.
     *
     * Initial standard assignments are deliberately excluded: they are
     * session setup, not evidence that the engineer has started recording.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasPersistedProgress(array $state): bool
    {
        $state = self::normalizeState($state);

        return $state['calibration_date'] !== null
            || $state['calibration_due'] !== null
            || $state['resume'] !== null
            || $state['environment'] !== []
            || $state['activities'] !== []
            || $state['results'] !== [];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function persist(Connection $connection, int $calibrationId, array $changes): void
    {
        if (($changes['dates_changed'] ?? false) === true) {
            $this->fields->dates(
                $calibrationId,
                (string) ($changes['calibration_date'] ?? ''),
                (string) ($changes['calibration_due'] ?? ''),
                $connection,
            );
        }

        if (($changes['resume_changed'] ?? false) === true) {
            $this->fields->resume(
                $calibrationId,
                self::nullableString($changes['resume'] ?? null),
                $connection,
            );
        }

        foreach ((array) ($changes['environment'] ?? []) as $parameterId => $value) {
            $this->environment->record(
                $calibrationId,
                (int) $parameterId,
                self::nullableString($value),
                $connection,
            );
        }

        if (($changes['activities_changed'] ?? false) === true) {
            $this->activities->sync(
                $calibrationId,
                array_values(array_map('intval', (array) ($changes['activities'] ?? []))),
                $connection,
            );
        }

        if (($changes['standards_changed'] ?? false) === true) {
            $this->standards->sync(
                $calibrationId,
                array_values(array_map('intval', (array) ($changes['standards'] ?? []))),
                $connection,
            );
        }

        foreach ((array) ($changes['results'] ?? []) as $result) {
            if (! is_array($result)) {
                continue;
            }

            try {
                $this->results->record(
                    $calibrationId,
                    (int) ($result['scope_id'] ?? 0),
                    (int) ($result['test_point_id'] ?? 0),
                    (string) ($result['column_key'] ?? ''),
                    self::nullableString($result['value'] ?? null),
                    $connection,
                );
            } catch (RecordCalibrationTestResultException $exception) {
                $resultKey = 's'.((int) ($result['scope_id'] ?? 0))
                    .'p'.((int) ($result['test_point_id'] ?? 0))
                    .'c'.((string) ($result['column_key'] ?? ''));

                throw SaveCalibrationSessionChangesException::invalidResultMutation(
                    $resultKey,
                    $exception->getMessage(),
                );
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function capturePersistedState(Connection $connection, int $calibrationId): array
    {
        $calibration = $connection->table('calibration')
            ->where('calibration_id', $calibrationId)
            ->first();

        $environment = [];
        if ($connection->getSchemaBuilder()->hasTable('calibration_environment_value')) {
            foreach ($connection->table('calibration_environment_value')
                ->where('calibration_id', $calibrationId)
                ->orderBy('parameter_id')
                ->get() as $value) {
                $environment[(string) $value->parameter_id] = $value->numeric_value ?? $value->text_value;
            }
        }

        $activities = [];
        if ($connection->getSchemaBuilder()->hasTable('calibration_activity')) {
            $activities = $connection->table('calibration_activity')
                ->where('calibration_id', $calibrationId)
                ->whereNotNull('activity_id')
                ->orderBy('activity_order')
                ->orderBy('calibration_activity_id')
                ->pluck('activity_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        }

        $standards = [];
        if ($connection->getSchemaBuilder()->hasTable('calibration_standard_usage')) {
            $standards = $connection->table('calibration_standard_usage')
                ->where('calibration_id', $calibrationId)
                ->whereNotNull('standard_id')
                ->orderBy('usage_order')
                ->orderBy('calibration_standard_usage_id')
                ->pluck('standard_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        }

        $results = [];
        if ($connection->getSchemaBuilder()->hasTable('calibration_result_value')) {
            $rows = $connection->table('calibration_result_value as value')
                ->join('calibration_test_result as result', 'result.calibration_test_result_id', '=', 'value.calibration_test_result_id')
                ->join('calibration_scope as scope', 'scope.calibration_scope_id', '=', 'result.calibration_scope_id')
                ->where('scope.calibration_id', $calibrationId)
                ->orderBy('scope.calibration_scope_id')
                ->orderBy('result.test_point_id')
                ->orderBy('value.column_key')
                ->get([
                    'scope.calibration_scope_id as scope_id',
                    'result.test_point_id',
                    'value.column_key',
                    'value.value_source',
                    'value.numeric_value',
                    'value.text_value',
                    'scope.test_table_snapshot',
                ]);

            foreach ($rows as $row) {
                $snapshot = json_decode((string) $row->test_table_snapshot, true);
                $column = is_array($snapshot)
                    ? CalibrationSessionResultEditability::column($snapshot, (string) $row->column_key)
                    : null;

                if (! is_array($column) || ! CalibrationSessionResultEditability::isEditable([
                    ...$column,
                    'value_source' => $row->value_source,
                ])) {
                    continue;
                }

                $key = 's'.((int) $row->scope_id).'p'.((int) $row->test_point_id).'c'.((string) $row->column_key);
                $results[$key] = $row->numeric_value ?? $row->text_value;
            }
        }

        return self::normalizeState([
            'calibration_date' => $calibration?->calibration_date,
            'calibration_due' => $calibration?->calibration_due,
            'resume' => $calibration?->resume,
            'environment' => $environment,
            'activities' => $activities,
            'standards' => $standards,
            'results' => $results,
        ]);
    }

    /** @param array<string, mixed> $state */
    private function fingerprint(array $state): string
    {
        return hash('sha256', json_encode(self::normalizeState($state), JSON_THROW_ON_ERROR));
    }

    private function signingKey(): string
    {
        return (string) config('app.key');
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return $value === '' ? null : $value;
    }
}
