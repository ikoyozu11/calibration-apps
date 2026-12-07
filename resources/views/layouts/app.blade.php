@php
    $routeName = request()->route()?->getName();
    $applicationName = trim((string) config('app.name', ''));

    if ($applicationName === '' || strcasecmp($applicationName, 'Laravel') === 0) {
        $applicationName = 'Instruments Desk';
    }
    $routeCalibration = request()->route('calibration');
    $calibrationPageTitle = request()->attributes->get('calibration_page_title', $calibrationPageTitle ?? null);
    $isInProgressCalibrationRoute = ($calibrationPageTitle === 'Record Calibration')
        || ($routeCalibration instanceof \App\Models\Calibration
            && (string) $routeCalibration->session_status === \App\Models\Calibration::STATUS_IN_PROGRESS);
    $calibrationTab = request()->query('tab', 'reports');

    if (! in_array($calibrationTab, ['reports', 'start', 'history'], true)) {
        $calibrationTab = 'reports';
    }

    if ($calibrationTab === 'history' && ! app(\Illuminate\Contracts\Auth\Access\Gate::class)->allows(\App\Authorization\ApplicationCapability::SessionHistoryView->value)) {
        $calibrationTab = 'reports';
    }

    if ($calibrationTab === 'start' && ! app(\Illuminate\Contracts\Auth\Access\Gate::class)->allows(\App\Authorization\ApplicationCapability::SessionStart->value)) {
        $calibrationTab = 'reports';
    }

    $calibrationTabLabels = [
        'reports' => 'Reports',
        'start' => 'Start Calibration',
        'history' => 'Session History',
    ];

    $breadcrumbs = match (true) {
        $routeName === 'home' => [['label' => 'Home', 'href' => null]],
        in_array($routeName, ['instruments.index', 'standards.index', 'activities.index'], true) => [['label' => 'Management', 'href' => null]],
        in_array($routeName, ['instruments.show', 'instruments.types.show', 'instruments.types.test-components', 'instruments.types.standards'], true) => [
            ['label' => 'Management', 'href' => route('instruments.index')],
            ['label' => $routeName === 'instruments.types.show' || $routeName === 'instruments.show' ? 'Instrument Detail' : ($routeName === 'instruments.types.test-components' ? 'Test Components' : 'Instrument Standards'), 'href' => null],
        ],
        $routeName === 'instruments.types.calibrations.start' => [
            ['label' => 'Calibrations', 'href' => route('calibrations.index', ['tab' => 'start'])],
            ['label' => 'Start Calibration', 'href' => null],
        ],
        $routeName === 'calibrations.index' => [
            ['label' => 'Calibrations', 'href' => route('calibrations.index')],
            ['label' => $calibrationTabLabels[$calibrationTab], 'href' => null],
        ],
        in_array($routeName, ['calibrations.show', 'calibrations.report-detail'], true) => [
            ['label' => 'Calibrations', 'href' => route('calibrations.index')],
            ['label' => $isInProgressCalibrationRoute ? 'Record Calibration' : 'Calibration Detail', 'href' => null],
        ],
        $routeName === 'standards.index' => [['label' => 'Standards', 'href' => null]],
        $routeName === 'activities.index' => [['label' => 'Activities', 'href' => null]],
        $routeName === 'users.index' => [['label' => 'User Management', 'href' => null]],
        $routeName === 'profile.show' => [['label' => 'Profile', 'href' => null]],
        $routeName === 'certificates.show' => [
            ['label' => 'Calibrations', 'href' => route('calibrations.index')],
            ['label' => 'Certificate', 'href' => null],
        ],
        default => [['label' => 'Home', 'href' => null]],
    };

    $pageTitle = match (true) {
        $routeName === 'home' => 'Home',
        in_array($routeName, ['instruments.index', 'standards.index', 'activities.index'], true) => 'Management',
        in_array($routeName, ['instruments.show', 'instruments.types.show'], true) => 'Instrument Detail',
        $routeName === 'instruments.types.test-components' => 'Manage Test Components',
        $routeName === 'instruments.types.standards' => 'Manage Standards',
        $routeName === 'instruments.types.calibrations.start' => 'Start Calibration',
        in_array($routeName, ['calibrations.index', 'calibration-reports.index'], true) => 'Calibrations',
        in_array($routeName, ['calibrations.show', 'calibrations.report-detail'], true) => 'Calibration Detail',
        $routeName === 'users.index' => 'User Management',
        $routeName === 'profile.show' => 'My Profile',
        $routeName === 'certificates.show' => 'Certificate',
        default => 'Instruments Desk',
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $pageTitle }} | {{ $applicationName }}</title>

        <link rel="icon" href="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}?v=2" type="image/svg+xml">
        <meta name="theme-color" content="#142e4c">

        <script>
            (() => {
                try {
                    if (localStorage.getItem('instrumentsDesk.sidebarCollapsed') === 'true') {
                        document.documentElement.dataset.sidebarCollapsed = 'true';
                    }
                } catch {
                    // Storage may be unavailable; the expanded shell remains the safe fallback.
                }

                const completionTransition = @js(request()->routeIs('calibrations.show') && request()->query('completion_transition') === '1');
                const shouldResetScroll = @js(request()->routeIs('home') || request()->routeIs('instruments.index') || request()->routeIs('calibrations.index')) || completionTransition;

                if (completionTransition) {
                    document.documentElement.dataset.completionTransition = 'true';
                }

                if ('scrollRestoration' in history) {
                    history.scrollRestoration = shouldResetScroll ? 'manual' : 'auto';
                }

                if (! shouldResetScroll) {
                    return;
                }

                const resetPageScroll = () => {
                    document.scrollingElement?.scrollTo({
                        top: 0,
                        left: 0,
                        behavior: 'auto',
                    });
                };

                resetPageScroll();

                if (completionTransition) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('completion_transition');
                    window.history.replaceState(window.history.state, '', url.toString());
                }
            })();
        </script>

        @if (request()->routeIs('home') || request()->routeIs('profile.show') || request()->routeIs('instruments.index') || request()->routeIs('standards.index') || request()->routeIs('activities.index') || request()->routeIs('instruments.show') || request()->routeIs('instruments.types.show') || request()->routeIs('instruments.types.test-components') || request()->routeIs('instruments.types.calibrations.start') || request()->routeIs('users.index') || request()->routeIs('calibrations.index') || request()->routeIs('calibrations.show') || session('animate_shell_entrance'))
            <script>
                (() => {
                    const root = document.documentElement;

                    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true) {
                        return;
                    }

                    @if (request()->routeIs('home'))
                        root.classList.add('dashboard-animation-pending');
                    @endif

                    @if (request()->routeIs('instruments.index') || request()->routeIs('standards.index') || request()->routeIs('activities.index'))
                        const managementPaths = ['/instruments', '/standards', '/activities'];
                        const currentPath = window.location.pathname.replace(/\/+$/, '') || '/';
                        const referrerPath = (() => {
                            try {
                                return new URL(document.referrer).pathname.replace(/\/+$/, '') || '/';
                            } catch {
                                return '';
                            }
                        })();
                        const navigationType = window.performance?.getEntriesByType?.('navigation')?.[0]?.type;
                        const enteredFromManagement = managementPaths.includes(referrerPath);
                        let enteredViaManagementSidebar = false;

                        try {
                            const rawIntent = sessionStorage.getItem('instrumentsDesk.managementSidebarIntent');

                            if (rawIntent) {
                                sessionStorage.removeItem('instrumentsDesk.managementSidebarIntent');
                                const intent = JSON.parse(rawIntent);
                                enteredViaManagementSidebar = intent?.path === currentPath
                                    && Number.isFinite(intent.timestamp)
                                    && Date.now() - intent.timestamp < 5000;
                            }
                        } catch {
                            enteredViaManagementSidebar = false;
                        }

                        const shouldAnimateManagementEntrance = currentPath !== ''
                            && (enteredViaManagementSidebar || !enteredFromManagement || navigationType === 'reload');

                        if (shouldAnimateManagementEntrance) {
                            root.classList.add('management-entrance-pending');
                        }
                    @endif

                    @if (request()->routeIs('users.index'))
                        root.classList.add('users-animation-pending');
                    @endif

                    @if (request()->routeIs('profile.show'))
                        root.classList.add('profile-animation-pending');
                    @endif

                    @if (request()->routeIs('calibrations.index'))
                        root.classList.add('calibrations-animation-pending');
                    @endif

                    @if (request()->routeIs('calibrations.show'))
                        root.classList.add('calibration-detail-animation-pending');
                    @endif

                    @if (request()->routeIs('instruments.show') || request()->routeIs('instruments.types.show'))
                        root.classList.add('instrument-detail-animation-pending');
                    @endif

                    @if (request()->routeIs('instruments.types.test-components'))
                        root.classList.add('test-components-animation-pending');
                    @endif

                    @if (request()->routeIs('instruments.types.calibrations.start'))
                        root.classList.add('start-calibration-animation-pending');
                    @endif

                    @if (session('animate_shell_entrance'))
                        root.classList.add('shell-animation-pending');
                    @endif

                    const revealAnimations = () => root.classList.remove(
                        'dashboard-animation-pending',
                        'management-entrance-pending',
                        'users-animation-pending',
                        'profile-animation-pending',
                        'calibrations-animation-pending',
                        'calibration-detail-animation-pending',
                        'instrument-detail-animation-pending',
                        'test-components-animation-pending',
                        'start-calibration-animation-pending',
                        'shell-animation-pending',
                    );

                    window.addEventListener('error', revealAnimations, { once: true });
                    window.addEventListener('unhandledrejection', revealAnimations, { once: true });
                })();
            </script>
        @endif

        @fonts
        @vite('resources/css/app.css')
        @vite('resources/js/app.js')
        @livewireStyles
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">
            Skip to content
        </a>

        <div data-app-shell class="min-h-screen">
            <aside id="application-sidebar" data-dashboard-sidebar data-app-sidebar class="app-sidebar fixed inset-y-0 left-0 z-30 hidden w-64 flex-col gap-8 overflow-y-auto px-4 py-6 shadow-[8px_0_28px_-18px_rgb(20_46_76/0.7)] lg:flex">
                <div class="app-sidebar-brand flex flex-col gap-3 px-1">
                    <div class="flex items-center justify-center">
                        <img
                            src="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}"
                            alt="Instruments Desk"
                            class="app-sidebar-brand-mark object-contain"
                        >
                    </div>
                    <div data-sidebar-wordmark class="px-1">
                        <p class="text-[11px] font-medium uppercase tracking-[0.22em] text-brand-soft">Instruments</p>
                        <p class="mt-1 text-xl font-semibold leading-none tracking-tight">Desk</p>
                    </div>
                </div>
                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <x-app-nav />
                    </div>
                </div>
            </aside>

            <div class="app-shell-main min-w-0 lg:pl-64">
                <header data-global-header class="sticky top-0 z-20 hidden min-h-16 items-center justify-between gap-4 border-b border-line/80 bg-white/95 px-6 py-3 shadow-[0_8px_24px_-24px_rgb(22_49_114/0.7)] backdrop-blur lg:flex xl:px-10">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <button type="button" data-sidebar-toggle class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-transparent text-muted transition-colors duration-200 hover:bg-brand-soft/40 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" aria-controls="application-sidebar" aria-expanded="true" aria-pressed="false" aria-label="Collapse sidebar" title="Collapse sidebar">
                            <svg data-sidebar-toggle-icon class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect width="7" height="18" x="3" y="3" rx="1" />
                                <path data-sidebar-toggle-close d="m16 15-3-3 3-3" />
                                <path data-sidebar-toggle-open class="hidden" d="m13 9 3 3-3 3" />
                            </svg>
                        </button>

                        <nav aria-label="Breadcrumb" class="min-w-0">
                            <ol class="flex min-w-0 items-center gap-2 text-sm">
                                @foreach ($breadcrumbs as $index => $breadcrumb)
                                    @if ($index > 0)
                                        <li class="text-muted/60" aria-hidden="true">/</li>
                                    @endif
                                    <li class="min-w-0 truncate">
                                        @if ($breadcrumb['href'] && $index < count($breadcrumbs) - 1)
                                            <a href="{{ $breadcrumb['href'] }}" class="font-medium text-muted transition-colors hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ $breadcrumb['label'] }}</a>
                                        @else
                                            <span data-breadcrumb-current class="font-semibold text-navy" aria-current="page">{{ $breadcrumb['label'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </nav>
                    </div>

                    <div class="flex shrink-0 items-center">
                        @if (config('calibration_notification_center.enabled', false))
                            <livewire:calibration-notification-center />
                        @endif
                        <x-user-profile-menu header />
                    </div>
                </header>

                <header class="mobile-nav bg-sidebar-bg text-white lg:hidden" data-mobile-nav data-mobile-header>
                    <div class="mobile-nav-bar flex h-16 min-h-0 items-center gap-3 px-3 sm:px-4">
                        <a href="{{ route('home') }}" class="flex min-w-0 flex-1 items-center gap-2 rounded-lg text-sm font-semibold leading-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" data-mobile-header-brand>
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center">
                                <img
                                    src="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}"
                                    alt="Instruments Desk"
                                    class="block h-8 w-8 object-contain"
                                >
                            </span>
                            <span class="shrink-0 whitespace-nowrap">
                                <span class="font-medium text-sidebar-muted">Instruments</span>
                                <span>Desk</span>
                            </span>
                            <span class="hidden min-w-0 truncate border-l border-sidebar-divider pl-3 text-xs font-medium text-sidebar-muted sm:inline" data-mobile-header-title>{{ $breadcrumbs[count($breadcrumbs) - 1]['label'] }}</span>
                        </a>

                        <div class="flex shrink-0 items-center gap-1 sm:gap-2" data-mobile-header-controls>
                            @if (config('calibration_notification_center.enabled', false))
                                <livewire:calibration-notification-center :compact="true" />
                            @endif
                            <x-user-profile-menu compact />
                            <button
                                type="button"
                                class="mobile-nav-toggle inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-white transition-colors duration-150 hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                aria-controls="mobile-primary-navigation"
                                aria-expanded="false"
                                aria-label="Open navigation"
                                title="Open navigation"
                                data-mobile-header-menu
                            >
                                <span class="mobile-nav-icon" aria-hidden="true">
                                    <span></span>
                                    <span></span>
                                    <span></span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <button type="button" class="mobile-nav-backdrop" data-mobile-nav-backdrop aria-label="Close navigation" tabindex="-1"></button>

                    <aside id="mobile-primary-navigation" class="mobile-nav-panel" aria-hidden="true" aria-label="Primary navigation">
                        <div class="mobile-nav-panel-inner flex min-h-full flex-col px-4 pt-[calc(1rem+env(safe-area-inset-top))] pb-[calc(1rem+env(safe-area-inset-bottom))]">
                            <div class="flex items-center justify-between gap-3 border-b border-sidebar-divider pb-4">
                                <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" data-mobile-drawer-brand>
                                    <img src="{{ asset('images/icon/instruments-desk-logo-icon.svg') }}" alt="Instruments Desk" class="h-9 w-9 shrink-0 object-contain">
                                    <span class="truncate text-sm font-semibold"><span class="text-sidebar-muted">Instruments</span> Desk</span>
                                </a>
                                <button type="button" class="inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-white transition-colors duration-150 hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" data-mobile-nav-close aria-label="Close navigation" title="Close navigation">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
                                </button>
                            </div>
                            <div class="min-h-0 flex-1 overflow-y-auto py-5">
                                <x-app-nav />
                            </div>
                        </div>
                    </aside>
                </header>

                <div id="main" class="min-w-0">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @livewireScripts

        @if (session('status'))
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    window.dispatchEvent(new CustomEvent('instruments-desk-flash-notification', {
                        detail: {
                            type: 'success',
                            message: @js(session('status')),
                        },
                    }));
                }, { once: true });
            </script>
        @endif
    </body>
</html>
