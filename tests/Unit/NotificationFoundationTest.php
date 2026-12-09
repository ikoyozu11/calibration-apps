<?php

it('guards the global Livewire notification listeners against duplicate registration', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');

    expect($source)->not->toBeFalse()
        ->and(substr_count($source, 'window.__instrumentsDeskNotificationsRegistered = true'))->toBe(1)
        ->and(substr_count($source, "document.addEventListener('livewire:init'"))->toBe(1)
        ->and($source)->toContain("window.Livewire.on('instruments-desk-notification'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-calibration-saved'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-test-tables-pinned'")
        ->and($source)->toContain('instruments-desk-swal-precision')
        ->and($source)->toContain("confirmButtonText: 'Continue Recording'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-terminal-success'")
        ->and($source)->toContain('window.location.reload()')
        ->and($source)->toContain("title: 'Calibration Completed'")
        ->and($source)->toContain('confirmButtonText: `View Calibration Detail ${precisionCompletionArrowButtonIcon()}`')
        ->and($source)->toContain('function precisionCompletionCheckButtonIcon')
        ->and($source)->toContain('function precisionCompletionArrowButtonIcon')
        ->and($source)->toContain('function precisionCompletionLoadingIcon')
        ->and($source)->toContain('showLoaderOnConfirm: false')
        ->and($source)->toContain('Completing...</span>')
        ->and($source)->toContain('activeCompletionScrollPosition')
        ->and($source)->toContain("document.addEventListener('livewire:updated', restoreCompletionScrollPosition)")
        ->and($source)->toContain('instruments-desk-swal-precision-completion')
        ->and($source)->toContain('completion_transition')
        ->and($source)->toContain('function showCompletionSuccess')
        ->and($source)->toContain("completionType = 'internal'")
        ->and($source)->toContain('Vendor certificate retained')
        ->and($source)->toContain("['internal', 'external'].includes(completionType)")
        ->and($source)->toContain('function synchronizeCalibrationCompletionScrollPosition')
        ->and($source)->toContain('recentTerminalSuccesses')
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-cancellation'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-activity-removal'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-standard-removal'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-template-recovery'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-test-result-clear'")
        ->and($source)->toContain("window.Livewire.on('instruments-desk-confirm-completion'")
        ->and($source)->toContain("document.addEventListener('livewire-upload-start'")
        ->and($source)->toContain("document.addEventListener('livewire-upload-progress'")
        ->and($source)->toContain("document.addEventListener('livewire-upload-finish'")
        ->and($source)->toContain("document.addEventListener('livewire-upload-error'")
        ->and($source)->toContain("input.dataset.externalPdfReady !== 'true'")
        ->and($source)->toContain("title: 'Saving Certificate...'")
        ->and($source)->toContain("notify('success', 'Certificate Uploaded', 'External certificate PDF uploaded successfully.')")
        ->and($source)->toContain("notify('error', 'Upload Failed', outcome.message)")
        ->and($source)->toContain("notify('success', 'Certificate Removed', 'The active external certificate has been removed.')")
        ->and($source)->toContain("notify('error', 'Removal Failed', outcome.message)")
        ->and($source)->toContain('void confirmExternalPdfUpload({');
});

it('uses precision confirmation for user access changes and toasts for external document outcomes', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');

    expect($source)->not->toBeFalse()
        ->and($source)->toContain('async function confirmUserStatusChange({ componentId, userId, userName, username, activate = false })')
        ->and($source)->toContain("variant: activate ? 'standard' : 'destructive'")
        ->and($source)->toContain("icon: activate ? 'user-check' : 'user-x'")
        ->and($source)->toContain('escapeHtml(username ?? \'Unavailable\')')
        ->and($source)->toContain("notify('success', 'Certificate Uploaded', 'External certificate PDF uploaded successfully.')")
        ->and($source)->toContain("notify('error', 'Upload Failed', outcome.message)")
        ->and($source)->toContain("notify('success', 'Certificate Removed', 'The active external certificate has been removed.')")
        ->and($source)->toContain("notify('error', 'Removal Failed', outcome.message)")
        ->and($source)->not->toContain("title: 'Upload Successful!'")
        ->and($source)->not->toContain("title: 'PDF Removed Successfully!'");
});

