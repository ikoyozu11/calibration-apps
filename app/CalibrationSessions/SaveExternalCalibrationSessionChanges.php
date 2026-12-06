<?php

namespace App\CalibrationSessions;

use App\Authorization\ApplicationCapability;
use App\Models\Calibration;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class SaveExternalCalibrationSessionChanges
{
    public function __construct(
        private CalibrationSessionConnection $sessionConnection,
        private StoreExternalCalibrationDocument $documents,
    ) {}

    /**
     * @param  array{filename: string, contents: string, user_id: int}|null  $document
     * @return array{document_saved: bool}
     */
    public function save(
        int $calibrationId,
        string $calibrationDate,
        string $calibrationDue,
        ?string $vendorName,
        ?string $resume,
        ?array $document,
        Connection $connection,
    ): array {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $connection = $this->sessionConnection->resolve($connection);
        $calibrationDate = $this->nullableDate($calibrationDate);
        $calibrationDue = $this->nullableDate($calibrationDue);

        if (($calibrationDate === null) !== ($calibrationDue === null)) {
            throw SaveExternalCalibrationSessionChangesException::invalidDates();
        }

        if ($calibrationDate !== null && $calibrationDue < $calibrationDate) {
            throw SaveExternalCalibrationSessionChangesException::dueBeforeDate();
        }

        $vendorName = $this->nullableVendor($vendorName);
        $resume = $this->nullableResume($resume);
        $storedPath = null;

        try {
            $connection->transaction(function () use (
                $connection,
                $calibrationId,
                $calibrationDate,
                $calibrationDue,
                $vendorName,
                $resume,
                $document,
                &$storedPath,
            ): void {
                $session = $connection->table('calibration')
                    ->where('calibration_id', $calibrationId)
                    ->lockForUpdate()
                    ->first();

                if ($session === null) {
                    throw SaveExternalCalibrationSessionChangesException::missingCalibration();
                }

                if ((string) $session->calibration_method !== Calibration::METHOD_EXTERNAL) {
                    throw SaveExternalCalibrationSessionChangesException::invalidMethod();
                }

                if ((string) $session->session_status !== Calibration::STATUS_IN_PROGRESS) {
                    throw SaveExternalCalibrationSessionChangesException::invalidSessionStatus();
                }

                $updated = $connection->table('calibration')
                    ->where('calibration_id', $calibrationId)
                    ->where('calibration_method', Calibration::METHOD_EXTERNAL)
                    ->where('session_status', Calibration::STATUS_IN_PROGRESS)
                    ->update([
                        'calibration_date' => $calibrationDate,
                        'calibration_due' => $calibrationDue,
                        'external_vendor_name' => $vendorName,
                        'resume' => $resume,
                    ]);

                if ($updated !== 1) {
                    throw SaveExternalCalibrationSessionChangesException::invalidSessionStatus();
                }

                if ($document !== null) {
                    $storedPath = $this->documents->storeWithinTransaction(
                        $calibrationId,
                        $document['filename'],
                        $document['contents'],
                        $document['user_id'],
                        $connection,
                    );
                }
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                $this->documents->removeStoredFile($storedPath);
            }

            throw $exception;
        }

        return ['document_saved' => $document !== null];
    }

    /**
     * @return array{calibration_date: ?string, calibration_due: ?string, vendor: ?string, resume: ?string, document_id: ?int, document_sha256: ?string, pending_document: bool}
     */
    public function persistedState(int $calibrationId, Connection $connection): array
    {
        $connection = $this->sessionConnection->resolve($connection);
        $calibration = $connection->table('calibration')
            ->where('calibration_id', $calibrationId)
            ->first();
        $document = null;
        if ($connection->getSchemaBuilder()->hasTable('calibration_external_document')) {
            $document = $connection->table('calibration_external_document')
                ->where('calibration_id', $calibrationId)
                ->where('is_active', true)
                ->whereNull('superseded_at')
                ->when($connection->getSchemaBuilder()->hasColumn('calibration_external_document', 'removed_at'), function ($query): void {
                    $query->whereNull('removed_at');
                })
                ->first(['document_id', 'sha256']);
        }

        return self::normalizeState([
            'calibration_date' => $calibration?->calibration_date,
            'calibration_due' => $calibration?->calibration_due,
            'vendor' => $calibration?->external_vendor_name,
            'resume' => $calibration?->resume,
            'document_id' => $document?->document_id,
            'document_sha256' => $document?->sha256,
            'pending_document' => false,
        ]);
    }

    /** @param array<string, mixed> $state */
    public function encodeBaseline(array $state): string
    {
        $payload = base64_encode(json_encode(self::normalizeState($state), JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $payload, (string) config('app.key'));

        return $payload.'.'.$signature;
    }

    /** @return array<string, mixed>|null */
    public function decodeBaseline(string $token): ?array
    {
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');

        if ($payload === '' || $signature === '' || ! hash_equals(
            hash_hmac('sha256', $payload, (string) config('app.key')),
            $signature,
        )) {
            return null;
        }

        $decoded = json_decode((string) base64_decode($payload, true), true);

        return is_array($decoded) ? self::normalizeState($decoded) : null;
    }

    /** @param array<string, mixed> $state */
    public static function normalizeState(array $state): array
    {
        return [
            'calibration_date' => self::nullableString($state['calibration_date'] ?? null),
            'calibration_due' => self::nullableString($state['calibration_due'] ?? null),
            'vendor' => self::nullableString($state['vendor'] ?? null),
            'resume' => self::nullableString($state['resume'] ?? null),
            'document_id' => isset($state['document_id']) ? (int) $state['document_id'] : null,
            'document_sha256' => self::nullableString($state['document_sha256'] ?? null),
            'pending_document' => (bool) ($state['pending_document'] ?? false),
        ];
    }

    private function nullableDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            || ! $date instanceof DateTimeImmutable
            || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
            || $date->format('Y-m-d') !== $value) {
            throw SaveExternalCalibrationSessionChangesException::invalidDates();
        }

        return $value;
    }

    private function nullableVendor(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > 255) {
            throw SaveExternalCalibrationSessionChangesException::vendorTooLong();
        }

        return $value;
    }

    private function nullableResume(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > 5000) {
            throw SaveExternalCalibrationSessionChangesException::resumeTooLong();
        }

        return $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
