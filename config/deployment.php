<?php

$context = strtolower(trim((string) env('DEPLOYMENT_DB_CONTEXT', '')));

return [
    'enabled' => filter_var(env('DEPLOYMENT_DB_ENABLED', false), FILTER_VALIDATE_BOOL),
    'context' => $context,
    'database' => (string) env('DEPLOYMENT_DB_DATABASE', 'instrumentsdesk_release_verify'),
    'host' => (string) env('DEPLOYMENT_DB_HOST', '127.0.0.1'),
    'port' => (string) env('DEPLOYMENT_DB_PORT', '5432'),
    'url' => env('DEPLOYMENT_DB_URL'),
    'connection' => 'pgsql_deployment',
    'environment_urls' => [
        'db_url' => env('DB_URL'),
        'database_url' => env('DATABASE_URL'),
    ],
];
