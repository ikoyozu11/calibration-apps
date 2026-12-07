<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the independent Instrument lifecycle status after the domain schema
     * has been provisioned.
     */
    public function up(): void
    {
        if (! Schema::hasTable('instrument')) {
            throw new RuntimeException(
                'The instrument domain table must exist before the Instrument status migration can run.',
            );
        }

        if (Schema::hasColumn('instrument', 'is_active')) {
            $column = collect(Schema::getColumns('instrument'))
                ->firstWhere('name', 'is_active');
            $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
            $default = strtolower(trim((string) ($column['default'] ?? ''), "'\" "));
            $default = str_replace(['::boolean', '::bool'], '', $default);

            if (($column['nullable'] ?? true)
                || ! in_array($type, ['boolean', 'bool', 'tinyint'], true)
                || ! in_array($default, ['true', '1'], true)) {
                throw new RuntimeException(
                    'The existing instrument.is_active column is incompatible with the approved status contract.',
                );
            }

            return;
        }

        Schema::table('instrument', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });
    }

    /**
     * Reverse the additive status column change.
     */
    public function down(): void
    {
        if (! Schema::hasTable('instrument') || ! Schema::hasColumn('instrument', 'is_active')) {
            throw new RuntimeException(
                'The instrument.is_active column must exist before the Instrument status migration can roll back.',
            );
        }

        Schema::table('instrument', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
    }
};
