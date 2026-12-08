<?php

namespace App\Navigation;

use Closure;
use Illuminate\Contracts\Filesystem\LockTimeoutException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\LockableFile;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

final class NavigationStateStore
{
    public const CONTEXT_INSTRUMENTS = 'instruments';

    public const CONTEXT_REPORTS = 'calibration_reports';

    public const CONTEXT_HISTORY = 'session_history';

    public const CONTEXT_WORKLIST = 'start_worklist';

    private const MAX_CONTEXTS = 20;

    private const MAX_TOKEN_AGE_MINUTES = 120;

    private const MAX_PAGE = 1_000_000;

    private const LOCK_WAIT_SECONDS = 2;

    private const LOCK_RETRY_MICROSECONDS = 50_000;

    private const LOCK_BUCKET_LENGTH = 2;

    public function __construct(
        private readonly Session $session,
        private readonly Filesystem $files,
    ) {}

    /**
     * Create a new server-side navigation context.
     *
     * @param  array<string, mixed>  $state
     */
    public function create(string $context, array $state = []): string
    {
        $identity = $this->currentIdentity();

        return $this->withSessionLock($identity['session_hash'], function () use ($context, $state, $identity): string {
            $contexts = $this->pruneContexts($this->contexts(), $identity);
            $token = bin2hex(random_bytes(32));
            $now = now()->timestamp;

            $contexts[$token] = [
                'context' => $this->assertContext($context),
                'state' => $this->normalizeState($context, $state),
                'user_id' => $identity['user_id'],
                'session_hash' => $identity['session_hash'],
                'created_at' => $now,
                'expires_at' => $now + ($this->lifetimeMinutes() * 60),
                'version' => 1,
            ];

            $this->writeContexts($this->evictIfNeeded($contexts));

            return $token;
        });
    }

    /**
     * Resolve a context only when its token is valid for the current user,
     * session, and requested context.
     *
     * @return array{context: string, state: array<string, mixed>, version: int}|null
     */
    public function resolve(string $token, string $context): ?array
    {
        if (! $this->isValidToken($token) || ! Auth::check()) {
            return null;
        }

        $identity = $this->currentIdentity();

        return $this->withSessionLock($identity['session_hash'], function () use ($token, $context, $identity): ?array {
            $contexts = $this->pruneContexts($this->contexts(), $identity);
            $this->writeContexts($contexts);
            $entry = $contexts[$token] ?? null;

            if (! is_array($entry)
                || ($entry['context'] ?? null) !== $context
                || ($entry['user_id'] ?? null) !== $identity['user_id']
                || ($entry['session_hash'] ?? null) !== $identity['session_hash']
                || ! is_array($entry['state'] ?? null)
                || ! is_int($entry['version'] ?? null)) {
                return null;
            }

            return [
                'context' => $context,
                'state' => $entry['state'],
                'version' => $entry['version'],
            ];
        });
    }

    /**
     * Update a complete context snapshot using optimistic version checking.
     *
     * @param  array<string, mixed>  $state
     */
    public function update(string $token, string $context, array $state, int $expectedVersion): bool
    {
        if (! $this->isValidToken($token) || ! Auth::check() || $expectedVersion < 1) {
            return false;
        }

        $identity = $this->currentIdentity();

        return $this->withSessionLock($identity['session_hash'], function () use ($token, $context, $state, $expectedVersion, $identity): bool {
            $contexts = $this->pruneContexts($this->contexts(), $identity);
            $entry = $contexts[$token] ?? null;

            if (! is_array($entry)
                || ($entry['context'] ?? null) !== $context
                || ($entry['user_id'] ?? null) !== $identity['user_id']
                || ($entry['session_hash'] ?? null) !== $identity['session_hash']
                || ($entry['version'] ?? null) !== $expectedVersion
                || ! is_array($entry['state'] ?? null)) {
                return false;
            }

            $entry['state'] = $this->normalizeState($context, array_replace($entry['state'], $state));
            $entry['version']++;
            $contexts[$token] = $entry;
            $this->writeContexts($contexts);

            return true;
        });
    }

