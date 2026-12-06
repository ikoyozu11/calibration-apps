<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Livewire\Concerns\ManagesTestComponents;
use App\Models\Instrument;
use App\Models\InstrumentType;
use App\Models\TestProfile;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    use ManagesTestComponents;

    #[Locked]
    public int $instrumentId = 0;

    #[Locked]
    public int $instrumentTypeId = 0;

    private ?Instrument $loadedInstrument = null;

    private ?InstrumentType $loadedInstrumentType = null;

    public function mount(int $instrument, int $instrumentType): void
    {
        Gate::authorize(ApplicationCapability::MasterdataView->value);
        $this->instrumentId = $instrument;
        $this->instrumentTypeId = $instrumentType;
        $this->currentInstrument();
        $this->currentInstrumentType();
        $this->reloadManagedProfiles();
    }

    #[Computed]
    public function instrument(): Instrument
    {
        return $this->currentInstrument();
    }

    #[Computed]
    public function instrumentType(): InstrumentType
    {
        return $this->currentInstrumentType();
    }

    public function hydrate(): void
    {
        $this->reloadManagedProfiles();
    }

    /**
     * @param  mixed  $view
     * @param  mixed  $data
     */
    public function rendering(mixed $view = null, mixed $data = null): void
    {
        $this->reloadManagedProfiles();
    }

    public function selectedProfile(): ?TestProfile
    {
        if ($this->selectedProfileId === null) {
            return null;
        }

        return $this->currentInstrumentType()->testProfiles->first(
            fn (TestProfile $profile): bool => (int) $profile->test_profile_id === (int) $this->selectedProfileId,
        );
    }

    private function currentInstrument(): Instrument
    {
        if ($this->loadedInstrument instanceof Instrument
            && (int) $this->loadedInstrument->getKey() === $this->instrumentId) {
            return $this->loadedInstrument;
        }

        $this->loadedInstrument = app(CalibrationSessionHttpRead::class)->instrument($this->instrumentId);

        return $this->loadedInstrument;
    }

    private function currentInstrumentType(): InstrumentType
    {
        if ($this->loadedInstrumentType instanceof InstrumentType
            && (int) $this->loadedInstrumentType->getKey() === $this->instrumentTypeId) {
            return $this->loadedInstrumentType;
        }

        $this->loadedInstrumentType = app(CalibrationSessionHttpRead::class)
            ->instrumentType($this->instrumentTypeId, $this->instrumentId);

        return $this->loadedInstrumentType;
    }
};
?>

<div
    data-test-components-page
    class="px-4 py-8 sm:px-6 lg:px-10"
    x-data="{
        addingTestTable: $wire.entangle('addingTestTable'),
        archivedTablesOpen: false,
        addingTestRow: $wire.entangle('addingTestRow'),
        editingProfileId: $wire.entangle('editingProfileId'),
        managingColumnsProfileId: $wire.entangle('managingColumnsProfileId'),
        editingRowProfileId: $wire.entangle('editingRowProfileId'),
        editingPointId: $wire.entangle('editingPointId'),
    }"
