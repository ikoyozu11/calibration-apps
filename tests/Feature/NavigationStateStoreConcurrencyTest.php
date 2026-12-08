<?php

use App\Models\User;
use App\Navigation\NavigationStateStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->navigationConcurrencyRoot = sys_get_temp_dir()
        .DIRECTORY_SEPARATOR.'instrumentsdesk-navigation-concurrency-'.bin2hex(random_bytes(8));

    config([
        'navigation_state.state_path' => $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'contexts',
        'navigation_state.lock_path' => $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'locks',
    ]);
});

afterEach(function (): void {
    File::deleteDirectory($this->navigationConcurrencyRoot);
});

it('preserves concurrent context creation from separate workers', function (): void {
    $sessionId = 'concurrent-create-session';
    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'create',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => ['search' => 'Gauge Alpha'],
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'create',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => ['search' => 'Gauge Beta'],
        ],
    ]);

    expect($results[0]['exit'])->toBe(0, $results[0]['stderr'])
        ->and($results[1]['exit'])->toBe(0)
        ->and($results[0]['result'])->toMatch('/\A[a-f0-9]{64}\z/D')
        ->and($results[1]['result'])->toMatch('/\A[a-f0-9]{64}\z/D');

    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);
    $statePath = navigationConcurrencyStatePath($this->navigationConcurrencyRoot, $sessionId);
    $contexts = json_decode(
        File::get($statePath),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    expect(count($contexts))->toBe(2)
        ->and($store->resolve($results[0]['result'], NavigationStateStore::CONTEXT_INSTRUMENTS))->not->toBeNull()
        ->and($store->resolve($results[1]['result'], NavigationStateStore::CONTEXT_INSTRUMENTS))->not->toBeNull();
});

it('serializes concurrent updates and rejects one stale expected version', function (): void {
    $sessionId = 'concurrent-update-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Original']);

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'update',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
            'expected_version' => 1,
            'state' => ['search' => 'Update Alpha'],
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'update',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
            'expected_version' => 1,
            'state' => ['search' => 'Update Beta'],
        ],
    ]);

    expect(array_map(fn (array $result): mixed => $result['result'], $results))
        ->toEqualCanonicalizing([true, false]);

    $resolved = $store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS);

    expect($resolved['version'])->toBe(2)
        ->and(['Update Alpha', 'Update Beta'])->toContain($resolved['state']['search']);
});

it('creates independent forked contexts concurrently', function (): void {
    $sessionId = 'concurrent-fork-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Source']);

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'fork',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'fork',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
        ],
    ]);

    expect($results[0]['result'])->toMatch('/\A[a-f0-9]{64}\z/D')
        ->and($results[1]['result'])->toMatch('/\A[a-f0-9]{64}\z/D')
        ->and($results[0]['result'])->not->toBe($results[1]['result'])
        ->and($store->resolve($results[0]['result'], NavigationStateStore::CONTEXT_INSTRUMENTS))->not->toBeNull()
        ->and($store->resolve($results[1]['result'], NavigationStateStore::CONTEXT_INSTRUMENTS))->not->toBeNull();
});

it('enforces the twenty-context limit during concurrent creation', function (): void {
    $sessionId = 'concurrent-eviction-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);

    foreach (range(1, 19) as $index) {
        $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => "Existing {$index}"]);
    }

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'create',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => ['search' => 'Concurrent Alpha'],
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'create',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => ['search' => 'Concurrent Beta'],
        ],
    ]);

    expect($results[0]['exit'])->toBe(0)
        ->and($results[1]['exit'])->toBe(0);

    $contexts = json_decode(
        File::get(navigationConcurrencyStatePath($this->navigationConcurrencyRoot, $sessionId)),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    expect(count($contexts))->toBe(20);
});

it('keeps concurrent revoke and update results consistent', function (): void {
    $sessionId = 'concurrent-revoke-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);
    $token = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Original']);

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'update',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
            'expected_version' => 1,
            'state' => ['search' => 'Updated'],
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'revoke',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
        ],
    ]);

    expect($results[0]['exit'])->toBe(0)
        ->and($results[1]['exit'])->toBe(0);

    $resolved = $store->resolve($token, NavigationStateStore::CONTEXT_INSTRUMENTS);

    expect($resolved === null || $resolved['state']['search'] === 'Updated')->toBeTrue();
});

it('rejects tokens across users and sessions in separate workers', function (): void {
    $sessionId = 'cross-binding-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $token = app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => 'Bound'],
    );

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 2,
            'operation' => 'resolve',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
        ],
        [
            'session_id' => 'different-login-session',
            'user_id' => 1,
            'operation' => 'resolve',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'argument' => $token,
        ],
    ]);

    expect($results[0]['exit'])->toBe(0)
        ->and($results[1]['exit'])->toBe(0)
        ->and($results[0]['result'])->toBeNull()
        ->and($results[1]['result'])->toBeNull();
});

