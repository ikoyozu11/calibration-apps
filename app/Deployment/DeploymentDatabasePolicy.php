<?php

namespace App\Deployment;

use App\Database\DestructiveCommandGuard;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;

final class DeploymentDatabasePolicy
{
    public const CONNECTION_NAME = 'pgsql_deployment';

    public const VALIDATION_CONTEXT = 'validation';

    public const LIVE_CONTEXT = 'live';

    public const VALIDATION_DATABASE = 'instrumentsdesk_release_verify';

    public const LIVE_DATABASE = 'instrumentsdesk_live';

    public const REQUIRED_HOST = '127.0.0.1';

    public const REQUIRED_PORT = '5432';

    public function isEnabled(Repository $config): bool
    {
        return $config->get('deployment.enabled') === true;
    }

    public function requiresBootValidation(Repository $config, bool $isProduction): bool
    {
        return $isProduction || $this->isEnabled($config);
    }

    public function expectedDatabase(Repository $config): ?string
    {
        return match ($config->get('deployment.context')) {
            self::VALIDATION_CONTEXT => self::VALIDATION_DATABASE,
            self::LIVE_CONTEXT => self::LIVE_DATABASE,
            default => null,
        };
    }

    public function assertConfigured(Repository $config): void
    {
        $violations = $this->violations($config);

        if ($violations !== []) {
            throw new DeploymentDatabaseConfigurationException(implode(' ', $violations));
        }
    }

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    public function assertEffectiveConnectionConfiguration(
        Repository $config,
        array $connectionConfig,
        string $name,
    ): void {
        $this->assertConfigured($config);

        $expectedDatabase = $this->expectedDatabase($config);
        $violations = [];

        if ($name !== self::CONNECTION_NAME) {
            $violations[] = 'Effective deployment connection name is invalid.';
        }

        if (($connectionConfig['driver'] ?? null) !== 'pgsql') {
            $violations[] = 'Effective deployment connection must use PostgreSQL.';
        }

        if (($connectionConfig['database'] ?? null) !== $expectedDatabase) {
            $violations[] = 'Effective deployment database does not match the selected context.';
        }

        if (($connectionConfig['host'] ?? null) !== self::REQUIRED_HOST) {
            $violations[] = 'Effective deployment host must be 127.0.0.1.';
        }

        if ((string) ($connectionConfig['port'] ?? '') !== self::REQUIRED_PORT) {
            $violations[] = 'Effective deployment port must be 5432.';
        }

        if (! $this->isBlank($connectionConfig['url'] ?? null)) {
            $violations[] = 'Effective deployment URL overrides are not permitted.';
        }

        foreach (['read', 'write'] as $override) {
            if (array_key_exists($override, $connectionConfig)) {
                $violations[] = "Effective deployment {$override} host overrides are not permitted.";
            }
        }

        foreach (['connect_via_database', 'connect_via_port', 'hostaddr', 'unix_socket', 'dsn'] as $override) {
            if (array_key_exists($override, $connectionConfig)) {
                $violations[] = "Effective deployment connection override [{$override}] is not permitted.";
            }
        }

        if ($violations !== []) {
            throw new DeploymentDatabaseConfigurationException(implode(' ', array_unique($violations)));
        }
    }

    /**
     * @return list<string>
     */
    public function violations(Repository $config): array
    {
        $violations = [];
        $enabled = $config->get('deployment.enabled');
        $context = $config->get('deployment.context');
        $expectedDatabase = $this->expectedDatabase($config);
        $connectionName = $config->get('deployment.connection');
        $connection = $config->get('database.connections.'.self::CONNECTION_NAME);

        if ($enabled !== true) {
            $violations[] = 'Deployment database activation must be explicitly enabled.';
        }

        if ($expectedDatabase === null) {
            $violations[] = 'Deployment database context must be validation or live.';
        }

        if ($connectionName !== self::CONNECTION_NAME) {
            $violations[] = 'Deployment database connection name is invalid.';
        }

        if ($config->get('database.default') !== self::CONNECTION_NAME) {
            $violations[] = 'database.default must be pgsql_deployment when deployment is enabled.';
        }

        if (! is_array($connection)) {
            $violations[] = 'The pgsql_deployment connection is missing.';
        } else {
            if (($connection['driver'] ?? null) !== 'pgsql') {
                $violations[] = 'pgsql_deployment must use PostgreSQL.';
            }

            if (($connection['database'] ?? null) !== $config->get('deployment.database')
                || $expectedDatabase === null
                || ($connection['database'] ?? null) !== $expectedDatabase) {
                $violations[] = 'Deployment database does not match its selected context.';
            }

            if (($connection['host'] ?? null) !== self::REQUIRED_HOST
                || $config->get('deployment.host') !== self::REQUIRED_HOST) {
                $violations[] = 'Deployment host must be 127.0.0.1.';
            }

            if ((string) ($connection['port'] ?? '') !== self::REQUIRED_PORT
                || (string) $config->get('deployment.port') !== self::REQUIRED_PORT) {
                $violations[] = 'Deployment port must be 5432.';
            }

            if (! $this->isBlank($connection['url'] ?? null)
                || ! $this->isBlank($config->get('deployment.url'))) {
                $violations[] = 'Deployment URL overrides must be empty.';
            }

            if (array_key_exists('read', $connection) || array_key_exists('write', $connection)) {
                $violations[] = 'Deployment read/write host overrides are not permitted.';
            }

            foreach (['connect_via_database', 'connect_via_port', 'hostaddr', 'unix_socket', 'dsn'] as $override) {
                if (array_key_exists($override, $connection)) {
                    $violations[] = "Deployment connection override [{$override}] is not permitted.";
                }
            }
        }

        if (! $this->isBlank($config->get('deployment.environment_urls.db_url'))
            || ! $this->isBlank($config->get('deployment.environment_urls.database_url'))) {
            $violations[] = 'DB_URL and DATABASE_URL must be empty for deployment.';
        }

        if ($config->get('database.staging_runtime_isolation') === true) {
            $violations[] = 'Staging runtime isolation cannot be active with deployment mode.';
        }

        if ($expectedDatabase !== null
            && in_array($expectedDatabase, DestructiveCommandGuard::PROTECTED_DATABASE_NAMES, true)) {
            $violations[] = 'Deployment target is a protected database.';
        }

        return array_values(array_unique($violations));
    }

    public function assertConnectionIdentity(Connection $connection, Repository $config): void
    {
        $this->assertConfigured($config);

        if ($connection->getDriverName() !== 'pgsql' || $connection->getName() !== self::CONNECTION_NAME) {
            throw new DeploymentDatabaseConfigurationException('Deployment connection identity is not authorized.');
        }

        $expectedDatabase = $this->expectedDatabase($config);
        $actualDatabase = $connection->scalar('select current_database()');

        if (! is_string($actualDatabase) || $actualDatabase !== $expectedDatabase) {
            throw new DeploymentDatabaseConfigurationException('Connected database identity does not match the selected deployment context.');
        }
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || $value === false || $value === '';
    }
}
