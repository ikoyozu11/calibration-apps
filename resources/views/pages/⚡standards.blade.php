<?php

use App\Authorization\ApplicationCapability;
use App\Authorization\AuthorizesMasterDataWrites;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Livewire\Concerns\ClampsPagination;
use App\Models\StandardMaster;
use App\Standards\StandardMasterException;
use App\Standards\StandardMasterWriter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use AuthorizesMasterDataWrites;
    use WithPagination;
    use ClampsPagination;

    public string $search = '';

    public bool $adding = false;

    public ?int $editingStandardId = null;

    public ?int $removingStandardId = null;

    public string $instrumentName = '';

    public string $typeSpecification = '';

    public string $serialNumber = '';

    public function mount(): void
    {
        Gate::authorize(ApplicationCapability::MasterdataView->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function startAdding(): void
    {
        $this->authorizeMasterDataManage();

        $this->adding = true;
        $this->editingStandardId = null;
        $this->removingStandardId = null;
        $this->instrumentName = '';
        $this->typeSpecification = '';
        $this->serialNumber = '';
        $this->resetValidation();
    }

    public function cancelForm(): void
    {
        $this->adding = false;
        $this->editingStandardId = null;
        $this->removingStandardId = null;
        $this->instrumentName = '';
        $this->typeSpecification = '';
        $this->serialNumber = '';
        $this->resetValidation();
    }

    public function prepareStandardSave(): void
    {
        $this->authorizeMasterDataManage();

        $this->validateStandardForm();

        $standardCode = $this->editingStandardId === null
            ? null
            : StandardMaster::on($this->readConnectionName())
                ->where('standard_id', $this->editingStandardId)
                ->value('standard_code');

        $this->dispatch(
            'instruments-desk-confirm-standard-master-save',
            componentId: $this->getId(),
            mode: $this->editingStandardId === null ? 'create' : 'update',
            standardId: $standardCode ?? $this->editingStandardId,
            instrumentName: $this->instrumentName,
        );
    }

    /**
     * @return array{created?: bool, updated?: bool, validation?: bool, message?: string}
     */
    public function saveStandard(): array
    {
        $this->authorizeMasterDataManage();

        try {
            $this->validateStandardForm();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return ['validation' => true];
        }

        $writer = app(StandardMasterWriter::class);

        try {
            if ($this->editingStandardId !== null) {
                $writer->update($this->editingStandardId, $this->instrumentName, $this->typeSpecification, $this->serialNumber);
                $result = ['updated' => true];
            } else {
                $writer->create($this->instrumentName, $this->typeSpecification, $this->serialNumber);
                $result = ['created' => true];
            }
        } catch (StandardMasterException $exception) {
            $this->addError($exception->field === 'standard' ? 'instrumentName' : $exception->field, $exception->getMessage());

            return ['validation' => true, 'message' => $exception->getMessage()];
        }

        $this->cancelForm();
        $this->resetPage();

        return $result;
    }

    public function startEditing(int $standardId): void
    {
        $this->authorizeMasterDataManage();

        $standard = StandardMaster::on($this->readConnectionName())->find($standardId);

        if ($standard === null) {
            $this->addError('standard', 'This standard could not be found.');

            return;
        }

        $this->editingStandardId = $standardId;
        $this->adding = false;
        $this->removingStandardId = null;
        $this->instrumentName = $standard->instrument_name;
        $this->typeSpecification = (string) ($standard->type_specification ?? '');
        $this->serialNumber = (string) ($standard->serial_number ?? '');
        $this->resetValidation();
    }

    public function askToRemove(int $standardId): void
    {
        $this->authorizeMasterDataManage();

        $this->removingStandardId = $standardId;
        $this->adding = false;
        $this->editingStandardId = null;
        $this->resetValidation();
    }

    public function prepareStandardDelete(int $standardId): void
    {
        $this->authorizeMasterDataManage();

        $standard = StandardMaster::on($this->readConnectionName())->find($standardId);

        if ($standard === null) {
            $this->dispatch('instruments-desk-notification', type: 'error', message: 'This standard could not be found.');

            return;
        }

        $this->removingStandardId = $standardId;
        $this->adding = false;
        $this->editingStandardId = null;
        $this->dispatch(
            'instruments-desk-confirm-standard-master-delete',
            componentId: $this->getId(),
            standardId: $standardId,
            standardCode: $standard->standard_code,
            instrumentName: $standard->instrument_name,
            serialNumber: $standard->serial_number,
        );
    }

    /**
     * @return array{deleted?: bool, message?: string}
     */
    public function removeStandard(): array
    {
        $this->authorizeMasterDataManage();

        if ($this->removingStandardId === null) {
            return ['deleted' => false, 'message' => 'This standard could not be found.'];
        }

        try {
            app(StandardMasterWriter::class)->delete($this->removingStandardId);
        } catch (StandardMasterException $exception) {
            $message = $exception->getMessage();
            $this->removingStandardId = null;

            return ['deleted' => false, 'message' => $message];
        }

        $this->removingStandardId = null;
        $this->resetPage();

        return ['deleted' => true];
    }

    /**
     * @return LengthAwarePaginator<int, StandardMaster>
     */
    public function standards(): LengthAwarePaginator
    {
        $query = StandardMaster::on($this->readConnectionName())
            ->with([
                'assignments' => function (HasMany $query): void {
                    $query->select([
                        'instrument_type_standard_assignment_id',
                        'instrument_type_id',
                        'standard_id',
                        'assignment_order',
                    ]);
                },
                'assignments.instrumentType' => function (BelongsTo $query): void {
                    $query->select(['instrument_type_id', 'instrument_id', 'type_name']);
                },
                'assignments.instrumentType.instrument' => function (BelongsTo $query): void {
                    $query->select(['instrument_id', 'instrument_name']);
                },
            ])
            ->whereStandardMasterMatches($this->search)
            ->orderBy('standard_code')
            ;

        return $this->paginateWithValidPage(
            fn (int $page, int $total): LengthAwarePaginator => (clone $query)->paginate(
                10,
                ['*'],
                'page',
                $page,
                $total,
            ),
            fn (): int => (clone $query)->getCountForPagination(),
            10,
        );
    }

    private function readConnectionName(): string
    {
        return app(CalibrationSessionHttpRead::class)->connectionName();
    }

    private function validateStandardForm(): void
    {
        $this->validate([
            'instrumentName' => ['required', 'string', 'max:'.StandardMasterWriter::NAME_MAX],
            'typeSpecification' => ['nullable', 'string', 'max:'.StandardMasterWriter::TYPE_MAX],
            'serialNumber' => ['nullable', 'string', 'max:'.StandardMasterWriter::SERIAL_MAX],
        ], [
            'instrumentName.required' => 'Instrument Name is required.',
        ]);
    }
};
?>

<div
    class="px-4 py-8 sm:px-6 lg:px-10"
    data-component-id="{{ $this->getId() }}"
    x-data="{
        adding: $wire.entangle('adding'),
        editingStandardId: $wire.entangle('editingStandardId'),
        get standardModalOpen() { return this.adding || this.editingStandardId !== null; },
        requestCloseStandardModal() {
            window.instrumentsDeskNotifications.standardMasterDiscardConfirmation({ componentId: $root.dataset.componentId });
        },
    }"
    x-on:keydown.escape.window="if (standardModalOpen) requestCloseStandardModal()"
    x-init="$watch('standardModalOpen', (open) => $nextTick(() => open ? $refs.standardInstrumentName?.focus() : $refs.addStandardButton?.focus()))"
