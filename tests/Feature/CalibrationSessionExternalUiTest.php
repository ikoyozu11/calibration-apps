<?php

use App\Authorization\ApplicationCapability;
use App\Authorization\ApplicationRoleName;
use App\CalibrationSessions\CalibrationSessionConnection;
use App\CalibrationSessions\CompleteCalibrationSessionException;
use App\CalibrationSessions\RecordCalibrationSessionHttpConnection;
use App\CalibrationSessions\RecordCalibrationSessionHttpException;
use App\CalibrationSessions\RecordExternalCalibrationVendorException;
use App\CalibrationSessions\StoreExternalCalibrationDocument;
use App\CalibrationSessions\StoreExternalCalibrationDocumentException;
use App\Models\Calibration;
use Illuminate\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestRefusingPostgresConnector;

afterEach(function (): void {
    Model::preventLazyLoading(false);
});

function externalUiArrange(array $overrides = []): void
{
    createCalibrationSessionPinningUiTables();
    insertCalibrationSessionPinningUiSubject(array_merge([
        'calibration_method' => Calibration::METHOD_EXTERNAL,
        'calibration_provider_id' => null,
    ], $overrides));
    Storage::fake('calibration_documents');
}

function externalUiFreezeLocation(): void
{
    DB::table('calibration')->where('calibration_id', 5)->update([
        'snapshot_location_id' => 4,
        'snapshot_detail_location_id' => 8,
        'snapshot_location_code' => 'LAB',
        'snapshot_location_name' => 'Laboratory',
        'snapshot_detail_location_code' => 'B1',
        'snapshot_detail_location_name' => 'Bench 1',
        'calibration_provider_id' => null,
    ]);
}

function externalUiPdf(string $name = 'vendor.pdf', string $body = "%PDF-1.4\nvendor\n"): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $body);
}

function externalUiMapActor(): void
{
    mapStartCalibrationHttpActor();
}

function externalUiRow(): object
{
    return DB::table('calibration')->where('calibration_id', 5)->first();
}

function externalUiDocuments(): Collection
{
    return DB::table('calibration_external_document')->orderBy('document_id')->get();
}

function externalUiSaveBaseline(
    string $date = '2026-10-22',
    string $due = '2027-10-22',
    string $vendor = 'Acme Labs',
    string $resume = 'Instrument is suitable for use.',
): mixed {
    externalUiMapActor();

    return calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->set('externalVendorName', $vendor)
        ->set('resume', $resume)
        ->set('completionDate', $date)
        ->set('completionDue', $due)
        ->call('saveExternalChanges')
        ->assertHasNoErrors()
        ->assertSet('hasUnsavedChanges', false);
}

function externalUiUnsafeWrites(): RecordCalibrationSessionHttpConnection
{
    return new RecordCalibrationSessionHttpConnection(
        app(CalibrationSessionConnection::class),
        new Repository([
            'database' => [
                'default' => 'pgsql',
                'connections' => [
                    'pgsql' => [
                        'driver' => 'pgsql',
                        'database' => 'calibration_db',
                        'url' => null,
                    ],
                ],
            ],
        ]),
    );
}

it('lets an administrator and an engineer save a vendor snapshot', function (ApplicationRoleName $role) {
    externalUiArrange();
    actingAsRole($role);

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'certificate']))
        ->assertOk()
        ->assertSee('External Calibration Vendor')
        ->assertSee('Required')
        ->assertSee('placeholder="Enter calibration vendor or laboratory name"', false)
        ->assertSee('class="calibration-action-primary w-fit" data-external-pdf-picker', false)
        ->assertSee('M7.5 18.25h9a4.25 4.25 0 0 0 .55-8.464', false)
        ->assertDontSee('Save the dates before completing the external calibration.')
        ->assertSee('Save Changes')
        ->assertDontSee('Optional until DESIGN-10F.4B')
        ->assertDontSee('Save Vendor');

    calibrationSessionPinningUiPage()
        ->set('externalVendorName', 'Acme Labs')
        ->set('completionDate', '2026-10-22')
        ->set('completionDue', '2027-10-22')
        ->set('resume', 'Instrument is suitable for use.')
        ->call('saveExternalChanges')
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-calibration-saved');

    expect(externalUiRow()->external_vendor_name)->toBe('Acme Labs')
        ->and(externalUiRow()->calibration_provider_id)->toBeNull()
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
})->with([
    'administrator' => ApplicationRoleName::Administrator,
    'engineer' => ApplicationRoleName::Engineer,
]);

