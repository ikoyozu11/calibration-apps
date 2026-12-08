<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Livewire\Concerns\ClampsPagination;
use App\CalibrationSessions\CalibrationHttpConnection;
use App\Authorization\AuthorizesMasterDataWrites;
use App\Dashboard\CalibrationAnnualOverview;
use App\Livewire\Concerns\DisplaysTestComponents;
use App\Models\DetailLocation;
use App\Models\Calibration;
use App\Models\Instrument;
use App\Models\InstrumentType;
use App\Models\InstrumentTypeStandardAssignment;
use App\Navigation\NavigationStateStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use AuthorizesMasterDataWrites;
    use DisplaysTestComponents;
    use WithPagination;
    use ClampsPagination;

    #[Locked]
    public int $instrumentId = 0;

    #[Locked]
    public ?int $instrumentTypeId = null;

    #[Url(as: 'nav_state', nullable: true)]
    public ?string $navigationState = null;

    #[Locked]
    public string $calibrationHistoryUrl = '';

    public bool $editingIdentity = false;

    public bool $editIsActive = true;

    public string $instrumentBackUrl = '';

    public string $editInstrumentName = '';

    public string $editInstrumentType = '';

    public string $editSerialNumber = '';

    public ?int $editDetailLocationId = null;

    public string $editAssetNumber = '';

    public string $editBrand = '';

    public string $editModel = '';

    public string $editMaxCapacity = '';

    public string $editMaxCapacityUnit = '';

    public string $editResolution = '';

    public string $editResolutionUnit = '';

    private ?Instrument $loadedInstrument = null;

    private ?InstrumentType $loadedInstrumentType = null;

    private bool $skipTestProfileReload = false;

    public function mount(int $instrument, ?int $instrumentType = null): void
    {
        Gate::authorize(ApplicationCapability::InstrumentsView->value);
        $this->validateNavigationState();
        $reads = app(CalibrationSessionHttpRead::class);
        $this->instrumentId = $instrument;

        if ($instrumentType === null) {
            $firstType = $reads->firstInstrumentType($this->instrumentId);

            if ($firstType !== null) {
                $this->redirect(route('instruments.types.show', [
                    'instrument' => $this->instrumentId,
                    'instrumentType' => $firstType->instrument_type_id,
                    ...$this->instrumentNavigationStateQuery(),
                ]));

                return;
            }

            $this->instrumentTypeId = null;
        } else {
            $reads->instrumentType($instrumentType, $this->instrumentId);
            $this->instrumentTypeId = $instrumentType;
        }

        $this->calibrationHistoryUrl = $this->buildCalibrationHistoryUrl();
        $this->instrumentBackUrl = $this->buildInstrumentBackUrl();

        $this->currentInstrument();
        $this->loadTestProfiles();
        $this->loadStandardAssignments();
    }

    #[Computed]
    public function instrument(): Instrument
    {
        return $this->currentInstrument();
    }

    #[Computed]
    public function instrumentType(): ?InstrumentType
    {
        return $this->currentInstrumentType();
    }

    public function hydrate(): void
    {
        $this->loadTestProfiles();
        $this->loadStandardAssignments();
    }

    /**
     * @param  mixed  $view
     * @param  mixed  $data
     */
    public function rendering(mixed $view = null, mixed $data = null): void
    {
        if ($this->skipTestProfileReload) {
            $this->skipTestProfileReload = false;
            $this->loadStandardAssignments();

            return;
        }

        $this->loadTestProfiles();
        $this->loadStandardAssignments();
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function identity(): array
    {
        $type = $this->currentInstrumentType();
        $loaded = $this->currentInstrument();

        return [
            ['label' => 'Instrument Name', 'value' => $this->display($loaded->instrument_name)],
            ['label' => 'Status', 'value' => $loaded->is_active ? 'Active' : 'Inactive'],
            ['label' => 'Location', 'value' => $this->display($loaded->detailLocation?->location?->location_name)],
            ['label' => 'Detail Location', 'value' => $this->display($loaded->detailLocation?->detail_location_name)],
            ['label' => 'Type', 'value' => $this->display($type?->type_name)],
            ['label' => 'Serial Number', 'value' => $this->display($loaded->serial_number)],
            ['label' => 'Asset Number', 'value' => $this->display($type?->asset_number)],
            ['label' => 'Brand', 'value' => $this->display($type?->brand)],
            ['label' => 'Model', 'value' => $this->display($type?->model)],
            ['label' => 'Max Capacity', 'value' => $this->measurement($type?->max_capacity, $type?->max_capacity_unit)],
            ['label' => 'Resolution', 'value' => $this->measurement($type?->resolution, $type?->resolution_unit)],
        ];
    }

    public function startEditingIdentity(): void
    {
        $this->authorizeMasterDataManage();

        $instrument = $this->currentInstrument();
        $type = $this->currentInstrumentType();

        $this->editInstrumentName = (string) $instrument->instrument_name;
        $this->editIsActive = (bool) ($instrument->is_active ?? true);
        $this->editInstrumentType = (string) ($type?->type_name ?? '');
        $this->editSerialNumber = (string) ($instrument->serial_number ?? '');
        $this->editDetailLocationId = $instrument->detail_location_id !== null ? (int) $instrument->detail_location_id : null;
        $this->editAssetNumber = (string) ($type?->asset_number ?? '');
        $this->editBrand = (string) ($type?->brand ?? '');
        $this->editModel = (string) ($type?->model ?? '');
        $this->editMaxCapacity = (string) ($type?->max_capacity ?? '');
        $this->editMaxCapacityUnit = (string) ($type?->max_capacity_unit ?? '');
        $this->editResolution = (string) ($type?->resolution ?? '');
        $this->editResolutionUnit = (string) ($type?->resolution_unit ?? '');
        $this->editingIdentity = true;
        $this->resetValidation();
    }

    public function cancelEditingIdentity(): void
    {
        $this->editingIdentity = false;
        $this->resetIdentityEditor();
        $this->resetValidation();
    }

    public function prepareIdentityUpdate(): void
    {
        $this->authorizeMasterDataManage();

        $this->validateIdentity();

        $this->dispatch(
            'instruments-desk-confirm-identity-update',
            componentId: $this->getId(),
            instrumentName: $this->editInstrumentName,
        );
    }

    /**
     * @return array{saved: bool, validation?: bool, message?: string}
     */
    public function saveIdentity(): array
    {
        $this->authorizeMasterDataManage();

        try {
            $this->validateIdentity();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return ['saved' => false, 'validation' => true];
        }

        try {
            $connection = app(CalibrationHttpConnection::class)->resolve();
            $connection->transaction(function () use ($connection): void {
                $instrument = $connection->table('instrument')
                    ->where('instrument_id', $this->instrumentId)
                    ->lockForUpdate()
                    ->first();
                $type = $this->instrumentTypeId === null
                    ? null
                    : $connection->table('instrument_type')
                        ->where('instrument_type_id', $this->instrumentTypeId)
                        ->where('instrument_id', $this->instrumentId)
                        ->lockForUpdate()
                        ->first();

                if ($instrument === null || ($this->instrumentTypeId !== null && $type === null)) {
                    throw new \RuntimeException('The instrument identity could not be found.');
                }

                if ($this->editDetailLocationId !== null
                    && ! $connection->table('detail_location')
                        ->where('detail_location_id', $this->editDetailLocationId)
                        ->exists()) {
                    throw ValidationException::withMessages([
                        'editDetailLocationId' => 'The selected detail location could not be found.',
                    ]);
                }

                $connection->table('instrument')
                    ->where('instrument_id', $this->instrumentId)
                    ->update([
                        'instrument_name' => trim($this->editInstrumentName),
                        'is_active' => $this->editIsActive,
                        'serial_number' => $this->nullableText($this->editSerialNumber),
                        'detail_location_id' => $this->editDetailLocationId,
                    ]);

                if ($type !== null) {
                    $connection->table('instrument_type')
                        ->where('instrument_type_id', $this->instrumentTypeId)
                        ->where('instrument_id', $this->instrumentId)
                        ->update([
                            'type_name' => trim($this->editInstrumentType),
                            'asset_number' => $this->nullableText($this->editAssetNumber),
                            'brand' => $this->nullableText($this->editBrand),
                            'model' => $this->nullableText($this->editModel),
                            'max_capacity' => $this->nullableText($this->editMaxCapacity),
                            'max_capacity_unit' => $this->nullableText($this->editMaxCapacityUnit),
                            'resolution' => $this->nullableText($this->editResolution),
                            'resolution_unit' => $this->nullableText($this->editResolutionUnit),
                        ]);
                }
            });
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return ['saved' => false, 'validation' => true];
        } catch (QueryException|\RuntimeException) {
            return [
                'saved' => false,
                'message' => 'The instrument identity could not be saved. Please try again.',
            ];
        }

        $this->loadedInstrument?->setAttribute('instrument_name', trim($this->editInstrumentName));
        $this->loadedInstrument?->setAttribute('is_active', $this->editIsActive);
        $this->loadedInstrumentType?->setAttribute('type_name', trim($this->editInstrumentType));
        $this->loadedInstrument?->setAttribute('serial_number', $this->nullableText($this->editSerialNumber));
        $this->loadedInstrument?->setAttribute('detail_location_id', $this->editDetailLocationId);
        $this->loadedInstrumentType?->setAttribute('asset_number', $this->nullableText($this->editAssetNumber));
        $this->loadedInstrumentType?->setAttribute('brand', $this->nullableText($this->editBrand));
        $this->loadedInstrumentType?->setAttribute('model', $this->nullableText($this->editModel));
        $this->loadedInstrumentType?->setAttribute('max_capacity', $this->nullableText($this->editMaxCapacity));
        $this->loadedInstrumentType?->setAttribute('max_capacity_unit', $this->nullableText($this->editMaxCapacityUnit));
        $this->loadedInstrumentType?->setAttribute('resolution', $this->nullableText($this->editResolution));
        $this->loadedInstrumentType?->setAttribute('resolution_unit', $this->nullableText($this->editResolutionUnit));

        $this->editingIdentity = false;
        $this->resetIdentityEditor();
        $this->resetValidation();
        $this->loadedInstrument = null;
        $this->currentInstrument();
        $this->skipTestProfileReload = true;

        return ['saved' => true];
    }

    /**
     * @return Collection<int, DetailLocation>
     */
    public function detailLocations(): Collection
    {
        return DetailLocation::on($this->readConnectionName())
            ->with('location')
            ->orderBy('location_id')
            ->orderBy('detail_location_name')
            ->get([
                'detail_location_id',
                'location_id',
                'detail_location_name',
            ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function measurementUnitGroups(): array
    {
        return [
            'Length / Dimension' => ['mm', 'cm', 'm', 'µm'],
            'Mass / Weight' => ['mg', 'g', 'kg'],
            'Temperature / Humidity' => ['°C', '°F', '%RH'],
            'Pressure' => ['Pa', 'kPa', 'bar', 'mbar', 'mmWG'],
            'Other' => ['%', 's', 'min', 'rpm', 'V', 'mA'],
        ];
    }

    public function isKnownMeasurementUnit(?string $unit): bool
    {
        if (! filled($unit)) {
            return true;
        }

        foreach ($this->measurementUnitGroups() as $units) {
            if (in_array($unit, $units, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return LengthAwarePaginator<int, array{id: int, date: string, due: string, status: string|null, remarks: string}>
     */
    #[Computed]
    public function history(): LengthAwarePaginator
    {
        $query = $this->currentInstrument()->calibrations()
            ->completed()
            ->select([
                'calibration_id',
                'instrument_id',
                'calibration_date',
                'calibration_due',
                'remarks',
            ])
            ->orderByRaw('case when calibration_date is null then 1 else 0 end')
            ->orderByDesc('calibration_date')
            ->orderByDesc('calibration_id');

        return $this->paginateWithValidPage(
            fn (int $page, int $total): LengthAwarePaginator => (clone $query)->paginate(
                5,
                ['*'],
                'page',
                $page,
                $total,
            ),
            fn (): int => (clone $query)->getCountForPagination(),
            5,
        )
            ->through(fn (Calibration $calibration): array => [
                'id' => $calibration->calibration_id,
                'date' => $calibration->calibration_date?->format('Y-m-d') ?? '—',
                'due' => $calibration->calibration_due?->format('Y-m-d') ?? '—',
                'status' => $this->status($calibration),
                'remarks' => $this->display($calibration->remarks),
            ]);
    }

    private function status(Calibration $calibration): ?string
    {
        if ($calibration->calibration_due === null) {
            return null;
        }

        if (today()->greaterThan($calibration->calibration_due->copy()->startOfDay())) {
            return 'Overdue';
        }

        return 'On Track';
    }

    /**
     * @return Collection<int, InstrumentTypeStandardAssignment>
     */
    public function assignedStandards(): Collection
    {
        $type = $this->currentInstrumentType();

        if ($type === null) {
            return new Collection;
        }

        return $type->relationLoaded('standardAssignments')
            ? $type->standardAssignments
            : new Collection;
    }

    /**
     * @return array{type: string, asset: string}
     */
    public function standardMeta(Instrument $instrument): array
    {
        $type = $instrument->instrumentTypes->sortBy('instrument_type_id')->first();

        return [
            'type' => filled($type?->type_name) ? (string) $type->type_name : '—',
            'asset' => filled($type?->asset_number) ? (string) $type->asset_number : '—',
        ];
    }

    public function defaultDisplay(?string $range, ?string $unit): string
    {
        $parts = array_values(array_filter([
            filled($range) ? $range : null,
            filled($unit) ? $unit : null,
        ], fn (?string $part): bool => $part !== null));

        return $parts === [] ? '—' : implode(' ', $parts);
    }

    private function loadStandardAssignments(): void
    {
        $type = $this->currentInstrumentType();

        if ($type === null || ! Schema::connection($this->readConnectionName())->hasTable('instrument_type_standard_assignment')) {
            return;
        }

        $type->load([
            'standardAssignments' => function (HasMany $query): void {
                $query
                    ->select([
                        'instrument_type_standard_assignment_id',
                        'instrument_type_id',
                        'standard_id',
                        'standard_instrument_id',
                        'assignment_order',
                        'default_range',
                        'default_unit',
                    ])
                    ->orderBy('assignment_order')
                    ->orderBy('instrument_type_standard_assignment_id');
            },
            'standardAssignments.standard' => function (BelongsTo $query): void {
                $query->select([
                    'standard_id',
                    'standard_code',
                    'instrument_name',
                    'type_specification',
                    'serial_number',
                ]);
            },
        ]);
    }

    private function display(mixed $value): string
    {
        return filled($value) ? (string) $value : '—';
    }

    private function measurement(mixed $value, mixed $unit): string
    {
        if (! filled($value)) {
            return '—';
        }

        $amount = (string) $value;

        if (is_numeric($amount) && str_contains($amount, '.')) {
            $amount = rtrim(rtrim($amount, '0'), '.');
            $amount = $amount === '' || $amount === '-' ? '0' : $amount;
        }

        return filled($unit) ? $amount.' '.$unit : $amount;
    }

    private function currentInstrument(): Instrument
    {
        if ($this->loadedInstrument instanceof Instrument
            && (int) $this->loadedInstrument->getKey() === $this->instrumentId) {
            return $this->loadedInstrument;
        }

        $instrument = app(CalibrationSessionHttpRead::class)->instrument($this->instrumentId);
        $instrument->load([
            'detailLocation:detail_location_id,location_id,detail_location_name',
            'detailLocation.location:location_id,location_name',
        ]);
        $this->loadedInstrument = $instrument;

        return $instrument;
    }

    private function currentInstrumentType(): ?InstrumentType
    {
        if ($this->instrumentTypeId === null) {
            return null;
        }

        if ($this->loadedInstrumentType instanceof InstrumentType
            && (int) $this->loadedInstrumentType->getKey() === $this->instrumentTypeId) {
            return $this->loadedInstrumentType;
        }

        $this->loadedInstrumentType = app(CalibrationSessionHttpRead::class)
            ->instrumentType($this->instrumentTypeId, $this->instrumentId);

        return $this->loadedInstrumentType;
    }

    private function buildInstrumentBackUrl(): string
    {
        return route('instruments.index', $this->instrumentNavigationStateQuery());
    }

    private function buildCalibrationHistoryUrl(): string
    {
        if ($this->instrumentTypeId === null) {
            return route('calibrations.index', ['tab' => 'history']);
        }

        $token = app(NavigationStateStore::class)->create(
            NavigationStateStore::CONTEXT_HISTORY,
            [
                'tab' => 'history',
                'year' => CalibrationAnnualOverview::defaultYear((int) today()->year),
                'status' => 'all',
                'instrument_id' => $this->instrumentId,
                'instrument_type_id' => $this->instrumentTypeId,
                'search' => '',
                'per_page' => 10,
                'page' => 1,
            ],
        );

        return route('calibrations.index', [
            'tab' => 'history',
            'history_state' => $token,
        ]);
    }

    private function validateNavigationState(): void
    {
        if (! is_string($this->navigationState)
            || app(NavigationStateStore::class)->resolve(
                $this->navigationState,
                NavigationStateStore::CONTEXT_INSTRUMENTS,
            ) === null) {
            $this->navigationState = null;
        }
    }

    /**
     * @return array{nav_state: string}
     */
    private function instrumentNavigationStateQuery(): array
    {
        return is_string($this->navigationState) && $this->navigationState !== ''
            ? ['nav_state' => $this->navigationState]
            : [];
    }

    private function readConnectionName(): string
    {
        return app(CalibrationSessionHttpRead::class)->connectionName();
    }

    private function validateIdentity(): void
    {
        $this->validate([
            'editInstrumentName' => ['required', 'string', 'max:150'],
            'editIsActive' => ['required', 'boolean'],
            'editInstrumentType' => ['required', 'string', 'max:150'],
            'editSerialNumber' => ['nullable', 'string', 'max:255'],
            'editDetailLocationId' => ['nullable', 'integer'],
            'editAssetNumber' => ['nullable', 'string', 'max:255'],
            'editBrand' => ['nullable', 'string', 'max:255'],
            'editModel' => ['nullable', 'string', 'max:255'],
            'editMaxCapacity' => ['nullable', 'numeric', 'min:0'],
            'editMaxCapacityUnit' => ['nullable', 'string', 'max:50'],
            'editResolution' => ['nullable', 'numeric', 'min:0'],
            'editResolutionUnit' => ['nullable', 'string', 'max:50'],
        ], [
            'editInstrumentName.required' => 'Instrument Name is required.',
            'editInstrumentType.required' => 'Type is required.',
            'editMaxCapacity.numeric' => 'Max Capacity must be a number.',
            'editResolution.numeric' => 'Resolution must be a number.',
        ]);
    }

    private function nullableText(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function resetIdentityEditor(): void
    {
        $this->reset(
            'editInstrumentName',
            'editIsActive',
            'editInstrumentType',
            'editSerialNumber',
            'editDetailLocationId',
            'editAssetNumber',
            'editBrand',
            'editModel',
            'editMaxCapacity',
            'editMaxCapacityUnit',
            'editResolution',
            'editResolutionUnit',
        );
    }
};
?>

<div
    class="px-4 py-8 sm:px-6 lg:px-10"
    data-instrument-detail-page
    data-component-id="{{ $this->getId() }}"
    x-data="{
        editingIdentity: $wire.entangle('editingIdentity'),
        requestCloseIdentityModal() {
            window.instrumentsDeskNotifications.identityDiscardConfirmation({ componentId: $root.dataset.componentId });
        },
    }"
    x-on:keydown.escape.window="if (editingIdentity) requestCloseIdentityModal()"
    x-init="$watch('editingIdentity', (open) => $nextTick(() => open ? $refs.editIdentityName?.focus() : $refs.editIdentityButton?.focus()))"
>
    <div class="mx-auto flex max-w-[1760px] flex-col gap-6 xl:gap-8">
        <a href="{{ $this->instrumentBackUrl !== '' ? $this->instrumentBackUrl : route('instruments.index') }}" class="ui-button-outline w-fit gap-2" data-instrument-detail-back>
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                </svg>
                Back to instruments
        </a>

        <header data-instrument-detail-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] px-5 py-6 text-white shadow-[0_22px_44px_-28px_rgb(20_38_63/0.8)] sm:px-7 sm:py-7">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-100/75">Instrument Detail</p>
            <h1 class="mt-2 break-words text-2xl font-semibold tracking-tight sm:text-3xl">{{ $this->currentInstrument()->instrument_name }}</h1>
            @php
                $instrument = $this->currentInstrument();
                $instrumentType = $this->currentInstrumentType();
                $locationParts = collect([
                    $instrument->detailLocation?->location?->location_name,
                    $instrument->detailLocation?->detail_location_name,
                ])->filter(fn ($value) => filled($value));
                $metadataItems = collect([
                    $instrumentType?->type_name,
                    filled($instrument->serial_number) ? 'Serial No. '.$instrument->serial_number : null,
                    $locationParts->isNotEmpty() ? $locationParts->implode(' / ') : null,
                ])->filter(fn ($value) => filled($value));
            @endphp
            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-blue-100/80" aria-label="Instrument metadata">
                @foreach ($metadataItems as $metadataItem)
                    @if (! $loop->first)
                        <span class="text-blue-200/60" aria-hidden="true">·</span>
                    @endif
                    <span class="break-words">{{ $metadataItem }}</span>
                @endforeach
            </div>
        </header>

        <section data-instrument-detail-panel class="ui-card overflow-hidden" aria-labelledby="instrument-identity-heading">
            <div class="flex flex-col gap-3 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="instrument-identity-heading" class="text-base font-semibold tracking-tight text-navy">Instrument Identity</h2>
                @can('masterdata.manage')
                    <button
                        x-ref="editIdentityButton"
                        type="button"
                        wire:click="startEditingIdentity"
                        class="ui-button-export gap-2"
                    >
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="2" />
                            <circle cx="8" cy="11" r="2" />
                            <path stroke-linecap="round" d="M5.5 16c.7-1.4 1.6-2 2.5-2s1.8.6 2.5 2M13 9h5M13 13h5M13 16h3" />
                        </svg>
                        <span>Manage Identity</span>
                    </button>
                @endcan
            </div>

            <dl class="instrument-detail-identity-grid grid gap-x-0 gap-y-0 px-5 py-5 sm:grid-cols-2 md:grid-cols-3 2xl:grid-cols-4">
                @foreach ($this->identity() as $field)
                    <div wire:key="identity-{{ $field['label'] }}" class="px-3 py-3">
                        <dt class="text-xs font-medium text-muted">{{ $field['label'] }}</dt>
                        <dd class="mt-1 break-words text-sm font-medium text-navy">{{ $field['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section data-instrument-detail-panel class="ui-card overflow-hidden" aria-labelledby="test-components-heading">
            <div class="flex flex-col gap-3 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="test-components-heading" class="text-base font-semibold tracking-tight text-navy">Test Components</h2>
                @can('masterdata.manage')
                @if ($this->currentInstrumentType() !== null)
                    <a href="{{ route('instruments.types.test-components', ['instrument' => $this->instrumentId, 'instrumentType' => $this->instrumentTypeId]) }}" class="ui-button-export gap-2">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
                            <path stroke-linecap="round" d="M8 4v4M16 10v4M10 16v4" />
                        </svg>
                        <span>Manage Test Components</span>
                    </a>
                @endif
                @endcan
            </div>

            @if ($this->currentInstrumentType() === null || $this->currentInstrumentType()->testProfiles->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No test components found.</p>
            @else
                <div class="flex flex-col gap-6 px-5 pb-5">
                    @foreach ($this->currentInstrumentType()->testProfiles as $profile)
                        @php($heading = $this->profileHeading($profile))
                        <div wire:key="test-profile-{{ $profile->test_profile_id }}" class="flex flex-col gap-3">
                            @if ($heading !== null)
                                <h3 @class([
                                    'text-sm font-semibold text-navy' => ! $heading['missing'],
                                    'text-sm font-medium text-muted' => $heading['missing'],
                                ])>{{ $heading['text'] }}</h3>
                            @endif
                            @if ($this->testTableIsUnpublished($profile))
                                <p class="text-sm text-muted">This test table has not been published yet.</p>
                            @endif

                            @if ($profile->testColumns->isNotEmpty())
                                <div class="overflow-x-auto">
                                    <table class="management-table w-full min-w-[720px]">
                                        <thead>
                                            <tr>
                                                @foreach ($profile->testColumns as $column)
                                                    <th scope="col" wire:key="test-column-{{ $column->test_column_id }}" class="px-5 py-3 font-medium">
                                                        {{ $column->column_label }}
                                                        @if (filled($column->unit))
                                                            <span class="font-normal text-navy/60">({{ $column->unit }})</span>
                                                        @endif
                                                    </th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($profile->testPoints as $point)
                                                <tr wire:key="test-point-{{ $point->test_point_id }}">
                                                    @foreach ($profile->testColumns as $column)
                                                        <td wire:key="test-cell-{{ $point->test_point_id }}-{{ $column->test_column_id }}" @class([
                                                            'px-5 py-3.5 text-navy',
                                                            'tabular-nums' => $column->data_type === 'numeric',
                                                        ])>{{ $this->templateCell($point, $column) }}</td>
                                                    @endforeach
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ $profile->testColumns->count() }}" class="px-5 py-4 text-sm text-navy/70">No test points yet.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @elseif ($profile->testPoints->isEmpty())
                                <p class="text-sm font-semibold text-navy">{{ $profile->profile_name }}</p>
                                <p class="py-4 text-sm text-navy/70">No test points yet.</p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="management-table w-full min-w-[720px]">
                                        <thead>
                                            <tr>
                                                <th scope="col" class="px-5 py-3 font-medium">Point</th>
                                                <th scope="col" class="px-5 py-3 font-medium">Nominal</th>
                                                <th scope="col" class="px-5 py-3 font-medium">Unit</th>
                                                <th scope="col" class="px-5 py-3 font-medium">+Tol</th>
                                                <th scope="col" class="px-5 py-3 font-medium">-Tol</th>
                                                <th scope="col" class="px-5 py-3 font-medium">Description</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($profile->testPoints as $point)
                                                <tr wire:key="test-point-{{ $point->test_point_id }}">
                                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ $point->point_order }}</td>
                                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ filled($point->nominal_value) ? $point->nominal_value : '—' }}</td>
                                                    <td class="px-5 py-3.5 text-navy">{{ filled($point->unit) ? $point->unit : '—' }}</td>
                                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ filled($point->tolerance_plus) ? $point->tolerance_plus : '—' }}</td>
                                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ filled($point->tolerance_minus) ? $point->tolerance_minus : '—' }}</td>
                                                    <td class="px-5 py-3.5 text-navy">{{ filled($point->description) ? $point->description : '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="grid items-start gap-6 2xl:grid-cols-[3fr_2fr]">
        <section data-instrument-detail-panel class="ui-card overflow-hidden" aria-labelledby="standards-used-heading">
            <div class="flex flex-col gap-3 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="standards-used-heading" class="text-base font-semibold tracking-tight text-navy">Standard(s) Used</h2>
                @can('masterdata.manage')
                @if ($this->currentInstrumentType() !== null)
                    <a href="{{ route('instruments.types.standards', ['instrument' => $this->instrumentId, 'instrumentType' => $this->instrumentTypeId]) }}" class="ui-button-export gap-2">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 19.5 15-15a2.12 2.12 0 0 1 3 3l-15 15a2.12 2.12 0 0 1-3-3Z" />
                            <path stroke-linecap="round" d="m14 7 3 3m-6 1 3 3m-6 1 3 3" />
                        </svg>
                        <span>Manage Standards</span>
                    </a>
                @endif
                @endcan
            </div>

            @if ($this->assignedStandards()->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No standards assigned.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="management-table w-full min-w-[640px]">
                        <thead>
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">No.</th>
                                <th scope="col" class="px-5 py-3 font-medium">Instrument Name</th>
                                <th scope="col" class="px-5 py-3 font-medium">Type / Specification</th>
                                <th scope="col" class="px-5 py-3 font-medium">Serial Number</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->assignedStandards() as $assignment)
                                <tr wire:key="detail-standard-{{ $assignment->instrument_type_standard_assignment_id }}">
                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ $assignment->assignment_order }}</td>
                                    <td class="px-5 py-3.5 font-medium text-navy">{{ filled($assignment->instrumentName()) ? $assignment->instrumentName() : '—' }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ filled($assignment->typeSpecification()) ? $assignment->typeSpecification() : '—' }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ filled($assignment->serialNumber()) ? $assignment->serialNumber() : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section data-instrument-detail-panel class="ui-card overflow-hidden" aria-labelledby="calibration-history-heading">
            <div class="flex flex-col gap-3 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 id="calibration-history-heading" class="text-base font-semibold tracking-tight text-navy">Calibration History</h2>
                @if ($this->currentInstrumentType() !== null)
                    <a
                        href="{{ $calibrationHistoryUrl }}"
                        class="ui-button-export shrink-0 gap-2"
                    >
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 1 0 3-6.7" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4v5h5" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />
                        </svg>
                        <span>View All</span>
                    </a>
                @endif
            </div>

            @if ($this->history->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No calibration history found.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="management-table w-full min-w-[560px]">
                        <thead>
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Calibration Date</th>
                                <th scope="col" class="px-5 py-3 font-medium">Calibration Due</th>
                                <th scope="col" class="px-5 py-3 font-medium">Status</th>
                                <th scope="col" class="px-5 py-3 font-medium">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->history as $calibration)
                                <tr wire:key="calibration-{{ $calibration['id'] }}">
                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ $calibration['date'] }}</td>
                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ $calibration['due'] }}</td>
                                    <td class="px-5 py-3.5">
                                        @if ($calibration['status'] === null)
                                            <span class="text-navy/70">—</span>
                                        @else
                                            <x-status-badge :status="$calibration['status']" />
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-navy">{{ $calibration['remarks'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($this->history->hasPages())
                    <div class="px-5 py-4">
                        {{ $this->history->links() }}
                    </div>
                @endif
            @endif
        </section>
        </div>
    </div>

    <div
        x-cloak
        x-show="editingIdentity"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-[160ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 motion-reduce:transition-none sm:items-center"
        role="presentation"
        x-on:click.self="requestCloseIdentityModal()"
    >
        <div
            x-show="editingIdentity"
            x-transition:enter="transition ease-out duration-[220ms]"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-[160ms]"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-2 opacity-0"
            class="w-full max-w-4xl overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_-24px_rgb(15_23_42/0.42)] motion-reduce:transition-none"
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-identity-modal-heading"
            data-identity-modal
            x-on:click.stop
        >
            <x-modal-header icon="pencil" variant="light">
                <x-slot:title>
                    <h2 id="edit-identity-modal-heading" class="text-base font-semibold tracking-tight text-navy">Edit Instrument Identity</h2>
                </x-slot:title>
                <x-slot:subtitle>
                    <p class="mt-1 text-sm text-muted">Update instrument and type details.</p>
                </x-slot:subtitle>
                <x-slot:close>
                    <button type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-xl leading-none text-muted transition-colors hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none" aria-label="Close" x-on:click="requestCloseIdentityModal()">&times;</button>
                </x-slot:close>
            </x-modal-header>

            <form wire:submit="prepareIdentityUpdate" class="max-h-[calc(100vh-9rem)] overflow-y-auto px-5 py-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="edit-identity-name" class="ui-label">Instrument Name <span class="text-red-700">*</span></label>
                        <input x-ref="editIdentityName" id="edit-identity-name" data-identity-field data-initial-value="{{ $this->editInstrumentName }}" wire:model="editInstrumentName" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editInstrumentName') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-serial" class="ui-label">Serial Number</label>
                        <input id="edit-identity-serial" data-identity-field data-initial-value="{{ $this->editSerialNumber }}" wire:model="editSerialNumber" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editSerialNumber') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-status" class="ui-label">Instrument Status</label>
                        <select id="edit-identity-status" data-identity-field data-initial-value="{{ $this->editIsActive ? '1' : '0' }}" wire:model="editIsActive" class="ui-input mt-1">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                        @error('editIsActive') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-location" class="ui-label">Location / Detail Location</label>
                        <select id="edit-identity-location" data-identity-field data-initial-value="{{ $this->editDetailLocationId ?? '' }}" wire:model="editDetailLocationId" class="ui-input mt-1">
                            <option value="">No location</option>
                            @foreach ($this->detailLocations() as $detailLocation)
                                <option value="{{ $detailLocation->detail_location_id }}">
                                    {{ $detailLocation->location?->location_name }} / {{ $detailLocation->detail_location_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('editDetailLocationId') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="ui-label">Type</label>
                        <input id="edit-identity-type" data-identity-field data-initial-value="{{ $this->editInstrumentType }}" wire:model="editInstrumentType" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editInstrumentType') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-asset" class="ui-label">Asset Number</label>
                        <input id="edit-identity-asset" data-identity-field data-initial-value="{{ $this->editAssetNumber }}" wire:model="editAssetNumber" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editAssetNumber') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-brand" class="ui-label">Brand</label>
                        <input id="edit-identity-brand" data-identity-field data-initial-value="{{ $this->editBrand }}" wire:model="editBrand" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editBrand') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-model" class="ui-label">Model</label>
                        <input id="edit-identity-model" data-identity-field data-initial-value="{{ $this->editModel }}" wire:model="editModel" type="text" class="ui-input mt-1" autocomplete="off">
                        @error('editModel') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-capacity" class="ui-label">Max Capacity</label>
                        <input id="edit-identity-capacity" data-identity-field data-initial-value="{{ $this->editMaxCapacity }}" wire:model="editMaxCapacity" type="number" min="0" step="any" class="ui-input mt-1">
                        @error('editMaxCapacity') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-capacity-unit" class="ui-label">Max Capacity Unit</label>
                        <select id="edit-identity-capacity-unit" data-identity-field data-initial-value="{{ $this->editMaxCapacityUnit }}" wire:model="editMaxCapacityUnit" class="ui-input mt-1">
                            <option value="">No Unit</option>
                            @foreach ($this->measurementUnitGroups() as $group => $units)
                                <optgroup label="{{ $group }}">
                                    @foreach ($units as $unit)
                                        <option value="{{ $unit }}">{{ $unit }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                            @if (! $this->isKnownMeasurementUnit($this->editMaxCapacityUnit))
                                <option value="{{ $this->editMaxCapacityUnit }}">Saved unit: {{ $this->editMaxCapacityUnit }}</option>
                            @endif
                        </select>
                        @error('editMaxCapacityUnit') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-resolution" class="ui-label">Resolution</label>
                        <input id="edit-identity-resolution" data-identity-field data-initial-value="{{ $this->editResolution }}" wire:model="editResolution" type="number" min="0" step="any" class="ui-input mt-1">
                        @error('editResolution') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="edit-identity-resolution-unit" class="ui-label">Resolution Unit</label>
                        <select id="edit-identity-resolution-unit" data-identity-field data-initial-value="{{ $this->editResolutionUnit }}" wire:model="editResolutionUnit" class="ui-input mt-1">
                            <option value="">No Unit</option>
                            @foreach ($this->measurementUnitGroups() as $group => $units)
                                <optgroup label="{{ $group }}">
                                    @foreach ($units as $unit)
                                        <option value="{{ $unit }}">{{ $unit }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                            @if (! $this->isKnownMeasurementUnit($this->editResolutionUnit))
                                <option value="{{ $this->editResolutionUnit }}">Saved unit: {{ $this->editResolutionUnit }}</option>
                            @endif
                        </select>
                        @error('editResolutionUnit') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="-mx-5 -mb-5 mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                    <button type="button" class="ui-button-secondary" x-on:click="requestCloseIdentityModal()">Cancel</button>
                    <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="prepareIdentityUpdate">Save Identity</button>
                </div>
            </form>
        </div>
    </div>
</div>
