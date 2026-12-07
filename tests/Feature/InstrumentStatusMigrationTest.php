<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('fails closed when the external instrument domain table is missing', function () {
    $migration = require database_path('migrations/domain/2026_12_07_000001_add_is_active_to_instrument_table.php');

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, 'instrument domain table must exist');
});

it('adds a non-null active default without changing instrument identity keys', function () {
    Schema::dropIfExists('instrument');
    Schema::create('instrument', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_id')->primary();
        $table->string('instrument_name', 150);
        $table->unsignedBigInteger('detail_location_id')->nullable();
    });

    $migration = require database_path('migrations/domain/2026_12_07_000001_add_is_active_to_instrument_table.php');
    $migration->up();

    expect(Schema::hasColumn('instrument', 'is_active'))->toBeTrue();

    DB::table('instrument')->insert([
        'instrument_id' => 1,
        'instrument_name' => 'Existing Instrument',
    ]);

    expect(DB::table('instrument')->where('instrument_id', 1)->value('is_active'))->toBe(1);
});

it('rejects an incompatible existing status column', function () {
    Schema::create('instrument', function (Blueprint $table): void {
        $table->unsignedBigInteger('instrument_id')->primary();
        $table->boolean('is_active')->nullable()->default(false);
    });

    $migration = require database_path('migrations/domain/2026_12_07_000001_add_is_active_to_instrument_table.php');

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, 'is_active column is incompatible');
});