it('presents external recording progress with concise status messages', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'certificate']))
        ->assertSee('Ready to record')
        ->assertSee('Enter your calibration information to begin.')
        ->assertDontSee('Complete the following before finalizing:');

    calibrationSessionPinningUiPage()
        ->set('completionDate', '2026-12-02')
        ->set('completionDue', '2027-12-02')
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalChanges')
        ->assertHasNoErrors();

    expect(calibrationSessionPinningUiPage()->instance()->externalFormStatusTitle())
        ->toBe('All changes saved')
        ->and(calibrationSessionPinningUiPage()->instance()->externalFormStatusText())
        ->toContain('Complete the following requirements before finalizing:');
});

it('keeps external completion readiness blocked while a deferred field is edited', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);

    externalUiSaveBaseline();

    $page = calibrationSessionPinningUiPage()->set('externalVendorName', 'Updated Acme Labs');

    expect($page->get('hasUnsavedChanges'))->toBeTrue()
        ->and($page->instance()->externalFormStatusState())->toBe('dirty')
        ->and($page->instance()->externalFormStatusTitle())->toBe('Unsaved changes')
        ->and($page->instance()->externalCompletionBlockers())->toContain('Save Changes')
        ->and($page->instance()->canCompleteExternalSession())->toBeTrue();
});

it('saves external fields and a pending certificate through one action', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);
    externalUiMapActor();

    calibrationSessionPinningUiPage()
        ->set('completionDate', '2026-12-02')
        ->set('completionDue', '2027-12-02')
        ->set('externalVendorName', 'Acme Labs')
        ->set('resume', 'Instrument is suitable for use.')
        ->set('externalCertificatePdf', externalUiPdf('certificate.pdf'))
        ->call('saveExternalChanges')
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-calibration-saved')
        ->assertDispatched('instruments-desk-external-pdf-saved');

    $row = externalUiRow();
    $document = externalUiDocuments()->sole();

    expect($row->calibration_date)->toBe('2026-12-02')
        ->and($row->calibration_due)->toBe('2027-12-02')
        ->and($row->external_vendor_name)->toBe('Acme Labs')
        ->and($row->resume)->toBe('Instrument is suitable for use.')
        ->and($document->original_filename)->toBe('certificate.pdf')
        ->and((int) $document->is_active)->toBe(1)
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('saves valid external partial progress without a certificate', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);

    calibrationSessionPinningUiPage()
        ->set('completionDate', '2026-12-02')
        ->set('completionDue', '2027-12-02')
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalChanges')
        ->assertHasNoErrors();

    expect(externalUiRow()->calibration_date)->toBe('2026-12-02')
        ->and(externalUiRow()->calibration_due)->toBe('2027-12-02')
        ->and(externalUiRow()->external_vendor_name)->toBe('Acme Labs')
        ->and(externalUiDocuments())->toHaveCount(0);
});

it('normalizes null, blank, whitespace, unicode, and overlength vendor values', function (?string $input, ?string $expected, ?string $error) {
    externalUiArrange(['external_vendor_name' => 'Prior']);
    actingAsRole(ApplicationRoleName::Administrator);

    $page = calibrationSessionPinningUiPage()
        ->set('externalVendorName', $input ?? '')
        ->call('saveExternalVendor');

    if ($error !== null) {
        $page->assertHasErrors(['externalVendorName' => $error]);
        expect(externalUiRow()->external_vendor_name)->toBe('Prior')
            ->and($page->get('externalVendorName'))->toBe($input);
    } else {
        $page->assertHasNoErrors()->assertDispatched('instruments-desk-notification');
        expect(externalUiRow()->external_vendor_name)->toBe($expected);
    }
})->with([
    'empty' => ['', null, null],
    'whitespace' => ['   ', null, null],
    'unicode' => ['PT Kalibrasi Café', 'PT Kalibrasi Café', null],
    'overlength' => [str_repeat('a', 256), null, RecordExternalCalibrationVendorException::vendorNameTooLong()->getMessage()],
]);

