<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Livewire\Concerns\ClampsPagination;
use App\Models\DetailLocation;
use App\Models\Instrument;
use App\Models\InstrumentType;
use App\Models\Location;
use App\Navigation\NavigationStateStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;
    use ClampsPagination;

    #[Url(as: 'nav_state', nullable: true)]
    public ?string $navigationState = null;

    #[Locked]
    public int $navigationStateVersion = 1;

    #[Locked]
    public bool $navigationStateValidated = false;

    #[Locked]
    public bool $navigationStateOwned = false;

    public string $search = '';

    public string $locationId = '';

    public string $statusFilter = 'all';

    public int $perPage = 10;

    private bool $hydratingNavigationState = false;

    public function mount(): void
    {
        Gate::authorize(ApplicationCapability::InstrumentsView->value);
        $this->restoreNavigationState();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->syncNavigationState();
    }

    public function updatedPerPage(mixed $value): void
    {
        $perPage = (int) $value;

        $this->perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : 10;
        $this->resetPage();
        $this->syncNavigationState();
    }

    public function updatedLocationId(): void
    {
        $this->resetPage();
        $this->syncNavigationState();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
        $this->syncNavigationState();
    }

    public function updatedPaginators(mixed $page, string $pageName): void
    {
        if ($pageName === 'page' && ! $this->hydratingNavigationState) {
            $this->syncNavigationState();
        }
    }

    /** @return Collection<int, Location> */
    #[Computed]
    public function locations(): Collection
    {
        return Location::on($this->readConnectionName())
            ->select(['location_id', 'location_name'])
            ->whereNotNull('location_name')
            ->whereRaw("trim(location_name) <> ''")
            ->orderByRaw('lower(location_name)')
            ->orderBy('location_id')
            ->get();
    }

    /**
     * @return array{instruments: int, types: int, locations: int}
     */
    #[Computed]
    public function totals(): array
    {
        return [
            'instruments' => Instrument::on($this->readConnectionName())->count(),
            'types' => InstrumentType::on($this->readConnectionName())->count(),
            'locations' => $this->filledLocationCount(),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Instrument>
     */
    #[Computed]
    public function instruments(): LengthAwarePaginator
    {
        $query = Instrument::on($this->readConnectionName())
            ->select([
                'instrument.instrument_id',
                'instrument.instrument_name',
                'instrument.is_active',
                'instrument.detail_location_id',
                'instrument_type.instrument_type_id',
                'instrument_type.type_name',
                'instrument_type.brand',
                'instrument_type.model',
                'instrument.serial_number',
                'instrument_type.asset_number',
            ])
            ->leftJoin('instrument_type', 'instrument_type.instrument_id', '=', 'instrument.instrument_id')
            ->with([
                'detailLocation:detail_location_id,location_id,detail_location_name',
                'detailLocation.location:location_id,location_name',
            ])
            ->when($this->locationId !== '', function (Builder $query): void {
                $query->whereHas('detailLocation', function (Builder $query): void {
                    $query->where('detail_location.location_id', (int) $this->locationId);
                });
            })
            ->when(in_array($this->statusFilter, ['active', 'inactive'], true), function (Builder $query): void {
                $query->where('instrument.is_active', $this->statusFilter === 'active');
            })
            ->whereIdentityMatches($this->search)
            ->orderBy('instrument.instrument_id')
            ->orderBy('instrument_type.instrument_type_id');

        return $this->paginateWithValidPage(
            fn (int $page, int $total): LengthAwarePaginator => (clone $query)->paginate(
                $this->perPage,
                ['*'],
                'page',
                $page,
                $total,
            ),
            fn (): int => (clone $query)->getCountForPagination(),
            $this->perPage,
        );
    }

    /**
     * @return array{key: string, brand: string, type: string, model: string, serial_number: string, asset_number: string, location: string, detail_location: string}
     */
    public function row(Instrument $instrument): array
    {
        $location = $instrument->detailLocation?->location?->location_name;
        $detailLocation = $instrument->detailLocation?->detail_location_name;
        $typeId = $instrument->getAttribute('instrument_type_id');

        return [
            'key' => $instrument->instrument_id.'-'.($typeId ?? 'none'),
            'brand' => $this->display($instrument->getAttribute('brand')),
            'type' => $this->display($instrument->getAttribute('type_name')),
            'model' => $this->display($instrument->getAttribute('model')),
            'serial_number' => $this->display($instrument->getAttribute('serial_number')),
            'asset_number' => $this->display($instrument->getAttribute('asset_number')),
            'location' => $this->display($location),
            'detail_location' => $this->display($detailLocation),
        ];
    }

    public function detailUrl(Instrument $instrument): string
    {
        $typeId = $instrument->getAttribute('instrument_type_id');
        $query = $this->navigationStateQuery();

        if ($typeId === null) {
            return route('instruments.show', ['instrument' => $instrument->instrument_id, ...$query]);
        }

        return route('instruments.types.show', [
            'instrument' => $instrument->instrument_id,
            'instrumentType' => $typeId,
            ...$query,
        ]);
    }

    private function display(mixed $value): string
    {
        return filled($value) ? (string) $value : '—';
    }

    private function filledLocationCount(): int
    {
        $name = $this->readConnectionName();

        return Location::on($name)
            ->whereNotNull('location_name')
            ->whereRaw("trim(location_name) <> ''")
            ->whereIn('location_id', DetailLocation::on($name)
                ->select('location_id')
                ->whereIn(
                    'detail_location_id',
                    Instrument::on($name)->select('detail_location_id')->whereNotNull('detail_location_id'),
                ))
            ->count();
    }

    private function restoreNavigationState(): void
    {
        $this->hydratingNavigationState = true;
        $store = app(NavigationStateStore::class);
        $resolved = is_string($this->navigationState) && $this->navigationState !== ''
            ? $store->resolve($this->navigationState, NavigationStateStore::CONTEXT_INSTRUMENTS)
            : null;

        if ($resolved !== null) {
            $state = $resolved['state'];
            $this->search = (string) $state['search'];
            $this->locationId = $this->sanitizeLocationId($state['location']);
            $this->statusFilter = in_array($state['status'], ['all', 'active', 'inactive'], true)
                ? $state['status']
                : 'all';
            $this->perPage = in_array((int) $state['per_page'], [10, 25, 50], true)
                ? (int) $state['per_page']
                : 10;
            $this->navigationStateVersion = $resolved['version'];
            $this->setPage((int) $state['page']);

            $this->navigationStateOwned = false;
        } else {
            $this->navigationState = null;
            $this->search = '';
            $this->locationId = '';
            $this->statusFilter = 'all';
            $this->perPage = 10;
            $this->setPage(1);
            $this->navigationState = $store->create(
                NavigationStateStore::CONTEXT_INSTRUMENTS,
                $this->navigationStatePayload(),
            );
            $this->navigationStateVersion = 1;
            $this->navigationStateOwned = false;
        }

        $this->navigationStateValidated = true;
        $this->hydratingNavigationState = false;
    }

    private function syncNavigationState(): void
    {
        if (! $this->navigationStateValidated || ! is_string($this->navigationState)) {
            return;
        }

        $store = app(NavigationStateStore::class);
        $state = $this->navigationStatePayload();

        if (! $this->navigationStateOwned) {
            $forkedToken = $store->fork($this->navigationState, NavigationStateStore::CONTEXT_INSTRUMENTS);

            $this->navigationState = $forkedToken ?? $store->create(
                NavigationStateStore::CONTEXT_INSTRUMENTS,
                $state,
            );
            $this->navigationStateVersion = 1;
            $this->navigationStateOwned = true;
        }

        if (! $store->update(
            $this->navigationState,
            NavigationStateStore::CONTEXT_INSTRUMENTS,
            $state,
            $this->navigationStateVersion,
        )) {
            $this->navigationState = $store->create(NavigationStateStore::CONTEXT_INSTRUMENTS, $state);
            $this->navigationStateVersion = 1;

            return;
        }

        $this->navigationStateVersion++;
    }

    /**
     * @return array{search: string, location: string, status: string, per_page: int, page: int}
     */
    private function navigationStatePayload(): array
    {
        return [
            'search' => trim($this->search),
            'location' => $this->sanitizeLocationId($this->locationId),
            'status' => in_array($this->statusFilter, ['all', 'active', 'inactive'], true)
                ? $this->statusFilter
                : 'all',
            'per_page' => in_array($this->perPage, [10, 25, 50], true) ? $this->perPage : 10,
            'page' => max(1, (int) $this->getPage()),
        ];
    }

    /**
     * @return array{nav_state: string}
     */
    private function navigationStateQuery(): array
    {
        return $this->navigationStateValidated && is_string($this->navigationState) && $this->navigationState !== ''
            ? ['nav_state' => $this->navigationState]
            : [];
    }

    private function sanitizeLocationId(mixed $value): string
    {
        $locationId = is_int($value) || is_string($value) ? (string) $value : '';

        return ctype_digit($locationId) && (int) $locationId > 0 ? $locationId : '';
    }

    private function readConnectionName(): string
    {
        return app(CalibrationSessionHttpRead::class)->connectionName();
    }
};
?>

<div data-instruments-page class="px-4 py-8 sm:px-6 lg:px-10">
    <x-management-shell active="instruments">

        <section data-instruments-panel data-management-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_1px_2px_rgb(22_49_114/0.06),0_18px_36px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="instruments-heading">
            <div data-instruments-table-header>
                <div class="flex flex-col items-start justify-between gap-3 border-b border-line/80 bg-white px-5 py-4 md:flex-row md:items-center">
                    <h2 id="instruments-heading" class="min-w-0 flex-1 text-left text-base font-semibold tracking-tight text-navy">Instrument List</h2>
                </div>
                <div data-instruments-toolbar data-management-toolbar class="grid grid-cols-2 gap-3 border-b border-line/80 bg-white px-5 py-4 lg:grid-cols-[minmax(0,1fr)_10rem_minmax(0,2fr)_6rem]">
                    <label for="instrument-location" class="table-control-label order-2 min-w-0 sm:order-none">
                        Location
                        <select id="instrument-location" wire:model.live="locationId" class="ui-input md:w-48 lg:w-full">
                        <option value="">All Locations</option>
                        @foreach ($this->locations as $location)
                            <option value="{{ $location->location_id }}">{{ $location->location_name }}</option>
                        @endforeach
                        </select>
                    </label>
                    <label for="instrument-status" class="table-control-label order-3 min-w-0 sm:order-none">
                        Status
                        <select id="instrument-status" wire:model.live="statusFilter" class="ui-input md:w-auto lg:w-full">
                        <option value="all">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        </select>
                    </label>
                    <label for="instrument-search" class="table-control-label order-1 col-span-2 sm:order-none sm:col-span-1">
                        Search
                        <input
                            id="instrument-search"
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Name, Type, Brand, Model, Serial Number, Location"
                            class="ui-input md:w-64 lg:w-full"
                        >
                    </label>
                    <label for="instrument-page-size" class="table-control-label order-4 min-w-0 sm:order-none">
                        Per page
                        <select id="instrument-page-size" wire:model.live="perPage" class="ui-input md:w-auto lg:w-full">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        </select>
                    </label>
                </div>
            </div>

            @if ($this->instruments->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">{{ $this->locationId !== '' || trim($this->search) !== '' ? 'No instruments found for the selected filters.' : 'No instruments found.' }}</p>
            @else
                <div data-management-table class="overflow-x-auto">
                    <table class="management-table">
                        <thead>
                            <tr>
                                <th scope="col">Instrument Name</th>
                                <th scope="col">Brand</th>
                                <th scope="col">Type</th>
                                <th scope="col">Model</th>
                                <th scope="col">Serial Number</th>
                                <th scope="col">Asset Number</th>
                                <th scope="col">Location</th>
                                <th scope="col">Detail Location</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->instruments as $instrument)
                                @php
                                    $row = $this->row($instrument);
                                @endphp
                                <tr wire:key="instrument-{{ $row['key'] }}">
                                    <td class="font-medium text-navy">
                                        <a href="{{ $this->detailUrl($instrument) }}" class="text-navy underline-offset-2 hover:text-brand hover:underline focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2">
                                            {{ $instrument->instrument_name }}
                                        </a>
                                    </td>
                                    <td class="text-navy/80">{{ $row['brand'] }}</td>
                                    <td class="text-navy/80">{{ $row['type'] }}</td>
                                    <td class="text-navy/80">{{ $row['model'] }}</td>
                                    <td class="break-words text-navy/70">{{ $row['serial_number'] }}</td>
                                    <td class="break-words text-navy/70">{{ $row['asset_number'] }}</td>
                                    <td class="text-navy/80">{{ $row['location'] }}</td>
                                    <td class="text-navy/80">{{ $row['detail_location'] }}</td>
                                    <td class="px-5 py-3.5"><x-status-badge :status="$instrument->is_active ? 'Active' : 'Inactive'" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div>
                    {{ $this->instruments->links('vendor.pagination.management-tailwind') }}
                </div>
            @endif
        </section>
    </x-management-shell>
</div>
