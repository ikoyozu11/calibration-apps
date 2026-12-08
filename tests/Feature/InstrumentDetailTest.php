<?php

use App\Authorization\ApplicationRoleName;
use App\Navigation\NavigationStateStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->navigationStateTestRoot = sys_get_temp_dir()
        .DIRECTORY_SEPARATOR.'instrumentsdesk-instrument-detail-'.bin2hex(random_bytes(8));

    config([
        'navigation_state.state_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'contexts',
        'navigation_state.lock_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'locks',
    ]);
});

afterEach(function (): void {
    File::deleteDirectory($this->navigationStateTestRoot);
});

it('renders one instrument type identity', function () {
    createInstrumentDetailTestTables();

    DB::table('location')->insert([
        'location_id' => 1,
        'location_name' => 'Plant A',
    ]);
    DB::table('detail_location')->insert([
        'detail_location_id' => 2,
        'location_id' => 1,
        'detail_location_name' => 'Line 2',
    ]);
    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'is_active' => false,
        'serial_number' => 'WEIGHT-001',
        'detail_location_id' => 2,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);

    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 31,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'description' => 'Weight measurement',
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => 'ASSET-9',
            'max_capacity' => 1000,
            'max_capacity_unit' => 'g',
            'resolution' => 0.1,
            'resolution_unit' => 'g',
            'brand' => 'Prototype Brand',
            'model' => 'Prototype Model',
        ],
        [
            'instrument_type_id' => 32,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
    ]);

    $response = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));

    $response
        ->assertSee('Instrument Identity')
        ->assertSee('Inactive')
        ->assertSee('Sodiline')
        ->assertDontSee('Prototype instrument')
        ->assertSee('Plant A')
        ->assertSee('Line 2')
        ->assertSee('Weight')
        ->assertSee('WEIGHT-001')
        ->assertSee('ASSET-9')
        ->assertSee('Prototype Brand')
        ->assertSee('Prototype Model')
        ->assertSee('1000 g')
        ->assertSee('0.1 g')
        ->assertDontSee('Weight measurement')
        ->assertDontSee('Description')
        ->assertDontSee('DIA-002')
        ->assertSee('Manage Identity')
        ->assertSee('Manage Test Components')
        ->assertSee('Manage Standards')
        ->assertSee('View All')
        ->assertSee('ui-button-export')
        ->assertSee('No calibration history found.');
});

it('allows Viewer to open instrument detail read-only', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();
    actingAsRole(ApplicationRoleName::Viewer);

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]))
        ->assertOk()
        ->assertSee('Instrument Identity')
        ->assertSee('Sodiline')
        ->assertDontSee('Manage Identity')
        ->assertDontSee('Manage Test Components')
        ->assertDontSee('Manage Standards');
});

it('edits instrument identity including the instrument type name', function () {
    createInstrumentDetailTestTables();

    DB::table('location')->insert([
        'location_id' => 1,
        'location_name' => 'Plant A',
    ]);
    DB::table('detail_location')->insert([
        'detail_location_id' => 2,
        'location_id' => 1,
        'detail_location_name' => 'Line 2',
    ]);
    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'is_active' => true,
        'serial_number' => 'OLD-001',
        'detail_location_id' => 2,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'asset_number' => 'ASSET-9',
        'max_capacity' => 1000,
        'max_capacity_unit' => 'g',
        'resolution' => 0.1,
        'resolution_unit' => 'g',
        'brand' => 'Prototype Brand',
        'model' => 'Prototype Model',
        'created_at' => '2026-10-07 09:17:33',
    ]);

    Livewire::test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->call('startEditingIdentity')
        ->set('editIsActive', false)
        ->set('editInstrumentName', 'Sodiline Updated')
        ->set('editInstrumentType', 'Updated Weight')
        ->set('editSerialNumber', 'NEW-001')
        ->set('editAssetNumber', 'ASSET-10')
        ->set('editBrand', 'Updated Brand')
        ->set('editModel', 'Updated Model')
        ->set('editMaxCapacity', '1200')
        ->set('editMaxCapacityUnit', 'kg')
        ->set('editResolution', '0.01')
        ->set('editResolutionUnit', 'kg')
        ->call('saveIdentity')
        ->assertSet('editingIdentity', false)
        ->assertHasNoErrors();

    expect(DB::table('instrument')->where('instrument_id', 3)->first())
        ->instrument_name->toBe('Sodiline Updated')
        ->serial_number->toBe('NEW-001')
        ->is_active->toBe(0);
    expect(DB::table('instrument_type')->where('instrument_type_id', 31)->first())
        ->type_name->toBe('Updated Weight')
        ->asset_number->toBe('ASSET-10')
        ->brand->toBe('Updated Brand')
        ->max_capacity->toBe(1200);
});

