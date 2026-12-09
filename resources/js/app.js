import Swal from 'sweetalert2';
import { gsap } from 'gsap';

const swalFire = Swal.fire.bind(Swal);

function precisionToastIcon(type) {
    const paths = {
        success: '<path d="m5 12 4 4L19 6" />',
        info: '<path d="M12 10v6M12 7h.01" />',
        warning: '<path d="M12 7v5M12 16h.01" />',
        error: '<path d="m8 8 8 8M16 8l-8 8" />',
    };

    return `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${paths[type] ?? paths.info}</svg>`;
}

const toastDefaults = {
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4000,
    timerProgressBar: true,
    showCloseButton: true,
    closeButtonAriaLabel: 'Dismiss notification',
    customClass: {
        popup: 'instruments-desk-swal-toast',
        title: 'instruments-desk-swal-title',
        closeButton: 'instruments-desk-swal-toast-close',
        timerProgressBar: 'instruments-desk-swal-progress',
    },
    showClass: {
        popup: 'instruments-desk-swal-toast-show',
    },
    hideClass: {
        popup: 'instruments-desk-swal-toast-hide',
    },
};

const toast = {
    fire: (options = {}) => swalFire({
        ...toastDefaults,
        ...options,
        iconHtml: options.iconHtml ?? precisionToastIcon(options.icon),
        customClass: {
            ...toastDefaults.customClass,
            ...(options.customClass ?? {}),
        },
        showClass: {
            ...toastDefaults.showClass,
            ...(options.showClass ?? {}),
        },
        hideClass: {
            ...toastDefaults.hideClass,
            ...(options.hideClass ?? {}),
        },
    }),
};

const modalShowClass = {
    popup: 'instruments-desk-swal-modal-show',
    backdrop: 'instruments-desk-swal-modal-backdrop-show',
};

const modalHideClass = {
    popup: 'instruments-desk-swal-modal-hide',
    backdrop: 'instruments-desk-swal-modal-backdrop-hide',
};

Swal.fire = (options = {}) => {
    if (options.toast === true) {
        return swalFire(options);
    }

    return swalFire({
        ...options,
        showClass: {
            ...modalShowClass,
            ...(options.showClass ?? {}),
        },
        hideClass: {
            ...modalHideClass,
            ...(options.hideClass ?? {}),
        },
    });
};

const notificationKey = (type, title, description = '') => `${type}:${title}:${description}`;
const recentNotifications = new Map();
const recentTerminalSuccesses = new Map();

function notify(type, title, description = '') {
    const key = notificationKey(type, title, description);
    const now = Date.now();
    const lastShownAt = recentNotifications.get(key) ?? 0;

    if (now - lastShownAt < 750) {
        return;
    }

    recentNotifications.set(key, now);
    toast.fire({
        icon: type,
        title,
        text: description || undefined,
        timer: ['error', 'warning'].includes(type) ? 6000 : 4000,
    });
}

function originatingModalForComponent(componentId) {
    if (typeof componentId !== 'string') {
        return null;
    }

    const root = document.querySelector(`[wire\\:id="${CSS.escape(componentId)}"]`)
        ?? document.querySelector(`[data-component-id="${CSS.escape(componentId)}"]`);
    const panels = [...(root?.querySelectorAll('[role="dialog"]') ?? [])];
    const dialog = panels.find((candidate) => {
        const styles = getComputedStyle(candidate);

        return styles.display !== 'none'
            && styles.visibility !== 'hidden'
            && candidate.getAttribute('aria-hidden') !== 'true';
    });

    if (!dialog) {
        return null;
    }

    const hasPresentationOverlay = dialog.parentElement?.getAttribute('role') === 'presentation';
    const overlay = hasPresentationOverlay ? dialog.parentElement : dialog;
    const panel = hasPresentationOverlay ? dialog : (dialog.firstElementChild ?? dialog);

    return {
        overlay,
        panel,
        activeElement: panel.contains(document.activeElement) ? document.activeElement : null,
        panelScrollTop: panel.scrollTop,
        overlayScrollTop: overlay.scrollTop,
        panelAriaHidden: panel.getAttribute('aria-hidden'),
        overlayAriaHidden: overlay.getAttribute('aria-hidden'),
        panelInert: panel.inert,
        overlayInert: overlay.inert,
    };
}

function suspendOriginatingModal(componentId) {
    const suspension = originatingModalForComponent(componentId);

    if (!suspension?.overlay || !suspension.panel) {
        return null;
    }

    suspension.overlay.classList.add('instruments-desk-modal-suspended');
    suspension.panel.classList.add('instruments-desk-modal-suspended');
    suspension.overlay.setAttribute('aria-hidden', 'true');
    suspension.panel.setAttribute('aria-hidden', 'true');
    suspension.overlay.inert = true;
    suspension.panel.inert = true;

    return suspension;
}

function restoreOriginatingModal(suspension) {
    if (!suspension?.panel || !suspension.overlay) {
        return;
    }

    const restoreElement = (element, ariaHidden, inert, scrollTop) => {
        if (!element?.isConnected) {
            return;
        }

        element.classList.remove('instruments-desk-modal-suspended');
        element.inert = inert;

        if (ariaHidden === null) {
            element.removeAttribute('aria-hidden');
        } else {
            element.setAttribute('aria-hidden', ariaHidden);
        }

        element.scrollTop = scrollTop;
    };

    restoreElement(suspension.overlay, suspension.overlayAriaHidden, suspension.overlayInert, suspension.overlayScrollTop);

    if (suspension.panel !== suspension.overlay) {
        restoreElement(suspension.panel, suspension.panelAriaHidden, suspension.panelInert, suspension.panelScrollTop);
    }

    const focusTarget = suspension.activeElement?.isConnected
        ? suspension.activeElement
        : suspension.panel.querySelector('input, select, textarea, button');

    focusTarget?.focus({ preventScroll: true });
}

function releaseOriginatingModal(suspension) {
    if (!suspension?.panel || !suspension.overlay) {
        return;
    }

    const releaseElement = (element, ariaHidden, inert) => {
        if (!element?.isConnected) {
            return;
        }

        element.classList.remove('instruments-desk-modal-suspended');
        element.inert = inert;

        if (ariaHidden === null) {
            element.removeAttribute('aria-hidden');
        } else {
            element.setAttribute('aria-hidden', ariaHidden);
        }
    };

    releaseElement(suspension.overlay, suspension.overlayAriaHidden, suspension.overlayInert);

    if (suspension.panel !== suspension.overlay) {
        releaseElement(suspension.panel, suspension.panelAriaHidden, suspension.panelInert);
    }
}

function beginPrecisionProcessing(label) {
    const confirmButton = Swal.getConfirmButton();
    const cancelButton = Swal.getCancelButton();
    const popup = Swal.getPopup();

    if (!confirmButton) {
        return () => {};
    }

    const originalContent = confirmButton.innerHTML;

    confirmButton.innerHTML = `<span class="instruments-desk-swal-processing-spinner" aria-hidden="true"></span><span>${label}</span>`;
    confirmButton.disabled = true;

    if (cancelButton) {
        cancelButton.disabled = true;
    }

    popup?.setAttribute('aria-busy', 'true');

    return () => {
        if (!confirmButton.isConnected) {
            return;
        }

        confirmButton.innerHTML = originalContent;
        confirmButton.disabled = false;
        cancelButton && (cancelButton.disabled = false);
        popup?.removeAttribute('aria-busy');
    };
}

function precisionSuccessIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m5 12.5 4.25 4.25L19 7" /></svg>';
}

function precisionSuccessInfoRow(icon, text, tone = 'neutral') {
    return `<div class="instruments-desk-swal-precision-info-row">
        <span class="instruments-desk-swal-precision-info-icon instruments-desk-swal-precision-info-icon-${tone}" aria-hidden="true">${icon}</span>
        <span>${text}</span>
    </div>`;
}

function precisionFeedbackIcon(type) {
    const paths = {
        standard: '<path d="M12 5v14M5 12h14" />',
        database: '<ellipse cx="12" cy="6" rx="7" ry="3" /><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6" />',
        save: '<path d="M5 4.5h11l3 3v12H5zM8 4.5v5h7v-5M8 19.5v-5h8v5" />',
        warning: '<path d="m12 4 8 15H4L12 4Z" /><path d="M12 9v4M12 16h.01" />',
        danger: '<path d="M6 7h12M9 7V5h6v2m-8 0 1 12h8l1-12M10 10v6M14 10v6" />',
        identity: '<circle cx="12" cy="8" r="3" /><path d="M5 20c.8-3.2 3.1-5 7-5s6.2 1.8 7 5" />',
        'user-check': '<circle cx="9" cy="8" r="3" /><path d="M2.5 20c.7-3.1 2.9-5 6.5-5 1.6 0 2.9.3 4 1M15 16l2 2 4-4" />',
        'user-x': '<circle cx="9" cy="8" r="3" /><path d="M2.5 20c.7-3.1 2.9-5 6.5-5 1.6 0 2.9.3 4 1M16 16l5 5M21 16l-5 5" />',
        assignment: '<path d="M7 12h10M12 7l5 5-5 5" /><path d="M4 5h5M4 19h5" />',
        archive: '<path d="M4 7h16v13H4zM3 4h18v3H3zM9 12h6" />',
        fork: '<path d="M6 4v7a3 3 0 0 0 3 3h6a3 3 0 0 1 3 3v3M6 4h5M6 4v5M18 20l-3-3 3-3" />',
        restore: '<path d="M4 7h16v13H4zM3 4h18v3H3zM9 13h6M12 10v6m0 0-2-2m2 2 2-2" />',
        clear: '<path d="m7 16 7.5-7.5a2.12 2.12 0 0 1 3 0l1 1a2.12 2.12 0 0 1 0 3L11 20H5l-2-2 4-4Z" /><path d="m12 11 4 4M13 20h8" />',
    };

    return `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${paths[type] ?? paths.standard}</svg>`;
}

function precisionFeedbackPanel({ heading, body, tone = 'info', icon = 'standard' }) {
    return `<div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-panel-${tone}">
        <div class="instruments-desk-swal-precision-panel-heading">
            <span class="instruments-desk-swal-precision-info-icon" aria-hidden="true">${precisionFeedbackIcon(icon)}</span>
            <strong>${heading}</strong>
        </div>
        <p>${body}</p>
    </div>`;
}

function precisionConfirmation({
    variant = 'standard',
    icon = 'standard',
    title,
    description,
    infoHtml = '',
    confirmButtonText,
    cancelButtonText = 'Cancel',
    reverseButtons = true,
    focusConfirm = false,
    showLoaderOnConfirm = false,
}) {
    return {
        icon: 'info',
        iconHtml: precisionFeedbackIcon(icon),
        title,
        html: `<p class="instruments-desk-swal-precision-description">${description}</p>${infoHtml}`,
        showCancelButton: true,
        confirmButtonText,
        cancelButtonText,
        reverseButtons,
        focusConfirm,
        focusCancel: !focusConfirm,
        showLoaderOnConfirm,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: `instruments-desk-swal-precision instruments-desk-swal-precision-${variant}`,
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
    };
}

function showPrecisionSuccess({ kind, tableNames = [], tableCount = 0, external = false, certificateSaved = false }) {
    if (kind === 'calibration-saved') {
        notify('success', 'Calibration Saved', 'All changes saved successfully. Session remains in progress.');

        return;
    }

    const isPinned = kind === 'test-tables-pinned';
    const safeTableNames = Array.isArray(tableNames)
        ? tableNames.filter((name) => typeof name === 'string' && name.trim() !== '')
        : [];
    const safeTableCount = Number.isInteger(tableCount) && tableCount > 0
        ? tableCount
        : safeTableNames.length;
    const tableLabel = safeTableCount === 1 ? 'test table initialized' : 'test tables initialized';
    const tableSummary = safeTableNames.length > 0
        ? safeTableNames.map((name) => `<span>${escapeHtml(name)}</span>`).join('')
        : '<span>Initialized test tables</span>';
    const info = isPinned
        ? `<div class="instruments-desk-swal-precision-info-panel">
            <div class="instruments-desk-swal-precision-table-summary">
                <span class="instruments-desk-swal-precision-table-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5h16v13H4zM4 9.5h16M8 5.5v13M16 5.5v13" /></svg></span>
                <span class="instruments-desk-swal-precision-table-names">${tableSummary}</span>
            </div>
            ${precisionSuccessInfoRow(precisionSuccessIcon(), `${safeTableCount} ${tableLabel}`, 'success')}
        </div>`
        : `<div class="instruments-desk-swal-precision-info-panel">
            ${precisionSuccessInfoRow(precisionSuccessIcon(), 'All changes saved', 'success')}
            ${precisionSuccessInfoRow('<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4.5h9l3 3v12H6zM15 4.5v3h3M9 12h6M9 15h6" /></svg>', external && certificateSaved ? 'Certificate saved and session remains in progress' : 'Session remains in progress')}
        </div>`;

    return Swal.fire({
        icon: 'success',
        iconHtml: precisionSuccessIcon(),
        title: isPinned ? 'Test Tables Pinned' : 'Calibration Saved',
        html: `<p class="instruments-desk-swal-precision-description">${isPinned
            ? 'The configured test tables are ready for recording calibration measurements.'
            : external
                ? 'Your external calibration information has been saved successfully.'
                : 'Your calibration results have been saved successfully.'}</p>${info}`,
        confirmButtonText: 'Continue Recording',
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-success',
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions instruments-desk-swal-precision-single-action',
            confirmButton: 'instruments-desk-swal-precision-confirm',
        },
        buttonsStyling: false,
        showCancelButton: false,
        allowOutsideClick: false,
        allowEscapeKey: true,
        focusConfirm: true,
    });
}

async function confirmCalibrationSave({ componentId, action }) {
    if (typeof componentId !== 'string' || !['saveChanges', 'saveExternalChanges'].includes(action) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    let saving = false;

    await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'save',
            title: 'Save Calibration Changes?',
            description: 'Are you sure you want to save all pending changes to this calibration session?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Save scope',
                body: 'All pending changes will be saved.<br>Session will remain in progress.',
                icon: 'save',
            }),
            confirmButtonText: 'Yes, Save Changes',
            cancelButtonText: 'Cancel',
        }),
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            saving = true;
            recordingSaveRevision = recordingClientEditRevision;
            const restoreProcessing = beginPrecisionProcessing('Saving...');

            try {
                await component.call(action);

                return true;
            } catch (error) {
                saving = false;
                restoreProcessing();
                Swal.showValidationMessage('The calibration changes could not be saved. Please try again.');

                return undefined;
            }
        },
    });
}

window.addEventListener('instruments-desk-flash-notification', (event) => {
    const { type = 'success', message = '' } = event.detail ?? {};

    if (message !== '') {
        notify(type, message);
    }
});

function formatExternalPdfSize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 1) {
        return '';
    }

    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

let pendingExternalPdfUpload = null;
let pendingExternalPdfRemoval = null;

function resolveExternalPdfUpload(outcome) {
    if (pendingExternalPdfUpload === null) {
        return;
    }

    pendingExternalPdfUpload.resolve(outcome);
}

function resolveExternalPdfRemoval(outcome) {
    if (pendingExternalPdfRemoval === null) {
        return;
    }

    pendingExternalPdfRemoval.resolve(outcome);
}

function clearExternalPdfSelection(form, { syncComponent = true } = {}) {
    if (!form) {
        return;
    }

    const input = form.querySelector('[data-external-pdf-input]');
    const empty = form.querySelector('[data-external-pdf-empty]');
    const summary = form.querySelector('[data-external-pdf-summary]');
    const submit = form.querySelector('[data-external-pdf-submit]');
    const progressContainer = form.querySelector('[data-external-pdf-progress-container]');
    const progress = form.querySelector('[data-external-pdf-progress]');
    const progressFill = form.querySelector('[data-external-pdf-progress-fill]');
    const progressValue = form.querySelector('[data-external-pdf-progress-value]');
    const ready = form.querySelector('[data-external-pdf-ready]');

    if (input) {
        input.value = '';
    }

    if (summary) {
        summary.classList.add('hidden');
        summary.classList.remove('flex');
    }

    if (empty && form.dataset.externalPdfHasActive !== 'true') {
        empty.classList.remove('hidden');
    }

    if (submit) {
        submit.disabled = true;
    }

    progressContainer?.classList.add('hidden');
    ready?.classList.add('hidden');
    if (progress) {
        progress.setAttribute('aria-valuenow', '0');
    }
    if (progressFill) {
        progressFill.style.width = '0%';
    }
    if (progressValue) {
        progressValue.textContent = '0%';
    }

    if (input) {
        delete input.dataset.externalPdfReady;
        delete input.dataset.externalPdfUploading;
    }

    const componentId = form.closest('[data-component-id]')?.dataset.componentId;
    const component = typeof componentId === 'string' ? window.Livewire?.find(componentId) : null;

    if (syncComponent && component) {
        component.set('externalCertificatePdf', null);
    }
}

function updateExternalPdfProgress(input, percentage) {
    const form = input.closest('[data-external-pdf-form]');
    const progressContainer = form?.querySelector('[data-external-pdf-progress-container]');
    const progress = form?.querySelector('[data-external-pdf-progress]');
    const progressFill = form?.querySelector('[data-external-pdf-progress-fill]');
    const progressValue = form?.querySelector('[data-external-pdf-progress-value]');
    const ready = form?.querySelector('[data-external-pdf-ready]');
    const value = Math.min(100, Math.max(0, Math.round(Number(percentage) || 0)));

    if (!form || !progressContainer || !progress || !progressFill || !progressValue) {
        return;
    }

    progressContainer.classList.remove('hidden');
    ready?.classList.add('hidden');
    progress.setAttribute('aria-valuenow', String(value));
    progressFill.style.width = `${value}%`;
    progressValue.textContent = `${value}%`;
}

function setExternalPdfPreview(form, file) {
    const input = form.querySelector('[data-external-pdf-input]');
    const empty = form.querySelector('[data-external-pdf-empty]');
    const summary = form.querySelector('[data-external-pdf-summary]');
    const name = form.querySelector('[data-external-pdf-name]');
    const meta = form.querySelector('[data-external-pdf-meta]');
    const submit = form.querySelector('[data-external-pdf-submit]');

    if (name) {
        name.textContent = file.name;
    }

    if (meta) {
        meta.textContent = `PDF · ${formatExternalPdfSize(file.size)}`;
    }

    summary?.classList.remove('hidden');
    summary?.classList.add('flex');
    empty?.classList.add('hidden');

    if (input) {
        input.dataset.externalPdfReady = 'false';
        input.dataset.externalPdfUploading = 'true';
        updateExternalPdfProgress(input, 0);
    }

    if (submit) {
        submit.disabled = true;
    }
}

function setExternalPdfUploadFinished(input) {
    const form = input.closest('[data-external-pdf-form]');
    const submit = form?.querySelector('[data-external-pdf-submit]');
    const progressContainer = form?.querySelector('[data-external-pdf-progress-container]');
    const ready = form?.querySelector('[data-external-pdf-ready]');

    if (!form || !input.files?.[0]) {
        return;
    }

    input.dataset.externalPdfReady = 'true';
    input.dataset.externalPdfUploading = 'false';
    progressContainer?.classList.add('hidden');
    ready?.classList.remove('hidden');
    if (submit) {
        submit.disabled = false;
    }
}

async function confirmExternalPdfUpload({ componentId, fileName, fileSize }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (! component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    let uploading = false;
    let outcome = null;
    const sizeLabel = formatExternalPdfSize(Number(fileSize));
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'archive',
            title: 'Upload Certificate?',
            description: 'Upload this external calibration certificate to the current session?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Selected document',
                body: `<strong>${escapeHtml(fileName || 'Selected PDF')}</strong>${sizeLabel ? `<br>${escapeHtml(sizeLabel)}` : ''}`,
                icon: 'archive',
            }),
            confirmButtonText: 'Yes, Upload PDF',
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: true,
        }),
        preConfirm: async () => {
            if (uploading) {
                return undefined;
            }

            uploading = true;
            Swal.update({
                title: 'Saving Certificate...',
                html: '<p class="instruments-desk-swal-text">Please wait while your certificate is being saved.</p>',
            });
            Swal.showLoading();

            const outcomePromise = new Promise((resolve) => {
                pendingExternalPdfUpload = { resolve };
            });

            try {
                await component.call('uploadExternalDocument');
                outcome = await outcomePromise;
            } catch (error) {
                uploading = false;
                outcome = {
                    success: false,
                    message: 'The certificate upload could not be completed. Please try again.',
                };
            } finally {
                pendingExternalPdfUpload = null;
            }

            return true;
        },
    });

    if (result.isConfirmed && outcome?.success === true) {
        notify('success', 'Certificate Uploaded', 'External certificate PDF uploaded successfully.');
    }

    if (result.isConfirmed && outcome?.success === false) {
        notify('error', 'Upload Failed', outcome.message);
    }

    return result;
}

async function confirmExternalPdfRemoval({ componentId, documentId, fileName }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(documentId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    let removing = false;
    let outcome = null;
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive',
            icon: 'danger',
            title: 'Remove PDF?',
            description: `Remove <strong>${escapeHtml(fileName || 'Selected PDF')}</strong> from the current Calibration Session?`,
            infoHtml: precisionFeedbackPanel({
                heading: 'Document history',
                body: 'The document will be removed from the active session. Its historical record will be retained.',
                tone: 'warning',
                icon: 'archive',
            }),
            confirmButtonText: 'Remove PDF',
            cancelButtonText: 'Cancel',
        }),
        preConfirm: async () => {
            if (removing) {
                return undefined;
            }

            removing = true;
            Swal.update({
                title: 'Removing PDF...',
                html: '<p class="instruments-desk-swal-text">Please wait while the active document is being removed.</p>',
            });
            Swal.showLoading();

            const outcomePromise = new Promise((resolve) => {
                pendingExternalPdfRemoval = { resolve };
            });

            try {
                await component.call('removeExternalDocument', Number(documentId));
                outcome = await outcomePromise;
            } catch (error) {
                outcome = {
                    success: false,
                    message: 'The certificate could not be removed. Please try again.',
                };
            } finally {
                pendingExternalPdfRemoval = null;
            }

            return true;
        },
    });

    if (result.isConfirmed && outcome?.success === true) {
        notify('success', 'Certificate Removed', 'The active external certificate has been removed.');
    }

    if (result.isConfirmed && outcome?.success === false) {
        notify('error', 'Removal Failed', outcome.message);
    }

    return result;
}