    /**
     * Fork a valid context into an independent token with an independent
     * mutable state entry.
     */
    public function fork(string $token, string $context): ?string
    {
        if (! $this->isValidToken($token) || ! Auth::check()) {
            return null;
        }

        $identity = $this->currentIdentity();

        return $this->withSessionLock($identity['session_hash'], function () use ($token, $context, $identity): ?string {
            $contexts = $this->pruneContexts($this->contexts(), $identity);
            $entry = $contexts[$token] ?? null;

            if (! is_array($entry)
                || ($entry['context'] ?? null) !== $context
                || ($entry['user_id'] ?? null) !== $identity['user_id']
                || ($entry['session_hash'] ?? null) !== $identity['session_hash']
                || ! is_array($entry['state'] ?? null)) {
                return null;
            }

            $newToken = bin2hex(random_bytes(32));
            $now = now()->timestamp;
            $contexts[$newToken] = [
                'context' => $context,
                'state' => $entry['state'],
                'user_id' => $identity['user_id'],
                'session_hash' => $identity['session_hash'],
                'created_at' => $now,
                'expires_at' => $now + ($this->lifetimeMinutes() * 60),
                'version' => 1,
            ];

            $this->writeContexts($this->evictIfNeeded($contexts));

            return $newToken;
        });
    }

    public function revoke(string $token, ?string $context = null): void
    {
        if (! $this->isValidToken($token) || ! Auth::check()) {
            return;
        }

        $identity = $this->currentIdentity();

        $this->withSessionLock($identity['session_hash'], function () use ($token, $context, $identity): void {
            $contexts = $this->pruneExpiredEntries($this->contexts());
            $entry = $contexts[$token] ?? null;

            if (is_array($entry)
                && ($entry['user_id'] ?? null) === $identity['user_id']
                && ($entry['session_hash'] ?? null) === $identity['session_hash']
                && ($context === null || ($entry['context'] ?? null) === $context)) {
                unset($contexts[$token]);
                $this->writeContexts($contexts);
            }
        });
    }

    public function pruneExpired(): int
    {
        if (! Auth::check()) {
            return 0;
        }

        $identity = $this->currentIdentity();

        return $this->withSessionLock($identity['session_hash'], function () use ($identity): int {
            $contexts = $this->contexts();
            $pruned = $this->pruneContexts($contexts, $identity);
            $this->writeContexts($pruned);

            return count($contexts) - count($pruned);
        });
    }

    /**
     * Remove expired context maps from the dedicated storage directory.
     */
    public function pruneExpiredStorage(): int
    {
        $statePath = $this->statePathDirectory();

        if (! $this->files->isDirectory($statePath)) {
            return 0;
        }

        $pruned = 0;

        foreach ($this->files->allFiles($statePath) as $file) {
            $filename = $file->getFilename();

            if (preg_match('/\A([a-f0-9]{64})\.json\z/D', $filename, $matches) !== 1) {
                continue;
            }

            $sessionHash = $matches[1];
            $pruned += $this->withSessionLock($sessionHash, function () use ($sessionHash): int {
                $contexts = $this->contexts($sessionHash);
                $active = $this->pruneExpiredEntries($contexts);

                if (count($active) === count($contexts)) {
                    return 0;
                }

                $this->writeContexts($active, $sessionHash);

                return count($contexts) - count($active);
            });
        }

        return $pruned;
    }

    /**
     * @return array{user_id: string, session_hash: string}
     */
    private function currentIdentity(): array
    {
        $userId = Auth::id();
        $sessionId = $this->session->getId();

        if ($userId === null || $sessionId === '') {
            throw new LogicException('Navigation state requires an authenticated session.');
        }

        return [
            'user_id' => (string) $userId,
            'session_hash' => hash('sha256', $sessionId),
        ];
    }

    private function assertContext(string $context): string
    {
        if (! array_key_exists($context, self::schemas())) {
            throw new InvalidArgumentException('Unsupported navigation state context.');
        }

        return $context;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function normalizeState(string $context, array $state): array
    {
        $this->assertContext($context);
        $unknown = array_diff(array_keys($state), array_keys(self::schemas()[$context]));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Navigation state contains unsupported fields.');
        }

        $normalized = self::schemas()[$context];

        foreach ($state as $key => $value) {
            $normalized[$key] = $this->normalizeValue($key, $value, $context);
        }

        return $normalized;
    }

