<?php

use App\Authorization\ApplicationRoleName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

function createInstrumentIndexTables(): void
{
    Schema::create('location', function (Blueprint $table): void {
        $table->unsignedBigInteger('location_id')->primary();
        $table->string('location_name');
    });

    Schema::create('detail_location', function (Blueprint $table): void {
        $table->unsignedBigInteger('detail_location_id')->primary();
        $table->unsignedBigInteger('location_id');
        $table->string('detail_location_name');
    });

    Schema::create('instrument', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_id')->primary();
        $table->string('instrument_name');
        $table->string('serial_number')->nullable();
        $table->unsignedBigInteger('detail_location_id')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamp('created_at');
    });

    Schema::create('instrument_type', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_type_id')->primary();
        $table->unsignedBigInteger('instrument_id');
        $table->string('type_name');
        $table->string('serial_number')->nullable();
        $table->string('asset_number')->nullable();
        $table->string('brand')->nullable();
        $table->string('model')->nullable();
    });
}

/**
 * @param  array<string, mixed>  $attributes
 */
function insertInstrumentIndexRow(array $attributes): void
{
    DB::table('instrument')->insert([
        'instrument_id' => $attributes['instrument_id'],
        'instrument_name' => $attributes['instrument_name'],
        'serial_number' => $attributes['serial_number'] ?? null,
        'detail_location_id' => $attributes['detail_location_id'] ?? null,
        'is_active' => $attributes['is_active'] ?? true,
        'created_at' => '2026-02-01 00:00:00',
    ]);
}

beforeEach(function () {
    Model::preventLazyLoading();
});

it('shows one instrument row with its type serial asset and location', function () {
    createInstrumentIndexTables();

    DB::table('location')->insert([
        'location_id' => 1,
        'location_name' => 'Plant A',
    ]);
    DB::table('detail_location')->insert([
        'detail_location_id' => 2,
        'location_id' => 1,
        'detail_location_name' => 'Line 2',
    ]);
    insertInstrumentIndexRow([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'serial_number' => 'WEIGHT-001',
        'detail_location_id' => 2,
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 1,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'brand' => 'Sodim',
        'model' => 'PDV - PD',
        'asset_number' => 'ASSET-9',
    ]);

    $response = $this->get(route('instruments.index'));

    $response->assertSeeInOrder([
        'Instrument Name',
        'Brand',
        'Type',
        'Model',
        'Serial Number',
        'Asset Number',
        'Location',
        'Detail Location',
    ]);
    $response->assertSeeInOrder(['Sodiline', 'Sodim', 'Weight', 'PDV - PD', 'WEIGHT-001', 'ASSET-9', 'Plant A', 'Line 2']);
    $response->assertSee('href="'.route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 1]).'"', false);
    $response->assertDontSee('Calibration History');
});

it('allows Viewer to browse instruments without master-data access', function () {
    createInstrumentIndexTables();
    insertInstrumentIndexRow([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 1,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'asset_number' => 'ASSET-9',
    ]);
    actingAsRole(ApplicationRoleName::Viewer);

    $response = $this->get(route('instruments.index'));

    $response
        ->assertOk()
        ->assertSee('Sodiline')
        ->assertSee('Management')
        ->assertDontSee('href="'.route('standards.index').'"', false)
        ->assertDontSee('href="'.route('activities.index').'"', false);
});

it('shows a separate row for every type even when one serial is shared', function () {
    createInstrumentIndexTables();

    insertInstrumentIndexRow([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'serial_number' => 'ONLY-SERIAL',
    ]);
    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 1,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'asset_number' => 'ASSET-1',
        ],
        [
            'instrument_type_id' => 2,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'asset_number' => 'ASSET-2',
        ],
        [
            'instrument_type_id' => 3,
            'instrument_id' => 3,
            'type_name' => 'PD',
            'asset_number' => 'ASSET-3',
        ],
    ]);

    $response = $this->get(route('instruments.index'));

    $response->assertSeeInOrder([
        'Sodiline', 'Weight', 'ONLY-SERIAL', 'ASSET-1',
        'Sodiline', 'Diameter', 'ONLY-SERIAL', 'ASSET-2',
        'Sodiline', 'PD', 'ONLY-SERIAL', 'ASSET-3',
    ]);
    $response->assertSee('href="'.route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 1]).'"', false);
    $response->assertSee('href="'.route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 2]).'"', false);
    $response->assertSee('href="'.route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 3]).'"', false);
});

it('pages each instrument type as its own row', function () {
    createInstrumentIndexTables();

    insertInstrumentIndexRow([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
    ]);

    foreach (range(1, 12) as $id) {
        DB::table('instrument_type')->insert([
            'instrument_type_id' => $id,
            'instrument_id' => 3,
            'type_name' => sprintf('Type %02d', $id),
            'asset_number' => null,
        ]);
    }

    $component = Livewire::test('pages::instruments');

    $component->assertSee('Type 01');
    $component->assertSee('Type 10');
    $component->assertDontSee('Type 11');

    $component->call('gotoPage', 2);

    $component->assertSee('Type 11');
    $component->assertSee('Type 12');
    $component->assertSee('Sodiline');
    $component->assertDontSee('Type 01');
});

