<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationSessions\CalibrationSessionConnectionException;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\CalibrationSessions\ResolveDomainActorException;
use App\CalibrationSessions\StartCalibrationException;
use App\CalibrationSessions\StartCalibrationHttpConnection;
use App\CalibrationSessions\StartCalibrationHttpException;
use App\CalibrationSessions\StartCalibrationSession;
use App\Models\Calibration;
use App\Models\Instrument;
use App\Models\InstrumentType;
use App\Navigation\NavigationStateStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $instrumentId = 0;

    #[Locked]
    public int $instrumentTypeId = 0;

    #[Url(as: 'nav_state', nullable: true)]
    public ?string $navigationState = null;

    #[Locked]
    public bool $navigationStateValidated = false;

    public string $backUrl = '';

    public string $calibrationMethod = '';

    public ?int $blockingCalibrationId = null;

    public function mount(int $instrument, int $instrumentType): void
    {
        Gate::authorize(ApplicationCapability::SessionStart->value);

        $this->instrumentId = $instrument;
        $this->instrumentTypeId = $instrumentType;
        $this->validateNavigationState();
        $this->backUrl = $this->buildBackUrl();
        $this->instrument();
        $this->instrumentType();
        $this->blockingCalibrationId = $this->activeSessionId();
    }

    #[Computed]
    public function instrument(): Instrument
    {
        return app(CalibrationSessionHttpRead::class)->instrument($this->instrumentId);
    }

    #[Computed]
    public function instrumentType(): InstrumentType
    {
        return app(CalibrationSessionHttpRead::class)->instrumentType($this->instrumentTypeId, $this->instrumentId);
    }

    public function requestStartCalibration(): void
    {
        Gate::authorize(ApplicationCapability::SessionStart->value);

        if ((int) $this->instrumentType->instrument_id !== $this->instrumentId) {
            abort(404);
        }

        $this->validate([
            'calibrationMethod' => ['required', Rule::in([Calibration::METHOD_INTERNAL, Calibration::METHOD_EXTERNAL])],
        ]);

        $this->dispatch(
            'instruments-desk-confirm-start-calibration',
            componentId: $this->getId(),
            instrumentName: (string) ($this->instrument->instrument_name ?? ''),
            instrumentType: (string) ($this->instrumentType->type_name ?? ''),
            serialNumber: (string) ($this->instrument->serial_number ?? ''),
            calibrationMethod: $this->calibrationMethod,
        );
    }

    public function startCalibration(
        StartCalibrationSession $starter,
        StartCalibrationHttpConnection $writes,
    ): array {
        Gate::authorize(ApplicationCapability::SessionStart->value);

        if ((int) $this->instrumentType->instrument_id !== $this->instrumentId) {
            abort(404);
        }

        $this->validate([
            'calibrationMethod' => ['required', Rule::in([Calibration::METHOD_INTERNAL, Calibration::METHOD_EXTERNAL])],
        ]);

        $activeId = $this->activeSessionId();

        if ($activeId !== null) {
            $this->blockingCalibrationId = $activeId;

            return $this->startFailure(StartCalibrationException::inProgressExists()->getMessage());
        }

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $calibration = $starter->start(
                $this->instrumentTypeId,
                $this->calibrationMethod,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (StartCalibrationHttpException $exception) {
            return $this->startFailure($exception->getMessage());
        } catch (CalibrationSessionConnectionException $exception) {
            return $this->startFailure(StartCalibrationHttpException::writesUnavailable()->getMessage());
        } catch (ResolveDomainActorException $exception) {
            return $this->startFailure($exception->getMessage());
        } catch (StartCalibrationException $exception) {
            if ($exception->getMessage() === StartCalibrationException::inProgressExists()->getMessage()) {
                $this->blockingCalibrationId = $this->activeSessionId();
            }

            return $this->startFailure($exception->getMessage());
        }

        $returnQuery = $this->calibrationDetailNavigationQuery();
        if ($returnQuery === []) {
            $returnQuery = ['return_tab' => 'start'];
        }

        $this->redirect(route('calibrations.show', [
            'calibration' => $calibration->calibration_id,
            ...$returnQuery,
        ]));

        return ['started' => true];
    }

    /**
     * @return array{started: false, message: string}
     */
    private function startFailure(string $message): array
    {
        $this->addError('calibrationMethod', $message);

        return [
            'started' => false,
            'message' => $message,
        ];
    }

    private function activeSessionId(): ?int
    {
        $calibrationId = Calibration::on(app(CalibrationSessionHttpRead::class)->connectionName())
            ->inProgress()
            ->where('instrument_type_id', $this->instrumentTypeId)
            ->value('calibration_id');

        return $calibrationId === null ? null : (int) $calibrationId;
    }

    private function buildBackUrl(): string
    {
        return route('calibrations.index', $this->startReturnQuery());
    }

    /**
     * @return array{nav_state?: string, return_tab: string}
     */
    private function calibrationDetailNavigationQuery(): array
    {
        return $this->navigationStateValidated && is_string($this->navigationState) && $this->navigationState !== ''
            ? ['nav_state' => $this->navigationState, 'return_tab' => 'start']
            : [];
    }

    /**
     * @return array{tab: string, worklist_state?: string}
     */
    private function startReturnQuery(): array
    {
        return $this->navigationStateValidated && is_string($this->navigationState) && $this->navigationState !== ''
            ? ['tab' => 'start', 'worklist_state' => $this->navigationState]
            : ['tab' => 'start'];
    }

    private function validateNavigationState(): void
    {
        if (! is_string($this->navigationState)
            || app(NavigationStateStore::class)->resolve(
                $this->navigationState,
                NavigationStateStore::CONTEXT_WORKLIST,
            ) === null) {
            $this->navigationState = null;
        }

        $this->navigationStateValidated = true;
    }
};
?>

