<?php

use App\Authorization\ApplicationCapability;
use App\Authorization\ApplicationRoleName;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'calibration.mode' => 'read_only',
        'calibration.read_only' => true,
    ]);
});

it('denies business mutation capabilities while preserving authorized reads', function () {
    actingAsRole(ApplicationRoleName::Administrator);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::UsersManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionStart->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::DocumentsUpload->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::HistoryView->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::CertificatesView->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::DocumentsDownload->value))->toBeTrue();
});

it('denies direct master-data Livewire actions for administrators', function () {
    createAuthenticationPageTables();
    actingAsRole(ApplicationRoleName::Administrator);

    Livewire::test('pages::standards')
        ->call('startAdding')
        ->assertForbidden();

    Livewire::test('pages::activities')
        ->call('startAdding')
        ->assertForbidden();
});

it('denies direct calibration mutation actions and session start', function () {
    createCalibrationSessionPinningUiTables();
    insertCalibrationSessionPinningUiSubject();
    actingAsRole(ApplicationRoleName::Administrator);

    calibrationSessionPinningUiPage()
        ->call('saveChanges')
        ->assertForbidden();

    calibrationSessionPinningUiPage()
        ->call('saveExternalVendor')
        ->assertForbidden();

    calibrationSessionPinningUiPage()
        ->call('uploadExternalDocument')
        ->assertForbidden();

    calibrationSessionPinningUiPage()
        ->call('removeExternalDocument', 1)
        ->assertForbidden();

});

it('denies the direct Start Calibration Livewire entry point', function () {
    createStartCalibrationHttpTables();
    seedStartCalibrationHttpSubject();
    actingAsRole(ApplicationRoleName::Administrator);

    Livewire::test('pages::instruments.start-calibration', [
        'instrument' => 1,
        'instrumentType' => 11,
    ])->assertForbidden();
});

it('preserves read-only access when the soft launch gate is active', function () {
    createAuthenticationPageTables();
    actingAsRole(ApplicationRoleName::Administrator);

    $this->get(route('home'))->assertOk();
    $this->get(route('instruments.index'))->assertOk();
});

it('restores existing role authorization when operational mode is explicit', function () {
    config([
        'calibration.mode' => 'operational',
        'calibration.read_only' => false,
    ]);
    actingAsRole(ApplicationRoleName::Administrator);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::SessionStart->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeTrue();
});

it('allows only authorized master-data and user management in partial mode', function () {
    config([
        'calibration.mode' => 'partial',
        'calibration.read_only' => false,
    ]);

    actingAsRole(ApplicationRoleName::Administrator);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::UsersManage->value))->toBeTrue()
        ->and(Gate::allows(ApplicationCapability::SessionStart->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::DocumentsUpload->value))->toBeFalse();

    actingAsRole(ApplicationRoleName::Engineer);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::UsersManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeFalse();

    actingAsRole(ApplicationRoleName::Viewer);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::HistoryView->value))->toBeTrue();
});

it('keeps authorized administrator master-data actions reachable in partial mode', function () {
    config([
        'calibration.mode' => 'partial',
        'calibration.read_only' => false,
    ]);
    createAuthenticationPageTables();
    actingAsRole(ApplicationRoleName::Administrator);

    Livewire::test('pages::standards')
        ->call('startAdding')
        ->assertSet('adding', true);
});

it('keeps an explicit legacy read-only restriction stronger than partial mode', function () {
    config([
        'calibration.mode' => 'partial',
        'calibration.read_only' => true,
    ]);
    actingAsRole(ApplicationRoleName::Administrator);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::UsersManage->value))->toBeFalse();
});

it('fails closed for an invalid release mode', function () {
    config([
        'calibration.mode' => 'unexpected',
        'calibration.read_only' => false,
    ]);
    actingAsRole(ApplicationRoleName::Administrator);

    expect(Gate::allows(ApplicationCapability::MasterdataManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::UsersManage->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::HistoryView->value))->toBeTrue();
});