it('shows ten instruments per page and the rest on the next page', function () {
    createInstrumentIndexTables();

    foreach (range(1, 12) as $id) {
        insertInstrumentIndexRow([
            'instrument_id' => $id,
            'instrument_name' => sprintf('Gauge %02d', $id),
        ]);
    }

    $component = Livewire::test('pages::instruments');

    $component->assertSee('Gauge 01');
    $component->assertSee('Gauge 10');
    $component->assertDontSee('Gauge 11');

    $component->call('gotoPage', 2);

    $component->assertSee('Gauge 11');
    $component->assertSee('Gauge 12');
    $component->assertDontSee('Gauge 01');
});

it('filters the instrument list by name, brand, type, model, or serial number', function () {
    createInstrumentIndexTables();

    insertInstrumentIndexRow(['instrument_id' => 1, 'instrument_name' => 'Digital Caliper']);
    insertInstrumentIndexRow(['instrument_id' => 2, 'instrument_name' => 'Sodiline', 'serial_number' => 'WEIGHT-001']);
    insertInstrumentIndexRow(['instrument_id' => 3, 'instrument_name' => 'A%B Gauge']);
    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 1,
            'instrument_id' => 2,
            'type_name' => 'Weight',
            'brand' => 'Sodim',
            'model' => 'PDV - PD',
            'asset_number' => null,
        ],
        [
            'instrument_type_id' => 2,
            'instrument_id' => 2,
            'type_name' => 'Diameter',
            'brand' => null,
            'model' => null,
            'asset_number' => null,
        ],
    ]);

    $component = Livewire::test('pages::instruments');

    $component
        ->set('search', 'digital')
        ->assertSee('Digital Caliper')
        ->assertDontSee('Sodiline');

    $component
        ->set('search', 'sodim')
        ->assertSee('Weight')
        ->assertDontSee('Diameter')
        ->assertDontSee('Digital Caliper');

    $component
        ->set('search', 'pdv')
        ->assertSee('PDV - PD')
        ->assertDontSee('Diameter');

    $component
        ->set('search', 'diameter')
        ->assertSee('Diameter')
        ->assertDontSee('Weight')
        ->assertDontSee('Digital Caliper');

    $component
        ->set('search', 'WEIGHT-001')
        ->assertSee('Sodiline')
        ->assertSee('WEIGHT-001')
        ->assertDontSee('Digital Caliper');

    $component
        ->set('search', '%')
        ->assertSee('A%B Gauge')
        ->assertDontSee('Sodiline')
        ->assertDontSee('Digital Caliper');
});

it('filters instruments by exact location together with search and resets pagination', function () {
    createInstrumentIndexTables();

    DB::table('location')->insert([
        ['location_id' => 1, 'location_name' => 'Plant A'],
        ['location_id' => 2, 'location_name' => 'Plant B'],
    ]);
    DB::table('detail_location')->insert([
        ['detail_location_id' => 10, 'location_id' => 1, 'detail_location_name' => 'Line 1'],
        ['detail_location_id' => 11, 'location_id' => 2, 'detail_location_name' => 'Line 2'],
    ]);
    insertInstrumentIndexRow(['instrument_id' => 1, 'instrument_name' => 'Oven A', 'detail_location_id' => 10]);
    insertInstrumentIndexRow(['instrument_id' => 2, 'instrument_name' => 'Gauge A', 'detail_location_id' => 10]);
    insertInstrumentIndexRow(['instrument_id' => 3, 'instrument_name' => 'Oven B', 'detail_location_id' => 11]);
    insertInstrumentIndexRow(['instrument_id' => 4, 'instrument_name' => 'Loose Instrument']);

    $component = Livewire::test('pages::instruments')
        ->assertSeeInOrder(['All Locations', 'Plant A', 'Plant B'])
        ->assertSee('Oven A')
        ->assertSee('Oven B')
        ->set('perPage', 10)
        ->call('gotoPage', 2)
        ->set('locationId', '1')
        ->assertSet('locationId', '1')
        ->assertSee('Oven A')
        ->assertSee('Gauge A')
        ->assertDontSee('Oven B')
        ->assertDontSee('Loose Instrument');

    $component
        ->set('search', 'Oven')
        ->assertSet('locationId', '1')
        ->assertSee('Oven A')
        ->assertDontSee('Gauge A')
        ->assertDontSee('Oven B');

    $component
        ->set('locationId', '2')
        ->assertSee('Oven B')
        ->assertDontSee('Oven A')
        ->assertDontSee('Gauge A');
});