it('prevents Viewer from changing instrument status', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();
    actingAsRole(ApplicationRoleName::Viewer);

    Livewire::test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->call('startEditingIdentity')
        ->assertForbidden();

    expect(DB::table('instrument')->where('instrument_id', 3)->value('is_active'))->toBe(1);
});

it('hydrates the identity modal status baseline from the persisted instrument', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();
    DB::table('instrument')->where('instrument_id', 3)->update(['is_active' => false]);

    Livewire::test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->call('startEditingIdentity')
        ->assertSet('editIsActive', false)
        ->assertSee('data-identity-field data-initial-value="0"', false);
});

it('opens the first instrument type from the instrument address', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => 2,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);

    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 32,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'serial_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
        [
            'instrument_type_id' => 31,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'serial_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
    ]);

    $this->get(route('instruments.show', 3))
        ->assertRedirect(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));
});

it('shows a dash when a calibration has no due date', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => 2,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);

    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);
    DB::table('calibration')->insert([
        'calibration_id' => 103,
        'instrument_id' => 3,
        'calibration_provider_id' => 1,
        'calibration_number' => 'CAL-NO-DUE',
        'calibration_date' => '2026-10-07',
        'calibration_due' => null,
        'calibration_method' => 'EXTERNAL',
        'calibration_result' => 'PASS',
        'certificate_number' => 'CERT-NO-DUE',
        'remarks' => 'Due date unavailable',
        'created_at' => '2026-10-07 09:00:00',
        'updated_at' => '2026-10-07 09:00:00',
        'action_date' => null,
        'resume' => null,
        'customer_id' => 1,
    ]);

    $response = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));

    $response
        ->assertSeeInOrder(['Calibration Date', 'Calibration Due', 'Status', 'Remarks'])
        ->assertSee('2026-10-07')
        ->assertSee('Due date unavailable')
        ->assertDontSee('CAL-NO-DUE')
        ->assertDontSee('On Track')
        ->assertDontSee('Overdue');
});

it('lists instrument calibrations from the newest date on every type', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => null,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 31,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'serial_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
        [
            'instrument_type_id' => 32,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'serial_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
    ]);
    DB::table('calibration')->insert([
        [
            'calibration_id' => 101,
            'instrument_id' => 3,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-OLD-001',
            'calibration_date' => '2025-10-21',
            'calibration_due' => '2026-10-21',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => 'Older calibration',
            'created_at' => '2025-10-21 09:00:00',
            'updated_at' => '2025-10-21 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
        [
            'calibration_id' => 102,
            'instrument_id' => 3,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-NEW-001',
            'calibration_date' => '2026-10-07',
            'calibration_due' => '2027-10-07',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => 'Newer calibration',
            'created_at' => '2026-10-07 09:00:00',
            'updated_at' => '2026-10-07 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
    ]);

    $this->travelTo('2027-01-01');

    $weight = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));
    $diameter = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 32]));

    $weight
        ->assertSeeInOrder(['2026-10-07', '2027-10-07', 'On Track', 'Newer calibration', '2025-10-21', '2026-10-21', 'Overdue', 'Older calibration'])
        ->assertDontSee('CAL-NEW-001');
    $diameter->assertSeeInOrder(['Newer calibration', 'Older calibration']);
});

it('shows five calibration history rows and continues on the next page', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => null,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);

    $rows = [];

    foreach (range(1, 6) as $number) {
        $rows[] = [
            'calibration_id' => 200 + $number,
            'instrument_id' => 3,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-PAGE-'.$number,
            'calibration_date' => sprintf('2026-06-%02d', $number),
            'calibration_due' => sprintf('2027-06-%02d', $number),
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => 'History '.$number,
            'created_at' => '2026-06-01 09:00:00',
            'updated_at' => '2026-06-01 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ];
    }

    DB::table('calibration')->insert($rows);

    $firstPage = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));
    $secondPage = $this->get(route('instruments.types.show', [
        'instrument' => 3,
        'instrumentType' => 31,
        'page' => 2,
    ]));

    $firstPage
        ->assertSeeInOrder(['History 6', 'History 5', 'History 4', 'History 3', 'History 2'])
        ->assertDontSee('History 1');
    $secondPage
        ->assertSee('History 1')
        ->assertDontSee('History 6');
});