    private function normalizeValue(string $key, mixed $value, string $context): mixed
    {
        if ($key === 'location' && $context === self::CONTEXT_INSTRUMENTS) {
            if (is_int($value) && $value > 0) {
                return (string) $value;
            }

            if (is_string($value) && preg_match('/\A[1-9][0-9]*\z/D', $value) === 1) {
                $locationId = filter_var($value, FILTER_VALIDATE_INT);

                if ($locationId !== false && $locationId > 0) {
                    return (string) $locationId;
                }
            }

            if ($value === '') {
                return '';
            }

            throw new InvalidArgumentException('Navigation instrument location must be a positive location ID.');
        }

        if (in_array($key, ['search', 'location'], true)) {
            $maximumLength = $key === 'search' ? 100 : 255;

            if (! is_string($value) || mb_strlen(trim($value)) > $maximumLength) {
                throw new InvalidArgumentException("Navigation {$key} values exceed the maximum length.");
            }

            return trim($value);
        }

        if ($key === 'status') {
            $allowed = $context === self::CONTEXT_INSTRUMENTS
                ? ['all', 'active', 'inactive']
                : ['all', 'in_progress', 'completed', 'cancelled'];

            if (! is_string($value) || ! in_array($value, $allowed, true)) {
                throw new InvalidArgumentException('Navigation status is invalid.');
            }

            return $value;
        }

        if ($key === 'tab') {
            $expected = match ($context) {
                self::CONTEXT_REPORTS => 'reports',
                self::CONTEXT_HISTORY => 'history',
                self::CONTEXT_WORKLIST => 'start',
                default => null,
            };

            if ($expected !== null && $value !== $expected) {
                throw new InvalidArgumentException('Navigation tab is invalid for this context.');
            }

            return $value;
        }

        if ($key === 'per_page') {
            $value = $this->positiveInteger($value);

            if (! in_array($value, [10, 25, 50], true)) {
                throw new InvalidArgumentException('Navigation rows-per-page value is invalid.');
            }

            return $value;
        }

        if ($key === 'page') {
            $value = $this->positiveInteger($value);

            if ($value > self::MAX_PAGE) {
                throw new InvalidArgumentException('Navigation page value is too large.');
            }

            return $value;
        }

        if (in_array($key, ['year', 'instrument_id', 'instrument_type_id'], true)) {
            if (in_array($key, ['instrument_id', 'instrument_type_id'], true) && $value === null) {
                return null;
            }

            $value = $this->positiveInteger($value, allowZero: $key === 'year');

            if ($key === 'year' && $value > 9999) {
                throw new InvalidArgumentException('Navigation year value is invalid.');
            }

            return $value === 0 && $key !== 'year' ? null : $value;
        }

        throw new InvalidArgumentException('Navigation state field is invalid.');
    }