it('remains independent from unrelated session persistence', function (): void {
    $sessionId = 'unrelated-session-write';
    $sessionFile = $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'unrelated-session';

    $results = navigationConcurrencyRunWorkers($this->navigationConcurrencyRoot, [
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'create',
            'context' => NavigationStateStore::CONTEXT_INSTRUMENTS,
            'state' => ['search' => 'Independent State'],
        ],
        [
            'session_id' => $sessionId,
            'user_id' => 1,
            'operation' => 'session-write',
            'argument' => $sessionFile,
        ],
    ]);

    expect($results[0]['exit'])->toBe(0)
        ->and($results[1]['exit'])->toBe(0)
        ->and(File::isFile($sessionFile))->toBeTrue();

    navigationConcurrencyAuthenticate(1, $sessionId);
    expect(app(NavigationStateStore::class)->resolve(
        $results[0]['result'],
        NavigationStateStore::CONTEXT_INSTRUMENTS,
    ))->not->toBeNull();
});

it('physically removes expired state files', function (): void {
    $sessionId = 'physical-cleanup-session';
    navigationConcurrencyAuthenticate(1, $sessionId);
    $store = app(NavigationStateStore::class);
    $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, ['search' => 'Expired']);
    $path = navigationConcurrencyStatePath($this->navigationConcurrencyRoot, $sessionId);
    $contexts = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);

    foreach ($contexts as &$context) {
        $context['expires_at'] = now()->subMinute()->timestamp;
    }
    unset($context);
    File::put($path, json_encode($contexts, JSON_THROW_ON_ERROR));

    expect($store->pruneExpiredStorage())->toBe(1)
        ->and(File::exists($path))->toBeFalse();
});

it('releases the lock after validation and persistence failures', function (): void {
    navigationConcurrencyAuthenticate(1, 'failure-release-session');
    $store = app(NavigationStateStore::class);
    $badPath = $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'not-a-directory';
    File::makeDirectory($this->navigationConcurrencyRoot, 0700, true);
    File::put($badPath, 'file');
    config(['navigation_state.state_path' => $badPath.DIRECTORY_SEPARATOR.'contexts']);

    expect(fn (): string => $store->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => 'Should fail'],
    ))->toThrow(RuntimeException::class);

    config([
        'navigation_state.state_path' => $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'contexts',
        'navigation_state.lock_path' => $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'locks',
    ]);

    expect($store->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => 'Should succeed'],
    ))->toMatch('/\A[a-f0-9]{64}\z/D');
});

it('times out on a held lock and recovers after release', function (): void {
    $sessionId = 'lock-timeout-session';
    $barrierPath = $this->navigationConcurrencyRoot.DIRECTORY_SEPARATOR.'lock-barrier';
    File::makeDirectory($barrierPath, 0700, true);

    $holder = navigationConcurrencyStartWorker(navigationConcurrencyWorkerArguments(
        $this->navigationConcurrencyRoot,
        $sessionId,
        1,
        'hold-lock',
        barrierPath: $barrierPath,
        workerId: 'holder',
    ));

    $deadline = microtime(true) + 10;
    while (! File::exists($barrierPath.DIRECTORY_SEPARATOR.'holder.locked')) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Lock holder did not acquire the test lock.');
        }

        usleep(10_000);
    }

    $contender = navigationConcurrencyStartWorker(navigationConcurrencyWorkerArguments(
        $this->navigationConcurrencyRoot,
        $sessionId,
        1,
        'create',
        context: NavigationStateStore::CONTEXT_INSTRUMENTS,
        state: ['search' => 'Blocked'],
    ));
    $contenderResult = navigationConcurrencyFinishWorker($contender);

    File::put($barrierPath.DIRECTORY_SEPARATOR.'release-lock', 'release');
    $holderResult = navigationConcurrencyFinishWorker($holder);

    expect($contenderResult['exit'])->not->toBe(0)
        ->and($contenderResult['stderr'])->toContain('timed out')
        ->and($holderResult['exit'])->toBe(0);

    navigationConcurrencyAuthenticate(1, $sessionId);
    expect(app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => 'After release'],
    ))->toMatch('/\A[a-f0-9]{64}\z/D');
});

it('does not expose search values in state or lock filenames', function (): void {
    $sessionId = 'filename-isolation-session';
    $search = 'Secret Serial 42';
    navigationConcurrencyAuthenticate(1, $sessionId);
    app(NavigationStateStore::class)->create(
        NavigationStateStore::CONTEXT_INSTRUMENTS,
        ['search' => $search],
    );

    $filenames = array_merge(
        array_map(fn (SplFileInfo $file): string => $file->getFilename(), File::allFiles($this->navigationConcurrencyRoot)),
        array_map(fn (SplFileInfo $file): string => $file->getFilename(), File::allFiles($this->navigationConcurrencyRoot)),
    );

    expect(implode('|', $filenames))->not->toContain($search);
});

/**
 * @param  array<int, array<string, mixed>>  $specifications
 * @return array<int, array{exit: int, result: mixed, stderr: string}>
 */
