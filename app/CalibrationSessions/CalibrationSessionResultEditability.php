<?php

namespace App\CalibrationSessions;

use App\Models\InstrumentTypeRequirement;
use App\TestColumns\ColumnFormula;

final class CalibrationSessionResultEditability
{
    /**
     * @param  array<string, mixed>  $column
     */
    public static function isEditable(array $column): bool
    {
        $valueSource = $column['value_source'] ?? null;

        if (! in_array($valueSource, ['engineer', 'calculated'], true)) {
            return false;
        }

        if ($valueSource === 'calculated'
            && ($column['formula_code'] ?? null) === ColumnFormula::StandardMinusReading) {
            return false;
        }

        return in_array($column['completion_rule'] ?? null, [
            InstrumentTypeRequirement::MODE_REQUIRED,
            InstrumentTypeRequirement::MODE_OPTIONAL,
            InstrumentTypeRequirement::MODE_NOT_CONFIGURED,
        ], true)
            && in_array($column['data_type'] ?? null, ['numeric', 'text', 'duration'], true);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>|null
     */
    public static function column(array $snapshot, string $columnKey): ?array
    {
        foreach ($snapshot['columns'] ?? [] as $column) {
            if (is_array($column) && ($column['column_key'] ?? null) === $columnKey) {
                return $column;
            }
        }

        return null;
    }
}