it('keeps vendor read-only for a viewer and anonymous user', function () {
    externalUiArrange(['external_vendor_name' => 'Acme Labs']);
    actingAsRole(ApplicationRoleName::Viewer);
    $before = calibrationSessionPinningUiFingerprint();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertSee('Acme Labs')
        ->assertDontSee('Save Vendor')
        ->assertDontSee('>Upload PDF</button>', false);

    calibrationSessionPinningUiPage()
        ->set('externalVendorName', 'Changed')
        ->call('saveExternalVendor')
        ->assertForbidden();

    expect(calibrationSessionPinningUiFingerprint())->toBe($before);

    Auth::logout();
    $this->get(route('calibrations.show', 5))->assertRedirect(route('login'));
    expect(calibrationSessionPinningUiFingerprint())->toBe($before);
});

it('rejects vendor writes for internal, completed, and cancelled sessions', function (?array $overrides, string $message) {
    externalUiArrange($overrides ?? []);
    $before = calibrationSessionPinningUiFingerprint();

    calibrationSessionPinningUiPage()
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalVendor')
        ->assertHasErrors(['saveExternalVendor' => $message]);

    expect(calibrationSessionPinningUiFingerprint())->toBe($before);
})->with([
    'internal' => [[
        'calibration_method' => Calibration::METHOD_INTERNAL,
        'calibration_provider_id' => 77,
    ], RecordExternalCalibrationVendorException::unsupportedCalibrationMethod()->getMessage()],
    'completed' => [[
        'session_status' => Calibration::STATUS_COMPLETED,
        'external_vendor_name' => 'Frozen Vendor',
    ], RecordExternalCalibrationVendorException::invalidSessionStatus()->getMessage()],
    'cancelled' => [[
        'session_status' => Calibration::STATUS_CANCELLED,
        'external_vendor_name' => 'Frozen Vendor',
    ], RecordExternalCalibrationVendorException::invalidSessionStatus()->getMessage()],
]);

it('does not change provider_id when saving a vendor', function () {
    externalUiArrange(['calibration_provider_id' => 9]);

    calibrationSessionPinningUiPage()
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalVendor')
        ->assertHasNoErrors();

    expect((int) externalUiRow()->calibration_provider_id)->toBe(9)
        ->and(externalUiRow()->external_vendor_name)->toBe('Acme Labs');
});

it('lets an administrator and an engineer upload a private vendor pdf', function (ApplicationRoleName $role) {
    externalUiArrange();
    actingAsRole($role);
    externalUiMapActor();
    $contents = "%PDF-1.4\nadmin-or-engineer\n";

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'certificate']))
        ->assertOk()
        ->assertSee('External Certificate')
        ->assertSee('Choose a PDF certificate')
        ->assertSee('data-external-pdf-picker', false)
        ->assertSee('data-external-pdf-form', false)
        ->assertSee('data-external-pdf-input', false)
        ->assertSee('wire:ignore', false)
        ->assertSee('data-external-pdf-progress', false)
        ->assertSee('data-external-pdf-progress-fill', false)
        ->assertSee('data-external-pdf-remove', false)
        ->assertSee('Choose PDF File');

    calibrationSessionPinningUiPage()
        ->set('tab', 'certificate')
        ->set('externalCertificatePdf', externalUiPdf('certificate.pdf', $contents))
        ->call('uploadExternalDocument')
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-notification')
        ->assertSee('certificate.pdf')
        ->assertSee('Certificate saved')
        ->assertSee('data-external-pdf-form', false)
        ->assertSee('Replace PDF')
        ->assertDontSee('certificate-pdf-preview', false)
        ->assertDontSee('View Full PDF')
        ->assertDontSee('Download PDF');

    $row = externalUiDocuments()->sole();

    expect($row->original_filename)->toBe('certificate.pdf')
        ->and($row->mime_type)->toBe('application/pdf')
        ->and((int) $row->is_active)->toBe(1)
        ->and($row->storage_path)->toBe($row->storage_uuid.'.pdf')
        ->and(Storage::disk('calibration_documents')->get($row->storage_path))->toBe($contents)
        ->and(Storage::disk('calibration_documents')->allFiles())->toHaveCount(1)
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);

    DB::table('calibration')->where('calibration_id', 5)->update([
        'session_status' => Calibration::STATUS_COMPLETED,
    ]);

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'detail']))
        ->assertSee('Vendor Information')
        ->assertSee('External Calibration Vendor')
        ->assertDontSee('Internal Certificate')
        ->assertDontSee('Generate Certificate');

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'certificate']))
        ->assertSee('certificate-pdf-preview', false)
        ->assertSee('View Full PDF')
        ->assertSee('Download PDF')
        ->assertDontSee('Internal Certificate')
        ->assertDontSee('Generate Certificate');

    $this->get(route('calibrations.show', ['calibration' => 5, 'tab' => 'label']))
        ->assertSee('Calibration Detail')
        ->assertDontSee('Calibration Label');
})->with([
    'administrator' => ApplicationRoleName::Administrator,
    'engineer' => ApplicationRoleName::Engineer,
]);