it('shows a filtered empty state without changing global totals', function () {
    createInstrumentIndexTables();

    DB::table('location')->insert([
        ['location_id' => 1, 'location_name' => 'Plant A'],
    ]);
    DB::table('detail_location')->insert([
        ['detail_location_id' => 10, 'location_id' => 1, 'detail_location_name' => 'Line 1'],
    ]);
    insertInstrumentIndexRow(['instrument_id' => 1, 'instrument_name' => 'Gauge A', 'detail_location_id' => 10]);

    Livewire::test('pages::instruments')
        ->assertSeeInOrder(['Instruments', '1', 'Locations', '1'])
        ->set('locationId', '999')
        ->assertSee('No instruments found for the selected filters.')
        ->assertSeeInOrder(['Instruments', '1', 'Locations', '1'])
        ->assertSee('All Locations');
});

it('keeps the instrument type and location totals while a name search changes the list', function () {
    createInstrumentIndexTables();

    DB::table('location')->insert([
        ['location_id' => 1, 'location_name' => 'Plant A'],
        ['location_id' => 2, 'location_name' => 'Plant B'],
        ['location_id' => 3, 'location_name' => '   '],
    ]);
    DB::table('detail_location')->insert([
        ['detail_location_id' => 10, 'location_id' => 1, 'detail_location_name' => 'Line 1'],
        ['detail_location_id' => 11, 'location_id' => 1, 'detail_location_name' => 'Line 2'],
        ['detail_location_id' => 12, 'location_id' => 2, 'detail_location_name' => 'Line 3'],
        ['detail_location_id' => 13, 'location_id' => 3, 'detail_location_name' => 'Blank'],
    ]);
    insertInstrumentIndexRow(['instrument_id' => 1, 'instrument_name' => 'Sodiline', 'detail_location_id' => 10]);
    insertInstrumentIndexRow(['instrument_id' => 2, 'instrument_name' => 'Digital Caliper', 'detail_location_id' => 11]);
    insertInstrumentIndexRow(['instrument_id' => 3, 'instrument_name' => 'Gauge', 'detail_location_id' => 12]);
    insertInstrumentIndexRow(['instrument_id' => 4, 'instrument_name' => 'Spare', 'detail_location_id' => 13]);
    insertInstrumentIndexRow(['instrument_id' => 5, 'instrument_name' => 'Loose']);
    DB::table('instrument_type')->insert([
        ['instrument_type_id' => 1, 'instrument_id' => 1, 'type_name' => 'Weight', 'asset_number' => null],
        ['instrument_type_id' => 2, 'instrument_id' => 1, 'type_name' => 'Diameter', 'asset_number' => null],
        ['instrument_type_id' => 3, 'instrument_id' => 2, 'type_name' => 'Mitutoyo', 'asset_number' => null],
    ]);

    Livewire::test('pages::instruments')
        ->assertSeeInOrder(['Management', 'Instruments', '5', 'Locations', '2', 'Standards', '0', 'Activities', '0'])
        ->set('search', 'digital')
        ->assertSee('Digital Caliper')
        ->assertDontSee('Sodiline')
        ->assertSeeInOrder(['Management', 'Instruments', '5', 'Locations', '2', 'Standards', '0', 'Activities', '0']);
});

it('keeps the page size to ten twenty five or fifty rows', function () {
    createInstrumentIndexTables();

    foreach (range(1, 12) as $id) {
        insertInstrumentIndexRow([
            'instrument_id' => $id,
            'instrument_name' => sprintf('Gauge %02d', $id),
        ]);
    }

    Livewire::test('pages::instruments')
        ->set('perPage', 25)
        ->assertSee('Gauge 01')
        ->assertSee('Gauge 12')
        ->set('perPage', 100)
        ->assertSet('perPage', 10)
        ->assertDontSee('Gauge 11');
});

it('filters instruments by active status while keeping all statuses available', function () {
    createInstrumentIndexTables();

    insertInstrumentIndexRow([
        'instrument_id' => 1,
        'instrument_name' => 'Active Gauge',
        'is_active' => true,
    ]);
    insertInstrumentIndexRow([
        'instrument_id' => 2,
        'instrument_name' => 'Inactive Gauge',
        'is_active' => false,
    ]);
    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 1,
            'instrument_id' => 1,
            'type_name' => 'Weight',
        ],
        [
            'instrument_type_id' => 2,
            'instrument_id' => 2,
            'type_name' => 'Weight',
        ],
    ]);

    $component = Livewire::test('pages::instruments')
        ->assertSee('Active Gauge')
        ->assertSee('Inactive Gauge')
        ->set('statusFilter', 'active')
        ->assertSee('Active Gauge')
        ->assertDontSee('Inactive Gauge')
        ->set('statusFilter', 'inactive')
        ->assertSee('Inactive Gauge')
        ->assertDontSee('Active Gauge');

    expect(DB::table('instrument')->where('is_active', true)->count())->toBe(1)
        ->and(DB::table('instrument')->where('is_active', false)->count())->toBe(1);
});