>
    @php($profile = $this->selectedProfile())
    <div class="mx-auto flex max-w-[1760px] flex-col gap-6 xl:gap-8">
        <div>
            <a href="{{ route('instruments.types.show', ['instrument' => $this->instrumentId, 'instrumentType' => $this->instrumentTypeId]) }}" class="ui-button-outline w-fit gap-2">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                </svg>
                Back to instrument detail
            </a>
        </div>

        <header data-test-components-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] px-5 py-6 text-white shadow-[0_18px_36px_-24px_rgb(20_38_63/0.85)] sm:px-8 sm:py-7">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-100/75">Test Components</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">Manage Test Components</h1>
            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-blue-100/85">
                @if (filled($this->currentInstrument()->instrument_name))
                    <span class="min-w-0 break-words">{{ $this->currentInstrument()->instrument_name }}</span>
                @endif
                @if (filled($this->currentInstrument()->instrument_name) && filled($this->currentInstrumentType()->type_name))
                    <span class="text-blue-200/70" aria-hidden="true">·</span>
                @endif
                @if (filled($this->currentInstrumentType()->type_name))
                    <span class="min-w-0 break-words">{{ $this->currentInstrumentType()->type_name }}</span>
                @endif
            </div>
        </header>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(260px,300px)_minmax(0,1fr)]">
            <section data-test-components-panel class="ui-card min-w-0 overflow-hidden" aria-labelledby="test-tables-heading">
            <aside aria-label="Test tables">
                <div class="flex flex-col gap-3 px-5 py-4">
                    <h2 id="test-tables-heading" class="text-base font-semibold tracking-tight text-navy">Test Tables</h2>
                    @can('masterdata.manage')
                    <button type="button" x-on:click="addingTestTable = true; editingProfileId = null" wire:click="startAddingTestTable" class="ui-button-export w-full gap-2">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                        <span>Add Test Table</span>
                    </button>
                    @endcan
            </div>

                @if ($this->activeTestProfiles()->isEmpty() && $this->archivedTestProfiles()->isEmpty())
                    <p class="px-5 py-8 text-sm text-navy/70">No test tables yet.</p>
            @else
                    @if ($this->activeTestProfiles()->isNotEmpty())
                    <ul class="flex flex-col gap-1 px-3 pb-5">
                        @foreach ($this->activeTestProfiles() as $sidebarProfile)
                            <li wire:key="sidebar-profile-{{ $sidebarProfile->test_profile_id }}">
                                <button
                                    type="button"
                                    wire:click="selectProfile({{ $sidebarProfile->test_profile_id }})"
                                    @class([
                                        'relative flex w-full flex-col rounded-lg border px-3 py-3 text-left transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                                        'pl-4' => (int) $selectedProfileId === (int) $sidebarProfile->test_profile_id,
                                        'border-brand/25 bg-[#edf4fa] text-navy' => (int) $selectedProfileId === (int) $sidebarProfile->test_profile_id,
                                        'border-transparent text-navy/80 hover:bg-[#f3f7fb]' => (int) $selectedProfileId !== (int) $sidebarProfile->test_profile_id,
                                    ])
                                >
                                    <span @class([
                                        'absolute inset-y-2 left-0.5 w-0.5 rounded-full bg-brand',
                                        'hidden' => (int) $selectedProfileId !== (int) $sidebarProfile->test_profile_id,
                                    ]) aria-hidden="true"></span>
                                    @php($sidebarVersionCaption = $this->testTableVersionCaption($sidebarProfile))
                                    @php($sidebarVersionParts = $sidebarVersionCaption !== null ? preg_split('/\s+\x{00B7}\s+/u', $sidebarVersionCaption, 2) : null)
                                    @php($sidebarVersionStatus = $sidebarVersionParts[0] ?? null)
                                    <span class="text-sm font-semibold">{{ $this->testTableProfileName($sidebarProfile) }}</span>
                                    <span class="mt-1 text-xs text-muted">
                                        {{ $sidebarProfile->testColumns->count() }} columns · {{ $sidebarProfile->testPoints->count() }} rows
                                    </span>
                                    @if ($sidebarVersionParts !== null)
                                        <span class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                            <span @class([
                                                'inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-semibold',
                                                'bg-amber-50 text-due-soon' => $sidebarVersionStatus === 'Draft',
                                                'bg-emerald-50 text-on-track' => $sidebarVersionStatus === 'Active',
                                                'bg-slate-100 text-not-calibrated' => in_array($sidebarVersionStatus, ['Retired', 'Archived'], true),
                                            ])>
                                                <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                                {{ $sidebarVersionStatus }}
                                            </span>
                                            @if (isset($sidebarVersionParts[1]))
                                                <span class="text-muted">{{ $sidebarVersionParts[1] }}</span>
                                            @endif
                                        </span>
                                    @endif
                                    @if (filled($this->testTableDisplayTitle($sidebarProfile)))
                                        <span class="mt-1 text-xs text-muted">{{ $this->testTableDisplayTitle($sidebarProfile) }}</span>
                                @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    @endif
                    @if ($this->archivedTestProfiles()->isNotEmpty())
                        <div class="border-t border-white/70 px-5 pt-4 pb-5">
                            <button
                                type="button"
                                x-on:click="archivedTablesOpen = !archivedTablesOpen"
                                class="flex w-full items-center justify-between gap-3 rounded-lg px-2 py-2 text-left text-sm font-semibold tracking-tight text-navy transition hover:bg-white/50 focus-visible:outline-brand"
                                :aria-expanded="archivedTablesOpen.toString()"
                                aria-controls="archived-test-tables-list"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <svg class="size-4 shrink-0 text-navy/70" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5h5l1.5 1.75h10v9.5a1.5 1.5 0 0 1-1.5 1.5h-15a1.5 1.5 0 0 1-1.5-1.5v-10a1.25 1.25 0 0 1 1.5-1.25Z" />
                                    </svg>
                                    <span class="truncate">Archived Test Tables</span>
                                    <span class="rounded-full bg-navy/10 px-2 py-0.5 text-xs font-medium text-navy/75">{{ $this->archivedTestProfiles()->count() }}</span>
                                </span>
                                <svg class="size-4 shrink-0 text-navy/70 transition-transform duration-200 motion-reduce:transition-none" :class="archivedTablesOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                                </svg>
                            </button>
                            <ul
                                id="archived-test-tables-list"
                                x-show="archivedTablesOpen"
                                x-cloak
                                x-transition:enter="transition ease-out duration-200 motion-reduce:duration-0"
                                x-transition:enter-start="-translate-y-1 opacity-0"
                                x-transition:enter-end="translate-y-0 opacity-100"
                                x-transition:leave="transition ease-in duration-150 motion-reduce:duration-0"
                                x-transition:leave-start="translate-y-0 opacity-100"
                                x-transition:leave-end="-translate-y-1 opacity-0"
                                class="mt-2 flex flex-col gap-1 overflow-hidden motion-reduce:transition-none"
                            >
                                @foreach ($this->archivedTestProfiles() as $sidebarProfile)
                                    <li wire:key="sidebar-archived-profile-{{ $sidebarProfile->test_profile_id }}">
                                        <button
                                            type="button"
                                            wire:click="selectProfile({{ $sidebarProfile->test_profile_id }})"
                                            @class([
                                                'relative flex w-full flex-col rounded-lg border px-3 py-3 text-left transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                                                'pl-4' => (int) $selectedProfileId === (int) $sidebarProfile->test_profile_id,
                                                'border-brand/25 bg-[#edf4fa] text-navy' => (int) $selectedProfileId === (int) $sidebarProfile->test_profile_id,
                                                'border-transparent text-navy/80 hover:bg-[#f3f7fb]' => (int) $selectedProfileId !== (int) $sidebarProfile->test_profile_id,
                                            ])
                                        >
                                            <span @class([
                                                'absolute inset-y-2 left-0.5 w-0.5 rounded-full bg-brand',
                                                'hidden' => (int) $selectedProfileId !== (int) $sidebarProfile->test_profile_id,
                                            ]) aria-hidden="true"></span>
                                            @php($archivedVersionCaption = $this->testTableVersionCaption($sidebarProfile))
                                            @php($archivedVersionParts = $archivedVersionCaption !== null ? preg_split('/\s+\x{00B7}\s+/u', $archivedVersionCaption, 2) : null)
                                            <span class="text-sm font-semibold">{{ $this->testTableProfileName($sidebarProfile) }}</span>
                                            <span class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-not-calibrated">
                                                    <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                                    Archived
                                                </span>
                                                @if (isset($archivedVersionParts[1]))
                                                    <span class="text-muted">{{ $archivedVersionParts[1] }}</span>
                                                @endif
                                            </span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif
            </aside>
            </section>

            <section data-test-components-panel class="ui-card min-w-0 overflow-hidden" aria-label="Test table editor">
                @if ($profile === null)
                    <div class="px-5 py-8 text-sm text-navy/70">
                        Select a test table from the list, or add a new one.
                    </div>
                @else
                    <div class="flex flex-col gap-4 border-b border-line/80 px-5 py-5 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="text-base font-semibold tracking-tight text-navy">{{ $this->testTableProfileName($profile) }}</h3>
                            @if (filled($this->testTableDisplayTitle($profile)))
                                <p class="mt-1 text-sm text-muted">{{ $this->testTableDisplayTitle($profile) }}</p>
                            @endif
                            @php($editorVersionCaption = $this->testTableVersionCaption($profile))
                            @php($editorVersionParts = $editorVersionCaption !== null ? preg_split('/\s+\x{00B7}\s+/u', $editorVersionCaption, 2) : null)
                            @php($editorVersionStatus = $profile->isArchived() ? 'Archived' : ($editorVersionParts[0] ?? null))
                            @if ($editorVersionParts !== null)
                                <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                    <span @class([
                                        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold',
                                        'bg-amber-50 text-due-soon' => $editorVersionStatus === 'Draft',
                                        'bg-emerald-50 text-on-track' => $editorVersionStatus === 'Active',
                                        'bg-slate-100 text-not-calibrated' => in_array($editorVersionStatus, ['Retired', 'Archived'], true),
                                    ])>
                                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                        {{ $editorVersionStatus }}
                                    </span>
                                    @if (isset($editorVersionParts[1]))
                                        <span class="text-muted">{{ $editorVersionParts[1] }}</span>
                                    @endif
                                </p>
                            @endif
                            @if ($profile->isArchived())
                                <p class="mt-1 text-sm text-muted">This test table is archived and read-only.</p>
                            @elseif (! $this->canEditTestTable($profile))
                                <p class="mt-1 text-sm text-muted">This published test table is read-only.</p>
                            @endif
                            @error('testTable')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        @if ($this->canPublishTestTable($profile) || $this->canForkTestTable($profile) || $this->canEditTestTable($profile) || $this->canPermanentlyDeleteTestTable($profile) || $this->canArchiveTestTable($profile) || $this->canRestoreTestTable($profile))
                        <div class="flex flex-wrap gap-2">
                                    @if ($this->canPublishTestTable($profile))
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-profile-id="{{ $profile->test_profile_id }}"
                                            data-profile-name="{{ $this->testTableProfileName($profile) }}"
                                            data-version="{{ $this->testTableVersionCaption($profile) ?? 'Draft' }}"
                                            x-on:click="window.instrumentsDeskNotifications.testTablePublishConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), profileName: $el.dataset.profileName, version: $el.dataset.version })"
                                            class="ui-button-export gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m22 2-7 20-4-9-9-4Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M22 2 11 13" />
                                            </svg>
                                            Publish Version
                                        </button>
                                    @endif
                                    @if ($this->canForkTestTable($profile))
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-profile-id="{{ $profile->test_profile_id }}"
                                            data-profile-name="{{ $this->testTableProfileName($profile) }}"
                                            data-version="{{ $this->testTableVersionCaption($profile) ?? 'Active' }}"
                                            x-on:click="window.instrumentsDeskNotifications.testTableForkConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), profileName: $el.dataset.profileName, version: $el.dataset.version })"
                                            class="ui-button-export gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m13 7 5 5-5 5M6 12h12" />
                                            </svg>
                                            Fork Draft
                                        </button>
                                    @endif
                                    @if ($this->canRenameTestTable($profile))
                                    <button type="button" x-on:click="editingProfileId = {{ $profile->test_profile_id }}; addingTestTable = false" wire:click="startEditingTestTable({{ $profile->test_profile_id }})" class="ui-button-outline gap-2">
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                                                <path stroke-linecap="round" d="m13 7 4 4" />
                                            </svg>
                                            Edit Table
                                        </button>
                                    @endif
                                    @if ($this->canEditTestTable($profile))
                                    <button type="button" x-on:click="managingColumnsProfileId = {{ $profile->test_profile_id }}" wire:click="startManagingColumns({{ $profile->test_profile_id }})" class="ui-button-outline gap-2">
                                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.4 15 .1.1a1.8 1.8 0 0 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3.1 1.1V19a1.8 1.8 0 0 1-3.6 0v-.2a1.8 1.8 0 0 0-3.1-1.1l-.1.1a1.8 1.8 0 0 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-1.1-3.1H3a1.8 1.8 0 0 1 0-3.6h.2a1.8 1.8 0 0 0 1.1-3.1l-.1-.1a1.8 1.8 0 0 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3.1-1.1V3a1.8 1.8 0 0 1 3.6 0v.2a1.8 1.8 0 0 0 3.1 1.1l.1-.1a1.8 1.8 0 0 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 1.1 3.1h.2a1.8 1.8 0 0 1 0 3.6h-.2a1.8 1.8 0 0 0-1.1 1.5Z" />
                                        </svg>
                                        Manage Columns
                                    </button>
                                    @if ($profile->testColumns->isNotEmpty())
                                        <button type="button" x-on:click="editingRowProfileId = {{ $profile->test_profile_id }}; editingPointId = null" wire:click="startAddingRow({{ $profile->test_profile_id }})" class="ui-button-outline gap-2">
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                                            </svg>
                                            Add Row
                                        </button>
                                    @endif
                                    @endif
                                    @if ($this->canPermanentlyDeleteTestTable($profile))
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-profile-id="{{ $profile->test_profile_id }}"
                                            data-profile-name="{{ $this->testTableProfileName($profile) }}"
                                            x-on:click="window.instrumentsDeskNotifications.testTableDeleteConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), profileName: $el.dataset.profileName })"
                                            class="management-action management-action-danger gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" />
                                            </svg>
                                            Delete Table
                                        </button>
                                    @elseif ($this->canArchiveTestTable($profile))
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-profile-id="{{ $profile->test_profile_id }}"
                                            data-profile-name="{{ $this->testTableProfileName($profile) }}"
                                            x-on:click="window.instrumentsDeskNotifications.testTableArchiveConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), profileName: $el.dataset.profileName })"
                                            class="management-action management-action-neutral gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18v4H3zM5 10v9h14v-9M9 14h6" />
                                            </svg>
                                            Archive Table
                                        </button>
                                    @endif
                                    @if ($this->canRestoreTestTable($profile))
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-profile-id="{{ $profile->test_profile_id }}"
                                            data-profile-name="{{ $this->testTableProfileName($profile) }}"
                                            x-on:click="window.instrumentsDeskNotifications.testTableRestoreConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), profileName: $el.dataset.profileName })"
                                            class="ui-button-outline gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5 12 3l9 4.5-9 4.5-9-4.5ZM3 12l9 4.5 9-4.5M3 16.5l9 4.5 9-4.5" />
                                            </svg>
                                            Restore Table
                                        </button>
                                    @endif
                                </div>
                        @endif
                            </div>

                <div class="flex flex-col gap-5 px-5 pb-5 pt-5">
                            @if ($this->canEditTestTable($profile))
                                <div
                                    x-show="managingColumnsProfileId == {{ $profile->test_profile_id }}"
                                    x-cloak
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0"
                                    x-transition:enter-end="opacity-100"
                                    x-transition:leave="transition ease-in duration-[160ms]"
                                    x-transition:leave-start="opacity-100"
                                    x-transition:leave-end="opacity-0"
                                    class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
                                    role="dialog"
                                    aria-modal="true"
                                    aria-labelledby="manage-columns-title"
                                >
                                    <div
                                        x-transition:enter="transition ease-out duration-[220ms]"
                                        x-transition:enter-start="translate-y-2 opacity-0"
                                        x-transition:enter-end="translate-y-0 opacity-100"
                                        x-transition:leave="transition ease-in duration-[160ms]"
                                        x-transition:leave-start="translate-y-0 opacity-100"
                                        x-transition:leave-end="translate-y-2 opacity-0"
                                        class="mx-auto w-full max-w-5xl overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)] motion-reduce:transition-none"
                                    >
                                        <x-modal-header icon="settings-2" variant="light">
                                            <x-slot:title>
                                                <h2 id="manage-columns-title" class="text-base font-semibold">Manage Columns</h2>
                                            </x-slot:title>
                                            <x-slot:subtitle>
                                                <p class="mt-1 text-sm text-muted">{{ $this->testTableProfileName($profile) }}</p>
                                            </x-slot:subtitle>
                                            <x-slot:close>
                                                <button type="button" x-on:click="managingColumnsProfileId = null" wire:click="cancelManagingColumns" class="shrink-0 rounded-lg px-3 py-2 text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" aria-label="Close Manage Columns">&times;</button>
                                            </x-slot:close>
                                        </x-modal-header>
                                        <div class="flex max-h-[calc(100vh-9rem)] flex-col gap-4 overflow-y-auto p-4 sm:p-6">
                                    @error('columns')
                                        <p class="ui-error">{{ $message }}</p>
                                    @enderror

                                    @if ($editingColumnId === null)
                                    @if ($profile->testColumns->isEmpty())
                                        <p class="text-sm text-navy/70">No columns yet. This table keeps its current layout until the first column is saved.</p>
                                    @else
                                        <div class="flex flex-col gap-1">
                                            <h3 class="text-sm font-semibold text-navy">Existing Columns</h3>
                                            <p class="text-sm text-muted">Drag columns to reorder them, or edit their settings.</p>
                                        </div>
                                        <ul class="divide-y divide-line overflow-hidden rounded-xl border border-line/80 bg-white" data-column-sort-list data-component-id="{{ $this->getId() }}" data-profile-id="{{ $profile->test_profile_id }}" aria-label="Test table columns">
                                            @foreach ($profile->testColumns as $column)
                                                <li wire:key="manage-column-{{ $column->test_column_id }}" draggable="true" data-column-sort-item data-column-id="{{ $column->test_column_id }}" aria-grabbed="false" title="Drag to reorder" class="flex cursor-grab flex-col gap-2 px-3 py-3 transition-colors hover:bg-[#f3f7fb] active:cursor-grabbing sm:flex-row sm:items-center sm:justify-between">
                                                    <div>
                                                        <p class="flex items-center gap-2 text-sm font-semibold text-navy"><span class="select-none text-muted" aria-hidden="true">⋮⋮</span>{{ $column->column_label }}</p>
                                                        <p class="text-xs text-muted">{{ $column->column_key }} · {{ $this->columnSummary($column) }}</p>
                                                    </div>
                                                    <div class="flex flex-wrap gap-2">
                                                        <button type="button" wire:click="editTestColumn({{ $profile->test_profile_id }}, {{ $column->test_column_id }})" class="management-action management-action-edit">
                                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                                                                <path stroke-linecap="round" d="m13 7 4 4" />
                                                            </svg>
                                                            <span>Edit</span>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            data-component-id="{{ $this->getId() }}"
                                                            data-profile-id="{{ $profile->test_profile_id }}"
                                                            data-column-id="{{ $column->test_column_id }}"
                                                            data-profile-name="{{ $profile->profile_name }}"
                                                            data-column-label="{{ $column->column_label }}"
                                                            x-on:click="window.instrumentsDeskNotifications.testColumnRemovalConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), columnId: Number($el.dataset.columnId), profileName: $el.dataset.profileName, columnLabel: $el.dataset.columnLabel })"
                                                            class="management-action management-action-danger"
                                                        >
                                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" />
                                                            </svg>
                                                            <span>Delete</span>
                                                        </button>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                        <div class="border-t border-line/80"></div>
                                    @endif
                                    @endif

                                    <form wire:submit="saveTestColumn" class="flex flex-col gap-4">
                                    <div class="flex flex-col gap-1">
                                        <h3 class="text-sm font-semibold text-navy">{{ $editingColumnId === null ? 'Add New Column' : 'Edit Column' }}</h3>
                                        @if ($editingColumnId === null)
                                            <p class="text-sm text-muted">Create a new column for this test table.</p>
                                        @endif
                                    </div>
                                        @if ($editingColumnId !== null)
                                            <p class="text-sm text-muted">The column key stays {{ $profile->testColumns->first(fn ($column) => (int) $column->test_column_id === (int) $editingColumnId)?->column_key }}.</p>
                                        @else
                                            <p class="text-sm text-muted">The column key is created from the label and cannot be changed later.</p>
                                        @endif
                                        <div>
                                            <label for="column-label" class="ui-label">Column label</label>
                                            <input id="column-label" type="text" wire:model="columnLabel" maxlength="255" required class="ui-input">
                                            @error('columnLabel')
                                                <p class="ui-error">{{ $message }}</p>
                                            @enderror
                                        </div>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label for="column-data-type" class="ui-label">Data type</label>
                                                <select id="column-data-type" wire:model.live="dataType" class="ui-input">
                                                    <option value="numeric">Numeric</option>
                                                    <option value="text">Text</option>
                                                    <option value="duration">Duration</option>
                                                </select>
                                                @error('dataType')
                                                    <p class="ui-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div>
                                                <label for="column-value-source" class="ui-label">Value source</label>
                                                <select id="column-value-source" wire:model.live="valueSource" class="ui-input">
                                                    <option value="template">Template</option>
                                                    <option value="engineer">Engineer</option>
                                                    <option value="calculated" @disabled(! in_array($dataType, ['numeric', 'duration'], true))>Calculated</option>
                                                </select>
                                                @error('valueSource')
                                                    <p class="ui-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        </div>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            <div>
                                                <label for="column-unit" class="ui-label">Unit <span class="font-normal text-muted">(optional)</span></label>
                                                <select id="column-unit" wire:model="unit" class="ui-input">
                                                    <option value="">No Unit</option>
                                                    @if ($editingColumnId !== null && filled($unit) && ! collect($this->measurementUnitGroups())->flatten()->contains($unit))
                                                        <option value="{{ $unit }}">{{ $unit }} (saved unit)</option>
                                                    @endif
                                                    @foreach ($this->measurementUnitGroups() as $group => $units)
                                                        <optgroup label="{{ $group }}">
                                                            @foreach ($units as $measurementUnit)
                                                                <option value="{{ $measurementUnit }}">{{ $measurementUnit }}</option>
                                                            @endforeach
                                                        </optgroup>
                                                    @endforeach
                                                </select>
                                                @error('unit')
                                                    <p class="ui-error">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            @if ($dataType === 'numeric')
                                                <div>
                                                    <label for="column-display-scale" class="ui-label">Decimal precision <span class="font-normal text-muted">(optional, 0–6)</span></label>
                                                    <input id="column-display-scale" type="text" inputmode="numeric" wire:model="displayScale" class="ui-input">
                                                    @error('displayScale')
                                                        <p class="ui-error">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                            @elseif ($dataType === 'duration')
                                                <div>
                                                    <p class="ui-label">Display format</p>
                                                    <p class="rounded-lg border border-line bg-white px-3 py-2 text-sm text-navy/70">hh:mm:ss</p>
                                                </div>
                                            @endif
                                        </div>
                                        @if ($valueSource === 'calculated')
                                            <div class="flex flex-col gap-3">
                                                <div>
                                                    <label for="column-formula" class="ui-label">Formula</label>
                                                    <select id="column-formula" wire:model.live="formulaCode" class="ui-input">
                                                        @foreach ($this->formulaCodes() as $code)
                                                            <option wire:key="formula-{{ $code }}" value="{{ $code }}">
                                                                {{ str_replace('_', ' ', $code) }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @error('formulaCode')
                                                        <p class="ui-error">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                                @if ($this->formulaSources()->isEmpty())
                                                    <p class="text-sm text-navy/70">Add a {{ $dataType === 'duration' ? 'duration' : 'numeric' }} template or engineer column before using a formula.</p>
                                                @elseif ($this->usesPairedFormula())
                                                    <p class="text-sm text-muted">{{ $this->formulaPairHint() }}</p>
                                                    <div class="grid gap-4 sm:grid-cols-2">
                                                        <div>
                                                            <label for="deviation-first" class="ui-label">{{ $this->formulaFirstLabel() }}</label>
                                                            <select id="deviation-first" wire:model="deviationMinuend" class="ui-input">
                                                                <option value="">Choose a column</option>
                                                                @foreach ($this->formulaSources() as $source)
                                                                    <option wire:key="deviation-first-{{ $source->test_column_id }}" value="{{ $source->column_key }}">{{ $source->column_label }}</option>
                                                                @endforeach
                                                            </select>
                                                            @error('deviationMinuend')
                                                                <p class="ui-error">{{ $message }}</p>
                                                            @enderror
                                                        </div>
                                                        <div>
                                                            <label for="deviation-second" class="ui-label">{{ $this->formulaSecondLabel() }}</label>
                                                            <select id="deviation-second" wire:model="deviationSubtrahend" class="ui-input">
                                                                <option value="">Choose a column</option>
                                                                @foreach ($this->formulaSources() as $source)
                                                                    <option wire:key="deviation-second-{{ $source->test_column_id }}" value="{{ $source->column_key }}">{{ $source->column_label }}</option>
                                                                @endforeach
                                                            </select>
                                                            @error('deviationSubtrahend')
                                                                <p class="ui-error">{{ $message }}</p>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                @else
                                                    <fieldset class="flex flex-col gap-2">
                                                        <legend class="ui-label">Average columns</legend>
                                                        @foreach ($this->formulaSources() as $source)
                                                            <label wire:key="average-source-{{ $source->test_column_id }}" class="flex items-center gap-2 text-sm text-navy">
                                                                <input type="checkbox" wire:model="formulaInputs" value="{{ $source->column_key }}" class="size-4 rounded border-line text-brand">
                                                                {{ $source->column_label }}
                                                            </label>
                                                        @endforeach
                                                        @error('formulaInputs')
                                                            <p class="ui-error">{{ $message }}</p>
                                                        @enderror
                                                        @error('formulaInputs.*')
                                                            <p class="ui-error">{{ $message }}</p>
                                                        @enderror
                                                    </fieldset>
                                                @endif
                                            </div>
                                        @endif
                                        <div class="sticky bottom-0 z-10 -mx-1 flex justify-end gap-2 border-t border-line/80 bg-white px-1 py-3">
                                            <button type="button" wire:click="{{ $editingColumnId === null ? 'cancelManagingColumns' : 'cancelEditingColumn' }}" class="ui-button-secondary">{{ $editingColumnId === null ? 'Close' : 'Cancel' }}</button>
                                            <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="saveTestColumn">
                                                <span wire:loading.remove wire:target="saveTestColumn">{{ $editingColumnId === null ? 'Save column' : 'Update column' }}</span>
                                                <span wire:loading wire:target="saveTestColumn">Saving...</span>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                        </div>
                                    </div>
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
                                                @if ($this->canEditTestTable($profile))
                                                <th scope="col" class="px-5 py-3 font-medium">Actions</th>
                                                @endif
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
                                                    @if ($this->canEditTestTable($profile))
                                                    <td class="px-5 py-3.5">
                                                        <div class="flex flex-wrap gap-2">
                                                            <button type="button" wire:click="editTestRow({{ $profile->test_profile_id }}, {{ $point->test_point_id }})" class="management-action management-action-edit gap-2">
                                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                                                                    <path stroke-linecap="round" d="m13 7 4 4" />
                                                                </svg>
                                                                <span>Edit</span>
                                                            </button>
                                                            <button
                                                                type="button"
                                                                data-component-id="{{ $this->getId() }}"
                                                                data-profile-id="{{ $profile->test_profile_id }}"
                                                                data-point-id="{{ $point->test_point_id }}"
                                                                data-profile-name="{{ $profile->profile_name }}"
                                                                data-point-order="{{ $point->point_order }}"
                                                                x-on:click="window.instrumentsDeskNotifications.testRowRemovalConfirmation({ componentId: $el.dataset.componentId, profileId: Number($el.dataset.profileId), pointId: Number($el.dataset.pointId), profileName: $el.dataset.profileName, pointOrder: Number($el.dataset.pointOrder) })"
                                                                class="management-action management-action-danger gap-2"
                                                            >
                                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" />
                                                                </svg>
                                                                <span>Delete</span>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    @endif
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ $profile->testColumns->count() + ($this->canEditTestTable($profile) ? 1 : 0) }}" class="px-5 py-4 text-sm text-navy/70">No test points yet.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>

                                @if (false)
                                    <form wire:submit="saveTestRow" class="flex flex-col gap-4 rounded-xl border border-white/70 bg-[#edf4fa] p-4">
                                    <h3 class="text-sm font-semibold text-navy">Edit row</h3>
                                        <p class="text-sm text-muted">Template columns can be filled or left blank. Engineer and calculated columns stay empty here.</p>
                                        <div class="grid gap-4 sm:grid-cols-2">
                                            @foreach ($profile->testColumns as $column)
                                                @if ($column->value_source === 'template')
                                                    <div wire:key="template-input-{{ $column->test_column_id }}">
                                                        <label for="template-{{ $profile->test_profile_id }}-{{ $column->test_column_id }}" class="ui-label">{{ $column->column_label }}</label>
                                                        <input
                                                            id="template-{{ $profile->test_profile_id }}-{{ $column->test_column_id }}"
                                                            type="text"
                                                            wire:model="templateValues.{{ $column->test_column_id }}"
                                                            @if ($column->data_type === 'numeric') inputmode="decimal" @endif
                                                            @if ($column->data_type === 'duration') placeholder="hh:mm:ss" @endif
                                                            class="ui-input"
                                                        >
                                                        @error('templateValues.'.$column->test_column_id)
                                                            <p class="ui-error">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                @else
                                                    <div wire:key="readonly-cell-{{ $column->test_column_id }}">
                                                        <p class="ui-label">{{ $column->column_label }}</p>
                                                        <p class="rounded-lg border border-line bg-white px-3 py-2 text-sm text-navy/70">—</p>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                        <div class="flex gap-2">
                                            <button type="submit" class="ui-button-primary" wire:loading.attr="disabled" wire:target="saveTestRow">
                                                <span wire:loading.remove wire:target="saveTestRow">Save row</span>
                                                <span wire:loading wire:target="saveTestRow">Saving...</span>
                                            </button>
                                            <button type="button" wire:click="cancelEditingRow" class="ui-button-secondary">Cancel</button>
                                        </div>
                                    </form>
                                @endif
                            @elseif ($profile->testPoints->isEmpty())
                            <p class="text-sm text-navy/70">No columns yet. Use Manage Columns to create the first column. The legacy layout stays on the instrument detail page until then.</p>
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
                                            <tr wire:key="legacy-point-{{ $point->test_point_id }}">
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
                            <p class="text-sm text-navy/70">This table still uses the legacy layout. Add columns to switch it to the dynamic editor.</p>
                            @endif
                            @if (filled($this->testTableRemarks($profile)))
                                <section class="mt-4 rounded-lg border border-line/80 bg-slate-50 p-4" aria-labelledby="test-table-remarks-heading">
                                    <h4 id="test-table-remarks-heading" class="text-sm font-semibold text-navy">Remarks</h4>
                                    <p class="mt-2 whitespace-pre-line break-words text-sm leading-6 text-navy/75">{{ $this->testTableRemarks($profile) }}</p>
                                </section>
                            @endif
                </div>
            @endif
        </section>
            </div>

    @if ($profile !== null && $this->canEditTestTable($profile))
        <div
            x-show="editingRowProfileId == {{ $profile->test_profile_id }} && (editingPointId !== null || addingTestRow)"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-[160ms]"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
            role="dialog"
            aria-modal="true"
            aria-labelledby="test-row-modal-title"
        >
            <div
                x-transition:enter="transition ease-out duration-[220ms]"
                x-transition:enter-start="translate-y-2 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition ease-in duration-[160ms]"
                x-transition:leave-start="translate-y-0 opacity-100"
                x-transition:leave-end="translate-y-2 opacity-0"
                class="mx-auto flex max-h-[calc(100vh-4rem)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)] motion-reduce:transition-none"
            >
                <x-modal-header icon="{{ $addingTestRow ? 'plus' : 'pencil' }}" variant="light">
                    <x-slot:title>
                        <h2 id="test-row-modal-title" class="text-base font-semibold">{{ $addingTestRow ? 'Add Test Row' : 'Edit Test Row' }}</h2>
                    </x-slot:title>
                    <x-slot:subtitle>
                        <p class="mt-1 text-sm text-muted">{{ $this->testTableProfileName($profile) }}</p>
                    </x-slot:subtitle>
                    <x-slot:close>
                        <button type="button" x-on:click="editingRowProfileId = null; editingPointId = null" wire:click="cancelEditingRow" class="shrink-0 rounded-lg px-3 py-2 text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" aria-label="Close Test Row modal">&times;</button>
                    </x-slot:close>
                </x-modal-header>

                <div class="flex-1 overflow-y-auto p-5 sm:p-6">
                    <form wire:submit="saveTestRow" class="flex flex-col gap-4">
                        <p class="rounded-lg border border-line/80 bg-slate-50 px-3 py-2 text-sm text-muted">Template values can be filled or left blank. Engineer and calculated values are entered elsewhere.</p>

                        @foreach ($profile->testColumns as $column)
                            @if ($column->value_source === 'template')
                                <div wire:key="modal-template-input-{{ $column->test_column_id }}">
                                    <label for="modal-template-{{ $profile->test_profile_id }}-{{ $column->test_column_id }}" class="ui-label">
                                        {{ $column->column_label }}
                                        @if (filled($column->unit))
                                            <span class="font-normal text-muted">({{ $column->unit }})</span>
                                        @endif
                                    </label>
                                    <input
                                        id="modal-template-{{ $profile->test_profile_id }}-{{ $column->test_column_id }}"
                                        type="text"
                                        wire:model="templateValues.{{ $column->test_column_id }}"
                                        @if ($column->data_type === 'numeric') inputmode="decimal" @endif
                                        @if ($column->data_type === 'duration') placeholder="hh:mm:ss" @endif
                                        class="ui-input"
                                    >
                                    @error('templateValues.'.$column->test_column_id)
                                        <p class="ui-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            @else
                                <div wire:key="modal-readonly-cell-{{ $column->test_column_id }}">
                                    <p class="ui-label">
                                        {{ $column->column_label }}
                                        @if (filled($column->unit))
                                            <span class="font-normal text-muted">({{ $column->unit }})</span>
                                        @endif
                                    </p>
                                    <p class="rounded-lg border border-line bg-slate-50 px-3 py-2 text-sm text-muted">Filled during calibration</p>
                                </div>
                            @endif
                        @endforeach

                        <div class="sticky bottom-0 z-10 -mx-1 flex justify-end gap-2 border-t border-line/80 bg-white px-1 py-3">
                            <button type="button" x-on:click="editingRowProfileId = null; editingPointId = null" wire:click="cancelEditingRow" class="ui-button-secondary" wire:loading.attr="disabled">Cancel</button>
                            <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="saveTestRow">
                                <span wire:loading.remove wire:target="saveTestRow">Save Row</span>
                                <span wire:loading wire:target="saveTestRow">Saving...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div
        x-show="addingTestTable || editingProfileId !== null"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-[160ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
        role="dialog"
        aria-modal="true"
        aria-labelledby="test-table-modal-title"
    >
            <div
                x-transition:enter="transition ease-out duration-[220ms]"
                x-transition:enter-start="translate-y-2 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition ease-in duration-[160ms]"
                x-transition:leave-start="translate-y-0 opacity-100"
                x-transition:leave-end="translate-y-2 opacity-0"
                class="mx-auto flex max-h-[calc(100vh-4rem)] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)] motion-reduce:transition-none"
            >
                <x-modal-header icon="{{ $addingTestTable ? 'plus' : 'pencil' }}" variant="light">
                    <x-slot:title>
                        <h2 id="test-table-modal-title" class="text-base font-semibold">
                            {{ $addingTestTable ? 'Add Test Table' : 'Edit Test Table' }}
                        </h2>
                    </x-slot:title>
                    <x-slot:subtitle>
                        <p class="mt-1 text-sm text-muted">Test table configuration</p>
                    </x-slot:subtitle>
                    <x-slot:close>
                        <button
                            type="button"
                            x-on:click="addingTestTable = false; editingProfileId = null" wire:click="{{ $addingTestTable ? 'cancelAddingTestTable' : 'cancelEditingTestTable' }}"
                            class="shrink-0 rounded-lg px-3 py-2 text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            aria-label="Close Test Table modal"
                        >&times;</button>
                    </x-slot:close>
                </x-modal-header>

                <div class="flex-1 overflow-y-auto p-5 sm:p-6">
                    @if ($addingTestTable)
                        <form wire:submit="saveTestTable" class="flex flex-col gap-4">
                    @elseif ($editingProfileId !== null)
                        <form wire:submit="saveEditedTestTable({{ $editingProfileId }})" class="flex flex-col gap-4">
                    @endif
                    @if ($addingTestTable || $editingProfileId !== null)
                            @error('testTable')
                                <p class="ui-error">{{ $message }}</p>
                            @enderror

                            <div>
                                <label for="test-table-profile-name" class="ui-label">Test Table Name <span aria-hidden="true">*</span></label>
                                <input id="test-table-profile-name" type="text" wire:model="profileName" maxlength="150" required autofocus class="ui-input">
                                @error('profileName')
                                    <p class="ui-error">{{ $message }}</p>
                                @enderror
                            </div>

                            @if (! $addingTestTable)
                                <div>
                                    <label for="test-table-remarks" class="ui-label">Remarks <span class="font-normal text-muted">(optional)</span></label>
                                    <textarea id="test-table-remarks" wire:model="testTableRemarks" maxlength="5000" rows="4" class="ui-input"></textarea>
                                    @error('testTableRemarks')
                                        <p class="ui-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endif

                            <div>
                                <label for="test-table-display-title" class="ui-label">Display Title
                                    @if (! $addingTestTable && $this->activeTestProfiles()->count() > 1)
                                        <span aria-hidden="true">*</span>
                                    @else
                                        <span class="font-normal text-muted">(optional)</span>
                                    @endif
                                </label>
                                <input id="test-table-display-title" type="text" wire:model="displayTitle" maxlength="255" @required(! $addingTestTable && $this->activeTestProfiles()->count() > 1) class="ui-input">
                                <p class="mt-1 text-xs text-muted">Optional label shown with this test table.</p>
                                @error('displayTitle')
                                    <p class="ui-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sticky bottom-0 z-10 -mx-1 flex justify-end gap-2 border-t border-line/80 bg-white px-1 py-3">
                                <button type="button" x-on:click="addingTestTable = false; editingProfileId = null" wire:click="{{ $addingTestTable ? 'cancelAddingTestTable' : 'cancelEditingTestTable' }}" class="ui-button-secondary" wire:loading.attr="disabled">
                                    Cancel
                                </button>
                                <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="saveTestTable,saveEditedTestTable">
                                    <span wire:loading.remove wire:target="saveTestTable,saveEditedTestTable">{{ $addingTestTable ? 'Create Table' : 'Save' }}</span>
                                    <span wire:loading wire:target="saveTestTable,saveEditedTestTable">Saving...</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
