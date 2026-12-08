<?php

use App\Navigation\NavigationStateStore;

it('removes legacy instrument state while retaining a valid opaque token', function (): void {
    $token = str_repeat('a', 64);

    $response = $this->get('/instruments?search=Secret+Serial&locationId=12&statusFilter=active&page=9&nav_state='.$token);

    $response->assertRedirect(route('instruments.index', ['nav_state' => $token]));
    expect($response->headers->get('Location'))->not->toContain('Secret')
        ->not->toContain('locationId')
        ->not->toContain('statusFilter')
        ->not->toContain('page=');
});

it('preserves instrument detail pagination while dropping legacy return pagination', function (): void {
    $response = $this->get('/instruments/3/types/31?page=2&return_page=99&return_search=legacy');

    $response->assertRedirect(route('instruments.types.show', [
        'instrument' => 3,
        'instrumentType' => 31,
        'page' => 2,
    ]));

    expect($response->headers->get('Location'))->not->toContain('return_page')
        ->not->toContain('legacy');
});

it('removes legacy calibration state while retaining independent opaque tab tokens', function (): void {
    $reportToken = str_repeat('b', 64);
    $historyToken = str_repeat('c', 64);
    $worklistToken = str_repeat('d', 64);

    $response = $this->get('/calibrations?tab=history&report_search=Secret+Serial&report_year=2025&reportPage=4&report_state='.$reportToken.'&history_state='.$historyToken.'&worklist_state='.$worklistToken);

    $response->assertRedirect(route('calibrations.index', [
        'tab' => 'history',
        'report_state' => $reportToken,
        'history_state' => $historyToken,
        'worklist_state' => $worklistToken,
    ]));

    expect($response->headers->get('Location'))->not->toContain('Secret')
        ->not->toContain('report_year')
        ->not->toContain('reportPage');
});

it('drops malformed arrays and invalid tokens without reflecting their contents', function (): void {
    $response = $this->get('/calibrations?tab[]=reports&nav_state[]=secret&report_state=not-a-token&search[]=Confidential');

    $response->assertRedirect(route('calibrations.index'));
    expect($response->headers->get('Location'))->not->toContain('secret')
        ->not->toContain('Confidential')
        ->not->toContain('tab=');
});

it('keeps only allow-listed return context and rejects arbitrary destinations', function (): void {
    $token = str_repeat('e', 64);

    $response = $this->get(route('calibrations.show', [
        'calibration' => 1,
        'nav_state' => $token,
        'return_tab' => 'reports',
        'return_url' => 'https://evil.example.test',
        'return_search' => 'Secret Serial',
    ]));

    $response->assertRedirect(route('calibrations.show', [
        'calibration' => 1,
        'nav_state' => $token,
        'return_tab' => 'reports',
    ]));

    expect($response->headers->get('Location'))->not->toContain('evil.example.test')
        ->not->toContain('Secret');
});

it('preserves legitimate calibration detail tab and transition parameters', function (): void {
    $response = $this->get(route('calibrations.show', [
        'calibration' => 1,
        'tab' => 'certificate',
        'completion_transition' => '1',
        'return_search' => 'legacy value',
    ]));

    $response->assertRedirect(route('calibrations.show', [
        'calibration' => 1,
        'tab' => 'certificate',
        'completion_transition' => '1',
    ]));
});

it('sanitizes legacy report-detail return state without changing route identifiers', function (): void {
    $token = str_repeat('f', 64);

    $response = $this->get(route('calibrations.report-detail', [
        'instrument' => 3,
        'instrumentType' => 31,
        'year' => 2026,
        'nav_state' => $token,
        'return_tab' => 'reports',
        'return_search' => 'legacy value',
    ]));

    $response->assertRedirect(route('calibrations.report-detail', [
        'instrument' => 3,
        'instrumentType' => 31,
        'year' => 2026,
        'nav_state' => $token,
        'return_tab' => 'reports',
    ]));

    expect($response->headers->get('Location'))->not->toContain('legacy');
});

it('sanitizes Start Calibration detail return state without changing route identifiers', function (): void {
    $token = str_repeat('1', 64);

    $response = $this->get(route('instruments.types.calibrations.start', [
        'instrument' => 3,
        'instrumentType' => 31,
        'nav_state' => $token,
        'worklist_search' => 'legacy value',
        'return_page' => 4,
    ]));

    $response->assertRedirect(route('instruments.types.calibrations.start', [
        'instrument' => 3,
        'instrumentType' => 31,
        'nav_state' => $token,
    ]));

    expect($response->headers->get('Location'))->not->toContain('legacy')
        ->not->toContain('return_page');
});

it('does not sanitize selector-local search state because it is not URL-backed', function (): void {
    $source = file_get_contents(resource_path('views/pages/calibrations/⚡show.blade.php'));

    expect($source)->toContain('public string $standardSearch = \'\';')
        ->toContain('public string $activitySearch = \'\';')
        ->and(NavigationStateStore::CONTEXT_REPORTS)->toBe('calibration_reports');
});
