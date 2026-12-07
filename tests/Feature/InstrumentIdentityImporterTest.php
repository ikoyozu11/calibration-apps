<?php

use App\Management\InstrumentIdentityImporter;
use App\Management\InstrumentIdentityImportException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @return array{source: string, mapping: string, source_sha256: string, mapping_sha256: string, details: list<array{parent_code: string, code: string, name: string}>}
 */
function instrumentIdentityImportFixture(): array
{
    $locations = [
        ['code' => 'DIET', 'name' => 'DIET', 'count' => 10],
        ['code' => 'E-LIQUID', 'name' => 'E-Liquid', 'count' => 6],
        ['code' => 'FMD', 'name' => 'FMD', 'count' => 4],
        ['code' => 'IMI', 'name' => 'IMI', 'count' => 1],
        ['code' => 'INSTRUMENT', 'name' => 'Instrument', 'count' => 1],
        ['code' => 'PMD', 'name' => 'PMD', 'count' => 16],
        ['code' => 'RYO', 'name' => 'RYO', 'count' => 4],
        ['code' => 'SMD', 'name' => 'SMD', 'count' => 40],
        ['code' => 'THP', 'name' => 'THP', 'count' => 12],
        ['code' => 'TPO', 'name' => 'TPO', 'count' => 3],
    ];
    $details = [];
    foreach ($locations as $location) {
        for ($index = 1; $index <= $location['count']; $index++) {
            $name = $location['code'] === 'RYO' && $index === 4
                ? 'Barta PMD'
                : $location['name'].' Detail '.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $details[] = [
                'parent_code' => $location['code'],
                'code' => $location['code'].'-DL-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'name' => $name,
                'provenance' => $location['code'] === 'RYO' && $index === 4
                    ? 'user_approved_new_mapping'
                    : 'historical',
            ];
        }
    }

    $records = [];
    for ($index = 1; $index <= 358; $index++) {
        $detail = $details[($index - 1) % count($details)];
        $location = collect($locations)->firstWhere('code', $detail['parent_code']);
        $records[] = [
            'source_no' => $index,
            'source_row' => $index + 7,
            'instrument_name' => 'Instrument '.$index,
            'brand' => 'Brand '.$index,
            'type' => 'Type '.$index,
            'model' => 'Model '.$index,
            'serial_number' => $index === 1 ? null : ($index % 2 === 0 ? '0001' : '00'.($index % 10)),
            'asset_number' => $index <= 152
                ? null
                : ($index === 153 ? "ASSET\n153" : 'ASSET-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT)),
            'location' => $location['name'],
            'detail_location' => $detail['name'],
            'instrument_status' => $index <= 282 ? 'Active' : 'Inactive',
            'remark' => null,
        ];
    }

    $directory = storage_path('framework/testing');
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $source = $directory.'/instrument-identity-source-'.uniqid('', true).'.json';
    $mapping = $directory.'/instrument-identity-mapping-'.uniqid('', true).'.json';
    file_put_contents($source, json_encode([
        'source_file' => 'synthetic-test-source.json',
        'source_sheet' => 'Synthetic',
        'source_range' => 'A1:L358',
        'scope' => 'instrument_identity_only',
        'record_count' => 358,
        'records' => $records,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    file_put_contents($mapping, json_encode([
        'mapping_version' => 'test',
        'location_count' => 10,
        'detail_location_count' => 97,
        'locations' => array_map(
            fn (array $location): array => [
                'code' => $location['code'],
                'name' => $location['name'],
                'provenance' => 'test',
            ],
            $locations,
        ),
        'detail_locations' => $details,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return [
        'source' => $source,
        'mapping' => $mapping,
        'source_sha256' => hash_file('sha256', $source),
        'mapping_sha256' => hash_file('sha256', $mapping),
        'details' => $details,
    ];
}

function createInstrumentIdentityImportTables(bool $withStatus = true): void
{
    Schema::create('location', function (Blueprint $table): void {
        $table->id('location_id');
        $table->string('location_code', 50)->unique();
        $table->string('location_name', 100);
        $table->timestamp('created_at')->nullable();
    });
    Schema::create('detail_location', function (Blueprint $table): void {
        $table->id('detail_location_id');
        $table->unsignedBigInteger('location_id');
        $table->string('detail_location_code', 50);
        $table->string('detail_location_name', 100);
        $table->timestamp('created_at')->nullable();
        $table->unique(['location_id', 'detail_location_code']);
    });
    Schema::create('instrument', function (Blueprint $table) use ($withStatus): void {
        $table->id('instrument_id');
        $table->string('instrument_name', 150);
        $table->unsignedBigInteger('detail_location_id')->nullable();
        $table->string('serial_number', 255)->nullable();
        if ($withStatus) {
            $table->boolean('is_active')->default(true);
        }
        $table->timestamp('created_at')->nullable();
    });
    Schema::create('instrument_type', function (Blueprint $table): void {
        $table->id('instrument_type_id');
        $table->unsignedBigInteger('instrument_id');
        $table->string('type_name', 150);
        $table->string('asset_number', 50)->nullable();
        $table->string('brand', 255)->nullable();
        $table->string('model', 255)->nullable();
        $table->timestamp('created_at')->nullable();
    });
    Schema::create('calibration', function (Blueprint $table): void {
        $table->id('calibration_id');
    });
}

function cleanupInstrumentIdentityImportFixture(array $fixture): void
{
    @unlink($fixture['source']);
    @unlink($fixture['mapping']);
}

it('dry-runs the complete identity inventory without writes or id allocation', function () {
    createInstrumentIdentityImportTables();
    $fixture = instrumentIdentityImportFixture();

    try {
        $report = app(InstrumentIdentityImporter::class)->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
        );

        expect($report)
            ->toMatchArray([
                'dry_run' => true,
                'locations' => 10,
                'detail_locations' => 97,
                'instruments' => 358,
                'instrument_types' => 358,
                'active' => 282,
                'inactive' => 76,
                'writes' => 0,
            ]);
        expect(DB::table('location')->count())->toBe(0)
            ->and(DB::table('detail_location')->count())->toBe(0)
            ->and(DB::table('instrument')->count())->toBe(0)
            ->and(DB::table('instrument_type')->count())->toBe(0);
    } finally {
        cleanupInstrumentIdentityImportFixture($fixture);
    }
});

it('applies and reconciles all identity records while preserving special values', function () {
    createInstrumentIdentityImportTables();
    DB::table('calibration')->insert(['calibration_id' => 77]);
    $fixture = instrumentIdentityImportFixture();

    try {
        $report = app(InstrumentIdentityImporter::class)->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
            true,
        );

        expect($report['dry_run'])->toBeFalse()
            ->and(DB::table('location')->count())->toBe(10)
            ->and(DB::table('detail_location')->count())->toBe(97)
            ->and(DB::table('instrument')->count())->toBe(358)
            ->and(DB::table('instrument_type')->count())->toBe(358)
            ->and(DB::table('instrument')->where('is_active', true)->count())->toBe(282)
            ->and(DB::table('instrument')->where('is_active', false)->count())->toBe(76)
            ->and(DB::table('calibration')->count())->toBe(1);

        $first = DB::table('instrument')->where('instrument_id', 1)->first();
        $multilineType = DB::table('instrument_type')->where('instrument_id', 153)->first();
        $ryoDetail = DB::table('detail_location')
            ->join('location', 'location.location_id', '=', 'detail_location.location_id')
            ->where('location.location_code', 'RYO')
            ->where('detail_location.detail_location_name', 'Barta PMD')
            ->first();

        expect($first->serial_number)->toBeNull()
            ->and($multilineType->asset_number)->toBe("ASSET\n153")
            ->and($ryoDetail->detail_location_code)->toBe('RYO-DL-04')
            ->and($ryoDetail->location_code)->toBe('RYO');
    } finally {
        cleanupInstrumentIdentityImportFixture($fixture);
    }
});

it('rejects a repeated apply and rolls back an injected mid-import failure', function () {
    createInstrumentIdentityImportTables();
    $fixture = instrumentIdentityImportFixture();

    try {
        $importer = app(InstrumentIdentityImporter::class);
        $importer->run($fixture['source'], $fixture['mapping'], $fixture['source_sha256'], $fixture['mapping_sha256'], DB::connection(), true);

        expect(fn () => $importer->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
            true,
        ))->toThrow(InstrumentIdentityImportException::class, 'must be empty');

        Schema::dropIfExists('instrument_type');
        Schema::dropIfExists('instrument');
        Schema::dropIfExists('detail_location');
        Schema::dropIfExists('location');
        Schema::dropIfExists('calibration');
        createInstrumentIdentityImportTables();

        expect(fn () => $importer->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
            true,
            fn (int $count): mixed => $count === 100 ? throw new RuntimeException('injected failure') : null,
        ))->toThrow(RuntimeException::class, 'injected failure');

        expect(DB::table('location')->count())->toBe(0)
            ->and(DB::table('detail_location')->count())->toBe(0)
            ->and(DB::table('instrument')->count())->toBe(0)
            ->and(DB::table('instrument_type')->count())->toBe(0);
    } finally {
        cleanupInstrumentIdentityImportFixture($fixture);
    }
});

it('rejects incorrect checksums and missing status schema before import', function () {
    createInstrumentIdentityImportTables(false);
    $fixture = instrumentIdentityImportFixture();

    try {
        expect(fn () => app(InstrumentIdentityImporter::class)->run(
            $fixture['source'],
            $fixture['mapping'],
            str_repeat('0', 64),
            $fixture['mapping_sha256'],
            DB::connection(),
        ))->toThrow(InstrumentIdentityImportException::class, 'source artifact checksum');

        expect(fn () => app(InstrumentIdentityImporter::class)->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
        ))->toThrow(InstrumentIdentityImportException::class, 'is_active');
    } finally {
        cleanupInstrumentIdentityImportFixture($fixture);
    }
});

it('accepts the approved private source and final mapping artifacts', function () {
    $source = storage_path('app/private/deployment-master-data/instrumentsdesk_identity_358.json');
    $mapping = storage_path('app/private/deployment-master-data/instrumentsdesk_identity_location_mapping_final_20261207.json');

    if (! is_file($source) || ! is_file($mapping)) {
        $this->markTestSkipped('Approved private import artifacts are not available in this checkout.');
    }

    createInstrumentIdentityImportTables();

    $report = app(InstrumentIdentityImporter::class)->run(
        $source,
        $mapping,
        'E94DC4AC1DB73B789931101CB2F50C0277D0A371CC0358DAD774831DC067E91C',
        '4DF4102782AA0BA99AD7A533BCBDD8E77BAEC75ED232A8270CF47745DE6D941B',
        DB::connection(),
    );

    expect($report['dry_run'])->toBeTrue()
        ->and($report['locations'])->toBe(10)
        ->and($report['detail_locations'])->toBe(97)
        ->and($report['instruments'])->toBe(358);
});

it('rolls back all identity writes when reconciliation fails', function () {
    createInstrumentIdentityImportTables();
    $fixture = instrumentIdentityImportFixture();

    try {
        expect(fn () => app(InstrumentIdentityImporter::class)->run(
            $fixture['source'],
            $fixture['mapping'],
            $fixture['source_sha256'],
            $fixture['mapping_sha256'],
            DB::connection(),
            true,
            null,
            fn (): mixed => throw new RuntimeException('reconciliation failure'),
        ))->toThrow(RuntimeException::class, 'reconciliation failure');

        expect(DB::table('location')->count())->toBe(0)
            ->and(DB::table('detail_location')->count())->toBe(0)
            ->and(DB::table('instrument')->count())->toBe(0)
            ->and(DB::table('instrument_type')->count())->toBe(0);
    } finally {
        cleanupInstrumentIdentityImportFixture($fixture);
    }
});

it('applies the approved private 358-record artifact without changing protected data', function () {
    $source = storage_path('app/private/deployment-master-data/instrumentsdesk_identity_358.json');
    $mapping = storage_path('app/private/deployment-master-data/instrumentsdesk_identity_location_mapping_final_20261207.json');

    if (! is_file($source) || ! is_file($mapping)) {
        $this->markTestSkipped('Approved private import artifacts are not available in this checkout.');
    }

    createInstrumentIdentityImportTables();
    DB::table('calibration')->insert(['calibration_id' => 77]);

    $report = app(InstrumentIdentityImporter::class)->run(
        $source,
        $mapping,
        'E94DC4AC1DB73B789931101CB2F50C0277D0A371CC0358DAD774831DC067E91C',
        '4DF4102782AA0BA99AD7A533BCBDD8E77BAEC75ED232A8270CF47745DE6D941B',
        DB::connection(),
        true,
    );

    $multilineCount = DB::table('instrument_type')
        ->where('asset_number', 'like', "%\n%")
        ->count();

    expect($report['dry_run'])->toBeFalse()
        ->and(DB::table('location')->count())->toBe(10)
        ->and(DB::table('detail_location')->count())->toBe(97)
        ->and(DB::table('instrument')->count())->toBe(358)
        ->and(DB::table('instrument_type')->count())->toBe(358)
        ->and(DB::table('instrument')->where('is_active', true)->count())->toBe(282)
        ->and(DB::table('instrument')->where('is_active', false)->count())->toBe(76)
        ->and(DB::table('instrument')->whereNull('serial_number')->count())->toBe(1)
        ->and(DB::table('instrument_type')->whereNull('asset_number')->count())->toBe(152)
        ->and($multilineCount)->toBe(14)
        ->and(DB::table('instrument')->where('serial_number', '0302676')->exists())->toBeTrue()
        ->and(DB::table('instrument_type')->where('asset_number', 'ID12-1123100520-0')->exists())->toBeTrue()
        ->and(DB::table('calibration')->count())->toBe(1)
        ->and(DB::table('detail_location')->where('detail_location_code', 'BARTA-PMD')->exists())->toBeTrue();
});