<div data-start-calibration-page data-component-id="{{ $this->getId() }}" class="px-4 py-8 sm:px-6 lg:px-10">
    <div class="mx-auto flex max-w-6xl flex-col gap-6 xl:gap-8">
        <a data-start-calibration-back href="{{ $this->backUrl !== '' ? $this->backUrl : route('calibrations.index') }}" class="ui-button-outline w-fit gap-2">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" /></svg>
            Back to calibrations
        </a>
        <header data-start-calibration-hero class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#102E4A] via-[#1A4565] to-[#5684A2] px-6 py-7 shadow-[0_18px_38px_-24px_rgb(16_46_74/0.7)] sm:px-8 sm:py-8">
            <p class="text-[0.68rem] font-semibold uppercase tracking-[0.22em] text-sky-100/75">Calibration Setup</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-white sm:text-4xl">Start Calibration</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-sky-100/80 sm:text-base">Confirm the instrument and select a calibration method.</p>
        </header>

        <section data-start-calibration-panel class="ui-card overflow-hidden" aria-labelledby="start-identity-heading">
            <div class="border-b border-slate-200/80 px-5 py-4 sm:px-6"><h2 id="start-identity-heading" class="text-base font-semibold tracking-tight text-navy">Instrument Information</h2></div>
            <dl class="instrument-detail-identity-grid grid gap-x-6 px-5 sm:px-6 lg:grid-cols-3">
                @foreach ([['Instrument Name', $this->instrument->instrument_name], ['Instrument Type', $this->instrumentType->type_name], ['Serial Number', $this->instrument->serial_number], ['Asset Number', $this->instrumentType->asset_number], ['Brand', $this->instrumentType->brand], ['Model', $this->instrumentType->model]] as [$label, $value])
                    <div class="min-w-0 py-4"><dt class="text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-muted">{{ $label }}</dt><dd class="mt-1 break-words text-sm font-semibold leading-6 text-navy">{{ filled($value) ? $value : '—' }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section data-start-calibration-panel class="ui-card overflow-hidden" aria-labelledby="start-method-heading">
            <div class="border-b border-slate-200/80 px-5 py-4 sm:px-6"><h2 id="start-method-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Method</h2><p class="mt-1 text-sm text-muted">Select how the calibration will be performed.</p></div>
            <div class="px-5 py-5 sm:px-6 sm:py-6">
                @if ($blockingCalibrationId !== null)
                    <p class="ui-error">{{ StartCalibrationException::inProgressExists()->getMessage() }}</p>
                    <a href="{{ route('calibrations.show', ['calibration' => $blockingCalibrationId, ...$this->calibrationDetailNavigationQuery()]) }}" class="ui-button-export mt-4 inline-flex">
                        Open Session
                    </a>
                @else
                    <form wire:submit="requestStartCalibration" class="flex flex-col gap-5">
                        <fieldset><legend class="sr-only">Calibration method</legend><div class="grid gap-4 md:grid-cols-2">
                            @foreach ([['value' => Calibration::METHOD_INTERNAL, 'title' => 'Internal Calibration', 'description' => 'Performed by our calibration team.'], ['value' => Calibration::METHOD_EXTERNAL, 'title' => 'External Calibration', 'description' => 'Performed by an external calibration provider.']] as $method)
                                <label class="group relative flex cursor-pointer rounded-xl border border-slate-200 bg-white p-4 transition-colors hover:border-[#8FA9BE] has-[:checked]:border-[#1D4E73] has-[:checked]:bg-[#EEF5FA] focus-within:outline focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#1D4E73]"><input class="peer sr-only" type="radio" name="calibrationMethod" value="{{ $method['value'] }}" wire:model.live="calibrationMethod"><span class="flex min-w-0 gap-3"><span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#EEF5FA] text-[#1D4E73]" aria-hidden="true">@if ($method['value'] === Calibration::METHOD_INTERNAL)<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M7 4.75A1.75 1.75 0 0 1 8.75 3h6.5A1.75 1.75 0 0 1 17 4.75V6h1.25A1.75 1.75 0 0 1 20 7.75v12.5A1.75 1.75 0 0 1 18.25 22H5.75A1.75 1.75 0 0 1 4 20.25V7.75A1.75 1.75 0 0 1 5.75 6H7V4.75Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 15 2.25 2.25L16 11.5"/></svg>@else<svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5m-9 4h5m-5 4h3"/></svg>@endif</span><span class="min-w-0"><span class="block text-sm font-semibold text-navy">{{ $method['title'] }}</span><span class="mt-1 block text-sm leading-5 text-muted">{{ $method['description'] }}</span></span></span><span class="absolute right-4 top-4 size-4 rounded-full border-2 border-slate-300 bg-white peer-checked:border-[#1D4E73] peer-checked:bg-[#1D4E73]" aria-hidden="true"></span></label>
                            @endforeach
                        </div></fieldset>
                        @if ($calibrationMethod === Calibration::METHOD_INTERNAL)
                            <div class="flex gap-3 rounded-xl border border-slate-200 bg-[#F5F8FB] px-4 py-3 text-sm leading-5 text-muted"><svg class="mt-0.5 size-4 shrink-0 text-[#1D4E73]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 10v6m0-9h.01"/></svg><p>Temperature and Relative Humidity are entered later while recording the calibration session.</p></div>
                        @elseif ($calibrationMethod === Calibration::METHOD_EXTERNAL)
                            <div class="flex gap-3 rounded-xl border border-slate-200 bg-[#F5F8FB] px-4 py-3 text-sm leading-5 text-muted"><svg class="mt-0.5 size-4 shrink-0 text-[#1D4E73]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 10v6m0-9h.01"/></svg><p>Continue using the external calibration and vendor certificate workflow.</p></div>
                        @endif
                        @error('calibrationMethod')<p class="ui-error">{{ $message }}</p>@enderror
                        <div class="flex justify-end border-t border-slate-200/80 pt-5"><button type="submit" class="ui-button-export w-full sm:w-auto" wire:loading.attr="disabled" wire:target="requestStartCalibration" @disabled($calibrationMethod === '')><svg aria-hidden="true" class="size-4" viewBox="0 0 20 20" fill="currentColor"><path d="M6.5 4.75a1 1 0 0 1 1.54-.84l7.5 5.25a1 1 0 0 1 0 1.68l-7.5 5.25A1 1 0 0 1 6.5 15.25v-10.5Z" /></svg>Start Calibration</button></div>
                    </form>
                @endif
            </div>
        </section>
    </div>
</div>
