<?php

use App\Models\InstrumentType;
use App\Models\StandardMaster;
use App\Standards\InstrumentTypeStandardAssignmentWriter;
use Livewire\Livewire;

it('lists and searches the standard master', function () {
    createInstrumentDetailTestTables();
    insertStandardMaster(10, 'STD-0010', 'Pressure Drop Standard', 'Standard PD', 'ET4276');
    insertStandardMaster(11, 'STD-0011', 'Weight Standard', null, 'W-9');

    Livewire::test('pages::standards')
        ->assertSee('Standard Master')
        ->assertSee('STD-0010')
        ->assertSee('Pressure Drop Standard')
        ->assertSee('Add New Standard')
        ->assertSee('btn-add')
        ->assertSee('management-action-edit')
        ->assertSee('management-action-danger')
        ->set('search', 'ET4276')
        ->assertSee('Pressure Drop Standard')
        ->assertDontSee('Weight Standard');
});

it('creates and edits a standard from the master page', function () {
    createInstrumentDetailTestTables();

    $component = Livewire::test('pages::standards')
        ->call('startAdding')
        ->set('instrumentName', 'Weight Standard E2 Class')
        ->set('typeSpecification', '0.0001 - 10.0000 gr')
        ->set('serialNumber', '40488')
        ->call('saveStandard')
        ->assertSet('adding', false)
        ->assertSee('STD-0001')
        ->assertSee('Weight Standard E2 Class');

    $id = (int) StandardMaster::query()->value('standard_id');

    $component
        ->call('startEditing', $id)
        ->set('instrumentName', 'Weight Standard F1 Class')
        ->set('typeSpecification', '')
        ->call('saveStandard')
        ->assertSet('editingStandardId', null)
        ->assertSee('Weight Standard F1 Class')
        ->assertDontSee('0.0001 - 10.0000 gr');
});

it('renders the edit standard modal with the accepted pure light presentation', function () {
    createInstrumentDetailTestTables();
    insertStandardMaster(10, 'STD-0010', 'Pressure Drop Standard', null, 'ET4276');

    Livewire::test('pages::standards')
        ->call('startEditing', 10)
        ->assertSee('data-standard-master-modal', false)
        ->assertSee('bg-white', false)
        ->assertSee('text-navy', false)
        ->assertSee('text-muted', false)
        ->assertSee('Cancel', false)
        ->assertSee('Save Changes', false)
        ->assertDontSee('bg-navy/40', false)
        ->assertDontSee('border-brand/15 bg-brand-soft shadow-2xl', false);
});

it('dispatches confirmation events before saving or deleting a standard', function () {
    createInstrumentDetailTestTables();
    insertStandardMaster(10, 'STD-0010', 'Pressure Drop Standard', null, 'ET4276');

    Livewire::test('pages::standards')
        ->call('startAdding')
        ->set('instrumentName', 'New Standard')
        ->call('prepareStandardSave')
        ->assertDispatched('instruments-desk-confirm-standard-master-save')
        ->call('prepareStandardDelete', 10)
        ->assertDispatched('instruments-desk-confirm-standard-master-delete');
});

it('shows where a standard is assigned and blocks deletion', function () {
    createInstrumentDetailTestTables();
    insertInstrumentDetailSubject();
    insertStandardMaster(10, 'STD-0010', 'Pressure Drop Standard', '99.0 mmWG', 'ET4276');

    (new InstrumentTypeStandardAssignmentWriter)->assign(
        InstrumentType::query()->findOrFail(31),
        StandardMaster::query()->findOrFail(10),
    );

    Livewire::test('pages::standards')
        ->assertSee('Sodiline · Weight')
        ->call('askToRemove', 10)
        ->call('removeStandard')
        ->assertSet('removingStandardId', null);

    $this->assertDatabaseHas('standard_master', ['standard_id' => 10]);
});

it('deletes an unassigned standard after confirmation', function () {
    createInstrumentDetailTestTables();
    insertStandardMaster(10, 'STD-0010', 'Pressure Drop Standard', null, 'ET4276');

    Livewire::test('pages::standards')
        ->call('askToRemove', 10)
        ->call('removeStandard')
        ->assertSet('removingStandardId', null);

    $this->assertDatabaseCount('standard_master', 0);
});
