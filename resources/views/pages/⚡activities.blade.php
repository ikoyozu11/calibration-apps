<?php

use App\Authorization\ApplicationCapability;
use App\Activities\CalibrationActivityMasterException;
use App\Activities\CalibrationActivityMasterWriter;
use App\Livewire\Concerns\ClampsPagination;
use App\Authorization\AuthorizesMasterDataWrites;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\Models\CalibrationActivityMaster;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    public ?int $editingActivityId = null;

    public ?int $removingActivityId = null;

    public string $activityName = '';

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
        $this->editingActivityId = null;
        $this->removingActivityId = null;
        $this->activityName = '';
        $this->resetValidation();
    }

    public function cancelForm(): void
    {
        $this->adding = false;
        $this->editingActivityId = null;
        $this->removingActivityId = null;
        $this->activityName = '';
        $this->resetValidation();
    }

    public function prepareActivitySave(): void
    {
        $this->authorizeMasterDataManage();

        $this->validateActivityForm();

        $activityCode = $this->editingActivityId === null
            ? null
            : CalibrationActivityMaster::on($this->readConnectionName())
                ->where('activity_id', $this->editingActivityId)
                ->value('activity_code');

        $this->dispatch(
            'instruments-desk-confirm-activity-master-save',
            componentId: $this->getId(),
            mode: $this->editingActivityId === null ? 'create' : 'update',
            activityId: $this->editingActivityId,
            activityCode: $activityCode,
            activityName: $this->activityName,
        );
    }

    /**
     * @return array{created?: bool, updated?: bool, validation?: bool, message?: string}
     */
    public function saveActivity(): array
    {
        $this->authorizeMasterDataManage();

        try {
            $this->validateActivityForm();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return ['validation' => true];
        }

        $writer = app(CalibrationActivityMasterWriter::class);

        try {
            if ($this->editingActivityId !== null) {
                $writer->update($this->editingActivityId, $this->activityName);
                $result = ['updated' => true];
            } else {
                $writer->create($this->activityName);
                $result = ['created' => true];
            }
        } catch (CalibrationActivityMasterException $exception) {
            $this->addError($exception->field === 'activity' ? 'activityName' : $exception->field, $exception->getMessage());

            return ['validation' => true, 'message' => $exception->getMessage()];
        }

        $this->cancelForm();
        $this->resetPage();

        return $result;
    }

    public function startEditing(int $activityId): void
    {
        $this->authorizeMasterDataManage();

        $activity = CalibrationActivityMaster::on($this->readConnectionName())->find($activityId);

        if ($activity === null) {
            $this->addError('activity', 'This activity could not be found.');

            return;
        }

        $this->editingActivityId = $activityId;
        $this->adding = false;
        $this->removingActivityId = null;
        $this->activityName = $activity->activity_name;
        $this->resetValidation();
    }

    public function prepareActivityStatusChange(int $activityId, bool $activate): void
    {
        $this->authorizeMasterDataManage();

        $activity = CalibrationActivityMaster::on($this->readConnectionName())->find($activityId);

        if ($activity === null) {
            $this->dispatch('instruments-desk-notification', type: 'error', message: 'This activity could not be found.');

            return;
        }

        $this->dispatch(
            $activate ? 'instruments-desk-confirm-activity-reactivate' : 'instruments-desk-confirm-activity-deactivate',
            componentId: $this->getId(),
            activityId: $activityId,
            activityCode: $activity->activity_code,
            activityName: $activity->activity_name,
        );
    }

    /**
     * @return array{deactivated?: bool, message?: string}
     */
    public function deactivateActivity(int $activityId): array
    {
        $this->authorizeMasterDataManage();

        try {
            app(CalibrationActivityMasterWriter::class)->deactivate($activityId);
        } catch (CalibrationActivityMasterException $exception) {
            return ['deactivated' => false, 'message' => $exception->getMessage()];
        }

        $this->cancelForm();

        return ['deactivated' => true];
    }

    /**
     * @return array{reactivated?: bool, message?: string}
     */
    public function activateActivity(int $activityId): array
    {
        $this->authorizeMasterDataManage();

        try {
            app(CalibrationActivityMasterWriter::class)->activate($activityId);
        } catch (CalibrationActivityMasterException $exception) {
            return ['reactivated' => false, 'message' => $exception->getMessage()];
        }

        $this->cancelForm();

        return ['reactivated' => true];
    }

    public function askToRemove(int $activityId): void
    {
        $this->authorizeMasterDataManage();

        $this->removingActivityId = $activityId;
        $this->adding = false;
        $this->editingActivityId = null;
        $this->resetValidation();
    }

    public function prepareActivityDelete(int $activityId): void
    {
        $this->authorizeMasterDataManage();

        $activity = CalibrationActivityMaster::on($this->readConnectionName())->find($activityId);

        if ($activity === null) {
            $this->dispatch('instruments-desk-notification', type: 'error', message: 'This activity could not be found.');

            return;
        }

        $this->removingActivityId = $activityId;
        $this->adding = false;
        $this->editingActivityId = null;
        $this->dispatch(
            'instruments-desk-confirm-activity-delete',
            componentId: $this->getId(),
            activityId: $activityId,
            activityCode: $activity->activity_code,
            activityName: $activity->activity_name,
        );
    }

    /**
     * @return array{deleted?: bool, message?: string}
     */
    public function removeActivity(): array
    {
        $this->authorizeMasterDataManage();

        if ($this->removingActivityId === null) {
            return ['deleted' => false, 'message' => 'This activity could not be found.'];
        }

        try {
            app(CalibrationActivityMasterWriter::class)->delete($this->removingActivityId);
        } catch (CalibrationActivityMasterException $exception) {
            $message = $exception->getMessage();
            $this->removingActivityId = null;

            return ['deleted' => false, 'message' => $message];
        }

        $this->removingActivityId = null;
        $this->resetPage();

        return ['deleted' => true];
    }

    /**
     * @return LengthAwarePaginator<int, CalibrationActivityMaster>
     */
    public function activities(): LengthAwarePaginator
    {
        $query = CalibrationActivityMaster::on($this->readConnectionName())
            ->whereActivityMasterMatches($this->search)
            ->orderBy('activity_code');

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

    private function validateActivityForm(): void
    {
        $this->validate([
            'activityName' => ['required', 'string', 'max:'.CalibrationActivityMasterWriter::NAME_MAX],
        ], [
            'activityName.required' => 'Activity Name is required.',
        ]);
    }
};
?>

