<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Livewire\Concerns\ManagesStandardAssignments;
use App\Models\Instrument;
use App\Models\InstrumentType;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    use ManagesStandardAssignments;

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
        $this->reloadAssignments();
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
        $this->reloadAssignments();
    }

    /**
     * @param  mixed  $view
     * @param  mixed  $data
     */
    public function rendering(mixed $view = null, mixed $data = null): void
    {
        $this->reloadAssignments();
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
    class="px-4 py-8 sm:px-6 lg:px-10"
    data-instrument-standards-page
    data-component-id="{{ $this->getId() }}"
    x-data="{
        addingStandard: $wire.entangle('addingStandard'),
        requestCloseStandardModal() {
            window.instrumentsDeskNotifications.standardDiscardConfirmation({
                componentId: $root.dataset.componentId,
            });
        },
    }"
    x-on:keydown.escape.window="if (addingStandard) requestCloseStandardModal()"
    x-init="$watch('addingStandard', (open) => {
        $nextTick(() => {
            if (open) {
                $refs.standardName?.focus();
            } else {
                $refs.addStandardButton?.focus();
            }
        });
    })"
>
    @php($assignedStandards = $this->assignedStandards())
    @php($canReorderAssignments = Gate::allows('masterdata.manage') && $assignedStandards->count() > 1)

    <div class="mx-auto flex max-w-[1760px] flex-col gap-6 xl:gap-8">
        <div>
            <a href="{{ route('instruments.types.show', ['instrument' => $this->instrumentId, 'instrumentType' => $this->instrumentTypeId]) }}" class="ui-button-outline w-fit gap-2">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                </svg>
                Back to instrument detail
            </a>
        </div>

        <header data-instrument-standards-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] px-5 py-6 text-white shadow-[0_18px_36px_-24px_rgb(20_38_63/0.85)] sm:px-8 sm:py-7">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-100/75">Instrument Standards</p>
            <h1 class="mt-2 break-words text-2xl font-semibold tracking-tight sm:text-3xl">Manage Standards</h1>
            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-blue-100/85" aria-label="Instrument metadata">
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

        @error('standard')
            <p class="ui-error">{{ $message }}</p>
        @enderror

        <section data-instrument-standards-panel class="ui-card min-w-0 overflow-hidden" aria-labelledby="assigned-standards-heading">
            <div class="flex flex-col gap-2 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="assigned-standards-heading" class="text-base font-semibold tracking-tight text-navy">Assigned Standards</h2>
                    @if ($canReorderAssignments)
                        <p class="mt-1 text-sm text-muted">Drag standards to reorder them.</p>
                    @endif
                </div>
                <span class="text-sm text-muted">{{ $assignedStandards->count() }} {{ $assignedStandards->count() === 1 ? 'standard' : 'standards' }} assigned</span>
            </div>

            @if ($assignedStandards->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No standards assigned.</p>
            @else
                <div class="overflow-x-auto">
                        <table class="management-table w-full min-w-[760px]" @if ($canReorderAssignments) data-standard-assignment-sort-list data-component-id="{{ $this->getId() }}" @endif>
                        <thead>
                            <tr>
                                @if ($canReorderAssignments)
                                    <th scope="col" class="w-16 px-5 py-3 font-medium"><span class="sr-only">Reorder</span></th>
                                @endif
                                <th scope="col" class="px-5 py-3 font-medium">No.</th>
                                <th scope="col" class="px-5 py-3 font-medium">Standard ID</th>
                                <th scope="col" class="px-5 py-3 font-medium">Instrument Name</th>
                                <th scope="col" class="px-5 py-3 font-medium">Type / Specification</th>
                                <th scope="col" class="px-5 py-3 font-medium">Serial Number</th>
                                @can('masterdata.manage')
                                    <th scope="col" class="px-5 py-3 font-medium">Actions</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($assignedStandards as $assignment)
                                <tr wire:key="assigned-standard-{{ $assignment->instrument_type_standard_assignment_id }}" @if ($canReorderAssignments) data-standard-assignment-sort-item data-assignment-id="{{ $assignment->instrument_type_standard_assignment_id }}" @endif>
                                    @if ($canReorderAssignments)
                                        <td class="px-5 py-3.5">
                                            <div class="flex items-center gap-1">
                                                <span
                                                    draggable="true"
                                                    data-standard-sort-handle
                                                    class="inline-flex cursor-grab touch-none select-none rounded-md px-2 py-1 text-lg leading-none text-muted transition hover:bg-slate-100 hover:text-navy active:cursor-grabbing motion-reduce:transition-none"
                                                    aria-label="Drag to reorder {{ $assignment->instrumentName() }}"
                                                    title="Drag to reorder"
                                                >⋮⋮</span>
                                                <span class="sr-only">Use the Move up and Move down controls for keyboard or touch reordering.</span>
                                                <button type="button" wire:click="moveAssignment({{ $assignment->instrument_type_standard_assignment_id }}, -1)" class="management-action px-2 py-1" aria-label="Move {{ $assignment->instrumentName() }} up">↑</button>
                                                <button type="button" wire:click="moveAssignment({{ $assignment->instrument_type_standard_assignment_id }}, 1)" class="management-action px-2 py-1" aria-label="Move {{ $assignment->instrumentName() }} down">↓</button>
                                            </div>
                                        </td>
                                    @endif
                                    <td class="px-5 py-3.5 tabular-nums text-navy">{{ $assignment->assignment_order }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ filled($assignment->standardCode()) ? $assignment->standardCode() : '—' }}</td>
                                    <td class="px-5 py-3.5 font-medium text-navy">{{ filled($assignment->instrumentName()) ? $assignment->instrumentName() : '—' }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ filled($assignment->typeSpecification()) ? $assignment->typeSpecification() : '—' }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ filled($assignment->serialNumber()) ? $assignment->serialNumber() : '—' }}</td>
                                    @can('masterdata.manage')
                                    <td class="px-5 py-3.5">
                                        <button
                                            type="button"
                                            data-component-id="{{ $this->getId() }}"
                                            data-assignment-id="{{ $assignment->instrument_type_standard_assignment_id }}"
                                            data-standard-name="{{ $assignment->instrumentName() }}"
                                            x-on:click="window.instrumentsDeskNotifications.standardAssignmentRemovalConfirmation({
                                                componentId: $el.dataset.componentId,
                                                assignmentId: Number($el.dataset.assignmentId),
                                                standardName: $el.dataset.standardName,
                                            })"
                                            class="management-action management-action-danger gap-2"
                                        >
                                            <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m18.84 12.25 1.71-1.71a5 5 0 0 0-7.07-7.07l-1.71 1.71M5.16 11.75l-1.71 1.71a5 5 0 0 0 7.07 7.07l1.71-1.71M8 12h8" />
                                            </svg>
                                            <span>Remove</span>
                                        </button>
                                    </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section data-instrument-standards-panel class="ui-card min-w-0 overflow-hidden" aria-labelledby="assign-standard-heading">
            <div class="flex flex-col gap-3 border-b border-line/80 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 id="assign-standard-heading" class="text-base font-semibold tracking-tight text-navy">Assign Standard</h2>
                    <p class="mt-1 text-sm text-muted">Search the Standard(s) Used master by name, type / specification, or serial number.</p>
                </div>
                @can('masterdata.manage')
                    <button
                        type="button"
                        x-ref="addStandardButton"
                        x-on:click="addingStandard = true"
                        wire:click="startAddingStandard"
                        class="ui-button-export w-fit shrink-0 gap-2"
                    >
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                        <span>Add New Standard</span>
                    </button>
                @endcan
            </div>

            <div class="px-5 pb-4 pt-4">
                <div class="max-w-2xl">
                    <label for="standard-search" class="ui-label mb-1.5">Search</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <circle cx="11" cy="11" r="6.5" />
                            <path stroke-linecap="round" d="m16 16 4.5 4.5" />
                        </svg>
                        <input id="standard-search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="ui-input pl-9" placeholder="Name, type / specification, or serial">
                    </div>
                </div>
            </div>

            @if ($this->candidates()->isEmpty())
                <p class="px-5 pb-5 pt-1 text-sm text-navy/70">No matching standards found. Add a new standard if it is not in the master list.</p>
            @else
                <div class="overflow-x-auto">
                        <table class="management-table w-full min-w-[720px]">
                            <thead>
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-medium">Standard ID</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Instrument Name</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Type / Specification</th>
                                    <th scope="col" class="px-5 py-3 font-medium">Serial Number</th>
                                @can('masterdata.manage')
                                    <th scope="col" class="px-5 py-3 font-medium">Action</th>
                                @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->candidates() as $candidate)
                                    <tr wire:key="standard-candidate-{{ $candidate->standard_id }}">
                                        <td class="px-5 py-3.5 text-navy">{{ $candidate->standard_code }}</td>
                                        <td class="px-5 py-3.5 font-medium text-navy">{{ $candidate->instrument_name }}</td>
                                        <td class="px-5 py-3.5 text-navy">{{ filled($candidate->type_specification) ? $candidate->type_specification : '—' }}</td>
                                        <td class="px-5 py-3.5 text-navy">{{ filled($candidate->serial_number) ? $candidate->serial_number : '—' }}</td>
                                        @can('masterdata.manage')
                                        <td class="px-5 py-3.5">
                                            <button type="button" wire:click="selectCandidate({{ $candidate->standard_id }})" wire:loading.attr="disabled" wire:target="selectCandidate" class="management-action management-action-edit gap-2">
                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                                                </svg>
                                                <span>Select</span>
                                            </button>
                                        </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                </div>
                {{ $this->candidates()->links('vendor.pagination.management-tailwind') }}
            @endif
        </section>
    </div>

    <div
        x-show="addingStandard"
        x-cloak
        x-on:click.self="requestCloseStandardModal()"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-[160ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
        role="dialog"
        aria-modal="true"
        aria-labelledby="add-standard-modal-title"
        aria-describedby="add-standard-modal-subtitle"
    >
        <div
            x-transition:enter="transition ease-out duration-[220ms]"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-[160ms]"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-2 opacity-0"
            class="mx-auto flex max-h-[calc(100vh-4rem)] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)]"
        >
            <x-modal-header icon="plus" variant="light">
                <x-slot:title>
                    <h2 id="add-standard-modal-title" class="text-base font-semibold">Add New Standard</h2>
                </x-slot:title>
                <x-slot:subtitle>
                    <p id="add-standard-modal-subtitle" class="mt-1 text-sm text-muted">Create a new standard in the Standard Master.</p>
                </x-slot:subtitle>
                <x-slot:close>
                    <button
                        type="button"
                        x-on:click="requestCloseStandardModal()"
                        class="grid size-9 shrink-0 place-items-center rounded-lg text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none"
                        aria-label="Close Add New Standard modal"
                    >&times;</button>
                </x-slot:close>
            </x-modal-header>

            <div class="flex-1 overflow-y-auto p-5 sm:p-6">
                <form wire:submit="prepareNewStandardCreation" class="flex flex-col gap-4">
                    <div>
                        <label for="assign-new-name" class="ui-label">Instrument Name <span class="text-red-700">*</span></label>
                        <input id="assign-new-name" x-ref="standardName" type="text" wire:model="newInstrumentName" maxlength="150" required class="ui-input">
                        @error('newInstrumentName')
                            <p class="ui-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="assign-new-type" class="ui-label">Type / Specification <span class="font-normal text-muted">(optional)</span></label>
                            <input id="assign-new-type" type="text" wire:model="newTypeSpecification" maxlength="150" class="ui-input">
                            @error('newTypeSpecification')
                                <p class="ui-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="assign-new-serial" class="ui-label">Serial Number <span class="font-normal text-muted">(optional)</span></label>
                            <input id="assign-new-serial" type="text" wire:model="newSerialNumber" maxlength="150" class="ui-input">
                            @error('newSerialNumber')
                                <p class="ui-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="-mx-5 -mb-5 mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                        <button type="button" x-on:click="requestCloseStandardModal()" class="ui-button-secondary" wire:loading.attr="disabled">Cancel</button>
                        <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="prepareNewStandardCreation,createStandard">
                            <span wire:loading.remove wire:target="prepareNewStandardCreation,createStandard">Save Standard</span>
                            <span wire:loading wire:target="prepareNewStandardCreation,createStandard">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
