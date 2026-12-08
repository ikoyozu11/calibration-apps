<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * @property int $instrument_id
 * @property string $instrument_name
 * @property string|null $serial_number
 * @property int|null $detail_location_id
 * @property bool $is_active
 * @property string|null $description
 * @property Carbon $created_at
 * @property-read Collection<int, Calibration> $calibrations
 * @property-read DetailLocation|null $detailLocation
 * @property-read Collection<int, InstrumentType> $instrumentTypes
 * @property-read Collection<int, InstrumentTypeStandardAssignment> $standardAssignments
 */
class Instrument extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'instrument';

    protected $primaryKey = 'instrument_id';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Calibration, $this> */
    public function calibrations(): HasMany
    {
        return $this->hasMany(Calibration::class, 'instrument_id', 'instrument_id');
    }

    /** @return BelongsTo<DetailLocation, $this> */
    public function detailLocation(): BelongsTo
    {
        return $this->belongsTo(DetailLocation::class, 'detail_location_id', 'detail_location_id');
    }

    /** @return HasMany<InstrumentType, $this> */
    public function instrumentTypes(): HasMany
    {
        return $this->hasMany(InstrumentType::class, 'instrument_id', 'instrument_id');
    }

    /** @return HasMany<InstrumentTypeStandardAssignment, $this> */
    public function standardAssignments(): HasMany
    {
        return $this->hasMany(InstrumentTypeStandardAssignment::class, 'standard_instrument_id', 'instrument_id');
    }

    /**
     * Limit a type-row query to instrument and location identity fields.
     *
     * The query must already left join instrument_type.
     *
     * @param  Builder<Instrument>  $query
     */
    #[Scope]
    protected function whereIdentityMatches(Builder $query, string $search): void
    {
        $needle = mb_substr(trim($search), 0, 100);

        if ($needle === '') {
            return;
        }

        $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $pattern = '%'.addcslashes($needle, '\\%_').'%';
        $columns = [
            'instrument.instrument_name',
            'instrument_type.brand',
            'instrument_type.type_name',
            'instrument_type.model',
            'instrument.serial_number',
            'instrument_type.asset_number',
        ];

        $query->where(function (Builder $query) use ($like, $pattern, $columns): void {
            foreach ($columns as $index => $column) {
                $sql = "{$column} {$like} ? escape '\\'";

                if ($index === 0) {
                    $query->whereRaw($sql, [$pattern]);
                } else {
                    $query->orWhereRaw($sql, [$pattern]);
                }
            }

            $query->orWhereExists(function (QueryBuilder $subquery) use ($like, $pattern): void {
                $subquery
                    ->selectRaw('1')
                    ->from('detail_location as search_detail_location')
                    ->leftJoin('location as search_location', 'search_location.location_id', '=', 'search_detail_location.location_id')
                    ->whereColumn('search_detail_location.detail_location_id', 'instrument.detail_location_id')
                    ->where(function (QueryBuilder $locationQuery) use ($like, $pattern): void {
                        $locationQuery
                            ->whereRaw("search_location.location_name {$like} ? escape '\\'", [$pattern])
                            ->orWhereRaw("search_detail_location.detail_location_name {$like} ? escape '\\'", [$pattern]);
                    });
            });
        });
    }

    /**
     * Limit a standard-candidate query to a name, serial, type, or asset number.
     *
     * @param  Builder<Instrument>  $query
     */
    #[Scope]
    protected function whereStandardCandidateMatches(Builder $query, string $search): void
    {
        $needle = mb_substr(trim($search), 0, 100);

        if ($needle === '') {
            return;
        }

        $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $pattern = '%'.addcslashes($needle, '\\%_').'%';

        $query->where(function (Builder $query) use ($like, $pattern): void {
            $query
                ->whereRaw("instrument.instrument_name {$like} ? escape '\\'", [$pattern])
                ->orWhereRaw("coalesce(instrument.serial_number, '') {$like} ? escape '\\'", [$pattern])
                ->orWhereExists(function (QueryBuilder $subquery) use ($like, $pattern): void {
                    $subquery
                        ->selectRaw('1')
                        ->from('instrument_type')
                        ->whereColumn('instrument_type.instrument_id', 'instrument.instrument_id')
                        ->where(function (QueryBuilder $typeQuery) use ($like, $pattern): void {
                            $typeQuery
                                ->whereRaw("instrument_type.type_name {$like} ? escape '\\'", [$pattern])
                                ->orWhereRaw("coalesce(instrument_type.asset_number, '') {$like} ? escape '\\'", [$pattern]);
                        });
                });
        });
    }
}
