<?php

use App\Deployment\DeploymentDatabaseConfigurationException;
use App\Deployment\DeploymentDatabaseConnectionFactory;
use App\Deployment\DeploymentDatabasePolicy;
use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Database\PostgresConnection;
use Tests\TestCase;

uses(TestCase::class);

function deploymentPolicyConfig(array $overrides = []): Repository
{
    return new Repository(array_replace_recursive([
        'database' => [
            'default' => DeploymentDatabasePolicy::CONNECTION_NAME,
            'staging_runtime_isolation' => false,
            'connections' => [
                DeploymentDatabasePolicy::CONNECTION_NAME => [
                    'driver' => 'pgsql',
                    'url' => null,
                    'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
                    'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
                    'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
                ],
            ],
        ],
        'deployment' => [
            'enabled' => true,
            'context' => DeploymentDatabasePolicy::VALIDATION_CONTEXT,
            'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
            'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
            'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
            'url' => null,
            'connection' => DeploymentDatabasePolicy::CONNECTION_NAME,
            'environment_urls' => [
                'db_url' => null,
                'database_url' => null,
            ],
        ],
    ], $overrides));
}

it('accepts an explicit validation deployment context', function () {
    $policy = new DeploymentDatabasePolicy;

    $policy->assertConfigured(deploymentPolicyConfig());

    expect($policy->expectedDatabase(deploymentPolicyConfig()))
        ->toBe(DeploymentDatabasePolicy::VALIDATION_DATABASE);
});

it('requires deployment boot validation for every production mode and explicit activation', function () {
    $policy = new DeploymentDatabasePolicy;
    $config = deploymentPolicyConfig();

    foreach (['read_only', 'partial', 'operational', null] as $mode) {
        $config->set('calibration.mode', $mode);

        expect($policy->requiresBootValidation($config, true))->toBeTrue();
    }

    $config->set('deployment.enabled', false);

    expect($policy->requiresBootValidation($config, false))->toBeFalse();

    $config->set('deployment.enabled', true);

    expect($policy->requiresBootValidation($config, false))->toBeTrue();
});

it('accepts an explicit live deployment context', function () {
    $policy = new DeploymentDatabasePolicy;
    $config = deploymentPolicyConfig([
        'deployment' => [
            'context' => DeploymentDatabasePolicy::LIVE_CONTEXT,
            'database' => DeploymentDatabasePolicy::LIVE_DATABASE,
        ],
        'database' => [
            'connections' => [
                DeploymentDatabasePolicy::CONNECTION_NAME => [
                    'database' => DeploymentDatabasePolicy::LIVE_DATABASE,
                ],
            ],
        ],
    ]);

    $policy->assertConfigured($config);

    expect($policy->expectedDatabase($config))->toBe(DeploymentDatabasePolicy::LIVE_DATABASE);
});

it('fails closed when activation, context, or default connection is missing', function () {
    $policy = new DeploymentDatabasePolicy;

    foreach ([
        ['deployment' => ['enabled' => false]],
        ['deployment' => ['context' => 'unknown']],
        ['database' => ['default' => 'pgsql']],
    ] as $override) {
        expect(fn () => $policy->assertConfigured(deploymentPolicyConfig($override)))
            ->toThrow(DeploymentDatabaseConfigurationException::class);
    }
});

it('rejects unsafe endpoint, URL, staging, and database configurations', function () {
    $policy = new DeploymentDatabasePolicy;

    foreach ([
        ['deployment' => ['host' => 'localhost']],
        ['deployment' => ['port' => '5433']],
        ['deployment' => ['url' => 'postgresql://unexpected']],
        ['deployment' => ['environment_urls' => ['db_url' => 'postgresql://unexpected']]],
        ['database' => ['staging_runtime_isolation' => true]],
        ['deployment' => ['database' => 'calibration_db']],
    ] as $override) {
        expect(fn () => $policy->assertConfigured(deploymentPolicyConfig($override)))
            ->toThrow(DeploymentDatabaseConfigurationException::class);
    }
});

it('verifies live database identity before authorizing domain use', function () {
    $policy = new DeploymentDatabasePolicy;
    $config = deploymentPolicyConfig();
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->once()->andReturn('pgsql');
    $connection->shouldReceive('getName')->once()->andReturn(DeploymentDatabasePolicy::CONNECTION_NAME);
    $connection->shouldReceive('scalar')->once()->with('select current_database()')->andReturn(DeploymentDatabasePolicy::VALIDATION_DATABASE);

    $policy->assertConnectionIdentity($connection, $config);
});

it('rejects a live identity mismatch without fallback', function () {
    $policy = new DeploymentDatabasePolicy;
    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->once()->andReturn('pgsql');
    $connection->shouldReceive('getName')->once()->andReturn(DeploymentDatabasePolicy::CONNECTION_NAME);
    $connection->shouldReceive('scalar')->once()->with('select current_database()')->andReturn('unexpected_database');

    expect(fn () => $policy->assertConnectionIdentity($connection, deploymentPolicyConfig()))
        ->toThrow(DeploymentDatabaseConfigurationException::class);
});

