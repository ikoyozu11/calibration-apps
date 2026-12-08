<?php

use App\Authorization\ApplicationRoleName;
use App\Authorization\AssignApplicationRole;
use App\Models\User;
use App\Navigation\NavigationStateStore;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->navigationStateTestRoot = sys_get_temp_dir()
        .DIRECTORY_SEPARATOR.'instrumentsdesk-navigation-'.bin2hex(random_bytes(8));

    config([
        'navigation_state.state_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'contexts',
        'navigation_state.lock_path' => $this->navigationStateTestRoot.DIRECTORY_SEPARATOR.'locks',
    ]);
});

afterEach(function (): void {
    File::deleteDirectory($this->navigationStateTestRoot);
});

function instrumentNavigationState(): array
{
    return [
        'search' => 'Gauge serial',
        'location' => '12',
        'status' => 'active',
        'per_page' => 25,
        'page' => 2,
    ];
}

it('creates opaque contexts and resolves validated state', function (): void {
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());

    expect($token)->toMatch('/\A[a-f0-9]{64}\z/D');
    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))
        ->toMatchArray([
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => instrumentNavigationState(),
            'version' => 1,
        ]);
});

it('validates each supported context contract', function (): void {
    $store = app(NavigationStateStore::class);

    $contexts = [
        NavigationStateStore::CONTEXT_REPORTS => [
            'tab' => 'reports',
            'year' => 2026,
            'location' => 'Filling Hall',
            'search' => 'Serial-01',
            'per_page' => 10,
            'page' => 1,
        ],
        NavigationStateStore::CONTEXT_HISTORY => [
            'tab' => 'history',
            'year' => 2026,
            'status' => 'completed',
            'instrument_id' => 4,
            'instrument_type_id' => 8,
            'search' => 'Frozen identity',
            'per_page' => 50,
            'page' => 3,
        ],
        NavigationStateStore::CONTEXT_WORKLIST => [
            'tab' => 'start',
            'year' => 2026,
            'location' => 'Laboratory',
            'search' => 'Pressure',
            'per_page' => 25,
            'page' => 2,
        ],
    ];

    foreach ($contexts as $context => $state) {
        $token = $store->create($context, $state);

        expect($store->resolve($token, $context)['state'])->toMatchArray($state);
    }
});

it('updates with optimistic version checking and keeps forked contexts independent', function (): void {
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());
    $snapshot = $store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS);
    $fork = $store->fork($token, NavigationStateStore::CONTEXT_INSTRUMENTS);

    expect($fork)->toBeString()->not->toBe($token);
    expect($store->update($token, NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Original'], $snapshot['version']))->toBeTrue();
    expect($store->update($token, NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Stale'], $snapshot['version']))->toBeFalse();
    expect($store->update($fork, NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Fork'], 1))->toBeTrue();
    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS)['state']['search'])->toBe('Original');
    expect($store->resolve($fork, NavigationStateStore::CONTEXT_INSTRUMENTS)['state']['search'])->toBe('Fork');
});

it('rejects malformed, unknown, expired, and cross-context tokens', function (): void {
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());

    expect($store->resolve('not-a-token', NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
    expect($store->resolve(str_repeat('a', 64), NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
    expect($store->resolve($token, NavigationStateStore::CONTEXT_REPORTS))->toBeNull();

    $this->travel(121)->minutes();

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
});

it('honors the shorter session lifetime and explicit revocation or invalidation', function (): void {
    config(['session.lifetime' => 1]);
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());

    expect($store->revoke($token))->toBeNull();
    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();

    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());
    session()->invalidate();

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();

    actingAsRole(ApplicationRoleName::Administrator);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());
    $this->travel(61)->seconds();

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
});

it('binds contexts to both the authenticated user and session', function (): void {
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());
    $secondUser = User::factory()->create();

    app(AssignApplicationRole::class)->assign((int) $secondUser->id, ApplicationRoleName::Administrator);
    $this->actingAs($secondUser);

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();

    actingAsRole(ApplicationRoleName::Administrator);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, instrumentNavigationState());
    session()->regenerate();

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
});

it('removes expired contexts and evicts the oldest context at the limit', function (): void {
    $store = app(NavigationStateStore::class);
    $tokens = [];

    foreach (range(1, 21) as $index) {
        $tokens[] = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
            'search' => "Gauge {$index}",
        ]);
        $this->travel(1)->seconds();
    }

    expect($store->resolve($tokens[0], NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
    expect($store->resolve($tokens[20], NavigationStateStore::CONTEXT_INSTRUMENTS))->not->toBeNull();

    $this->travel(121)->minutes();

    expect($store->pruneExpired())->toBeGreaterThanOrEqual(1);
    expect($store->resolve($tokens[20], NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull();
});

it('rejects invalid state without truncating search values', function (): void {
    $store = app(NavigationStateStore::class);

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'search' => str_repeat('x', 101),
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'page' => 0,
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'unexpected' => 'value',
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_REPORTS, [
        'tab' => 'history',
    ]))->toThrow(InvalidArgumentException::class);
});

it('recovers from corrupted private state without exposing its contents', function (): void {
    $store = app(NavigationStateStore::class);
    $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Confidential Serial']);

    $statePath = config('navigation_state.state_path').DIRECTORY_SEPARATOR.hash('sha256', session()->getId()).'.json';
    File::put($statePath, '{"corrupted":');

    expect($store->resolve(str_repeat('a', 64), NavigationStateStore::CONTEXT_INSTRUMENTS))->toBeNull()
        ->and(File::exists($statePath))->toBeFalse()
        ->and($store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Recovered']))
        ->toMatch('/\A[a-f0-9]{64}\z/D');
});

it('preserves the instruments numeric location ID contract and default', function (): void {
    $store = app(NavigationStateStore::class);

    $defaultToken = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'location' => '',
    ]);

    expect($store->resolve($defaultToken, NavigationStateStore::CONTEXT_INSTRUMENTS)['state']['location'])
        ->toBe('');

    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'location' => 12,
    ]);

    expect($store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS)['state']['location'])
        ->toBe('12');

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'location' => 'Laboratory',
    ]))->toThrow(InvalidArgumentException::class);

    expect(fn (): string => $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, [
        'location' => 0,
    ]))->toThrow(InvalidArgumentException::class);
});
