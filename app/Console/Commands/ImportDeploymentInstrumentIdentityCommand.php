<?php

namespace App\Console\Commands;

use App\Authorization\DeploymentAuthConnection;
use App\Deployment\DeploymentDatabasePolicy;
use App\Management\InstrumentIdentityImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('deployment:import-instrument-identity
    {--source= : Exact approved identity JSON path}
    {--mapping= : Exact approved location mapping JSON path}
    {--source-sha256= : Expected source SHA256}
    {--mapping-sha256= : Expected mapping SHA256}
    {--context= : Must match the configured validation or live context}
    {--confirm-database= : Must match the selected deployment database}
    {--dry-run : Validate and report without writing}
    {--apply : Apply the complete transactional import}
    {--yes : Explicitly authorize apply mode}') ]
#[Description('Validate or import the approved Instrument Identity master data on a guarded deployment database.')]
final class ImportDeploymentInstrumentIdentityCommand extends Command
{
    public function handle(
        InstrumentIdentityImporter $importer,
        DeploymentDatabasePolicy $policy,
        DeploymentAuthConnection $deploymentAuth,
    ): int {
        $apply = (bool) $this->option('apply');
        $dryRun = (bool) $this->option('dry-run');
        if ($apply && $dryRun) {
            $this->error('Specify exactly one of --dry-run or --apply.');

            return self::FAILURE;
        }

        if (! $apply && ! $dryRun) {
            $dryRun = true;
        }

        if ($apply && ! $this->option('yes')) {
            $this->error('Apply mode requires --yes.');

            return self::FAILURE;
        }

        $sourcePath = (string) $this->option('source');
        $mappingPath = (string) $this->option('mapping');
        $sourceSha256 = (string) $this->option('source-sha256');
        $mappingSha256 = (string) $this->option('mapping-sha256');
        $context = (string) $this->option('context');
        $database = (string) $this->option('confirm-database');
        $expectedDatabase = $policy->expectedDatabase(config());

        if ($sourcePath === '' || $mappingPath === '' || $sourceSha256 === '' || $mappingSha256 === ''
            || $context === '' || $database === '') {
            $this->error('Source, mapping, checksums, context, and database confirmation are required.');

            return self::FAILURE;
        }

        try {
            $policy->assertConfigured(config());
            if ($context !== config('deployment.context') || $database !== $expectedDatabase) {
                throw new \RuntimeException('Deployment context or database confirmation does not match configuration.');
            }

            $connection = $deploymentAuth->connection();
            $policy->assertConnectionIdentity($connection, config());
            $report = $importer->run(
                $sourcePath,
                $mappingPath,
                $sourceSha256,
                $mappingSha256,
                $connection,
                $apply,
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line('database: '.$expectedDatabase);
        $this->line('mode: '.($report['dry_run'] ? 'dry-run' : 'apply'));
        $this->line('locations: '.$report['locations']);
        $this->line('detail_locations: '.$report['detail_locations']);
        $this->line('instruments: '.$report['instruments']);
        $this->line('instrument_types: '.$report['instrument_types']);
        $this->line('active: '.$report['active']);
        $this->line('inactive: '.$report['inactive']);
        $this->line('writes: '.$report['writes']);

        return self::SUCCESS;
    }
}