it('rejects unauthorized effective connection targets before connector invocation', function () {
    $policy = new DeploymentDatabasePolicy;
    $connector = Mockery::mock(PostgresConnector::class);
    $connector->shouldNotReceive('connect');
    $factory = new DeploymentDatabaseConnectionFactory($policy, deploymentPolicyConfig(), $connector);
    $base = [
        'driver' => 'pgsql',
        'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
        'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
        'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
        'url' => null,
    ];

    foreach ([
        ['database' => 'unexpected_database'],
        ['host' => '10.0.0.10'],
        ['port' => '5433'],
        ['url' => 'postgresql://unexpected'],
        ['read' => ['host' => '10.0.0.10']],
        ['write' => ['host' => '10.0.0.10']],
        ['connect_via_database' => 'unexpected_database'],
        ['connect_via_port' => '5433'],
    ] as $override) {
        expect(fn () => $factory->make(array_replace($base, $override), DeploymentDatabasePolicy::CONNECTION_NAME))
            ->toThrow(DeploymentDatabaseConfigurationException::class);
    }
});

it('constructs a real Laravel PostgresConnection and verifies its deployment identity', function () {
    $policy = new DeploymentDatabasePolicy;
    $statement = Mockery::mock(PDOStatement::class);
    $statement->shouldReceive('setFetchMode')->once()->andReturnTrue();
    $statement->shouldReceive('execute')->once()->andReturnTrue();
    $statement->shouldReceive('fetchAll')->once()->andReturn([
        (object) ['current_database' => DeploymentDatabasePolicy::VALIDATION_DATABASE],
    ]);
    $pdo = Mockery::mock(PDO::class);
    $pdo->shouldReceive('prepare')->once()->with('select current_database()')->andReturn($statement);
    $connector = Mockery::mock(PostgresConnector::class);
    $connector->shouldReceive('connect')->once()->withArgs(function (array $effectiveConfig): bool {
        return $effectiveConfig['name'] === DeploymentDatabasePolicy::CONNECTION_NAME
            && $effectiveConfig['database'] === DeploymentDatabasePolicy::VALIDATION_DATABASE;
    })->andReturn($pdo);
    $factory = new DeploymentDatabaseConnectionFactory($policy, deploymentPolicyConfig(), $connector);

    $connection = $factory->make([
        'driver' => 'pgsql',
        'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
        'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
        'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
        'url' => null,
    ], DeploymentDatabasePolicy::CONNECTION_NAME);

    expect($connection)->toBeInstanceOf(PostgresConnection::class)
        ->and($connection->getName())->toBe(DeploymentDatabasePolicy::CONNECTION_NAME)
        ->and($connection->getDriverName())->toBe('pgsql');
});

it('rejects an incorrect identity from a real Laravel PostgresConnection', function () {
    $policy = new DeploymentDatabasePolicy;
    $statement = Mockery::mock(PDOStatement::class);
    $statement->shouldReceive('setFetchMode')->once()->andReturnTrue();
    $statement->shouldReceive('execute')->once()->andReturnTrue();
    $statement->shouldReceive('fetchAll')->once()->andReturn([
        (object) ['current_database' => 'unexpected_database'],
    ]);
    $pdo = Mockery::mock(PDO::class);
    $pdo->shouldReceive('prepare')->once()->with('select current_database()')->andReturn($statement);
    $connector = Mockery::mock(PostgresConnector::class);
    $connector->shouldReceive('connect')->once()->andReturn($pdo);
    $factory = new DeploymentDatabaseConnectionFactory($policy, deploymentPolicyConfig(), $connector);

    expect(fn () => $factory->make([
        'driver' => 'pgsql',
        'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
        'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
        'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
        'url' => null,
    ], DeploymentDatabasePolicy::CONNECTION_NAME))
        ->toThrow(DeploymentDatabaseConfigurationException::class);
});

it('keeps deployment and staging connection contracts separate', function () {
    $deploymentSource = (string) file_get_contents(app_path('Deployment/DeploymentDatabasePolicy.php'));
    $stagingSource = (string) file_get_contents(app_path('Authorization/StagingAuthConnection.php'));

    expect($deploymentSource)->toContain("'pgsql_deployment'")
        ->and($stagingSource)->toContain("'pgsql_staging'")
        ->and($deploymentSource)->not->toContain('calibration_staging_db');
});

it('serializes deployment Administrator bootstrap on the Administrator role row', function () {
    $bootstrapSource = (string) file_get_contents(app_path('Authorization/BootstrapDeploymentAdministrator.php'));

    expect($bootstrapSource)
        ->toContain('$this->assertNoExistingAdministrator($connection, true);')
        ->and($bootstrapSource)->toContain('->lockForUpdate()')
        ->and($bootstrapSource)->toContain('DeploymentAuthConnection');
});