it('suspends only the originating modal instead of its Livewire workspace', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');

    expect($source)->not->toBeFalse()
        ->and($source)->toContain("const hasPresentationOverlay = dialog.parentElement?.getAttribute('role') === 'presentation';")
        ->and($source)->toContain('const overlay = hasPresentationOverlay ? dialog.parentElement : dialog;')
        ->and($source)->toContain('const panel = hasPresentationOverlay ? dialog : (dialog.firstElementChild ?? dialog);')
        ->and($source)->not->toContain('overlay: panel.parentElement')
        ->and($source)->toContain('if (suspension.panel !== suspension.overlay)')
        ->and($source)->toContain('element.classList.remove(\'instruments-desk-modal-suspended\');');
});

it('supports shared toast titles and descriptions with semantic lifecycle styling', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $styles = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($source)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($source)->toContain('function notify(type, title, description = \'\')')
        ->and($source)->toContain('text: description || undefined')
        ->and($source)->toContain('title, description })')
        ->and($source)->toContain("timer: ['error', 'warning'].includes(type) ? 6000 : 4000")
        ->and($styles)->toContain('.swal2-toast.instruments-desk-swal-toast')
        ->and($styles)->toContain('background: #ffffff;')
        ->and($styles)->toContain('border-radius: 0.8125rem;')
        ->and($styles)->toContain('.swal2-toast.instruments-desk-swal-toast.swal2-icon-success')
        ->and($styles)->toContain('.swal2-toast.instruments-desk-swal-toast .swal2-close')
        ->and($styles)->toContain('.instruments-desk-swal-toast-show')
        ->and($styles)->toContain('@media (prefers-reduced-motion: reduce)');
});

it('keeps internal completion feedback scoped to the precision transition', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/pages/calibrations/⚡show.blade.php');

    expect($source)->not->toBeFalse()
        ->and($view)->not->toBeFalse()
        ->and($source)->toContain("if (title !== 'Complete Calibration')")
        ->and($source)->toContain('allowOutsideClick: false')
        ->and($source)->toContain('allowEscapeKey: false')
        ->and($view)->toContain('public bool $completionAcknowledgementOpen = false;')
        ->and($view)->toContain('$this->completionAcknowledgementOpen && (string) $fresh->session_status === Calibration::STATUS_COMPLETED')
        ->and($view)->toContain('public bool $cancellationAcknowledgementOpen = false;')
        ->and($view)->toContain('$this->cancellationAcknowledgementOpen && (string) $fresh->session_status === Calibration::STATUS_CANCELLED')
        ->and($view)->toContain("completionType: 'external'")
        ->and($view)->toContain("title: 'Complete Calibration'")
        ->and($view)->toContain('$this->cancellationAcknowledgementOpen');
});

it('keeps cancellation feedback on the scoped precision acknowledgment path', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $styles = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($source)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($source)->toContain('function showCancellationSuccess')
        ->and($source)->toContain('activeCancellationScrollPosition')
        ->and($source)->toContain('Cancelling...</span>')
        ->and($source)->toContain("title === 'Calibration Cancelled'")
        ->and($source)->toContain('instruments-desk-swal-precision-cancellation')
        ->and($source)->toContain('data-cancellation-reason')
        ->and($styles)->toContain('.instruments-desk-swal-precision-cancellation.swal2-popup')
        ->and($styles)->toContain('background: #fff1e2;')
        ->and($styles)->toContain('background: #b83232;');
});

