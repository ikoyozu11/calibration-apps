<?php

use App\Models\Calibration;
use App\Navigation\NavigationStateStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->navigationStateTestRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'instrumentsdesk-calibration-detail-'.bin2hex(random_bytes(6));
    config([
        'navigation_state.state_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'contexts',
        'navigation_state.lock_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'locks',
    ]);
});

afterEach(function (): void {
    File::deleteDirectory($this->navigationStateTestRoot);
});

function createCalibrationDetailTestTables(): void
{
    Schema::create('instrument', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_id')->primary();
        $table->string('instrument_name', 150);
        $table->string('serial_number')->nullable();
        $table->unsignedBigInteger('detail_location_id')->nullable();
        $table->text('description')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('instrument_type', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_type_id')->primary();
        $table->unsignedBigInteger('instrument_id');
        $table->string('type_name', 150);
        $table->text('description')->nullable();
        $table->timestamp('created_at');
        $table->string('asset_number')->nullable();
        $table->string('serial_number')->nullable();
        $table->decimal('max_capacity')->nullable();
        $table->string('max_capacity_unit')->nullable();
        $table->decimal('resolution')->nullable();
        $table->string('resolution_unit')->nullable();
        $table->string('brand')->nullable();
        $table->string('model')->nullable();
        addInstrumentTypeIntervalColumn($table);
    });

    Schema::create('calibration', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_id')->primary();
        $table->unsignedBigInteger('instrument_id');
        $table->unsignedBigInteger('calibration_provider_id');
        $table->string('calibration_number', 100);
        $table->date('calibration_date')->nullable();
        $table->date('calibration_due')->nullable();
        $table->string('calibration_method', 20);
        $table->string('calibration_result', 20)->nullable();
        $table->string('certificate_number', 100)->nullable();
        $table->text('remarks')->nullable();
        $table->timestamps();
        $table->date('action_date')->nullable();
        $table->text('resume')->nullable();
        $table->unsignedBigInteger('customer_id')->nullable();
        $table->string('external_vendor_name', 255)->nullable();
        addCalibrationSessionColumns($table);
    });

    Schema::create('calibration_scope', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_scope_id')->primary();
        $table->unsignedBigInteger('calibration_id');
        $table->unsignedBigInteger('instrument_type_id');
        $table->unsignedBigInteger('test_profile_id')->nullable();
        $table->unsignedBigInteger('test_profile_version_id')->nullable();
        $table->json('test_table_snapshot')->nullable();
        $table->integer('scope_order');
        $table->text('remarks')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('test_profile', function (Blueprint $table): void {
        $table->unsignedBigInteger('test_profile_id')->primary();
        $table->unsignedBigInteger('instrument_type_id');
        $table->string('profile_name', 150);
        $table->text('description')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('test_point', function (Blueprint $table): void {
        $table->unsignedBigInteger('test_point_id')->primary();
        $table->unsignedBigInteger('test_profile_id');
        $table->integer('point_order');
        $table->decimal('nominal_value', 18, 6)->nullable();
        $table->string('unit', 50)->nullable();
        $table->decimal('tolerance_plus', 18, 6)->nullable();
        $table->decimal('tolerance_minus', 18, 6)->nullable();
        $table->text('description')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('calibration_test_result', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_test_result_id')->primary();
        $table->unsignedBigInteger('calibration_scope_id');
        $table->unsignedBigInteger('test_point_id');
        $table->string('result_status', 20)->nullable();
        $table->text('remarks')->nullable();
        $table->timestamp('created_at');
        $table->decimal('standard_value', 18, 6)->nullable();
        $table->decimal('average_value', 18, 6)->nullable();
        $table->decimal('correction_value', 18, 6)->nullable();
    });

    Schema::create('calibration_reading', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_reading_id')->primary();
        $table->unsignedBigInteger('calibration_test_result_id');
        $table->integer('reading_order');
        $table->decimal('reference_value', 18, 6)->nullable();
        $table->decimal('instrument_value', 18, 6)->nullable();
        $table->decimal('error_value', 18, 6)->nullable();
        $table->decimal('uncertainty_value', 18, 6)->nullable();
        $table->string('unit', 50)->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('calibration_result_value', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_result_value_id')->primary();
        $table->unsignedBigInteger('calibration_test_result_id');
        $table->string('column_key', 63);
        $table->string('value_source', 20);
        $table->string('data_type', 20);
        $table->string('numeric_value')->nullable();
        $table->string('text_value')->nullable();
        $table->string('unit')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('calibration_environment', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_environment_id')->primary();
        $table->unsignedBigInteger('calibration_id');
        $table->decimal('temperature_value', 10, 3)->nullable();
        $table->string('temperature_unit', 20)->nullable();
        $table->decimal('humidity_value', 10, 3)->nullable();
        $table->string('humidity_unit', 20)->nullable();
        $table->decimal('pressure_value', 12, 3)->nullable();
        $table->string('pressure_unit', 20)->nullable();
        $table->text('remarks')->nullable();
        $table->timestamp('created_at');
    });

    Schema::create('calibration_activity', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_activity_id')->primary();
        $table->unsignedBigInteger('calibration_id');
        $table->unsignedBigInteger('activity_id')->nullable();
        $table->string('activity_type', 100);
        $table->text('activity_description')->nullable();
        $table->string('activity_result', 100)->nullable();
        $table->integer('activity_order');
        $table->timestamp('created_at');
    });

    Schema::create('calibration_standard_usage', function (Blueprint $table): void {
        $table->unsignedBigInteger('calibration_standard_usage_id')->primary();
        $table->unsignedBigInteger('calibration_id');
        $table->unsignedBigInteger('standard_instrument_id');
        $table->unsignedBigInteger('standard_id')->nullable();
        $table->integer('usage_order');
        $table->string('usage_purpose', 150)->nullable();
        $table->text('remarks')->nullable();
        $table->timestamp('created_at');
        $table->string('standard_range')->nullable();
        $table->string('standard_unit')->nullable();
        $table->string('snapshot_standard_code')->nullable();
        $table->string('snapshot_instrument_name')->nullable();
        $table->string('snapshot_type_specification')->nullable();
        $table->string('snapshot_serial_number')->nullable();
    });
}

function insertCalibrationDetailInstrument(): void
{
    DB::table('instrument')->insert([
        'instrument_id' => 3,
        'instrument_name' => 'Sodiline',
        'detail_location_id' => 2,
        'description' => 'Prototype instrument',
        'created_at' => '2026-10-07 09:17:33',
    ]);
}

function insertCalibrationDetailCalibration(
    ?string $calibrationDue = '2027-06-12',
    string $calibrationMethod = Calibration::METHOD_EXTERNAL,
): void {
    DB::table('calibration')->insert([
        'calibration_id' => 3,
        'instrument_id' => 3,
        'calibration_provider_id' => 1,
        'calibration_number' => 'CAL-PROT-0001',
        'calibration_date' => '2026-06-12',
        'calibration_due' => $calibrationDue,
        'calibration_method' => $calibrationMethod,
        'calibration_result' => 'PASS',
        'certificate_number' => 'CERT-PROT-0001',
        'remarks' => 'Data sementara untuk prototype',
        'created_at' => '2026-06-12 09:00:00',
        'updated_at' => '2026-06-12 09:00:00',
        'action_date' => null,
        'resume' => 'Instrument working properly',
        'customer_id' => 1,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @return array<string, mixed>
 */
function calibrationDetailSnapshot(
    array $rows,
    int $profileId = 2,
    string $profileName = 'Weight Calibration',
    int $profileVersionId = 20,
): array {
    return [
        'schema_version' => 2,
        'captured_at' => '2026-10-08T01:00:00Z',
        'duration_format' => 'hh:mm:ss',
        'test_profile_id' => $profileId,
        'test_profile_version_id' => $profileVersionId,
        'version_number' => 1,
        'profile_name' => $profileName,
        'display_title' => $profileName,
        'description' => null,
        'columns' => [
            [
                'column_key' => 'nominal',
                'column_label' => 'Nominal',
                'column_order' => 1,
                'data_type' => 'numeric',
                'value_source' => 'template',
                'unit' => 'g',
                'display_scale' => 3,
                'formula_code' => null,
                'formula_inputs' => [],
                'completion_rule' => 'required',
            ],
            [
                'column_key' => 'reading',
                'column_label' => 'Reading',
                'column_order' => 2,
                'data_type' => 'numeric',
                'value_source' => 'engineer',
                'unit' => 'g',
                'display_scale' => 3,
                'formula_code' => null,
                'formula_inputs' => [],
                'completion_rule' => 'required',
            ],
        ],
        'rows' => $rows,
    ];
}

it('renders the approved external detail presentation without legacy scope markup', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration();

    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 5,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'instrument_type_id' => 6,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'instrument_type_id' => 7,
            'instrument_id' => 3,
            'type_name' => 'PD',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'instrument_type_id' => 8,
            'instrument_id' => 3,
            'type_name' => 'Unprofiled Type',
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('test_profile')->insert([
        [
            'test_profile_id' => 2,
            'instrument_type_id' => 5,
            'profile_name' => 'Weight Calibration',
            'description' => 'Weight profile',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_profile_id' => 3,
            'instrument_type_id' => 6,
            'profile_name' => 'Diameter Calibration',
            'description' => 'Diameter profile',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_profile_id' => 7,
            'instrument_type_id' => 7,
            'profile_name' => 'PD Calibration',
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('calibration_scope')->insert([
        [
            'calibration_scope_id' => 203,
            'calibration_id' => 3,
            'instrument_type_id' => 7,
            'test_profile_id' => 7,
            'scope_order' => 3,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_scope_id' => 201,
            'calibration_id' => 3,
            'instrument_type_id' => 5,
            'test_profile_id' => 2,
            'scope_order' => 1,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_scope_id' => 202,
            'calibration_id' => 3,
            'instrument_type_id' => 6,
            'test_profile_id' => 3,
            'scope_order' => 2,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_scope_id' => 204,
            'calibration_id' => 3,
            'instrument_type_id' => 8,
            'test_profile_id' => null,
            'scope_order' => 4,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('test_point')->insert([
        [
            'test_point_id' => 302,
            'test_profile_id' => 2,
            'point_order' => 2,
            'nominal_value' => '500.250000',
            'unit' => 'g',
            'tolerance_plus' => '0.200000',
            'tolerance_minus' => '0.200000',
            'description' => 'Second weight point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 301,
            'test_profile_id' => 2,
            'point_order' => 1,
            'nominal_value' => '100.125000',
            'unit' => 'g',
            'tolerance_plus' => '0.100000',
            'tolerance_minus' => '0.100000',
            'description' => 'First weight point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 303,
            'test_profile_id' => 2,
            'point_order' => 3,
            'nominal_value' => '999.123456',
            'unit' => 'g',
            'tolerance_plus' => null,
            'tolerance_minus' => null,
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 304,
            'test_profile_id' => 3,
            'point_order' => 1,
            'nominal_value' => '10.500000',
            'unit' => 'mm',
            'tolerance_plus' => '0.010000',
            'tolerance_minus' => '0.020000',
            'description' => 'Diameter point',
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    $this->travelTo(Carbon::parse('2026-10-08'));

    Model::preventLazyLoading();

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertOk()
        ->assertSee('Calibration Detail')
        ->assertSee('Calibration Information')
        ->assertSee('CAL-PROT-0001')
        ->assertSee('2026-06-12')
        ->assertSee('2027-06-12')
        ->assertSee('EXTERNAL')
        ->assertSee('Completed')
        ->assertSee('Instrument working properly')
        ->assertSee('On Track')
        ->assertSee('Resume')
        ->assertDontSee('Calibration Scope')
        ->assertDontSee('Test Profile:')
        ->assertDontSee('Test Components')
        ->assertDontSee('environment-heading')
        ->assertDontSee('activity-heading')
        ->assertDontSee('standard-used-heading');

    $response
        ->assertOk();

    $certificateTab = $this->get(route('calibrations.show', ['calibration' => 3, 'tab' => 'certificate']));

    $certificateTab
        ->assertOk()
        ->assertSee('Calibration Detail')
        ->assertDontSee('External Certificate PDF')
        ->assertSee('Calibration Information');
});

it('handles an unprofiled scope without rendering obsolete scope markup', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration();

    DB::table('instrument_type')->insert([
        'instrument_type_id' => 8,
        'instrument_id' => 3,
        'type_name' => 'Unprofiled Type',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('calibration_scope')->insert([
        'calibration_scope_id' => 204,
        'calibration_id' => 3,
        'instrument_type_id' => 8,
        'test_profile_id' => null,
        'scope_order' => 1,
        'remarks' => null,
        'created_at' => '2026-06-12 09:00:00',
    ]);

    Model::preventLazyLoading();

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertOk()
        ->assertSee('Calibration Detail')
        ->assertDontSee('Calibration Scope')
        ->assertDontSee('Unprofiled Type')
        ->assertDontSee('Test Profile:')
        ->assertDontSee('No test points found.');
});

it('renders an empty state when a test profile has no test points', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration(calibrationMethod: Calibration::METHOD_INTERNAL);

    DB::table('instrument_type')->insert([
        'instrument_type_id' => 7,
        'instrument_id' => 3,
        'type_name' => 'PD',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('test_profile')->insert([
        'test_profile_id' => 7,
        'instrument_type_id' => 7,
        'profile_name' => 'PD Calibration',
        'description' => null,
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('calibration_scope')->insert([
        'calibration_scope_id' => 203,
        'calibration_id' => 3,
        'instrument_type_id' => 7,
        'test_profile_id' => 7,
        'test_profile_version_id' => 70,
        'test_table_snapshot' => json_encode(calibrationDetailSnapshot([], 7, 'PD Calibration', 70), JSON_THROW_ON_ERROR),
        'scope_order' => 1,
        'remarks' => null,
        'created_at' => '2026-06-12 09:00:00',
    ]);

    Model::preventLazyLoading();

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertOk()
        ->assertSee('Test Results')
        ->assertSee('PD Calibration')
        ->assertSee('No frozen test points found.')
        ->assertDontSee('No test points found.');
});

it('renders stored snapshot test results in ordered rows', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration(calibrationMethod: Calibration::METHOD_INTERNAL);

    DB::table('instrument_type')->insert([
        'instrument_type_id' => 5,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('test_profile')->insert([
        'test_profile_id' => 2,
        'instrument_type_id' => 5,
        'profile_name' => 'Weight Calibration',
        'description' => 'Weight profile',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('calibration_scope')->insert([
        'calibration_scope_id' => 201,
        'calibration_id' => 3,
        'instrument_type_id' => 5,
        'test_profile_id' => 2,
        'test_profile_version_id' => 20,
        'test_table_snapshot' => json_encode(calibrationDetailSnapshot([
            [
                'test_point_id' => 301,
                'point_order' => 1,
                'nominal_value' => '100.125000',
                'unit' => 'g',
                'template_values' => [
                    'nominal' => ['numeric_value' => '100.125', 'text_value' => null, 'unit' => 'g'],
                ],
            ],
            [
                'test_point_id' => 302,
                'point_order' => 2,
                'nominal_value' => '500.250000',
                'unit' => 'g',
                'template_values' => [
                    'nominal' => ['numeric_value' => '500.25', 'text_value' => null, 'unit' => 'g'],
                ],
            ],
            [
                'test_point_id' => 303,
                'point_order' => 3,
                'nominal_value' => '999.123456',
                'unit' => 'g',
                'template_values' => [
                    'nominal' => ['numeric_value' => '999.123456', 'text_value' => null, 'unit' => 'g'],
                ],
            ],
        ]), JSON_THROW_ON_ERROR),
        'scope_order' => 1,
        'remarks' => null,
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('test_point')->insert([
        [
            'test_point_id' => 302,
            'test_profile_id' => 2,
            'point_order' => 2,
            'nominal_value' => '500.250000',
            'unit' => 'g',
            'tolerance_plus' => '0.200000',
            'tolerance_minus' => '0.200000',
            'description' => 'Second weight point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 301,
            'test_profile_id' => 2,
            'point_order' => 1,
            'nominal_value' => '100.125000',
            'unit' => 'g',
            'tolerance_plus' => '0.100000',
            'tolerance_minus' => '0.100000',
            'description' => 'First weight point',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'test_point_id' => 303,
            'test_profile_id' => 2,
            'point_order' => 3,
            'nominal_value' => '999.123456',
            'unit' => 'g',
            'tolerance_plus' => null,
            'tolerance_minus' => null,
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('calibration_test_result')->insert([
        [
            'calibration_test_result_id' => 902,
            'calibration_scope_id' => 201,
            'test_point_id' => 302,
            'result_status' => null,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
            'standard_value' => null,
            'average_value' => null,
            'correction_value' => null,
        ],
        [
            'calibration_test_result_id' => 901,
            'calibration_scope_id' => 201,
            'test_point_id' => 301,
            'result_status' => 'PASS',
            'remarks' => 'Weight result remark',
            'created_at' => '2026-06-12 09:00:00',
            'standard_value' => '100.125000',
            'average_value' => '100.250000',
            'correction_value' => '0.125000',
        ],
        [
            'calibration_test_result_id' => 903,
            'calibration_scope_id' => 201,
            'test_point_id' => 303,
            'result_status' => 'FAIL',
            'remarks' => 'Third result without readings',
            'created_at' => '2026-06-12 09:00:00',
            'standard_value' => '999.123456',
            'average_value' => '999.000000',
            'correction_value' => '-0.123456',
        ],
    ]);

    DB::table('calibration_result_value')->insert([
        [
            'calibration_result_value_id' => 1,
            'calibration_test_result_id' => 901,
            'column_key' => 'reading',
            'value_source' => 'engineer',
            'data_type' => 'numeric',
            'numeric_value' => '100.125',
            'text_value' => null,
            'unit' => 'g',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_result_value_id' => 2,
            'calibration_test_result_id' => 902,
            'column_key' => 'reading',
            'value_source' => 'engineer',
            'data_type' => 'numeric',
            'numeric_value' => '500.25',
            'text_value' => null,
            'unit' => 'g',
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('calibration_reading')->insert([
        [
            'calibration_reading_id' => 802,
            'calibration_test_result_id' => 901,
            'reading_order' => 2,
            'reference_value' => '100.000000',
            'instrument_value' => '100.222000',
            'error_value' => '0.222000',
            'uncertainty_value' => null,
            'unit' => 'g',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_reading_id' => 801,
            'calibration_test_result_id' => 901,
            'reading_order' => 1,
            'reference_value' => '111.111000',
            'instrument_value' => '111.222000',
            'error_value' => '0.111000',
            'uncertainty_value' => '0.009000',
            'unit' => 'g',
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    Model::preventLazyLoading();

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertOk()
        ->assertSee('Test Results')
        ->assertSee('Weight Calibration')
        ->assertSee('100.125')
        ->assertSeeInOrder([
            '100.125',
            '500.25',
            '999.123456',
        ]);
});

it('renders environment, ordered activities, and ordered standard usages', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration(calibrationMethod: Calibration::METHOD_INTERNAL);

    DB::table('instrument')->insert([
        [
            'instrument_id' => 6,
            'instrument_name' => 'Pressure Drop Standard A',
            'detail_location_id' => null,
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'instrument_id' => 7,
            'instrument_name' => 'Pressure Drop Standard B',
            'detail_location_id' => null,
            'description' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('calibration_environment')->insert([
        'calibration_environment_id' => 1,
        'calibration_id' => 3,
        'temperature_value' => '25.000',
        'temperature_unit' => '°C',
        'humidity_value' => '65.000',
        'humidity_unit' => '%',
        'pressure_value' => null,
        'pressure_unit' => null,
        'remarks' => 'Prototype environment data',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    DB::table('calibration_activity')->insert([
        [
            'calibration_activity_id' => 13,
            'calibration_id' => 3,
            'activity_type' => 'Verification',
            'activity_description' => 'Third activity description',
            'activity_result' => null,
            'activity_order' => 3,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_activity_id' => 11,
            'calibration_id' => 3,
            'activity_type' => 'Cleaning',
            'activity_description' => 'First activity description',
            'activity_result' => null,
            'activity_order' => 1,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_activity_id' => 12,
            'calibration_id' => 3,
            'activity_type' => 'Testing',
            'activity_description' => 'Second activity description',
            'activity_result' => 'Completed',
            'activity_order' => 2,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);

    DB::table('calibration_standard_usage')->insert([
        [
            'calibration_standard_usage_id' => 22,
            'calibration_id' => 3,
            'standard_instrument_id' => 7,
            'usage_order' => 2,
            'usage_purpose' => 'Pressure Drop',
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
            'standard_range' => '198.1',
            'standard_unit' => 'mmWG',
            'snapshot_standard_code' => 'STD-B',
            'snapshot_instrument_name' => 'Frozen Standard B',
            'snapshot_type_specification' => 'Class B',
            'snapshot_serial_number' => 'SN-B',
        ],
        [
            'calibration_standard_usage_id' => 21,
            'calibration_id' => 3,
            'standard_instrument_id' => 6,
            'usage_order' => 1,
            'usage_purpose' => 'Pressure Drop',
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
            'standard_range' => '99.0',
            'standard_unit' => 'mmWG',
            'snapshot_standard_code' => 'STD-A',
            'snapshot_instrument_name' => 'Frozen Standard A',
            'snapshot_type_specification' => 'Class A',
            'snapshot_serial_number' => 'SN-A',
        ],
    ]);

    Model::preventLazyLoading();

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertOk()
        ->assertSee('Environment')
        ->assertSee('Prototype environment data')
        ->assertSee('25')
        ->assertSee('°C')
        ->assertSee('65')
        ->assertSee('%')
        ->assertDontSee('No environment data found.')
        ->assertSee('Activity')
        ->assertSeeInOrder([
            'Cleaning',
            'Testing',
            'Verification',
        ])
        ->assertSee('Completed')
        ->assertSee('Standards Used')
        ->assertSeeInOrder([
            'Frozen Standard A',
            'Frozen Standard B',
        ])
        ->assertSee('Class A')
        ->assertSee('SN-A')
        ->assertDontSee('No activities recorded.')
        ->assertDontSee('No standards used.');
});

it('renders calibration status from its due date', function (?string $calibrationDue, ?string $expectedStatus, ?string $unexpectedStatus) {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration($calibrationDue);

    $this->travelTo(Carbon::parse('2026-10-08'));

    $response = $this->get(route('calibrations.show', 3));

    if (is_null($expectedStatus)) {
        $response
            ->assertDontSee('On Track')
            ->assertDontSee('Overdue');

        return;
    }

    $response
        ->assertSee($expectedStatus)
        ->assertDontSee($unexpectedStatus);
})->with([
    'future due date' => ['2027-06-12', 'On Track', 'Overdue'],
    'due today' => ['2026-10-08', 'On Track', 'Due Soon'],
    'past due date' => ['2025-06-12', 'Overdue', 'On Track'],
    'missing due date' => [null, null, null],
]);

it('shows only the types covered by the opened calibration', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    DB::table('instrument')->where('instrument_id', 3)->update(['serial_number' => 'WEIGHT-001']);

    DB::table('instrument_type')->insert([
        [
            'instrument_type_id' => 5,
            'instrument_id' => 3,
            'type_name' => 'Weight',
            'brand' => 'Sodim',
            'model' => 'PDV - PD',
            'asset_number' => 'ASSET-9',
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'instrument_type_id' => 6,
            'instrument_id' => 3,
            'type_name' => 'Diameter',
            'brand' => 'Other Brand',
            'model' => null,
            'asset_number' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
    ]);
    DB::table('calibration')->insert([
        [
            'calibration_id' => 3,
            'instrument_id' => 3,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-WEIGHT',
            'calibration_date' => '2026-06-12',
            'calibration_due' => '2027-06-12',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
            'updated_at' => '2026-06-12 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
        [
            'calibration_id' => 4,
            'instrument_id' => 3,
            'calibration_provider_id' => 1,
            'calibration_number' => 'CAL-DIAMETER',
            'calibration_date' => '2026-10-01',
            'calibration_due' => '2027-10-01',
            'calibration_method' => 'EXTERNAL',
            'calibration_result' => 'PASS',
            'certificate_number' => null,
            'remarks' => null,
            'created_at' => '2026-10-01 09:00:00',
            'updated_at' => '2026-10-01 09:00:00',
            'action_date' => null,
            'resume' => null,
            'customer_id' => null,
        ],
    ]);
    DB::table('calibration_scope')->insert([
        [
            'calibration_scope_id' => 1,
            'calibration_id' => 3,
            'instrument_type_id' => 5,
            'test_profile_id' => null,
            'scope_order' => 1,
            'remarks' => null,
            'created_at' => '2026-06-12 09:00:00',
        ],
        [
            'calibration_scope_id' => 2,
            'calibration_id' => 4,
            'instrument_type_id' => 6,
            'test_profile_id' => null,
            'scope_order' => 1,
            'remarks' => null,
            'created_at' => '2026-10-01 09:00:00',
        ],
    ]);

    $response = $this->get(route('calibrations.show', 3));

    $response
        ->assertSee('Back to Calibrations')
        ->assertSee('href="'.route('calibrations.index').'"', false)
        ->assertSee('Sodiline')
        ->assertSee('WEIGHT-001')
        ->assertDontSee('Diameter')
        ->assertDontSee('CAL-DIAMETER')
        ->assertDontSee('Calibration ID')
        ->assertDontSee('Due Soon');
});

it('returns not found for an unknown calibration', function () {
    createCalibrationDetailTestTables();

    $response = $this->get(route('calibrations.show', 999));

    $response->assertNotFound();
});

it('restores report and history state from opaque calibration detail links', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    insertCalibrationDetailCalibration();
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 5,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    $reportToken = app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_REPORTS,
        [
            'year' => 2026,
            'location' => 'Plant A',
            'search' => 'Gauge',
            'per_page' => 25,
            'page' => 3,
        ],
    );

    $reportResponse = Livewire::withQueryParams([
        'nav_state' => $reportToken,
    ])->test('pages::calibrations.show', [
        'calibration' => 3,
    ]);

    $reportResponse
        ->assertSee('href="'.e(route('calibrations.index', [
            'tab' => 'reports',
            'report_state' => $reportToken,
        ])).'"', false);

    $historyToken = app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_HISTORY,
        [
            'tab' => 'history',
            'year' => 2026,
            'status' => 'completed',
            'search' => 'Gauge',
            'per_page' => 25,
            'page' => 3,
        ],
    );

    $historyResponse = Livewire::withQueryParams([
        'nav_state' => $historyToken,
    ])->test('pages::calibrations.show', [
        'calibration' => 3,
    ]);

    $historyResponse
        ->assertSee('href="'.e(route('calibrations.index', [
            'tab' => 'history',
            'history_state' => $historyToken,
        ])).'"', false);
});

it('sends the instrument address to the first instrument type', function () {
    createCalibrationDetailTestTables();
    insertCalibrationDetailInstrument();
    DB::table('instrument_type')->insert([
        'instrument_type_id' => 5,
        'instrument_id' => 3,
        'type_name' => 'Weight',
        'created_at' => '2026-06-12 09:00:00',
    ]);

    $this->get(route('instruments.show', 3))
        ->assertRedirect(route('instruments.types.show', ['instrument' => 3, 'instrumentType' => 5]));
});
