<?php

it('uses the Home KPI typography contract across the responsive hero cards', function (): void {
    $root = dirname(__DIR__, 2);
    $home = file_get_contents($root.'/resources/views/pages/⚡dashboard.blade.php');
    $management = file_get_contents($root.'/resources/views/components/management-shell.blade.php');
    $calibrations = file_get_contents($root.'/resources/views/pages/⚡calibrations.blade.php');
    $users = file_get_contents($root.'/resources/views/pages/⚡users.blade.php');

    expect($home)->not->toBeFalse()
        ->and($management)->not->toBeFalse()
        ->and($calibrations)->not->toBeFalse()
        ->and($users)->not->toBeFalse();

    foreach ([$management, $calibrations, $users] as $hero) {
        expect($hero)
            ->toContain('flex min-w-0 flex-col items-center gap-2 px-2 py-1 text-center sm:px-4')
            ->toContain('text-sm font-medium leading-tight text-blue-50/80')
            ->toContain('text-3xl font-semibold tracking-tight tabular-nums text-white sm:text-4xl')
            ->toContain('size-2 shrink-0 rounded-full')
            ->toContain('$loop->index % 2 === 1')
            ->not->toContain('text-[10px] font-medium');
    }
});

it('keeps odd mobile KPI items in the left column without placeholder cells', function (): void {
    $root = dirname(__DIR__, 2);
    $management = file_get_contents($root.'/resources/views/components/management-shell.blade.php');
    $calibrations = file_get_contents($root.'/resources/views/pages/⚡calibrations.blade.php');
    $users = file_get_contents($root.'/resources/views/pages/⚡users.blade.php');

    $calibrationsHero = explode('<section data-calibrations-content', $calibrations, 2)[0];
    $usersHero = explode('<section data-users-panel', $users, 2)[0];

    expect($management)->not->toContain('$loop->index === 2')
        ->and($calibrationsHero)->not->toContain('col-span-2')
        ->and($usersHero)->not->toContain('col-span-2')
        ->and($calibrations)->toContain("['label' => 'Not Calibrated'")
        ->and($users)->toContain("['label' => 'Inactive'");
});
