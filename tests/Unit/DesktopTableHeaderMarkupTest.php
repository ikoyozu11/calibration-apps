<?php

it('reuses the calibration reports table header structure for management tables', function (): void {
    $root = dirname(__DIR__, 2);
    $styles = file_get_contents($root.'/resources/css/app.css');
    $instruments = file_get_contents($root.'/resources/views/pages/⚡instruments.blade.php');
    $standards = file_get_contents($root.'/resources/views/pages/⚡standards.blade.php');
    $activities = file_get_contents($root.'/resources/views/pages/⚡activities.blade.php');
    $users = file_get_contents($root.'/resources/views/pages/⚡users.blade.php');
    $reports = file_get_contents($root.'/resources/views/components/calibration-reports-table.blade.php');
    expect($styles)->not->toBeFalse()
        ->and($instruments)->not->toBeFalse()
        ->and($standards)->not->toBeFalse()
        ->and($activities)->not->toBeFalse()
        ->and($users)->not->toBeFalse()
        ->and($reports)->not->toBeFalse()
        ->and($styles)->toContain('.table-control-label')
        ->toContain('.table-control-action')
        ->not->toContain('.table-header-shell')
        ->not->toContain('[data-instruments-table-header] .table-header-controls')
        ->not->toContain('[data-master-table-header] .table-header-controls')
        ->not->toContain('[data-user-directory-controls] .table-header-controls')
        ->and($instruments)->toContain('data-instruments-table-header')
        ->toContain('flex flex-col items-start justify-between gap-3 border-b border-line/80 bg-white px-5 py-4 md:flex-row md:items-center')
        ->toContain('lg:grid-cols-[minmax(0,1fr)_10rem_minmax(0,2fr)_6rem]')
        ->toContain('class="ui-input md:w-48 lg:w-full"')
        ->toContain('class="ui-input md:w-64 lg:w-full"')
        ->and($standards)->toContain('data-master-table-header')
        ->toContain('flex flex-col items-start justify-between gap-3 border-b border-line/80 bg-white px-5 py-4 md:flex-row md:items-center')
        ->toContain('master-table-search')
        ->toContain('class="grid gap-3 border-b border-line/80 bg-white px-5 py-4"')
        ->and($activities)->toContain('data-master-table-header')
        ->toContain('class="table-control-label master-table-search"')
        ->toContain('master-table-search')
        ->toContain('id="activity-master-heading" class="min-w-0 flex-1 text-left text-base font-semibold tracking-tight text-navy"')
        ->and($users)->toContain('data-user-directory-controls')
        ->toContain('lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]')
        ->toContain('col-span-2 sm:col-span-1')
        ->toContain('table-control-search')
        ->toContain('table-control-role')
        ->toContain('table-control-status')
        ->and($reports)->toContain('data-calibrations-reports-controls');
});