function registerExternalPdfUpload() {
    if (window.__instrumentsDeskExternalPdfUploadRegistered) {
        return;
    }

    window.__instrumentsDeskExternalPdfUploadRegistered = true;

    document.addEventListener('change', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (!input) {
            return;
        }

        const form = input.closest('[data-external-pdf-form]');
        const file = input.files?.[0];

        if (!form || !file) {
            return;
        }

        const maxBytes = Number(input.closest('[data-component-id]')?.dataset.externalPdfMaxBytes ?? 0);
        const isPdf = file.name.toLowerCase().endsWith('.pdf') && (!file.type || file.type === 'application/pdf');

        if (!isPdf) {
            notify('error', 'Only PDF files are allowed.');
            clearExternalPdfSelection(form);

            return;
        }

        if (maxBytes > 0 && file.size > maxBytes) {
            notify('error', 'The selected PDF exceeds the maximum allowed file size.');
            clearExternalPdfSelection(form);

            return;
        }

        setExternalPdfPreview(form, file);
    });

    document.addEventListener('livewire-upload-start', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (input) {
            input.dataset.externalPdfUploading = 'true';
            input.dataset.externalPdfReady = 'false';
            input.closest('[data-external-pdf-form]')?.querySelector('[data-external-pdf-submit]')?.setAttribute('disabled', 'disabled');
        }
    });

    document.addEventListener('livewire-upload-finish', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (input) {
            setExternalPdfUploadFinished(input);
        }
    });

    document.addEventListener('livewire-upload-progress', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (input) {
            updateExternalPdfProgress(input, event.detail?.progress);
        }
    });

    document.addEventListener('livewire-upload-error', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (input) {
            notify('error', 'The PDF could not be prepared for upload. Please try again.');
            clearExternalPdfSelection(input.closest('[data-external-pdf-form]'));
        }
    });

    document.addEventListener('livewire-upload-cancel', (event) => {
        const input = event.target.closest('[data-external-pdf-input]');

        if (input) {
            clearExternalPdfSelection(input.closest('[data-external-pdf-form]'));
        }
    });

    document.addEventListener('click', (event) => {
        const picker = event.target.closest('[data-external-pdf-picker]');
        const remove = event.target.closest('[data-external-pdf-remove]');
        const removeDocument = event.target.closest('[data-external-pdf-remove-document]');

        if (removeDocument) {
            event.preventDefault();
            const root = removeDocument.closest('[data-component-id]');

            void confirmExternalPdfRemoval({
                componentId: root?.dataset.componentId,
                documentId: removeDocument.dataset.documentId,
                fileName: removeDocument.dataset.fileName,
            });

            return;
        }

        if (picker) {
            event.preventDefault();
            picker.closest('[data-external-pdf-form]')?.querySelector('[data-external-pdf-input]')?.click();

            return;
        }

        if (remove) {
            event.preventDefault();
            clearExternalPdfSelection(remove.closest('[data-external-pdf-form]'));
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-external-pdf-form]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const input = form.querySelector('[data-external-pdf-input]');
        const file = input?.files?.[0];

        if (!file) {
            notify('error', 'Please select a PDF file.');

            return;
        }

        if (input.dataset.externalPdfUploading === 'true' || input.dataset.externalPdfReady !== 'true') {
            notify('info', 'Please wait until the selected PDF is ready to upload.');

            return;
        }

        const componentId = form.closest('[data-component-id]')?.dataset.componentId;

        void confirmExternalPdfUpload({
            componentId,
            fileName: file.name,
            fileSize: file.size,
        });
    });
}

async function showTerminalSuccess({ icon, title, text, confirmText, calibrationId, completionType }) {
    const key = `${calibrationId ?? 'unknown'}:${icon}:${title}:${text}:${confirmText}`;
    const now = Date.now();
    const lastShownAt = recentTerminalSuccesses.get(key) ?? 0;

    if (now - lastShownAt < 750) {
        return;
    }

    recentTerminalSuccesses.set(key, now);

    if (title === 'Calibration Completed!' && ['internal', 'external'].includes(completionType)) {
        if (Swal.isVisible()) {
            await Swal.close();
        }

        await showCompletionSuccess({ calibrationId, completionType });

        return;
    }

    if (title === 'Calibration Cancelled') {
        if (Swal.isVisible()) {
            await Swal.close();
        }

        await showCancellationSuccess({ calibrationId });

        return;
    }

    const result = await Swal.fire({
        icon,
        title,
        text,
        confirmButtonText: confirmText,
        customClass: {
            popup: 'instruments-desk-swal-modal',
            title: 'instruments-desk-swal-title',
            htmlContainer: 'instruments-desk-swal-text',
            confirmButton: 'instruments-desk-swal-confirm',
        },
    });

    if (result.isConfirmed) {
        window.location.reload();
    }
}

function precisionCompletionIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 4.5h9l3 3v12H6zM15 4.5v3h3M9 13h2l1.5 1.5L15.5 11" /></svg>';
}

function precisionLockIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5.5" y="10" width="13" height="10" rx="2" /><path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" /></svg>';
}

function precisionCertificateIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 3.75h9l3 3v13.5H6zM15 3.75v3h3M9 12h6M9 15h4" /></svg>';
}

function precisionCompletionCheckButtonIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m5 12.5 4.25 4.25L19 7" /></svg>';
}

function precisionCancellationXButtonIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18" /></svg>';
}

function precisionCompletionArrowButtonIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h13M13 6l6 6-6 6" /></svg>';
}

function precisionCompletionLoadingIcon() {
    return '<svg class="instruments-desk-swal-precision-completion-spinner" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.64 5.64l2.12 2.12M16.24 16.24l2.12 2.12M18.36 5.64l-2.12 2.12M7.76 16.24l-2.12 2.12" /></svg>';
}

function precisionInstrumentIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 18.5h14M7 18.5V10a5 5 0 0 1 10 0v8.5M9.5 10h5M12 10v4.5" /></svg>';
}

function precisionInfoIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.5" /><path d="M12 10.5v5M12 7.75h.01" /></svg>';
}

function precisionPlayButtonIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m8 5.5 10 6.5-10 6.5z" /></svg>';
}

let activeStartCalibrationScrollPosition = null;

function captureStartCalibrationScrollPosition() {
    const owner = document.scrollingElement ?? document.documentElement;

    return {
        owner,
        top: owner.scrollTop,
        left: owner.scrollLeft,
    };
}

function restoreStartCalibrationScrollPosition() {
    const position = activeStartCalibrationScrollPosition;

    if (!position || !position.owner?.isConnected) {
        return;
    }

    position.owner.scrollTo({ top: position.top, left: position.left, behavior: 'auto' });
    requestAnimationFrame(() => {
        if (activeStartCalibrationScrollPosition !== position) {
            return;
        }

        position.owner.scrollTo({ top: position.top, left: position.left, behavior: 'auto' });
    });
}

function clearStartCalibrationScrollPosition() {
    activeStartCalibrationScrollPosition = null;
}

let activeCompletionScrollPosition = null;

function captureCompletionScrollPosition() {
    const owner = document.scrollingElement ?? document.documentElement;

    return {
        owner,
        top: owner.scrollTop,
        left: owner.scrollLeft,
    };
}

function restoreCompletionScrollPosition() {
    const position = activeCompletionScrollPosition;

    if (!position?.owner) {
        return;
    }

    const restore = () => {
        if (activeCompletionScrollPosition !== position) {
            return;
        }

        position.owner.scrollTo({
            top: position.top,
            left: position.left,
            behavior: 'auto',
        });
    };

    restore();
    requestAnimationFrame(restore);
}

function clearCompletionScrollPosition() {
    activeCompletionScrollPosition = null;
}

async function showCompletionSuccess({ calibrationId, completionType = 'internal' }) {
    restoreCompletionScrollPosition();

    const isExternalCompletion = completionType === 'external';
    const description = isExternalCompletion
        ? 'The external calibration session has been completed successfully.'
        : 'The calibration session has been completed successfully.';
    const summary = isExternalCompletion
        ? `${precisionSuccessInfoRow(precisionSuccessIcon(), 'Calibration information finalized', 'success')}
                ${precisionSuccessInfoRow(precisionCertificateIcon(), 'Vendor certificate retained', 'success')}
                ${precisionSuccessInfoRow(precisionLockIcon(), 'Session secured as read-only')}`
        : `${precisionSuccessInfoRow(precisionSuccessIcon(), 'Calibration results finalized', 'success')}
                ${precisionSuccessInfoRow(precisionLockIcon(), 'Session secured as read-only')}
                ${precisionSuccessInfoRow(precisionCertificateIcon(), 'Certificate generated', 'success')}`;

    const result = await Swal.fire({
        iconHtml: precisionSuccessIcon(),
        title: 'Calibration Completed',
        html: `<p class="instruments-desk-swal-precision-description">${description}</p>
            <div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-completion-info-panel">
                ${summary}
            </div>`,
        confirmButtonText: `View Calibration Detail ${precisionCompletionArrowButtonIcon()}`,
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-completion',
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions instruments-desk-swal-precision-single-action',
            confirmButton: 'instruments-desk-swal-precision-confirm',
        },
        buttonsStyling: false,
        showCancelButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        focusConfirm: true,
    });

    if (result.isConfirmed) {
        clearCompletionScrollPosition();
        navigateToCalibrationDetail(calibrationId);
    }
}

function precisionHistoryIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 6.5h14M5 11.5h14M5 16.5h9" /><path d="M4 3.5h16v17H4z" /></svg>';
}

function precisionDatabaseIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><ellipse cx="12" cy="5.5" rx="7" ry="3" /><path d="M5 5.5v6c0 1.66 3.13 3 7 3s7-1.34 7-3v-6M5 11.5v6c0 1.66 3.13 3 7 3s7-1.34 7-3v-6" /></svg>';
}

function precisionFileXIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 3.75h8l4 4v12.5H6zM14 3.75v4h4M9.5 13.5l5 5M14.5 13.5l-5 5" /></svg>';
}

function precisionWarningIcon() {
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 4 8 15H4z" /><path d="M12 9v4.5M12 16.5h.01" /></svg>';
}

let activeCancellationScrollPosition = null;

function captureCancellationScrollPosition() {
    const owner = document.scrollingElement ?? document.documentElement;

    return {
        owner,
        top: owner.scrollTop,
        left: owner.scrollLeft,
    };
}

function restoreCancellationScrollPosition() {
    const position = activeCancellationScrollPosition;

    if (!position?.owner) {
        return;
    }

    const restore = () => {
        if (activeCancellationScrollPosition !== position || !position.owner.isConnected) {
            return;
        }

        position.owner.scrollTo({
            top: position.top,
            left: position.left,
            behavior: 'auto',
        });
    };

    restore();
    requestAnimationFrame(restore);
}

function clearCancellationScrollPosition() {
    activeCancellationScrollPosition = null;
}

async function showCancellationSuccess({ calibrationId }) {
    restoreCancellationScrollPosition();

    const result = await Swal.fire({
        iconHtml: precisionCompletionIcon(),
        title: 'Calibration Cancelled',
        html: `<p class="instruments-desk-swal-precision-description">The calibration session has been cancelled successfully.</p>
            <div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-cancellation-success-info-panel">
                ${precisionSuccessInfoRow(precisionHistoryIcon(), 'Session retained in history')}
                ${precisionSuccessInfoRow(precisionDatabaseIcon(), 'Saved calibration data retained')}
                ${precisionSuccessInfoRow(precisionLockIcon(), 'Session secured as read-only')}
            </div>`,
        confirmButtonText: `View Calibration Detail ${precisionCompletionArrowButtonIcon()}`,
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-cancellation-success',
            icon: 'instruments-desk-swal-precision-icon instruments-desk-swal-precision-cancellation-success-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions instruments-desk-swal-precision-single-action',
            confirmButton: 'instruments-desk-swal-precision-confirm',
        },
        buttonsStyling: false,
        showCancelButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        focusConfirm: true,
    });

    if (result.isConfirmed) {
        clearCancellationScrollPosition();
        navigateToCalibrationDetail(calibrationId);
    }
}

function navigateToCalibrationDetail(calibrationId) {
    clearCompletionScrollPosition();

    const target = new URL(window.location.href);

    if (Number.isInteger(Number(calibrationId)) && Number(calibrationId) > 0) {
        target.pathname = target.pathname.replace(/\/calibrations\/\d+(?:\/.*)?$/, `/calibrations/${Number(calibrationId)}`);
    }

    target.searchParams.set('completion_transition', '1');
    target.searchParams.set('tab', 'detail');

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    document.scrollingElement?.scrollTo({
        top: 0,
        left: 0,
        behavior: 'auto',
    });

    window.location.assign(target.toString());
}

async function confirmCancellation({ componentId, hasUnsavedChanges = false }) {
    if (Swal.isVisible()) {
        return;
    }

    activeCancellationScrollPosition = captureCancellationScrollPosition();

    let cancellationProcessing = false;

    const setCancellationProcessingState = (processing) => {
        cancellationProcessing = processing;

        const popup = Swal.getPopup();
        const confirmButton = Swal.getConfirmButton();
        const cancelButton = Swal.getCancelButton();
        const reasonInput = popup?.querySelector('[data-cancellation-reason]');

        if (!popup || !confirmButton || !cancelButton) {
            return;
        }

        popup.setAttribute('aria-busy', processing ? 'true' : 'false');
        confirmButton.disabled = processing;
        cancelButton.disabled = processing;

        if (reasonInput) {
            reasonInput.disabled = processing;
        }

        if (processing) {
            confirmButton.innerHTML = `${precisionCompletionLoadingIcon()}<span>Cancelling...</span>`;
            confirmButton.setAttribute('aria-label', 'Cancelling calibration');

            return;
        }

        confirmButton.innerHTML = `${precisionCancellationXButtonIcon()} Confirm Cancellation`;
        confirmButton.removeAttribute('aria-label');
    };

    const unsavedWarning = hasUnsavedChanges
        ? precisionSuccessInfoRow(precisionFileXIcon(), 'Unsaved changes will be discarded.')
        : '';

    const result = await Swal.fire({
        iconHtml: precisionWarningIcon(),
        title: 'Cancel Calibration?',
        html: `<p class="instruments-desk-swal-precision-description">Cancelling this session will stop the calibration workflow. This action cannot be undone.</p>
            <div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-cancellation-consequence-panel">
                <div class="instruments-desk-swal-precision-cancellation-panel-title">Cancelling this session</div>
                ${precisionSuccessInfoRow(precisionHistoryIcon(), 'Session will remain in history')}
                ${precisionSuccessInfoRow(precisionDatabaseIcon(), 'Saved calibration data will be retained')}
                ${precisionSuccessInfoRow(precisionFileXIcon(), 'Certificate will not be issued')}
                ${unsavedWarning}
            </div>
            <div class="instruments-desk-swal-precision-cancellation-field">
                <div class="instruments-desk-swal-precision-cancellation-label-row">
                    <label for="swal-cancellation-reason">Cancellation Reason</label>
                    <span class="calibration-required-indicator">Required</span>
                </div>
                <textarea id="swal-cancellation-reason" data-cancellation-reason class="instruments-desk-swal-precision-cancellation-input" rows="3" maxlength="5000" placeholder="Enter the cancellation reason" aria-describedby="swal-cancellation-reason-help"></textarea>
                <p id="swal-cancellation-reason-help" class="instruments-desk-swal-precision-cancellation-helper">Required for audit trail and session history.</p>
            </div>`,
        showCancelButton: true,
        confirmButtonText: `${precisionCancellationXButtonIcon()} Confirm Cancellation`,
        cancelButtonText: 'Keep Session',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !cancellationProcessing,
        allowEscapeKey: () => !cancellationProcessing,
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-cancellation',
            icon: 'instruments-desk-swal-precision-icon instruments-desk-swal-precision-cancellation-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        didOpen: () => {
            const reasonInput = Swal.getPopup()?.querySelector('[data-cancellation-reason]');
            const confirmButton = Swal.getConfirmButton();

            if (!reasonInput || !confirmButton) {
                return;
            }

            confirmButton.disabled = true;
            reasonInput.addEventListener('input', () => {
                confirmButton.disabled = reasonInput.value.trim() === '' || cancellationProcessing;
            });
        },
        preConfirm: async () => {
            const reasonInput = Swal.getPopup()?.querySelector('[data-cancellation-reason]');
            const reason = reasonInput?.value?.trim() ?? '';

            if (reason === '') {
                Swal.showValidationMessage('Cancellation reason is required.');

                return undefined;
            }

            setCancellationProcessingState(true);

            if (typeof componentId !== 'string') {
                setCancellationProcessingState(false);
                Swal.showValidationMessage('The calibration session is no longer available.');

                return undefined;
            }

            const component = window.Livewire?.find(componentId);

            if (!component) {
                setCancellationProcessingState(false);
                Swal.showValidationMessage('The calibration session is no longer available.');

                return undefined;
            }

            try {
                await component.set('cancellationReason', reason);
                const response = await component.call('cancelSession');

                if (response === false) {
                    setCancellationProcessingState(false);
                    Swal.showValidationMessage('Calibration could not be cancelled. Please review the session and try again.');

                    return undefined;
                }

                return response;
            } catch {
                setCancellationProcessingState(false);
                restoreCancellationScrollPosition();
                Swal.showValidationMessage('Calibration could not be cancelled. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed && !cancellationProcessing) {
        restoreCancellationScrollPosition();
        clearCancellationScrollPosition();
        return;
    }
}

async function confirmUserStatusChange({ componentId, userId, userName, username, activate = false }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(userId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The selected user is no longer available.');

        return;
    }

    const actionLabel = activate ? 'Activate User' : 'Deactivate User';
    let processing = false;
    let restoreProcessing = () => {};

    await Swal.fire({
        ...precisionConfirmation({
            variant: activate ? 'standard' : 'destructive',
            icon: activate ? 'user-check' : 'user-x',
            title: `${activate ? 'Activate' : 'Deactivate'} User?`,
            description: `Are you sure you want to ${activate ? 'activate' : 'deactivate'} this user account?`,
            infoHtml: precisionFeedbackPanel({
                heading: 'Account access',
                body: `<strong>${escapeHtml(userName ?? 'Selected user')}</strong><br><span>Username: ${escapeHtml(username ?? 'Unavailable')}</span><br><span>${activate
                    ? 'This user will be able to access Instruments Desk according to their assigned role and permissions.'
                    : 'This user will no longer be able to access Instruments Desk. Existing records and historical activities will be retained.'}</span>`,
                tone: activate ? 'info' : 'warning',
                icon: activate ? 'user-check' : 'user-x',
            }),
            confirmButtonText: actionLabel,
            cancelButtonText: 'Cancel',
            showLoaderOnConfirm: false,
        }),
        preConfirm: async () => {
            if (processing) {
                return undefined;
            }

            processing = true;
            const action = activate ? 'activate' : 'deactivate';
            restoreProcessing = beginPrecisionProcessing(`${activate ? 'Activating' : 'Deactivating'}...`);

            try {
                await component.call('toggleStatus', Number(userId));
            } catch (error) {
                processing = false;
                restorePrecisionProcessing();
                Swal.showValidationMessage(`The user could not be ${action}d. Please try again.`);

                return undefined;
            }

            return true;
        },
    });
}

async function confirmCertificateRefresh(form, message, certificateNumber = '') {
    if (!(form instanceof HTMLFormElement) || Swal.isVisible()) {
        return;
    }

    const existingCertificate = typeof certificateNumber === 'string' && certificateNumber.trim() !== '';
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'restore',
            title: existingCertificate ? 'Update Certificate?' : 'Generate Certificate?',
            description: existingCertificate
                ? 'Update the certificate using the latest template?'
                : escapeHtml(message || 'The certificate will be generated from the completed session snapshots.'),
            infoHtml: precisionFeedbackPanel({
                heading: existingCertificate ? 'Revision history' : 'Certificate source',
                body: existingCertificate
                    ? `Certificate Number: <strong>${escapeHtml(certificateNumber)}</strong><br>The current PDF will remain available in revision history. The certificate number will remain unchanged.`
                    : 'The certificate will be generated from the completed session snapshots.',
                icon: 'restore',
            }),
            confirmButtonText: existingCertificate ? 'Yes, Update' : 'Generate Certificate',
            cancelButtonText: 'Cancel',
        }),
    });

    if (result.isConfirmed) {
        form.submit();
    }
}