it('denies pdf upload for a viewer and anonymous user', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Viewer);
    externalUiMapActor();
    $before = calibrationSessionPinningUiFingerprint();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertDontSee('>Upload PDF</button>', false)
        ->assertDontSee('>Replace PDF</button>', false);

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->call('uploadExternalDocument')
        ->assertForbidden();

    expect(calibrationSessionPinningUiFingerprint())->toBe($before)
        ->and(Storage::disk('calibration_documents')->allFiles())->toBeEmpty();

    Auth::logout();
    $this->get(route('calibrations.show', 5))->assertRedirect(route('login'));
});

it('rejects pdf uploads for internal, completed, and cancelled sessions', function (?array $overrides, string $message) {
    externalUiArrange($overrides ?? []);
    externalUiMapActor();
    $before = calibrationSessionPinningUiFingerprint();

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->call('uploadExternalDocument')
        ->assertHasErrors(['uploadExternalDocument' => $message]);

    expect(calibrationSessionPinningUiFingerprint())->toBe($before)
        ->and(Storage::disk('calibration_documents')->allFiles())->toBeEmpty();
})->with([
    'internal' => [[
        'calibration_method' => Calibration::METHOD_INTERNAL,
    ], StoreExternalCalibrationDocumentException::invalidMethod()->getMessage()],
    'completed' => [[
        'session_status' => Calibration::STATUS_COMPLETED,
    ], StoreExternalCalibrationDocumentException::invalidSessionStatus()->getMessage()],
    'cancelled' => [[
        'session_status' => Calibration::STATUS_CANCELLED,
    ], StoreExternalCalibrationDocumentException::invalidSessionStatus()->getMessage()],
]);

it('rejects missing, invalid, and oversized vendor pdfs', function (callable $file, string $errorKey, string $message) {
    externalUiArrange();
    externalUiMapActor();
    config(['calibration.documents.max_bytes' => 32]);

    $page = calibrationSessionPinningUiPage();

    if ($file() !== null) {
        $page->set('externalCertificatePdf', $file());
    }

    $page->call('uploadExternalDocument')
        ->assertHasErrors([$errorKey => $message]);

    expect(externalUiDocuments())->toHaveCount(0)
        ->and(Storage::disk('calibration_documents')->allFiles())->toBeEmpty();
})->with([
    'missing' => [fn () => null, 'externalCertificatePdf', 'A vendor PDF is required.'],
    'invalid mime' => [fn () => externalUiPdf('notes.txt', 'plain text'), 'uploadExternalDocument', 'The vendor file must be a PDF.'],
    'invalid header' => [fn () => externalUiPdf('vendor.pdf', 'not-a-pdf'), 'uploadExternalDocument', StoreExternalCalibrationDocumentException::invalidPdfSignature()->getMessage()],
    'oversized' => [fn () => externalUiPdf('vendor.pdf', "%PDF-1.4\n".str_repeat('a', 40)), 'uploadExternalDocument', StoreExternalCalibrationDocumentException::fileTooLarge()->getMessage()],
]);

