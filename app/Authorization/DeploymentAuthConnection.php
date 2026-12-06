<?php

namespace App\Authorization;

use App\Deployment\DeploymentDatabasePolicy;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

final class DeploymentAuthConnection
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly Repository $config,
        private readonly DeploymentDatabasePolicy $policy,
    ) {}

    public function connection(): Connection
    {
        $this->policy->assertConfigured($this->config);

        return $this->db->connection(DeploymentDatabasePolicy::CONNECTION_NAME);
    }

    public function name(): string
    {
        return DeploymentDatabasePolicy::CONNECTION_NAME;
    }
}
