<?php

$configuredMode = env('INSTRUMENTS_DESK_MODE');
$legacyReadOnly = env('INSTRUMENTS_DESK_READ_ONLY');
$productionDefault = env('APP_ENV', 'production') === 'production';

$releaseMode = 'read_only';

if ($legacyReadOnly !== null) {
    $legacyValue = filter_var($legacyReadOnly, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

    if ($legacyValue === true) {
        $releaseMode = 'read_only';
    } elseif ($legacyValue === false && $configuredMode === null) {
        $releaseMode = $productionDefault ? 'read_only' : 'operational';
    } elseif ($legacyValue === null) {
        $releaseMode = 'read_only';
    }
}

if ($legacyReadOnly === null || filter_var($legacyReadOnly, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false) {
    if ($configuredMode !== null) {
        $normalizedMode = strtolower(trim((string) $configuredMode));

        if (in_array($normalizedMode, ['read_only', 'partial', 'operational'], true)) {
            $releaseMode = $normalizedMode;
        } else {
            $releaseMode = 'read_only';
        }
    } elseif ($legacyReadOnly === null) {
        $releaseMode = $productionDefault ? 'read_only' : 'operational';
    }
}

return [

    'timezone' => 'Asia/Jakarta',

    /*
    |--------------------------------------------------------------------------
    | Soft Launch access mode
    |--------------------------------------------------------------------------
    |
    | Production defaults to read-only unless the deployment explicitly
    | configures an operational mode. Invalid values fail closed.
    |
    */

    'mode' => $releaseMode,
    'read_only' => $releaseMode === 'read_only',

    /*
    |--------------------------------------------------------------------------
    | External Calibration Documents
    |--------------------------------------------------------------------------
    |
    | Vendor PDFs are stored on a private disk that must never be publicly
    | served. Original filenames are metadata only. Storage paths use a UUID.
    |
    | File/database consistency:
    | 1. Write the PDF to the disk first.
    | 2. Insert calibration_external_document in the same application transaction.
    | 3. If the insert fails, delete the newly written file.
    | 4. If the database rolls back after a successful insert, the UUID file is
    |    an orphan and must be removed by a later cleanup scan of disk files
    |    whose UUID is not present in calibration_external_document.
    | 5. Superseded files remain on disk for audit and are never deleted by
    |    replacement. Terminal sessions reject further uploads.
    |
    */

    'documents' => [
        'disk' => 'calibration_documents',
        'max_bytes' => (int) env('CALIBRATION_DOCUMENTS_MAX_BYTES', 20 * 1024 * 1024),
        'allowed_mime' => 'application/pdf',
    ],

];
