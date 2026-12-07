<?php

it('defines the compact responsive shell without placing account controls in the drawer', function (): void {
    $root = dirname(__DIR__, 2);
    $layout = file_get_contents($root.'/resources/views/layouts/app.blade.php');
    $profile = file_get_contents($root.'/resources/views/components/user-profile-menu.blade.php');
    $notifications = file_get_contents($root.'/resources/views/livewire/calibration-notification-center.blade.php');

    expect($layout)->not->toBeFalse()
        ->and($profile)->not->toBeFalse()
        ->and($notifications)->not->toBeFalse()
        ->and($layout)->toContain('data-mobile-header-controls')
        ->toContain('<livewire:calibration-notification-center :compact="true" />')
        ->toContain('<x-user-profile-menu compact />')
        ->toContain('data-mobile-nav-backdrop')
        ->toContain('data-mobile-nav-close')
        ->toContain('class="mobile-nav-panel"')
        ->not->toContain('<livewire:calibration-notification-center :mobile="true" />')
        ->not->toContain('<x-user-profile-menu mobile />')
        ->and($profile)->toContain('@elseif ($compact)')
        ->toContain('app-compact-profile-trigger')
        ->toContain('route(\'profile.show\')')
        ->toContain('route(\'logout\')')
        ->and($notifications)->toContain('app-compact-notifications')
        ->toContain('app-compact-notifications-positioner')
        ->toContain('app-compact-panel-enter-start')
        ->toContain('app-compact-panel-leave-end')
        ->not->toContain('scale-')
        ->toContain('instruments-desk-mobile-nav-open.window');

    expect($profile)->toContain('app-compact-profile-positioner')
        ->toContain('app-compact-panel-enter-start')
        ->not->toContain('scale-');
});

it('preserves desktop navigation classes and uses the shared sidebar active treatment', function (): void {
    $root = dirname(__DIR__, 2);
    $navigation = file_get_contents($root.'/resources/views/components/app-nav.blade.php');
    $styles = file_get_contents($root.'/resources/css/app.css');
    $script = file_get_contents($root.'/resources/js/app.js');

    expect($navigation)->not->toBeFalse()
        ->and($styles)->not->toBeFalse()
        ->and($script)->not->toBeFalse()
        ->and($navigation)->toContain('app-sidebar-nav-link-active')
        ->toContain('aria-current="page"')
        ->and($styles)->toContain('background-color: var(--color-sidebar-active)')
        ->toContain('box-shadow: inset 3px 0 0 #ffffff')
        ->toContain('position: fixed;')
        ->toContain('display: block;')
        ->toContain('inset: 0 0 0 auto;')
        ->toContain('transform: translateX(100%)')
        ->toContain('left: 50%')
        ->toContain('translate: -50% 0')
        ->toContain('pointer-events: none;')
        ->and($script)->toContain('instruments-desk-mobile-nav-open')
        ->toContain('mobile-nav-scroll-locked')
        ->toContain('closeResponsiveNavigation');
});