it('clamps a stale instrument calibration history page', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => null,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);
    DB::table('calibration')->insert([
        'calibration_id' => 201,
        'instrument_id' => 3,
        'calibration_provider_id' => 1,
        'calibration_number' => 'CAL-STALE-1',
        'calibration_date' => '2026-06-01',
        'calibration_due' => '2027-06-01',
        'calibration_method' => 'EXTERNAL',
        'calibration_result' => 'PASS',
        'created_at' => '2026-06-01 09:00:00',
        'updated_at' => '2026-06-01 09:00:00',
    ]);

    Livewire::withQueryParams(['page' => 999])
        ->test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->assertSet('paginators.page', 1)
        ->assertSee('2026-06-01');
});

it('omits in-progress and cancelled sessions from calibration history', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => null,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);
    DB::table('calibration')->insert([
        [
            'calibration_id' => 301,
            'instrument_id' => 3,
            'instrument_type_id' => 31,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-DONE',
            'calibration_date' => '2026-06-01',
            'calibration_due' => '2027-06-01',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => 'Finished work',
            'session_status' => 'completed',
            'created_at' => '2026-06-01 09:00:00',
            'updated_at' => '2026-06-01 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
        [
            'calibration_id' => 302,
            'instrument_id' => 3,
            'instrument_type_id' => 31,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-OPEN',
            'calibration_date' => '2026-10-01',
            'calibration_due' => '2027-10-01',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => null,
            'certificate_number' => null,
            'remarks' => 'Open session',
            'session_status' => 'in_progress',
            'created_at' => '2026-10-01 09:00:00',
            'updated_at' => '2026-10-01 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
        [
            'calibration_id' => 303,
            'instrument_id' => 3,
            'instrument_type_id' => 31,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-STOP',
            'calibration_date' => '2026-09-01',
            'calibration_due' => '2027-09-01',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => null,
            'certificate_number' => null,
            'remarks' => 'Cancelled work',
            'session_status' => 'cancelled',
            'created_at' => '2026-09-01 09:00:00',
            'updated_at' => '2026-09-01 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
    ]);

    $response = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));

    $response
        ->assertSee('Finished work')
        ->assertDontSee('Open session')
        ->assertDontSee('Cancelled work');
});

it('returns not found when the type belongs to another instrument', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        [
            'instrument_id' => 3,
            'instrument_name' => 'Sodiline',
            'detail_location_id' => null,
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
        ],
        [
            'instrument_id' => 4,
            'instrument_name' => 'Gauge',
            'detail_location_id' => null,
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
        ],
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 40,
        'instrument_id' => 4,
        'type_name' => 'Weight',
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 40]))
        ->assertNotFound();
});

it('links each instrument name to its detail page', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => 2,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);

    $response = $this->get(route('instruments.index'));

    $response->assertSee('href="'.route('instruments.show', 3).'?nav_state=', false);
});

it('restores instrument list state from the detail back link without raw query values', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();

    $navigationToken = app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        [
            'search' => 'Gauge',
            'location' => '1',
            'status' => 'inactive',
            'per_page' => 25,
            'page' => 3,
        ],
    );

    Livewire::withQueryParams(['nav_state' => $navigationToken])
        ->test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->assertSee('href="'.e(route('instruments.index', ['nav_state' => $navigationToken])).'"', false)
        ->assertDontSee('Gauge', false)
        ->assertDontSee('return_search', false)
        ->assertDontSee('return_location', false)
        ->assertDontSee('return_status', false)
        ->assertDontSee('return_per_page', false)
        ->assertDontSee('return_page', false);
});