it('supersedes the existing pdf when a replacement is submitted through the action', function () {
    externalUiArrange();
    externalUiMapActor();

    calibrationSessionPinningUiPage()
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalVendor')
        ->assertHasNoErrors();

    $page = calibrationSessionPinningUiPage()->set('tab', 'certificate');
    $page->set('externalCertificatePdf', externalUiPdf('first.pdf', "%PDF-1.4\nfirst\n"))
        ->call('uploadExternalDocument')
        ->assertHasNoErrors();
    $page->set('externalCertificatePdf', externalUiPdf('second.pdf', "%PDF-1.4\nsecond\n"))
        ->call('uploadExternalDocument')
        ->assertHasNoErrors();

    $documents = externalUiDocuments();
    $firstPath = (string) $documents->first()->storage_path;

    expect(externalUiRow()->external_vendor_name)->toBe('Acme Labs')
        ->and($documents)->toHaveCount(2)
        ->and((int) $documents->first()->is_active)->toBe(0)
        ->and($documents->first()->original_filename)->toBe('first.pdf')
        ->and($documents->first()->superseded_at)->not->toBeNull()
        ->and((int) $documents->last()->is_active)->toBe(1)
        ->and($documents->last()->original_filename)->toBe('second.pdf')
        ->and(Storage::disk('calibration_documents')->get($firstPath))->toBe("%PDF-1.4\nfirst\n")
        ->and(Storage::disk('calibration_documents')->allFiles())->toHaveCount(2)
        ->and($page->html())->toContain('second.pdf')
        ->and($page->html())->not->toContain('/storage/');
});

it('removes the active pdf without deleting its file and reopens upload in the UI', function () {
    externalUiArrange();
    externalUiMapActor();

    $page = calibrationSessionPinningUiPage()
        ->set('tab', 'certificate')
        ->set('externalCertificatePdf', externalUiPdf('remove-me.pdf', "%PDF-1.4\nremove\n"))
        ->call('uploadExternalDocument')
        ->assertHasNoErrors();
    $document = externalUiDocuments()->sole();
    $path = (string) $document->storage_path;

    $page->call('removeExternalDocument', (int) $document->document_id)
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-external-pdf-removed');

    $removed = externalUiDocuments()->sole();

    expect((int) $removed->is_active)->toBe(0)
        ->and($removed->removed_at)->not->toBeNull()
        ->and((int) $removed->removed_by_user_id)->toBe(90)
        ->and(Storage::disk('calibration_documents')->exists($path))->toBeTrue()
        ->and($page->html())->toContain('Choose PDF File')
        ->and($page->html())->not->toContain('certificate-pdf-preview')
        ->and($page->html())->not->toContain('Remove PDF');
});

it('maps storage and metadata failures without claiming a committed document', function () {
    externalUiArrange();
    externalUiMapActor();

    $store = Mockery::mock(StoreExternalCalibrationDocument::class);
    $store->shouldReceive('store')->once()->andThrow(StoreExternalCalibrationDocumentException::storageWriteFailure());
    app()->instance(StoreExternalCalibrationDocument::class, $store);

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->call('uploadExternalDocument')
        ->assertHasErrors(['uploadExternalDocument' => StoreExternalCalibrationDocumentException::storageWriteFailure()->getMessage()])
        ->assertDontSee('The vendor PDF was stored.');

    expect(externalUiDocuments())->toHaveCount(0);

    $metadata = Mockery::mock(StoreExternalCalibrationDocument::class);
    $metadata->shouldReceive('store')->once()->andThrow(new QueryException(
        'sqlite',
        'insert into calibration_external_document',
        [],
        new PDOException('metadata failed'),
    ));
    app()->instance(StoreExternalCalibrationDocument::class, $metadata);

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->call('uploadExternalDocument')
        ->assertHasErrors(['uploadExternalDocument' => 'The vendor PDF metadata could not be saved.'])
        ->assertDontSee('insert into calibration_external_document');

    expect(externalUiDocuments())->toHaveCount(0);
});

