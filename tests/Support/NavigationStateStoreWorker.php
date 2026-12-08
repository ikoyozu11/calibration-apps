<?php

declare(strict_types=1);

use App\Models\User;
use App\Navigation\NavigationStateStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\LockableFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$statePath, $lockPath, $sessionId, $userId, $operation, $context, $argument, $expectedVersion, $stateJson, $barrierPath, $workerId] = array_pad(
    array_slice($argv, 1),
    11,
    '__EMPTY__',
);

$context = $context === '__EMPTY__' ? '' : $context;
$argument = $argument === '__EMPTY__' ? '' : $argument;
$expectedVersion = $expectedVersion === '__EMPTY__' ? '0' : $expectedVersion;
$stateJson = $stateJson === '__EMPTY__' ? '' : $stateJson;
$barrierPath = $barrierPath === '__EMPTY__' ? '' : $barrierPath;
$workerId = $workerId === '__EMPTY__' ? '' : $workerId;
$sessionId = preg_match('/\A[a-zA-Z0-9]{40}\z/D', $sessionId) === 1
    ? $sessionId
    : sha1($sessionId);

config([
    'navigation_state.state_path' => $statePath,
    'navigation_state.lock_path' => $lockPath,
]);

$session = $app->make('session.store');
$session->setId($sessionId);

$user = new User;
$user->forceFill(['id' => (int) $userId]);
Auth::guard('web')->setUser($user);

if ($operation !== 'hold-lock' && $barrierPath !== '' && $workerId !== '') {
    File::ensureDirectoryExists($barrierPath);
    File::put($barrierPath.DIRECTORY_SEPARATOR.$workerId.'.ready', 'ready');

    $releasePath = $barrierPath.DIRECTORY_SEPARATOR.'release';
    $deadline = microtime(true) + 15;

    while (! File::exists($releasePath)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Worker barrier timed out.');
        }

        usleep(10_000);
    }
}

try {
    if ($operation === 'hold-lock') {
        $sessionHash = hash('sha256', $sessionId);
        $lock = new LockableFile(
            rtrim($lockPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.substr($sessionHash, 0, 2).'.lock',
            'c+',
        );
        $lock->getExclusiveLock(true);

        File::put($barrierPath.DIRECTORY_SEPARATOR.$workerId.'.locked', 'locked');
        $releasePath = $barrierPath.DIRECTORY_SEPARATOR.'release-lock';
        $deadline = microtime(true) + 15;

        while (! File::exists($releasePath)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Lock holder barrier timed out.');
            }

            usleep(10_000);
        }

        $lock->releaseLock();
        $lock->close();
        echo json_encode(['result' => true], JSON_THROW_ON_ERROR);
        exit(0);
    }

    if ($operation === 'session-write') {
        File::ensureDirectoryExists(dirname($argument));
        File::put($argument, serialize(['unrelated' => bin2hex(random_bytes(8))]));
        echo json_encode(['result' => true], JSON_THROW_ON_ERROR);
        exit(0);
    }

    $store = $app->make(NavigationStateStore::class);

    $result = match ($operation) {
        'create' => $store->create(
            $context,
            json_decode(base64_decode($stateJson, true) ?: '{}', true, 512, JSON_THROW_ON_ERROR),
        ),
        'resolve' => $store->resolve($argument, $context),
        'update' => $store->update(
            $argument,
            $context,
            json_decode(base64_decode($stateJson, true) ?: '{}', true, 512, JSON_THROW_ON_ERROR),
            (int) $expectedVersion,
        ),
        'fork' => $store->fork($argument, $context),
        'revoke' => $store->revoke($argument, $context),
        default => throw new InvalidArgumentException('Unsupported worker operation.'),
    };

    echo json_encode(['result' => $result], JSON_THROW_ON_ERROR);
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