it('does not fork the Instruments context across repeated detail-to-back round trips', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();

    $navigationToken = app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => 'Gauge', 'page' => 1],
    );

    foreach (range(1, 10) as $roundTrip) {
        Livewire::withQueryParams(['nav_state' => $navigationToken])
            ->test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31]);
        Livewire::withQueryParams(['nav_state' => $navigationToken])
            ->test('pages::instruments');
    }

    $contextFiles = File::files($this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'contexts');
    $contexts = json_decode(File::get($contextFiles[0]->getPathname()), true, 512, JSON_THROW_ON_ERROR);
    $instrumentContexts = array_filter(
        $contexts,
        static fn (array $context): bool => ($context['context'] ?? null) === NavigationStateStore::CONTEXT_INSTRUMENTS,
    );

    expect($instrumentContexts)->toHaveCount(1)
        ->and(array_key_first($instrumentContexts))->toBe($navigationToken);
});

it('falls back to the plain Instruments route for an invalid navigation token', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();

    Livewire::withQueryParams([
        'nav_state' => str_repeat('a', 64),
        'return_search' => 'Legacy Secret',
    ])
        ->test('pages::instruments.show', ['instrument' => 3, 'instrumentType' => 31])
        ->assertSee('href="'.e(route('instruments.index')).'"', false)
        ->assertDontSee('nav_state=', false)
        ->assertDontSee('Legacy Secret', false)
        ->assertDontSee('return_search', false);
});

it('shows only the selected type test components in profile and point order', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'serial_number' => 'SODI-001',
        'detail_location_id' => null,
        'description' => null,
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 31,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => 'ASSET-9',
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
        [
            'instrument_type_id' => 32,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'description' => null,
            'created_at' => '2026-10-07 09:17:33',
            'asset_number' => null,
            'max_capacity' => null,
            'max_capacity_unit' => null,
            'resolution' => null,
            'resolution_unit' => null,
            'brand' => null,
            'model' => null,
        ],
    ]);
    DB::table('test_profile')->insert([
        [
            'test_profile_id' => 2,
            'instrument_type_id' => 31,
            'profile_name' => 'Weight Check',
            'display_title' => 'Weight Check',
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_profile_id' => 1,
            'instrument_type_id' => 31,
            'profile_name' => 'Weight Calibration',
            'display_title' => 'Weight Calibration',
            'description' => 'Hidden profile description',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_profile_id' => 3,
            'instrument_type_id' => 31,
            'profile_name' => 'Spare Profile',
            'display_title' => 'Spare Profile',
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_profile_id' => 4,
            'instrument_type_id' => 32,
            'profile_name' => 'Diameter Calibration',
            'display_title' => 'Diameter Calibration',
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);
    DB::table('test_point')->insert([
        [
            'test_point_id' => 10,
            'test_profile_id' => 1,
            'point_order' => 2,
            'nominal_value' => 500,
            'unit' => 'g',
            'tolerance_plus' => 0.2,
            'tolerance_minus' => -0.2,
            'description' => 'Later point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 30,
            'test_profile_id' => 1,
            'point_order' => 1,
            'nominal_value' => 100,
            'unit' => 'g',
            'tolerance_plus' => null,
            'tolerance_minus' => null,
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 20,
            'test_profile_id' => 1,
            'point_order' => 1,
            'nominal_value' => 250,
            'unit' => 'g',
            'tolerance_plus' => 0.1,
            'tolerance_minus' => -0.1,
            'description' => 'First point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 40,
            'test_profile_id' => 2,
            'point_order' => 1,
            'nominal_value' => 900,
            'unit' => 'g',
            'tolerance_plus' => null,
            'tolerance_minus' => null,
            'description' => 'Check point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 50,
            'test_profile_id' => 4,
            'point_order' => 1,
            'nominal_value' => 77,
            'unit' => 'mm',
            'tolerance_plus' => 0.01,
            'tolerance_minus' => -0.01,
            'description' => 'Diameter point',
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);
    DB::table('calibration')->insert([
        'calibration_id' => 8,
        'instrument_id' => 3,
        'calibration_provider_id' => 1,
        'calibration_number' => 'CAL-SHARED',
        'calibration_date' => '2026-06-12',
        'calibration_due' => '2027-06-12',
        'calibration_method' => 'EXTERNAL',
        'calibration_result' => 'PASS',
        'certificate_number' => null,
        'remarks' => 'Shared history note',
        'created_at' => '2026-06-12 09:00:00',
        'updated_at' => '2026-06-12 09:00:00',
        'action_date' => null,
        'resume' => null,
        'customer_id' => null,
    ]);

    $weight = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));
    $diameter = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 32]));

    $weight
        ->assertSee('Instrument Identity')
        ->assertSee('SODI-001')
        ->assertSee('ASSET-9')
        ->assertDontSee('DIA-002')
        ->assertDontSee('Hidden profile description')
        ->assertSeeInOrder([
            'Weight Calibration',
            '250',
            'First point',
            '100',
            '500',
            'Later point',
            'Weight Check',
            '900',
            'Check point',
            'Spare Profile',
            'No test points yet.',
        ])
        ->assertSee('Manage Test Components')
        ->assertDontSee('Add Test Table')
        ->assertDontSee('Manage Columns')
        ->assertDontSee('Add Row')
        ->assertDontSee('Diameter Calibration')
        ->assertDontSee('Diameter point')
        ->assertSee('Shared history note')
        ->assertSee('2026-06-12');
    $diameter
        ->assertSeeInOrder(['77', 'mm', 'Diameter point'])
        ->assertSee('Manage Test Components')
        ->assertDontSee('Weight Calibration')
        ->assertDontSee('Weight Check')
        ->assertDontSee('Spare Profile')
        ->assertDontSee('First point')
        ->assertSee('Shared history note')
        ->assertSee('2026-06-12')
        ->assertSee('SODI-001')
        ->assertDontSee('WEIGHT-001');
});