it('keeps start calibration feedback on the compact precision path', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $styles = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($source)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($source)->toContain('function confirmStartCalibration')
        ->and($source)->toContain('instruments-desk-swal-precision-start')
        ->and($source)->toContain('Starting...</span>')
        ->and($source)->toContain('showLoaderOnConfirm: false')
        ->and($source)->toContain('activeStartCalibrationScrollPosition')
        ->and($source)->toContain('Environment Recording')
        ->and($source)->toContain('escapeHtml(optionalValue(instrumentName))')
        ->and($source)->toContain('escapeHtml(optionalValue(serialNumber))')
        ->and($styles)->toContain('.instruments-desk-swal-precision-start.swal2-popup .instruments-desk-swal-precision-title')
        ->and($styles)->toContain('color: #173b60;')
        ->and($styles)->toContain('color: #64748b;')
        ->and($styles)->toContain('.instruments-desk-swal-precision-start.swal2-popup .instruments-desk-swal-precision-start-confirm')
        ->and($styles)->toContain('stroke: currentColor;');
});

it('keeps saved and pinned feedback on the shared compact precision foundation', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $styles = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($source)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($source)->toContain('instruments-desk-swal-precision-success')
        ->and($source)->toContain('instruments-desk-swal-precision-actions instruments-desk-swal-precision-single-action')
        ->and($styles)->toContain('.swal2-popup.instruments-desk-swal-precision')
        ->and($styles)->toContain('.swal2-popup.instruments-desk-swal-precision-success .swal2-icon')
        ->and($styles)->toContain('.swal2-popup.instruments-desk-swal-precision-unsaved.swal2-popup .instruments-desk-swal-precision-cancel')
        ->and($styles)->toContain('border: 1px solid #bc3030;')
        ->and($styles)->toContain('width: 4rem;')
        ->and($styles)->toContain('border-radius: 1rem;')
        ->and($styles)->toContain('color: #173b60;')
        ->and($styles)->toContain('color: #64748b;');
});

it('keeps management feedback on scoped precision semantics without changing calibration dialogs', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $styles = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($source)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($source)->toContain('function precisionConfirmation')
        ->and($source)->toContain("variant: 'management-unsaved'")
        ->and($source)->toContain("cancelButtonText: 'Continue Editing'")
        ->and($source)->toContain("confirmButtonText: 'Discard Changes'")
        ->and($source)->toContain("title: 'Delete Standard?'")
        ->and($source)->toContain("title: 'Delete Activity?'")
        ->and($styles)->toContain('.swal2-popup.instruments-desk-swal-precision-management-unsaved')
        ->and($styles)->toContain('border: 1px solid #bc3030;')
        ->and($styles)->toContain('background: #28536f;');
});

it('uses the precision foundation for remove, clear, and recovery confirmations', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');

    expect($source)->not->toBeFalse();

    foreach ([
        'confirmActivityRemoval',
        'confirmStandardRemoval',
        'confirmStandardAssignmentRemoval',
        'confirmExternalPdfUpload',
        'confirmExternalPdfRemoval',
        'confirmTestResultClear',
        'confirmTemplateRecovery',
    ] as $functionName) {
        $start = strpos($source, 'async function '.$functionName);
        $end = $start === false ? false : strpos($source, "\nasync function", $start + 1);
        $body = $start === false
            ? ''
            : substr($source, $start, $end === false ? null : $end - $start);

        expect($start)->not->toBeFalse()
            ->and($body)->toContain('...precisionConfirmation({');

        if (! in_array($functionName, ['confirmExternalPdfUpload', 'confirmExternalPdfRemoval'], true)) {
            expect($body)->not->toContain("popup: 'instruments-desk-swal-modal'");
        }
    }

    expect($source)
        ->toContain("title: 'Remove Standard?'")
        ->toContain("title: 'Remove Activity?'")
        ->toContain("title: 'Remove PDF?'")
        ->toContain("title: 'Clear Test Result?'")
        ->toContain("icon: 'clear'")
        ->toContain('escapeHtml(activityName || \'this activity\')')
        ->toContain('escapeHtml(standardName || \'this standard\')')
        ->toContain('escapeHtml(fileName || \'Selected PDF\')');
});

