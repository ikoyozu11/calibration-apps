<?php

it('requires exactly one import mode', function () {
    $this->artisan('deployment:import-instrument-identity', [
        '--dry-run' => true,
        '--apply' => true,
    ])->assertExitCode(1);
});

it('requires explicit apply authorization', function () {
    $this->artisan('deployment:import-instrument-identity', [
        '--apply' => true,
    ])->assertExitCode(1);
});

it('requires explicit source, mapping, checksum, context, and database inputs', function () {
    $this->artisan('deployment:import-instrument-identity', [
        '--dry-run' => true,
    ])->assertExitCode(1);
});