it('shows an empty test component state without a profile', function () {
    createInstrumentDetailTestTables();

    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => null,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 31,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'description' => 'Weight measurement',
        'created_at' => '2026-10-07 09:17:33',
        'asset_number' => null,
        'serial_number' => null,
        'max_capacity' => null,
        'max_capacity_unit' => null,
        'resolution' => null,
        'resolution_unit' => null,
        'brand' => null,
        'model' => null,
    ]);

    $response = $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]));

    $response
        ->assertSee('Instrument Identity')
        ->assertSee('Sodiline')
        ->assertSee('Weight')
        ->assertDontSee('Prototype instrument')
        ->assertDontSee('Weight measurement')
        ->assertSee('No test components found.')
        ->assertSee('Manage Test Components')
        ->assertSee('Standard(s) Used')
        ->assertSee('No standards assigned.')
        ->assertSee('Manage Standards')
        ->assertSee('No calibration history found.')
        ->assertDontSee('Standards Used')
        ->assertDontSee('Add Test Table');
});

it('shows dynamic test columns read-only on the instrument detail page', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();

    DB::table('test_profile')->insert([
        [
            'test_profile_id' => 1,
            'instrument_type_id' => 31,
            'profile_name' => 'Dynamic Profile',
            'display_title' => 'Dynamic table',
            'description' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_profile_id' => 2,
            'instrument_type_id' => 31,
            'profile_name' => 'Legacy Profile',
            'display_title' => 'Legacy table',
            'description' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
    ]);
    DB::table('test_point')->insert([
        [
            'test_point_id' => 20,
            'test_profile_id' => 1,
            'point_order' => 2,
            'nominal_value' => 500,
            'unit' => 'g',
            'tolerance_plus' => 0.2,
            'tolerance_minus' => -0.2,
            'description' => 'Hidden dynamic point',
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_point_id' => 10,
            'test_profile_id' => 1,
            'point_order' => 1,
            'nominal_value' => 100,
            'unit' => 'g',
            'tolerance_plus' => 0.1,
            'tolerance_minus' => -0.1,
            'description' => 'First dynamic point',
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_point_id' => 30,
            'test_profile_id' => 2,
            'point_order' => 1,
            'nominal_value' => 77,
            'unit' => 'mm',
            'tolerance_plus' => 0.01,
            'tolerance_minus' => -0.01,
            'description' => 'Legacy point',
            'created_at' => '2026-10-14 09:00:00',
        ],
    ]);
    DB::table('test_column')->insert([
        [
            'test_column_id' => 4,
            'test_profile_id' => 1,
            'column_key' => 'error_value',
            'column_label' => 'Error',
            'column_order' => 4,
            'data_type' => 'numeric',
            'value_source' => 'calculated',
            'unit' => 'g',
            'display_scale' => null,
            'formula_code' => 'deviation',
            'formula_inputs' => '["setpoint","reading"]',
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_column_id' => 2,
            'test_profile_id' => 1,
            'column_key' => 'setpoint',
            'column_label' => 'Setpoint',
            'column_order' => 2,
            'data_type' => 'numeric',
            'value_source' => 'template',
            'unit' => 'g',
            'display_scale' => null,
            'formula_code' => null,
            'formula_inputs' => '[]',
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_column_id' => 1,
            'test_profile_id' => 1,
            'column_key' => 'note',
            'column_label' => 'Note',
            'column_order' => 1,
            'data_type' => 'text',
            'value_source' => 'template',
            'unit' => null,
            'display_scale' => null,
            'formula_code' => null,
            'formula_inputs' => '[]',
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_column_id' => 3,
            'test_profile_id' => 1,
            'column_key' => 'reading',
            'column_label' => 'Reading',
            'column_order' => 3,
            'data_type' => 'numeric',
            'value_source' => 'engineer',
            'unit' => 'g',
            'display_scale' => 3,
            'formula_code' => null,
            'formula_inputs' => '[]',
            'created_at' => '2026-10-14 09:00:00',
        ],
    ]);
    DB::table('test_point_value')->insert([
        [
            'test_point_value_id' => 1,
            'test_profile_id' => 1,
            'test_point_id' => 10,
            'test_column_id' => 2,
            'numeric_value' => 10.5,
            'text_value' => null,
            'unit' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_point_value_id' => 2,
            'test_profile_id' => 1,
            'test_point_id' => 10,
            'test_column_id' => 1,
            'numeric_value' => null,
            'text_value' => 'stable-note',
            'unit' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_point_value_id' => 3,
            'test_profile_id' => 1,
            'test_point_id' => 20,
            'test_column_id' => 1,
            'numeric_value' => null,
            'text_value' => 'second-note',
            'unit' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
        [
            'test_point_value_id' => 4,
            'test_profile_id' => 1,
            'test_point_id' => 10,
            'test_column_id' => 3,
            'numeric_value' => 99.25,
            'text_value' => null,
            'unit' => null,
            'created_at' => '2026-10-14 09:00:00',
        ],
    ]);

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]))
        ->assertSee('Manage Test Components')
        ->assertDontSee('Manage Columns')
        ->assertDontSee('Add Row')
        ->assertSeeInOrder([
            'Dynamic table',
            'Note',
            'Setpoint',
            'Reading',
            'Error',
            'stable-note',
            '10.5',
            'second-note',
            'Legacy table',
            'Point',
            'Nominal',
            '+Tol',
            'Legacy point',
        ])
        ->assertDontSee('99.25')
        ->assertDontSee('Hidden dynamic point')
        ->assertDontSee('First dynamic point');
});