it('refuses an unsafe connection before a permanent pdf write', function () {
    externalUiArrange();
    externalUiMapActor();
    app()->instance(RecordCalibrationSessionHttpConnection::class, externalUiUnsafeWrites());

    Livewire::test('pages::calibrations.show', [
        'calibration' => 5,
    ])
        ->set('externalCertificatePdf', externalUiPdf())
        ->call('uploadExternalDocument')
        ->assertHasErrors(['uploadExternalDocument' => RecordCalibrationSessionHttpException::writesUnavailable()->getMessage()]);

    expect(externalUiDocuments())->toHaveCount(0)
        ->and(Storage::disk('calibration_documents')->allFiles())->toBeEmpty()
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('completes an external session with all required external values', function () {
    $this->freezeTime();
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);
    externalUiMapActor();
    externalUiFreezeLocation();

    expect(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeTrue();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertSee('Complete Calibration');

    expect(calibrationSessionPinningUiPage()->instance()->canCompleteExternalSession())->toBeTrue()
        ->and(calibrationSessionPinningUiPage()->html())->toContain('wire:submit="requestCompleteExternalSession"');

    $page = calibrationSessionPinningUiPage();

    $page->set('externalCertificatePdf', externalUiPdf())
        ->set('externalVendorName', 'Acme Labs')
        ->set('resume', 'Instrument is suitable for use.')
        ->set('completionDate', '2026-10-22')
        ->set('completionDue', '2027-10-22')
        ->call('saveExternalChanges')
        ->assertHasNoErrors();

    $page->call('completeExternalSession')
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-terminal-success')
        ->assertDontSee('The calibration session has been completed.')
        ->assertDontSee('Save Vendor')
        ->assertDontSee('>Upload PDF</button>', false)
        ->assertDontSee('>Complete Calibration</button>', false);

    $row = externalUiRow();

    expect($row->session_status)->toBe(Calibration::STATUS_COMPLETED)
        ->and($row->calibration_date)->toBe('2026-10-22')
        ->and($row->calibration_due)->toBe('2027-10-22')
        ->and($row->completed_at)->not->toBeNull()
        ->and($row->certificate_number)->toBeNull()
        ->and($row->external_vendor_name)->toBe('Acme Labs')
        ->and($row->calibration_provider_id)->toBeNull();
});

it('lets an engineer complete an eligible external session', function () {
    $this->freezeTime();
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Engineer);
    externalUiMapActor();
    externalUiFreezeLocation();

    expect(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeTrue();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertSee('Complete Calibration');

    expect(calibrationSessionPinningUiPage()->instance()->canCompleteExternalSession())->toBeTrue()
        ->and(calibrationSessionPinningUiPage()->html())->toContain('wire:submit="requestCompleteExternalSession"');

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->set('externalVendorName', 'Acme Labs')
        ->set('resume', 'Instrument is suitable for use.')
        ->set('completionDate', '2026-10-22')
        ->set('completionDue', '2027-10-22')
        ->call('saveExternalChanges')
        ->assertHasNoErrors()
        ->call('completeExternalSession')
        ->assertHasNoErrors();

    expect(externalUiRow()->session_status)->toBe(Calibration::STATUS_COMPLETED)
        ->and(externalUiRow()->certificate_number)->toBeNull()
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('keeps external complete read-only for a viewer', function () {
    externalUiArrange();
    externalUiFreezeLocation();
    actingAsRole(ApplicationRoleName::Viewer);
    $before = calibrationSessionPinningUiFingerprint();

    expect(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeFalse()
        ->and(Gate::allows(ApplicationCapability::HistoryView->value))->toBeTrue();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertDontSee('Complete Calibration');

    expect(calibrationSessionPinningUiPage()->instance()->canCompleteExternalSession())->toBeFalse()
        ->and(calibrationSessionPinningUiPage()->html())->not->toContain('wire:submit="completeExternalSession"');

    calibrationSessionPinningUiPage()
        ->set('completionDate', '2026-10-22')
        ->set('completionDue', '2027-10-22')
        ->call('completeExternalSession')
        ->assertForbidden();

    expect(calibrationSessionPinningUiFingerprint())->toBe($before)
        ->and(externalUiRow()->session_status)->toBe(Calibration::STATUS_IN_PROGRESS);
});

it('redirects anonymous users away from external complete without writes', function () {
    externalUiArrange();
    Auth::logout();
    $before = calibrationSessionPinningUiFingerprint();

    $this->get(route('calibrations.show', 5))->assertRedirect(route('login'));

    expect(calibrationSessionPinningUiFingerprint())->toBe($before)
        ->and(externalUiRow()->session_status)->toBe(Calibration::STATUS_IN_PROGRESS);
});

it('denies external complete when session.complete is denied even if session.record is allowed', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);
    denySessionCompleteWhileAllowingSessionRecord();

    try {
        expect(Gate::allows(ApplicationCapability::SessionRecord->value))->toBeTrue()
            ->and(Gate::allows(ApplicationCapability::SessionComplete->value))->toBeFalse();

        $before = calibrationSessionPinningUiFingerprint();

        $this->get(route('calibrations.show', 5))
            ->assertOk()
            ->assertDontSee('Complete Calibration');

        expect(calibrationSessionPinningUiPage()->instance()->canCompleteExternalSession())->toBeFalse()
            ->and(calibrationSessionPinningUiPage()->html())->not->toContain('wire:submit="completeExternalSession"');

        calibrationSessionPinningUiPage()
            ->set('completionDate', '2026-10-22')
            ->set('completionDue', '2027-10-22')
            ->call('completeExternalSession')
            ->assertForbidden();

        expect(calibrationSessionPinningUiFingerprint())->toBe($before)
            ->and(externalUiRow()->session_status)->toBe(Calibration::STATUS_IN_PROGRESS);

        calibrationSessionPinningUiPage()
            ->set('externalVendorName', 'Acme Labs')
            ->call('saveExternalVendor')
            ->assertHasNoErrors();

        expect(externalUiRow()->external_vendor_name)->toBe('Acme Labs')
            ->and(externalUiRow()->session_status)->toBe(Calibration::STATUS_IN_PROGRESS)
            ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
    } finally {
        restoreApplicationCapabilityGates();
    }
});

it('cannot complete an external session without an active pdf or valid dates', function (string $date, string $due, ?string $errorKey, ?string $message, bool $withPdf) {
    externalUiArrange();
    externalUiMapActor();
    externalUiFreezeLocation();
    $page = calibrationSessionPinningUiPage();

    if (! $withPdf) {
        $page
            ->set('externalVendorName', 'Acme Labs')
            ->set('resume', 'Instrument is suitable for use.')
            ->set('completionDate', $date)
            ->set('completionDue', $due)
            ->call('saveExternalChanges')
            ->assertHasNoErrors()
            ->call('completeExternalSession')
            ->assertHasErrors(['completeExternalSession' => CompleteCalibrationSessionException::invalidActivePdfCount()->getMessage()]);
    } else {
        $page
            ->set('externalCertificatePdf', externalUiPdf())
            ->set('externalVendorName', 'Acme Labs')
            ->set('resume', 'Instrument is suitable for use.')
            ->set('completionDate', $date)
            ->set('completionDue', $due)
            ->call('saveExternalChanges')
            ->assertHasErrors(['saveExternalChanges' => $message]);
    }

    expect(externalUiRow()->session_status)->toBe(Calibration::STATUS_IN_PROGRESS)
        ->and(externalUiRow()->certificate_number)->toBeNull();
})->with([
    'missing pdf' => ['2026-10-22', '2027-10-22', 'completeExternalSession', CompleteCalibrationSessionException::invalidActivePdfCount()->getMessage(), false],
    'missing date' => ['', '2027-10-22', 'saveExternalChanges', 'Calibration Date and Calibration Due must both be empty or valid dates.', true],
    'missing due' => ['2026-10-22', '', 'saveExternalChanges', 'Calibration Date and Calibration Due must both be empty or valid dates.', true],
    'invalid date' => ['22-10-2026', '2027-10-22', 'saveExternalChanges', 'Calibration Date and Calibration Due must both be empty or valid dates.', true],
    'due before date' => ['2026-10-22', '2026-10-21', 'saveExternalChanges', 'Calibration Due cannot be earlier than Calibration Date.', true],
]);

it('asks for confirmation before completing an external session', function () {
    externalUiArrange();
    actingAsRole(ApplicationRoleName::Administrator);

    calibrationSessionPinningUiPage()
        ->call('requestCompleteExternalSession')
        ->assertHasNoErrors()
        ->assertDispatched('instruments-desk-confirm-completion');
});

it('rejects a repeated external complete and keeps the session read-only', function () {
    $this->freezeTime();
    externalUiArrange();
    externalUiMapActor();
    externalUiFreezeLocation();

    $page = externalUiSaveBaseline();
    $page->call('completeExternalSession')
        ->assertHasNoErrors();

    $afterFirst = calibrationSessionPinningUiFingerprint();

    $page->call('completeExternalSession')
        ->assertHasErrors(['completeExternalSession' => CompleteCalibrationSessionException::invalidSessionStatus()->getMessage()]);

    expect(calibrationSessionPinningUiFingerprint())->toBe($afterFirst)
        ->and(externalUiRow()->certificate_number)->toBeNull();
});

it('does not impose internal requirements on external complete', function () {
    externalUiArrange();
    externalUiMapActor();
    externalUiFreezeLocation();

    $this->get(route('calibrations.show', 5))
        ->assertOk()
        ->assertSee('Complete Calibration')
        ->assertDontSee('Complete requires a frozen instrument identity and location, Internal Calibration Team')
        ->assertDontSee('Test Components have not been pinned to this session yet.')
        ->assertDontSee('Requirement Modes')
        ->assertDontSee('Record Activity')
        ->assertDontSee('Save Activities')
        ->assertDontSee('Resolve Requirement');

    calibrationSessionPinningUiPage()
        ->set('externalCertificatePdf', externalUiPdf())
        ->set('externalVendorName', 'Acme Labs')
        ->set('resume', 'Instrument is suitable for use.')
        ->set('completionDate', '2026-10-22')
        ->set('completionDue', '2027-10-22')
        ->call('saveExternalChanges')
        ->assertHasNoErrors()
        ->call('completeExternalSession')
        ->assertHasNoErrors();

    expect(externalUiRow()->session_status)->toBe(Calibration::STATUS_COMPLETED)
        ->and(DB::table('calibration_standard_usage')->count())->toBe(0)
        ->and(DB::table('calibration_activity')->count())->toBe(0)
        ->and(DB::table('calibration_environment_value')->count())->toBe(0)
        ->and(DB::table('calibration_scope')->whereNotNull('test_table_snapshot')->count())->toBe(0);
});

it('rejects the internal complete action on an external session', function () {
    externalUiArrange();
    $before = calibrationSessionPinningUiFingerprint();

    calibrationSessionPinningUiPage()
        ->call('completeSession')
        ->assertHasErrors(['completeSession' => 'This Complete action is available only for an internal calibration session.']);

    expect(calibrationSessionPinningUiFingerprint())->toBe($before);
});

it('fails closed when http external writes cannot use postgresql', function () {
    externalUiArrange();
    app()->instance(RecordCalibrationSessionHttpConnection::class, externalUiUnsafeWrites());

    Livewire::test('pages::calibrations.show', [
        'calibration' => 5,
    ])
        ->set('externalVendorName', 'Acme Labs')
        ->call('saveExternalVendor')
        ->assertHasErrors(['saveExternalVendor' => RecordCalibrationSessionHttpException::writesUnavailable()->getMessage()]);

    expect(externalUiRow()->external_vendor_name)->toBeNull()
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('keeps start calibration free of requirement modes after the external session ui', function () {
    createStartCalibrationHttpTables();
    seedStartCalibrationHttpSubject();

    Livewire::test('pages::instruments.start-calibration', [
        'instrument' => 1,
        'instrumentType' => 11,
    ])
        ->assertSee('Start Calibration')
        ->assertDontSee('Requirement Modes')
        ->assertDontSee('>test_profile</dt>', false);
});