function navigationConcurrencyRunWorkers(string $root, array $specifications): array
{
    $barrierPath = $root.DIRECTORY_SEPARATOR.'barrier-'.bin2hex(random_bytes(6));
    File::makeDirectory($barrierPath, 0700, true);
    $workers = [];
    $results = [];
    $completed = false;

    try {
        foreach (array_values($specifications) as $index => $specification) {
            $workers[] = navigationConcurrencyStartWorker(
                navigationConcurrencyWorkerArguments(
                    $root,
                    (string) ($specification['session_id'] ?? 'test-session'),
                    (int) ($specification['user_id'] ?? 1),
                    (string) $specification['operation'],
                    (string) ($specification['context'] ?? ''),
                    (string) ($specification['argument'] ?? ''),
                    (int) ($specification['expected_version'] ?? 0),
                    (array) ($specification['state'] ?? []),
                    $barrierPath,
                    'worker-'.$index,
                ),
            );
        }

        $deadline = microtime(true) + 15;
        foreach (array_keys($workers) as $index) {
            $readyPath = $barrierPath.DIRECTORY_SEPARATOR.'worker-'.$index.'.ready';

            while (! File::exists($readyPath)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Worker barrier did not become ready.');
                }

                usleep(10_000);
            }
        }

        File::put($barrierPath.DIRECTORY_SEPARATOR.'release', 'release');

        foreach ($workers as $worker) {
            $results[] = navigationConcurrencyFinishWorker($worker);
        }
        $completed = true;
    } finally {
        if (! File::exists($barrierPath.DIRECTORY_SEPARATOR.'release')) {
            File::put($barrierPath.DIRECTORY_SEPARATOR.'release', 'release');
        }

        if (! $completed) {
            foreach ($workers as $worker) {
                navigationConcurrencyFinishWorker($worker);
            }
        }

        File::deleteDirectory($barrierPath);
    }

    return $results;
}

/**
 * @return array<int, string>
 */
function navigationConcurrencyWorkerArguments(
    string $root,
    string $sessionId,
    int $userId,
    string $operation,
    string $context = '',
    string $argument = '',
    int $expectedVersion = 0,
    array $state = [],
    string $barrierPath = '',
    string $workerId = '',
): array {
    $emptyArgument = static fn (string $value): string => $value === '' ? '__EMPTY__' : $value;

    return [
        $emptyArgument($root.DIRECTORY_SEPARATOR.'contexts'),
        $emptyArgument($root.DIRECTORY_SEPARATOR.'locks'),
        $emptyArgument($sessionId),
        (string) $userId,
        $emptyArgument($operation),
        $emptyArgument($context),
        $emptyArgument($argument),
        (string) $expectedVersion,
        base64_encode(json_encode($state, JSON_THROW_ON_ERROR)),
        $emptyArgument($barrierPath),
        $emptyArgument($workerId),
    ];
}

/**
 * @param  array<int, string>  $arguments
 * @return array{process: resource, stdout: resource, stderr: resource}
 */
function navigationConcurrencyStartWorker(array $arguments): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $environment = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'DB_URL' => '',
        'DATABASE_URL' => '',
        'DEPLOYMENT_DB_ENABLED' => 'false',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'PATH' => (string) getenv('PATH'),
        'SystemRoot' => (string) getenv('SystemRoot'),
        'TEMP' => (string) getenv('TEMP'),
        'TMP' => (string) getenv('TMP'),
    ];
    $command = array_merge([
        PHP_BINARY,
        base_path('tests/Support/NavigationStateStoreWorker.php'),
    ], $arguments);
    $process = proc_open($command, $descriptors, $pipes, base_path(), $environment);

    if (! is_resource($process)) {
        throw new RuntimeException('Navigation worker could not be started.');
    }

    fclose($pipes[0]);

    return [
        'process' => $process,
        'stdout' => $pipes[1],
        'stderr' => $pipes[2],
    ];
}

/**
 * @param  array{process: resource, stdout: resource, stderr: resource}  $worker
 * @return array{exit: int, result: mixed, stderr: string}
 */
function navigationConcurrencyFinishWorker(array $worker): array
{
    $stdout = stream_get_contents($worker['stdout']);
    $stderr = stream_get_contents($worker['stderr']);
    fclose($worker['stdout']);
    fclose($worker['stderr']);
    $exit = proc_close($worker['process']);
    $payload = json_decode(trim($stdout), true);

    return [
        'exit' => $exit,
        'result' => is_array($payload) ? ($payload['result'] ?? null) : null,
        'stderr' => (string) $stderr,
    ];
}

function navigationConcurrencyAuthenticate(int $userId, string $sessionId): void
{
    $user = new User;
    $user->forceFill(['id' => $userId]);
    Auth::guard('web')->setUser($user);
    session()->setId(navigationConcurrencySessionId($sessionId));
}

function navigationConcurrencyStatePath(string $root, string $sessionId): string
{
    return $root.DIRECTORY_SEPARATOR.'contexts'.DIRECTORY_SEPARATOR.hash(
        'sha256',
        navigationConcurrencySessionId($sessionId),
    ).'.json';
}

function navigationConcurrencySessionId(string $sessionId): string
{
    return preg_match('/\A[a-zA-Z0-9]{40}\z/D', $sessionId) === 1 ? $sessionId : sha1($sessionId);
}