>
    <x-management-shell active="standards">

        <section data-management-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_1px_2px_rgb(22_49_114/0.06),0_18px_36px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="standard-master-heading">
            <div data-master-table-header>
                <div class="flex flex-col items-start justify-between gap-3 border-b border-line/80 bg-white px-5 py-4 md:flex-row md:items-center">
                    <h2 id="standard-master-heading" class="min-w-0 flex-1 text-left text-base font-semibold tracking-tight text-navy">Standard Master</h2>
                    @can('masterdata.manage')
                        <button x-ref="addStandardButton" type="button" wire:click="startAdding" class="btn-add ui-button-management-primary table-control-action w-full sm:w-auto">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                        <span>Add New Standard</span>
                        </button>
                    @endcan
                </div>
                <div data-management-toolbar data-master-table-toolbar class="grid gap-3 border-b border-line/80 bg-white px-5 py-4">
                    <label for="standard-master-search" class="table-control-label master-table-search">
                        Search
                        <input id="standard-master-search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="ui-input" placeholder="Name, Specification, Serial Number">
                    </label>
                </div>
            </div>

            @if ($this->standards()->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No standards found.</p>
            @else
                <div data-management-table class="overflow-x-auto">
                    <table class="management-table">
                        <thead>
                            <tr>
                                <th scope="col">Standard ID</th>
                                <th scope="col">Instrument Name</th>
                                <th scope="col">Type / Specification</th>
                                <th scope="col">Serial Number</th>
                                <th scope="col">Assigned To</th>
                                @can('masterdata.manage')
                                    <th scope="col">Actions</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->standards() as $standard)
                                <tr wire:key="standard-master-{{ $standard->standard_id }}">
                                    <td class="font-medium text-navy">{{ $standard->standard_code }}</td>
                                    <td class="text-navy/80">{{ $standard->instrument_name }}</td>
                                    <td class="text-navy/80">{{ filled($standard->type_specification) ? $standard->type_specification : '—' }}</td>
                                    <td class="break-words text-navy/70">{{ filled($standard->serial_number) ? $standard->serial_number : '—' }}</td>
                                    <td class="text-navy/80">
                                        @if ($standard->assignments->isEmpty())
                                            —
                                        @else
                                            <ul class="flex flex-col gap-1 text-sm">
                                                @foreach ($standard->assignments as $assignment)
                                                    <li>{{ $assignment->instrumentType?->instrument?->instrument_name ?? '—' }} · {{ $assignment->instrumentType?->type_name ?? '—' }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                    @can('masterdata.manage')
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" wire:click="startEditing({{ $standard->standard_id }})" class="management-action management-action-edit">
                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                                                    <path stroke-linecap="round" d="m13 7 4 4" />
                                                </svg>
                                                <span>Edit</span>
                                            </button>
                                            <button type="button" wire:click="prepareStandardDelete({{ $standard->standard_id }})" class="management-action management-action-danger" wire:loading.attr="disabled" wire:target="prepareStandardDelete">
                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v5M14 11v5M6 7l1 13h10l1-13M9 7V4h6v3" />
                                                </svg>
                                                <span>Delete</span>
                                            </button>
                                        </div>
                                    </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>
                    {{ $this->standards()->links('vendor.pagination.management-tailwind') }}
                </div>
            @endif
        </section>
    </x-management-shell>

    <div
        x-cloak
        x-show="standardModalOpen"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-[160ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
        role="presentation"
        x-on:click.self="requestCloseStandardModal()"
    >
        <div
            x-show="standardModalOpen"
            x-transition:enter="transition ease-out duration-[220ms]"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-[160ms]"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-2 opacity-0"
            class="w-full max-w-2xl overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_-24px_rgb(15_23_42/0.42)] motion-reduce:transition-none"
            role="dialog"
            aria-modal="true"
            aria-labelledby="standard-master-modal-heading"
            data-standard-master-modal
            x-on:click.stop
        >
            <x-modal-header icon="{{ $editingStandardId !== null ? 'pencil' : 'plus' }}" variant="light">
                <x-slot:title>
                    <h2 id="standard-master-modal-heading" class="text-base font-semibold tracking-tight text-navy" x-text="editingStandardId !== null ? 'Edit Standard' : 'Add New Standard'"></h2>
                </x-slot:title>
                <x-slot:subtitle>
                    <p class="mt-1 text-sm text-muted" x-text="editingStandardId !== null ? 'Update the selected standard information.' : 'Create a new standard in the Standard Master.'"></p>
                </x-slot:subtitle>
                <x-slot:close>
                    <button type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none" aria-label="Close" x-on:click="requestCloseStandardModal()">&times;</button>
                </x-slot:close>
            </x-modal-header>

            <form wire:submit="prepareStandardSave" class="max-h-[calc(100vh-9rem)] overflow-y-auto px-5 py-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="master-instrument-name" class="ui-label">Instrument Name <span class="text-red-700">*</span></label>
                        <input x-ref="standardInstrumentName" id="master-instrument-name" data-standard-form-field data-initial-value="{{ $instrumentName }}" type="text" wire:model="instrumentName" maxlength="150" required class="ui-input">
                        @error('instrumentName') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="master-type-specification" class="ui-label">Type / Specification <span class="font-normal text-muted">(optional)</span></label>
                        <input id="master-type-specification" data-standard-form-field data-initial-value="{{ $typeSpecification }}" type="text" wire:model="typeSpecification" maxlength="150" class="ui-input">
                        @error('typeSpecification') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="master-serial-number" class="ui-label">Serial Number <span class="font-normal text-muted">(optional)</span></label>
                        <input id="master-serial-number" data-standard-form-field data-initial-value="{{ $serialNumber }}" type="text" wire:model="serialNumber" maxlength="150" class="ui-input">
                        @error('serialNumber') <p class="ui-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="-mx-5 -mb-5 mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                    <button type="button" class="ui-button-secondary" x-on:click="requestCloseStandardModal()">Cancel</button>
                    <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="prepareStandardSave" x-text="editingStandardId !== null ? 'Save Changes' : 'Save Standard'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