it('uses the precision foundation for certificate template updates', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/pages/calibrations/⚡show.blade.php');

    expect($source)->not->toBeFalse()
        ->and($view)->not->toBeFalse();

    $start = strpos($source, 'async function confirmCertificateRefresh');
    $end = $start === false ? false : strpos($source, "\nasync function", $start + 1);
    $body = $start === false
        ? ''
        : substr($source, $start, $end === false ? null : $end - $start);

    expect($start)->not->toBeFalse()
        ->and($body)->toContain('...precisionConfirmation({')
        ->and($body)->toContain("title: existingCertificate ? 'Update Certificate?' : 'Generate Certificate?'")
        ->and($body)->toContain("icon: 'restore'")
        ->and($body)->toContain('escapeHtml(certificateNumber)')
        ->and($body)->toContain("confirmButtonText: existingCertificate ? 'Yes, Update' : 'Generate Certificate'")
        ->and($body)->not->toContain("popup: 'instruments-desk-swal-modal'")
        ->and($view)->toContain('data-certificate-number="{{ $this->currentCalibration()->certificate->certificate_number }}"');
});

it('confirms routine internal and external saves before using the shared success toast', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/pages/calibrations/⚡show.blade.php');

    expect($source)->not->toBeFalse()
        ->and($view)->not->toBeFalse()
        ->and($source)->toContain('async function confirmCalibrationSave({ componentId, action })')
        ->and($source)->toContain("['saveChanges', 'saveExternalChanges'].includes(action)")
        ->and($source)->toContain('...precisionConfirmation({')
        ->and($source)->toContain("title: 'Save Calibration Changes?'")
        ->and($source)->toContain("icon: 'save'")
        ->and($source)->toContain("confirmButtonText: 'Yes, Save Changes'")
        ->and($source)->toContain('await component.call(action)')
        ->and($source)->toContain("notify('success', 'Calibration Saved', 'All changes saved successfully. Session remains in progress.')")
        ->and($source)->toContain('window.__instrumentsDeskCalibrationSaveConfirmationRegistered = true')
        ->and($view)->toContain('data-calibration-save-action="saveChanges"')
        ->and($view)->toContain('data-calibration-save-action="saveExternalChanges"');
});

it('synchronizes deferred recording edits with save and complete readiness', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
    $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/pages/calibrations/⚡show.blade.php');

    expect($source)->not->toBeFalse()
        ->and($view)->not->toBeFalse()
        ->and($source)->toContain('function calibrationRecordingEditableSnapshot(root)')
        ->and($source)->toContain('function synchronizeCalibrationRecordingPresentation(root = calibrationRecordingRoot())')
        ->and($source)->toContain("root.dataset.calibrationRecordingClientDirty = 'true'")
        ->and($source)->toContain("button.dataset.calibrationRecordingSaveEligible === 'true'")
        ->and($source)->toContain("button.dataset.calibrationRecordingCompleteEligible === 'true'")
        ->and($source)->toContain('title.textContent = clientOnlyDirty')
        ->and($source)->toContain('text.textContent = clientOnlyDirty')
        ->and($source)->toContain('recordingClientPresentationBaseline = JSON.stringify(calibrationRecordingEditableSnapshot(root))')
        ->and($view)->toContain('data-calibration-recording-pending-input')
        ->and($view)->toContain('data-calibration-recording-save-button')
        ->and($view)->toContain('data-calibration-recording-complete-button')
        ->and($view)->toContain('data-calibration-recording-status-title')
        ->and($view)->toContain('data-calibration-recording-status-text')
        ->and($view)->toContain('data-calibration-recording-status-icon');
});