async function confirmStartCalibration({
    componentId,
    instrumentName,
    instrumentType,
    serialNumber,
    calibrationMethod,
}) {
    if (typeof componentId !== 'string' || !['INTERNAL', 'EXTERNAL'].includes(calibrationMethod) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration start form is no longer available.');

        return;
    }

    const optionalValue = (value) => value || '—';
    activeStartCalibrationScrollPosition = captureStartCalibrationScrollPosition();

    let starting = false;
    const setStartingState = (isStarting) => {
        starting = isStarting;

        const popup = Swal.getPopup();
        const confirmButton = Swal.getConfirmButton();
        const cancelButton = Swal.getCancelButton();

        if (!popup || !confirmButton || !cancelButton) {
            return;
        }

        popup.setAttribute('aria-busy', isStarting ? 'true' : 'false');
        confirmButton.disabled = isStarting;
        cancelButton.disabled = isStarting;

        if (isStarting) {
            confirmButton.innerHTML = `${precisionCompletionLoadingIcon()}<span>Starting...</span>`;
            confirmButton.setAttribute('aria-label', 'Starting calibration');

            return;
        }

        confirmButton.innerHTML = `${precisionPlayButtonIcon()}<span>Start Calibration</span>`;
        confirmButton.removeAttribute('aria-label');
    };

    const identityPanel = `<div class="instruments-desk-swal-precision-start-identity-panel">
        <div class="instruments-desk-swal-precision-start-selected">
            <span class="instruments-desk-swal-precision-start-icon" aria-hidden="true">${precisionInstrumentIcon()}</span>
            <span class="instruments-desk-swal-precision-start-selected-copy">
                <span class="instruments-desk-swal-precision-start-label">Selected instrument</span>
                <strong>${escapeHtml(optionalValue(instrumentName))}</strong>
            </span>
        </div>
        <div class="instruments-desk-swal-precision-start-grid">
            <div><span class="instruments-desk-swal-precision-start-label">Instrument type</span><strong>${escapeHtml(optionalValue(instrumentType))}</strong></div>
            <div><span class="instruments-desk-swal-precision-start-label">Serial number</span><strong>${escapeHtml(optionalValue(serialNumber))}</strong></div>
        </div>
        <div class="instruments-desk-swal-precision-start-method"><span>Calibration Method</span><strong>${escapeHtml(optionalValue(calibrationMethod))}</strong></div>
    </div>`;
    const environmentPanel = calibrationMethod === 'INTERNAL'
        ? `<div class="instruments-desk-swal-precision-start-info-panel">
            <span class="instruments-desk-swal-precision-start-info-icon" aria-hidden="true">${precisionInfoIcon()}</span>
            <span><strong>Environment Recording</strong><br><span class="instruments-desk-swal-precision-muted">Temperature and Relative Humidity will be recorded during the calibration session.</span></span>
        </div>`
        : '';

    const result = await Swal.fire({
        iconHtml: precisionCompletionIcon(),
        title: 'Start Calibration?',
        html: `
            <p class="instruments-desk-swal-precision-description">A new calibration session will be created for the following instrument.</p>
            ${identityPanel}
            ${environmentPanel}
        `,
        showCancelButton: true,
        confirmButtonText: `${precisionPlayButtonIcon()}<span>Start Calibration</span>`,
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !starting,
        allowEscapeKey: () => !starting,
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-start',
            icon: 'instruments-desk-swal-precision-icon instruments-desk-swal-precision-start-icon-container',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions instruments-desk-swal-precision-start-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm instruments-desk-swal-precision-start-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel instruments-desk-swal-precision-start-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            if (starting) {
                return undefined;
            }

            const methodInput = document.querySelector('#calibration-method');

            if (methodInput && methodInput.value !== calibrationMethod) {
                Swal.showValidationMessage('The calibration method changed. Please start the confirmation again.');

                return undefined;
            }

            setStartingState(true);

            try {
                const response = await component.call('startCalibration');

                if (response?.started === false) {
                    setStartingState(false);
                    restoreStartCalibrationScrollPosition();
                    Swal.showValidationMessage(response.message ?? 'Calibration could not be started. Please try again.');

                    return undefined;
                }

                clearStartCalibrationScrollPosition();

                return response;
            } catch (error) {
                setStartingState(false);
                restoreStartCalibrationScrollPosition();
                Swal.showValidationMessage('Calibration could not be started. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed && !starting) {
        restoreStartCalibrationScrollPosition();
        clearStartCalibrationScrollPosition();
    }
}

async function confirmCompletion({ componentId, completionMethod, completionType = 'internal', title, text, confirmText, cancelText }) {
    if (title !== 'Complete Calibration') {
        const result = await Swal.fire({
            icon: 'warning',
            title,
            text,
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: cancelText,
            reverseButtons: true,
            focusCancel: true,
            customClass: {
                popup: 'instruments-desk-swal-modal',
                title: 'instruments-desk-swal-title',
                htmlContainer: 'instruments-desk-swal-text',
                confirmButton: 'instruments-desk-swal-confirm',
                cancelButton: 'instruments-desk-swal-cancel',
            },
        });

        if (!result.isConfirmed || typeof componentId !== 'string' || typeof completionMethod !== 'string') {
            return;
        }

        const component = window.Livewire?.find(componentId);

        if (!component) {
            notify('error', 'The calibration session is no longer available.');

            return;
        }

        await component.call(completionMethod);

        return;
    }

    activeCompletionScrollPosition = captureCompletionScrollPosition();

    let completionProcessing = false;

    const setCompletionProcessingState = (processing) => {
        completionProcessing = processing;

        const popup = Swal.getPopup();
        const confirmButton = Swal.getConfirmButton();
        const cancelButton = Swal.getCancelButton();

        if (!popup || !confirmButton || !cancelButton) {
            return;
        }

        popup.setAttribute('aria-busy', processing ? 'true' : 'false');
        confirmButton.disabled = processing;
        cancelButton.disabled = processing;

        if (processing) {
            confirmButton.innerHTML = `${precisionCompletionLoadingIcon()}<span>Completing...</span>`;
            confirmButton.setAttribute('aria-label', 'Completing calibration');

            return;
        }

        confirmButton.innerHTML = `${precisionCompletionCheckButtonIcon()} Confirm Completion`;
        confirmButton.removeAttribute('aria-label');
    };

    const isExternalCompletion = completionType === 'external';
    const completionDescription = isExternalCompletion
        ? 'All changes have been saved. Are you ready to finalize this external calibration session?'
        : 'All changes have been saved. Are you ready to finalize this calibration session?';
    const completionInformation = isExternalCompletion
        ? `${precisionSuccessInfoRow(precisionCompletionIcon(), 'Calibration information will be finalized')}
                ${precisionSuccessInfoRow(precisionCertificateIcon(), 'Saved vendor certificate will be retained')}
                ${precisionSuccessInfoRow(precisionLockIcon(), 'Session will become read-only')}`
        : precisionSuccessInfoRow(precisionLockIcon(), '<strong>Finalizing this session</strong><br><span class="instruments-desk-swal-precision-muted">Calibration results will become read-only and the calibration certificate will be generated.</span>');

    const result = await Swal.fire({
        iconHtml: precisionCompletionIcon(),
        title: 'Complete Calibration?',
        html: `<p class="instruments-desk-swal-precision-description">${completionDescription}</p>
            <div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-completion-info-panel">
                ${completionInformation}
            </div>`,
        showCancelButton: true,
        confirmButtonText: `${precisionCompletionCheckButtonIcon()} Confirm Completion`,
        cancelButtonText: 'Continue Recording',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !completionProcessing,
        allowEscapeKey: () => !completionProcessing,
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-completion',
            icon: 'instruments-desk-swal-precision-icon instruments-desk-swal-precision-confirm-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            setCompletionProcessingState(true);

            if (typeof componentId !== 'string' || typeof completionMethod !== 'string') {
                setCompletionProcessingState(false);
                Swal.showValidationMessage('The calibration session is no longer available.');

                return undefined;
            }

            const component = window.Livewire?.find(componentId);

            if (!component) {
                setCompletionProcessingState(false);
                Swal.showValidationMessage('The calibration session is no longer available.');

                return undefined;
            }

            try {
                const response = await component.call(completionMethod);

                if (response === false) {
                    setCompletionProcessingState(false);
                    Swal.showValidationMessage('Calibration could not be completed. Please review the session and try again.');

                    return undefined;
                }

                return response;
            } catch {
                setCompletionProcessingState(false);
                Swal.showValidationMessage('Calibration could not be completed. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed && !completionProcessing) {
        restoreCompletionScrollPosition();
        clearCompletionScrollPosition();
    }
}

async function confirmActivityRemoval({ componentId, activityId, activityName, title, text, confirmText, cancelText }) {
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive',
            icon: 'assignment',
            title: 'Remove Activity?',
            description: `Remove <strong>${escapeHtml(activityName || 'this activity')}</strong> from the current Calibration Session?`,
            infoHtml: precisionFeedbackPanel({
                heading: 'Session only',
                body: 'The Master Activity record will remain unchanged. Changes will be applied when you save.',
                tone: 'warning',
                icon: 'assignment',
            }),
            confirmButtonText: 'Remove Activity',
            cancelButtonText: 'Cancel',
        }),
    });

    if (!result.isConfirmed || typeof componentId !== 'string') {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    await component.set('removingActivityId', Number(activityId));
    await component.call('removePendingActivity');
}

async function confirmStandardRemoval({ componentId, standardId, standardName, title, text, confirmText, cancelText }) {
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive',
            icon: 'assignment',
            title: 'Remove Standard?',
            description: `Remove <strong>${escapeHtml(standardName || 'this standard')}</strong> from the current Calibration Session?`,
            infoHtml: precisionFeedbackPanel({
                heading: 'Session only',
                body: 'The master Standard and Instrument Type assignment will remain unchanged. Changes will be applied when you save.',
                tone: 'warning',
                icon: 'assignment',
            }),
            confirmButtonText: 'Remove Standard',
            cancelButtonText: 'Cancel',
        }),
    });

    if (!result.isConfirmed || typeof componentId !== 'string') {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    await component.call('removeDraftStandard', Number(standardId));
}

async function confirmStandardAssignmentRemoval({ componentId, assignmentId, standardName }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(assignmentId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The standard assignment is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let removing = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive',
            icon: 'assignment',
            title: 'Remove Standard Assignment?',
            description: `Remove <strong>${escapeHtml(standardName || 'this standard')}</strong> from the current Instrument Type?`,
            infoHtml: precisionFeedbackPanel({
                heading: 'Assignment only',
                body: 'The Standard Master record will remain registered.',
                tone: 'warning',
                icon: 'assignment',
            }),
            confirmButtonText: 'Remove Assignment',
            showLoaderOnConfirm: false,
        }),
        preConfirm: async () => {
            if (removing) {
                return undefined;
            }

            removing = true;
            restoreProcessing = beginPrecisionProcessing('Removing...');

            try {
                const response = await component.call('removeAssignment', Number(assignmentId));

                if (!response?.removed) {
                    removing = false;
                    restoreProcessing();
                    Swal.showValidationMessage(response?.message ?? 'The standard assignment could not be removed.');

                    return undefined;
                }

                return response;
            } catch (error) {
                removing = false;
                restoreProcessing();
                Swal.showValidationMessage('The standard assignment could not be removed. Please try again.');

                return undefined;
            }
        },
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        toast.fire({
            icon: 'success',
            title: 'Assignment Removed',
            text: 'The standard assignment was removed successfully.',
        });
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmStandardAssignment({
    componentId,
    standardId,
    standardCode,
    instrumentName,
    typeSpecification,
    serialNumber,
}) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The standard assignment form is no longer available.');

        return;
    }

    const optionalValue = (value) => value || '—';
    const modalSuspension = suspendOriginatingModal(componentId);
    let assigning = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'assignment',
            title: 'Assign This Standard?',
            description: 'Assign this standard to the current Instrument Type?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Assignment scope',
                body: `
                    <span>Standard ID: ${escapeHtml(optionalValue(standardCode))}</span><br>
                    <span>Instrument: ${escapeHtml(optionalValue(instrumentName))}</span><br>
                    <span>Type / Specification: ${escapeHtml(optionalValue(typeSpecification))}</span><br>
                    <span>Serial Number: ${escapeHtml(optionalValue(serialNumber))}</span>
                `,
                icon: 'assignment',
            }),
            confirmButtonText: 'Assign Standard',
            showLoaderOnConfirm: false,
        }),
        preConfirm: async () => {
            if (assigning) {
                return undefined;
            }

            assigning = true;
            restoreProcessing = beginPrecisionProcessing('Assigning...');

            try {
                const response = await component.call('assignStandard');

                if (!response?.assigned) {
                    assigning = false;
                    restoreProcessing();
                    Swal.showValidationMessage(response?.message ?? 'The standard could not be assigned. Please try again.');

                    return undefined;
                }

                return response;
            } catch (error) {
                assigning = false;
                restoreProcessing();
                Swal.showValidationMessage('The standard could not be assigned. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed) {
        restoreOriginatingModal(modalSuspension);
        await component.call('clearSelection');

        return;
    }

    releaseOriginatingModal(modalSuspension);
    toast.fire({
        icon: 'success',
        title: 'Standard Assigned Successfully!',
        text: 'The standard has been assigned to this Instrument Type.',
    });
}

async function confirmNewStandardCreation({ componentId, instrumentName }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The standard form is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let creating = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            title: 'Create Standard',
            description: 'Create this new Standard Master record?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Standard',
                body: `<strong>${escapeHtml(instrumentName ?? '')}</strong>`,
            }),
            confirmButtonText: 'Create Standard',
            showLoaderOnConfirm: false,
        }),
        preConfirm: async () => {
            if (creating) {
                return undefined;
            }

            creating = true;
            restoreProcessing = beginPrecisionProcessing('Creating...');

            try {
                const response = await component.call('createStandard');

                if (!response?.created) {
                    creating = false;
                    restoreProcessing();

                    if (response?.validation) {
                        Swal.close();

                        return undefined;
                    }

                    Swal.showValidationMessage('The standard could not be created. Please try again.');

                    return undefined;
                }

                return response;
            } catch (error) {
                creating = false;
                restoreProcessing();
                Swal.showValidationMessage('The standard could not be created. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed) {
        restoreOriginatingModal(modalSuspension);

        return;
    }

    releaseOriginatingModal(modalSuspension);

    toast.fire({
        icon: 'success',
        title: 'Standard Created',
        text: 'The new standard has been added to the Standard Master.',
    });
}

async function confirmStandardMasterSave({ componentId, mode, standardId, instrumentName }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The Standard Master form is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const editing = mode === 'update';
    let saving = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: editing ? 'save' : 'standard',
            title: editing ? 'Save Standard' : 'Create Standard',
            description: editing ? 'Save the changes to this Standard Master record?' : 'Create this new Standard Master record?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Standard',
                body: `<strong>${escapeHtml(instrumentName ?? '')}</strong>${editing && standardId ? `<br>Standard ID: ${escapeHtml(String(standardId))}` : ''}`,
                icon: editing ? 'database' : 'standard',
            }),
            confirmButtonText: editing ? 'Save Changes' : 'Create Standard',
            showLoaderOnConfirm: false,
        }),
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            saving = true;
            restoreProcessing = beginPrecisionProcessing(editing ? 'Saving...' : 'Creating...');

            try {
                const response = await component.call('saveStandard');

                if (!response?.created && !response?.updated) {
                    saving = false;
                    restoreProcessing();

                    if (response?.validation) {
                        Swal.close();

                        return undefined;
                    }

                    Swal.showValidationMessage(response?.message ?? 'The standard could not be saved. Please try again.');

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                restoreProcessing();
                Swal.showValidationMessage('The standard could not be saved. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed) {
        restoreOriginatingModal(modalSuspension);

        return;
    }

    releaseOriginatingModal(modalSuspension);
    toast.fire({
        icon: 'success',
        title: editing ? 'Standard Updated' : 'Standard Created',
        text: editing ? 'Standard information saved successfully.' : 'The new standard has been added to the Standard Master.',
    });
}

async function confirmStandardMasterDelete({ componentId, standardId, standardCode, instrumentName, serialNumber }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The Standard Master record is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let deleting = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        icon: 'info',
        iconHtml: precisionFeedbackIcon('danger'),
        title: 'Delete Standard?',
        html: `<p class="instruments-desk-swal-text">Are you sure you want to delete this standard?</p><div class="instruments-desk-swal-record"><p><strong>Standard ID:</strong> ${escapeHtml(standardCode ?? standardId ?? '—')}</p><p><strong>Instrument Name:</strong> ${escapeHtml(instrumentName ?? '—')}</p><p><strong>Serial Number:</strong> ${escapeHtml(serialNumber || '—')}</p></div>`,
        showCancelButton: true,
        confirmButtonText: 'Yes, Delete Standard',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-destructive',
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            if (deleting) {
                return undefined;
            }

            deleting = true;
            restoreProcessing = beginPrecisionProcessing('Deleting...');

            try {
                const response = await component.call('removeStandard');

                if (!response?.deleted) {
                    deleting = false;
                    restoreProcessing();
                    Swal.showValidationMessage(response?.message ?? 'The standard could not be deleted.');

                    return undefined;
                }

                return response;
            } catch (error) {
                deleting = false;
                restoreProcessing();
                Swal.showValidationMessage('The standard could not be deleted. Please try again.');

                return undefined;
            }
        },
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        toast.fire({
            icon: 'success',
            title: 'Standard Deleted',
            text: 'The Standard Master record was deleted successfully.',
        });
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmStandardMasterDiscard({ componentId }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        return;
    }

    const fields = document.querySelectorAll(`[data-component-id="${CSS.escape(componentId)}"] [data-standard-form-field]`);
    const hasChanges = [...fields].some((field) => field.value !== (field.dataset.initialValue ?? ''));

    if (!hasChanges) {
        await component.call('cancelForm');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'management-unsaved',
            icon: 'warning',
            title: 'Discard Changes?',
            description: 'You have unsaved changes in this form.',
            infoHtml: precisionFeedbackPanel({
                heading: 'Your changes will be lost',
                body: 'Closing this form without saving will discard your unsaved changes.',
                tone: 'warning',
                icon: 'warning',
            }),
            confirmButtonText: 'Discard Changes',
            cancelButtonText: 'Continue Editing',
            reverseButtons: false,
        }),
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        await component.call('cancelForm');
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmActivityMasterSave({ componentId, mode, activityId, activityCode, activityName }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The Activity Master form is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const editing = mode === 'update';
    let saving = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        icon: 'info',
        iconHtml: precisionFeedbackIcon(editing ? 'save' : 'standard'),
        title: editing ? 'Save Activity' : 'Create Activity',
        html: `<p class="instruments-desk-swal-text">${editing ? 'Are you sure you want to save these changes?' : 'Are you sure you want to create this activity?'}</p><p class="instruments-desk-swal-text">${editing && activityCode ? `<strong>Activity Code:</strong> ${escapeHtml(activityCode)}<br>` : ''}<strong>Activity Name:</strong> ${escapeHtml(activityName ?? '')}</p>`,
        showCancelButton: true,
        confirmButtonText: editing ? 'Yes, Save Changes' : 'Yes, Create Activity',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-standard',
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            saving = true;
            restoreProcessing = beginPrecisionProcessing(editing ? 'Saving...' : 'Creating...');

            try {
                const response = await component.call('saveActivity');

                if (!response?.created && !response?.updated) {
                    saving = false;
                    restoreProcessing();

                    if (response?.validation) {
                        Swal.close();

                        return undefined;
                    }

                    Swal.showValidationMessage(response?.message ?? 'The activity could not be saved. Please try again.');

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                restoreProcessing();
                Swal.showValidationMessage('The activity could not be saved. Please try again.');

                return undefined;
            }
        },
    });

    if (!result.isConfirmed) {
        restoreOriginatingModal(modalSuspension);

        return;
    }

    releaseOriginatingModal(modalSuspension);
    toast.fire({
        icon: 'success',
        title: editing ? 'Activity Updated' : 'Activity Created',
        text: editing ? 'Activity information saved successfully.' : 'The new activity has been added to the Activity Master.',
    });
}