    private function positiveInteger(mixed $value, bool $allowZero = false): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $integer = (int) $value;
        } else {
            throw new InvalidArgumentException('Navigation numeric value is invalid.');
        }

        if ($integer < 1 && ! ($allowZero && $integer === 0)) {
            throw new InvalidArgumentException('Navigation numeric value must be positive.');
        }

        return $integer;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function schemas(): array
    {
        return [
            self::CONTEXT_INSTRUMENTS => [
                'search' => '',
                'location' => '',
                'status' => 'all',
                'per_page' => 10,
                'page' => 1,
            ],
            self::CONTEXT_REPORTS => [
                'tab' => 'reports',
                'year' => 0,
                'location' => '',
                'search' => '',
                'per_page' => 10,
                'page' => 1,
            ],
            self::CONTEXT_HISTORY => [
                'tab' => 'history',
                'year' => 0,
                'status' => 'all',
                'instrument_id' => null,
                'instrument_type_id' => null,
                'search' => '',
                'per_page' => 10,
                'page' => 1,
            ],
            self::CONTEXT_WORKLIST => [
                'tab' => 'start',
                'year' => 0,
                'location' => '',
                'search' => '',
                'per_page' => 10,
                'page' => 1,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $contexts
     * @param  array{user_id: string, session_hash: string}  $identity
     * @return array<string, mixed>
     */
    private function pruneContexts(array $contexts, array $identity): array
    {
        $contexts = $this->pruneExpiredEntries($contexts);

        return array_filter(
            $contexts,
            static fn (mixed $entry): bool => is_array($entry)
                && ($entry['user_id'] ?? null) === $identity['user_id']
                && ($entry['session_hash'] ?? null) === $identity['session_hash']
                && is_int($entry['expires_at'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $contexts
     * @return array<string, mixed>
     */
    private function pruneExpiredEntries(array $contexts): array
    {
        $now = now()->timestamp;

        return array_filter(
            $contexts,
            static fn (mixed $entry): bool => is_array($entry)
                && is_int($entry['expires_at'] ?? null)
                && $entry['expires_at'] > $now,
        );
    }

    /**
     * @param  array<string, mixed>  $contexts
     * @return array<string, mixed>
     */
    private function evictIfNeeded(array $contexts): array
    {
        while (count($contexts) > self::MAX_CONTEXTS) {
            $tokens = array_keys($contexts);
            usort($tokens, static function (string $left, string $right) use ($contexts): int {
                $createdComparison = ($contexts[$left]['created_at'] ?? 0) <=> ($contexts[$right]['created_at'] ?? 0);

                return $createdComparison !== 0 ? $createdComparison : strcmp($left, $right);
            });

            $oldestToken = $tokens[0] ?? null;

            if ($oldestToken === null) {
                break;
            }

            unset($contexts[$oldestToken]);
        }

        return $contexts;
    }

    /**
     * @return array<string, mixed>
     */
    private function contexts(?string $sessionHash = null): array
    {
        $sessionHash ??= $this->currentIdentity()['session_hash'];
        $path = $this->statePath($sessionHash);

        if (! $this->files->isFile($path)) {
            return [];
        }

        try {
            $contexts = json_decode($this->files->get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->discardCorruptedState($path);

            return [];
        }

        if (is_array($contexts)) {
            return $contexts;
        }

        $this->discardCorruptedState($path);

        return [];
    }

    /**
     * @param  array<string, mixed>  $contexts
     */
    private function writeContexts(array $contexts, ?string $sessionHash = null): void
    {
        $sessionHash ??= $this->currentIdentity()['session_hash'];
        $path = $this->statePath($sessionHash);

        if ($contexts === []) {
            if ($this->files->isFile($path) && ! $this->files->delete($path)) {
                throw new RuntimeException('Navigation state storage could not be removed.');
            }

            return;
        }

        $this->ensureStorageDirectories();

        try {
            $payload = json_encode($contexts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            throw new RuntimeException('Navigation state storage could not be encoded.', 0, $exception);
        }

        try {
            $this->files->replace($path, $payload, 0600);

            if (! $this->files->isFile($path) || $this->files->get($path) !== $payload) {
                throw new RuntimeException('Navigation state storage write verification failed.');
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('Navigation state storage could not be persisted.', 0, $exception);
        }
    }

    private function discardCorruptedState(string $path): void
    {
        if ($this->files->isFile($path) && ! $this->files->delete($path)) {
            throw new RuntimeException('Navigation state storage could not be recovered.');
        }
    }

    private function isValidToken(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1;
    }

    private function lifetimeMinutes(): int
    {
        return max(1, min(self::MAX_TOKEN_AGE_MINUTES, (int) config('session.lifetime', self::MAX_TOKEN_AGE_MINUTES)));
    }

    private function withSessionLock(string $sessionHash, Closure $callback): mixed
    {
        $this->ensureStorageDirectories();

        $lock = new LockableFile($this->lockPath($sessionHash), 'c+');
        $locked = false;
        $deadline = microtime(true) + self::LOCK_WAIT_SECONDS;

        try {
            do {
                try {
                    $lock->getExclusiveLock();
                    $locked = true;
                } catch (LockTimeoutException $exception) {
                    if (microtime(true) >= $deadline) {
                        throw new RuntimeException('Navigation state lock acquisition timed out.', 0, $exception);
                    }

                    usleep(self::LOCK_RETRY_MICROSECONDS);
                }
            } while (! $locked);

            return $callback();
        } finally {
            if ($locked) {
                $lock->releaseLock();
            }

            $lock->close();
        }
    }

    private function statePath(?string $sessionHash = null): string
    {
        $sessionHash ??= $this->currentIdentity()['session_hash'];

        return $this->statePathDirectory().DIRECTORY_SEPARATOR.$sessionHash.'.json';
    }

    private function lockPath(string $sessionHash): string
    {
        $bucket = substr($sessionHash, 0, self::LOCK_BUCKET_LENGTH);

        return $this->lockPathDirectory().DIRECTORY_SEPARATOR.$bucket.'.lock';
    }

    private function statePathDirectory(): string
    {
        return rtrim((string) config('navigation_state.state_path'), DIRECTORY_SEPARATOR);
    }

    private function lockPathDirectory(): string
    {
        return rtrim((string) config('navigation_state.lock_path'), DIRECTORY_SEPARATOR);
    }

    private function ensureStorageDirectories(): void
    {
        foreach ([$this->statePathDirectory(), $this->lockPathDirectory()] as $directory) {
            if (! $this->files->isDirectory($directory)) {
                $this->files->makeDirectory($directory, 0700, true, true);
            }

            if (! $this->files->isDirectory($directory)) {
                throw new RuntimeException('Navigation state storage directory could not be created.');
            }
        }
    }
}
