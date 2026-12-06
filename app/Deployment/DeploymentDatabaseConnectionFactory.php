<?php

namespace App\Deployment;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Database\PostgresConnection;

final class DeploymentDatabaseConnectionFactory
{
    public function __construct(
        private readonly DeploymentDatabasePolicy $policy,
        private readonly Repository $config,
    ) {}

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    public function make(array $connectionConfig, string $name): Connection
    {
        $this->policy->assertConfigured($this->config);

        if ($name !== DeploymentDatabasePolicy::CONNECTION_NAME
            || ($connectionConfig['driver'] ?? null) !== 'pgsql') {
            throw new DeploymentDatabaseConfigurationException('Deployment connection configuration is invalid.');
        }

        $pdo = (new PostgresConnector)->connect($connectionConfig);
        $connection = new PostgresConnection(
            $pdo,
            (string) ($connectionConfig['database'] ?? ''),
            (string) ($connectionConfig['prefix'] ?? ''),
            $connectionConfig,
        );
        $connection->setName($name);
        $this->policy->assertConnectionIdentity($connection, $this->config);

        return $connection;
    }
}
