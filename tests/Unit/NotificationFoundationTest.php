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
        ->and($source)->toContain("title: 'Upload Successful!'")
        ->and($source)->toContain("title: 'Upload Failed'")
        ->and($source)->toContain('void confirmExternalPdfUpload({');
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