<div
    class="px-4 py-8 sm:px-6 lg:px-10"
    data-component-id="{{ $this->getId() }}"
    x-data="{
        adding: $wire.entangle('adding'),
        editingActivityId: $wire.entangle('editingActivityId'),
        get activityModalOpen() { return this.adding || this.editingActivityId !== null; },
        requestCloseActivityModal() {
            window.instrumentsDeskNotifications.activityMasterDiscardConfirmation({ componentId: $root.dataset.componentId });
        },
    }"
    x-on:keydown.escape.window="if (activityModalOpen) requestCloseActivityModal()"
    x-init="$watch('activityModalOpen', (open) => $nextTick(() => open ? $refs.activityName?.focus() : $refs.addActivityButton?.focus()))"
>
    <x-management-shell active="activities">

        <section data-management-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_1px_2px_rgb(22_49_114/0.06),0_18px_36px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="activity-master-heading">
            <div data-master-table-header>
                <div class="flex flex-col items-start justify-between gap-3 border-b border-line/80 bg-white px-5 py-4 md:flex-row md:items-center">
                    <h2 id="activity-master-heading" class="min-w-0 flex-1 text-left text-base font-semibold tracking-tight text-navy">Activity Master</h2>
                    @can('masterdata.manage')
                        <button x-ref="addActivityButton" type="button" wire:click="startAdding" class="btn-add ui-button-management-primary table-control-action w-full sm:w-auto">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14" />
                        </svg>
                        <span>Add New Activity</span>
                        </button>
                    @endcan
                </div>
                <div data-management-toolbar data-master-table-toolbar class="grid gap-3 border-b border-line/80 bg-white px-5 py-4">
                    <label for="activity-master-search" class="table-control-label master-table-search">
                        Search
                        <input id="activity-master-search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" class="ui-input" placeholder="Name or activity code">
                    </label>
                </div>
            </div>

            @if ($this->activities()->isEmpty())
                <p class="px-5 py-8 text-sm text-navy/70">No activities found.</p>
            @else
                <div data-management-table class="overflow-x-auto">
                    <table class="management-table">
                        <thead>
                            <tr>
                                <th scope="col">Activity Code</th>
                                <th scope="col">Activity Name</th>
                                <th scope="col">Status</th>
                                @can('masterdata.manage')
                                    <th scope="col">Actions</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->activities() as $activity)
                                <tr wire:key="activity-master-{{ $activity->activity_id }}">
                                    <td class="font-medium text-navy">{{ $activity->activity_code }}</td>
                                    <td class="text-navy/80">{{ $activity->activity_name }}</td>
                                    <td>
                                        @if ($activity->is_active)
                                            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-on-track"><span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>Active</span>
                                        @else
                                            <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-not-calibrated"><span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>Inactive</span>
                                        @endif
                                    </td>
                                    @can('masterdata.manage')
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" wire:click="startEditing({{ $activity->activity_id }})" class="management-action management-action-edit">
                                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4 16 10.5-10.5a2.12 2.12 0 0 1 3 3L7 19H4v-3Z" />
                                                    <path stroke-linecap="round" d="m13 7 4 4" />
                                                </svg>
                                                <span>Edit</span>
                                            </button>
                                            @if ($activity->is_active)
                                                <button type="button" wire:click="prepareActivityStatusChange({{ $activity->activity_id }}, false)" class="management-action management-action-neutral" wire:loading.attr="disabled" wire:target="prepareActivityStatusChange">
                                                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9" />
                                                        <path stroke-linecap="round" d="M9 9v6M15 9v6" />
                                                    </svg>
                                                    <span>Deactivate</span>
                                                </button>
                                            @else
                                                <button type="button" wire:click="prepareActivityStatusChange({{ $activity->activity_id }}, true)" class="management-action management-action-neutral" wire:loading.attr="disabled" wire:target="prepareActivityStatusChange">
                                                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                        <circle cx="12" cy="12" r="9" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.5 12 2.25 2.25L15.75 9.5" />
                                                    </svg>
                                                    <span>Activate</span>
                                                </button>
                                            @endif
                                            <button type="button" wire:click="prepareActivityDelete({{ $activity->activity_id }})" class="management-action management-action-danger" wire:loading.attr="disabled" wire:target="prepareActivityDelete">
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
                    {{ $this->activities()->links('vendor.pagination.management-tailwind') }}
                </div>
            @endif
        </section>
    </x-management-shell>

    <div
        x-cloak
        x-show="activityModalOpen"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-[160ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/40 px-4 py-8 sm:items-center motion-reduce:transition-none"
        role="presentation"
        x-on:click.self="requestCloseActivityModal()"
    >
        <div
            x-show="activityModalOpen"
            x-transition:enter="transition ease-out duration-[220ms]"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-[160ms]"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-2 opacity-0"
            class="w-full max-w-[560px] overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_-24px_rgb(15_23_42/0.42)] motion-reduce:transition-none"
            role="dialog"
            aria-modal="true"
            aria-labelledby="activity-master-modal-heading"
            data-activity-master-modal
            x-on:click.stop
        >
            <x-modal-header icon="{{ $editingActivityId !== null ? 'pencil' : 'plus' }}" variant="light">
                <x-slot:title>
                    <h2 id="activity-master-modal-heading" class="text-base font-semibold tracking-tight text-navy" x-text="editingActivityId !== null ? 'Edit Activity' : 'Add New Activity'"></h2>
                </x-slot:title>
                <x-slot:subtitle>
                    <p class="mt-1 text-sm text-muted" x-text="editingActivityId !== null ? 'Update the selected activity information.' : 'Create a new activity in the Activity Master.'"></p>
                </x-slot:subtitle>
                <x-slot:close>
                    <button type="button" class="grid size-9 shrink-0 place-items-center rounded-lg text-xl leading-none text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none" aria-label="Close" x-on:click="requestCloseActivityModal()">&times;</button>
                </x-slot:close>
            </x-modal-header>

            <form wire:submit="prepareActivitySave" class="max-h-[calc(100vh-9rem)] overflow-y-auto px-5 py-5">
                <div>
                    <label for="master-activity-name" class="ui-label">Activity Name <span class="text-red-700">*</span></label>
                    <input x-ref="activityName" id="master-activity-name" data-activity-form-field data-initial-value="{{ $activityName }}" type="text" wire:model="activityName" maxlength="255" required class="ui-input">
                    @error('activityName') <p class="ui-error">{{ $message }}</p> @enderror
                </div>

                <div class="-mx-5 -mb-5 mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                    <button type="button" class="ui-button-secondary" x-on:click="requestCloseActivityModal()">Cancel</button>
                    <button type="submit" class="ui-button-export" wire:loading.attr="disabled" wire:target="prepareActivitySave" x-text="editingActivityId !== null ? 'Save Changes' : 'Save Activity'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
