<?php

namespace App\Management;

use Illuminate\Database\Connection;

final class InstrumentIdentityImporter
{
    private const EXPECTED_RECORD_COUNT = 358;

    private const EXPECTED_ACTIVE_COUNT = 282;

    private const EXPECTED_INACTIVE_COUNT = 76;

    /**
     * @param  (\Closure(int): void)|null  $afterInstrumentInsert
     * @param  (\Closure(): void)|null  $beforeReconciliation
     * @return array{dry_run: bool, locations: int, detail_locations: int, instruments: int, instrument_types: int, active: int, inactive: int, writes: int}
     */
    public function run(
        string $sourcePath,
        string $mappingPath,
        string $expectedSourceSha256,
        string $expectedMappingSha256,
        Connection $connection,
        bool $apply = false,
        ?\Closure $afterInstrumentInsert = null,
        ?\Closure $beforeReconciliation = null,
    ): array {
        $plan = $this->buildPlan($sourcePath, $mappingPath, $expectedSourceSha256, $expectedMappingSha256);
        $this->assertConnectionAllowed($connection);
        $this->assertSchemaReady($connection);
        $this->assertRuntimePrivileges($connection);

        if (! $apply) {
            $this->assertTargetEmpty($connection);

            return $this->report($plan, true, 0);
        }

        $protectedCounts = $this->protectedCounts($connection);

        return $connection->transaction(function () use (
            $sourcePath,
            $mappingPath,
            $expectedSourceSha256,
            $expectedMappingSha256,
            $connection,
            $afterInstrumentInsert,
            $beforeReconciliation,
            $protectedCounts,
        ): array {
            $this->lockImport($connection);
            $plan = $this->buildPlan($sourcePath, $mappingPath, $expectedSourceSha256, $expectedMappingSha256);
            $this->assertTargetEmpty($connection);

            $locationIds = $this->insertLocations($connection, $plan['locations']);
            $detailLocationIds = $this->insertDetailLocations($connection, $plan['detail_locations'], $locationIds);
            $sourceIds = $this->insertIdentityRecords(
                $connection,
                $plan['records'],
                $locationIds,
                $detailLocationIds,
                $afterInstrumentInsert,
            );

            if ($beforeReconciliation !== null) {
                $beforeReconciliation();
            }

            $this->assertReconciled($connection, $plan, $sourceIds, $protectedCounts);

            return $this->report($plan, false, self::EXPECTED_RECORD_COUNT * 2 + count($locationIds) + count($detailLocationIds));
        });
    }

    /**
     * @return array{
     *     records: list<array<string, mixed>>,
     *     locations: list<array{code: string, name: string}>,
     *     detail_locations: list<array{parent_code: string, code: string, name: string}>
     * }
     */
    private function buildPlan(
        string $sourcePath,
        string $mappingPath,
        string $expectedSourceSha256,
        string $expectedMappingSha256,
    ): array {
        $source = $this->readJson($sourcePath, $expectedSourceSha256, 'source');
        $mapping = $this->readJson($mappingPath, $expectedMappingSha256, 'mapping');
        $records = $this->validateSource($source);
        $locations = $this->validateMapping($mapping);
        $detailLocations = $this->validateDetailMapping($mapping, $locations);

        $locationByName = [];
        foreach ($locations as $location) {
            $locationByName[$location['name']] = $location;
        }
        $detailByKey = [];
        foreach ($detailLocations as $detailLocation) {
            $detailByKey[$detailLocation['parent_code'].'|'.$detailLocation['name']] = $detailLocation;
        }

        foreach ($records as $record) {
            $location = $locationByName[$record['location']] ?? null;
            $detail = $detailByKey[($location['code'] ?? '').'|'.$record['detail_location']] ?? null;

            if ($location === null || $detail === null) {
                throw new InstrumentIdentityImportException(
                    "No unambiguous Location mapping exists for source row {$record['source_row']}.",
                );
            }
        }

        return [
            'records' => $records,
            'locations' => $locations,
            'detail_locations' => $detailLocations,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path, string $expectedSha256, string $label): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InstrumentIdentityImportException("The {$label} artifact is missing or unreadable.");
        }

