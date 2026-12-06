<?php

use App\CalibrationSessions\CalibrationHttpConnection;
use App\CalibrationSessions\CalibrationHttpConnectionException;
use App\CalibrationSessions\CalibrationSessionConnection;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\CalibrationSessions\ReadCalibrationSessionHttpConnection;
use App\CalibrationSessions\ReadCalibrationSessionHttpException;
use App\CalibrationSessions\RecordCalibrationSessionHttpConnection;
use App\CalibrationSessions\RecordCalibrationSessionHttpException;
use App\CalibrationSessions\StartCalibrationHttpConnection;
use App\CalibrationSessions\StartCalibrationHttpException;
use App\Deployment\DeploymentDatabaseConfigurationException;
use App\Deployment\DeploymentDatabasePolicy;
use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Tests\TestCase;
use Tests\TestRefusingPostgresConnector;
use Tests\UnsafeTestDatabaseException;

uses(TestCase::class);

function deploymentHttpConfig(array $overrides = []): Repository
{
    return new Repository(array_replace_recursive([
        'database' => [
            'default' => DeploymentDatabasePolicy::CONNECTION_NAME,
            'staging_runtime_isolation' => false,
            'connections' => [
                DeploymentDatabasePolicy::CONNECTION_NAME => [
                    'driver' => 'pgsql',
                    'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
                    'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
                    'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
                    'url' => null,
                    'prefix' => '',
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

function deploymentHttpConnection(string $identity = DeploymentDatabasePolicy::VALIDATION_DATABASE): Connection
{
    $statement = Mockery::mock(PDOStatement::class);
    $statement->shouldReceive('setFetchMode')->once()->andReturnTrue();
    $statement->shouldReceive('execute')->once()->andReturnTrue();
    $statement->shouldReceive('fetchAll')->once()->andReturn([
        (object) ['current_database' => $identity],
    ]);
    $pdo = Mockery::mock(PDO::class);
    $pdo->shouldReceive('prepare')->once()->with('select current_database()')->andReturn($statement);

    return new PostgresConnection(
        $pdo,
        DeploymentDatabasePolicy::VALIDATION_DATABASE,
        '',
        [
            'name' => DeploymentDatabasePolicy::CONNECTION_NAME,
            'driver' => 'pgsql',
            'host' => DeploymentDatabasePolicy::REQUIRED_HOST,
            'port' => DeploymentDatabasePolicy::REQUIRED_PORT,
            'database' => DeploymentDatabasePolicy::VALIDATION_DATABASE,
            'url' => null,
        ],
    );
}

function deploymentHttpSessionConnection(Repository $config, Connection $connection): CalibrationSessionConnection
{
    $db = Mockery::mock(DatabaseManager::class);
    $db->shouldReceive('connection')
        ->once()
        ->with(DeploymentDatabasePolicy::CONNECTION_NAME)
        ->andReturn($connection);

    return new CalibrationSessionConnection($db, $config, new DeploymentDatabasePolicy);
}

it('keeps layer 2 staging http activation enabled', function () {
    expect(CalibrationHttpConnection::STAGING_HTTP_ACTIVATION)->toBeTrue()
        ->and(app(CalibrationHttpConnection::class)->stagingHttpEnabled())->toBeTrue();
});

it('resolves sqlite memory for http pages', function () {
    $connection = app(CalibrationHttpConnection::class)->resolve();

    expect($connection->getDriverName())->toBe('sqlite')
        ->and($connection->getDatabaseName())->toBe(':memory:')
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('refuses default postgresql and named staging when isolation is off', function () {
    TestRefusingPostgresConnector::$connectCalls = 0;
    $guard = app(CalibrationSessionConnection::class);

    $postgres = new CalibrationHttpConnection($guard, new Repository([
        'database' => [
            'default' => 'pgsql',
            'connections' => [
                'pgsql' => [
                    'driver' => 'pgsql',
                    'database' => 'laravel',
                    'url' => null,
                ],
            ],
        ],
    ]));

    $staging = new CalibrationHttpConnection($guard, new Repository([
        'database' => [
            'default' => 'pgsql_staging',
            'connections' => [
                'pgsql_staging' => [
                    'driver' => 'pgsql',
                    'database' => 'calibration_staging_db',
                    'url' => null,
                ],
            ],
        ],
    ]));

    expect(fn () => $postgres->resolve())
        ->toThrow(CalibrationHttpConnectionException::class)
        ->and(fn () => $staging->resolve())
        ->toThrow(CalibrationHttpConnectionException::class)
        ->and(fn () => (new ReadCalibrationSessionHttpConnection($guard, new Repository([
            'database' => ['default' => 'pgsql', 'connections' => ['pgsql' => ['driver' => 'pgsql', 'database' => 'laravel']]],
        ])))->resolve())
        ->toThrow(ReadCalibrationSessionHttpException::class)
        ->and(fn () => (new StartCalibrationHttpConnection($guard, new Repository([
            'database' => ['default' => 'pgsql', 'connections' => ['pgsql' => ['driver' => 'pgsql', 'database' => 'laravel']]],
        ])))->resolve())
        ->toThrow(StartCalibrationHttpException::class)
        ->and(fn () => (new RecordCalibrationSessionHttpConnection($guard, new Repository([
            'database' => ['default' => 'pgsql', 'connections' => ['pgsql' => ['driver' => 'pgsql', 'database' => 'laravel']]],
        ])))->resolve())
        ->toThrow(RecordCalibrationSessionHttpException::class)
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('resolves named pgsql_staging after isolation checks', function () {
    $source = (string) file_get_contents(app_path('CalibrationSessions/CalibrationHttpConnection.php'));
    $resolveStart = strpos($source, 'public function resolve(): Connection');

    expect($source)->toContain('resolveNamed(CalibrationSessionConnection::STAGING_CONNECTION)')
        ->and($source)->toContain('STAGING_HTTP_ACTIVATION = true')
        ->and($source)->not->toContain("env('")
        ->and($source)->not->toContain('DB::connection()')
        ->and($resolveStart)->toBeGreaterThan(0)
        ->and(strpos($source, 'sqliteMemoryAvailable()', $resolveStart))
        ->toBeLessThan((int) strpos($source, 'stagingHttpEnabled()', $resolveStart));
});

it('refuses isolated staging postgres when isolation is off', function () {
    TestRefusingPostgresConnector::$connectCalls = 0;
    $guard = app(CalibrationSessionConnection::class);

    $selector = new CalibrationHttpConnection($guard, new Repository([
        'database' => [
            'staging_runtime_isolation' => false,
            'default' => 'pgsql',
            'connections' => [
                'pgsql' => [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'port' => 5432,
                    'database' => 'calibration_staging_db',
                    'url' => null,
                ],
                'pgsql_staging' => [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'port' => 5432,
                    'database' => 'calibration_staging_db',
                    'url' => null,
                ],
            ],
        ],
        'session' => ['driver' => 'file'],
        'cache' => ['default' => 'array'],
        'queue' => ['default' => 'sync'],
    ]));

    expect(fn () => $selector->resolve())
        ->toThrow(CalibrationHttpConnectionException::class)
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0)
        ->and(CalibrationHttpConnection::STAGING_HTTP_ACTIVATION)->toBeTrue();
});

it('opens named pgsql_staging when activation and isolation are on', function () {
    TestRefusingPostgresConnector::$connectCalls = 0;
    $guard = app(CalibrationSessionConnection::class);

    $selector = new CalibrationHttpConnection($guard, new Repository([
        'database' => [
            'staging_runtime_isolation' => true,
            'default' => 'pgsql',
            'connections' => [
                'pgsql' => [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'port' => 5432,
                    'database' => 'calibration_staging_db',
                    'url' => null,
                ],
                'pgsql_staging' => [
                    'driver' => 'pgsql',
                    'host' => '127.0.0.1',
                    'port' => 5432,
                    'database' => 'calibration_staging_db',
                    'url' => null,
                ],
            ],
        ],
        'session' => ['driver' => 'file'],
        'cache' => ['default' => 'array'],
        'queue' => ['default' => 'sync'],
    ]));

    expect(fn () => $selector->resolve())
        ->toThrow(function (UnsafeTestDatabaseException $exception): void {
            expect($exception->getMessage())->toContain('pgsql_staging');
        })
        ->and(TestRefusingPostgresConnector::$connectCalls)->toBe(0);
});

it('propagates deployment policy through read start and record wrappers and dashboard reads', function () {
    $wrappers = [
        ReadCalibrationSessionHttpConnection::class,
        StartCalibrationHttpConnection::class,
        RecordCalibrationSessionHttpConnection::class,
    ];

    foreach ($wrappers as $wrapperClass) {
        $config = deploymentHttpConfig();
        $connection = deploymentHttpConnection();
        $sessionConnection = deploymentHttpSessionConnection($config, $connection);
        $wrapper = new $wrapperClass($sessionConnection, $config, new DeploymentDatabasePolicy);

        if ($wrapperClass === ReadCalibrationSessionHttpConnection::class) {
            $readModel = new CalibrationSessionHttpRead($wrapper);

            expect($readModel->connectionName())
                ->toBe(DeploymentDatabasePolicy::CONNECTION_NAME);
        } else {
            expect($wrapper->resolve()->getName())
                ->toBe(DeploymentDatabasePolicy::CONNECTION_NAME);
        }
    }
});

it('resolves deployment policy during direct shared resolver construction', function () {
    $config = deploymentHttpConfig();
    $connection = deploymentHttpConnection();
    $sessionConnection = deploymentHttpSessionConnection($config, $connection);

    $resolved = (new CalibrationHttpConnection($sessionConnection, $config))->resolve();

    expect($resolved->getName())->toBe(DeploymentDatabasePolicy::CONNECTION_NAME);
});

it('rejects invalid deployment configuration without staging fallback', function () {
    $config = deploymentHttpConfig([
        'deployment' => ['database' => 'unexpected_database'],
        'database' => [
            'connections' => [
                DeploymentDatabasePolicy::CONNECTION_NAME => [
                    'database' => 'unexpected_database',
                ],
            ],
        ],
    ]);
    $db = Mockery::mock(DatabaseManager::class);
    $db->shouldNotReceive('connection');
    $sessionConnection = new CalibrationSessionConnection($db, $config, new DeploymentDatabasePolicy);

    expect(fn () => (new CalibrationHttpConnection($sessionConnection, $config))->resolve())
        ->toThrow(DeploymentDatabaseConfigurationException::class);
});
