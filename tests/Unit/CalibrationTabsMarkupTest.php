<?php

it('uses equal-width wrapped calibration tabs only on mobile', function (): void {
    $root = dirname(__DIR__, 2);
    $styles = file_get_contents($root.'/resources/css/app.css');
    $calibrations = file_get_contents($root.'/resources/views/pages/⚡calibrations.blade.php');

    expect($styles)->not->toBeFalse()
        ->and($calibrations)->not->toBeFalse()
        ->and($calibrations)->toContain('data-calibrations-tabs')
        ->toContain('Reports')
        ->toContain('Start Calibration')
        ->toContain('Session History')
        ->and($styles)->toContain("[data-calibrations-page] .desk-tabs > [role='tablist']")
        ->toContain('grid-template-columns: repeat(3, minmax(0, 1fr));')
        ->toContain('white-space: normal;')
        ->toContain('min-height: 3.75rem;')
        ->toContain('@media (max-width: 39.999rem)')
        ->and($styles)->toContain('overflow-x-auto')
        ->toContain('whitespace-nowrap');
});