async function confirmActivityMasterStatus({ componentId, activityId, activityCode, activityName, activate }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The Activity Master record is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let processing = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        icon: 'info',
        iconHtml: precisionFeedbackIcon(activate ? 'standard' : 'warning'),
        title: activate ? 'Activate Activity' : 'Deactivate Activity',
        html: `<p class="instruments-desk-swal-text">${activate ? 'Are you sure you want to reactivate this activity?' : 'Are you sure you want to deactivate this activity?'}</p><p class="instruments-desk-swal-text"><strong>Activity Code:</strong> ${escapeHtml(activityCode ?? '—')}<br><strong>Activity Name:</strong> ${escapeHtml(activityName ?? '—')}</p>${activate ? '' : '<p class="instruments-desk-swal-text">This activity will no longer be available for new selections. Existing calibration history will be preserved.</p>'}`,
        showCancelButton: true,
        confirmButtonText: activate ? 'Yes, Reactivate' : 'Yes, Deactivate',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: `instruments-desk-swal-precision instruments-desk-swal-precision-${activate ? 'standard' : 'warning'}`,
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            if (processing) {
                return undefined;
            }

            processing = true;
            restoreProcessing = beginPrecisionProcessing(activate ? 'Activating...' : 'Deactivating...');

            try {
                const response = await component.call(activate ? 'activateActivity' : 'deactivateActivity', Number(activityId));
                const successful = activate ? response?.reactivated : response?.deactivated;

                if (!successful) {
                    processing = false;
                    restoreProcessing();
                    Swal.showValidationMessage(response?.message ?? 'The activity status could not be changed.');

                    return undefined;
                }

                return response;
            } catch (error) {
                processing = false;
                restoreProcessing();
                Swal.showValidationMessage('The activity status could not be changed. Please try again.');

                return undefined;
            }
        },
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        toast.fire({
            icon: 'success',
            title: activate ? 'Activity Activated' : 'Activity Deactivated',
            text: activate ? 'The activity is available for new selections.' : 'The activity was deactivated successfully.',
        });
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmActivityMasterDelete({ componentId, activityId, activityCode, activityName }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The Activity Master record is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let deleting = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        icon: 'info',
        iconHtml: precisionFeedbackIcon('danger'),
        title: 'Delete Activity?',
        html: `<p class="instruments-desk-swal-text">Are you sure you want to delete this activity?</p><p class="instruments-desk-swal-text"><strong>Activity Code:</strong> ${escapeHtml(activityCode ?? '—')}<br><strong>Activity Name:</strong> ${escapeHtml(activityName ?? '—')}</p>`,
        showCancelButton: true,
        confirmButtonText: 'Yes, Delete Activity',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-destructive',
            icon: 'instruments-desk-swal-precision-icon',
            title: 'instruments-desk-swal-precision-title',
            htmlContainer: 'instruments-desk-swal-precision-content',
            actions: 'instruments-desk-swal-precision-actions',
            confirmButton: 'instruments-desk-swal-precision-confirm',
            cancelButton: 'instruments-desk-swal-precision-cancel',
        },
        buttonsStyling: false,
        preConfirm: async () => {
            if (deleting) {
                return undefined;
            }

            deleting = true;
            restoreProcessing = beginPrecisionProcessing('Deleting...');

            try {
                const response = await component.call('removeActivity');

                if (!response?.deleted) {
                    deleting = false;
                    restoreProcessing();
                    Swal.showValidationMessage(response?.message ?? 'The activity could not be deleted.');

                    return undefined;
                }

                return response;
            } catch (error) {
                deleting = false;
                restoreProcessing();
                Swal.showValidationMessage('The activity could not be deleted. Please try again.');

                return undefined;
            }
        },
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        toast.fire({
            icon: 'success',
            title: 'Activity Deleted',
            text: 'The Activity Master record was deleted successfully.',
        });
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmActivityMasterDiscard({ componentId }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        return;
    }

    const fields = document.querySelectorAll(`[data-component-id="${CSS.escape(componentId)}"] [data-activity-form-field]`);
    const hasChanges = [...fields].some((field) => field.value !== (field.dataset.initialValue ?? ''));

    if (!hasChanges) {
        await component.call('cancelForm');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'management-unsaved',
            icon: 'warning',
            title: 'Discard Changes?',
            description: 'You have unsaved changes in this form.',
            infoHtml: precisionFeedbackPanel({
                heading: 'Your changes will be lost',
                body: 'Closing this form without saving will discard your unsaved changes.',
                tone: 'warning',
                icon: 'warning',
            }),
            confirmButtonText: 'Discard Changes',
            cancelButtonText: 'Continue Editing',
            reverseButtons: false,
        }),
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        await component.call('cancelForm');
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmIdentityUpdate({ componentId, instrumentName }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The instrument identity form is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let saving = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'identity',
            title: 'Save Instrument Identity',
            description: 'Save these instrument identity changes?',
            infoHtml: precisionFeedbackPanel({
                heading: 'Instrument',
                body: `<strong>${escapeHtml(instrumentName ?? '')}</strong>`,
                icon: 'identity',
            }),
            confirmButtonText: 'Save Changes',
            showLoaderOnConfirm: false,
        }),
        /*
        html: `<p class="instruments-desk-swal-text">Are you sure you want to save these identity changes?</p><p class="instruments-desk-swal-text"><strong>Instrument: ${escapeHtml(instrumentName ?? '')}</strong></p>`,
        showCancelButton: true,
        confirmButtonText: 'Yes, Save Changes',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        customClass: {
            popup: 'instruments-desk-swal-modal',
            title: 'instruments-desk-swal-title',
            htmlContainer: 'instruments-desk-swal-text',
            confirmButton: 'instruments-desk-swal-confirm',
            cancelButton: 'instruments-desk-swal-cancel',
        },*/
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            saving = true;
            restoreProcessing = beginPrecisionProcessing('Saving...');

            try {
                const response = await component.call('saveIdentity');

                if (!response?.saved) {
                    saving = false;
                    restoreProcessing();

                    if (response?.validation) {
                        Swal.close();

                        return undefined;
                    }

                    Swal.showValidationMessage(response?.message ?? 'The instrument identity could not be saved. Please try again.');

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                restoreProcessing();
                Swal.showValidationMessage('The instrument identity could not be saved. Please try again.');

                return undefined;
            }
        },
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        toast.fire({
            icon: 'success',
            title: 'Instrument Identity Updated',
            text: 'The instrument identity has been updated successfully.',
        });
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmIdentityDiscard({ componentId }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        return;
    }

    const fields = document.querySelectorAll(`[data-component-id="${CSS.escape(componentId)}"] [data-identity-field]`);
    const hasChanges = [...fields].some((field) => field.value !== (field.dataset.initialValue ?? ''));

    if (!hasChanges) {
        await component.call('cancelEditingIdentity');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'management-unsaved',
            icon: 'warning',
            title: 'Discard Changes?',
            description: 'You have unsaved changes in this form.',
            infoHtml: precisionFeedbackPanel({
                heading: 'Your changes will be lost',
                body: 'Closing this form without saving will discard your unsaved changes.',
                tone: 'warning',
                icon: 'warning',
            }),
            confirmButtonText: 'Discard Changes',
            cancelButtonText: 'Continue Editing',
            reverseButtons: false,
        }),
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        await component.call('cancelEditingIdentity');
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmUserFormDiscard({ componentId, mode = 'create' }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        return;
    }

    if (mode === 'create') {
        await component.call('closeForms');

        return;
    }

    const fields = document.querySelectorAll(`[data-component-id="${CSS.escape(componentId)}"] [data-user-form-field]`);
    const hasChanges = [...fields].some((field) => field.value !== (field.dataset.initialValue ?? ''));

    if (!hasChanges) {
        await component.call('closeForms');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'management-unsaved',
            icon: 'warning',
            title: 'Discard Changes?',
            description: 'You have unsaved changes in this form.',
            infoHtml: precisionFeedbackPanel({
                heading: 'Your changes will be lost',
                body: 'Closing this form without saving will discard your unsaved changes.',
                tone: 'warning',
                icon: 'warning',
            }),
            confirmButtonText: 'Discard Changes',
            cancelButtonText: 'Continue Editing',
            reverseButtons: false,
        }),
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        await component.call('closeForms');
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmStandardDiscard({ componentId }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The standard form is no longer available.');

        return;
    }

    const fieldIds = ['assign-new-name', 'assign-new-type', 'assign-new-serial'];
    const hasChanges = fieldIds.some((id) => document.getElementById(id)?.value.trim() !== '');

    if (!hasChanges) {
        await component.call('cancelAddingStandard');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'management-unsaved',
            icon: 'warning',
            title: 'Discard Changes?',
            description: 'You have unsaved changes in this form.',
            infoHtml: precisionFeedbackPanel({
                heading: 'Your changes will be lost',
                body: 'Closing this form without saving will discard your unsaved changes.',
                tone: 'warning',
                icon: 'warning',
            }),
            confirmButtonText: 'Discard Changes',
            cancelButtonText: 'Continue Editing',
            reverseButtons: false,
        }),
    });

    if (result.isConfirmed) {
        releaseOriginatingModal(modalSuspension);
        await component.call('cancelAddingStandard');
    } else {
        restoreOriginatingModal(modalSuspension);
    }
}

async function confirmTemplateRecovery({ componentId, scopeId, title, text, confirmText, cancelText }) {
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'restore',
            title: title?.endsWith('?') ? title : `${title ?? 'Recover Template Values'}?`,
            description: escapeHtml(text ?? 'Copy the missing template values into the frozen Test Table snapshot.'),
            infoHtml: precisionFeedbackPanel({
                heading: 'Frozen Test Table snapshot',
                body: `Scope ${Number(scopeId)}`,
                icon: 'restore',
            }),
            confirmButtonText: confirmText ?? 'Recover Values',
            cancelButtonText: cancelText ?? 'Cancel',
        }),
    });

    if (!result.isConfirmed || typeof componentId !== 'string') {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    await component.call('recoverTemplateValues', Number(scopeId));
}

async function confirmTestResultClear({ componentId, calibrationScopeId, testPointId, columnKey, title, text, confirmText, cancelText }) {
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive',
            icon: 'clear',
            title: 'Clear Test Result?',
            description: escapeHtml(text ?? 'Clear this saved test result?'),
            infoHtml: precisionFeedbackPanel({
                heading: 'Saved result',
                body: `Test point ${Number(testPointId)} · ${escapeHtml(columnKey || 'Selected result')}`,
                tone: 'warning',
                icon: 'clear',
            }),
            confirmButtonText: confirmText ?? 'Clear Result',
            cancelButtonText: cancelText ?? 'Keep Result',
        }),
    });

    if (!result.isConfirmed || typeof componentId !== 'string') {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The calibration session is no longer available.');

        return;
    }

    await component.call('saveTestResult', Number(calibrationScopeId), Number(testPointId), columnKey);
}

function escapeHtml(value) {
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function validationMessage(errors) {
    const messages = Object.values(errors ?? {}).flat().filter(Boolean);

    if (messages.length === 0) {
        return 'The test table could not be created. Check the values and try again.';
    }

    return messages.map((message) => escapeHtml(message)).join('<br>');
}

async function confirmTestTablePublish({ componentId, profileId, profileName, version }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    let publishing = false;
    let restoreProcessing = () => {};
    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'standard',
            title: 'Publish Test Table Version?',
            description: 'This draft will become the active version. Historical calibration records will remain unchanged.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: `Version: ${escapeHtml(version ?? 'Draft')}`,
                icon: 'standard',
            }),
            confirmButtonText: 'Publish Version',
        }),
        preConfirm: async () => {
            if (publishing) {
                return false;
            }

            publishing = true;
            restoreProcessing = beginPrecisionProcessing('Publishing...');

            try {
                const response = await component.call('publishVersion', Number(profileId));

                if (!response?.published) {
                    publishing = false;
                    restoreProcessing();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return false;
                }

                return true;
            } catch (error) {
                publishing = false;
                restoreProcessing();
                Swal.showValidationMessage('The version could not be published. Please try again.');

                return false;
            }
        },
    });

    if (result.isConfirmed) {
        toast.fire({ icon: 'success', title: 'Test Table Version Published', text: 'The selected version is now active.' });
    }
}

async function confirmTestTableFork({ componentId, profileId, profileName, version }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    let forking = false;
    let restoreProcessing = () => {};

    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'fork',
            title: 'Create Draft Version?',
            description: 'Create a new editable draft without modifying the current active version.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: `Version: ${escapeHtml(version ?? 'Active')}`,
                icon: 'fork',
            }),
            confirmButtonText: 'Create Draft',
        }),
        preConfirm: async () => {
            if (forking) {
                return false;
            }

            forking = true;
            restoreProcessing = beginPrecisionProcessing('Creating Draft...');

            try {
                await component.call('forkDraft', Number(profileId));

                return true;
            } catch (error) {
                forking = false;
                restoreProcessing();
                Swal.showValidationMessage('The draft could not be created. Please try again.');

                return false;
            }
        },
    });

    if (result.isConfirmed) {
        toast.fire({ icon: 'success', title: 'Draft Version Created', text: 'The new draft is ready to edit.' });
    }
}

async function confirmTestTableArchive({ componentId, profileId, profileName }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    let archiving = false;
    let restoreProcessing = () => {};

    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'warning',
            icon: 'archive',
            title: 'Archive Test Table?',
            description: 'This table will be removed from normal selection. Historical calibration records will remain available.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: 'Archive changes table availability, not historical calibration records.',
                tone: 'warning',
                icon: 'archive',
            }),
            confirmButtonText: 'Archive Table',
        }),
        preConfirm: async () => {
            if (archiving) {
                return false;
            }

            archiving = true;
            restoreProcessing = beginPrecisionProcessing('Archiving...');

            try {
                await component.call('archiveTestTable', Number(profileId));

                return true;
            } catch (error) {
                archiving = false;
                restoreProcessing();
                Swal.showValidationMessage('The test table could not be archived. Please try again.');

                return false;
            }
        },
    });

    if (result.isConfirmed) {
        toast.fire({ icon: 'success', title: 'Test Table Archived', text: 'The table has been archived successfully.' });
    }
}

async function confirmTestTableRestore({ componentId, profileId, profileName }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    let restoring = false;
    let restoreProcessing = () => {};

    const result = await Swal.fire({
        ...precisionConfirmation({
            variant: 'standard',
            icon: 'restore',
            title: 'Restore Test Table?',
            description: 'Restore this archived table to the available table list. Existing eligibility rules will continue to apply.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected archived test table'),
                body: 'Existing versions, columns, rows, and formulas will be preserved.',
                icon: 'restore',
            }),
            confirmButtonText: 'Restore Table',
        }),
        preConfirm: async () => {
            if (restoring) {
                return false;
            }

            restoring = true;
            restoreProcessing = beginPrecisionProcessing('Restoring...');

            try {
                const response = await component.call('restoreTestTable', Number(profileId));

                if (!response?.restored) {
                    restoring = false;
                    restoreProcessing();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return false;
                }

                return true;
            } catch (error) {
                restoring = false;
                restoreProcessing();
                Swal.showValidationMessage('The test table could not be restored. Please try again.');

                return false;
            }
        },
    });

    if (result.isConfirmed) {
        toast.fire({ icon: 'success', title: 'Test Table Restored', text: 'The table has been restored successfully.' });
    }
}

async function openTestTableModal({ componentId, tableTitleRequired = false }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    const titleRequired = Boolean(tableTitleRequired);
    let saving = false;
    const titleHint = titleRequired ? '' : '<span class="font-normal text-muted">(optional)</span>';

    await Swal.fire({
        title: 'Add Test Table',
        html: `
            <div class="instruments-desk-swal-form">
                <label class="instruments-desk-swal-field">
                    <span>Profile Name <strong aria-hidden="true">*</strong></span>
                    <input id="swal-profile-name" class="swal2-input instruments-desk-swal-input" maxlength="150" required autofocus>
                </label>
                <label class="instruments-desk-swal-field">
                    <span>Display Title ${titleHint}</span>
                    <input id="swal-display-title" class="swal2-input instruments-desk-swal-input" maxlength="255" ${titleRequired ? 'required' : ''}>
                    <small class="instruments-desk-swal-help">Optional label shown with this test table.</small>
                </label>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Create Table',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusConfirm: false,
        customClass: {
            popup: 'instruments-desk-swal-modal',
            title: 'instruments-desk-swal-title',
            htmlContainer: 'instruments-desk-swal-text',
            confirmButton: 'instruments-desk-swal-confirm',
            cancelButton: 'instruments-desk-swal-cancel',
        },
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            const profileName = document.getElementById('swal-profile-name')?.value ?? '';
            const displayTitle = document.getElementById('swal-display-title')?.value ?? '';

            if (!profileName.trim()) {
                Swal.showValidationMessage('Enter a profile name.');

                return undefined;
            }

            if (titleRequired && !displayTitle.trim()) {
                Swal.showValidationMessage('Enter a table title.');

                return undefined;
            }

            saving = true;
            Swal.showLoading();

            try {
                await component.set('profileName', profileName);
                await component.set('displayTitle', displayTitle);

                const response = await component.call('saveTestTableFromModal');

                if (!response?.saved) {
                    saving = false;
                    Swal.hideLoading();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                Swal.hideLoading();
                Swal.showValidationMessage('The test table could not be created. Check the values and try again.');

                return undefined;
            }
        },
        didOpen: () => {
            document.getElementById('swal-profile-name')?.focus();
        },
    }).then((result) => {
        if (result.isConfirmed) {
            notify('success', 'Test table added.');

            return;
        }

        component.call('cancelAddingTestTable');
    });
}

async function openTestTableEditModal({ componentId, profileId, profileName, displayTitle, testTableRemarks, tableTitleRequired }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    const titleRequired = Boolean(tableTitleRequired);
    let saving = false;

    await Swal.fire({
        title: 'Edit Test Table',
        html: `
            <div class="instruments-desk-swal-form">
                <label class="instruments-desk-swal-field">
                    <span>Profile Name <strong aria-hidden="true">*</strong></span>
                    <input id="swal-edit-profile-name" class="swal2-input instruments-desk-swal-input" maxlength="150" value="${escapeHtml(profileName ?? '')}" required autofocus>
                </label>
                <label class="instruments-desk-swal-field">
                    <span>Remarks <span class="font-normal text-muted">(optional)</span></span>
                    <textarea id="swal-edit-test-table-remarks" class="swal2-textarea instruments-desk-swal-input" maxlength="5000">${escapeHtml(testTableRemarks ?? '')}</textarea>
                </label>
                <label class="instruments-desk-swal-field">
                    <span>Table Title ${titleRequired ? '<strong aria-hidden="true">*</strong>' : '<span class="font-normal text-muted">(optional)</span>'}</span>
                    <input id="swal-edit-display-title" class="swal2-input instruments-desk-swal-input" maxlength="255" value="${escapeHtml(displayTitle ?? '')}" ${titleRequired ? 'required' : ''}>
                </label>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Save',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusConfirm: false,
        customClass: {
            popup: 'instruments-desk-swal-modal',
            title: 'instruments-desk-swal-title',
            htmlContainer: 'instruments-desk-swal-text',
            confirmButton: 'instruments-desk-swal-confirm',
            cancelButton: 'instruments-desk-swal-cancel',
        },
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            const nextProfileName = document.getElementById('swal-edit-profile-name')?.value ?? '';
            const nextDisplayTitle = document.getElementById('swal-edit-display-title')?.value ?? '';
            const nextRemarks = document.getElementById('swal-edit-test-table-remarks')?.value ?? '';

            if (!nextProfileName.trim()) {
                Swal.showValidationMessage('Enter a profile name.');

                return undefined;
            }

            if (titleRequired && !nextDisplayTitle.trim()) {
                Swal.showValidationMessage('Enter a table title.');

                return undefined;
            }

            saving = true;
            Swal.showLoading();

            try {
                await component.set('profileName', nextProfileName);
                await component.set('displayTitle', nextDisplayTitle);
                await component.set('testTableRemarks', nextRemarks);

                const response = await component.call('saveEditedTestTableFromModal', Number(profileId));

                if (!response?.saved) {
                    saving = false;
                    Swal.hideLoading();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                Swal.hideLoading();
                Swal.showValidationMessage('The test table could not be updated. Check the values and try again.');

                return undefined;
            }
        },
        didOpen: () => {
            document.getElementById('swal-edit-profile-name')?.focus();
        },
    }).then((result) => {
        if (result.isConfirmed) {
            notify('success', 'Test table updated.');

            return;
        }

        component.call('cancelEditingTestTable');
    });
}

async function openTestTableDeleteModal({ componentId, profileId, profileName }) {
    if (typeof componentId !== 'string' || !Number.isInteger(Number(profileId)) || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    let deleting = false;
    let restoreProcessing = () => {};

    await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive test-component-destructive',
            icon: 'danger',
            title: 'Delete Test Table?',
            description: 'This action permanently deletes the selected eligible test table and cannot be undone.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: 'Deletion remains subject to existing usage and dependency restrictions.',
                tone: 'danger',
                icon: 'danger',
            }),
            confirmButtonText: 'Delete Table',
            reverseButtons: false,
        }),
        preConfirm: async () => {
            if (deleting) {
                return undefined;
            }

            deleting = true;
            restoreProcessing = beginPrecisionProcessing('Deleting...');

            try {
                const response = await component.call('deleteTestTableFromModal', Number(profileId));

                if (!response?.deleted) {
                    deleting = false;
                    restoreProcessing();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                deleting = false;
                restoreProcessing();
                Swal.showValidationMessage('The test table could not be deleted. Check its usage and try again.');

                return undefined;
            }
        },
    }).then((result) => {
        if (result.isConfirmed) {
            toast.fire({ icon: 'success', title: 'Test Table Deleted', text: 'The selected table has been deleted.' });

            return;
        }

        component.call('cancelDeletingTestTable');
    });
}

