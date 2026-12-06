<?php

namespace App\Authorization;

use App\CalibrationSessions\ResolveDomainActor;
use App\Deployment\DeploymentDatabasePolicy;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class BootstrapDeploymentAdministrator
{
    public function __construct(
        private readonly DeploymentAuthConnection $deploymentAuth,
        private readonly DeploymentDatabasePolicy $policy,
        private readonly AssignApplicationRole $assignRole,
        private readonly ResolveApplicationRole $resolveRole,
        private readonly ResolveDomainActor $resolveDomainActor,
    ) {}

    /**
     * @return array{database: string, connection: string, laravel_user_id: int, app_user_id: int, email: string}
     */
    public function run(
        string $displayName,
        string $username,
        string $email,
        string $password,
        string $confirmContext,
        string $confirmDatabase,
    ): array {
        $displayName = trim($displayName);
        $username = trim($username);
        $email = trim($email);
        $this->assertInput($displayName, $username, $email, $password);
        $this->policy->assertConfigured(app('config'));

        $context = (string) config('deployment.context');
        $database = $this->policy->expectedDatabase(app('config'));
        if ($confirmContext !== $context || $confirmDatabase !== $database) {
            throw new RuntimeException('Deployment context confirmation does not match configuration.');
        }

        $connection = $this->deploymentAuth->connection();
        $this->assertSchemaReady($connection);
        $this->assertNoExistingAdministrator($connection);
        $this->assertNoIdentityCollision($connection, $email, $username);

        $passwordHash = Hash::make($password);
        unset($password);

        return $connection->transaction(function () use ($connection, $displayName, $username, $email, $passwordHash, $database): array {
            $this->assertNoExistingAdministrator($connection, true);
            $this->assertNoIdentityCollision($connection, $email, $username);
            $now = now();
            $laravelUserId = (int) $connection->table('users')->insertGetId([
                'name' => $displayName,
                'email' => $email,
                'email_verified_at' => null,
                'password' => $passwordHash,
                'remember_token' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $appUserId = (int) $connection->table('app_user')->insertGetId([
                'username' => $username,
                'full_name' => $displayName,
                'email' => $email,
                'role_name' => ManageApplicationUsers::DOMAIN_ROLE_NAMES['Administrator'],
                'is_active' => true,
                'created_at' => $now,
            ], 'app_user_id');
            $connection->table('user_app_user_map')->insert([
                'laravel_user_id' => $laravelUserId,
                'app_user_id' => $appUserId,
                'status' => 'active',
                'created_at' => $now,
                'inactivated_at' => null,
            ]);
            $this->assignRole->assign($laravelUserId, ApplicationRoleName::Administrator, $connection);
            if ($this->resolveRole->tryResolve($laravelUserId, $connection) !== ApplicationRoleName::Administrator) {
                throw new RuntimeException('Deployment Administrator role verification failed.');
            }
            if ($this->resolveDomainActor->resolve($laravelUserId, $connection) !== $appUserId) {
                throw new RuntimeException('Deployment Administrator identity mapping verification failed.');
            }

            return [
                'database' => (string) $database,
                'connection' => $this->deploymentAuth->name(),
                'laravel_user_id' => $laravelUserId,
                'app_user_id' => $appUserId,
                'email' => $email,
            ];
        });
    }

    private function assertInput(string $displayName, string $username, string $email, string $password): void
    {
        if ($displayName === '' || $username === '' || ! preg_match('/^[A-Za-z0-9._-]+$/', $username) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Valid display name, username, and email are required.');
        }

        try {
            Validator::make(['password' => $password], [
                'password' => ['required', 'string', Password::min(12)->mixedCase()->letters()->numbers()->symbols()],
            ])->validate();
        } catch (ValidationException $exception) {
            throw new RuntimeException('Password does not meet policy.');
        }
    }

    private function assertSchemaReady(Connection $connection): void
    {
        foreach (['users', 'roles', 'user_roles', 'app_user', 'user_app_user_map'] as $table) {
            if (! $connection->getSchemaBuilder()->hasTable($table)) {
                throw new RuntimeException("Required identity table [{$table}] is missing.");
            }
        }
    }

    private function assertNoExistingAdministrator(Connection $connection, bool $lockRole = false): void
    {
        $roleQuery = $connection->table('roles')->where('name', ApplicationRoleName::Administrator->value);
        $roleId = ($lockRole ? $roleQuery->lockForUpdate() : $roleQuery)->value('id');
        if ($roleId === null || $connection->table('user_roles')->where('role_id', $roleId)->exists()) {
            throw new RuntimeException('An Administrator already exists or the role catalog is incomplete.');
        }
    }

    private function assertNoIdentityCollision(Connection $connection, string $email, string $username): void
    {
        if ($connection->table('users')->where('email', $email)->exists()
            || $connection->table('app_user')->where('username', $username)->exists()
            || $connection->table('app_user')->where('email', $email)->exists()) {
            throw new RuntimeException('The requested Administrator identity already exists.');
        }
    }
}