        $actualSha256 = hash_file('sha256', $path);
        if (! is_string($actualSha256) || ! hash_equals(strtolower($expectedSha256), strtolower($actualSha256))) {
            throw new InstrumentIdentityImportException("The {$label} artifact checksum does not match the expected value.");
        }

        $contents = file_get_contents($path);
        if ($contents === false || ! mb_check_encoding($contents, 'UTF-8')) {
            throw new InstrumentIdentityImportException("The {$label} artifact is not valid UTF-8.");
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InstrumentIdentityImportException("The {$label} artifact is not valid JSON.", previous: $exception);
        }

        if (! is_array($decoded)) {
            throw new InstrumentIdentityImportException("The {$label} artifact must contain a JSON object.");
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return list<array<string, mixed>>
     */
    private function validateSource(array $source): array
    {
        $records = $source['records'] ?? null;
        if (! is_array($records) || count($records) !== self::EXPECTED_RECORD_COUNT || ($source['record_count'] ?? null) !== self::EXPECTED_RECORD_COUNT) {
            throw new InstrumentIdentityImportException('The source artifact must contain exactly 358 records.');
        }

        if (($source['scope'] ?? null) !== 'instrument_identity_only') {
            throw new InstrumentIdentityImportException('The source artifact scope is not instrument_identity_only.');
        }

        $required = [
            'source_no',
            'source_row',
            'instrument_name',
            'brand',
            'type',
            'model',
            'serial_number',
            'asset_number',
            'location',
            'detail_location',
            'instrument_status',
            'remark',
        ];
        $sourceNumbers = [];
        $sourceRows = [];
        $active = 0;
        $inactive = 0;

        foreach ($records as $record) {
            if (! is_array($record) || array_diff($required, array_keys($record)) !== [] || array_diff(array_keys($record), $required) !== []) {
                throw new InstrumentIdentityImportException('Every source record must use the approved identity field set.');
            }

            foreach (['source_no', 'source_row'] as $provenance) {
                if (! is_int($record[$provenance])) {
                    throw new InstrumentIdentityImportException("Source {$provenance} values must remain integer provenance references.");
                }
            }
            $sourceNumbers[] = $record['source_no'];
            $sourceRows[] = $record['source_row'];

            foreach (['instrument_name' => 150, 'type' => 150, 'brand' => 255, 'model' => 255, 'serial_number' => 255, 'asset_number' => 50] as $field => $maxLength) {
                if ($record[$field] !== null && (! is_string($record[$field]) || mb_strlen($record[$field]) > $maxLength)) {
                    throw new InstrumentIdentityImportException("Source field {$field} exceeds its database length limit.");
                }
            }

            foreach (['instrument_name', 'type', 'brand', 'model', 'location', 'detail_location', 'instrument_status'] as $field) {
                if (! is_string($record[$field]) || $record[$field] === '') {
                    throw new InstrumentIdentityImportException("Source field {$field} is required.");
                }
            }

            foreach (['serial_number', 'asset_number', 'remark'] as $field) {
                if ($record[$field] !== null && ! is_string($record[$field])) {
                    throw new InstrumentIdentityImportException("Source field {$field} must be a string or null.");
                }
            }

            if ($record['instrument_status'] === 'Active') {
                $active++;
            } elseif ($record['instrument_status'] === 'Inactive') {
                $inactive++;
            } else {
                throw new InstrumentIdentityImportException('Instrument Status must be Active or Inactive.');
            }
        }

        if (count($sourceNumbers) !== count(array_unique($sourceNumbers))
            || count($sourceRows) !== count(array_unique($sourceRows))) {
            throw new InstrumentIdentityImportException('Source provenance references must be unique.');
        }

        if ($active !== self::EXPECTED_ACTIVE_COUNT || $inactive !== self::EXPECTED_INACTIVE_COUNT) {
            throw new InstrumentIdentityImportException('The source Active/Inactive distribution is not 282/76.');
        }

        return array_values($records);
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @return list<array{code: string, name: string}>
     */
    private function validateMapping(array $mapping): array
    {
        $locations = $mapping['locations'] ?? null;
        if (! is_array($locations) || count($locations) !== 10 || ($mapping['location_count'] ?? null) !== 10) {
            throw new InstrumentIdentityImportException('The mapping artifact must contain exactly 10 Locations.');
        }

        $codes = [];
        $names = [];
        $result = [];
        foreach ($locations as $location) {
            if (! is_array($location) || ! is_string($location['code'] ?? null) || ! is_string($location['name'] ?? null)
                || mb_strlen($location['code']) > 50 || mb_strlen($location['name']) > 100) {
                throw new InstrumentIdentityImportException('Every Location mapping must satisfy the schema limits.');
            }
            $codes[] = $location['code'];
            $names[] = $location['name'];
            $result[] = ['code' => $location['code'], 'name' => $location['name']];
        }

        if (count($codes) !== count(array_unique($codes)) || count($names) !== count(array_unique($names))) {
            throw new InstrumentIdentityImportException('Location codes and names must be unique.');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $mapping
     * @param  list<array{code: string, name: string}>  $locations
     * @return list<array{parent_code: string, code: string, name: string}>
     */
    private function validateDetailMapping(array $mapping, array $locations): array
    {
        $details = $mapping['detail_locations'] ?? null;
        if (! is_array($details) || count($details) !== 97 || ($mapping['detail_location_count'] ?? null) !== 97) {
            throw new InstrumentIdentityImportException('The mapping artifact must contain exactly 97 Detail Locations.');
        }

        $locationCodes = array_column($locations, 'code');
        $keys = [];
        $result = [];
        foreach ($details as $detail) {
            if (! is_array($detail)
                || ! is_string($detail['parent_code'] ?? null)
                || ! is_string($detail['code'] ?? null)
                || ! is_string($detail['name'] ?? null)
                || ! in_array($detail['parent_code'], $locationCodes, true)
                || mb_strlen($detail['code']) > 50
                || mb_strlen($detail['name']) > 100) {
                throw new InstrumentIdentityImportException('Every Detail Location mapping must have a valid parent and schema-safe values.');
            }
            $key = $detail['parent_code'].'|'.$detail['code'];
            $keys[] = $key;
            $result[] = [
                'parent_code' => $detail['parent_code'],
                'code' => $detail['code'],
                'name' => $detail['name'],
            ];
        }

        if (count($keys) !== count(array_unique($keys))) {
            throw new InstrumentIdentityImportException('Detail Location codes must be unique within each parent Location.');
        }

        return $result;
    }

    private function assertConnectionAllowed(Connection $connection): void
    {
        $isTestingSqlite = app()->environment('testing')
            && $connection->getDriverName() === 'sqlite'
            && $connection->getDatabaseName() === ':memory:';

        if ($isTestingSqlite) {
            return;
        }

        if ($connection->getDriverName() !== 'pgsql' || $connection->getName() !== 'pgsql_deployment') {
            throw new InstrumentIdentityImportException('Instrument identity import requires the guarded pgsql_deployment connection.');
        }
    }

    private function assertSchemaReady(Connection $connection): void
    {
        foreach (['location', 'detail_location', 'instrument', 'instrument_type'] as $table) {
            if (! $connection->getSchemaBuilder()->hasTable($table)) {
                throw new InstrumentIdentityImportException("Required import table [{$table}] is missing.");
            }
        }

        $requiredColumns = [
            'location' => ['location_code', 'location_name'],
            'detail_location' => ['location_id', 'detail_location_code', 'detail_location_name'],
            'instrument' => ['instrument_name', 'detail_location_id', 'serial_number', 'is_active'],
            'instrument_type' => ['instrument_id', 'type_name', 'asset_number', 'brand', 'model'],
        ];
        foreach ($requiredColumns as $table => $columns) {
            foreach ($columns as $column) {
                if (! $connection->getSchemaBuilder()->hasColumn($table, $column)) {
                    throw new InstrumentIdentityImportException("Required column [{$table}.{$column}] is missing.");
                }
            }
        }

        $status = collect($connection->getSchemaBuilder()->getColumns('instrument'))
            ->firstWhere('name', 'is_active');
        $default = strtolower(trim((string) ($status['default'] ?? ''), "'\" "));
        $default = str_replace(['::boolean', '::bool'], '', $default);
        if (($status['nullable'] ?? true)
            || ! in_array(strtolower((string) ($status['type_name'] ?? $status['type'] ?? '')), ['boolean', 'bool', 'tinyint'], true)
            || ! in_array($default, ['true', '1'], true)) {
            throw new InstrumentIdentityImportException('instrument.is_active is not a compatible non-null boolean column.');
        }
    }

    private function assertTargetEmpty(Connection $connection): void
    {
        foreach (['location', 'detail_location', 'instrument', 'instrument_type'] as $table) {
            if ($connection->table($table)->count() !== 0) {
                throw new InstrumentIdentityImportException("Import target [{$table}] must be empty.");
            }
        }
    }

    private function assertRuntimePrivileges(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $role = $connection->selectOne(
            'select rolsuper, rolcreaterole, rolcreatedb, rolreplication from pg_roles where rolname = current_user',
        );
        if ($role === null
            || $role->rolsuper
            || $role->rolcreaterole
            || $role->rolcreatedb
            || $role->rolreplication) {
            throw new InstrumentIdentityImportException('The deployment import must use a restricted non-provisioning runtime role.');
        }

        $schema = $connection->selectOne(
            "select has_schema_privilege(current_user, 'public', 'CREATE') as can_create",
        );
        if ($schema?->can_create) {
            throw new InstrumentIdentityImportException('The deployment runtime role must not have public schema CREATE privilege.');
        }

        foreach (['location', 'detail_location', 'instrument', 'instrument_type'] as $table) {
            $privileges = $connection->selectOne(
                "select has_table_privilege(current_user, ?, 'SELECT') and has_table_privilege(current_user, ?, 'INSERT') as can_read_write",
                ['public.'.$table, 'public.'.$table],
            );
            if (! $privileges?->can_read_write) {
                throw new InstrumentIdentityImportException("The deployment runtime role lacks required SELECT/INSERT privilege on {$table}.");
            }
        }

        foreach ([
            'location_location_id_seq',
            'detail_location_detail_location_id_seq',
            'instrument_instrument_id_seq',
            'instrument_type_instrument_type_id_seq',
        ] as $sequence) {
            $privileges = $connection->selectOne(
                "select has_sequence_privilege(current_user, ?, 'USAGE') and has_sequence_privilege(current_user, ?, 'SELECT') as can_use",
                ['public.'.$sequence, 'public.'.$sequence],
            );
            if (! $privileges?->can_use) {
                throw new InstrumentIdentityImportException("The deployment runtime role lacks required sequence privilege on {$sequence}.");
            }
        }
    }

    private function lockImport(Connection $connection): void
    {
        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement("set local lock_timeout = '5s'");
            $connection->selectOne(
                "select pg_advisory_xact_lock(hashtextextended('instrumentsdesk.instrument_identity_import', 0))",
            );
            $connection->statement(
                'lock table public.location, public.detail_location, public.instrument, public.instrument_type in share row exclusive mode',
            );
        }
    }

    /**
     * @param  list<array{code: string, name: string}>  $locations
     * @return array<string, int>
     */
    private function insertLocations(Connection $connection, array $locations): array
    {
        $ids = [];
        foreach ($locations as $location) {
            $id = $connection->table('location')->insertGetId([
                'location_code' => $location['code'],
                'location_name' => $location['name'],
                'created_at' => now(),
            ], 'location_id');
            $ids[$location['code']] = (int) $id;
        }

        return $ids;
    }

    /**
     * @param  list<array{parent_code: string, code: string, name: string}>  $details
     * @param  array<string, int>  $locationIds
     * @return array<string, int>
     */
    private function insertDetailLocations(Connection $connection, array $details, array $locationIds): array
    {
        $ids = [];
        foreach ($details as $detail) {
            $id = $connection->table('detail_location')->insertGetId([
                'location_id' => $locationIds[$detail['parent_code']],
                'detail_location_code' => $detail['code'],
                'detail_location_name' => $detail['name'],
                'created_at' => now(),
            ], 'detail_location_id');
            $ids[$detail['parent_code'].'|'.$detail['name']] = (int) $id;
        }

        return $ids;
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @param  array<string, int>  $locationIds
     * @param  array<string, int>  $detailLocationIds
     * @param  (\Closure(int): void)|null  $afterInstrumentInsert
     * @return array<int, array{instrument_id: int, instrument_type_id: int}>
     */
    private function insertIdentityRecords(
        Connection $connection,
        array $records,
        array $locationIds,
        array $detailLocationIds,
        ?\Closure $afterInstrumentInsert,
    ): array {
        $locationByName = $connection->table('location')->pluck('location_code', 'location_name')->all();
        $detailByName = [];
        foreach ($connection->table('detail_location')->get(['detail_location_id', 'location_id', 'detail_location_name']) as $detail) {
            $parentCode = $connection->table('location')->where('location_id', $detail->location_id)->value('location_code');
            $detailByName[$parentCode.'|'.$detail->detail_location_name] = (int) $detail->detail_location_id;
        }

        $sourceIds = [];
        foreach ($records as $index => $record) {
            $parentCode = $locationByName[$record['location']] ?? null;
            $detailId = $detailByName[$parentCode.'|'.$record['detail_location']] ?? null;
            if ($parentCode === null || $detailId === null) {
                throw new InstrumentIdentityImportException("Inserted mapping could not be resolved for source row {$record['source_row']}.");
            }

            $instrumentId = (int) $connection->table('instrument')->insertGetId([
                'instrument_name' => $record['instrument_name'],
                'serial_number' => $record['serial_number'],
                'detail_location_id' => $detailId,
                'is_active' => $record['instrument_status'] === 'Active',
                'created_at' => now(),
            ], 'instrument_id');
            if ($afterInstrumentInsert !== null) {
                $afterInstrumentInsert($index + 1);
            }

            $instrumentTypeId = (int) $connection->table('instrument_type')->insertGetId([
                'instrument_id' => $instrumentId,
                'type_name' => $record['type'],
                'asset_number' => $record['asset_number'],
                'brand' => $record['brand'],
                'model' => $record['model'],
                'created_at' => now(),
            ], 'instrument_type_id');
            $sourceIds[$record['source_no']] = [
                'instrument_id' => $instrumentId,
                'instrument_type_id' => $instrumentTypeId,
            ];
        }

        return $sourceIds;
    }

    /**
     * @param  array{
     *     records: list<array<string, mixed>>,
     *     locations: list<array{code: string, name: string}>,
     *     detail_locations: list<array{parent_code: string, code: string, name: string}>
     * }  $plan
     * @param  array<int, array{instrument_id: int, instrument_type_id: int}>  $sourceIds
     * @param  array<string, int>  $protectedCounts
     */
    private function assertReconciled(Connection $connection, array $plan, array $sourceIds, array $protectedCounts): void
    {
        if ($connection->table('location')->count() !== 10
            || $connection->table('detail_location')->count() !== 97
            || $connection->table('instrument')->count() !== self::EXPECTED_RECORD_COUNT
            || $connection->table('instrument_type')->count() !== self::EXPECTED_RECORD_COUNT
            || $connection->table('instrument')->where('is_active', true)->count() !== self::EXPECTED_ACTIVE_COUNT
            || $connection->table('instrument')->where('is_active', false)->count() !== self::EXPECTED_INACTIVE_COUNT) {
            throw new InstrumentIdentityImportException('Post-import identity counts do not match the approved inventory.');
        }

        if (count($sourceIds) !== self::EXPECTED_RECORD_COUNT) {
            throw new InstrumentIdentityImportException('The source-to-generated identity reconciliation is incomplete.');
        }

        foreach ($protectedCounts as $table => $count) {
            if ($connection->table($table)->count() !== $count) {
                throw new InstrumentIdentityImportException("Protected table [{$table}] changed during identity import.");
            }
        }

        $locationNames = $connection->table('location')->pluck('location_name', 'location_id')->all();
        $detailRows = $connection->table('detail_location')->get([
            'detail_location_id',
            'location_id',
            'detail_location_code',
            'detail_location_name',
        ]);
        $detailById = [];
        foreach ($detailRows as $detail) {
            $detailById[$detail->detail_location_id] = $detail;
        }

        foreach ($plan['records'] as $record) {
            $ids = $sourceIds[$record['source_no']] ?? null;
            $instrument = $ids === null
                ? null
                : $connection->table('instrument')->where('instrument_id', $ids['instrument_id'])->first();
            $instrumentType = $ids === null
                ? null
                : $connection->table('instrument_type')->where('instrument_type_id', $ids['instrument_type_id'])->first();
            $location = $connection->table('location')
                ->where('location_name', $record['location'])
                ->first();
            $detail = $instrument === null ? null : ($detailById[$instrument->detail_location_id] ?? null);

            if ($instrument === null
                || $instrumentType === null
                || $location === null
                || $detail === null
                || $locationNames[$detail->location_id] !== $record['location']
                || $detail->detail_location_name !== $record['detail_location']
                || $instrument->instrument_name !== $record['instrument_name']
                || $instrument->serial_number !== $record['serial_number']
                || (bool) $instrument->is_active !== ($record['instrument_status'] === 'Active')
                || $instrumentType->instrument_id !== $instrument->instrument_id
                || $instrumentType->type_name !== $record['type']
                || $instrumentType->asset_number !== $record['asset_number']
                || $instrumentType->brand !== $record['brand']
                || $instrumentType->model !== $record['model']) {
                throw new InstrumentIdentityImportException(
                    "Identity reconciliation failed for source row {$record['source_row']}.",
                );
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function protectedCounts(Connection $connection): array
    {
        $counts = [];
        foreach (['users', 'roles', 'user_roles', 'app_user', 'user_app_user_map', 'calibration', 'certificate'] as $table) {
            if ($connection->getSchemaBuilder()->hasTable($table)) {
                $counts[$table] = $connection->table($table)->count();
            }
        }

        return $counts;
    }

    /**
     * @param  array{
     *     records: list<array<string, mixed>>,
     *     locations: list<array{code: string, name: string}>,
     *     detail_locations: list<array{parent_code: string, code: string, name: string}>
     * }  $plan
     * @return array{dry_run: bool, locations: int, detail_locations: int, instruments: int, instrument_types: int, active: int, inactive: int, writes: int}
     */
    private function report(array $plan, bool $dryRun, int $writes): array
    {
        return [
            'dry_run' => $dryRun,
            'locations' => count($plan['locations']),
            'detail_locations' => count($plan['detail_locations']),
            'instruments' => count($plan['records']),
            'instrument_types' => count($plan['records']),
            'active' => self::EXPECTED_ACTIVE_COUNT,
            'inactive' => self::EXPECTED_INACTIVE_COUNT,
            'writes' => $writes,
        ];
    }
}