it('returns not found for an unknown instrument', function () {
    createInstrumentDetailTestTables();

    $response = $this->get(route('instruments.show', 999));

    $response->assertNotFound();
});

it('shows only the active version on instrument detail when a draft also exists', function () {
    createInstrumentDetailTestTables();
    insertTwoVersionTestTable();

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]))
        ->assertSee('Active Voltage')
        ->assertSee('active-cell-100')
        ->assertDontSee('Draft Current')
        ->assertDontSee('draft-cell-200')
        ->assertDontSee('This test table has not been published yet.')
        ->assertDontSee('Manage Columns')
        ->assertSee('Instrument Identity');
});

it('marks an unpublished draft on instrument detail when no active version exists', function () {
    createInstrumentDetailTestTables();
    insertDynamicRowFixture();

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]))
        ->assertSee('This test table has not been published yet.')
        ->assertSee('Standard Value')
        ->assertDontSee('Manage Columns');
});

it('still shows test components when the versioning catalog is not installed', function () {
    createInstrumentDetailTestTables(withVersioning: false);
    insertInstrumentDetailSubject();

    DB::table('test_profile')->insert([
        'test_profile_id' => 1,
        'instrument_type_id' => 31,
        'profile_name' => 'Main Test',
        'display_title' => null,
        'description' => null,
        'created_at' => '2026-10-14 09:00:00',
    ]);
    DB::table('test_column')->insert([
        'test_column_id' => 1,
        'test_profile_id' => 1,
        'column_key' => 'note',
        'column_label' => 'Legacy Note',
        'column_order' => 1,
        'data_type' => 'text',
        'value_source' => 'template',
        'unit' => null,
        'display_scale' => null,
        'formula_code' => null,
        'formula_inputs' => '[]',
        'created_at' => '2026-10-14 09:00:00',
    ]);

    $this->get(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 31]))
        ->assertSee('Legacy Note')
        ->assertDontSee('This test table has not been published yet.')
        ->assertSee('Instrument Identity');
});
