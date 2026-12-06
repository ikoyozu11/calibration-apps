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
        private readonly ?PostgresConnector $connector = null,
    ) {}

    /**
     * @param  array<string, mixed>  $connectionConfig
     */
    public function make(array $connectionConfig, string $name): Connection
    {
        $this->policy->assertEffectiveConnectionConfiguration($this->config, $connectionConfig, $name);

        $connectionConfig['name'] = $name;
        $pdo = ($this->connector ?? new PostgresConnector)->connect($connectionConfig);
        $connection = new PostgresConnection(
            $pdo,
            (string) ($connectionConfig['database'] ?? ''),
            (string) ($connectionConfig['prefix'] ?? ''),
            $connectionConfig,
        );
        $this->policy->assertConnectionIdentity($connection, $this->config);

        return $connection;
    }
}