async function openTestRowEditModal({ componentId, columns = {}, values = {} }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test row editor is no longer available.');

        return;
    }

    const columnList = Array.isArray(columns) ? columns : Object.values(columns);
    const templateColumns = columnList.filter((column) => column.valueSource === 'template');
    let saving = false;
    const fields = columnList.map((column) => {
        if (column.valueSource !== 'template') {
            return `
                <div class="instruments-desk-swal-field">
                    <span>${escapeHtml(column.label)}</span>
                    <p class="instruments-desk-swal-readonly">Filled during calibration</p>
                </div>
            `;
        }

        const inputMode = column.dataType === 'numeric' ? ' inputmode="decimal"' : '';
        const placeholder = column.dataType === 'duration' ? ' placeholder="hh:mm:ss"' : '';
        const unit = column.unit ? ` <span class="font-normal text-muted">(${escapeHtml(column.unit)})</span>` : '';
        const currentValue = values?.[String(column.id)] ?? '';

        return `
            <label class="instruments-desk-swal-field">
                <span>${escapeHtml(column.label)}${unit}</span>
                <input id="swal-test-row-${Number(column.id)}" data-test-row-value="${Number(column.id)}" class="swal2-input instruments-desk-swal-input" value="${escapeHtml(currentValue)}"${inputMode}${placeholder}>
            </label>
        `;
    }).join('');

    await Swal.fire({
        title: 'Edit Test Row',
        html: `
            <div class="instruments-desk-swal-form">
                <p class="instruments-desk-swal-text">Template values can be filled or left blank. Engineer and calculated values are entered elsewhere.</p>
                ${fields}
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Save Row',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusConfirm: false,
        customClass: {
            popup: 'instruments-desk-swal-modal',
            title: 'instruments-desk-swal-title',
            htmlContainer: 'instruments-desk-swal-text',
            confirmButton: 'instruments-desk-swal-confirm',
            cancelButton: 'instruments-desk-swal-cancel',
        },
        preConfirm: async () => {
            if (saving) {
                return undefined;
            }

            const nextValues = {};
            templateColumns.forEach((column) => {
                nextValues[String(column.id)] = document.getElementById(`swal-test-row-${Number(column.id)}`)?.value ?? '';
            });
            saving = true;
            Swal.showLoading();

            try {
                await component.set('templateValues', nextValues);
                const response = await component.call('saveTestRowFromModal');

                if (!response?.saved) {
                    saving = false;
                    Swal.hideLoading();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                saving = false;
                Swal.hideLoading();
                Swal.showValidationMessage('The test row could not be saved. Check the values and try again.');

                return undefined;
            }
        },
        didOpen: () => {
            document.querySelector('[data-test-row-value]')?.focus();
        },
    }).then((result) => {
        if (result.isConfirmed) {
            notify('success', 'Test row saved.');

            return;
        }

        component.call('cancelEditingRow');
    });
}

async function confirmTestRowRemoval({ componentId, profileId, pointId, profileName, pointOrder }) {
    if (typeof componentId !== 'string' || Swal.isVisible()) {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test row editor is no longer available.');

        return;
    }

    let deleting = false;
    let restoreProcessing = () => {};

    await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive test-component-destructive',
            icon: 'danger',
            title: 'Delete Test Row?',
            description: 'Remove this row and its associated values from the editable draft.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: `Row ${Number.isInteger(Number(pointOrder)) ? Number(pointOrder) : 'selected'} in the editable draft.`,
                tone: 'danger',
                icon: 'danger',
            }),
            confirmButtonText: 'Delete Row',
            reverseButtons: false,
        }),
        preConfirm: async () => {
            if (deleting) {
                return undefined;
            }

            deleting = true;
            restoreProcessing = beginPrecisionProcessing('Deleting...');

            try {
                const response = await component.call(
                    'deleteTestRowFromModal',
                    Number(profileId),
                    Number(pointId),
                );

                if (!response?.deleted) {
                    deleting = false;
                    restoreProcessing();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                deleting = false;
                restoreProcessing();
                Swal.showValidationMessage('The test row could not be deleted.');

                return undefined;
            }
        },
    }).then((result) => {
        if (result.isConfirmed) {
            toast.fire({ icon: 'success', title: 'Test Row Deleted', text: 'The selected row has been deleted.' });

            return;
        }

        component.call('cancelDeletingTestRow');
    });
}

async function confirmTestColumnRemoval({ componentId, profileId, columnId, profileName, columnLabel }) {
    if (typeof componentId !== 'string') {
        return;
    }

    const component = window.Livewire?.find(componentId);

    if (!component) {
        notify('error', 'The test table editor is no longer available.');

        return;
    }

    const modalSuspension = suspendOriginatingModal(componentId);
    let deleting = false;
    let restoreProcessing = () => {};

    await Swal.fire({
        ...precisionConfirmation({
            variant: 'destructive test-component-destructive',
            icon: 'danger',
            title: 'Delete Test Column?',
            description: 'Remove this column and its associated point values from the editable draft.',
            infoHtml: precisionFeedbackPanel({
                heading: escapeHtml(profileName ?? 'Selected test table'),
                body: `Column: ${escapeHtml(columnLabel ?? 'Selected Test Column')}. The operation remains subject to calculated-column dependency validation.`,
                tone: 'danger',
                icon: 'danger',
            }),
            confirmButtonText: 'Delete Column',
            reverseButtons: false,
        }),
        preConfirm: async () => {
            if (deleting) {
                return undefined;
            }

            deleting = true;
            restoreProcessing = beginPrecisionProcessing('Deleting...');

            try {
                const response = await component.call('deleteTestColumnFromModal');

                if (!response?.deleted) {
                    deleting = false;
                    restoreProcessing();
                    Swal.showValidationMessage(validationMessage(response?.errors));

                    return undefined;
                }

                return response;
            } catch (error) {
                deleting = false;
                restoreProcessing();
                Swal.showValidationMessage('The column could not be deleted. Check whether it is used by a calculated column.');

                return undefined;
            }
        },
    }).then((result) => {
        if (result.isConfirmed) {
            toast.fire({ icon: 'success', title: 'Test Column Deleted', text: 'The selected column has been deleted.' });

            restoreOriginatingModal(modalSuspension);

            return;
        }

        restoreOriginatingModal(modalSuspension);
        component.call('cancelDeletingTestColumn');
    });
}

function registerSortableDragAndDrop({
    registrationKey,
    listSelector,
    itemSelector,
    idAttribute,
    componentMethod,
    buildArguments,
    successMessage,
    errorMessage,
}) {
    if (window[registrationKey]) {
        return;
    }

    window[registrationKey] = true;
    let draggedItem = null;
    let draggedList = null;
    let draggedOriginalOrder = null;
    let dropTarget = null;

    const clearDropTarget = () => {
        dropTarget?.classList.remove('ring-2', 'ring-brand', 'ring-offset-2');
        dropTarget = null;
    };

    document.addEventListener('dragstart', (event) => {
        const item = event.target.closest(itemSelector);

        if (!item) {
            return;
        }

        draggedItem = item;
        draggedList = item.closest(listSelector);
        draggedOriginalOrder = draggedList
            ? [...draggedList.querySelectorAll(itemSelector)].map((sortableItem) => Number(sortableItem.dataset[idAttribute]))
            : null;
        item.classList.add('opacity-50');
        item.setAttribute('aria-grabbed', 'true');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', item.dataset.columnId ?? '');
    });

    document.addEventListener('dragend', () => {
        clearDropTarget();
        draggedItem?.classList.remove('opacity-50');
        draggedItem?.setAttribute('aria-grabbed', 'false');
        draggedItem = null;
        draggedList = null;
        draggedOriginalOrder = null;
    });

    document.addEventListener('dragover', (event) => {
        const list = event.target.closest(listSelector);
        const target = event.target.closest(itemSelector);

        if (!list || !draggedItem || !list.contains(draggedItem)) {
            return;
        }

        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';

        if (!target || target === draggedItem) {
            clearDropTarget();

            return;
        }

        if (dropTarget !== target) {
            clearDropTarget();
            dropTarget = target;
            dropTarget.classList.add('ring-2', 'ring-brand', 'ring-offset-2');
        }

        const midpoint = target.getBoundingClientRect().top + (target.offsetHeight / 2);

        if (event.clientY < midpoint) {
            target.before(draggedItem);
        } else {
            target.after(draggedItem);
        }
    });

    document.addEventListener('drop', async (event) => {
        const list = event.target.closest(listSelector);

        if (!list || !draggedItem || draggedList !== list || list.dataset.reordering === 'true') {
            return;
        }

        event.preventDefault();
        clearDropTarget();
        list.dataset.reordering = 'true';

        const component = window.Livewire?.find(list.dataset.componentId);
        const items = [...list.querySelectorAll(itemSelector)];
        const currentOrder = items.map((item) => Number(item.dataset[idAttribute]));
        const originalOrder = draggedOriginalOrder ?? currentOrder;

        if (!component || currentOrder.some((id) => !Number.isInteger(id) || id < 1)) {
            list.dataset.reordering = 'false';

            return;
        }

        const restoreOrder = () => {
            const itemMap = new Map(items.map((item) => [Number(item.dataset[idAttribute]), item]));

            originalOrder.forEach((itemId) => {
                const item = itemMap.get(itemId);

                if (item) {
                    list.append(item);
                }
            });
        };

        try {
            const result = await component.call(componentMethod, ...buildArguments(list, currentOrder, originalOrder));

            if (result === false) {
                restoreOrder();

                return;
            }

            if (successMessage) {
                notify('success', successMessage);
            }
        } catch (error) {
            restoreOrder();

            if (errorMessage) {
                notify('error', errorMessage);
            }
        } finally {
            list.dataset.reordering = 'false';
        }
    });
}

function registerColumnDragAndDrop() {
    registerSortableDragAndDrop({
        registrationKey: '__instrumentsDeskColumnDragRegistered',
        listSelector: '[data-column-sort-list]',
        itemSelector: '[data-column-sort-item]',
        idAttribute: 'columnId',
        componentMethod: 'reorderTestColumns',
        buildArguments: (list, currentOrder) => [Number(list.dataset.profileId), currentOrder],
        successMessage: 'Column order updated.',
        errorMessage: 'The column order could not be saved. Refresh the page and try again.',
    });
}

function registerStandardDragAndDrop() {
    registerSortableDragAndDrop({
        registrationKey: '__instrumentsDeskStandardDragRegistered',
        listSelector: '[data-standard-assignment-sort-list]',
        itemSelector: '[data-standard-assignment-sort-item]',
        idAttribute: 'assignmentId',
        componentMethod: 'reorderStandardAssignments',
        buildArguments: (list, currentOrder, originalOrder) => [currentOrder, originalOrder],
        successMessage: null,
        errorMessage: 'Unable to save standard order. Please review the current order and try again.',
    });

    registerSortableDragAndDrop({
        registrationKey: '__instrumentsDeskSessionStandardDragRegistered',
        listSelector: '[data-session-standard-sort-list]',
        itemSelector: '[data-session-standard-sort-item]',
        idAttribute: 'standardId',
        componentMethod: 'reorderDraftStandards',
        buildArguments: (list, currentOrder, originalOrder) => [currentOrder, originalOrder],
        successMessage: null,
        errorMessage: 'The standard order could not be staged. Your draft remains unsaved.',
    });
}

function registerLivewireNotifications() {
    if (window.__instrumentsDeskNotificationsRegistered || !window.Livewire) {
        return;
    }

    window.__instrumentsDeskNotificationsRegistered = true;

    window.Livewire.on('instruments-desk-notification', ({ type, message, title, description }) => {
        if (pendingExternalPdfUpload !== null && type === 'error') {
            resolveExternalPdfUpload({ success: false, message });

            return;
        }

        if (pendingExternalPdfRemoval !== null && type === 'error') {
            resolveExternalPdfRemoval({ success: false, message });

            return;
        }

        if ((pendingExternalPdfUpload !== null || pendingExternalPdfRemoval !== null) && type === 'success') {
            return;
        }

        const notificationTitle = title || message || 'Notification';
        const notificationDescription = description || (title ? message : '');

        notify(type, notificationTitle, notificationDescription);
    });

    window.Livewire.on('instruments-desk-calibration-saved', (payload = {}) => {
        const root = calibrationRecordingRoot();
        const canReconcileClientInput = recordingSaveRevision === null
            || recordingSaveRevision === recordingClientEditRevision;

        if (root && canReconcileClientInput) {
            delete root.dataset.calibrationRecordingClientDirty;
            recordingSaveRevision = null;
        }

        synchronizeCalibrationRecordingBeforeUnload();

        showPrecisionSuccess({
            kind: 'calibration-saved',
            external: payload.calibrationMethod === 'external',
            certificateSaved: payload.certificateSaved === true,
        });
    });

    window.Livewire.on('instruments-desk-external-pdf-saved', ({ componentId }) => {
        const root = typeof componentId === 'string'
            ? document.querySelector(`[data-component-id="${CSS.escape(componentId)}"]`)
            : document.querySelector('[data-component-id]');

        root?.querySelectorAll('[data-external-pdf-form]').forEach((form) => {
            clearExternalPdfSelection(form, { syncComponent: false });
        });
    });

    window.Livewire.on('instruments-desk-test-tables-pinned', ({ tableNames, tableCount }) => {
        showPrecisionSuccess({
            kind: 'test-tables-pinned',
            tableNames,
            tableCount,
        });
    });

    window.Livewire.on('instruments-desk-terminal-success', (payload) => {
        resetCalibrationRecordingClientTracking();
        showTerminalSuccess(payload);
    });

    window.Livewire.on('instruments-desk-confirm-cancellation', (payload) => {
        confirmCancellation(payload);
    });

    window.Livewire.on('instruments-desk-confirm-start-calibration', (payload) => {
        confirmStartCalibration(payload);
    });

    window.Livewire.on('instruments-desk-confirm-completion', (payload) => {
        confirmCompletion(payload);
    });

    window.Livewire.on('instruments-desk-confirm-activity-removal', (payload) => {
        confirmActivityRemoval(payload);
    });

    window.Livewire.on('instruments-desk-confirm-standard-removal', (payload) => {
        confirmStandardRemoval(payload);
    });

    window.Livewire.on('instruments-desk-confirm-new-standard-creation', (payload) => {
        confirmNewStandardCreation(payload);
    });

    window.Livewire.on('instruments-desk-confirm-standard-master-save', (payload) => {
        confirmStandardMasterSave(payload);
    });

    window.Livewire.on('instruments-desk-confirm-standard-master-delete', (payload) => {
        confirmStandardMasterDelete(payload);
    });

    window.Livewire.on('instruments-desk-confirm-activity-master-save', (payload) => {
        confirmActivityMasterSave(payload);
    });

    window.Livewire.on('instruments-desk-confirm-activity-deactivate', (payload) => {
        confirmActivityMasterStatus({ ...payload, activate: false });
    });

    window.Livewire.on('instruments-desk-confirm-activity-reactivate', (payload) => {
        confirmActivityMasterStatus({ ...payload, activate: true });
    });

    window.Livewire.on('instruments-desk-confirm-activity-delete', (payload) => {
        confirmActivityMasterDelete(payload);
    });

    window.Livewire.on('instruments-desk-confirm-identity-update', (payload) => {
        confirmIdentityUpdate(payload);
    });

    window.Livewire.on('instruments-desk-confirm-standard-assignment', (payload) => {
        confirmStandardAssignment(payload);
    });

    window.Livewire.on('instruments-desk-confirm-template-recovery', (payload) => {
        confirmTemplateRecovery(payload);
    });

    window.Livewire.on('instruments-desk-confirm-test-result-clear', (payload) => {
        confirmTestResultClear(payload);
    });

    window.Livewire.on('instruments-desk-confirm-test-table-publish', (payload) => {
        confirmTestTablePublish(payload);
    });

    window.Livewire.on('instruments-desk-confirm-external-pdf-upload', (payload) => {
        confirmExternalPdfUpload(payload);
    });

    window.Livewire.on('instruments-desk-external-pdf-uploaded', ({ componentId }) => {
        resolveExternalPdfUpload({ success: true });

        if (typeof componentId !== 'string') {
            return;
        }

        const root = document.querySelector(`[data-component-id="${CSS.escape(componentId)}"]`);
        const form = root?.querySelector('[data-external-pdf-form]');

        if (form) {
            clearExternalPdfSelection(form, { syncComponent: false });
        }
    });

    window.Livewire.on('instruments-desk-external-pdf-removed', () => {
        resolveExternalPdfRemoval({ success: true });
    });

    window.Livewire.on('instruments-desk-open-test-table-modal', (payload) => {
        openTestTableModal(payload);
    });

    window.Livewire.on('instruments-desk-open-test-table-edit-modal', (payload) => {
        openTestTableEditModal(payload);
    });

    window.Livewire.on('instruments-desk-open-test-table-delete-modal', (payload) => {
        openTestTableDeleteModal(payload);
    });

    window.Livewire.on('instruments-desk-open-test-row-edit-modal', (payload) => {
        openTestRowEditModal(payload);
    });

    window.Livewire.on('instruments-desk-confirm-test-row-removal', (payload) => {
        confirmTestRowRemoval(payload);
    });

    window.Livewire.on('instruments-desk-confirm-test-column-removal', (payload) => {
        confirmTestColumnRemoval(payload);
    });

    registerColumnDragAndDrop();
    registerStandardDragAndDrop();
}

function closeResponsiveNavigation({ restoreFocus = false } = {}) {
    document.querySelectorAll('[data-mobile-nav]').forEach((navigation) => {
        navigation.__closeMobileNav?.({ restoreFocus });
    });
}

function registerResponsiveOverlayCoordination() {
    if (window.__instrumentsDeskResponsiveOverlayCoordinationRegistered) {
        return;
    }

    window.__instrumentsDeskResponsiveOverlayCoordinationRegistered = true;

    window.addEventListener('instruments-desk-notifications-open', () => closeResponsiveNavigation());
    window.addEventListener('instruments-desk-profile-open', () => closeResponsiveNavigation());
    window.addEventListener('resize', () => {
        if (window.matchMedia('(min-width: 64rem)').matches) {
            closeResponsiveNavigation();
        }
    }, { passive: true });
}

function registerMobileNavigation() {
    registerResponsiveOverlayCoordination();

    document.querySelectorAll('[data-mobile-nav]').forEach((navigation) => {
        if (navigation.dataset.mobileNavRegistered === 'true') {
            return;
        }

        const toggle = navigation.querySelector('.mobile-nav-toggle');
        const panel = navigation.querySelector('.mobile-nav-panel');
        const closeButton = navigation.querySelector('[data-mobile-nav-close]');
        const backdrop = navigation.querySelector('[data-mobile-nav-backdrop]');

        if (!toggle || !panel || !closeButton || !backdrop) {
            return;
        }

        navigation.dataset.mobileNavRegistered = 'true';

        const close = ({ restoreFocus = false } = {}) => {
            navigation.removeAttribute('data-mobile-nav-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open navigation');
            toggle.setAttribute('title', 'Open navigation');
            panel.setAttribute('aria-hidden', 'true');
            document.documentElement.classList.remove('mobile-nav-scroll-locked');

            if (restoreFocus) {
                toggle.focus();
            }
        };

        navigation.__closeMobileNav = close;

        toggle.addEventListener('click', () => {
            const isOpen = navigation.hasAttribute('data-mobile-nav-open');

            if (isOpen) {
                close();
                return;
            }

            navigation.setAttribute('data-mobile-nav-open', '');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-label', 'Close navigation');
            toggle.setAttribute('title', 'Close navigation');
            panel.setAttribute('aria-hidden', 'false');
            document.documentElement.classList.add('mobile-nav-scroll-locked');
            window.dispatchEvent(new CustomEvent('instruments-desk-mobile-nav-open'));
            closeButton.focus();
        });

        closeButton.addEventListener('click', () => close({ restoreFocus: true }));
        backdrop.addEventListener('click', () => close({ restoreFocus: true }));

        navigation.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => close());
        });

        navigation.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && navigation.hasAttribute('data-mobile-nav-open')) {
                event.preventDefault();
                close({ restoreFocus: true });
            }
        });
    });
}

function registerSidebarCollapse() {
    const root = document.documentElement;
    const toggle = document.querySelector('[data-sidebar-toggle]');

    if (!toggle || toggle.dataset.sidebarToggleRegistered === 'true') {
        return;
    }

    toggle.dataset.sidebarToggleRegistered = 'true';

    const closeIcon = toggle.querySelector('[data-sidebar-toggle-close]');
    const openIcon = toggle.querySelector('[data-sidebar-toggle-open]');

    const sync = () => {
        const collapsed = root.dataset.sidebarCollapsed === 'true';
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
        toggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        toggle.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        closeIcon?.classList.toggle('hidden', collapsed);
        openIcon?.classList.toggle('hidden', !collapsed);
    };

    sync();

    toggle.addEventListener('click', () => {
        const collapsed = root.dataset.sidebarCollapsed !== 'true';

        if (collapsed) {
            root.dataset.sidebarCollapsed = 'true';
        } else {
            delete root.dataset.sidebarCollapsed;
        }

        try {
            localStorage.setItem('instrumentsDesk.sidebarCollapsed', collapsed ? 'true' : 'false');
        } catch {
            // Keep the current state for this page when storage is unavailable.
        }

        sync();
    });
}

function synchronizeContextualBreadcrumb() {
    const current = document.querySelector('[data-breadcrumb-current]');
    const calibrationDetailPage = document.querySelector('[data-calibration-detail-page]');
    const activeCalibrationTab = document.querySelector('[data-calibrations-tabs] [aria-selected="true"]');

    if (!current) {
        return;
    }

    if (calibrationDetailPage?.dataset.calibrationPageTitle) {
        current.textContent = calibrationDetailPage.dataset.calibrationPageTitle;

        return;
    }

    if (!activeCalibrationTab) {
        return;
    }

    current.textContent = activeCalibrationTab.textContent.trim();
}

function registerUserStatusConfirmation() {
    if (window.__instrumentsDeskUserStatusConfirmationRegistered) {
        return;
    }

    window.__instrumentsDeskUserStatusConfirmationRegistered = true;

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-user-status]');

        if (!button) {
            return;
        }

        event.preventDefault();
        const root = button.closest('[data-component-id]');

        void confirmUserStatusChange({
            componentId: root?.dataset.componentId,
            userId: button.dataset.userId,
            userName: button.dataset.userName,
            username: button.dataset.userUsername,
            activate: button.dataset.userAction === 'activate',
        });
    });
}

function registerCertificateRefreshConfirmation() {
    if (window.__instrumentsDeskCertificateRefreshRegistered) {
        return;
    }

    window.__instrumentsDeskCertificateRefreshRegistered = true;

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-certificate-refresh-confirm]');

        if (!button) {
            return;
        }

        event.preventDefault();
        void confirmCertificateRefresh(
            button.closest('form'),
            button.dataset.confirmMessage ?? 'The current PDF will remain available in revision history.',
            button.dataset.certificateNumber ?? '',
        );
    });
}

function registerCalibrationSaveConfirmation() {
    if (window.__instrumentsDeskCalibrationSaveConfirmationRegistered) {
        return;
    }

    window.__instrumentsDeskCalibrationSaveConfirmationRegistered = true;

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-calibration-save-confirm]');

        if (!button || button.disabled) {
            return;
        }

        const root = button.closest('[data-component-id]');
        const action = button.dataset.calibrationSaveAction;
        const componentId = root?.dataset.componentId;

        event.preventDefault();
        event.stopImmediatePropagation();
        void confirmCalibrationSave({ componentId, action });
    }, true);
}

function prefersReducedMotion() {
    return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
}

function synchronizeTopLevelPageScrollPosition() {
    const shouldResetScroll = document.querySelector('[data-dashboard-page], [data-instruments-page], [data-calibrations-page]') !== null;

    if ('scrollRestoration' in history) {
        history.scrollRestoration = shouldResetScroll ? 'manual' : 'auto';
    }

    if (!shouldResetScroll) {
        return;
    }

    document.scrollingElement?.scrollTo({
        top: 0,
        left: 0,
        behavior: 'auto',
    });
}

function synchronizeCalibrationCompletionScrollPosition() {
    if (document.documentElement.dataset.completionTransition !== 'true') {
        return;
    }

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    const reset = () => {
        document.scrollingElement?.scrollTo({
            top: 0,
            left: 0,
            behavior: 'auto',
        });
    };

    reset();
    requestAnimationFrame(reset);
    delete document.documentElement.dataset.completionTransition;
}

function setLoginLoaderVisibility(loader, visible) {
    if (visible) {
        loader.classList.remove('hidden');
        loader.setAttribute('aria-hidden', 'false');

        return;
    }

    loader.classList.add('hidden');
    loader.setAttribute('aria-hidden', 'true');
}

function runLoginLogoAssembly(loader, { hideAfter = true } = {}) {
    const layers = [...loader.querySelectorAll('[data-logo-layer]')];

    if (layers.length !== 3) {
        return;
    }

    const top = loader.querySelector('[data-logo-layer="top"]');
    const middle = loader.querySelector('[data-logo-layer="middle"]');
    const bottom = loader.querySelector('[data-logo-layer="bottom"]');

    gsap.killTweensOf([loader, ...layers]);
    setLoginLoaderVisibility(loader, true);
    gsap.set(loader, { autoAlpha: 1 });
    gsap.set(layers, {
        opacity: 1,
        rotation: 0,
        scale: 1,
        x: 0,
        y: 0,
        transformOrigin: '50% 50%',
    });
    gsap.set(top, { rotation: -8, x: 23, y: -24, scale: 0.9 });
    gsap.set(middle, { rotation: 6, x: -19, y: 14, scale: 0.94 });
    gsap.set(bottom, { rotation: 8, x: 20, y: 27, scale: 0.92 });

    const timeline = gsap.timeline({ defaults: { ease: 'power3.out' } });

    timeline.to(layers, {
        duration: 0.74,
        rotation: 0,
        scale: 1,
        x: 0,
        y: 0,
        stagger: 0.08,
    }).to(loader.querySelector('[data-login-logo]'), {
        duration: 0.35,
        ease: 'sine.inOut',
        scale: 1.04,
    }).to(loader.querySelector('[data-login-logo]'), {
        duration: 0.35,
        ease: 'sine.inOut',
        scale: 1,
    }).to({}, {
        duration: 0.5,
    });

    if (hideAfter) {
        timeline.to(loader, {
            autoAlpha: 0,
            duration: 0.4,
            ease: 'power2.out',
            onComplete: () => setLoginLoaderVisibility(loader, false),
        });

        window.setTimeout(() => {
            if (!loader.classList.contains('hidden')) {
                setLoginLoaderVisibility(loader, false);
            }
        }, 2700);
    }
}

function initializeLoginAnimations() {
    const page = document.querySelector('[data-login-page]');
    const loader = page?.querySelector('[data-login-loader]');

    if (!page || !loader || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    const illustration = page.querySelector('[data-login-illustration]');
    const mobileBrand = page.querySelector('[data-login-mobile-brand]');
    const formContent = page.querySelector('[data-login-form-content]');
    const heading = page.querySelector('[data-login-heading]');
    const form = page.querySelector('[data-login-form]');
    const footer = formContent?.querySelector('p.mt-8');
    const reducedMotion = prefersReducedMotion();

    initializeLoginAutofocus(page);

    form?.addEventListener('submit', () => {
        if (form.dataset.submitting === 'true') {
            return;
        }

        form.dataset.submitting = 'true';

        if (reducedMotion) {
            setLoginLoaderVisibility(loader, true);

            return;
        }

        runLoginLogoAssembly(loader, { hideAfter: false });
    });

    if (reducedMotion) {
        setLoginLoaderVisibility(loader, false);

        return;
    }

    runLoginLogoAssembly(loader);

    if (window.matchMedia('(min-width: 1280px)').matches) {
        gsap.from(illustration, {
            duration: 0.68,
            ease: 'power3.out',
            opacity: 0,
            y: 20,
            delay: 2.5,
        });
        gsap.from(formContent, {
            duration: 0.68,
            ease: 'power3.out',
            opacity: 0,
            x: 20,
            delay: 2.62,
        });

        return;
    }

    gsap.from(mobileBrand, {
        duration: 0.52,
        ease: 'power3.out',
        opacity: 0,
        y: -14,
        delay: 2.5,
    });
    gsap.from(heading, {
        duration: 0.52,
        ease: 'power3.out',
        opacity: 0,
        y: 16,
        delay: 2.62,
    });
    gsap.from(form, {
        duration: 0.52,
        ease: 'power3.out',
        opacity: 0,
        y: 16,
        delay: 2.72,
    });
    gsap.from(footer, {
        duration: 0.52,
        ease: 'power3.out',
        opacity: 0,
        y: 12,
        delay: 2.82,
    });

}

function initializeLoginAutofocus(page) {
    const loginInput = page.querySelector('input[name="login"]');

    if (!loginInput || !canUseDesktopAutofocus()) {
        return;
    }

    const activeElement = document.activeElement;

    if (activeElement && activeElement !== document.body && activeElement !== document.documentElement) {
        return;
    }

    window.requestAnimationFrame(() => {
        const currentActiveElement = document.activeElement;

        if (currentActiveElement && currentActiveElement !== document.body && currentActiveElement !== document.documentElement) {
            return;
        }

        loginInput.focus({ preventScroll: true });
    });
}

function canUseDesktopAutofocus() {
    const supportsFinePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const hasTouchInput = window.matchMedia('(pointer: coarse)').matches || (navigator.maxTouchPoints ?? 0) > 0;

    return supportsFinePointer && !hasTouchInput;
}

function dashboardAnimationTargets(page) {
    const header = page.querySelector('[data-dashboard-header]');
    const stats = [...page.querySelectorAll('[data-dashboard-stat]')];
    const content = [...page.querySelectorAll('[data-dashboard-content]')];

    return [
        header,
        ...stats,
        ...content,
        ...page.querySelectorAll('[data-dashboard-counter], [data-dashboard-percentage], [data-dashboard-chart-segment]'),
    ].filter(Boolean);
}

function dashboardCounterValue(counter) {
    const value = Number.parseInt(counter.dataset.dashboardCounter ?? '0', 10);

    return Number.isFinite(value) ? value : 0;
}

function restoreDashboardCounterValues(page) {
    page.querySelectorAll('[data-dashboard-counter]').forEach((counter) => {
        counter.textContent = String(dashboardCounterValue(counter));
    });
}

function dashboardPercentageValue(percentage) {
    const value = Number.parseFloat(percentage.dataset.dashboardPercentage ?? '0');

    return Number.isFinite(value) ? value : 0;
}

function restoreDashboardPercentageValues(page) {
    page.querySelectorAll('[data-dashboard-percentage]').forEach((percentage) => {
        percentage.textContent = `${dashboardPercentageValue(percentage).toFixed(1)}%`;
    });
}

function dashboardDistributionStart(element) {
    const row = element.closest('[data-dashboard-distribution-row]');
    const indexedSegment = Number.parseInt(element.dataset.dashboardSegmentIndex ?? '', 10);
    const index = Number.parseInt(row?.dataset.dashboardDistributionRow ?? '0', 10);

    if (Number.isFinite(indexedSegment)) {
        return 0.2 + (indexedSegment * 0.07);
    }

    return 0.2 + (Number.isFinite(index) ? index * 0.07 : 0);
}

function registerDashboardPaginationGestures() {
    document.querySelectorAll('[data-dashboard-swipe-list]').forEach((list) => {
        if (list.dataset.dashboardSwipeRegistered === 'true') {
            return;
        }

        list.dataset.dashboardSwipeRegistered = 'true';
        let startPoint = null;

        list.addEventListener('touchstart', (event) => {
            const touch = event.changedTouches[0];

            startPoint = touch ? { x: touch.clientX, y: touch.clientY } : null;
        }, { passive: true });

        list.addEventListener('touchend', (event) => {
            if (!startPoint) {
                return;
            }

            const touch = event.changedTouches[0];
            const deltaX = touch ? touch.clientX - startPoint.x : 0;
            const deltaY = touch ? touch.clientY - startPoint.y : 0;
            const isHorizontalSwipe = Math.abs(deltaX) >= 48 && Math.abs(deltaX) > Math.abs(deltaY) * 1.25;

            startPoint = null;

            if (!isHorizontalSwipe || event.target.closest('button')) {
                return;
            }

            event.preventDefault();

            const direction = deltaX < 0 ? 'Next' : 'Previous';
            const button = list.parentElement?.querySelector(`[data-dashboard-pagination] button[aria-label^="${direction}"]`);

            button?.click();
        }, { passive: false });

        list.addEventListener('touchcancel', () => {
            startPoint = null;
        }, { passive: true });
    });
}

function restoreDashboardChartSegments(page) {
    page.querySelectorAll('[data-dashboard-chart-segment]').forEach((segment) => {
        const length = Number.parseFloat(segment.dataset.segmentLength ?? '0');
        const remainder = Math.max(100 - length, 0);

        segment.style.strokeDasharray = `${length} ${remainder}`;
    });
}

function restoreDashboardAnimationState(page) {
    const targets = dashboardAnimationTargets(page);
    const stats = [...page.querySelectorAll('[data-dashboard-stat]')];

    page._dashboardAnimationTimeline?.kill();
    page._dashboardAnimationTimeline = null;
    page._dashboardCounterStates = null;
    page._dashboardPercentageStates = null;
    page._dashboardSegmentStates = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    gsap.set(stats, { clearProps: 'transition' });
    restoreDashboardCounterValues(page);
    restoreDashboardPercentageValues(page);
    restoreDashboardChartSegments(page);
    document.documentElement.classList.remove('dashboard-animation-pending');
}

function managementAnimationTargets(page) {
    return [
        page.querySelector('[data-management-header]'),
        page.querySelector('[data-management-tabs]'),
        ...page.querySelectorAll('[data-management-stat]'),
        managementContentTarget(page),
        page.querySelector('[data-management-toolbar]'),
        ...page.querySelectorAll('[data-management-counter]'),
    ].filter(Boolean);
}

function managementCounterValue(counter) {
    const value = Number.parseInt(counter.dataset.managementCounter ?? '0', 10);

    return Number.isFinite(value) ? value : 0;
}

function managementContentTarget(page) {
    return page.querySelector('[data-management-panel]')
        ?? page.querySelector('[data-management-table]')
        ?? page.querySelector('[data-management-content]');
}

const managementSidebarIntentStorageKey = 'instrumentsDesk.managementSidebarIntent';

function rememberManagementSidebarIntent(link) {
    const targetPath = pagePath(link.href);

    if (!isManagementIndexPath(targetPath)) {
        return;
    }

    try {
        sessionStorage.setItem(managementSidebarIntentStorageKey, JSON.stringify({
            path: targetPath,
            timestamp: Date.now(),
        }));
    } catch {
        // Session storage may be unavailable in privacy-restricted contexts.
    }
}

function restoreManagementAnimationState(page, restoreCounters = true) {
    const targets = managementAnimationTargets(page);
    const stats = [...page.querySelectorAll('[data-management-stat]')];

    page._managementAnimationTimeline?.kill();
    page._managementAnimationTimeline = null;
    page._managementCounterStates = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    gsap.set(stats, { clearProps: 'transition' });

    if (restoreCounters) {
        page.querySelectorAll('[data-management-counter]').forEach((counter) => {
            counter.textContent = String(managementCounterValue(counter));
        });
    }

    document.documentElement.classList.remove('management-entrance-pending');
}

function initializeManagementAnimations() {
    const page = document.querySelector('[data-management-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    const entrancePending = document.documentElement.classList.contains('management-entrance-pending');

    if (!entrancePending) {
        restoreManagementAnimationState(page, false);

        return;
    }

    const header = page.querySelector('[data-management-header]');
    const tabs = page.querySelector('[data-management-tabs]');
    const stats = [...page.querySelectorAll('[data-management-stat]')];
    const content = managementContentTarget(page);
    const toolbar = page.querySelector('[data-management-toolbar]');
    const counters = [...page.querySelectorAll('[data-management-counter]')];
    const targets = managementAnimationTargets(page);

    if (!header || stats.length === 0 || !content) {
        restoreManagementAnimationState(page);

        return;
    }

    if (prefersReducedMotion()) {
        restoreManagementAnimationState(page);

        return;
    }

    try {
        const counterStates = counters.map((counter) => ({
            element: counter,
            state: { value: 0 },
            target: managementCounterValue(counter),
        }));

        page._managementCounterStates = counterStates;

        gsap.set(header, { opacity: 0, y: 18 });
        if (tabs) {
            gsap.set(tabs, { opacity: 0, y: 10 });
        }
        gsap.set(stats, { opacity: 0, y: 24, transition: 'none' });
        gsap.set(content, { opacity: 0, y: 18 });
        if (toolbar) {
            gsap.set(toolbar, { opacity: 0, x: 12 });
        }

        counterStates.forEach(({ element }) => {
            element.textContent = '0';
        });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                gsap.set(stats, { clearProps: 'transition' });
                counterStates.forEach(({ element, target }) => {
                    element.textContent = String(target);
                });
                page._managementCounterStates = null;
                page._managementAnimationTimeline = null;
            },
        });

        page._managementAnimationTimeline = timeline;
        timeline.to(header, { duration: 0.65, opacity: 1, y: 0 }, 0);
        if (tabs) {
            timeline.to(tabs, { duration: 0.6, opacity: 1, y: 0 }, 0.08);
        }
        timeline.to(stats, { duration: 0.75, opacity: 1, y: 0, stagger: 0.08 }, 0.12);

        timeline.to(content, { duration: 0.85, opacity: 1, y: 0, ease: 'power2.out' }, 0.24);
        if (toolbar) {
            timeline.to(toolbar, { duration: 0.6, opacity: 1, x: 0 }, 0.36);
        }

        counterStates.forEach(({ element, state, target }, index) => {
            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                snap: { value: 1 },
                onUpdate: () => {
                    element.textContent = String(Math.round(state.value));
                },
            }, 0.12 + (index * 0.08));
        });

        document.documentElement.classList.remove('management-entrance-pending');
        timeline.play(0);
    } catch {
        restoreManagementAnimationState(page);
    }
}

function userAnimationTargets(page) {
    return [
        page.querySelector('[data-users-header]'),
        ...page.querySelectorAll('[data-users-stat]'),
        page.querySelector('[data-users-panel]'),
        ...page.querySelectorAll('[data-users-counter]'),
    ].filter(Boolean);
}

function userCounterValue(counter) {
    const value = Number.parseInt(counter.dataset.usersCounter ?? '0', 10);

    return Number.isFinite(value) ? value : 0;
}

function restoreUserAnimationState(page) {
    const targets = userAnimationTargets(page);
    const stats = [...page.querySelectorAll('[data-users-stat]')];

    page._usersAnimationTimeline?.kill();
    page._usersAnimationTimeline = null;
    page._usersCounterStates = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    gsap.set(stats, { clearProps: 'transition' });

    page.querySelectorAll('[data-users-counter]').forEach((counter) => {
        counter.textContent = String(userCounterValue(counter));
    });

    document.documentElement.classList.remove('users-animation-pending');
}

function initializeUserAnimations() {
    const page = document.querySelector('[data-users-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('users-animation-pending')) {
        restoreUserAnimationState(page);

        return;
    }

    const header = page.querySelector('[data-users-header]');
    const stats = [...page.querySelectorAll('[data-users-stat]')];
    const panel = page.querySelector('[data-users-panel]');
    const counters = [...page.querySelectorAll('[data-users-counter]')];
    const targets = userAnimationTargets(page);

    if (!header || stats.length === 0 || !panel) {
        restoreUserAnimationState(page);

        return;
    }

    if (prefersReducedMotion()) {
        restoreUserAnimationState(page);

        return;
    }

    try {
        const counterStates = counters.map((counter) => ({
            element: counter,
            state: { value: 0 },
            target: userCounterValue(counter),
        }));

        page._usersCounterStates = counterStates;

        gsap.set(header, { opacity: 0, y: 18 });
        gsap.set(stats, { opacity: 0, y: 24, transition: 'none' });
        gsap.set(panel, { opacity: 0, y: 18 });

        counterStates.forEach(({ element }) => {
            element.textContent = '0';
        });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                gsap.set(stats, { clearProps: 'transition' });
                counterStates.forEach(({ element, target }) => {
                    element.textContent = String(target);
                });
                page._usersCounterStates = null;
                page._usersAnimationTimeline = null;
            },
        });

        page._usersAnimationTimeline = timeline;
        timeline.to(header, { duration: 0.65, opacity: 1, y: 0 }, 0)
            .to(stats, { duration: 0.75, opacity: 1, y: 0, stagger: 0.08 }, 0.12)
            .to(panel, { duration: 0.85, opacity: 1, y: 0, ease: 'power2.out' }, 0.24);

        counterStates.forEach(({ element, state, target }, index) => {
            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                snap: { value: 1 },
                onUpdate: () => {
                    element.textContent = String(Math.round(state.value));
                },
            }, 0.12 + (index * 0.08));
        });

        document.documentElement.classList.remove('users-animation-pending');
        timeline.play(0);
    } catch {
        restoreUserAnimationState(page);
    }
}

function pagePath(url) {
    try {
        return new URL(url, window.location.href).pathname.replace(/\/+$/, '') || '/';
    } catch {
        return '';
    }
}

function isManagementIndexPath(path) {
    return ['/instruments', '/standards', '/activities'].includes(path);
}

function isInstrumentDetailPath(path) {
    return /^\/instruments\/[^/]+(?:\/types\/[^/]+)?$/.test(path);
}

function isTestComponentsPath(path) {
    return /^\/instruments\/[^/]+\/types\/[^/]+\/test-components$/.test(path);
}

function isInstrumentStandardsPath(path) {
    return /^\/instruments\/[^/]+\/types\/[^/]+\/standards$/.test(path);
}

function isStartCalibrationPath(path) {
    return /^\/instruments\/[^/]+\/types\/[^/]+\/calibrations\/start$/.test(path);
}

function isCalibrationDetailPath(path) {
    return /^\/calibrations\/\d+$/.test(path);
}

let pendingRecordingNavigation = null;
let recordingNavigationDialogOpen = false;
let recordingNavigationBypass = false;
let recordingBeforeUnloadAttached = false;
let recordingClientEditRevision = 0;
let recordingSaveRevision = null;
let recordingClientPresentationRoot = null;
let recordingClientPresentationBaseline = null;

function resetCalibrationRecordingClientTracking() {
    recordingClientEditRevision = 0;
    recordingSaveRevision = null;
    recordingClientPresentationRoot = null;
    recordingClientPresentationBaseline = null;

    const root = calibrationRecordingRoot();

    if (root) {
        delete root.dataset.calibrationRecordingClientDirty;
        synchronizeCalibrationRecordingPresentation(root);
    }

    synchronizeCalibrationRecordingBeforeUnload();
}

function calibrationRecordingRoot() {
    return document.querySelector('[data-calibration-recording-workspace="true"]');
}

function calibrationRecordingIsDirty(root = calibrationRecordingRoot()) {
    return root !== null
        && (root.dataset.calibrationRecordingDirty === 'true'
            || root.dataset.calibrationRecordingProcessing === 'true'
            || root.dataset.calibrationRecordingClientDirty === 'true');
}

function calibrationRecordingEditableSnapshot(root) {
    return [...root.querySelectorAll('[data-calibration-recording-pending-input]')]
        .filter((input) => !input.disabled && !input.readOnly)
        .map((input) => ({
            key: input.id || input.getAttribute('wire:model') || input.name || input.type,
            value: ['checkbox', 'radio'].includes(input.type) ? input.checked : input.value,
        }));
}

function calibrationRecordingClientInputHasChanges(root) {
    const currentSnapshot = JSON.stringify(calibrationRecordingEditableSnapshot(root));

    if (recordingClientPresentationRoot !== root || recordingClientPresentationBaseline === null) {
        recordingClientPresentationRoot = root;
        recordingClientPresentationBaseline = currentSnapshot;

        return false;
    }

    return currentSnapshot !== recordingClientPresentationBaseline;
}

function synchronizeCalibrationRecordingPresentation(root = calibrationRecordingRoot()) {
    if (!root) {
        return;
    }

    const clientInputDirty = calibrationRecordingClientInputHasChanges(root);

    if (clientInputDirty) {
        root.dataset.calibrationRecordingClientDirty = 'true';
    } else {
        delete root.dataset.calibrationRecordingClientDirty;
    }

    const isDirty = calibrationRecordingIsDirty(root);
    const isProcessing = root.dataset.calibrationRecordingProcessing === 'true';

    root.querySelectorAll('[data-calibration-recording-save-button]').forEach((button) => {
        const canSave = button.dataset.calibrationRecordingSaveEligible === 'true';

        button.disabled = !canSave || !isDirty || isProcessing;
    });

    root.querySelectorAll('[data-calibration-recording-complete-button]').forEach((button) => {
        const canComplete = button.dataset.calibrationRecordingCompleteEligible === 'true';

        button.disabled = !canComplete || isDirty || isProcessing;
    });

    const clientOnlyDirty = clientInputDirty
        && root.dataset.calibrationRecordingDirty !== 'true'
        && !isProcessing;
    const title = root.querySelector('[data-calibration-recording-status-title]');
    const text = root.querySelector('[data-calibration-recording-status-text]');
    const icon = root.querySelector('[data-calibration-recording-status-icon]');

    if (title && text) {
        title.textContent = clientOnlyDirty
            ? 'Unsaved changes'
            : (title.dataset.calibrationRecordingStatusTitle || title.textContent.trim());
        text.textContent = clientOnlyDirty
            ? 'Save your changes before completing this session.'
            : (text.dataset.calibrationRecordingStatusText || text.textContent.trim());
    }

    if (icon) {
        if (clientOnlyDirty) {
            icon.classList.remove('bg-emerald-50', 'text-emerald-700', 'bg-slate-100', 'text-slate-600', 'bg-brand-soft', 'text-brand', 'text-navy');
            icon.classList.add('bg-amber-50', 'text-amber-700');
        } else if (icon.dataset.calibrationRecordingStatusIconClass) {
            icon.className = icon.dataset.calibrationRecordingStatusIconClass;
        }
    }
}

function synchronizeCalibrationRecordingClientInputState(root = calibrationRecordingRoot()) {
    if (!root) {
        return;
    }

    synchronizeCalibrationRecordingPresentation(root);
    synchronizeCalibrationRecordingBeforeUnload();
}

function calibrationRecordingTargetUrl(url) {
    try {
        return new URL(url, window.location.href);
    } catch {
        return null;
    }
}

function isLeavingCalibrationRecording(url) {
    const target = calibrationRecordingTargetUrl(url);

    if (!target || target.origin !== window.location.origin) {
        return true;
    }

    return target.pathname !== window.location.pathname
        || target.search !== window.location.search
        || target.hash !== window.location.hash;
}

function clearRecordingNavigationBypass() {
    recordingNavigationBypass = false;
    pendingRecordingNavigation = null;
}

function handleCalibrationRecordingBeforeUnload(event) {
    if (recordingNavigationBypass) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

function markCalibrationRecordingClientEdit() {
    recordingClientEditRevision += 1;

    const root = calibrationRecordingRoot();

    if (root) {
        synchronizeCalibrationRecordingClientInputState(root);
    }
}

function synchronizeCalibrationRecordingBeforeUnload() {
    const shouldProtect = calibrationRecordingIsDirty();

    if (shouldProtect && !recordingBeforeUnloadAttached) {
        window.addEventListener('beforeunload', handleCalibrationRecordingBeforeUnload);
        recordingBeforeUnloadAttached = true;

        return;
    }

    if (!shouldProtect && recordingBeforeUnloadAttached) {
        window.removeEventListener('beforeunload', handleCalibrationRecordingBeforeUnload);
        recordingBeforeUnloadAttached = false;
    }
}

function performRecordingNavigation(navigation) {
    recordingNavigationBypass = true;

    if (navigation?.form) {
        navigation.form.submit();

        return;
    }

    const target = calibrationRecordingTargetUrl(navigation?.url);

    if (!target) {
        clearRecordingNavigationBypass();

        return;
    }

    if (navigation?.livewire && window.Livewire?.navigate) {
        window.Livewire.navigate(target.toString());
        window.setTimeout(clearRecordingNavigationBypass, 5000);

        return;
    }

    window.location.assign(target.toString());
}

async function confirmRecordingNavigation(navigation) {
    if (recordingNavigationDialogOpen || Swal.isVisible()) {
        return;
    }

    recordingNavigationDialogOpen = true;
    pendingRecordingNavigation = navigation;

    try {
        const result = await Swal.fire({
            iconHtml: precisionWarningIcon(),
            title: 'Unsaved Changes',
            html: `<p class="instruments-desk-swal-precision-description">You have unsaved changes in this calibration session.</p>
                <div class="instruments-desk-swal-precision-info-panel instruments-desk-swal-precision-unsaved-info-panel">
                    <div class="instruments-desk-swal-precision-cancellation-panel-title">Your changes will be lost</div>
                    ${precisionSuccessInfoRow(precisionFileXIcon(), 'Leaving this page without saving will discard your unsaved changes.')}
                </div>`,
            showCancelButton: true,
            confirmButtonText: 'Continue Recording',
            cancelButtonText: 'Leave Without Saving',
            reverseButtons: true,
            focusConfirm: true,
            allowOutsideClick: false,
            allowEscapeKey: true,
            customClass: {
                popup: 'instruments-desk-swal-precision instruments-desk-swal-precision-unsaved',
                icon: 'instruments-desk-swal-precision-icon instruments-desk-swal-precision-unsaved-icon',
                title: 'instruments-desk-swal-precision-title',
                htmlContainer: 'instruments-desk-swal-precision-content',
                actions: 'instruments-desk-swal-precision-actions',
                confirmButton: 'instruments-desk-swal-precision-confirm',
                cancelButton: 'instruments-desk-swal-precision-cancel',
            },
        });

        if (result.isConfirmed || result.dismiss !== Swal.DismissReason.cancel) {
            return;
        }

        const destination = pendingRecordingNavigation;

        if (destination) {
            performRecordingNavigation(destination);
        }
    } finally {
        recordingNavigationDialogOpen = false;
        pendingRecordingNavigation = null;
    }
}

function registerCalibrationRecordingNavigationProtection() {
    if (window.__instrumentsDeskRecordingNavigationProtectionRegistered) {
        return;
    }

    window.__instrumentsDeskRecordingNavigationProtectionRegistered = true;

    document.addEventListener('input', (event) => {
        const root = calibrationRecordingRoot();

        if (root
            && root.contains(event.target)
            && event.target.matches?.('[data-calibration-recording-pending-input]')
            && !event.target.readOnly
            && !event.target.disabled) {
            markCalibrationRecordingClientEdit();
        }
    }, true);

    document.addEventListener('change', (event) => {
        const root = calibrationRecordingRoot();

        if (root
            && root.contains(event.target)
            && event.target.matches?.('[data-calibration-recording-pending-input]')
            && !event.target.readOnly
            && !event.target.disabled) {
            markCalibrationRecordingClientEdit();
        }
    }, true);

    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const root = calibrationRecordingRoot();
        const saveButton = event.target.closest?.('[wire\\:click]');

        if (root && saveButton && ['saveChanges', 'saveExternalChanges'].includes(saveButton.getAttribute('wire:click'))) {
            recordingSaveRevision = recordingClientEditRevision;

            return;
        }

        const link = event.target.closest?.('a[href]');

        if (!root || !link || link.target === '_blank' || link.hasAttribute('download') || !isLeavingCalibrationRecording(link.href)) {
            return;
        }

        if (!calibrationRecordingIsDirty(root) || recordingNavigationBypass) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        confirmRecordingNavigation({
            url: link.href,
            livewire: link.hasAttribute('wire:navigate'),
        });
    }, true);

    document.addEventListener('submit', (event) => {
        const root = calibrationRecordingRoot();
        const form = event.target;
        const action = form instanceof HTMLFormElement ? form.action : '';

        if (!root || !(form instanceof HTMLFormElement) || !isLeavingCalibrationRecording(action)) {
            return;
        }

        if (!calibrationRecordingIsDirty(root) || recordingNavigationBypass) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        confirmRecordingNavigation({ form });
    }, true);

    document.addEventListener('livewire:navigate', (event) => {
        const root = calibrationRecordingRoot();
        const url = event.detail?.url ?? event.target?.href;

        if (!root || !url || !isLeavingCalibrationRecording(url) || recordingNavigationBypass) {
            return;
        }

        if (!calibrationRecordingIsDirty(root)) {
            return;
        }

        event.preventDefault();
        confirmRecordingNavigation({ url: url.toString(), livewire: true });
    });

    document.addEventListener('livewire:updated', () => {
        const root = calibrationRecordingRoot();

        if (!root) {
            recordingClientPresentationRoot = null;
            recordingClientPresentationBaseline = null;
            synchronizeCalibrationRecordingBeforeUnload();

            return;
        }

        const canReconcileClientInput = recordingSaveRevision === null
            || recordingSaveRevision === recordingClientEditRevision;

        if (root.dataset.calibrationRecordingDirty === 'false'
            && root.dataset.calibrationRecordingProcessing === 'false') {
            if (canReconcileClientInput) {
                delete root.dataset.calibrationRecordingClientDirty;
            }

            if (recordingSaveRevision !== null && recordingSaveRevision !== recordingClientEditRevision) {
                recordingSaveRevision = null;
            }
        } else if (root.dataset.calibrationRecordingProcessing === 'false') {
            recordingSaveRevision = null;
        }

        if (canReconcileClientInput) {
            recordingClientPresentationRoot = root;
            recordingClientPresentationBaseline = JSON.stringify(calibrationRecordingEditableSnapshot(root));
        }

        synchronizeCalibrationRecordingPresentation(root);

        synchronizeCalibrationRecordingBeforeUnload();
    });

    document.addEventListener('livewire:navigated', () => {
        clearRecordingNavigationBypass();
        resetCalibrationRecordingClientTracking();
    });

    const root = calibrationRecordingRoot();

    if (root) {
        recordingClientPresentationRoot = root;
        recordingClientPresentationBaseline = JSON.stringify(calibrationRecordingEditableSnapshot(root));
        synchronizeCalibrationRecordingPresentation(root);
    }

    synchronizeCalibrationRecordingBeforeUnload();
}

function registerEntranceAnimationNavigation() {
    if (window.__instrumentsDeskEntranceAnimationNavigationRegistered) {
        return;
    }

    window.__instrumentsDeskEntranceAnimationNavigationRegistered = true;

    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target.closest?.('[data-management-sidebar-link]');

        if (link) {
            rememberManagementSidebarIntent(link);
        }
    }, true);

    document.addEventListener('livewire:navigate', (event) => {
        const targetPath = pagePath(event.detail?.url ?? event.target?.href);

        if (targetPath === '') {
            return;
        }

        let navigationAnimationMode = 'none';
        const currentRoot = document.documentElement;
        const targetIsManagement = isManagementIndexPath(targetPath);
        const targetIsInstrumentDetail = isInstrumentDetailPath(targetPath);
        const targetIsTestComponents = isTestComponentsPath(targetPath);
        const targetIsInstrumentStandards = isInstrumentStandardsPath(targetPath);
        const targetIsStartCalibration = isStartCalibrationPath(targetPath);
        const targetIsCalibrationDetail = isCalibrationDetailPath(targetPath);
        const targetIsUsers = targetPath === '/users';
        const targetIsProfile = targetPath === '/profile';
        const managementSidebarNavigation = event.target?.closest?.('[data-management-sidebar-link]') !== null;
        const currentIsManagement = isManagementIndexPath(pagePath(window.location.href))
            || document.querySelector('[data-management-page]') !== null;
        const currentIsUsers = document.querySelector('[data-users-page]') !== null;

        currentRoot.classList.remove(
            'management-entrance-pending',
            'instrument-detail-animation-pending',
            'test-components-animation-pending',
            'instrument-standards-animation-pending',
            'users-animation-pending',
            'profile-animation-pending',
            'calibration-detail-animation-pending',
            'start-calibration-animation-pending',
        );

        if (targetIsManagement && (managementSidebarNavigation || !currentIsManagement)) {
            navigationAnimationMode = 'management-entrance';
            currentRoot.classList.add('management-entrance-pending');
        }

        if (managementSidebarNavigation) {
            try {
                sessionStorage.removeItem(managementSidebarIntentStorageKey);
            } catch {
                // Session storage may be unavailable in privacy-restricted contexts.
            }
        }

        if (targetIsUsers && !currentIsUsers) {
            navigationAnimationMode = 'users-entrance';
            currentRoot.classList.add('users-animation-pending');
        }

        if (targetIsProfile) {
            navigationAnimationMode = 'profile-entrance';
            currentRoot.classList.add('profile-animation-pending');
        }

        if (targetIsCalibrationDetail) {
            navigationAnimationMode = 'calibration-detail-entrance';
            currentRoot.classList.add('calibration-detail-animation-pending');
        }

        if (targetIsInstrumentDetail) {
            navigationAnimationMode = 'instrument-detail-entrance';
            currentRoot.classList.add('instrument-detail-animation-pending');
        }

        if (targetIsTestComponents) {
            navigationAnimationMode = 'test-components-entrance';
            currentRoot.classList.add('test-components-animation-pending');
        }

        if (targetIsInstrumentStandards) {
            navigationAnimationMode = 'instrument-standards-entrance';
            currentRoot.classList.add('instrument-standards-animation-pending');
        }

        if (targetIsStartCalibration) {
            navigationAnimationMode = 'start-calibration-entrance';
            currentRoot.classList.add('start-calibration-animation-pending');
        }

        window.__instrumentsDeskNavigationAnimationMode = navigationAnimationMode;
    });
}

function synchronizeEntranceAnimationPendingState() {
    const mode = window.__instrumentsDeskNavigationAnimationMode;

    if (!mode) {
        return;
    }

    const root = document.documentElement;

    root.classList.remove(
        'management-entrance-pending',
        'instrument-detail-animation-pending',
        'test-components-animation-pending',
        'instrument-standards-animation-pending',
        'users-animation-pending',
        'profile-animation-pending',
        'calibration-detail-animation-pending',
        'start-calibration-animation-pending',
    );

    if (mode === 'management-entrance') {
        root.classList.add('management-entrance-pending');
    } else if (mode === 'users-entrance') {
        root.classList.add('users-animation-pending');
    } else if (mode === 'profile-entrance') {
        root.classList.add('profile-animation-pending');
    } else if (mode === 'calibration-detail-entrance') {
        root.classList.add('calibration-detail-animation-pending');
    } else if (mode === 'instrument-detail-entrance') {
        root.classList.add('instrument-detail-animation-pending');
    } else if (mode === 'test-components-entrance') {
        root.classList.add('test-components-animation-pending');
    } else if (mode === 'instrument-standards-entrance') {
        root.classList.add('instrument-standards-animation-pending');
    } else if (mode === 'start-calibration-entrance') {
        root.classList.add('start-calibration-animation-pending');
    }
}

function cleanupManagementAnimationsBeforeNavigation() {
    const managementPage = document.querySelector('[data-management-page]');
    const userPage = document.querySelector('[data-users-page]');

    if (managementPage) {
        const targets = managementAnimationTargets(managementPage);

        managementPage._managementAnimationTimeline?.kill();
        managementPage._managementAnimationTimeline = null;
        managementPage._managementCounterStates = null;
        gsap.killTweensOf(targets);
        gsap.set(targets, { clearProps: 'opacity,transform,visibility,transition' });
    }

    if (userPage) {
        const targets = userAnimationTargets(userPage);

        userPage._usersAnimationTimeline?.kill();
        userPage._usersAnimationTimeline = null;
        userPage._usersCounterStates = null;
        gsap.killTweensOf(targets);
        gsap.set(targets, { clearProps: 'opacity,transform,visibility,transition' });
    }
}

function instrumentDetailAnimationTargets(page) {
    return [
        page.querySelector('[data-instrument-detail-back]'),
        page.querySelector('[data-instrument-detail-header]'),
        ...page.querySelectorAll('[data-instrument-detail-panel]'),
    ].filter(Boolean);
}

function restoreInstrumentDetailAnimationState(page) {
    const targets = instrumentDetailAnimationTargets(page);

    page._instrumentDetailAnimationTimeline?.kill();
    page._instrumentDetailAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('instrument-detail-animation-pending');
}

function initializeInstrumentDetailAnimations() {
    const page = document.querySelector('[data-instrument-detail-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('instrument-detail-animation-pending')) {
        restoreInstrumentDetailAnimationState(page);

        return;
    }

    const targets = instrumentDetailAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreInstrumentDetailAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._instrumentDetailAnimationTimeline = null;
            },
        });

        page._instrumentDetailAnimationTimeline = timeline;
        document.documentElement.classList.remove('instrument-detail-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreInstrumentDetailAnimationState(page);
    }
}

function cleanupInstrumentDetailAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-instrument-detail-page]');

    if (!page) {
        return;
    }

    restoreInstrumentDetailAnimationState(page);
}

function startCalibrationAnimationTargets(page) {
    return [
        page.querySelector('[data-start-calibration-back]'),
        page.querySelector('[data-start-calibration-hero]'),
        ...page.querySelectorAll('[data-start-calibration-panel]'),
    ].filter(Boolean);
}

function restoreStartCalibrationAnimationState(page) {
    const targets = startCalibrationAnimationTargets(page);

    page._startCalibrationAnimationTimeline?.kill();
    page._startCalibrationAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('start-calibration-animation-pending');
}

function initializeStartCalibrationAnimations() {
    const page = document.querySelector('[data-start-calibration-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('start-calibration-animation-pending')) {
        restoreStartCalibrationAnimationState(page);

        return;
    }

    const targets = startCalibrationAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreStartCalibrationAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._startCalibrationAnimationTimeline = null;
            },
        });

        page._startCalibrationAnimationTimeline = timeline;
        document.documentElement.classList.remove('start-calibration-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreStartCalibrationAnimationState(page);
    }
}

function cleanupStartCalibrationAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-start-calibration-page]');

    if (!page) {
        return;
    }

    restoreStartCalibrationAnimationState(page);
}

function testComponentsAnimationTargets(page) {
    return [
        page.querySelector('[data-test-components-header]'),
        ...page.querySelectorAll('[data-test-components-panel]'),
    ].filter(Boolean);
}

function restoreTestComponentsAnimationState(page) {
    const targets = testComponentsAnimationTargets(page);

    page._testComponentsAnimationTimeline?.kill();
    page._testComponentsAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('test-components-animation-pending');
}

function initializeTestComponentsAnimations() {
    const page = document.querySelector('[data-test-components-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('test-components-animation-pending')) {
        restoreTestComponentsAnimationState(page);

        return;
    }

    const targets = testComponentsAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreTestComponentsAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._testComponentsAnimationTimeline = null;
            },
        });

        page._testComponentsAnimationTimeline = timeline;
        document.documentElement.classList.remove('test-components-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreTestComponentsAnimationState(page);
    }
}

function cleanupTestComponentsAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-test-components-page]');

    if (!page) {
        return;
    }

    restoreTestComponentsAnimationState(page);
}

function instrumentStandardsAnimationTargets(page) {
    return [
        page.querySelector('[data-instrument-standards-header]'),
        ...page.querySelectorAll('[data-instrument-standards-panel]'),
    ].filter(Boolean);
}

function restoreInstrumentStandardsAnimationState(page) {
    const targets = instrumentStandardsAnimationTargets(page);

    page._instrumentStandardsAnimationTimeline?.kill();
    page._instrumentStandardsAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('instrument-standards-animation-pending');
}

function initializeInstrumentStandardsAnimations() {
    const page = document.querySelector('[data-instrument-standards-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('instrument-standards-animation-pending')) {
        restoreInstrumentStandardsAnimationState(page);

        return;
    }

    const targets = instrumentStandardsAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreInstrumentStandardsAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._instrumentStandardsAnimationTimeline = null;
            },
        });

        page._instrumentStandardsAnimationTimeline = timeline;
        document.documentElement.classList.remove('instrument-standards-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreInstrumentStandardsAnimationState(page);
    }
}

function cleanupInstrumentStandardsAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-instrument-standards-page]');

    if (!page) {
        return;
    }

    restoreInstrumentStandardsAnimationState(page);
}

function profileAnimationTargets(page) {
    return [
        page.querySelector('[data-profile-back]'),
        page.querySelector('[data-profile-header]'),
        page.querySelector('[data-profile-panel]'),
    ].filter(Boolean);
}

function restoreProfileAnimationState(page) {
    const targets = profileAnimationTargets(page);

    page._profileAnimationTimeline?.kill();
    page._profileAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('profile-animation-pending');
}

function initializeProfileAnimations() {
    const page = document.querySelector('[data-profile-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('profile-animation-pending')) {
        restoreProfileAnimationState(page);

        return;
    }

    const targets = profileAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreProfileAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._profileAnimationTimeline = null;
            },
        });

        page._profileAnimationTimeline = timeline;
        document.documentElement.classList.remove('profile-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreProfileAnimationState(page);
    }
}

function cleanupProfileAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-profile-page]');

    if (!page) {
        return;
    }

    restoreProfileAnimationState(page);
}

function calibrationDetailAnimationTargets(page) {
    return [
        page.querySelector('[data-calibration-detail-back]'),
        page.querySelector('[data-calibration-detail-header]'),
        page.querySelector('[data-calibration-detail-panel]'),
        page.querySelector('[data-calibration-detail-tabs]'),
        page.querySelector('[data-calibration-detail-content]'),
    ].filter(Boolean);
}

function restoreCalibrationDetailAnimationState(page) {
    const targets = calibrationDetailAnimationTargets(page);

    page._calibrationDetailAnimationTimeline?.kill();
    page._calibrationDetailAnimationTimeline = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    document.documentElement.classList.remove('calibration-detail-animation-pending');
}

function initializeCalibrationDetailAnimations() {
    const page = document.querySelector('[data-calibration-detail-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('calibration-detail-animation-pending')) {
        restoreCalibrationDetailAnimationState(page);

        return;
    }

    const targets = calibrationDetailAnimationTargets(page);

    if (targets.length === 0 || prefersReducedMotion()) {
        restoreCalibrationDetailAnimationState(page);

        return;
    }

    try {
        gsap.set(targets, { opacity: 0, y: 18 });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                page._calibrationDetailAnimationTimeline = null;
            },
        });

        page._calibrationDetailAnimationTimeline = timeline;
        document.documentElement.classList.remove('calibration-detail-animation-pending');
        timeline.to(targets, { duration: 0.65, opacity: 1, y: 0, stagger: 0.08 }, 0).play(0);
    } catch {
        restoreCalibrationDetailAnimationState(page);
    }
}

function cleanupCalibrationDetailAnimationsBeforeNavigation() {
    const page = document.querySelector('[data-calibration-detail-page]');

    if (!page) {
        return;
    }

    restoreCalibrationDetailAnimationState(page);
}

function calibrationAnimationTargets(page) {
    return [
        page.querySelector('[data-calibrations-header]'),
        page.querySelector('[data-calibrations-tabs]'),
        ...page.querySelectorAll('[data-calibrations-stat]'),
        ...page.querySelectorAll('[data-calibrations-content]'),
        page.querySelector('[data-calibrations-toolbar]'),
        ...page.querySelectorAll('[data-calibration-counter], [data-calibration-percentage], [data-calibration-chart-segment]'),
    ].filter(Boolean);
}

function calibrationCounterValue(counter) {
    const value = Number.parseInt(counter.dataset.calibrationCounter ?? '0', 10);

    return Number.isFinite(value) ? value : 0;
}

function calibrationPercentageValue(percentage) {
    const value = Number.parseFloat(percentage.dataset.calibrationPercentage ?? '0');

    return Number.isFinite(value) ? value : 0;
}

function calibrationStatusStart(element) {
    const row = element.closest('[data-calibrations-status-row]');
    const index = Number.parseInt(row?.dataset.calibrationsStatusIndex ?? '0', 10);

    return 0.22 + (Number.isFinite(index) ? index * 0.07 : 0);
}

function restoreCalibrationAnimationState(page) {
    const targets = calibrationAnimationTargets(page);
    const stats = [...page.querySelectorAll('[data-calibrations-stat]')];

    page._calibrationsAnimationTimeline?.kill();
    page._calibrationsAnimationTimeline = null;
    page._calibrationsCounterStates = null;
    page._calibrationsPercentageStates = null;
    page._calibrationsSegmentStates = null;
    gsap.killTweensOf(targets);
    gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
    gsap.set(stats, { clearProps: 'transition' });

    page.querySelectorAll('[data-calibration-counter]').forEach((counter) => {
        counter.textContent = String(calibrationCounterValue(counter));
    });
    page.querySelectorAll('[data-calibration-percentage]').forEach((percentage) => {
        percentage.textContent = `(${percentage.dataset.calibrationPercentageLabel ?? `${calibrationPercentageValue(percentage).toFixed(1)}%`})`;
    });
    page.querySelectorAll('[data-calibration-chart-segment]').forEach((segment) => {
        const length = Number.parseFloat(segment.dataset.segmentLength ?? '0');

        segment.style.strokeDasharray = `${length} ${Math.max(100 - length, 0)}`;
    });

    document.documentElement.classList.remove('calibrations-animation-pending');
}

function initializeCalibrationsAnimations() {
    const page = document.querySelector('[data-calibrations-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    page.dataset.animationsInitialized = 'true';

    if (!document.documentElement.classList.contains('calibrations-animation-pending')) {
        restoreCalibrationAnimationState(page);

        return;
    }

    const header = page.querySelector('[data-calibrations-header]');
    const tabs = page.querySelector('[data-calibrations-tabs]');
    const stats = [...page.querySelectorAll('[data-calibrations-stat]')];
    const content = [...page.querySelectorAll('[data-calibrations-content]')];
    const toolbar = page.querySelector('[data-calibrations-toolbar]');
    const targets = calibrationAnimationTargets(page);

    if (!header || targets.length === 0 || prefersReducedMotion()) {
        restoreCalibrationAnimationState(page);

        return;
    }

    try {
        const counters = [...page.querySelectorAll('[data-calibration-counter]')];
        const counterStates = counters.map((counter) => ({
            element: counter,
            state: { value: 0 },
            target: calibrationCounterValue(counter),
        }));
        const percentageStates = [...page.querySelectorAll('[data-calibration-percentage]')].map((percentage) => ({
            element: percentage,
            state: { value: 0 },
            target: calibrationPercentageValue(percentage),
        }));
        const segmentStates = [...page.querySelectorAll('[data-calibration-chart-segment]')].map((segment) => ({
            element: segment,
            length: Number.parseFloat(segment.dataset.segmentLength ?? '0'),
            state: { progress: 0 },
        }));

        page._calibrationsCounterStates = counterStates;
        page._calibrationsPercentageStates = percentageStates;
        page._calibrationsSegmentStates = segmentStates;

        gsap.set(header, { opacity: 0, y: 18 });
        if (tabs) {
            gsap.set(tabs, { opacity: 0, y: 10 });
        }
        gsap.set(stats, { opacity: 0, y: 24, transition: 'none' });
        gsap.set(content, { opacity: 0, y: 18 });
        if (toolbar) {
            gsap.set(toolbar, { opacity: 0, x: 12 });
        }
        counterStates.forEach(({ element }) => { element.textContent = '0'; });
        percentageStates.forEach(({ element }) => { element.textContent = '(0.0%)'; });
        segmentStates.forEach(({ element }) => { element.style.strokeDasharray = '0 100'; });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                gsap.set(stats, { clearProps: 'transition' });
                counterStates.forEach(({ element, target }) => { element.textContent = String(target); });
                percentageStates.forEach(({ element }) => {
                    element.textContent = `(${element.dataset.calibrationPercentageLabel ?? `${calibrationPercentageValue(element).toFixed(1)}%`})`;
                });
                segmentStates.forEach(({ element, length }) => {
                    element.style.strokeDasharray = `${length} ${Math.max(100 - length, 0)}`;
                });
                page._calibrationsCounterStates = null;
                page._calibrationsPercentageStates = null;
                page._calibrationsSegmentStates = null;
                page._calibrationsAnimationTimeline = null;
            },
        });

        page._calibrationsAnimationTimeline = timeline;
        timeline.to(header, { duration: 0.65, opacity: 1, y: 0 }, 0);
        if (tabs) {
            timeline.to(tabs, { duration: 0.6, opacity: 1, y: 0 }, 0.08);
        }
        if (stats.length > 0) {
            timeline.to(stats, { duration: 0.75, opacity: 1, y: 0, stagger: 0.08 }, 0.12);
        }
        if (content.length > 0) {
            timeline.to(content, { duration: 0.85, opacity: 1, y: 0, ease: 'power2.out' }, 0.24);
        }
        if (toolbar) {
            timeline.to(toolbar, { duration: 0.6, opacity: 1, x: 0 }, 0.36);
        }

        counterStates.forEach(({ element, state, target }) => {
            const card = element.closest('[data-calibrations-stat]');
            const cardIndex = Number.parseInt(card?.dataset.calibrationsStatIndex ?? '0', 10);
            const start = card ? 0.12 + (Number.isFinite(cardIndex) ? cardIndex * 0.08 : 0) : calibrationStatusStart(element);

            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                snap: { value: 1 },
                onUpdate: () => { element.textContent = String(Math.round(state.value)); },
            }, start);
        });
        percentageStates.forEach(({ element, state, target }) => {
            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                onUpdate: () => { element.textContent = `(${state.value.toFixed(1)}%)`; },
            }, calibrationStatusStart(element));
        });
        segmentStates.forEach(({ element, length, state }, index) => {
            timeline.to(state, {
                duration: 0.68,
                progress: 1,
                ease: 'power2.out',
                onUpdate: () => {
                    const visibleLength = length * state.progress;
                    element.style.strokeDasharray = `${visibleLength} ${Math.max(100 - visibleLength, 0)}`;
                },
            }, 0.22 + (index * 0.07));
        });

        document.documentElement.classList.remove('calibrations-animation-pending');
        timeline.play(0);
    } catch {
        restoreCalibrationAnimationState(page);
    }
}

function initializeShellAnimations() {
    const root = document.documentElement;

    if (root.dataset.shellAnimationInitialized === 'true') {
        return;
    }

    if (!root.classList.contains('shell-animation-pending')) {
        return;
    }

    const sidebar = document.querySelector('[data-dashboard-sidebar]');
    const header = document.querySelector('[data-mobile-header]');
    const brand = header?.querySelector('[data-mobile-header-brand]');
    const menu = header?.querySelector('[data-mobile-header-menu]');
    const targets = [sidebar, header, brand, menu].filter(Boolean);

    if (!sidebar) {
        root.classList.remove('shell-animation-pending');

        return;
    }

    root.dataset.shellAnimationInitialized = 'true';
    root._shellAnimationTimeline?.kill();
    gsap.killTweensOf(targets);

    if (prefersReducedMotion()) {
        gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
        root.classList.remove('shell-animation-pending');

        return;
    }

    try {
        gsap.set(sidebar, { opacity: 0, x: -28 });
        if (header) {
            gsap.set(header, { opacity: 0, y: -20 });
        }
        if (brand) {
            gsap.set(brand, { opacity: 0, x: -16 });
        }
        if (menu) {
            gsap.set(menu, { opacity: 0, x: 14 });
        }

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                root.classList.remove('shell-animation-pending');
                root._shellAnimationTimeline = null;
            },
        });

        root._shellAnimationTimeline = timeline;
        root.classList.remove('shell-animation-pending');
        timeline.to(sidebar, {
            duration: 0.7,
            opacity: 1,
            x: 0,
        }, 0);
        if (header) {
            timeline.to(header, {
                duration: 0.65,
                opacity: 1,
                y: 0,
            }, 0);
        }
        if (brand) {
            timeline.to(brand, {
                duration: 0.65,
                opacity: 1,
                x: 0,
            }, 0.12);
        }
        if (menu) {
            timeline.to(menu, {
                duration: 0.55,
                opacity: 1,
                x: 0,
            }, 0.18);
        }
        timeline.play(0);
    } catch {
        gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
        root.classList.remove('shell-animation-pending');
    }
}

function initializeDashboardAnimations() {
    const page = document.querySelector('[data-dashboard-page]');

    if (!page || page.dataset.animationsInitialized === 'true') {
        return;
    }

    const header = page.querySelector('[data-dashboard-header]');
    const stats = [...page.querySelectorAll('[data-dashboard-stat]')];
    const content = [...page.querySelectorAll('[data-dashboard-content]')];
    const targets = dashboardAnimationTargets(page);
    const animationPending = document.documentElement.classList.contains('dashboard-animation-pending');

    if (!animationPending) {
        restoreDashboardAnimationState(page);
        page.dataset.animationsInitialized = 'true';

        return;
    }

    page._dashboardAnimationTimeline?.kill();
    page._dashboardAnimationTimeline = null;
    gsap.killTweensOf(targets);
    page.dataset.animationsInitialized = 'true';

    if (prefersReducedMotion()) {
        restoreDashboardAnimationState(page);

        return;
    }

    try {
        const counters = [...page.querySelectorAll('[data-dashboard-counter]')];
        const counterStates = counters.map((counter) => ({
            element: counter,
            state: { value: 0 },
            target: dashboardCounterValue(counter),
        }));
        const percentageStates = [...page.querySelectorAll('[data-dashboard-percentage]')].map((percentage) => ({
            element: percentage,
            state: { value: 0 },
            target: dashboardPercentageValue(percentage),
        }));
        const segmentStates = [...page.querySelectorAll('[data-dashboard-chart-segment]')].map((segment) => ({
            element: segment,
            length: Number.parseFloat(segment.dataset.segmentLength ?? '0'),
            state: { progress: 0 },
        }));

        page._dashboardCounterStates = counterStates;
        page._dashboardPercentageStates = percentageStates;
        page._dashboardSegmentStates = segmentStates;

        gsap.set(header, { opacity: 0, y: 20 });
        gsap.set(stats, { opacity: 0, y: 26, transition: 'none' });
        gsap.set(content, { opacity: 0, y: 16 });

        counterStates.forEach(({ element }) => {
            element.textContent = '0';
        });
        percentageStates.forEach(({ element }) => {
            element.textContent = '0.0%';
        });

        segmentStates.forEach(({ element }) => {
            element.style.strokeDasharray = '0 100';
        });

        const timeline = gsap.timeline({
            paused: true,
            defaults: { ease: 'power3.out' },
            onComplete: () => {
                gsap.set(targets, { clearProps: 'opacity,transform,visibility' });
                gsap.set(stats, { clearProps: 'transition' });
                restoreDashboardCounterValues(page);
                restoreDashboardPercentageValues(page);
                restoreDashboardChartSegments(page);
                page._dashboardCounterStates = null;
                page._dashboardPercentageStates = null;
                page._dashboardSegmentStates = null;
                page._dashboardAnimationTimeline = null;
            },
        });

        page._dashboardAnimationTimeline = timeline;
        timeline.to(header, {
            duration: 0.65,
            opacity: 1,
            y: 0,
        }, 0.08).to(stats, {
            duration: 0.8,
            opacity: 1,
            y: 0,
            stagger: 0.08,
        }, 0.18).to(content, {
            duration: 0.85,
            opacity: 1,
            y: 0,
            stagger: 0.06,
            ease: 'power2.out',
        }, 0.28);

        counterStates.forEach(({ element, state, target }) => {
            const start = element.closest('[data-dashboard-stat]') ? 0.18 : dashboardDistributionStart(element);

            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                snap: { value: 1 },
                onUpdate: () => {
                    element.textContent = String(Math.round(state.value));
                },
            }, start);
        });

        percentageStates.forEach(({ element, state, target }) => {
            timeline.to(state, {
                duration: 1.35,
                value: target,
                ease: 'power2.out',
                onUpdate: () => {
                    element.textContent = `${state.value.toFixed(1)}%`;
                },
            }, dashboardDistributionStart(element));
        });

        segmentStates.forEach(({ element, length, state }, index) => {
            timeline.to(state, {
                duration: 0.68,
                progress: 1,
                ease: 'power2.out',
                onUpdate: () => {
                    const visibleLength = length * state.progress;

                    element.style.strokeDasharray = `${visibleLength} ${Math.max(100 - visibleLength, 0)}`;
                },
            }, 0.2 + (index * 0.07));
        });

        document.documentElement.classList.remove('dashboard-animation-pending');
        timeline.play(0);
    } catch {
        restoreDashboardAnimationState(page);
    }
}

function restoreDashboardAfterHistoryNavigation(event) {
    if (!event.persisted) {
        return;
    }

    const page = document.querySelector('[data-dashboard-page]');

    if (page) {
        restoreDashboardAnimationState(page);
    }

    const root = document.documentElement;
    const sidebar = document.querySelector('[data-dashboard-sidebar]');

    root._shellAnimationTimeline?.kill();
    root._shellAnimationTimeline = null;
    root.classList.remove('shell-animation-pending');

    if (sidebar) {
        gsap.killTweensOf(sidebar);
        gsap.set(sidebar, { clearProps: 'opacity,transform,visibility' });
    }

    const header = document.querySelector('[data-mobile-header]');
    const headerTargets = [header, header?.querySelector('[data-mobile-header-brand]'), header?.querySelector('[data-mobile-header-menu]')].filter(Boolean);

    gsap.killTweensOf(headerTargets);
    gsap.set(headerTargets, { clearProps: 'opacity,transform,visibility' });

    const calibrationsPage = document.querySelector('[data-calibrations-page]');

    if (calibrationsPage) {
        restoreCalibrationAnimationState(calibrationsPage);
        calibrationsPage.dataset.animationsInitialized = 'false';
    }
}

function cleanupDashboardBeforeNavigation() {
    const page = document.querySelector('[data-dashboard-page]');

    if (page) {
        restoreDashboardAnimationState(page);
    }

    const root = document.documentElement;
    const sidebar = document.querySelector('[data-dashboard-sidebar]');

    root._shellAnimationTimeline?.kill();
    root._shellAnimationTimeline = null;
    root.classList.remove('shell-animation-pending');

    if (sidebar) {
        gsap.killTweensOf(sidebar);
        gsap.set(sidebar, { clearProps: 'opacity,transform,visibility' });
    }

    const header = document.querySelector('[data-mobile-header]');
    const headerTargets = [header, header?.querySelector('[data-mobile-header-brand]'), header?.querySelector('[data-mobile-header-menu]')].filter(Boolean);

    gsap.killTweensOf(headerTargets);
    gsap.set(headerTargets, { clearProps: 'opacity,transform,visibility' });

    const calibrationsPage = document.querySelector('[data-calibrations-page]');

    if (calibrationsPage) {
        restoreCalibrationAnimationState(calibrationsPage);
    }
}

window.instrumentsDeskNotifications = {
    success: (message) => notify('success', message),
    error: (message) => notify('error', message),
    warning: (message) => notify('warning', message),
    info: (message) => notify('info', message),
    confirmation: confirmCancellation,
    completionConfirmation: confirmCompletion,
    testTablePublishConfirmation: confirmTestTablePublish,
    testTableForkConfirmation: confirmTestTableFork,
    testTableArchiveConfirmation: confirmTestTableArchive,
    testTableRestoreConfirmation: confirmTestTableRestore,
    testTableDeleteConfirmation: openTestTableDeleteModal,
    testRowRemovalConfirmation: confirmTestRowRemoval,
    testColumnRemovalConfirmation: confirmTestColumnRemoval,
    activityRemovalConfirmation: confirmActivityRemoval,
    standardRemovalConfirmation: confirmStandardRemoval,
    standardAssignmentRemovalConfirmation: confirmStandardAssignmentRemoval,
    standardCreationConfirmation: confirmNewStandardCreation,
    standardDiscardConfirmation: confirmStandardDiscard,
    standardAssignmentConfirmation: confirmStandardAssignment,
    standardMasterDiscardConfirmation: confirmStandardMasterDiscard,
    activityMasterDiscardConfirmation: confirmActivityMasterDiscard,
    identityDiscardConfirmation: confirmIdentityDiscard,
    userFormDiscardConfirmation: confirmUserFormDiscard,
    templateRecoveryConfirmation: confirmTemplateRecovery,
    testResultClearConfirmation: confirmTestResultClear,
};

document.addEventListener('livewire:init', registerLivewireNotifications);
document.addEventListener('DOMContentLoaded', registerMobileNavigation);
document.addEventListener('DOMContentLoaded', registerSidebarCollapse);
document.addEventListener('DOMContentLoaded', registerEntranceAnimationNavigation);
document.addEventListener('DOMContentLoaded', registerCalibrationRecordingNavigationProtection);
document.addEventListener('DOMContentLoaded', registerCalibrationSaveConfirmation);
document.addEventListener('DOMContentLoaded', initializeStartCalibrationAnimations);
document.addEventListener('DOMContentLoaded', synchronizeContextualBreadcrumb);
document.addEventListener('DOMContentLoaded', registerCertificateRefreshConfirmation);
document.addEventListener('DOMContentLoaded', registerUserStatusConfirmation);
document.addEventListener('DOMContentLoaded', initializeLoginAnimations);
document.addEventListener('DOMContentLoaded', initializeShellAnimations);
document.addEventListener('DOMContentLoaded', synchronizeTopLevelPageScrollPosition);
document.addEventListener('DOMContentLoaded', synchronizeCalibrationCompletionScrollPosition);
document.addEventListener('DOMContentLoaded', initializeDashboardAnimations);
document.addEventListener('DOMContentLoaded', registerDashboardPaginationGestures);
document.addEventListener('DOMContentLoaded', initializeManagementAnimations);
document.addEventListener('DOMContentLoaded', initializeUserAnimations);
document.addEventListener('DOMContentLoaded', initializeProfileAnimations);
document.addEventListener('DOMContentLoaded', initializeCalibrationDetailAnimations);
document.addEventListener('DOMContentLoaded', initializeCalibrationsAnimations);
document.addEventListener('DOMContentLoaded', initializeInstrumentDetailAnimations);
document.addEventListener('DOMContentLoaded', initializeTestComponentsAnimations);
document.addEventListener('DOMContentLoaded', initializeInstrumentStandardsAnimations);
document.addEventListener('livewire:navigated', registerMobileNavigation);
document.addEventListener('livewire:navigated', registerCalibrationRecordingNavigationProtection);
document.addEventListener('livewire:navigated', registerCalibrationSaveConfirmation);
document.addEventListener('livewire:navigated', registerSidebarCollapse);
document.addEventListener('livewire:navigated', synchronizeContextualBreadcrumb);
document.addEventListener('livewire:updated', synchronizeContextualBreadcrumb);
document.addEventListener('livewire:updated', restoreCompletionScrollPosition);
document.addEventListener('livewire:updated', restoreStartCalibrationScrollPosition);
document.addEventListener('livewire:updated', restoreCancellationScrollPosition);
document.addEventListener('livewire:navigated', registerCertificateRefreshConfirmation);
document.addEventListener('livewire:navigated', registerUserStatusConfirmation);
document.addEventListener('livewire:navigated', initializeLoginAnimations);
document.addEventListener('livewire:navigated', initializeShellAnimations);
document.addEventListener('livewire:navigated', synchronizeTopLevelPageScrollPosition);
document.addEventListener('livewire:navigated', synchronizeCalibrationCompletionScrollPosition);
document.addEventListener('livewire:navigated', initializeDashboardAnimations);
document.addEventListener('livewire:navigated', registerDashboardPaginationGestures);
document.addEventListener('livewire:updated', registerDashboardPaginationGestures);
document.addEventListener('livewire:navigated', synchronizeEntranceAnimationPendingState);
document.addEventListener('livewire:navigated', initializeManagementAnimations);
document.addEventListener('livewire:navigated', initializeUserAnimations);
document.addEventListener('livewire:navigated', initializeProfileAnimations);
document.addEventListener('livewire:navigated', initializeCalibrationDetailAnimations);
document.addEventListener('livewire:navigated', initializeCalibrationsAnimations);
document.addEventListener('livewire:navigated', initializeInstrumentDetailAnimations);
document.addEventListener('livewire:navigated', initializeStartCalibrationAnimations);
document.addEventListener('livewire:navigated', initializeTestComponentsAnimations);
document.addEventListener('livewire:navigated', initializeInstrumentStandardsAnimations);
document.addEventListener('livewire:navigating', cleanupManagementAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupInstrumentDetailAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupStartCalibrationAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupTestComponentsAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupInstrumentStandardsAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupProfileAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupCalibrationDetailAnimationsBeforeNavigation);
document.addEventListener('livewire:navigating', cleanupDashboardBeforeNavigation);
document.addEventListener('DOMContentLoaded', registerExternalPdfUpload);
document.addEventListener('livewire:navigated', registerExternalPdfUpload);
window.addEventListener('pageshow', restoreDashboardAfterHistoryNavigation);
window.addEventListener('pageshow', synchronizeTopLevelPageScrollPosition);

if (window.Livewire) {
    registerLivewireNotifications();
}
