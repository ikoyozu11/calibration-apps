<?php

namespace App\Console\Commands;

use App\Authorization\BootstrapDeploymentAdministrator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('deployment:bootstrap-first-administrator
    {--name= : Display name}
    {--username= : Domain username}
    {--email= : Email address}
    {--confirm-context= : Must match DEPLOYMENT_DB_CONTEXT}
    {--confirm-database= : Must match the selected deployment database}
    {--password-stdin : Read the password from STDIN}
    {--yes : Skip confirmation}')]
#[Description('Create the first Administrator identity on the explicitly selected deployment database.')]
final class BootstrapDeploymentAdministratorCommand extends Command
{
    public function handle(BootstrapDeploymentAdministrator $bootstrap): int
    {
        $displayName = trim((string) ($this->option('name') ?: $this->ask('Display name')));
        $username = trim((string) ($this->option('username') ?: $this->ask('Username')));
        $email = trim((string) ($this->option('email') ?: $this->ask('Email')));
        $password = $this->option('password-stdin') ? trim((string) fgets(STDIN)) : (string) $this->secret('Password (never logged)');

        if (! (bool) $this->option('yes') && ! $this->confirm('Create the first deployment Administrator identity?', false)) {
            $this->warn('Aborted without writes.');

            return self::FAILURE;
        }

        try {
            $report = $bootstrap->run(
                $displayName,
                $username,
                $email,
                $password,
                (string) $this->option('confirm-context'),
                (string) $this->option('confirm-database'),
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            unset($password);
        }

        $this->line('database: '.$report['database']);
        $this->line('connection: '.$report['connection']);
        $this->line('laravel_user_id: '.$report['laravel_user_id']);
        $this->line('app_user_id: '.$report['app_user_id']);
        $this->line('email: '.$report['email']);

        return self::SUCCESS;
    }
}
