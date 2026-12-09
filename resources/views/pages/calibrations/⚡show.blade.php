<?php

use App\Authorization\ApplicationCapability;
use App\CalibrationDueDateCalculator;
use App\CalibrationLabels\CalibrationLabelRenderer;
use App\CalibrationSessions\CalibrationSessionConnectionException;
use App\CalibrationSessions\CalibrationSessionDetailPresenter;
use App\CalibrationSessions\CalibrationSessionHttpRead;
use App\CalibrationSessions\CalibrationSessionRequirementPolicy;
use App\CalibrationSessions\CancelCalibrationSession;
use App\CalibrationSessions\CancelCalibrationSessionException;
use App\CalibrationSessions\CompleteCalibrationSession;
use App\CalibrationSessions\CompleteCalibrationSessionException;
use App\CalibrationSessions\ConfirmEnvironmentConfiguration;
use App\CalibrationSessions\ConfirmEnvironmentConfigurationException;
use App\CalibrationSessions\MaterializeCalibrationTestTemplateValues;
use App\CalibrationSessions\MaterializeCalibrationTestTemplateValuesException;
use App\CalibrationSessions\PinCalibrationTestTables;
use App\CalibrationSessions\PinCalibrationTestTablesException;
use App\CalibrationSessions\RecordCalibrationActivity;
use App\CalibrationSessions\RecordCalibrationActivityException;
use App\CalibrationSessions\RecordCalibrationEnvironmentMeasurement;
use App\CalibrationSessions\RecordCalibrationEnvironmentMeasurementException;
use App\CalibrationSessions\RecordCalibrationSessionFields;
use App\CalibrationSessions\RecordCalibrationSessionFieldsException;
use App\CalibrationSessions\RecordCalibrationSessionHttpConnection;
use App\CalibrationSessions\RecordCalibrationSessionHttpException;
use App\CalibrationSessions\RecordCalibrationStandardUsage;
use App\CalibrationSessions\RecordCalibrationStandardUsageException;
use App\CalibrationSessions\RecordCalibrationTestResult;
use App\CalibrationSessions\RecordCalibrationTestResultException;
use App\CalibrationSessions\RecordExternalCalibrationVendor;
use App\CalibrationSessions\RecordExternalCalibrationVendorException;
use App\CalibrationSessions\RemoveExternalCalibrationDocument;
use App\CalibrationSessions\RemoveExternalCalibrationDocumentException;
use App\CalibrationSessions\ResolveCalibrationRequirement;
use App\CalibrationSessions\ResolveCalibrationRequirementException;
use App\CalibrationSessions\ResolveDomainActorException;
use App\CalibrationSessions\SaveCalibrationSessionChanges;
use App\CalibrationSessions\SaveCalibrationSessionChangesException;
use App\CalibrationSessions\SaveExternalCalibrationSessionChanges;
use App\CalibrationSessions\SaveExternalCalibrationSessionChangesException;
use App\CalibrationSessions\StoreExternalCalibrationDocument;
use App\CalibrationSessions\StoreExternalCalibrationDocumentException;
use App\Models\Calibration;
use App\Models\CalibrationScope;
use App\Models\Instrument;
use App\Models\InstrumentType;
use App\Models\InstrumentTypeRequirement;
use App\Navigation\NavigationStateStore;
use App\Models\TestPoint;
use App\Models\TestProfileVersion;
use App\Reports\CalibrationReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $calibrationId = 0;

    #[Locked]
    public string $calibrationPageTitle = 'Calibration Detail';

    #[Locked]
    public string $persistedBaselineToken = '';

    #[Locked]
    public string $editableBaselineToken = '';

    #[Locked]
    public bool $hasUnsavedChanges = false;

    #[Locked]
    public bool $savingCalibrationChanges = false;

    #[Locked]
    public bool $completionAcknowledgementOpen = false;

    #[Locked]
    public bool $cancellationAcknowledgementOpen = false;

    public bool $hasSavedCalibrationChanges = false;

    public int $reportInstrumentId = 0;

    public int $reportInstrumentTypeId = 0;

    public int $reportYear = 0;

    public string $reportBackUrl = '';

    public string $returnTab = 'calibrations';

    #[Url(as: 'nav_state', nullable: true)]
    public ?string $navigationState = null;

    #[Locked]
    public string $navigationContext = '';

    #[Url(except: 'detail', history: true)]
    public string $tab = 'detail';

    private ?Calibration $loadedCalibration = null;

    public ?string $cancellationActorDisplayName = null;

    public string $resolvedMode = '';

    public string $resolutionReason = '';

    public ?string $pinStatus = null;

    public ?string $recoverStatus = null;

    public string $completionDate = '';

    public string $completionDue = '';

    #[Locked]
    public bool $operationalFormInitialized = false;

    public string $autoSuggestedDue = '';

    public string $resume = '';

    public bool $cancellationModalOpen = false;

    public string $cancellationReason = '';

    public string $externalVendorName = '';

    public mixed $externalCertificatePdf = null;

    /**
     * @var array<string, string>
     */
    public array $resultInputs = [];

    public ?string $resultStatus = null;

    public ?string $resultStatusKey = null;

    public string $standardsResolvedMode = '';

    public string $standardsResolutionReason = '';

    public string $usageStandardId = '';

    /**
     * @var list<string>
     */
    public array $draftStandardIds = [];

    public bool $addingStandards = false;

    public string $standardSearch = '';

    /**
     * @var list<string>
     */
    public array $modalStandardIds = [];

    public string $newUsageRange = '';

    public string $newUsageUnit = '';

    public string $newUsagePurpose = '';

    public string $newUsageRemarks = '';

    /**
     * @var array<string, array{range: string, unit: string, purpose: string, remarks: string}>
     */
    public array $usageDetails = [];

    public ?int $removingUsageId = null;

    public ?string $usageStatus = null;

    public ?string $usageStatusKey = null;

    public string $activityResolvedMode = '';

    public string $activityResolutionReason = '';

    public string $selectedActivityId = '';

    /**
     * @var list<string>
     */
    public array $selectedActivityIds = [];

    public bool $addingActivities = false;

    public string $activitySearch = '';

    /**
     * @var list<string>
     */
    public array $modalActivityIds = [];

    public string $newActivityDescription = '';

    public string $newActivityResult = '';

    /**
     * @var array<string, array{description: string, result: string}>
     */
    public array $activityDetails = [];

    public ?int $removingActivityId = null;

    public ?string $activityStatus = null;

    public ?string $activityStatusKey = null;

    public string $environmentResolvedMode = '';

    public string $environmentResolutionReason = '';

    public string $environmentConfirmationReason = '';

    /**
     * @var array<string, string>
     */
    public array $environmentInputs = [];

    public ?string $environmentStatus = null;

    public ?string $environmentStatusKey = null;

    public function mount(
        int $calibration = 0,
        ?int $instrument = null,
        ?int $instrumentType = null,
        ?int $year = null,
    ): void {
        Gate::authorize(ApplicationCapability::HistoryView->value);

        $this->calibrationId = $calibration;
        $this->tab = in_array((string) request()->query('tab'), ['detail', 'certificate', 'label'], true)
            ? (string) request()->query('tab')
            : 'detail';
        $this->validateNavigationState();
        $this->returnTab = $this->resolveReturnTab();
        if ($calibration > 0) {
            $this->loadCalibrationDetail();
            $this->reportBackUrl = $this->buildReturnUrl();

            if ((string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS) {
                $this->tab = 'detail';
            }
        } else {
            $this->loadReportContext($instrument, $instrumentType, $year);
        }
        if ($this->tab === 'certificate' && ! $this->canShowCertificateTab()) {
            $this->tab = 'detail';
        }
        if ($this->tab === 'label' && ! $this->canShowCalibrationLabel()) {
            $this->tab = 'detail';
        }
        if (! $this->isReportEmpty()) {
            $this->syncSelectedActivityIds();
            $this->hydrateDraftStandards();
            $this->syncExternalVendorInput();

            if ($this->isInternalSession() || $this->isExternalSession()) {
                $this->initializePersistedBaseline();
            }
        }
    }

    #[Computed]
    public function calibration(): Calibration
    {
        return $this->currentCalibration();
    }

    public function rendering(): void
    {
        if (! $this->isReportEmpty()) {
            $this->loadCalibrationDetail();

            if (($this->isInternalSession() || $this->isExternalSession())
                && ($this->persistedBaselineToken === '' || $this->editableBaselineToken === '')) {
                $this->initializePersistedBaseline();
            }

            $this->refreshUnsavedChanges();
        }
    }

    public function updatedResume(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedExternalVendorName(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedExternalCertificatePdf(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedEnvironmentInputs(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedSelectedActivityIds(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedDraftStandardIds(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedResultInputs(): void
    {
        $this->refreshUnsavedChanges();
    }

    public function updatedCompletionDate(string $value): void
    {
        $value = trim($value);

        if ($value === '') {
            $this->autoSuggestedDue = '';
            $this->refreshUnsavedChanges();

            return;
        }

        try {
            $suggestedDue = app(CalibrationDueDateCalculator::class)->calculate(
                $value,
                $this->configuredCalibrationIntervalMonths(),
            );
        } catch (\InvalidArgumentException $exception) {
            $this->autoSuggestedDue = '';
            $this->addError('completionDue', $exception->getMessage());
            $this->refreshUnsavedChanges();

            return;
        }

        $this->completionDue = $suggestedDue;
        $this->autoSuggestedDue = $suggestedDue;

        $this->refreshUnsavedChanges();
    }

    public function calibrationDueHint(): ?string
    {
        $months = $this->calibrationIntervalMonths();

        return $months > 0
            ? 'Calibration due date follows the configured '.$months.'-month instrument calibration interval.'
            : null;
    }

    private function calibrationIntervalMonths(): int
    {
        try {
            return app(CalibrationDueDateCalculator::class)->intervalMonths(
                $this->configuredCalibrationIntervalMonths(),
            );
        } catch (\InvalidArgumentException) {
            return 0;
        }
    }

    private function configuredCalibrationIntervalMonths(): ?int
    {
        $configured = $this->currentCalibration()->instrumentType?->calibration_interval_months;

        return $configured === null ? null : (int) $configured;
    }

    public function updatedCompletionDue(string $value): void
    {
        if ($value !== $this->autoSuggestedDue) {
            $this->autoSuggestedDue = '';
        }

        $this->refreshUnsavedChanges();
    }

    public function resolveTestProfileRequirement(
        ResolveCalibrationRequirement $resolver,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->assertWritablePinningContext()) {
            return;
        }

        $this->validate([
            'resolvedMode' => ['required', Rule::in([
                InstrumentTypeRequirement::MODE_REQUIRED,
                InstrumentTypeRequirement::MODE_OPTIONAL,
            ])],
            'resolutionReason' => ['required', 'string'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $resolver->resolve(
                (int) $this->currentCalibration()->calibration_id,
                InstrumentTypeRequirement::CATEGORY_TEST_PROFILE,
                $this->resolvedMode,
                $this->resolutionReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('resolvedMode', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('resolvedMode', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('resolvedMode', $exception->getMessage());

            return;
        } catch (ResolveCalibrationRequirementException $exception) {
            $this->addError('resolvedMode', $exception->getMessage());

            return;
        }

        $this->resolvedMode = '';
        $this->resolutionReason = '';
        $this->pinStatus = 'The test profile requirement was resolved.';
        $this->dispatchNotification('success', $this->pinStatus);
        $this->loadCalibrationDetail();
    }

    public function pinTestTables(
        PinCalibrationTestTables $pin,
        MaterializeCalibrationTestTemplateValues $materialize,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->assertWritablePinningContext()) {
            return;
        }

        $this->refreshUnsavedChanges();

        try {
            $connection = $writes->resolve();
            $pin->pin((int) $this->currentCalibration()->calibration_id, $connection);
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('pinTestTables', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('pinTestTables', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (PinCalibrationTestTablesException $exception) {
            $this->addError('pinTestTables', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        try {
            $materialize->materialize((int) $this->currentCalibration()->calibration_id, $writes->resolve());
            $this->pinStatus = 'Test tables were pinned to this session.';
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->pinStatus = 'Test tables were pinned, but template values could not be copied.';
            $this->addError('pinTestTables', $exception->getMessage());
            $this->dispatchNotification('error', $this->pinStatus);

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->pinStatus = 'Test tables were pinned, but template values could not be copied.';
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('pinTestTables', $message);
            $this->dispatchNotification('error', $this->pinStatus);

            return;
        } catch (MaterializeCalibrationTestTemplateValuesException $exception) {
            $this->pinStatus = 'Test tables were pinned, but template values could not be copied.';
            $this->addError('pinTestTables', $exception->getMessage());
            $this->dispatchNotification('error', $this->pinStatus);

            return;
        }

        $this->loadCalibrationDetail();
        $initializedTables = collect($this->testComponents['tables'] ?? [])
            ->map(static fn (array $table): string => (string) ($table['title'] ?? ''))
            ->filter(static fn (string $title): bool => $title !== '')
            ->values()
            ->all();
        $this->dispatch('instruments-desk-test-tables-pinned',
            tableNames: $initializedTables,
            tableCount: count($initializedTables),
        );
    }

    public function requestRecoverTemplateValues(int $scopeId): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canRecoverTemplateValues($scopeId)) {
            return;
        }

        $this->refreshUnsavedChanges();

        if ($this->hasUnsavedChanges) {
            $this->addError('recoverTemplateValues', 'Save pending calibration changes before recovering template values.');

            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-template-recovery',
            componentId: $this->getId(),
            scopeId: $scopeId,
            title: 'Recover Template Values?',
            text: 'This will copy the missing template values into the frozen Test Table snapshot.',
            confirmText: 'Recover Values',
            cancelText: 'Cancel',
        );
    }

    public function recoverTemplateValues(
        int $scopeId,
        MaterializeCalibrationTestTemplateValues $materialize,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('recoverTemplateValues');
        $this->recoverStatus = null;
        $this->loadCalibrationDetail();
        $this->refreshUnsavedChanges();

        if ($this->hasUnsavedChanges) {
            $this->addError('recoverTemplateValues', 'Save pending calibration changes before recovering template values.');

            return;
        }

        if (! $this->isInternalSession()) {
            $this->addError('recoverTemplateValues', MaterializeCalibrationTestTemplateValuesException::unsupportedCalibrationMethod()->getMessage());

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('recoverTemplateValues', MaterializeCalibrationTestTemplateValuesException::invalidSessionStatus()->getMessage());

            return;
        }

        $classification = $this->scopeTemplateMaterialization($scopeId);

        if ($classification === null || $classification['state'] === 'unpinned') {
            $this->addError('recoverTemplateValues', 'This Test Table is not pinned.');

            return;
        }

        if ($this->hasTemplateMaterializationState('invalid_snapshot')) {
            $this->addError('recoverTemplateValues', MaterializeCalibrationTestTemplateValuesException::malformedFrozenSnapshot()->getMessage());

            return;
        }

        if ($classification['state'] === 'complete') {
            $this->addError('recoverTemplateValues', 'Template values for this Test Table are already complete.');

            return;
        }

        if ($classification['state'] === 'conflict' || $this->hasTemplateMaterializationState('conflict')) {
            $this->addError('recoverTemplateValues', MaterializeCalibrationTestTemplateValuesException::conflictingResultCell()->getMessage());

            return;
        }

        if ($classification['state'] !== 'missing_template') {
            $this->addError('recoverTemplateValues', MaterializeCalibrationTestTemplateValuesException::malformedFrozenSnapshot()->getMessage());

            return;
        }

        try {
            $materialize->materialize((int) $this->currentCalibration()->calibration_id, $writes->resolve());
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('recoverTemplateValues', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('recoverTemplateValues', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (MaterializeCalibrationTestTemplateValuesException $exception) {
            $this->addError('recoverTemplateValues', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->recoverStatus = 'Missing template values were recovered.';
        $this->dispatchNotification('success', $this->recoverStatus);
    }

    public function completeSession(
        CompleteCalibrationSession $complete,
        SaveCalibrationSessionChanges $changes,
        RecordCalibrationSessionHttpConnection $writes,
    ): bool {
        Gate::authorize(ApplicationCapability::SessionComplete->value);

        $this->resetErrorBag(['completeSession', 'completionDate', 'completionDue']);
        $this->loadCalibrationDetail();
        $this->refreshUnsavedChanges();

        if ($this->hasUnsavedChanges || $this->savingCalibrationChanges) {
            $this->addError('completeSession', 'Save your pending calibration changes before completing the session.');

            return false;
        }

        try {
            $changes->assertCurrentBaseline(
                (int) $this->currentCalibration()->calibration_id,
                $this->persistedBaselineToken,
                $writes->resolve(),
            );
        } catch (SaveCalibrationSessionChangesException $exception) {
            $this->addError('completeSession', $exception->getMessage());

            return false;
        }

        if (! $this->isInternalSession()) {
            $this->addError('completeSession', 'This Complete action is available only for an internal calibration session.');

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('completeSession', CompleteCalibrationSessionException::invalidSessionStatus()->getMessage());

            return false;
        }

        $calibrationDate = trim($this->completionDate);
        $calibrationDue = trim($this->completionDue);

        if ($calibrationDate === '') {
            $this->addError('completionDate', 'Calibration Date is required.');
        }

        if ($calibrationDue === '') {
            $this->addError('completionDue', 'Calibration Due is required.');
        }

        if ($this->getErrorBag()->has('completionDate') || $this->getErrorBag()->has('completionDue')) {
            return false;
        }

        try {
            $complete->complete(
                (int) $this->currentCalibration()->calibration_id,
                $calibrationDate,
                $calibrationDue,
                $writes->resolve(),
                $this->persistedBaselineToken,
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('completeSession', $exception->getMessage());

            return false;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('completeSession', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return false;
        } catch (CompleteCalibrationSessionException $exception) {
            $this->addError('completeSession', $exception->getMessage());

            return false;
        } catch (SaveCalibrationSessionChangesException $exception) {
            $this->addError('completeSession', $exception->getMessage());

            return false;
        }

        $this->completionAcknowledgementOpen = true;
        $this->loadCalibrationDetail();
        $this->dispatch(
            'instruments-desk-terminal-success',
            icon: 'success',
            title: 'Calibration Completed!',
            text: 'The calibration session has been completed.',
            confirmText: 'View Completed Session',
            completionType: 'internal',
            calibrationId: (int) $this->currentCalibration()->calibration_id,
        );

        return true;
    }

    public function saveDates(
        RecordCalibrationSessionFields $fields,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);
        if ($this->rejectUnifiedImmediatePersistence('saveDates')) {
            return;
        }
        $this->resetErrorBag(['saveDates', 'completionDate', 'completionDue']);

        try {
            $fields->dates($this->calibrationId, $this->completionDate, $this->completionDue, $writes->resolve());
        } catch (RecordCalibrationSessionHttpException|CalibrationSessionConnectionException $exception) {
            $message = $exception instanceof RecordCalibrationSessionHttpException
                ? $exception->getMessage()
                : RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveDates', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationSessionFieldsException $exception) {
            $this->addError('saveDates', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->dispatchNotification('success', 'Calibration dates saved.');
    }

    public function saveResume(
        RecordCalibrationSessionFields $fields,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);
        if ($this->rejectUnifiedImmediatePersistence('saveResume')) {
            return;
        }
        $this->resetErrorBag('saveResume');

        try {
            $fields->resume($this->calibrationId, $this->resume, $writes->resolve());
        } catch (RecordCalibrationSessionHttpException|CalibrationSessionConnectionException $exception) {
            $message = $exception instanceof RecordCalibrationSessionHttpException
                ? $exception->getMessage()
                : RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveResume', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationSessionFieldsException $exception) {
            $this->addError('saveResume', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->dispatchNotification('success', 'Resume saved.');
    }

    public function saveChanges(
        SaveCalibrationSessionChanges $changes,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('saveChanges');
        $this->refreshUnsavedChanges();

        if (! $this->isInternalSession()
            || (string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS
        ) {
            $this->addError('saveChanges', SaveCalibrationSessionChangesException::invalidSession()->getMessage());

            return;
        }

        try {
            $this->validateResultInputMutations();
        } catch (SaveCalibrationSessionChangesException $exception) {
            $errorKey = $exception->resultKey === null
                ? 'saveChanges'
                : 'resultInputs.'.$exception->resultKey;
            $this->addError($errorKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        if (! $this->hasUnsavedChanges || $this->savingCalibrationChanges) {
            return;
        }

        $this->savingCalibrationChanges = true;

        try {
            $savedState = $changes->save(
                (int) $this->currentCalibration()->calibration_id,
                $this->pendingChangeSet($changes),
                $this->persistedBaselineToken,
                $writes->resolve(),
            );
        } catch (SaveCalibrationSessionChangesException $exception) {
            $errorKey = $exception->resultKey === null
                ? 'saveChanges'
                : 'resultInputs.'.$exception->resultKey;
            $this->addError($errorKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (\Throwable) {
            $message = 'The calibration changes could not be saved. Your pending changes were kept.';
            $this->addError('saveChanges', $message);
            $this->dispatchNotification('error', $message);

            return;
        } finally {
            $this->savingCalibrationChanges = false;
        }

        $this->loadCalibrationDetail();
        $this->syncSelectedActivityIds();
        $this->hydrateDraftStandards();
        $this->persistedBaselineToken = $changes->encodeBaseline($savedState);
        $this->editableBaselineToken = $this->persistedBaselineToken;
        $this->hasUnsavedChanges = false;
        $this->hasSavedCalibrationChanges = true;
        $this->dispatch('instruments-desk-calibration-saved',
            sessionStatus: (string) $this->currentCalibration()->session_status,
        );
    }

    public function saveExternalChanges(
        SaveExternalCalibrationSessionChanges $changes,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag(['saveExternalChanges', 'completionDate', 'completionDue', 'externalVendorName', 'resume', 'externalCertificatePdf']);
        $this->refreshUnsavedChanges();

        if (! $this->isExternalSession()
            || (string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS
        ) {
            $this->addError('saveExternalChanges', SaveExternalCalibrationSessionChangesException::invalidSessionStatus()->getMessage());

            return;
        }

        if (! $this->hasUnsavedChanges && $this->externalCertificatePdf === null) {
            return;
        }

        $document = null;

        if ($this->externalCertificatePdf !== null) {
            if (! $this->externalCertificatePdf instanceof TemporaryUploadedFile
                && ! $this->externalCertificatePdf instanceof UploadedFile
            ) {
                $this->addError('externalCertificatePdf', 'A valid vendor PDF selection is required.');

                return;
            }

            $detectedMime = (string) $this->externalCertificatePdf->getMimeType();
            if ((string) config('calibration.documents.allowed_mime') !== $detectedMime) {
                $this->addError('externalCertificatePdf', 'The vendor file must be a PDF.');

                return;
            }

            try {
                $contents = $this->externalCertificatePdf->get();
            } catch (Throwable) {
                $this->addError('externalCertificatePdf', 'The temporary PDF upload could not be read.');

                return;
            }

            if (! is_string($contents) || $contents === '') {
                $this->addError('externalCertificatePdf', 'The PDF contents are required.');

                return;
            }

            $document = [
                'filename' => (string) $this->externalCertificatePdf->getClientOriginalName(),
                'contents' => $contents,
                'user_id' => (int) Auth::id(),
            ];
        }

        if (($document['user_id'] ?? 0) < 1 && $this->externalCertificatePdf !== null) {
            abort(403);
        }

        $this->savingCalibrationChanges = true;

        try {
            $changes->save(
                (int) $this->currentCalibration()->calibration_id,
                $this->completionDate,
                $this->completionDue,
                $this->externalVendorName,
                $this->resume,
                $document,
                $writes->resolve(),
            );
        } catch (SaveExternalCalibrationSessionChangesException $exception) {
            $this->addError('saveExternalChanges', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (RecordCalibrationSessionHttpException|CalibrationSessionConnectionException $exception) {
            $message = $exception instanceof RecordCalibrationSessionHttpException
                ? $exception->getMessage()
                : RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveExternalChanges', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (StoreExternalCalibrationDocumentException $exception) {
            $this->addError('externalCertificatePdf', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (Throwable) {
            $message = 'The external calibration changes could not be saved. Your pending changes were kept.';
            $this->addError('saveExternalChanges', $message);
            $this->dispatchNotification('error', $message);

            return;
        } finally {
            $this->savingCalibrationChanges = false;
        }

        $this->externalCertificatePdf = null;
        $this->loadCalibrationDetail();
        $this->syncExternalVendorInput();
        $this->initializePersistedBaseline();
        $this->hasUnsavedChanges = false;
        $this->hasSavedCalibrationChanges = true;
        $this->dispatch('instruments-desk-calibration-saved',
            sessionStatus: (string) $this->currentCalibration()->session_status,
            calibrationMethod: Calibration::METHOD_EXTERNAL,
            certificateSaved: $document !== null,
        );

        if ($document !== null) {
            $this->dispatch('instruments-desk-external-pdf-saved', componentId: $this->getId());
        }
    }

    public function requestCompleteSession(SaveCalibrationSessionChanges $changes, RecordCalibrationSessionHttpConnection $writes): void
    {
        Gate::authorize(ApplicationCapability::SessionComplete->value);

        $this->loadCalibrationDetail();
        $this->refreshUnsavedChanges();

        if ($this->hasUnsavedChanges || $this->savingCalibrationChanges) {
            $this->addError('completeSession', 'Save your pending calibration changes before completing the session.');

            return;
        }

        try {
            $changes->assertCurrentBaseline(
                (int) $this->currentCalibration()->calibration_id,
                $this->persistedBaselineToken,
                $writes->resolve(),
            );
        } catch (SaveCalibrationSessionChangesException $exception) {
            $this->addError('completeSession', $exception->getMessage());

            return;
        }

        if (! $this->isInternalSession()) {
            $this->addError('completeSession', 'This Complete action is available only for an internal calibration session.');

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('completeSession', CompleteCalibrationSessionException::invalidSessionStatus()->getMessage());

            return;
        }

        $completionBlockers = app(CompleteCalibrationSession::class)->completionBlockers(
            (int) $this->currentCalibration()->calibration_id,
            trim($this->completionDate),
            trim($this->completionDue),
            $writes->resolve(),
        );

        if ($completionBlockers !== []) {
            $this->addError(
                'completeSession',
                'Complete the following requirements before finalizing: '.implode(' · ', $completionBlockers),
            );

            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-completion',
            componentId: $this->getId(),
            completionMethod: 'completeSession',
            title: 'Complete Calibration',
            text: 'After completion, this calibration session will become read-only. Do you want to continue?',
            confirmText: 'Confirm Completion',
            cancelText: 'Keep Session',
        );
    }

    public function openCancellationModal(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->savingCalibrationChanges) {
            $this->addError('cancelSession', 'Wait for the calibration changes to finish saving before cancelling.');

            return;
        }

        $this->resetErrorBag(['cancelSession', 'cancellationReason']);
        $this->loadCalibrationDetail();

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('cancelSession', CancelCalibrationSessionException::invalidSessionStatus()->getMessage());

            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-cancellation',
            componentId: $this->getId(),
            title: 'Cancel Calibration',
            text: 'This keeps the session and all recorded calibration data in history. Cancellation cannot be undone.',
            confirmText: 'Confirm Cancellation',
            cancelText: 'Keep Session',
            hasUnsavedChanges: $this->hasUnsavedChanges,
        );
    }

    public function closeCancellationModal(): void
    {
        $this->cancellationModalOpen = false;
        $this->cancellationReason = '';
        $this->resetErrorBag(['cancelSession', 'cancellationReason']);
    }

    public function cancelSession(
        CancelCalibrationSession $cancel,
        RecordCalibrationSessionHttpConnection $writes,
    ): bool {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->savingCalibrationChanges) {
            $this->addError('cancelSession', 'Wait for the calibration changes to finish saving before cancelling.');

            return false;
        }

        $this->resetErrorBag(['cancelSession', 'cancellationReason']);
        $this->loadCalibrationDetail();

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('cancelSession', CancelCalibrationSessionException::invalidSessionStatus()->getMessage());

            return false;
        }

        $this->validate([
            'cancellationReason' => ['required', 'string', 'max:5000'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $cancel->cancel(
                (int) $this->currentCalibration()->calibration_id,
                $this->cancellationReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('cancelSession', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return false;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('cancelSession', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());
            $this->dispatchNotification('error', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return false;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('cancelSession', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return false;
        } catch (CancelCalibrationSessionException $exception) {
            $this->addError('cancelSession', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return false;
        }

        $this->cancellationAcknowledgementOpen = true;
        $this->loadCalibrationDetail();
        $this->cancellationModalOpen = false;
        $this->cancellationReason = '';
        $this->dispatch(
            'instruments-desk-terminal-success',
            icon: 'info',
            title: 'Calibration Cancelled',
            text: 'The calibration session has been cancelled.',
            confirmText: 'View Cancelled Session',
            cancellationType: 'internal',
            calibrationId: (int) $this->currentCalibration()->calibration_id,
        );

        return true;
    }

    public function requestCompleteExternalSession(): void
    {
        Gate::authorize(ApplicationCapability::SessionComplete->value);

        $this->loadCalibrationDetail();

        if (! $this->isExternalSession()) {
            $this->addError('completeExternalSession', 'This Complete action is available only for an external calibration session.');

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('completeExternalSession', CompleteCalibrationSessionException::invalidSessionStatus()->getMessage());

            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-completion',
            componentId: $this->getId(),
            completionMethod: 'completeExternalSession',
            completionType: 'external',
            title: 'Complete Calibration',
            text: 'After completion, this calibration session will become read-only. Do you want to continue?',
            confirmText: 'Confirm Completion',
            cancelText: 'Keep Session',
        );
    }

    public function saveExternalVendor(
        RecordExternalCalibrationVendor $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag(['saveExternalVendor', 'externalVendorName']);
        $this->loadCalibrationDetail();

        if (! $this->isExternalSession()) {
            $message = RecordExternalCalibrationVendorException::unsupportedCalibrationMethod()->getMessage();
            $this->addError('saveExternalVendor', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $message = RecordExternalCalibrationVendorException::invalidSessionStatus()->getMessage();
            $this->addError('saveExternalVendor', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $recorder->record(
                (int) $this->currentCalibration()->calibration_id,
                $this->externalVendorName === '' ? null : $this->externalVendorName,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('saveExternalVendor', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveExternalVendor', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordExternalCalibrationVendorException $exception) {
            $this->addError('externalVendorName', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->syncExternalVendorInput();
        $this->dispatchNotification('success', 'The vendor name was saved.');
    }

    public function uploadExternalDocument(
        StoreExternalCalibrationDocument $store,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag(['uploadExternalDocument', 'externalCertificatePdf']);
        $this->loadCalibrationDetail();

        if (! $this->isExternalSession()) {
            $message = StoreExternalCalibrationDocumentException::invalidMethod()->getMessage();
            $this->addError('uploadExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $message = StoreExternalCalibrationDocumentException::invalidSessionStatus()->getMessage();
            $this->addError('uploadExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        if (! $this->externalCertificatePdf instanceof TemporaryUploadedFile
            && ! $this->externalCertificatePdf instanceof UploadedFile) {
            $message = 'A vendor PDF is required.';
            $this->addError('externalCertificatePdf', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        try {
            $connection = $writes->resolve();
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('uploadExternalDocument', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('uploadExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        try {
            $contents = $this->externalCertificatePdf->get();
        } catch (\Throwable) {
            $message = 'The temporary PDF upload could not be read.';
            $this->addError('externalCertificatePdf', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        if (! is_string($contents) || $contents === '') {
            $message = StoreExternalCalibrationDocumentException::emptyPdf()->getMessage();
            $this->addError('externalCertificatePdf', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $filename = (string) $this->externalCertificatePdf->getClientOriginalName();
        $allowedMime = (string) config('calibration.documents.allowed_mime');
        $detectedMime = (string) $this->externalCertificatePdf->getMimeType();

        if ($allowedMime === '' || $detectedMime !== $allowedMime) {
            $message = 'The vendor file must be a PDF.';
            $this->addError('uploadExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        try {
            $store->store(
                (int) $this->currentCalibration()->calibration_id,
                $filename,
                $contents,
                $laravelUserId,
                $connection,
            );
        } catch (ResolveDomainActorException $exception) {
            $this->addError('uploadExternalDocument', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (StoreExternalCalibrationDocumentException $exception) {
            $this->addError('uploadExternalDocument', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (QueryException) {
            $message = 'The vendor PDF metadata could not be saved.';
            $this->addError('uploadExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $this->externalCertificatePdf = null;
        $this->loadCalibrationDetail();
        $this->dispatch('instruments-desk-external-pdf-uploaded', componentId: $this->getId());
        $this->dispatchNotification('success', 'Upload Successful!');
    }

    public function removeExternalDocument(
        RemoveExternalCalibrationDocument $remove,
        RecordCalibrationSessionHttpConnection $writes,
        int $documentId,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag(['removeExternalDocument']);
        $this->loadCalibrationDetail();

        if (! $this->isExternalSession()) {
            $message = RemoveExternalCalibrationDocumentException::invalidMethod()->getMessage();
            $this->addError('removeExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $message = RemoveExternalCalibrationDocumentException::invalidSessionStatus()->getMessage();
            $this->addError('removeExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $connection = $writes->resolve();
            $remove->remove(
                (int) $this->currentCalibration()->calibration_id,
                $documentId,
                $laravelUserId,
                $connection,
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('removeExternalDocument', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('removeExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (ResolveDomainActorException|RemoveExternalCalibrationDocumentException $exception) {
            $this->addError('removeExternalDocument', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (QueryException) {
            $message = 'The vendor PDF could not be removed.';
            $this->addError('removeExternalDocument', $message);
            $this->dispatchNotification('error', $message);

            return;
        }

        $this->loadCalibrationDetail();
        $this->dispatch('instruments-desk-external-pdf-removed', componentId: $this->getId());
        $this->dispatchNotification('success', 'PDF removed successfully.');
    }

    public function completeExternalSession(
        CompleteCalibrationSession $complete,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionComplete->value);

        $this->resetErrorBag(['completeExternalSession', 'completionDate', 'completionDue', 'externalVendorName', 'resume']);
        $this->loadCalibrationDetail();
        $this->refreshUnsavedChanges();

        if (! $this->isExternalSession()) {
            $this->addError('completeExternalSession', 'This Complete action is available only for an external calibration session.');

            return;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('completeExternalSession', CompleteCalibrationSessionException::invalidSessionStatus()->getMessage());

            return;
        }

        if ($this->hasUnsavedChanges || $this->savingCalibrationChanges || $this->externalCertificatePdf !== null) {
            $this->addError('completeExternalSession', 'Save your pending external calibration changes before completing the session.');

            return;
        }

        $calibrationDate = trim($this->completionDate);
        $calibrationDue = trim($this->completionDue);

        if ($calibrationDate === '') {
            $this->addError('completionDate', 'Calibration Date is required.');
        }

        if ($calibrationDue === '') {
            $this->addError('completionDue', 'Calibration Due is required.');
        }

        if (trim($this->externalVendorName) === '') {
            $this->addError('externalVendorName', 'External Calibration Vendor is required.');
        }

        if (trim($this->resume) === '') {
            $this->addError('resume', 'Resume is required.');
        }

        if ($this->getErrorBag()->has('completionDate')
            || $this->getErrorBag()->has('completionDue')
            || $this->getErrorBag()->has('externalVendorName')
            || $this->getErrorBag()->has('resume')
        ) {
            return;
        }

        try {
            $complete->complete(
                (int) $this->currentCalibration()->calibration_id,
                $calibrationDate,
                $calibrationDue,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('completeExternalSession', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('completeExternalSession', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (CompleteCalibrationSessionException $exception) {
            $this->addError('completeExternalSession', $exception->getMessage());

            return;
        }

        $this->completionAcknowledgementOpen = true;
        $this->loadCalibrationDetail();
        $this->dispatch(
            'instruments-desk-terminal-success',
            icon: 'success',
            title: 'Calibration Completed!',
            text: 'The calibration session has been completed.',
            confirmText: 'View Completed Session',
            completionType: 'external',
            calibrationId: (int) $this->currentCalibration()->calibration_id,
        );
    }

    public function requestSaveTestResult(
        int $calibrationScopeId,
        int $testPointId,
        string $columnKey,
        RecordCalibrationTestResult $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('saveTestResult')) {
            return;
        }

        $cellKey = CalibrationSessionDetailPresenter::resultCellKey($calibrationScopeId, $testPointId, $columnKey);
        $submitted = $this->resultInputs[$cellKey] ?? '';
        $existing = $this->persistedInputFor($cellKey);

        if (trim((string) $submitted) === '' && $existing !== '') {
            $this->dispatch(
                'instruments-desk-confirm-test-result-clear',
                componentId: $this->getId(),
                calibrationScopeId: $calibrationScopeId,
                testPointId: $testPointId,
                columnKey: $columnKey,
                title: 'Clear Test Result?',
                text: 'This will clear the saved result for this test point.',
                confirmText: 'Clear Result',
                cancelText: 'Keep Result',
            );

            return;
        }

        $this->saveTestResult($calibrationScopeId, $testPointId, $columnKey, $recorder, $writes);
    }

    public function saveTestResult(
        int $calibrationScopeId,
        int $testPointId,
        string $columnKey,
        RecordCalibrationTestResult $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('saveTestResult')) {
            return;
        }

        $cellKey = CalibrationSessionDetailPresenter::resultCellKey($calibrationScopeId, $testPointId, $columnKey);
        $this->resetErrorBag('resultInputs.'.$cellKey);
        $this->resultStatus = null;
        $this->resultStatusKey = null;

        if (! $this->assertWritableResultContext($cellKey)) {
            return;
        }

        try {
            $submitted = $this->submittedResultValue($cellKey);
            $recorder->record(
                (int) $this->currentCalibration()->calibration_id,
                $calibrationScopeId,
                $testPointId,
                $columnKey,
                $submitted,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('resultInputs.'.$cellKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('resultInputs.'.$cellKey, $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationTestResultException $exception) {
            $this->addError('resultInputs.'.$cellKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->resultInputs[$cellKey] = $this->persistedInputFor($cellKey);
        $this->resultStatus = $submitted === null
            ? 'The test result was cleared.'
            : 'The test result was saved.';
        $this->resultStatusKey = $cellKey;
        $this->dispatchNotification('success', $this->resultStatus);
    }

    public function resolveStandardsRequirement(
        ResolveCalibrationRequirement $resolver,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('standardsResolvedMode');
        $this->resetErrorBag('standardsResolutionReason');
        $this->usageStatus = null;
        $this->usageStatusKey = null;

        if (! $this->assertWritableStandardUsageContext('standardsResolvedMode')) {
            return;
        }

        $this->validate([
            'standardsResolvedMode' => ['required', Rule::in([
                InstrumentTypeRequirement::MODE_REQUIRED,
                InstrumentTypeRequirement::MODE_OPTIONAL,
            ])],
            'standardsResolutionReason' => ['required', 'string'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $resolver->resolve(
                (int) $this->currentCalibration()->calibration_id,
                InstrumentTypeRequirement::CATEGORY_STANDARDS,
                $this->standardsResolvedMode,
                $this->standardsResolutionReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('standardsResolvedMode', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('standardsResolvedMode', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('standardsResolvedMode', $exception->getMessage());

            return;
        } catch (ResolveCalibrationRequirementException $exception) {
            $this->addError('standardsResolvedMode', $exception->getMessage());

            return;
        }

        $this->standardsResolvedMode = '';
        $this->standardsResolutionReason = '';
        $this->usageStatus = 'The standards requirement was resolved.';
        $this->usageStatusKey = 'resolve';
        $this->loadCalibrationDetail();
        $this->dispatchNotification('success', $this->usageStatus);
    }

    public function addStandardUsage(
        RecordCalibrationStandardUsage $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('addStandardUsage')) {
            return;
        }

        $this->resetErrorBag('usageStandardId');
        $this->resetErrorBag('addStandardUsage');
        $this->usageStatus = null;
        $this->usageStatusKey = null;

        if (! $this->assertWritableStandardUsageContext('addStandardUsage')) {
            return;
        }

        $this->validate([
            'usageStandardId' => ['required', 'integer', 'min:1'],
        ], [
            'usageStandardId.required' => 'Select an assigned standard.',
            'usageStandardId.integer' => 'Select an assigned standard.',
            'usageStandardId.min' => 'Select an assigned standard.',
        ]);

        try {
            $recorder->add(
                (int) $this->currentCalibration()->calibration_id,
                (int) $this->usageStandardId,
                $this->nullableUsageText($this->newUsageRange),
                $this->nullableUsageText($this->newUsageUnit),
                $this->nullableUsageText($this->newUsagePurpose),
                $this->nullableUsageText($this->newUsageRemarks),
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('addStandardUsage', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('addStandardUsage', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationStandardUsageException $exception) {
            $this->addError('addStandardUsage', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->usageStandardId = '';
        $this->newUsageRange = '';
        $this->newUsageUnit = '';
        $this->newUsagePurpose = '';
        $this->newUsageRemarks = '';
        $this->loadCalibrationDetail();
        $this->hydrateDraftStandards();
        $this->usageStatus = 'The standard usage was recorded.';
        $this->usageStatusKey = 'add';
        $this->dispatchNotification('success', $this->usageStatus);
    }

    public function saveStandards(
        RecordCalibrationStandardUsage $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);
        if ($this->rejectUnifiedImmediatePersistence('saveStandards')) {
            return;
        }

        $draftStandardIds = $this->draftStandardIds;

        $this->resetErrorBag('draftStandardIds');
        $this->resetErrorBag('saveStandards');
        $this->usageStatus = null;
        $this->usageStatusKey = null;

        if (! $this->assertWritableStandardUsageContext('saveStandards')) {
            $this->draftStandardIds = $draftStandardIds;

            return;
        }

        $this->draftStandardIds = $draftStandardIds;

        $this->validate([
            'draftStandardIds' => ['array'],
            'draftStandardIds.*' => ['integer', 'min:1'],
        ]);

        $calibrationId = (int) $this->currentCalibration()->calibration_id;

        try {
            $recorder->sync(
                $calibrationId,
                $draftStandardIds,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('saveStandards', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveStandards', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationStandardUsageException $exception) {
            $this->addError('saveStandards', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->hydrateDraftStandards();
        $this->usageStatus = 'Standards saved.';
        $this->usageStatusKey = 'save';
        $this->dispatchNotification('success', $this->usageStatus);
    }

    public function openAddStandardModal(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canOfferStandardCandidates()) {
            return;
        }

        $this->addingStandards = true;
        $this->standardSearch = '';
        $this->modalStandardIds = [];
        $this->resetErrorBag('modalStandardIds');
        $this->resetErrorBag('addSelectedStandards');
    }

    public function closeAddStandardModal(): void
    {
        $this->addingStandards = false;
        $this->standardSearch = '';
        $this->modalStandardIds = [];
        $this->resetErrorBag('modalStandardIds');
        $this->resetErrorBag('addSelectedStandards');
    }

    public function addSelectedStandards(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('modalStandardIds');
        $this->resetErrorBag('addSelectedStandards');

        if (! $this->canOfferStandardCandidates()) {
            return;
        }

        $this->validate([
            'modalStandardIds' => ['array', 'min:1'],
            'modalStandardIds.*' => ['integer', 'min:1'],
        ], [
            'modalStandardIds.min' => 'Select at least one standard.',
        ]);

        $draft = $this->uniqueDraftStandardIds($this->draftStandardIds);

        foreach ($this->modalStandardIds as $standardId) {
            $id = (string) ((int) $standardId);

            if ($id === '0' || in_array($id, $draft, true)) {
                continue;
            }

            $draft[] = $id;
        }

        $this->draftStandardIds = $draft;
        $this->refreshUnsavedChanges();
        $this->closeAddStandardModal();
    }

    /**
     * Stage a complete Standards Used order without writing to the database.
     *
     * @param  list<int|string>  $standardIds
     * @param  list<int|string>  $expectedStandardIds
     */
    public function reorderDraftStandards(array $standardIds, array $expectedStandardIds): bool
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canEditStandardUsages()) {
            return false;
        }

        $current = $this->strictStandardOrder($this->draftStandardIds);
        $expected = $this->strictStandardOrder($expectedStandardIds);
        $desired = $this->strictStandardOrder($standardIds);

        if ($current === null || $expected === null || $desired === null || $current !== $expected || ! $this->sameStandardMembers($current, $desired)) {
            $this->addError('draftStandardIds', 'The standard order is no longer current. Refresh the page and try again.');

            return false;
        }

        $this->draftStandardIds = array_map(static fn (int $id): string => (string) $id, $desired);
        $this->refreshUnsavedChanges();

        return true;
    }

    public function moveDraftStandard(int $standardId, int $direction): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canEditStandardUsages()) {
            return;
        }

        $current = $this->strictStandardOrder($this->draftStandardIds);
        $index = $current === null ? false : array_search($standardId, $current, true);

        if ($index === false || ! in_array($direction, [-1, 1], true)) {
            $this->addError('draftStandardIds', 'The standard order could not be updated. Refresh the page and try again.');

            return;
        }

        $swapWith = $index + $direction;

        if ($swapWith < 0 || $swapWith >= count($current)) {
            return;
        }

        [$current[$index], $current[$swapWith]] = [$current[$swapWith], $current[$index]];
        $this->draftStandardIds = array_map(static fn (int $id): string => (string) $id, $current);
        $this->refreshUnsavedChanges();
    }

    public function askToRemoveDraftStandard(int $standardId): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canEditStandardUsages()) {
            return;
        }

        $standard = collect($this->displayedStandards())
            ->firstWhere('standard_id', $standardId);

        if ($standard === null) {
            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-standard-removal',
            componentId: $this->getId(),
            standardId: $standardId,
            standardName: $standard['name'],
            title: 'Remove Standard?',
            text: 'Remove this standard from the current Calibration Session?',
            confirmText: 'Remove Standard',
            cancelText: 'Cancel',
        );
    }

    public function removeDraftStandard(int $standardId): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canEditStandardUsages()) {
            return;
        }

        if (! in_array((string) $standardId, $this->uniqueDraftStandardIds($this->draftStandardIds), true)) {
            $this->addError('removeDraftStandard', 'The selected standard is not part of this calibration session.');

            return;
        }

        $this->draftStandardIds = array_values(array_filter(
            $this->draftStandardIds,
            static fn (string|int $id): bool => (int) $id !== $standardId,
        ));
        $this->refreshUnsavedChanges();
    }

    public function updateStandardUsage(
        int $usageId,
        RecordCalibrationStandardUsage $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('usageDetails')) {
            return;
        }

        $detailKey = (string) $usageId;
        $this->resetErrorBag('usageDetails.'.$detailKey);
        $this->usageStatus = null;
        $this->usageStatusKey = null;

        if (! $this->assertWritableStandardUsageContext('usageDetails.'.$detailKey)) {
            return;
        }

        $details = $this->usageDetails[$detailKey] ?? [];

        try {
            $recorder->update(
                (int) $this->currentCalibration()->calibration_id,
                $usageId,
                $this->nullableUsageText($details['range'] ?? null),
                $this->nullableUsageText($details['unit'] ?? null),
                $this->nullableUsageText($details['purpose'] ?? null),
                $this->nullableUsageText($details['remarks'] ?? null),
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('usageDetails.'.$detailKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('usageDetails.'.$detailKey, $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationStandardUsageException $exception) {
            $this->addError('usageDetails.'.$detailKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->usageDetails[$detailKey] = $this->persistedUsageDetails($usageId);
        $this->usageStatus = 'The standard usage was updated.';
        $this->usageStatusKey = $detailKey;
        $this->dispatchNotification('success', $this->usageStatus);
    }

    public function askToRemoveStandardUsage(int $usageId): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->removingUsageId = $usageId;
    }

    public function cancelRemovingStandardUsage(): void
    {
        $this->removingUsageId = null;
    }

    public function removeStandardUsage(
        RecordCalibrationStandardUsage $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('removeStandardUsage')) {
            return;
        }

        $this->resetErrorBag('removeStandardUsage');
        $this->usageStatus = null;
        $this->usageStatusKey = null;

        if (! $this->assertWritableStandardUsageContext('removeStandardUsage')) {
            return;
        }

        $usageId = (int) ($this->removingUsageId ?? 0);

        if ($usageId < 1) {
            $this->addError('removeStandardUsage', RecordCalibrationStandardUsageException::invalidUsageId()->getMessage());

            return;
        }

        try {
            $recorder->remove(
                (int) $this->currentCalibration()->calibration_id,
                $usageId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('removeStandardUsage', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('removeStandardUsage', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationStandardUsageException $exception) {
            $this->addError('removeStandardUsage', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        unset($this->usageDetails[(string) $usageId]);
        $this->removingUsageId = null;
        $this->loadCalibrationDetail();
        $this->hydrateDraftStandards();
        $this->usageStatus = 'The standard usage was removed.';
        $this->usageStatusKey = 'remove';
        $this->dispatchNotification('success', $this->usageStatus);
    }

    public function resolveActivityRequirement(
        ResolveCalibrationRequirement $resolver,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('activityResolvedMode');
        $this->resetErrorBag('activityResolutionReason');
        $this->activityStatus = null;
        $this->activityStatusKey = null;

        if (! $this->assertWritableActivityContext('activityResolvedMode')) {
            return;
        }

        $this->validate([
            'activityResolvedMode' => ['required', Rule::in([
                InstrumentTypeRequirement::MODE_REQUIRED,
                InstrumentTypeRequirement::MODE_OPTIONAL,
            ])],
            'activityResolutionReason' => ['required', 'string'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $resolver->resolve(
                (int) $this->currentCalibration()->calibration_id,
                InstrumentTypeRequirement::CATEGORY_ACTIVITY,
                $this->activityResolvedMode,
                $this->activityResolutionReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('activityResolvedMode', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('activityResolvedMode', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('activityResolvedMode', $exception->getMessage());

            return;
        } catch (ResolveCalibrationRequirementException $exception) {
            $this->addError('activityResolvedMode', $exception->getMessage());

            return;
        }

        $this->activityResolvedMode = '';
        $this->activityResolutionReason = '';
        $this->activityStatus = 'The activity requirement was resolved.';
        $this->activityStatusKey = 'resolve';
        $this->loadCalibrationDetail();
    }

    public function saveActivities(
        RecordCalibrationActivity $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('saveActivities')) {
            return;
        }

        $selectedActivityIds = $this->selectedActivityIds;

        $this->resetErrorBag('selectedActivityIds');
        $this->resetErrorBag('saveActivities');
        $this->activityStatus = null;
        $this->activityStatusKey = null;

        if (! $this->assertWritableActivityContext('saveActivities')) {
            $this->selectedActivityIds = $selectedActivityIds;

            return;
        }

        $this->selectedActivityIds = $selectedActivityIds;

        $this->validate([
            'selectedActivityIds' => ['array'],
            'selectedActivityIds.*' => ['integer', 'min:1'],
        ]);

        $calibrationId = (int) $this->currentCalibration()->calibration_id;

        try {
            $recorder->sync(
                $calibrationId,
                $selectedActivityIds,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('saveActivities', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError('saveActivities', $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationActivityException $exception) {
            $this->addError('saveActivities', $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->syncSelectedActivityIds();
        $this->activityStatus = 'The activities were saved.';
        $this->activityStatusKey = 'save';
        $this->dispatchNotification('success', $this->activityStatus);
    }

    public function addActivity(
        RecordCalibrationActivity $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('selectedActivityId');
        $this->resetErrorBag('addActivity');
        $this->activityStatus = null;
        $this->activityStatusKey = null;

        if (! $this->assertWritableActivityContext('addActivity')) {
            return;
        }

        $this->validate([
            'selectedActivityId' => ['required', 'integer', 'min:1'],
        ], [
            'selectedActivityId.required' => 'Select an activity.',
            'selectedActivityId.integer' => 'Select an activity.',
            'selectedActivityId.min' => 'Select an activity.',
        ]);

        try {
            $recorder->add(
                (int) $this->currentCalibration()->calibration_id,
                (int) $this->selectedActivityId,
                $this->nullableUsageText($this->newActivityDescription),
                $this->nullableUsageText($this->newActivityResult),
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('addActivity', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('addActivity', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (RecordCalibrationActivityException $exception) {
            $this->addError('addActivity', $exception->getMessage());

            return;
        }

        $this->selectedActivityId = '';
        $this->newActivityDescription = '';
        $this->newActivityResult = '';
        $this->loadCalibrationDetail();
        $this->syncSelectedActivityIds();
        $this->activityStatus = 'The activity was recorded.';
        $this->activityStatusKey = 'add';
    }

    public function updateActivity(
        int $activityRowId,
        RecordCalibrationActivity $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $detailKey = (string) $activityRowId;
        $this->resetErrorBag('activityDetails.'.$detailKey);
        $this->activityStatus = null;
        $this->activityStatusKey = null;

        if (! $this->assertWritableActivityContext('activityDetails.'.$detailKey)) {
            return;
        }

        if ($this->activityRequirementUnresolved()) {
            $this->addError('activityDetails.'.$detailKey, RecordCalibrationActivityException::unresolvedActivityMode()->getMessage());

            return;
        }

        $details = $this->activityDetails[$detailKey] ?? [];

        try {
            $recorder->update(
                (int) $this->currentCalibration()->calibration_id,
                $activityRowId,
                $this->nullableUsageText($details['description'] ?? null),
                $this->nullableUsageText($details['result'] ?? null),
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('activityDetails.'.$detailKey, $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('activityDetails.'.$detailKey, RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (RecordCalibrationActivityException $exception) {
            $this->addError('activityDetails.'.$detailKey, $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->activityDetails[$detailKey] = $this->persistedActivityDetails($activityRowId);
        $this->activityStatus = 'The activity was updated.';
        $this->activityStatusKey = $detailKey;
    }

    public function askToRemoveActivity(int $activityRowId): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $activity = collect($this->displayedActivitiesForForm())
            ->firstWhere('key', $activityRowId);

        if ($activity === null) {
            return;
        }

        $this->dispatch(
            'instruments-desk-confirm-activity-removal',
            componentId: $this->getId(),
            activityId: $activityRowId,
            activityName: $activity['name'],
            title: 'Remove Activity?',
            text: 'Remove this activity from the current Calibration Session?',
            confirmText: 'Remove Activity',
            cancelText: 'Cancel',
        );
    }

    public function cancelRemovingActivity(): void
    {
        $this->removingActivityId = null;
    }

    public function removeActivity(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if ($this->rejectUnifiedImmediatePersistence('removeActivity')) {
            return;
        }

        $this->resetErrorBag('removeActivity');
        $this->activityStatus = null;
        $this->activityStatusKey = null;

        if (! $this->assertWritableActivityContext('removeActivity')) {
            return;
        }

        if ($this->activityRequirementUnresolved()) {
            $this->addError('removeActivity', RecordCalibrationActivityException::unresolvedActivityMode()->getMessage());

            return;
        }

        $activityRowId = (int) ($this->removingActivityId ?? 0);

        if ($activityRowId < 1) {
            $this->addError('removeActivity', RecordCalibrationActivityException::invalidCalibrationActivityId()->getMessage());

            return;
        }

        $activity = collect($this->displayedActivitiesForForm())
            ->firstWhere('key', $activityRowId);

        if ($activity === null) {
            $this->addError('removeActivity', RecordCalibrationActivityException::missingSessionActivity()->getMessage());

            return;
        }

        $activityId = (int) ($activity['activity_id'] ?? 0);

        $this->selectedActivityIds = array_values(array_filter(
            $this->selectedActivityIds,
            static fn (string $id): bool => (int) $id !== $activityId,
        ));
        $this->removingActivityId = null;
        $this->refreshUnsavedChanges();
    }

    public function removePendingActivity(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag(['removeActivity', 'selectedActivityIds']);

        if (! $this->assertWritableActivityContext('removeActivity')) {
            return;
        }

        $activityRowKey = (int) ($this->removingActivityId ?? 0);

        if ($activityRowKey === 0) {
            $this->addError('removeActivity', RecordCalibrationActivityException::invalidCalibrationActivityId()->getMessage());

            return;
        }

        $activity = collect($this->displayedActivitiesForForm())
            ->firstWhere('key', $activityRowKey);

        if ($activity === null || (int) ($activity['activity_id'] ?? 0) < 1) {
            $this->addError('removeActivity', RecordCalibrationActivityException::missingSessionActivity()->getMessage());

            return;
        }

        $activityId = (int) $activity['activity_id'];
        $this->selectedActivityIds = array_values(array_filter(
            $this->selectedActivityIds,
            static fn (string|int $id): bool => (int) $id !== $activityId,
        ));
        $this->removingActivityId = null;
        $this->refreshUnsavedChanges();
    }

    public function resolveEnvironmentRequirement(
        ResolveCalibrationRequirement $resolver,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('environmentResolvedMode');
        $this->resetErrorBag('environmentResolutionReason');
        $this->environmentStatus = null;
        $this->environmentStatusKey = null;

        if (! $this->assertWritableEnvironmentContext('environmentResolvedMode')) {
            return;
        }

        $this->validate([
            'environmentResolvedMode' => ['required', Rule::in([
                InstrumentTypeRequirement::MODE_REQUIRED,
                InstrumentTypeRequirement::MODE_OPTIONAL,
            ])],
            'environmentResolutionReason' => ['required', 'string'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $resolver->resolve(
                (int) $this->currentCalibration()->calibration_id,
                InstrumentTypeRequirement::CATEGORY_ENVIRONMENT,
                $this->environmentResolvedMode,
                $this->environmentResolutionReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('environmentResolvedMode', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('environmentResolvedMode', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('environmentResolvedMode', $exception->getMessage());

            return;
        } catch (ResolveCalibrationRequirementException $exception) {
            $this->addError('environmentResolvedMode', $exception->getMessage());

            return;
        }

        $this->environmentResolvedMode = '';
        $this->environmentResolutionReason = '';
        $this->environmentStatus = 'The environment requirement was resolved.';
        $this->environmentStatusKey = 'resolve';
        $this->loadCalibrationDetail();
    }

    public function saveEnvironmentMeasurement(
        int $parameterId,
        RecordCalibrationEnvironmentMeasurement $recorder,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);
        if ($this->rejectUnifiedImmediatePersistence('saveEnvironmentMeasurement')) {
            return;
        }

        $inputKey = 'environmentInputs.'.$parameterId;
        $this->resetErrorBag($inputKey);
        $this->resetErrorBag('saveEnvironmentMeasurement');
        $this->environmentStatus = null;
        $this->environmentStatusKey = null;

        if (! $this->assertWritableEnvironmentContext($inputKey)) {
            $this->dispatchNotification('error', $this->getErrorBag()->first($inputKey) ?? 'The environment measurement could not be saved.');

            return;
        }

        if ($this->environmentRequirementUnresolved()) {
            $this->addError($inputKey, RecordCalibrationEnvironmentMeasurementException::unresolvedEnvironmentMode()->getMessage());
            $this->dispatchNotification('error', RecordCalibrationEnvironmentMeasurementException::unresolvedEnvironmentMode()->getMessage());

            return;
        }

        try {
            $recorder->record(
                (int) $this->currentCalibration()->calibration_id,
                $parameterId,
                $this->nullableUsageText($this->environmentInputs[(string) $parameterId] ?? null),
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError($inputKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $message = RecordCalibrationSessionHttpException::writesUnavailable()->getMessage();
            $this->addError($inputKey, $message);
            $this->dispatchNotification('error', $message);

            return;
        } catch (RecordCalibrationEnvironmentMeasurementException $exception) {
            $this->addError($inputKey, $exception->getMessage());
            $this->dispatchNotification('error', $exception->getMessage());

            return;
        }

        $this->loadCalibrationDetail();
        $this->environmentInputs[(string) $parameterId] = $this->persistedEnvironmentInput($parameterId);
        $this->environmentStatus = null;
        $this->environmentStatusKey = null;
        $this->dispatchNotification(
            'success',
            $this->environmentInputs[(string) $parameterId] === ''
                ? 'The environment measurement was cleared.'
                : 'The environment measurement was saved.',
        );
    }

    private function dispatchNotification(string $type, string $message): void
    {
        $this->dispatch('instruments-desk-notification', type: $type, message: $message);
    }

    private function initializePersistedBaseline(): void
    {
        if ($this->isExternalSession()) {
            $connection = app(CalibrationSessionHttpRead::class)->connection();
            $changes = app(SaveExternalCalibrationSessionChanges::class);
            $persistedState = $changes->persistedState((int) $this->calibrationId, $connection);
            $this->persistedBaselineToken = $changes->encodeBaseline($persistedState);
            $this->editableBaselineToken = $changes->encodeBaseline($this->externalPendingState());
            $this->refreshUnsavedChanges();

            return;
        }

        $connection = app(RecordCalibrationSessionHttpConnection::class)->resolve();
        $changes = app(SaveCalibrationSessionChanges::class);

        $persistedState = $changes->persistedState((int) $this->calibrationId, $connection);
        $this->persistedBaselineToken = $changes->encodeBaseline($persistedState);
        $this->editableBaselineToken = $changes->encodeBaseline($this->pendingState());
        $this->refreshUnsavedChanges();
    }

    private function refreshUnsavedChanges(): void
    {
        if ($this->editableBaselineToken === '') {
            $this->hasUnsavedChanges = false;

            return;
        }

        if ($this->isExternalSession()) {
            $changes = app(SaveExternalCalibrationSessionChanges::class);
            $baseline = $changes->decodeBaseline($this->editableBaselineToken);

            $this->hasUnsavedChanges = $baseline === null
                || SaveExternalCalibrationSessionChanges::normalizeState($this->externalPendingState()) !== $baseline;

            return;
        }

        if (! $this->isInternalSession()) {
            $this->hasUnsavedChanges = false;

            return;
        }

        $changes = app(SaveCalibrationSessionChanges::class);
        $baseline = $changes->decodeBaseline($this->editableBaselineToken);

        $this->hasUnsavedChanges = $baseline === null
            || SaveCalibrationSessionChanges::hasStateChanges($this->pendingState(), $baseline);
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingState(): array
    {
        $results = [];

        foreach (($this->entryGrid['tables'] ?? []) as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $cell) {
                    if (! $cell['editable']) {
                        continue;
                    }

                    $results[$cell['id']] = $this->resultInputs[$cell['id']] ?? $cell['input'];
                }
            }
        }

        return [
            'calibration_date' => $this->completionDate,
            'calibration_due' => $this->completionDue,
            'resume' => $this->resume,
            'environment' => $this->environmentInputs,
            'activities' => $this->selectedActivityIds,
            'standards' => $this->draftStandardIds,
            'results' => $results,
        ];
    }

    /**
     * @return array{calibration_date: string, calibration_due: string, vendor: string, resume: string, document_id: ?int, document_sha256: ?string, pending_document: bool}
     */
    private function externalPendingState(): array
    {
        $document = $this->currentCalibration()->relationLoaded('activeExternalDocument')
            ? $this->currentCalibration()->activeExternalDocument
            : null;

        return [
            'calibration_date' => $this->completionDate,
            'calibration_due' => $this->completionDue,
            'vendor' => $this->externalVendorName,
            'resume' => $this->resume,
            'document_id' => $document?->document_id,
            'document_sha256' => $document?->sha256,
            'pending_document' => $this->externalCertificatePdf !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingChangeSet(SaveCalibrationSessionChanges $changes): array
    {
        $baseline = $changes->decodeBaseline($this->persistedBaselineToken) ?? [];
        $pending = SaveCalibrationSessionChanges::normalizeState($this->pendingState());
        $pending['results'] = array_filter(
            $pending['results'],
            static fn (mixed $value, string $key): bool => $value !== null
                || array_key_exists($key, $baseline['results'] ?? []),
            ARRAY_FILTER_USE_BOTH,
        );
        $resultChanges = [];

        foreach (($this->entryGrid['tables'] ?? []) as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $cell) {
                    if (! $cell['editable']) {
                        continue;
                    }

                    $key = (string) $cell['id'];
                    if (($pending['results'][$key] ?? null) === ($baseline['results'][$key] ?? null)) {
                        continue;
                    }

                    $resultChanges[] = [
                        'scope_id' => (int) $table['key'],
                        'test_point_id' => (int) $row['test_point_id'],
                        'column_key' => (string) $cell['column_key'],
                        'value' => $pending['results'][$key] ?? null,
                    ];
                }
            }
        }

        return [
            'dates_changed' => ($pending['calibration_date'] ?? null) !== ($baseline['calibration_date'] ?? null)
                || ($pending['calibration_due'] ?? null) !== ($baseline['calibration_due'] ?? null),
            'calibration_date' => $this->completionDate,
            'calibration_due' => $this->completionDue,
            'resume_changed' => ($pending['resume'] ?? null) !== ($baseline['resume'] ?? null),
            'resume' => $this->resume,
            'environment' => $this->changedMap($pending['environment'] ?? [], $baseline['environment'] ?? []),
            'activities_changed' => ($pending['activities'] ?? []) !== ($baseline['activities'] ?? []),
            'activities' => $pending['activities'] ?? [],
            'standards_changed' => ($pending['standards'] ?? []) !== ($baseline['standards'] ?? []),
            'standards' => $pending['standards'] ?? [],
            'results' => $resultChanges,
        ];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $baseline
     * @return array<string, mixed>
     */
    private function changedMap(array $pending, array $baseline): array
    {
        $changed = [];

        foreach (array_unique([...array_keys($pending), ...array_keys($baseline)]) as $key) {
            if (($pending[$key] ?? null) !== ($baseline[$key] ?? null)) {
                $changed[$key] = $pending[$key] ?? null;
            }
        }

        return $changed;
    }

    public function confirmEnvironmentConfiguration(
        ConfirmEnvironmentConfiguration $confirmer,
        RecordCalibrationSessionHttpConnection $writes,
    ): void {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        $this->resetErrorBag('environmentConfirmationReason');
        $this->resetErrorBag('confirmEnvironmentConfiguration');
        $this->environmentStatus = null;
        $this->environmentStatusKey = null;

        if (! $this->assertWritableEnvironmentContext('confirmEnvironmentConfiguration')) {
            return;
        }

        $this->validate([
            'environmentConfirmationReason' => ['required', 'string'],
        ]);

        $laravelUserId = (int) Auth::id();

        if ($laravelUserId < 1) {
            abort(403);
        }

        try {
            $confirmer->confirm(
                (int) $this->currentCalibration()->calibration_id,
                $this->environmentConfirmationReason,
                $laravelUserId,
                $writes->resolve(),
            );
        } catch (RecordCalibrationSessionHttpException $exception) {
            $this->addError('confirmEnvironmentConfiguration', $exception->getMessage());

            return;
        } catch (CalibrationSessionConnectionException $exception) {
            $this->addError('confirmEnvironmentConfiguration', RecordCalibrationSessionHttpException::writesUnavailable()->getMessage());

            return;
        } catch (ResolveDomainActorException $exception) {
            $this->addError('confirmEnvironmentConfiguration', $exception->getMessage());

            return;
        } catch (ConfirmEnvironmentConfigurationException $exception) {
            $this->addError('confirmEnvironmentConfiguration', $exception->getMessage());

            return;
        }

        $this->environmentConfirmationReason = '';
        $this->environmentStatus = 'Environment configuration was confirmed.';
        $this->environmentStatusKey = 'confirm';
        $this->loadCalibrationDetail();
    }

    public function canRecordSession(): bool
    {
        return Gate::allows(ApplicationCapability::SessionRecord->value)
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS
            && ! $this->completionAcknowledgementOpen
            && ! $this->cancellationAcknowledgementOpen;
    }

    public function canManageRequirementModes(): bool
    {
        return Gate::allows(ApplicationCapability::MasterdataManage->value);
    }

    public function canShowResolveControl(): bool
    {
        return false;
    }

    public function canShowPinControl(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->testComponents['state'] === 'unpinned';
    }

    public function canRecoverTemplateValues(int $scopeId): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && ! $this->hasUnsavedChanges
            && ($this->scopeTemplateMaterialization($scopeId)['recoverable'] ?? false)
            && ! $this->hasTemplateMaterializationState('conflict')
            && ! $this->hasTemplateMaterializationState('invalid_snapshot');
    }

    public function canShowCompleteSection(): bool
    {
        return $this->isInternalSession()
            && (
                (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS
                || $this->completionAcknowledgementOpen
                || $this->cancellationAcknowledgementOpen
            );
    }

    public function canShowCancelSection(): bool
    {
        return Gate::allows(ApplicationCapability::SessionRecord->value)
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS;
    }

    public function canCompleteSession(): bool
    {
        if (! Gate::allows(ApplicationCapability::SessionComplete->value)
            || ! $this->isWritablePinningContext()
            || $this->testComponents['state'] !== 'tables'
            || $this->hasUnsavedChanges
            || $this->savingCalibrationChanges
        ) {
            return false;
        }

        return $this->calibrationCompletionReadiness()['state'] === 'ready';
    }

    /**
     * @return list<string>
     */
    public function calibrationCompletionBlockers(): array
    {
        if (! $this->isInternalSession()) {
            return ['Internal calibration session'];
        }

        return $this->calibrationCompletionReadiness()['blockers'];
    }

    /**
     * @return array{state: 'ready'|'blocked'|'technical', blockers: list<string>}
     */
    public function calibrationCompletionReadiness(): array
    {
        if (! $this->isInternalSession()) {
            return ['state' => 'blocked', 'blockers' => ['Internal calibration session']];
        }

        return app(CompleteCalibrationSession::class)->completionReadiness(
            (int) $this->currentCalibration()->calibration_id,
            trim($this->completionDate),
            trim($this->completionDue),
            app(RecordCalibrationSessionHttpConnection::class)->resolve(),
        );
    }

    public function calibrationFormStatusTitle(): string
    {
        return match ($this->calibrationFormStatusState()) {
            'completed' => 'Calibration completed',
            'cancelled' => 'Calibration cancelled',
            'saving' => 'Saving calibration...',
            'dirty' => 'Unsaved changes',
            'ready' => 'Ready to complete',
            'technical' => 'Unable to verify completion',
            'saved' => 'All changes saved',
            default => 'Ready to record',
        };
    }

    public function calibrationFormStatusText(): string
    {
        return match ($this->calibrationFormStatusState()) {
            'completed' => 'This session is finalized and read-only until you view Calibration Detail.',
            'cancelled' => 'This session is cancelled and read-only until you view Calibration Detail.',
            'saving' => 'Please do not close or leave this page.',
            'dirty' => 'Save your changes before completing this session.',
            'ready' => 'All changes saved and completion requirements satisfied.',
            'technical' => 'Your saved data has been retained. Please retry completion verification.',
            'saved' => $this->calibrationCompletionBlockers() === []
                ? 'Some calibration requirements are not yet satisfied.'
                : 'Complete the following requirements before finalizing: '.implode(' · ', $this->calibrationCompletionBlockers()),
            default => 'Enter your calibration results to begin.',
        };
    }

    public function calibrationFormStatusState(): string
    {
        if ($this->cancellationAcknowledgementOpen) {
            return 'cancelled';
        }

        if ($this->completionAcknowledgementOpen) {
            return 'completed';
        }

        if ($this->savingCalibrationChanges) {
            return 'saving';
        }

        if ($this->hasUnsavedChanges) {
            return 'dirty';
        }

        if ($this->canCompleteSession()) {
            return 'ready';
        }

        if ($this->calibrationCompletionReadiness()['state'] === 'technical') {
            return 'technical';
        }

        return $this->hasPersistedCalibrationProgress() ? 'saved' : 'fresh';
    }

    private function hasPersistedCalibrationProgress(): bool
    {
        $baseline = app(SaveCalibrationSessionChanges::class)->decodeBaseline($this->persistedBaselineToken);

        return $baseline !== null && SaveCalibrationSessionChanges::hasPersistedProgress($baseline);
    }

    public function canShowExternalVendorSection(): bool
    {
        return $this->isExternalSession();
    }

    public function canSaveExternalVendor(): bool
    {
        return $this->canRecordSession()
            && $this->isWritableExternalContext();
    }

    public function canShowExternalDocumentsSection(): bool
    {
        return $this->isExternalSession();
    }

    public function canUploadExternalDocument(): bool
    {
        return $this->canRecordSession()
            && $this->isWritableExternalContext();
    }

    public function canRemoveExternalDocument(): bool
    {
        return $this->canRecordSession()
            && $this->isWritableExternalContext()
            && $this->hasActiveExternalDocument();
    }

    public function hasActiveExternalDocument(): bool
    {
        $calibration = $this->currentCalibration();

        return $calibration->relationLoaded('activeExternalDocument')
            && $calibration->activeExternalDocument !== null;
    }

    public function canShowExternalCompleteSection(): bool
    {
        return $this->isExternalSession()
            && (
                (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS
            );
    }

    public function canCompleteExternalSession(): bool
    {
        return Gate::allows(ApplicationCapability::SessionComplete->value)
            && $this->isWritableExternalContext();
    }

    /**
     * Return the currently authoritative external completion blockers without
     * changing the existing completion service contract.
     *
     * @return list<string>
     */
    public function externalCompletionBlockers(): array
    {
        $blockers = [];

        if (trim($this->completionDate) === '') {
            $blockers[] = 'Calibration Date';
        }

        if (trim($this->completionDue) === '') {
            $blockers[] = 'Calibration Due';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($this->completionDate)) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($this->completionDue)) === 1
            && trim($this->completionDue) < trim($this->completionDate)) {
            $blockers[] = 'Calibration Date · Calibration Due';
        }

        if (! $this->hasActiveExternalDocument()) {
            $blockers[] = 'External Certificate';
        }

        if (trim($this->externalVendorName) === '') {
            $blockers[] = 'External Calibration Vendor';
        }

        if (trim($this->resume) === '') {
            $blockers[] = 'Resume';
        }

        if ($this->hasUnsavedChanges || $this->externalCertificatePdf !== null) {
            $blockers[] = 'Save Changes';
        }

        return $blockers;
    }

    public function externalFormStatusState(): string
    {
        if (! $this->isExternalSession()) {
            return 'fresh';
        }

        if ($this->savingCalibrationChanges) {
            return 'saving';
        }

        if ($this->hasUnsavedChanges || $this->externalCertificatePdf !== null) {
            return 'dirty';
        }

        if ($this->externalCompletionBlockers() === []) {
            return 'ready';
        }

        $baseline = app(SaveExternalCalibrationSessionChanges::class)->decodeBaseline($this->persistedBaselineToken);
        $hasSavedProgress = $baseline !== null && (
            $baseline['calibration_date'] !== null
            || $baseline['calibration_due'] !== null
            || $baseline['vendor'] !== null
            || $baseline['resume'] !== null
            || $baseline['document_id'] !== null
        );

        return $hasSavedProgress ? 'saved' : 'fresh';
    }

    public function externalFormStatusTitle(): string
    {
        return match ($this->externalFormStatusState()) {
            'dirty' => 'Unsaved changes',
            'saved' => 'All changes saved',
            'ready' => 'Ready to complete',
            default => 'Ready to record',
        };
    }

    public function externalFormStatusText(): string
    {
        $blockers = $this->externalCompletionBlockers();

        if ($this->savingCalibrationChanges) {
            return 'Saving the external calibration information…';
        }

        if ($this->hasUnsavedChanges || $this->externalCertificatePdf !== null) {
            return 'Save your changes before completing this session.';
        }

        if ($blockers === []) {
            return 'All changes saved and completion requirements satisfied.';
        }

        if ($this->externalFormStatusState() === 'saved') {
            return 'Complete the following requirements before finalizing: '.implode(' · ', $blockers);
        }

        return 'Enter your calibration information to begin.';
    }

    /**
     * @return array{scopes: list<array{key: int, state: string, label: string, recoverable: bool}>}
     */
    public function templateMaterialization(): array
    {
        return CalibrationSessionDetailPresenter::templateMaterialization($this->currentCalibration(), $this->recordedResultValues());
    }

    /**
     * @return array{key: int, state: string, label: string, recoverable: bool}|null
     */
    public function scopeTemplateMaterialization(int $scopeId): ?array
    {
        foreach ($this->templateMaterialization()['scopes'] as $scope) {
            if ((int) $scope['key'] === $scopeId) {
                return $scope;
            }
        }

        return null;
    }

    private function hasTemplateMaterializationState(string $state): bool
    {
        foreach ($this->templateMaterialization()['scopes'] as $scope) {
            if ($scope['state'] === $state) {
                return true;
            }
        }

        return false;
    }

    public function canEditTestResults(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->entryGrid['state'] === 'tables';
    }

    public function canShowStandardsResolveControl(): bool
    {
        return false;
    }

    public function canPreviewAssignedStandards(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->isInternalSession()
            && $this->readSchema()->hasTable('standard_master');
    }

    public function canEditStandardUsages(): bool
    {
        return $this->canPreviewAssignedStandards();
    }

    public function canOfferStandardCandidates(): bool
    {
        return $this->canEditStandardUsages()
            && $this->readSchema()->hasTable('standard_master');
    }

    public function canShowActivityResolveControl(): bool
    {
        return false;
    }

    public function canEditActivities(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->activityRequirementSnapshot() !== null
            && $this->readSchema()->hasTable('calibration_activity_master');
    }

    public function canOfferActivityCandidates(): bool
    {
        return $this->canEditActivities()
            && $this->readSchema()->hasTable('calibration_activity_master');
    }

    public function openAddActivityModal(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canOfferActivityCandidates()) {
            return;
        }

        $this->activitySearch = '';
        $this->modalActivityIds = [];
        $this->resetErrorBag(['modalActivityIds', 'saveActivities']);
        $this->addingActivities = true;
    }

    public function closeAddActivityModal(): void
    {
        $this->addingActivities = false;
        $this->activitySearch = '';
        $this->modalActivityIds = [];
        $this->resetErrorBag(['modalActivityIds', 'saveActivities']);
    }

    public function addSelectedActivities(): void
    {
        Gate::authorize(ApplicationCapability::SessionRecord->value);

        if (! $this->canOfferActivityCandidates()) {
            return;
        }

        $this->validate([
            'modalActivityIds' => ['array'],
            'modalActivityIds.*' => ['integer', 'min:1'],
        ]);

        $availableIds = collect($this->selectableActivities())
            ->pluck('activity_id')
            ->map(static fn (mixed $id): string => (string) ((int) $id))
            ->all();
        $selectedIds = array_values(array_filter(
            array_map(static fn (mixed $id): string => (string) ((int) $id), $this->modalActivityIds),
            static fn (string $id): bool => in_array($id, $availableIds, true),
        ));

        $this->selectedActivityIds = array_values(array_unique([
            ...$this->selectedActivityIds,
            ...$selectedIds,
        ]));
        $this->refreshUnsavedChanges();
        $this->closeAddActivityModal();
    }

    public function canShowEnvironmentResolveControl(): bool
    {
        return false;
    }

    public function canEditEnvironmentMeasurements(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->environmentModeOperable()
            && $this->hasCanonicalEnvironmentSnapshots();
    }

    public function canConfirmEnvironment(): bool
    {
        return $this->canRecordSession()
            && $this->isWritablePinningContext()
            && $this->environmentModeOperable()
            && ! $this->environmentAlreadyConfirmed()
            && $this->readSchema()->hasColumn('calibration_requirement_snapshot', 'configuration_confirmed_at');
    }

    public function hasCanonicalEnvironmentSnapshots(): bool
    {
        return $this->readSchema()->hasTable('calibration_environment_parameter_snapshot')
            && $this->currentCalibration()->relationLoaded('environmentParameterSnapshots');
    }

    public function canShowLegacyEnvironment(): bool
    {
        return (! $this->hasCanonicalEnvironmentSnapshots() || $this->recordedEnvironmentParameters() === [])
            && $this->currentCalibration()->relationLoaded('environment');
    }

    private function isWritablePinningContext(): bool
    {
        return $this->isInternalSession()
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS;
    }

    private function isWritableExternalContext(): bool
    {
        return $this->isExternalSession()
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS;
    }

    private function rejectUnifiedImmediatePersistence(string $errorKey): bool
    {
        if (! $this->isInternalSession()
            || (string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS
        ) {
            return false;
        }

        $this->addError($errorKey, 'Use Save Changes to persist internal calibration updates.');

        return true;
    }

    private function syncExternalVendorInput(): void
    {
        $this->externalVendorName = (string) ($this->currentCalibration()->getAttribute('external_vendor_name') ?? '');
    }

    private function assertWritablePinningContext(): bool
    {
        if (! $this->isInternalSession()) {
            $this->addError('pinTestTables', PinCalibrationTestTablesException::invalidMethod()->getMessage());

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('pinTestTables', PinCalibrationTestTablesException::invalidSessionStatus()->getMessage());

            return false;
        }

        return true;
    }

    private function assertWritableActivityContext(string $errorKey): bool
    {
        if (! $this->isInternalSession()) {
            $this->addError($errorKey, RecordCalibrationActivityException::unsupportedCalibrationMethod()->getMessage());

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError($errorKey, RecordCalibrationActivityException::invalidSessionStatus()->getMessage());

            return false;
        }

        return true;
    }

    private function assertWritableEnvironmentContext(string $errorKey): bool
    {
        if (! $this->isInternalSession()) {
            $this->addError($errorKey, RecordCalibrationEnvironmentMeasurementException::unsupportedCalibrationMethod()->getMessage());

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError($errorKey, RecordCalibrationEnvironmentMeasurementException::invalidSessionStatus()->getMessage());

            return false;
        }

        return true;
    }

    private function assertWritableResultContext(string $cellKey): bool
    {
        if (! $this->isInternalSession()) {
            $this->addError('resultInputs.'.$cellKey, RecordCalibrationTestResultException::unsupportedCalibrationMethod()->getMessage());

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError('resultInputs.'.$cellKey, RecordCalibrationTestResultException::invalidSessionStatus()->getMessage());

            return false;
        }

        return true;
    }

    private function assertWritableStandardUsageContext(string $errorKey): bool
    {
        if (! $this->isInternalSession()) {
            $this->addError($errorKey, RecordCalibrationStandardUsageException::invalidCalibrationMethod()->getMessage());

            return false;
        }

        if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS) {
            $this->addError($errorKey, RecordCalibrationStandardUsageException::invalidCalibrationStatus()->getMessage());

            return false;
        }

        return true;
    }

    private function submittedResultValue(string $cellKey): ?string
    {
        $input = $this->resultInputs[$cellKey] ?? '';

        if (! is_string($input) || $input === '') {
            return null;
        }

        $cell = $this->entryCell($cellKey);
        $dataType = is_array($cell) ? (string) ($cell['data_type'] ?? '') : '';

        if ($dataType !== 'duration') {
            return $input;
        }

        if (preg_match('/^\d+$/', $input) === 1) {
            return $input;
        }

        throw RecordCalibrationTestResultException::invalidDurationValue();
    }

    /**
     * @return array{id: string, column_key: string, value_source: string, data_type: string, unit: string, editable: bool, display: string, input: string}|null
     */
    private function entryCell(string $cellKey): ?array
    {
        foreach ($this->entryGrid()['tables'] as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $cell) {
                    if ($cell['id'] === $cellKey) {
                        return $cell;
                    }
                }
            }
        }

        return null;
    }

    private function validateResultInputMutations(): void
    {
        foreach (array_keys($this->resultInputs) as $cellKey) {
            $cell = is_string($cellKey) ? $this->entryCell($cellKey) : null;

            if ($cell === null) {
                throw SaveCalibrationSessionChangesException::invalidResultMutation(
                    (string) $cellKey,
                    $this->resultMutationIdentityMessage((string) $cellKey),
                );
            }

            if ($cell['editable']) {
                continue;
            }

            $message = $cell['value_source'] === 'template'
                ? RecordCalibrationTestResultException::templateColumnNotEditable()->getMessage()
                : RecordCalibrationTestResultException::calculatedColumnNotEditable()->getMessage();

            throw SaveCalibrationSessionChangesException::invalidResultMutation($cellKey, $message);
        }
    }

    private function resultMutationIdentityMessage(string $cellKey): string
    {
        if (preg_match('/^s(\d+)p(\d+)c(.+)$/', $cellKey, $matches) !== 1) {
            return 'The selected test result is not available for this calibration session.';
        }

        $scopeId = (int) $matches[1];
        $testPointId = (int) $matches[2];

        foreach ($this->entryGrid()['tables'] as $table) {
            if ((int) $table['key'] !== $scopeId) {
                continue;
            }

            foreach ($table['rows'] as $row) {
                if ((int) $row['test_point_id'] === $testPointId) {
                    return RecordCalibrationTestResultException::unknownFrozenColumn()->getMessage();
                }
            }

            return RecordCalibrationTestResultException::unknownFrozenRow()->getMessage();
        }

        return RecordCalibrationTestResultException::unknownScope()->getMessage();
    }

    private function persistedInputFor(string $cellKey): string
    {
        $cell = $this->entryCell($cellKey);

        return is_array($cell) ? (string) $cell['input'] : '';
    }

    private function fillMissingResultInputs(): void
    {
        foreach ($this->entryGrid['tables'] as $table) {
            foreach ($table['rows'] as $row) {
                foreach ($row['cells'] as $cell) {
                    if (! $cell['editable']) {
                        continue;
                    }

                    if (! array_key_exists($cell['id'], $this->resultInputs)) {
                        $this->resultInputs[$cell['id']] = $cell['input'];
                    }
                }
            }
        }
    }

    private function testProfileRequirementUnresolved(): bool
    {
        $snapshot = $this->testProfileRequirementSnapshot();

        return $snapshot !== null && ! in_array(
            CalibrationSessionRequirementPolicy::effectiveMode(
                InstrumentTypeRequirement::CATEGORY_TEST_PROFILE,
                (string) $snapshot->frozen_mode,
                $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
                (string) $this->currentCalibration()->calibration_method,
            ),
            [InstrumentTypeRequirement::MODE_REQUIRED, InstrumentTypeRequirement::MODE_OPTIONAL],
            true,
        );
    }

    private function testProfileModeOperable(): bool
    {
        $snapshot = $this->testProfileRequirementSnapshot();

        if ($snapshot === null) {
            return false;
        }

        $effective = CalibrationSessionRequirementPolicy::effectiveMode(
            InstrumentTypeRequirement::CATEGORY_TEST_PROFILE,
            (string) $snapshot->frozen_mode,
            $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
            (string) $this->currentCalibration()->calibration_method,
        );

        return in_array($effective, [
            InstrumentTypeRequirement::MODE_REQUIRED,
            InstrumentTypeRequirement::MODE_OPTIONAL,
        ], true);
    }

    private function testProfileRequirementSnapshot(): ?object
    {
        if (! $this->currentCalibration()->relationLoaded('requirementSnapshots')) {
            return null;
        }

        return $this->currentCalibration()->requirementSnapshots->first(
            fn (object $snapshot): bool => (string) $snapshot->requirement_category === InstrumentTypeRequirement::CATEGORY_TEST_PROFILE,
        );
    }

    private function standardsRequirementUnresolved(): bool
    {
        $snapshot = $this->standardsRequirementSnapshot();

        return $snapshot !== null && ! in_array(
            CalibrationSessionRequirementPolicy::effectiveMode(
                InstrumentTypeRequirement::CATEGORY_STANDARDS,
                (string) $snapshot->frozen_mode,
                $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
                (string) $this->currentCalibration()->calibration_method,
            ),
            [InstrumentTypeRequirement::MODE_REQUIRED, InstrumentTypeRequirement::MODE_OPTIONAL],
            true,
        );
    }

    private function standardsModeOperable(): bool
    {
        $snapshot = $this->standardsRequirementSnapshot();

        if ($snapshot === null) {
            return false;
        }

        $effective = CalibrationSessionRequirementPolicy::effectiveMode(
            InstrumentTypeRequirement::CATEGORY_STANDARDS,
            (string) $snapshot->frozen_mode,
            $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
            (string) $this->currentCalibration()->calibration_method,
        );

        return in_array($effective, [
            InstrumentTypeRequirement::MODE_REQUIRED,
            InstrumentTypeRequirement::MODE_OPTIONAL,
        ], true);
    }

    private function standardsRequirementSnapshot(): ?object
    {
        if (! $this->currentCalibration()->relationLoaded('requirementSnapshots')) {
            return null;
        }

        return $this->currentCalibration()->requirementSnapshots->first(
            fn (object $snapshot): bool => (string) $snapshot->requirement_category === InstrumentTypeRequirement::CATEGORY_STANDARDS,
        );
    }

    private function activityRequirementUnresolved(): bool
    {
        $snapshot = $this->activityRequirementSnapshot();

        return $snapshot !== null && ! in_array(
            CalibrationSessionRequirementPolicy::effectiveMode(
                InstrumentTypeRequirement::CATEGORY_ACTIVITY,
                (string) $snapshot->frozen_mode,
                $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
                (string) $this->currentCalibration()->calibration_method,
            ),
            [InstrumentTypeRequirement::MODE_REQUIRED, InstrumentTypeRequirement::MODE_OPTIONAL],
            true,
        );
    }

    private function activityModeOperable(): bool
    {
        $snapshot = $this->activityRequirementSnapshot();

        if ($snapshot === null) {
            return false;
        }

        $effective = CalibrationSessionRequirementPolicy::effectiveMode(
            InstrumentTypeRequirement::CATEGORY_ACTIVITY,
            (string) $snapshot->frozen_mode,
            $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
            (string) $this->currentCalibration()->calibration_method,
        );

        return in_array($effective, [
            InstrumentTypeRequirement::MODE_REQUIRED,
            InstrumentTypeRequirement::MODE_OPTIONAL,
        ], true);
    }

    private function activityRequirementSnapshot(): ?object
    {
        if (! $this->currentCalibration()->relationLoaded('requirementSnapshots')) {
            return null;
        }

        return $this->currentCalibration()->requirementSnapshots->first(
            fn (object $snapshot): bool => (string) $snapshot->requirement_category === InstrumentTypeRequirement::CATEGORY_ACTIVITY,
        );
    }

    private function environmentRequirementUnresolved(): bool
    {
        $snapshot = $this->environmentRequirementSnapshot();

        return $snapshot !== null && ! in_array(
            CalibrationSessionRequirementPolicy::effectiveMode(
                InstrumentTypeRequirement::CATEGORY_ENVIRONMENT,
                (string) $snapshot->frozen_mode,
                $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
                (string) $this->currentCalibration()->calibration_method,
            ),
            [InstrumentTypeRequirement::MODE_REQUIRED, InstrumentTypeRequirement::MODE_OPTIONAL],
            true,
        );
    }

    private function rawRequirementIsUnresolved(string $category): bool
    {
        if (! $this->currentCalibration()->relationLoaded('requirementSnapshots')) {
            return false;
        }

        $snapshot = $this->currentCalibration()->requirementSnapshots->first(
            fn (object $item): bool => (string) $item->requirement_category === $category,
        );

        return $snapshot !== null
            && (string) $snapshot->frozen_mode === InstrumentTypeRequirement::MODE_NOT_CONFIGURED
            && $snapshot->resolved_mode === null;
    }

    private function environmentModeOperable(): bool
    {
        $snapshot = $this->environmentRequirementSnapshot();

        if ($snapshot === null) {
            return false;
        }

        $effective = CalibrationSessionRequirementPolicy::effectiveMode(
            InstrumentTypeRequirement::CATEGORY_ENVIRONMENT,
            (string) $snapshot->frozen_mode,
            $snapshot->resolved_mode !== null ? (string) $snapshot->resolved_mode : null,
            (string) $this->currentCalibration()->calibration_method,
        );

        return in_array($effective, [
            InstrumentTypeRequirement::MODE_REQUIRED,
            InstrumentTypeRequirement::MODE_OPTIONAL,
        ], true);
    }

    private function environmentAlreadyConfirmed(): bool
    {
        $snapshot = $this->environmentRequirementSnapshot();

        return $snapshot !== null
            && $snapshot->getAttribute('configuration_confirmed_at') !== null;
    }

    private function environmentRequirementSnapshot(): ?object
    {
        if (! $this->currentCalibration()->relationLoaded('requirementSnapshots')) {
            return null;
        }

        return $this->currentCalibration()->requirementSnapshots->first(
            fn (object $snapshot): bool => (string) $snapshot->requirement_category === InstrumentTypeRequirement::CATEGORY_ENVIRONMENT,
        );
    }

    /**
     * @return list<array{standard_id: int, instrument_name: string, type_specification: string, standard_code: string, serial_number: string, default_range: string, default_unit: string}>
     */
    public function candidateStandards(): array
    {
        if (! $this->canOfferStandardCandidates()) {
            return [];
        }

        $typeId = (int) ($this->currentCalibration()->instrument_type_id ?? 0);

        if ($typeId < 1) {
            return [];
        }

        $usedIds = $this->draftStandardIds !== []
            ? array_map('intval', $this->draftStandardIds)
            : $this->usedStandardIds();

        $query = DB::connection($this->readConnectionName())->table('instrument_type_standard_assignment as assignment')
            ->join('standard_master as master', 'master.standard_id', '=', 'assignment.standard_id')
            ->where('assignment.instrument_type_id', $typeId)
            ->whereNotNull('assignment.standard_id')
            ->orderBy('assignment.assignment_order')
            ->orderBy('assignment.instrument_type_standard_assignment_id')
            ->select([
                'master.standard_id',
                'master.instrument_name',
                'master.type_specification',
                'master.standard_code',
                'master.serial_number',
                'assignment.default_range',
                'assignment.default_unit',
            ]);

        if ($usedIds !== []) {
            $query->whereNotIn('assignment.standard_id', $usedIds);
        }

        return $query->get()->map(fn (object $row): array => [
            'standard_id' => (int) $row->standard_id,
            'instrument_name' => (string) $row->instrument_name,
            'type_specification' => $row->type_specification !== null ? (string) $row->type_specification : '',
            'standard_code' => (string) $row->standard_code,
            'serial_number' => $row->serial_number !== null ? (string) $row->serial_number : '',
            'default_range' => $row->default_range !== null ? (string) $row->default_range : '',
            'default_unit' => $row->default_unit !== null ? (string) $row->default_unit : '',
        ])->all();
    }

    /**
     * @return list<array{key: int|string, standard_id: int, name: string, code: string, type: string, serial_number: string}>
     */
    public function displayedStandards(): array
    {
        $persisted = [];

        foreach ($this->recordedStandards() as $row) {
            if ($row['standard_id'] !== null) {
                $persisted[$row['standard_id']] = $row;
            }
        }

        $rows = [];

        foreach ($this->uniqueDraftStandardIds($this->draftStandardIds) as $standardId) {
            $id = (int) $standardId;

            if (isset($persisted[$id])) {
                $rows[] = [
                    'key' => $persisted[$id]['key'],
                    'standard_id' => $id,
                    'name' => $persisted[$id]['name'],
                    'code' => $persisted[$id]['code'],
                    'type' => $persisted[$id]['type'],
                    'serial_number' => $persisted[$id]['serial_number'],
                ];

                continue;
            }

            $identity = $this->masterStandardIdentity($id);

            if ($identity === null) {
                continue;
            }

            $rows[] = $identity;
        }

        return $rows;
    }

    /**
     * @return list<array{standard_id: int, instrument_name: string, type_specification: string, standard_code: string, serial_number: string}>
     */
    public function searchableStandards(): array
    {
        if (! $this->addingStandards || ! $this->canOfferStandardCandidates()) {
            return [];
        }

        $excluded = array_map(
            static fn (string $id): int => (int) $id,
            $this->uniqueDraftStandardIds($this->draftStandardIds),
        );

        $query = DB::connection($this->readConnectionName())->table('standard_master')
            ->orderBy('standard_code')
            ->orderBy('standard_id')
            ->select([
                'standard_id',
                'instrument_name',
                'type_specification',
                'standard_code',
                'serial_number',
            ]);

        if ($this->readSchema()->hasColumn('standard_master', 'is_active')) {
            $query->where('is_active', true);
        }

        if ($excluded !== []) {
            $query->whereNotIn('standard_id', $excluded);
        }

        $needle = mb_substr(trim($this->standardSearch), 0, 100);

        if ($needle !== '') {
            $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.addcslashes($needle, '\\%_').'%';
            $query->where(function ($inner) use ($like, $pattern): void {
                $inner->whereRaw("instrument_name {$like} ? escape '\\'", [$pattern])
                    ->orWhereRaw("coalesce(type_specification, '') {$like} ? escape '\\'", [$pattern])
                    ->orWhereRaw("coalesce(serial_number, '') {$like} ? escape '\\'", [$pattern])
                    ->orWhereRaw("standard_code {$like} ? escape '\\'", [$pattern]);
            });
        }

        return $query->get()->map(fn (object $row): array => [
            'standard_id' => (int) $row->standard_id,
            'instrument_name' => (string) $row->instrument_name,
            'type_specification' => $row->type_specification !== null ? (string) $row->type_specification : '',
            'standard_code' => (string) $row->standard_code,
            'serial_number' => $row->serial_number !== null ? (string) $row->serial_number : '',
        ])->all();
    }

    private function hydrateDraftStandards(): void
    {
        if (! $this->canPreviewAssignedStandards()) {
            $this->draftStandardIds = [];

            return;
        }

        $used = $this->usedStandardIds();

        if ($used !== []) {
            $this->draftStandardIds = array_map(static fn (int $id): string => (string) $id, $used);

            return;
        }

        $this->draftStandardIds = [];
    }

    /**
     * @return list<int>
     */
    private function assignedStandardIds(): array
    {
        $typeId = (int) ($this->currentCalibration()->instrument_type_id ?? 0);

        if ($typeId < 1 || ! $this->readSchema()->hasTable('instrument_type_standard_assignment')) {
            return [];
        }

        return DB::connection($this->readConnectionName())->table('instrument_type_standard_assignment')
            ->where('instrument_type_id', $typeId)
            ->whereNotNull('standard_id')
            ->orderBy('assignment_order')
            ->orderBy('instrument_type_standard_assignment_id')
            ->pluck('standard_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{key: string, standard_id: int, name: string, code: string, type: string, serial_number: string}|null
     */
    private function masterStandardIdentity(int $standardId): ?array
    {
        if (! $this->readSchema()->hasTable('standard_master')) {
            return null;
        }

        $row = DB::connection($this->readConnectionName())->table('standard_master')
            ->where('standard_id', $standardId)
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'key' => 'draft-'.$standardId,
            'standard_id' => $standardId,
            'name' => (string) $row->instrument_name,
            'code' => (string) $row->standard_code,
            'type' => $row->type_specification !== null ? (string) $row->type_specification : '',
            'serial_number' => $row->serial_number !== null ? (string) $row->serial_number : '',
        ];
    }

    /**
     * @param  list<int|string>  $standardIds
     * @return list<string>
     */
    private function uniqueDraftStandardIds(array $standardIds): array
    {
        $desired = [];

        foreach ($standardIds as $standardId) {
            $id = (string) ((int) $standardId);

            if ($id === '0' || in_array($id, $desired, true)) {
                continue;
            }

            $desired[] = $id;
        }

        return $desired;
    }

    /**
     * @param  list<int|string>  $standardIds
     * @return list<int>|null
     */
    private function strictStandardOrder(array $standardIds): ?array
    {
        $normalized = [];

        foreach ($standardIds as $standardId) {
            if (is_int($standardId)) {
                $id = $standardId;
            } elseif (is_string($standardId) && preg_match('/^[1-9][0-9]*$/D', $standardId) === 1) {
                $id = (int) $standardId;
            } else {
                return null;
            }

            if ($id < 1 || in_array($id, $normalized, true)) {
                return null;
            }

            $normalized[] = $id;
        }

        return $normalized;
    }

    /**
     * @param  list<int>  $left
     * @param  list<int>  $right
     */
    private function sameStandardMembers(array $left, array $right): bool
    {
        $left = array_values($left);
        $right = array_values($right);
        sort($left);
        sort($right);

        return $left === $right;
    }

    /**
     * @return list<array{activity_id: int, activity_code: string, activity_name: string, active: bool}>
     */
    public function selectableActivities(): array
    {
        if (! $this->readSchema()->hasTable('calibration_activity_master')) {
            return [];
        }

        $usedIds = array_map('intval', $this->selectedActivityIds);
        $historicalIds = collect($this->recordedActivities())
            ->pluck('activity_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $candidateIds = array_values(array_unique([...$usedIds, ...$historicalIds]));
        $frozenNames = $this->recordedActivityNames();

        $query = DB::connection($this->readConnectionName())->table('calibration_activity_master')
            ->orderBy('activity_code')
            ->orderBy('activity_id')
            ->select([
                'activity_id',
                'activity_code',
                'activity_name',
                'is_active',
            ]);

        if ($candidateIds === []) {
            $query->where('is_active', true);
        } else {
            $query->where(function ($inner) use ($candidateIds): void {
                $inner->where('is_active', true)
                    ->orWhereIn('activity_id', $candidateIds);
            });
        }

        return $query->get()->map(function (object $row) use ($frozenNames): array {
            $id = (int) $row->activity_id;
            $liveName = (string) $row->activity_name;
            $frozenName = $frozenNames[$id] ?? null;
            $name = is_string($frozenName) && $frozenName !== '' ? $frozenName : $liveName;

            return [
                'activity_id' => $id,
                'activity_code' => ($frozenName !== null && $frozenName !== $liveName)
                    ? ''
                    : (string) $row->activity_code,
                'activity_name' => $name,
                'active' => $row->is_active === true || $row->is_active === 1 || $row->is_active === '1',
            ];
        })->all();
    }

    /**
     * @return list<array{activity_id: int, activity_code: string, activity_name: string}>
     */
    public function candidateActivities(): array
    {
        if (! $this->canOfferActivityCandidates()) {
            return [];
        }

        $usedIds = array_map('intval', $this->selectedActivityIds);

        $query = DB::connection($this->readConnectionName())->table('calibration_activity_master')
            ->where('is_active', true)
            ->orderBy('activity_code')
            ->orderBy('activity_id')
            ->select([
                'activity_id',
                'activity_code',
                'activity_name',
            ]);

        if ($usedIds !== []) {
            $query->whereNotIn('activity_id', $usedIds);
        }

        $needle = mb_substr(trim($this->activitySearch), 0, 100);

        if ($needle !== '') {
            $like = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $pattern = '%'.addcslashes($needle, '\\%_').'%';
            $query->where(function ($inner) use ($like, $pattern): void {
                $inner->whereRaw("activity_name {$like} ? escape '\\'", [$pattern])
                    ->orWhereRaw("activity_code {$like} ? escape '\\'", [$pattern]);
            });
        }

        return $query->get()->map(fn (object $row): array => [
            'activity_id' => (int) $row->activity_id,
            'activity_code' => (string) $row->activity_code,
            'activity_name' => (string) $row->activity_name,
        ])->all();
    }

    /**
     * @return array<int, string>
     */
    private function recordedActivityNames(): array
    {
        $names = [];

        foreach ($this->recordedActivities() as $activity) {
            $id = $activity['activity_id'];

            if ($id === null || $id < 1) {
                continue;
            }

            if ($activity['name'] !== '') {
                $names[$id] = $activity['name'];
            }
        }

        return $names;
    }

    /**
     * @return list<int>
     */
    private function usedActivityIds(): array
    {
        if (! $this->currentCalibration()->relationLoaded('activities')) {
            return [];
        }

        return $this->currentCalibration()->activities
            ->pluck('activity_id')
            ->filter(fn (mixed $id): bool => $id !== null && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function usedStandardIds(): array
    {
        if (! $this->currentCalibration()->relationLoaded('standardUsages')) {
            return [];
        }

        return $this->currentCalibration()->standardUsages
            ->pluck('standard_id')
            ->filter(fn (mixed $id): bool => $id !== null && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{range: string, unit: string, purpose: string, remarks: string}
     */
    private function persistedUsageDetails(int $usageId): array
    {
        $usage = $this->currentCalibration()->standardUsages->first(
            fn (object $row): bool => (int) $row->calibration_standard_usage_id === $usageId,
        );

        if ($usage === null) {
            return [
                'range' => '',
                'unit' => '',
                'purpose' => '',
                'remarks' => '',
            ];
        }

        return [
            'range' => (string) ($usage->standard_range ?? ''),
            'unit' => (string) ($usage->standard_unit ?? ''),
            'purpose' => (string) ($usage->usage_purpose ?? ''),
            'remarks' => (string) ($usage->remarks ?? ''),
        ];
    }

    private function fillMissingUsageDetails(): void
    {
        if (! $this->currentCalibration()->relationLoaded('standardUsages')) {
            return;
        }

        foreach ($this->currentCalibration()->standardUsages as $usage) {
            $key = (string) $usage->calibration_standard_usage_id;

            if (! array_key_exists($key, $this->usageDetails)) {
                $this->usageDetails[$key] = $this->persistedUsageDetails((int) $usage->calibration_standard_usage_id);
            }
        }
    }

    /**
     * @return array{description: string, result: string}
     */
    private function persistedActivityDetails(int $activityRowId): array
    {
        $activity = $this->currentCalibration()->activities->first(
            fn (object $row): bool => (int) $row->calibration_activity_id === $activityRowId,
        );

        if ($activity === null) {
            return [
                'description' => '',
                'result' => '',
            ];
        }

        return [
            'description' => (string) ($activity->activity_description ?? ''),
            'result' => (string) ($activity->activity_result ?? ''),
        ];
    }

    private function fillMissingActivityDetails(): void
    {
        if (! $this->currentCalibration()->relationLoaded('activities')) {
            return;
        }

        foreach ($this->currentCalibration()->activities as $activity) {
            $key = (string) $activity->calibration_activity_id;

            if (! array_key_exists($key, $this->activityDetails)) {
                $this->activityDetails[$key] = $this->persistedActivityDetails((int) $activity->calibration_activity_id);
            }
        }
    }

    private function persistedEnvironmentInput(int $parameterId): string
    {
        if (! $this->currentCalibration()->relationLoaded('environmentValues')) {
            return '';
        }

        $value = $this->currentCalibration()->environmentValues->first(
            fn (object $row): bool => (int) $row->parameter_id === $parameterId,
        );

        if ($value === null) {
            return '';
        }

        if ($value->numeric_value !== null && $value->numeric_value !== '') {
            return (string) $value->numeric_value;
        }

        return (string) ($value->text_value ?? '');
    }

    private function fillMissingEnvironmentInputs(): void
    {
        if (! $this->currentCalibration()->relationLoaded('environmentParameterSnapshots')) {
            return;
        }

        foreach ($this->currentCalibration()->environmentParameterSnapshots as $snapshot) {
            $key = (string) $snapshot->parameter_id;

            if (! array_key_exists($key, $this->environmentInputs)) {
                $this->environmentInputs[$key] = $this->persistedEnvironmentInput((int) $snapshot->parameter_id);
            }
        }
    }

    private function nullableUsageText(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }

    private function currentCalibration(): Calibration
    {
        if (! $this->loadedCalibration instanceof Calibration
            || (int) $this->loadedCalibration->getKey() !== $this->calibrationId) {
            $this->loadCalibrationDetail();
        }

        return $this->loadedCalibration ?? abort(404);
    }

    public function isReportEmpty(): bool
    {
        return $this->calibrationId === 0
            && $this->reportInstrumentId > 0
            && $this->reportInstrumentTypeId > 0
            && $this->reportYear > 0;
    }

    /**
     * @return array{name: string, brand: string, type: string, model: string, serial_number: string, asset_number: string, location: string, detail_location: string}
     */
    public function reportIdentity(): array
    {
        $instrument = $this->reportInstrument();
        $type = $this->reportInstrumentType();
        $detailLocation = $instrument->detailLocation;

        return [
            'name' => $this->display($instrument->instrument_name),
            'brand' => $this->display($type->brand),
            'type' => $this->display($type->type_name),
            'model' => $this->display($type->model),
            'serial_number' => $this->display($instrument->serial_number),
            'asset_number' => $this->display($type->asset_number),
            'location' => $this->display($detailLocation?->location?->location_name),
            'detail_location' => $this->display($detailLocation?->detail_location_name),
        ];
    }

    private function reportInstrument(): Instrument
    {
        $instrument = Instrument::on($this->readConnectionName())
            ->with('detailLocation.location')
            ->whereKey($this->reportInstrumentId)
            ->first();

        if (! $instrument instanceof Instrument) {
            abort(404);
        }

        return $instrument;
    }

    private function reportInstrumentType(): InstrumentType
    {
        $type = InstrumentType::on($this->readConnectionName())
            ->whereKey($this->reportInstrumentTypeId)
            ->where('instrument_id', $this->reportInstrumentId)
            ->first();

        if (! $type instanceof InstrumentType) {
            abort(404);
        }

        return $type;
    }

    private function loadReportContext(?int $instrument, ?int $instrumentType, ?int $year): void
    {
        if ($instrument === null || $instrumentType === null || $year === null) {
            abort(404);
        }

        $this->reportInstrumentId = $instrument;
        $this->reportInstrumentTypeId = $instrumentType;
        $this->reportYear = CalibrationReport::sanitizeYear($year, $this->readConnection());
        $this->reportInstrument();
        $this->reportInstrumentType();

        $this->reportBackUrl = $this->buildReturnUrl($this->reportYear);
    }

    private function resolveReturnTab(): string
    {
        return match ($this->navigationContext) {
            NavigationStateStore::CONTEXT_REPORTS => 'reports',
            NavigationStateStore::CONTEXT_HISTORY => 'history',
            NavigationStateStore::CONTEXT_WORKLIST => 'start',
            default => 'calibrations',
        };
    }

    private function buildReturnUrl(?int $year = null): string
    {
        $query = match ($this->navigationContext) {
            NavigationStateStore::CONTEXT_REPORTS => [
                'tab' => 'reports',
                'report_state' => $this->navigationState,
            ],
            NavigationStateStore::CONTEXT_HISTORY => [
                'tab' => 'history',
                'history_state' => $this->navigationState,
            ],
            NavigationStateStore::CONTEXT_WORKLIST => [
                'tab' => 'start',
                'worklist_state' => $this->navigationState,
            ],
            default => [],
        };

        return route('calibrations.index', array_filter($query, static fn (mixed $value): bool => filled($value)));
    }

    private function validateNavigationState(): void
    {
        $this->navigationContext = '';

        if (! is_string($this->navigationState) || $this->navigationState === '') {
            $this->navigationState = null;

            return;
        }

        $store = app(NavigationStateStore::class);

        foreach ([
            NavigationStateStore::CONTEXT_REPORTS,
            NavigationStateStore::CONTEXT_HISTORY,
            NavigationStateStore::CONTEXT_WORKLIST,
        ] as $context) {
            if ($store->resolve($this->navigationState, $context) !== null) {
                $this->navigationContext = $context;

                return;
            }
        }

        $this->navigationState = null;
    }

    public function returnLabel(): string
    {
        return match ($this->returnTab) {
            'reports' => 'Back to Reports',
            'history' => 'Back to Session History',
            'start' => 'Back to Start Calibration',
            default => 'Back to Calibrations',
        };
    }

    public function selectTab(string $tab): void
    {
        if ($this->calibrationId > 0
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS) {
            $this->tab = 'detail';

            return;
        }

        if (($tab === 'detail')
            || ($tab === 'certificate' && $this->canShowCertificateTab())
            || ($tab === 'label' && $this->canShowCalibrationLabel())) {
            $this->tab = $tab;
        }
    }

    public function canShowCertificateTab(): bool
    {
        if ($this->calibrationId < 1
            || ! Gate::allows(ApplicationCapability::CertificatesView->value)) {
            return false;
        }

        $calibration = $this->currentCalibration();

        if ($this->isInternalSession()) {
            return (string) $calibration->session_status === Calibration::STATUS_COMPLETED
                || ($calibration->certificate !== null && filled($calibration->certificate->file_path));
        }

        return $this->isExternalSession()
            && (string) $calibration->session_status === Calibration::STATUS_COMPLETED
            && $this->activeVendorDocuments() !== [];
    }

    public function canShowCalibrationLabel(): bool
    {
        return $this->calibrationId > 0
            && Gate::allows(ApplicationCapability::SessionComplete->value)
            && $this->isInternalSession()
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_COMPLETED;
    }

    public function canShowCalibrationDetailTabs(): bool
    {
        return $this->isReportEmpty()
            || $this->canShowCertificateTab()
            || $this->canShowCalibrationLabel();
    }

    public function cancellationActorLabel(): string
    {
        $actorId = $this->currentCalibration()->cancelled_by_user_id;

        if ($actorId === null) {
            return '—';
        }

        return $this->cancellationActorDisplayName ?? 'App User #'.$actorId;
    }

    public function cancellationTimestampLabel(): string
    {
        $timestamp = $this->currentCalibration()->cancelled_at;

        return $timestamp === null
            ? '—'
            : $timestamp->copy()
                ->timezone((string) config('calibration.timezone', 'Asia/Jakarta'))
                ->format('d M Y, H:i T');
    }

    private function readConnectionName(): string
    {
        return app(CalibrationSessionHttpRead::class)->connectionName();
    }

    private function readSchema(): SchemaBuilder
    {
        return Schema::connection($this->readConnectionName());
    }

    private function resolveCancellationActorDisplayName(Calibration $calibration): ?string
    {
        $actorId = (int) ($calibration->cancelled_by_user_id ?? 0);

        if ($actorId < 1 || ! $this->readSchema()->hasTable('app_user')) {
            return null;
        }

        $identity = DB::connection($this->readConnectionName())
            ->table('app_user')
            ->where('app_user_id', $actorId)
            ->first(['full_name', 'username']);

        if (! is_object($identity)) {
            return null;
        }

        $fullName = trim((string) ($identity->full_name ?? ''));
        $username = trim((string) ($identity->username ?? ''));

        return $fullName !== '' ? $fullName : ($username !== '' ? $username : null);
    }

    private function loadCalibrationDetail(): void
    {
        $fresh = app(CalibrationSessionHttpRead::class)->calibration($this->calibrationId);
        $this->loadedCalibration = $fresh;
        $this->cancellationActorDisplayName = $this->resolveCancellationActorDisplayName($fresh);
        $this->calibrationPageTitle = (string) $fresh->session_status === Calibration::STATUS_IN_PROGRESS
            || ($this->completionAcknowledgementOpen && (string) $fresh->session_status === Calibration::STATUS_COMPLETED)
            || ($this->cancellationAcknowledgementOpen && (string) $fresh->session_status === Calibration::STATUS_CANCELLED)
            ? 'Record Calibration'
            : 'Calibration Detail';
        request()->attributes->set('calibration_page_title', $this->calibrationPageTitle);
        $initializeOperationalFields = ! $this->operationalFormInitialized;

        if ($initializeOperationalFields) {
            $this->completionDate = $fresh->calibration_date?->format('Y-m-d') ?? '';
            $this->completionDue = $fresh->calibration_due?->format('Y-m-d') ?? '';
            $this->resume = (string) ($fresh->resume ?? '');
        }

        $identityRelations = [
            'instrument:instrument_id,instrument_name,serial_number,detail_location_id',
            'instrumentType:instrument_type_id,instrument_id,type_name,brand,model,asset_number,calibration_interval_months,max_capacity,max_capacity_unit,resolution,resolution_unit',
        ];

        if ($this->readSchema()->hasTable('detail_location')) {
            $identityRelations[] = 'instrument.detailLocation:detail_location_id,location_id,detail_location_name';
            $identityRelations[] = 'instrument.detailLocation.location:location_id,location_name';
        }

        $fresh->load(array_merge($identityRelations, [
            'calibrationScopes' => function (HasMany $query): void {
                $query
                    ->select($this->scopeColumns())
                    ->orderBy('scope_order')
                    ->orderBy('calibration_scope_id');
            },
            'calibrationScopes.instrumentType' => function (BelongsTo $query): void {
                $query->select([
                    'instrument_type_id',
                    'instrument_id',
                    'type_name',
                    'brand',
                    'model',
                    'asset_number',
                    'calibration_interval_months',
                    'max_capacity',
                    'max_capacity_unit',
                    'resolution',
                    'resolution_unit',
                ]);
            },
            'calibrationScopes.testProfile' => function (BelongsTo $query): void {
                $query->select([
                    'test_profile_id',
                    'instrument_type_id',
                    'profile_name',
                    'description',
                    'created_at',
                ]);
            },
            'calibrationScopes.testProfile.testPoints' => function (HasMany $query): void {
                $query
                    ->select([
                        'test_point_id',
                        'test_profile_id',
                        'point_order',
                        'nominal_value',
                        'unit',
                        'tolerance_plus',
                        'tolerance_minus',
                        'description',
                        'created_at',
                    ])
                    ->orderBy('point_order')
                    ->orderBy('test_point_id');
            },
            'calibrationScopes.calibrationTestResults' => function (HasMany $query): void {
                $query
                    ->select([
                        'calibration_test_result_id',
                        'calibration_scope_id',
                        'test_point_id',
                        'result_status',
                        'remarks',
                        'standard_value',
                        'average_value',
                        'correction_value',
                        'created_at',
                    ])
                    ->orderBy(
                        TestPoint::on($this->readConnectionName())
                            ->select('point_order')
                            ->whereColumn('test_point.test_point_id', 'calibration_test_result.test_point_id')
                    )
                    ->orderBy('calibration_test_result_id');
            },
            'calibrationScopes.calibrationTestResults.testPoint' => function (BelongsTo $query): void {
                $query->select([
                    'test_point_id',
                    'test_profile_id',
                    'point_order',
                    'nominal_value',
                    'unit',
                    'tolerance_plus',
                    'tolerance_minus',
                    'description',
                    'created_at',
                ]);
            },
            'calibrationScopes.calibrationTestResults.calibrationReadings' => function (HasMany $query): void {
                $query
                    ->select([
                        'calibration_reading_id',
                        'calibration_test_result_id',
                        'reading_order',
                        'reference_value',
                        'instrument_value',
                        'error_value',
                        'uncertainty_value',
                        'unit',
                        'created_at',
                    ])
                    ->orderBy('reading_order')
                    ->orderBy('calibration_reading_id');
            },
            'environment' => function (HasOne $query): void {
                $query->select($this->environmentColumns());
            },
            'activities' => function (HasMany $query): void {
                $query
                    ->select($this->activityColumns())
                    ->orderBy('activity_order')
                    ->orderBy('calibration_activity_id');
            },
            'standardUsages' => function (HasMany $query): void {
                $query
                    ->select($this->standardUsageColumns())
                    ->orderBy('usage_order')
                    ->orderBy('calibration_standard_usage_id');
            },
            'standardUsages.instrument' => function (BelongsTo $query): void {
                $query->select([
                    'instrument_id',
                    'instrument_name',
                ]);
            },
        ]));

        if ($this->readSchema()->hasTable('certificate')) {
            $fresh->load('certificate');
        } else {
            $fresh->setRelation('certificate', null);
        }

        if ($this->readSchema()->hasTable('calibration_requirement_snapshot')) {
            $fresh->load([
                'requirementSnapshots' => function (HasMany $query): void {
                    $query->orderBy('requirement_category')
                        ->orderBy('calibration_requirement_snapshot_id');
                },
            ]);
        }

        if ($this->readSchema()->hasTable('calibration_environment_parameter_snapshot')) {
            $fresh->load([
                'environmentParameterSnapshots' => function (HasMany $query): void {
                    $query
                        ->select($this->environmentSnapshotColumns())
                        ->orderBy('display_order')
                        ->orderBy('parameter_id');
                },
            ]);
        }

        if ($this->readSchema()->hasTable('calibration_environment_value')) {
            $fresh->load([
                'environmentValues' => function (HasMany $query): void {
                    $query
                        ->select([
                            'calibration_environment_value_id',
                            'calibration_id',
                            'parameter_id',
                            'numeric_value',
                            'text_value',
                            'recorded_at',
                        ])
                        ->orderBy('parameter_id')
                        ->orderBy('calibration_environment_value_id');
                },
            ]);
        }

        if ($this->readSchema()->hasTable('calibration_external_document')) {
            $fresh->load([
                'externalDocuments' => function (HasMany $query): void {
                    $query
                        ->select([
                            'document_id',
                            'calibration_id',
                            'original_filename',
                            'mime_type',
                            'byte_size',
                            'sha256',
                            'is_active',
                            'uploaded_at',
                            'superseded_at',
                            'removed_at',
                        ])
                        ->orderBy('uploaded_at')
                        ->orderBy('document_id');
                },
                'activeExternalDocument' => function (HasOne $query): void {
                    $query->select([
                        'document_id',
                        'calibration_id',
                        'original_filename',
                        'mime_type',
                        'byte_size',
                        'sha256',
                        'is_active',
                        'uploaded_at',
                        'superseded_at',
                        'removed_at',
                    ]);
                },
            ]);
        }

        unset($this->status);
        unset($this->calibratedTypes);
        unset($this->testComponents);
        unset($this->entryGrid);
        $this->fillMissingResultInputs();
        $this->initializeAutoSuggestedDue();
        $this->fillMissingUsageDetails();
        $this->fillMissingActivityDetails();
        $this->fillMissingEnvironmentInputs();
        $this->operationalFormInitialized = true;
    }

    private function initializeAutoSuggestedDue(): void
    {
        if ($this->completionDate === '' || $this->completionDue === '') {
            $this->autoSuggestedDue = '';

            return;
        }

        $this->autoSuggestedDue = $this->completionDue;
    }

    private function syncSelectedActivityIds(): void
    {
        $this->selectedActivityIds = array_map(
            static fn (int $activityId): string => (string) $activityId,
            $this->usedActivityIds(),
        );
    }

    public function hasEligibleActiveTable(): bool
    {
        if (! $this->readSchema()->hasTable('test_profile') || ! $this->readSchema()->hasTable('test_profile_version')) {
            return false;
        }

        $typeId = (int) ($this->currentCalibration()->instrument_type_id ?? 0);

        if ($typeId < 1) {
            return false;
        }

        $profiles = DB::connection($this->readConnectionName())->table('test_profile')->where('instrument_type_id', $typeId);

        if ($this->readSchema()->hasColumn('test_profile', 'archived_at')) {
            $profiles->whereNull('archived_at');
        }

        $profileIds = $profiles->pluck('test_profile_id');

        if ($profileIds->isEmpty()) {
            return false;
        }

        return DB::connection($this->readConnectionName())->table('test_profile_version')
            ->whereIn('test_profile_id', $profileIds)
            ->where('status', TestProfileVersion::STATUS_ACTIVE)
            ->exists();
    }

    #[Computed]
    public function status(): ?string
    {
        if ($this->currentCalibration()->calibration_due === null) {
            return null;
        }

        if (today()->greaterThan($this->currentCalibration()->calibration_due->copy()->startOfDay())) {
            return 'Overdue';
        }

        return 'On Track';
    }

    public function sessionStatusLabel(): string
    {
        return CalibrationSessionDetailPresenter::sessionStatusLabel((string) $this->currentCalibration()->session_status);
    }

    /**
     * @return array{name: string, location: string, detail_location: string, type: string, serial_number: string, asset_number: string, brand: string, model: string, max_capacity: string, resolution: string}
     */
    public function identitySnapshot(): array
    {
        return CalibrationSessionDetailPresenter::identity($this->currentCalibration());
    }

    /**
     * @return array<string, string>
     */
    public function identityFields(): array
    {
        $identity = $this->identitySnapshot();
        $empty = CalibrationSessionDetailPresenter::display(null);

        return array_filter([
            'Instrument Name' => $identity['name'],
            'Location' => $identity['location'],
            'Detail Location' => $identity['detail_location'],
            'Instrument Type' => $identity['type'],
            'Serial Number' => $identity['serial_number'],
            'Asset Number' => $identity['asset_number'],
            'Brand' => $identity['brand'],
            'Model' => $identity['model'],
            'Max Capacity' => $identity['max_capacity'],
            'Resolution' => $identity['resolution'],
        ], static fn (string $value): bool => $value !== $empty);
    }

    public function isInternalSession(): bool
    {
        return CalibrationSessionDetailPresenter::isInternal($this->currentCalibration());
    }

    public function isExternalSession(): bool
    {
        return CalibrationSessionDetailPresenter::isExternal($this->currentCalibration());
    }

    public function recordedVendorName(): ?string
    {
        return CalibrationSessionDetailPresenter::recordedVendorName($this->currentCalibration());
    }

    /**
     * @return list<array{key: int, filename: string, uploaded_at: string, status: string, active: bool, replaced: bool, removed: bool}>
     */
    public function vendorDocuments(): array
    {
        return CalibrationSessionDetailPresenter::vendorDocuments($this->currentCalibration());
    }

    /**
     * @return list<array{key: int, filename: string, uploaded_at: string, status: string, active: bool, replaced: bool, removed: bool}>
     */
    public function activeVendorDocuments(): array
    {
        return array_values(array_filter(
            $this->vendorDocuments(),
            static fn (array $document): bool => $document['active'],
        ));
    }

    /**
     * Return the latest retained external certificate for historical display.
     *
     * @return array{key: int, filename: string, uploaded_at: string, status: string, active: bool, replaced: bool, removed: bool}|null
     */
    public function retainedVendorDocument(): ?array
    {
        $documents = array_values(array_filter(
            $this->vendorDocuments(),
            static fn (array $document): bool => ! $document['removed'],
        ));

        return $documents === [] ? null : $documents[array_key_last($documents)];
    }

    /**
     * @return list<array{key: int, filename: string, uploaded_at: string, status: string, active: bool, replaced: bool, removed: bool}>
     */
    public function historicalVendorDocuments(): array
    {
        return array_values(array_filter(
            $this->vendorDocuments(),
            static fn (array $document): bool => ! $document['active'],
        ));
    }

    /**
     * @return list<array{key: int, name: string, brand: string, type: string, model: string, serial_number: string, asset_number: string}>
     */
    #[Computed]
    public function calibratedTypes(): array
    {
        $rows = [];
        $seen = [];

        foreach ($this->currentCalibration()->calibrationScopes as $scope) {
            $type = $scope->relationLoaded('instrumentType') ? $scope->getRelation('instrumentType') : null;

            if ($type === null || isset($seen[$type->instrument_type_id])) {
                continue;
            }

            $seen[$type->instrument_type_id] = true;
            $rows[] = CalibrationSessionDetailPresenter::typedIdentity(
                $this->currentCalibration(),
                (int) $type->instrument_type_id,
                $type,
            );
        }

        if ($rows !== []) {
            return $rows;
        }

        $identity = $this->identitySnapshot();
        $hasIdentity = $identity['name'] !== '—'
            || $identity['type'] !== '—'
            || $identity['brand'] !== '—'
            || $identity['model'] !== '—'
            || $identity['serial_number'] !== '—'
            || $identity['asset_number'] !== '—';

        if (! $hasIdentity) {
            return [];
        }

        $typeId = (int) ($this->currentCalibration()->instrument_type_id ?? 0);

        return [[
            'key' => $typeId > 0 ? $typeId : 0,
            ...$identity,
        ]];
    }

    /**
     * @return list<array{category: string, frozen: string, resolved: string, effective: string}>
     */
    public function requirementModes(): array
    {
        return [];
    }

    /**
     * @return list<array{key: int, usage_order: int, name: string, code: string, type: string, serial_number: string, purpose: string, range: string, unit: string, remarks: string}>
     */
    public function recordedStandards(): array
    {
        return CalibrationSessionDetailPresenter::standards($this->currentCalibration());
    }

    /**
     * @return list<array{key: int, activity_id: int|null, activity_order: int, name: string, description: string, result: string}>
     */
    public function recordedActivities(): array
    {
        return CalibrationSessionDetailPresenter::activities($this->currentCalibration());
    }

    /**
     * @return list<array{key: int, activity_id: int|null, activity_order: int, name: string, description: string, result: string}>
     */
    public function displayedActivitiesForForm(): array
    {
        $selectedIds = array_map('intval', $this->selectedActivityIds);
        $rows = array_values(array_filter(
            $this->recordedActivities(),
            static fn (array $row): bool => ($row['activity_id'] ?? null) === null
                || in_array((int) $row['activity_id'], $selectedIds, true),
        ));
        $persisted = array_map(
            static fn (array $row): int => (int) ($row['activity_id'] ?? 0),
            $rows,
        );
        $names = collect($this->selectableActivities())->keyBy('activity_id');
        $order = count($rows) + 1;

        foreach ($this->selectedActivityIds as $activityId) {
            $activityId = (int) $activityId;

            if ($activityId < 1 || in_array($activityId, $persisted, true)) {
                continue;
            }

            $candidate = $names->get($activityId);

            if ($candidate === null) {
                continue;
            }

            $rows[] = [
                'key' => -$activityId,
                'activity_id' => $activityId,
                'activity_order' => $order++,
                'name' => (string) $candidate['activity_name'],
                'description' => '',
                'result' => '',
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{key: int, parameter_id: int, code: string, name: string, unit: string, data_type: string, requirement_mode: string, required: bool, value: string, input: string, has_value: bool, missing_required: bool}>
     */
    public function recordedEnvironmentParameters(): array
    {
        return CalibrationSessionDetailPresenter::environmentParameters($this->currentCalibration());
    }

    /**
     * @return array{confirmed: bool, confirmed_at: string, reason: string}
     */
    public function recordedEnvironmentConfirmation(): array
    {
        return CalibrationSessionDetailPresenter::environmentConfirmation($this->currentCalibration());
    }

    /**
     * @return array{state: 'hidden'|'unpinned'|'tables', tables: list<array{key: int, title: string, state: 'snapshot'|'unsupported', columns: list<array{key: string, label: string}>, rows: list<array{key: string, point_order: string, cells: list<string>}>}>}
     */
    #[Computed]
    public function testComponents(): array
    {
        return CalibrationSessionDetailPresenter::testComponents($this->currentCalibration(), $this->recordedResultValues());
    }

    public function isFinalizedReadOnlyEmptyTestResults(): bool
    {
        return $this->isInternalSession()
            && (string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED
            && $this->currentCalibration()->calibrationScopes
                ->flatMap(fn (object $scope): Collection => $scope->relationLoaded('calibrationTestResults')
                    ? $scope->calibrationTestResults
                    : new Collection)
                ->isEmpty();
    }

    /**
     * @return array{state: 'hidden'|'unpinned'|'tables', tables: list<array{key: int, title: string, state: 'snapshot'|'unsupported', columns: list<array{key: string, label: string, unit: string, value_source: string}>, rows: list<array{key: string, test_point_id: int, point_order: string, cells: list<array{id: string, column_key: string, value_source: string, data_type: string, unit: string, editable: bool, display: string, input: string}>}>}>}
     */
    #[Computed]
    public function entryGrid(): array
    {
        return CalibrationSessionDetailPresenter::entryGrid($this->currentCalibration(), $this->recordedResultValues());
    }

    public function showsLegacyScopeDetails(CalibrationScope $scope): bool
    {
        return CalibrationSessionDetailPresenter::showsLegacyScopeDetails($this->currentCalibration(), $scope);
    }

    /**
     * @return Collection<int, object>
     */
    private function recordedResultValues(): Collection
    {
        if (! $this->readSchema()->hasTable('calibration_result_value')) {
            return new Collection;
        }

        $resultIds = $this->currentCalibration()->calibrationScopes
            ->flatMap(function (CalibrationScope $scope): Collection {
                if (! $scope->relationLoaded('calibrationTestResults')) {
                    return new Collection;
                }

                return $scope->calibrationTestResults->pluck('calibration_test_result_id');
            })
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($resultIds === []) {
            return new Collection;
        }

        return DB::connection($this->readConnectionName())->table('calibration_result_value')
            ->whereIn('calibration_test_result_id', $resultIds)
            ->orderBy('calibration_test_result_id')
            ->orderBy('column_key')
            ->get();
    }

    /**
     * @return list<string>
     */
    private function scopeColumns(): array
    {
        $columns = [
            'calibration_scope_id',
            'calibration_id',
            'instrument_type_id',
            'test_profile_id',
            'scope_order',
            'remarks',
            'created_at',
        ];

        if ($this->readSchema()->hasColumn('calibration_scope', 'test_profile_version_id')) {
            $columns[] = 'test_profile_version_id';
        }

        if ($this->readSchema()->hasColumn('calibration_scope', 'test_table_snapshot')) {
            $columns[] = 'test_table_snapshot';
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function environmentColumns(): array
    {
        $columns = [
            'calibration_environment_id',
            'calibration_id',
            'created_at',
        ];

        foreach ([
            'temperature_value',
            'temperature_unit',
            'humidity_value',
            'humidity_unit',
            'pressure_value',
            'pressure_unit',
            'remarks',
        ] as $column) {
            if ($this->readSchema()->hasColumn('calibration_environment', $column)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function environmentSnapshotColumns(): array
    {
        return [
            'calibration_id',
            'parameter_id',
            'parameter_code',
            'parameter_name',
            'unit',
            'data_type',
            'requirement_mode',
            'display_order',
            'included_at',
            'inclusion_confirmed',
            'inclusion_reason',
        ];
    }

    /**
     * @return list<string>
     */
    private function activityColumns(): array
    {
        $columns = [
            'calibration_activity_id',
            'calibration_id',
            'activity_type',
            'activity_order',
            'created_at',
        ];

        foreach ([
            'activity_id',
            'activity_name',
            'activity_description',
            'activity_result',
        ] as $column) {
            if ($this->readSchema()->hasColumn('calibration_activity', $column)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function standardUsageColumns(): array
    {
        $columns = [
            'calibration_standard_usage_id',
            'calibration_id',
            'standard_instrument_id',
            'usage_order',
            'usage_purpose',
            'remarks',
            'standard_range',
            'standard_unit',
            'created_at',
        ];

        foreach ([
            'standard_id',
            'snapshot_standard_code',
            'snapshot_instrument_name',
            'snapshot_type_specification',
            'snapshot_serial_number',
        ] as $column) {
            if ($this->readSchema()->hasColumn('calibration_standard_usage', $column)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    private function display(mixed $value): string
    {
        return CalibrationSessionDetailPresenter::display($value);
    }
};
?>

@php
    $isInProgressCalibration = $this->calibrationId > 0
        && (string) $this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS;
    $isCancellationAcknowledgement = $this->cancellationAcknowledgementOpen
        && $this->calibrationId > 0
        && (string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED;
    $isCompletionAcknowledgement = $this->completionAcknowledgementOpen
        && $this->calibrationId > 0
        && (string) $this->currentCalibration()->session_status === Calibration::STATUS_COMPLETED;
    $isOperationalCalibration = $isInProgressCalibration
        || $this->completionAcknowledgementOpen
        || $this->cancellationAcknowledgementOpen;
    $isFinalizedReadOnlyEmptyTestResults = $this->isFinalizedReadOnlyEmptyTestResults();
    $identity = $this->calibrationId > 0
        ? $this->identitySnapshot()
        : $this->reportIdentity();
@endphp

<div
    data-calibration-detail-page
    data-calibration-page-title="{{ $this->calibrationPageTitle }}"
    class="px-4 py-8 sm:px-6 lg:px-10"
    data-component-id="{{ $this->getId() }}"
    data-external-pdf-max-bytes="{{ config('calibration.documents.max_bytes') }}"
    data-calibration-recording-workspace="{{ $isInProgressCalibration ? 'true' : 'false' }}"
    data-calibration-recording-dirty="{{ $isInProgressCalibration && ($hasUnsavedChanges || $this->externalCertificatePdf !== null) ? 'true' : 'false' }}"
    data-calibration-recording-processing="{{ $isInProgressCalibration && $savingCalibrationChanges ? 'true' : 'false' }}"
>
    <main class="mx-auto flex {{ $isOperationalCalibration ? 'max-w-6xl' : 'max-w-[1760px]' }} flex-col gap-6 xl:gap-8">
        @if ($this->calibrationId > 0)
            <div>
                <a href="{{ $this->reportBackUrl !== '' ? $this->reportBackUrl : route('calibrations.index') }}" class="ui-button-outline w-fit gap-2" data-calibration-detail-back>
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                    </svg>
                    {{ $this->returnLabel() }}
                </a>
            </div>
            <header data-calibration-detail-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] p-5 text-white shadow-[0_22px_44px_-28px_rgb(20_38_63/0.8)] sm:p-7">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-100/80">Calibration Session</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">{{ $isOperationalCalibration ? 'Record Calibration' : 'Calibration Detail' }}</h1>
                <p class="mt-4 break-words text-sm text-blue-100/85">
                    {{ $this->identitySnapshot()['name'] }}
                    <span class="text-muted"> · {{ $this->currentCalibration()->calibration_number }}</span>
                </p>
                @if (false)
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <dt class="text-xs font-medium text-muted">Calibration Number</dt>
                        <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-muted">Instrument Type</dt>
                        <dd class="mt-1 font-semibold text-navy">{{ $this->identitySnapshot()['type'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-muted">Calibration Method</dt>
                        <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_method ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-muted">Session Status</dt>
                        <dd class="mt-1 font-semibold text-navy"><x-status-badge :status="$this->sessionStatusLabel()" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-muted">Calibration Date</dt>
                        <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_date?->format('Y-m-d') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-muted">Calibration Due</dt>
                        <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_due?->format('Y-m-d') ?? '—' }}</dd>
                    </div>
                </dl>
                @endif
                <div class="mt-5 h-px bg-white/20" aria-hidden="true"></div>

                <dl class="mt-5 grid gap-5 text-center {{ $isOperationalCalibration ? 'sm:grid-cols-2' : 'sm:grid-cols-3' }} sm:gap-0">
                    <div class="flex min-w-0 flex-col items-center sm:border-r sm:border-white/15 sm:pr-5">
                        <dt class="text-xs font-medium text-blue-100/70">Session Status</dt>
                        <dd class="mt-2"><x-status-badge :status="$this->sessionStatusLabel()" /></dd>
                    </div>
                    <div class="flex min-w-0 flex-col items-center sm:pl-5">
                        <dt class="text-xs font-medium text-blue-100/70">Calibration Method</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-white">{{ $this->currentCalibration()->calibration_method ?: '—' }}</dd>
                    </div>
                    @if (! $isOperationalCalibration)
                    <div class="flex min-w-0 flex-col items-center sm:pl-5">
                        <dt class="text-xs font-medium text-blue-100/70">Current Due Status</dt>
                        <dd class="mt-2">
                            @if ((string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED)
                                <span class="text-sm font-semibold text-white">—</span>
                            @else
                                <x-status-badge :status="$this->status ?? '—'" />
                            @endif
                        </dd>
                    </div>
                    @endif
                </dl>
            </header>

            <section data-calibration-detail-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_1px_2px_rgb(22_49_114/0.06),0_18px_36px_-22px_rgb(22_49_114/0.35)]" aria-labelledby="instrument-information-heading">
                <div class="border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="instrument-information-heading" class="text-base font-semibold tracking-tight text-navy">Instrument Information</h2>
                </div>
                <div class="divide-y divide-line/80 px-5 sm:px-6">
                    @foreach ($isOperationalCalibration ? [
                        [
                            'Instrument Name' => $identity['name'],
                            'Instrument Type' => $identity['type'],
                            'Serial Number' => $identity['serial_number'],
                        ],
                        [
                            'Asset Number' => $identity['asset_number'],
                            'Location' => $identity['location'],
                            'Detail Location' => $identity['detail_location'],
                        ],
                        [
                            'Brand' => $identity['brand'],
                            'Model' => $identity['model'],
                        ],
                    ] : [[
                        'Instrument Name' => $identity['name'],
                        'Instrument Type' => $identity['type'],
                        'Serial Number' => $identity['serial_number'],
                        'Asset Number' => $identity['asset_number'],
                    ], [
                        'Location' => $identity['location'],
                        'Detail Location' => $identity['detail_location'],
                        'Brand' => $identity['brand'],
                        'Model' => $identity['model'],
                    ]] as $identityRow)
                        <dl class="grid gap-x-6 gap-y-0 py-1 {{ $isOperationalCalibration ? 'sm:grid-cols-3' : 'sm:grid-cols-4' }}">
                            @foreach ($identityRow as $label => $value)
                                <div class="min-w-0 px-0 py-3">
                                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">{{ $label }}</dt>
                                    <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endforeach
                </div>
            </section>

            @if ($isOperationalCalibration && $this->isInternalSession())
                <section class="ui-card overflow-hidden" aria-labelledby="calibration-information-heading">
                    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                        <h2 id="calibration-information-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Information</h2>
                        @if ($isInProgressCalibration)
                            <span class="calibration-required-indicator">Required</span>
                        @endif
                    </div>
                    <div class="grid gap-5 px-5 py-5 sm:grid-cols-2 sm:px-6">
                        <div class="min-w-0">
                            <label for="operational-calibration-date" class="ui-label">Calibration Date <span class="text-overdue">*</span></label>
                            @if ($this->canRecordSession())
                                <input id="operational-calibration-date" type="date" wire:model.live="completionDate" class="ui-input" autocomplete="off" data-calibration-recording-pending-input>
                            @else
                                <p class="ui-input bg-slate-50">{{ $completionDate !== '' ? $completionDate : '—' }}</p>
                            @endif
                            @error('completionDate')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="min-w-0">
                            <label for="operational-calibration-due" class="ui-label">Calibration Due <span class="text-overdue">*</span></label>
                            @if ($this->canRecordSession())
                                <input id="operational-calibration-due" type="date" wire:model.live="completionDue" class="ui-input" autocomplete="off" data-calibration-recording-pending-input>
                            @else
                                <p class="ui-input bg-slate-50">{{ $completionDue !== '' ? $completionDue : '—' }}</p>
                            @endif
                            @error('completionDue')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    @if ($this->calibrationDueHint() !== null)
                        <p class="px-5 pb-5 text-xs text-muted sm:px-6">{{ $this->calibrationDueHint() }}</p>
                    @endif
                </section>
            @endif

            @if ($isOperationalCalibration && $this->isExternalSession())
                <section class="ui-card overflow-hidden" aria-labelledby="external-calibration-information-heading">
                    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                        <h2 id="external-calibration-information-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Information</h2>
                        @if ($isInProgressCalibration)
                            <span class="calibration-required-indicator">Required</span>
                        @endif
                    </div>
                    <div class="grid gap-5 px-5 py-5 sm:grid-cols-2 sm:px-6">
                        <div class="min-w-0">
                            <label for="external-operational-calibration-date" class="ui-label">Calibration Date <span class="text-overdue">*</span></label>
                            @if ($this->canRecordSession())
                                <input id="external-operational-calibration-date" type="date" wire:model.live="completionDate" class="ui-input" autocomplete="off" data-calibration-recording-pending-input>
                            @else
                                <p class="ui-input bg-slate-50">{{ $completionDate !== '' ? $completionDate : '—' }}</p>
                            @endif
                            @error('completionDate')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="min-w-0">
                            <label for="external-operational-calibration-due" class="ui-label">Calibration Due <span class="text-overdue">*</span></label>
                            @if ($this->canRecordSession())
                                <input id="external-operational-calibration-due" type="date" wire:model.live="completionDue" class="ui-input" autocomplete="off" data-calibration-recording-pending-input>
                            @else
                                <p class="ui-input bg-slate-50">{{ $completionDue !== '' ? $completionDue : '—' }}</p>
                            @endif
                            @error('completionDue')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    @if ($this->calibrationDueHint() !== null)
                        <p class="px-5 pb-5 text-xs text-muted sm:px-6">{{ $this->calibrationDueHint() }}</p>
                    @endif
                </section>
            @endif
        @endif

        @if ($this->calibrationId === 0)
            <div>
                <a href="{{ $this->reportBackUrl }}" class="ui-button-outline w-fit gap-2" data-calibration-detail-back>
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                    </svg>
                    {{ $this->returnLabel() }}
                </a>
            </div>
            <header data-calibration-detail-header class="overflow-hidden rounded-2xl bg-gradient-to-br from-[#14263F] via-[#1D4E73] to-[#365F83] p-5 text-white shadow-[0_22px_44px_-28px_rgb(20_38_63/0.8)] sm:p-7">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-100/80">Calibration Session</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">Calibration Detail</h1>
                <p class="mt-1 text-sm text-muted">{{ $identity['name'] }} · Report year {{ $this->reportYear }}</p>
            </header>

            <section data-calibration-detail-panel class="overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_1px_2px_rgb(22_49_114/0.06),0_18px_36px_-22px_rgb(22_49_114/0.35)]" aria-labelledby="report-instrument-identity-heading">
                <div class="border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="report-instrument-identity-heading" class="text-base font-semibold tracking-tight text-navy">Instrument Information</h2>
                </div>
                <dl class="instrument-detail-identity-grid grid gap-x-0 gap-y-0 px-5 py-5 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 sm:px-6">
                    @foreach ([
                        'Instrument Name' => $identity['name'],
                        'Instrument Type' => $identity['type'],
                        'Serial Number' => $identity['serial_number'],
                        'Asset Number' => $identity['asset_number'],
                        'Location' => $identity['location'],
                        'Detail Location' => $identity['detail_location'],
                        'Brand' => $identity['brand'],
                        'Model' => $identity['model'],
                    ] as $label => $value)
                        <div class="px-3 py-3">
                            <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">{{ $label }}</dt>
                            <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="report-empty-session-heading">
                <div class="bg-navy px-5 py-4">
                    <h2 id="report-empty-session-heading" class="text-base font-semibold tracking-tight text-white">Calibration Session</h2>
                </div>
                <div class="px-5 py-6">
                    <p class="text-sm text-navy/75">
                        No calibration session is available for this instrument type in {{ $this->reportYear }}.
                    </p>
                </div>
            </section>
        @endif

        @if (false && $this->calibrationId > 0)
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div class="rounded-xl border border-brand/15 bg-brand-soft px-4 py-3">
                    <dt class="text-xs font-medium text-muted">Session Status</dt>
                    <dd class="mt-1 font-semibold text-navy"><x-status-badge :status="$this->sessionStatusLabel()" /></dd>
                </div>
                <div class="rounded-xl border border-brand/15 bg-brand-soft px-4 py-3">
                    <dt class="text-xs font-medium text-muted">Calibration Method</dt>
                    <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_method ?? '—' }}</dd>
                </div>
                <div class="rounded-xl border border-brand/15 bg-brand-soft px-4 py-3">
                    <dt class="text-xs font-medium text-muted">Calibration Number</dt>
                    <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_number }}</dd>
                </div>
            </dl>
        @endif

        @if (($this->calibrationId > 0 || $this->isReportEmpty()) && ! $isOperationalCalibration && $this->canShowCalibrationDetailTabs())
            <nav data-calibration-detail-tabs class="desk-tabs" aria-label="Calibration detail sections">
                <div role="tablist" class="flex min-w-max gap-1">
                <button
                    type="button"
                    class="desk-tab {{ $this->tab === 'detail' ? 'desk-tab-active' : 'desk-tab-inactive' }}"
                    wire:click="selectTab('detail')"
                    aria-selected="{{ $this->tab === 'detail' ? 'true' : 'false' }}"
                >
                    Calibration Detail
                </button>
                @if ($this->canShowCertificateTab())
                    <button
                        type="button"
                        class="desk-tab {{ $this->tab === 'certificate' ? 'desk-tab-active' : 'desk-tab-inactive' }}"
                        wire:click="selectTab('certificate')"
                        aria-selected="{{ $this->tab === 'certificate' ? 'true' : 'false' }}"
                    >
                        Certificate
                    </button>
                @endif
                @if ($this->canShowCalibrationLabel())
                    <button
                        type="button"
                        class="desk-tab {{ $this->tab === 'label' ? 'desk-tab-active' : 'desk-tab-inactive' }}"
                        wire:click="selectTab('label')"
                        aria-selected="{{ $this->tab === 'label' ? 'true' : 'false' }}"
                    >
                        Calibration Label
                    </button>
                @endif
                </div>
            </nav>
        @endif

        <div data-calibration-detail-content class="flex flex-col gap-6">
        @if ($this->isReportEmpty() && $this->tab === 'certificate')
            <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="report-empty-certificate-heading">
                <div class="bg-navy px-5 py-4">
                    <h2 id="report-empty-certificate-heading" class="text-base font-semibold tracking-tight text-white">Certificate</h2>
                </div>
                <p class="px-5 py-6 text-sm text-navy/70">Certificate is not available because no calibration session exists for this report year.</p>
            </section>
        @endif

        @if ($this->calibrationId > 0)
        @if (false)
        <header>
            <a href="{{ $this->reportBackUrl !== '' ? $this->reportBackUrl : route('calibrations.index') }}" class="ui-button-secondary w-fit gap-2 shadow-[0_10px_18px_-14px_rgb(22_49_114/0.9)]">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 6 9 12l6 6" />
                </svg>
                Back to calibrations
            </a>
            <h1 class="mt-4 text-2xl font-semibold tracking-tight text-navy">Calibration Detail</h1>
            <p class="mt-1 text-sm text-muted">
                <a href="{{ route('instruments.show', $this->currentCalibration()->instrument_id) }}" class="font-medium text-navy hover:text-brand">
                    {{ $this->identitySnapshot()['name'] }}
                </a>
                <span class="text-muted"> · {{ $this->currentCalibration()->calibration_number }}</span>
            </p>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <dt class="text-xs font-medium text-muted">Calibration Number</dt>
                    <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_number }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-muted">Instrument Type</dt>
                    <dd class="mt-1 font-semibold text-navy">{{ $this->identitySnapshot()['type'] }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-muted">Calibration Method</dt>
                    <dd class="mt-1 font-semibold text-navy">{{ $this->currentCalibration()->calibration_method ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-muted">Session Status</dt>
                    <dd class="mt-1 font-semibold text-navy"><x-status-badge :status="$this->sessionStatusLabel()" /></dd>
                </div>
            </dl>
        </header>

        <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="instrument-information-heading">
            <div class="bg-navy px-5 py-4">
                <h2 id="instrument-information-heading" class="text-base font-semibold tracking-tight text-white">Instrument Information</h2>
            </div>
            <dl class="grid gap-3 px-5 py-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    'Instrument Name' => $this->identitySnapshot()['name'],
                    'Brand' => $this->identitySnapshot()['brand'],
                    'Instrument Type' => $this->identitySnapshot()['type'],
                    'Model' => $this->identitySnapshot()['model'],
                    'Serial Number' => $this->identitySnapshot()['serial_number'],
                    'Asset Number' => $this->identitySnapshot()['asset_number'],
                ] as $label => $value)
                    <div class="rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)]">
                        <dt class="text-xs font-medium text-muted">{{ $label }}</dt>
                        <dd class="mt-1 text-sm font-semibold text-navy">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
        @endif

        @if (false && $this->tab === 'detail')
        @if ($this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS)
            <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="calibration-dates-heading">
                <div class="bg-navy px-5 py-4">
                    <h2 id="calibration-dates-heading" class="text-base font-semibold tracking-tight text-white">Calibration Dates</h2>
                </div>
                @error('saveDates')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror
                <div class="flex flex-col gap-4 px-5 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="session-calibration-date" class="ui-label">Calibration Date</label>
                            <input id="session-calibration-date" type="date" wire:model.live="completionDate" class="ui-input" autocomplete="off">
                            @error('completionDate') <p class="ui-error mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="session-calibration-due" class="ui-label">Calibration Due</label>
                            <input id="session-calibration-due" type="date" wire:model.live="completionDue" class="ui-input" autocomplete="off">
                            @error('completionDue') <p class="ui-error mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </section>
        @endif

        @if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS)
            <section class="ui-card overflow-hidden" aria-labelledby="calibration-information-heading">
            <div class="border-b border-line/80 bg-white px-5 py-4">
                <h2 id="calibration-information-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Information</h2>
            </div>

            <dl class="grid gap-3 px-5 py-5 sm:grid-cols-2 lg:grid-cols-3">
                <div class="hidden rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)]">
                    <dt class="text-xs font-medium text-muted">Calibration Number</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_number }}</dd>
                </div>
                <div class="hidden rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)]">
                    <dt class="text-xs font-medium text-muted">Session Status</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">
                        <x-status-badge :status="$this->sessionStatusLabel()" />
                    </dd>
                </div>
                <div class="hidden rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)]">
                    <dt class="text-xs font-medium text-muted">Current Due Status</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">
                        @if ($this->status === null)
                            —
                        @else
                            <x-status-badge :status="$this->status" />
                        @endif
                    </dd>
                </div>
                <div class="px-4 py-3">
                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Calibration Date</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_date?->format('Y-m-d') ?? '—' }}</dd>
                </div>
                <div class="px-4 py-3">
                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Calibration Due</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_due?->format('Y-m-d') ?? '—' }}</dd>
                </div>
                <div class="hidden rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)]">
                    <dt class="text-xs font-medium text-muted">Calibration Method</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_method ?? '—' }}</dd>
                </div>
                <div class="px-4 py-3">
                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Action Date</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_date?->format('Y-m-d') ?? '—' }}</dd>
                </div>
                <div class="hidden rounded-xl border border-white/70 bg-[#edf4fa] px-4 py-3 shadow-[inset_0_1px_0_rgb(255_255_255/0.8)] sm:col-span-2 lg:col-span-3">
                    <dt class="text-xs font-medium text-muted">Resume</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->resume ?? '—' }}</dd>
                </div>
            </dl>

                @if ((string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED)
                    <section class="mx-5 mb-5 overflow-hidden rounded-xl border border-[#eed8d8] bg-[#fff7f7]" aria-labelledby="cancellation-details-heading">
                        <div class="flex items-center gap-2 border-b border-[#eed8d8] px-4 py-3">
                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-red-100 text-[#a52d2d]" aria-hidden="true">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <circle cx="12" cy="12" r="8.5" />
                                    <path stroke-linecap="round" d="m9 9 6 6m0-6-6 6" />
                                </svg>
                            </span>
                            <h3 id="cancellation-details-heading" class="text-sm font-semibold text-[#a52d2d]">Cancellation Details</h3>
                        </div>
                        <dl class="divide-y divide-[#eed8d8] px-4">
                            <div class="py-3">
                                <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancellation Reason</dt>
                                <dd class="mt-1 whitespace-pre-line break-words text-sm font-semibold text-navy">{{ $this->currentCalibration()->cancelled_reason ?? '—' }}</dd>
                            </div>
                            <div class="grid gap-3 py-3 sm:grid-cols-2">
                                <div class="min-w-0">
                                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled By</dt>
                                    <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $this->cancellationActorLabel() }}</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled At</dt>
                                    <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $this->cancellationTimestampLabel() }}</dd>
                                </div>
                            </div>
                        </dl>
                    </section>
                @endif
            </section>
        @endif

        @endif
        @if ($this->tab === 'certificate' && $this->canShowCertificateTab() && $this->isInternalSession())
            <section class="ui-card overflow-hidden" aria-labelledby="internal-certificate-heading">
                <div class="border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="internal-certificate-heading" class="text-base font-semibold tracking-tight text-navy">Internal Certificate</h2>
                </div>
                <div class="flex flex-col gap-5 px-5 py-5 sm:px-6 sm:py-6">
                    @if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_COMPLETED)
                        <p class="text-sm text-navy/70">Certificate not available yet.</p>
                    @elseif ($this->currentCalibration()->certificate !== null && filled($this->currentCalibration()->certificate->file_path))
                        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8">
                        <dl class="grid min-w-0 gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:gap-x-8 lg:gap-y-3">
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">Certificate Number</dt>
                                <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $this->currentCalibration()->certificate->certificate_number }}</dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">Issued Date</dt>
                                <dd class="mt-1 text-sm font-semibold text-navy">{{ $this->currentCalibration()->certificate->issued_date?->format('Y-m-d') ?? '—' }}</dd>
                            </div>
                        </dl>
                            <div class="flex flex-wrap gap-2 lg:ml-auto lg:shrink-0">
                            <a href="{{ route('certificates.pdf', ['certificate' => $this->currentCalibration()->certificate->certificate_id]) }}" target="_blank" rel="noopener" class="ui-button-outline certificate-action-outline gap-2 px-3 py-2 text-xs sm:text-sm">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                                    <circle cx="12" cy="12" r="2.5" />
                                </svg>
                                View Full PDF
                            </a>
                            <a href="{{ route('certificates.download', ['certificate' => $this->currentCalibration()->certificate->certificate_id]) }}" class="ui-button-primary certificate-action-primary gap-2 px-3 py-2 text-xs sm:text-sm">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 21h16" />
                                </svg>
                                Download PDF
                            </a>
                            @if (Gate::allows(ApplicationCapability::SessionComplete->value))
                                <form method="POST" action="{{ route('calibrations.certificate.refresh', ['calibration' => $this->currentCalibration()->calibration_id]) }}">
                                    @csrf
                                    <button type="submit" class="ui-button-outline certificate-action-caution gap-2 px-3 py-2 text-xs sm:text-sm" data-certificate-refresh-confirm data-certificate-number="{{ $this->currentCalibration()->certificate->certificate_number }}" data-confirm-message="The current PDF will remain available in revision history.">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M3 21v-5h5" />
                                        </svg>
                                        Update Template
                                    </button>
                                </form>
                            @endif
                            </div>
                        </div>
                        <div class="overflow-hidden rounded-xl border border-line/80 bg-white">
                            <iframe
                                src="{{ route('certificates.pdf', ['certificate' => $this->currentCalibration()->certificate->certificate_id]) }}"
                                title="Internal calibration certificate PDF preview"
                                class="certificate-pdf-preview"
                                loading="lazy"
                            ></iframe>
                            <p class="border-t border-line/80 px-4 py-3 text-xs text-muted">If the PDF preview is unavailable, use View Full PDF.</p>
                        </div>
                    @else
                        <p class="text-sm text-navy/70">Certificate is not available for this completed session.</p>
                        @if (Gate::allows(ApplicationCapability::SessionComplete->value))
                            <form method="POST" action="{{ route('calibrations.certificate.refresh', ['calibration' => $this->currentCalibration()->calibration_id]) }}">
                                @csrf
                                <button type="submit" class="ui-button-primary w-fit items-center gap-2" data-certificate-refresh-confirm data-confirm-message="The certificate will be generated from the completed session snapshots.">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                    </svg>
                                    Generate Certificate
                                </button>
                            </form>
                        @endif
                    @endif
                </div>
            </section>
        @endif

        @if ($this->tab === 'label' && $this->canShowCalibrationLabel())
            <section class="ui-card overflow-hidden" aria-labelledby="calibration-label-heading">
                <div class="border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="calibration-label-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Label</h2>
                </div>
                @if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_COMPLETED)
                    <p class="px-5 py-6 text-sm text-navy/70">Calibration Label is available after this INTERNAL session is completed.</p>
                @else
                    <div class="flex flex-col gap-5 px-5 py-5 sm:px-6 sm:py-6">
                        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8">
                            <dl class="grid min-w-0 gap-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:gap-x-8 lg:gap-y-3">
                                <div class="min-w-0">
                                    <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">Label Size</dt>
                                    <dd class="mt-1 text-sm font-semibold text-navy">70 × 40 mm</dd>
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">Image Specification</dt>
                                    <dd class="mt-1 break-words text-sm font-semibold text-navy">PNG · {{ CalibrationLabelRenderer::WIDTH }} × {{ CalibrationLabelRenderer::HEIGHT }} px · 300 DPI</dd>
                                </div>
                            </dl>
                            <div class="flex flex-wrap gap-2 lg:ml-auto lg:shrink-0">
                                <a href="{{ route('calibrations.label.download', ['calibration' => $this->currentCalibration()->calibration_id]) }}" class="ui-button-outline certificate-action-outline gap-2 px-3 py-2 text-xs sm:text-sm">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 21h16" />
                                    </svg>
                                    Download PNG
                                </a>
                                <a href="{{ route('calibrations.label.print', ['calibration' => $this->currentCalibration()->calibration_id]) }}" target="_blank" rel="noopener" class="ui-button-primary certificate-action-primary gap-2 px-3 py-2 text-xs sm:text-sm">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4h12v5M6 18H4.75A1.75 1.75 0 0 1 3 16.25v-4.5A1.75 1.75 0 0 1 4.75 10h14.5A1.75 1.75 0 0 1 21 11.75v4.5A1.75 1.75 0 0 1 19.25 18H18M6 14h12v7H6v-7Z" />
                                    </svg>
                                    Print Label
                                </a>
                            </div>
                        </div>
                        <div class="flex flex-col items-center gap-3 overflow-auto rounded-xl border border-line/80 bg-[#f8fafc] p-4 sm:p-6">
                            <img
                                src="{{ route('calibrations.label.preview', ['calibration' => $this->currentCalibration()->calibration_id]) }}"
                                alt="Calibration label preview"
                                class="h-auto w-full max-w-[827px]"
                                loading="lazy"
                            >
                            <p class="text-xs font-medium text-muted">Label Preview</p>
                        </div>
                    </div>
                @endif
            </section>
        @endif

        @if ($isOperationalCalibration && $this->canShowExternalVendorSection())
            <section class="ui-card overflow-hidden" aria-labelledby="external-vendor-heading">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="external-vendor-heading" class="text-base font-semibold tracking-tight text-navy">Vendor Information</h2>
                    @if ($isInProgressCalibration)
                        <span class="calibration-required-indicator">Required</span>
                    @endif
                </div>

                @error('saveExternalVendor')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror
                @error('saveExternalChanges')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror

                <div class="flex flex-col gap-4 px-5 py-5 sm:px-6 sm:py-6">
                    @if ($this->canSaveExternalVendor())
                        <div class="flex flex-col gap-4">
                            <div>
                                <label for="external-vendor-name" class="ui-label">External Calibration Vendor <span class="text-overdue">*</span></label>
                            <input id="external-vendor-name" type="text" wire:model="externalVendorName" maxlength="255" class="ui-input" autocomplete="organization" placeholder="Enter calibration vendor or laboratory name" data-calibration-recording-pending-input>
                                <p class="mt-1 text-xs text-muted">Enter the name of the external laboratory that performed the calibration.</p>
                                @error('externalVendorName')
                                    <p class="ui-error mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @else
                        <div>
                            <p class="text-xs font-medium uppercase tracking-[0.1em] text-muted">External Calibration Vendor</p>
                            <p class="mt-1 text-sm font-semibold text-navy">
                                {{ $this->recordedVendorName() ?? 'No vendor recorded' }}
                            </p>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if (($this->tab === 'certificate' || $isOperationalCalibration) && $this->canShowExternalDocumentsSection())
            <section class="ui-card overflow-hidden" aria-labelledby="external-certificate-heading">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4 sm:px-6">
                    <h2 id="external-certificate-heading" class="text-base font-semibold tracking-tight text-navy">External Certificate</h2>
                    @if ($isInProgressCalibration)
                        <span class="calibration-required-indicator">Required</span>
                    @endif
                </div>

                @error('uploadExternalDocument')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror
                @error('removeExternalDocument')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror

                <div class="flex flex-col gap-4 px-5 py-5 sm:px-6">
                    @if ($isOperationalCalibration)
                        <div
                            data-external-pdf-form
                            data-external-pdf-has-active="{{ $this->hasActiveExternalDocument() ? 'true' : 'false' }}"
                            class="flex flex-col gap-4"
                        >
                            @if ($this->activeVendorDocuments() !== [])
                                <ul class="flex flex-col gap-3">
                                    @foreach ($this->activeVendorDocuments() as $document)
                                        <li wire:key="external-operational-document-{{ $document['key'] }}" class="rounded-xl border border-line/80 bg-[#f8fafc] px-4 py-3">
                                            <div class="flex flex-wrap items-center justify-between gap-3">
                                                <div class="flex min-w-0 items-center gap-3">
                                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-soft text-brand" aria-hidden="true">
                                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3V20.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" />
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v3h3" />
                                                        </svg>
                                                    </span>
                                                    <div class="min-w-0">
                                                        <p class="break-words text-sm font-semibold text-navy">{{ $document['filename'] }}</p>
                                                        <p class="mt-1 text-xs text-muted">Uploaded {{ $document['uploaded_at'] }}</p>
                                                    </div>
                                                </div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="rounded-full {{ $isCancellationAcknowledgement || $isCompletionAcknowledgement ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700' }} px-2.5 py-1 text-xs font-medium">
                                                        {{ $isCancellationAcknowledgement || $isCompletionAcknowledgement ? 'Retained in history' : 'Certificate saved' }}
                                                    </span>
                                                    @if (! $isCancellationAcknowledgement && $this->canUploadExternalDocument())
                                                        <button type="button" class="ui-button-outline certificate-action-outline gap-2 px-3 py-2 text-xs sm:text-sm" data-external-pdf-picker>
                                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v10m0 0 3.5-3.5M12 14 8.5 10.5M5 19.25h14A1.25 1.25 0 0 0 20.25 18v-1.5A1.25 1.25 0 0 0 19 15.25H5a1.25 1.25 0 0 0-1.25 1.25V18A1.25 1.25 0 0 0 5 19.25Z" />
                                                            </svg>
                                                            Replace PDF
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                            <p class="mt-3 text-xs text-muted">
                                                {{ $isCancellationAcknowledgement
                                                    ? 'The saved vendor certificate has been retained as part of this cancelled session\'s history.'
                                                    : ($isCompletionAcknowledgement
                                                        ? 'The saved vendor certificate has been retained as part of this completed session\'s history.'
                                                        : 'The certificate will be available in Calibration Detail after completion.') }}
                                            </p>
                                        </li>
                                    @endforeach
                                </ul>
                            @elseif ($isCancellationAcknowledgement)
                                <div class="rounded-xl border border-line/80 bg-slate-50 px-4 py-5 text-center sm:px-5">
                                    <p class="font-medium text-navy">No external certificate recorded</p>
                                    <p class="mt-1 text-sm text-muted">No external certificate was saved before this session was cancelled.</p>
                                </div>
                            @else
                                <div data-external-pdf-empty class="rounded-xl border border-dashed border-brand/35 bg-[#edf4fa] px-4 py-5 sm:px-5">
                                    <div class="flex flex-col items-center gap-3 text-center">
                                        <span class="grid size-11 place-items-center rounded-full bg-brand-soft text-brand" aria-hidden="true">
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 18.25h9a4.25 4.25 0 0 0 .55-8.464A5.25 5.25 0 0 0 6.8 8.25a4 4 0 0 0 .7 7.99Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V11m0 0-2 2m2-2 2 2" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-medium text-navy">Choose a PDF certificate</p>
                                            <p class="mt-1 text-xs text-muted">PDF files only · Maximum {{ number_format((int) config('calibration.documents.max_bytes') / 1024 / 1024, 0) }} MB</p>
                                        </div>
                                        <button type="button" class="calibration-action-primary w-fit" data-external-pdf-picker>
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.75 6.75h5l1.5 2h8A1.75 1.75 0 0 1 21 10.5v7.75A1.75 1.75 0 0 1 19.25 20H4.75A1.75 1.75 0 0 1 3 18.25V8.5A1.75 1.75 0 0 1 4.75 6.75Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14h8" />
                                            </svg>
                                            Choose PDF File
                                        </button>
                                    </div>
                                </div>
                            @endif

                            @if (! $isCancellationAcknowledgement && $this->canUploadExternalDocument())
                                <input
                                    id="external-certificate-pdf"
                                    type="file"
                                    wire:model="externalCertificatePdf"
                                    accept=".pdf,application/pdf"
                                    class="sr-only"
                                    data-external-pdf-input
                                    data-calibration-recording-pending-input
                                >
                                <div wire:ignore class="hidden items-center justify-between gap-3 rounded-xl border border-[#f0dfc5] bg-[#fff8ed] px-4 py-3" data-external-pdf-summary>
                                    <div class="flex min-w-0 items-start gap-3">
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-soft text-brand" aria-hidden="true">
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3V20.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v3h3" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="break-words text-sm font-semibold text-navy" data-external-pdf-name></p>
                                            <p class="mt-1 text-xs text-muted" data-external-pdf-meta></p>
                                            <div class="mt-2 hidden min-w-0" data-external-pdf-progress-container>
                                                <div class="flex items-center justify-between gap-3 text-xs text-muted">
                                                    <span data-external-pdf-progress-label>Preparing PDF...</span>
                                                    <span data-external-pdf-progress-value>0%</span>
                                                </div>
                                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-brand-soft" role="progressbar" aria-label="PDF upload progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-external-pdf-progress>
                                                    <div class="h-full rounded-full bg-brand transition-[width] duration-150 ease-out" data-external-pdf-progress-fill style="width: 0%"></div>
                                                </div>
                                            </div>
                                            <p class="mt-2 hidden text-xs font-medium text-[#85551e]" data-external-pdf-ready>Pending save</p>
                                            <p class="mt-2 text-xs text-muted">The selected certificate will be saved when you click Save Changes.</p>
                                        </div>
                                    </div>
                                    <button type="button" class="calibration-action-danger shrink-0 px-3 py-2" data-external-pdf-remove aria-label="Remove selected PDF">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" /></svg>
                                        <span class="sr-only">Remove selected PDF</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    @else
                    @if ($this->activeVendorDocuments() === [] && ! $this->canUploadExternalDocument())
                        <div class="rounded-xl border border-dashed border-brand/35 bg-[#edf4fa] px-4 py-5 sm:px-5">
                            <div class="flex flex-col items-center gap-3 text-center">
                                <span class="grid size-10 place-items-center rounded-full bg-brand/10 text-brand" aria-hidden="true">
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3V20.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v3h3M8.5 12h7M8.5 15h5" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="font-medium text-navy">Choose a PDF certificate</p>
                                    <p class="mt-1 text-xs text-muted">PDF files only · Maximum {{ number_format((int) config('calibration.documents.max_bytes') / 1024 / 1024, 0) }} MB</p>
                                </div>
                            </div>
                        </div>
                    @else
                        <ul class="flex flex-col gap-3">
                            @foreach ($this->activeVendorDocuments() as $document)
                                <li wire:key="external-document-{{ $document['key'] }}" class="border-b border-line/80 pb-5 last:border-b-0 last:pb-0">
                                    <dl class="grid min-w-0 gap-4 sm:grid-cols-2">
                                        <div class="min-w-0">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">File Name</dt>
                                            <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $document['filename'] }}</dd>
                                        </div>
                                        <div class="min-w-0">
                                            <dt class="text-xs font-semibold uppercase tracking-[0.1em] text-muted">Uploaded Date</dt>
                                            <dd class="mt-1 text-sm font-semibold text-navy">{{ $document['uploaded_at'] }}</dd>
                                        </div>
                                    </dl>

                                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                                        <x-status-badge :status="$document['status']" />
                                        <div class="flex flex-wrap gap-2">
                                        <a
                                            href="{{ route('calibrations.external-documents.view', ['calibration' => $this->currentCalibration()->calibration_id, 'document' => $document['key']]) }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="ui-button-outline certificate-action-outline gap-2 px-3 py-2 text-xs sm:text-sm"
                                        >
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                                                <circle cx="12" cy="12" r="2.5" />
                                            </svg>
                                            View Full PDF
                                        </a>
                                        <a
                                            href="{{ route('calibrations.external-documents.download', ['calibration' => $this->currentCalibration()->calibration_id, 'document' => $document['key']]) }}"
                                            class="ui-button-primary certificate-action-primary gap-2 px-3 py-2 text-xs sm:text-sm"
                                        >
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 21h16" />
                                            </svg>
                                            Download PDF
                                        </a>
                                        </div>
                                    </div>

                                    <div class="mt-4 min-w-0 overflow-hidden rounded-xl border border-line/80 bg-white">
                                        <iframe
                                            src="{{ route('calibrations.external-documents.view', ['calibration' => $this->currentCalibration()->calibration_id, 'document' => $document['key']]) }}"
                                            title="External calibration certificate PDF preview"
                                            class="certificate-pdf-preview"
                                            loading="lazy"
                                        ></iframe>
                                        <p class="border-t border-line/80 px-4 py-3 text-xs text-muted">If the PDF preview is unavailable, use View Full PDF.</p>
                                    </div>

                                    @if ($document['active'] && $this->canRemoveExternalDocument())
                                        <button
                                            type="button"
                                            class="ui-button-danger mt-3 w-fit"
                                            data-external-pdf-remove-document
                                            data-document-id="{{ $document['key'] }}"
                                            data-file-name="{{ $document['filename'] }}"
                                        >
                                            Remove PDF
                                        </button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($this->historicalVendorDocuments() !== [])
                        <div x-data="{ open: false }" class="border-t border-brand/15 pt-4">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-3 text-left text-sm font-semibold text-navy"
                                @click="open = ! open"
                                :aria-expanded="open.toString()"
                                aria-controls="external-document-history"
                            >
                                <span class="flex items-center gap-2">
                                    <span>Document History</span>
                                    <span class="rounded-full bg-brand/10 px-2 py-0.5 text-xs font-medium text-brand">{{ count($this->historicalVendorDocuments()) }}</span>
                                </span>
                                <svg class="size-4 transition-transform duration-200 motion-reduce:transition-none" :class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.51a.75.75 0 0 1-1.08 0l-4.25-4.51a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div
                                id="external-document-history"
                                x-cloak
                                x-show="open"
                                x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
                                x-transition:leave-start="opacity-100 translate-y-0"
                                x-transition:leave-end="opacity-0 -translate-y-1"
                                class="mt-3"
                            >
                                <ul class="flex flex-col gap-3">
                                    @foreach ($this->historicalVendorDocuments() as $document)
                                        <li wire:key="external-document-history-{{ $document['key'] }}" class="rounded-xl border border-brand/10 bg-white/50 px-4 py-3">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <div>
                                                    <p class="text-sm font-semibold text-navy">{{ $document['filename'] }}</p>
                                                    <p class="mt-1 text-xs text-navy/70">Uploaded {{ $document['uploaded_at'] }}</p>
                                                </div>
                                                <span class="rounded-full px-2 py-1 text-xs font-medium {{ $document['removed'] ? 'bg-red-100 text-red-700' : 'bg-navy/10 text-navy' }}">{{ $document['status'] }}</span>
                                            </div>
                                            @if ($document['replaced'])
                                                <p class="mt-2 text-xs text-navy/70">This file was replaced by a later upload.</p>
                                            @elseif ($document['removed'])
                                                <p class="mt-2 text-xs text-navy/70">This file was manually removed and remains available in history.</p>
                                            @endif
                                            <div class="mt-3 flex flex-wrap gap-2">
                                                <a
                                                    href="{{ route('calibrations.external-documents.view', ['calibration' => $this->currentCalibration()->calibration_id, 'document' => $document['key']]) }}"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="ui-button-outline certificate-action-outline gap-2 px-3 py-2 text-xs sm:text-sm"
                                                >
                                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z" />
                                                        <circle cx="12" cy="12" r="2.5" />
                                                    </svg>
                                                     View Full PDF
                                                </a>
                                                <a
                                                    href="{{ route('calibrations.external-documents.download', ['calibration' => $this->currentCalibration()->calibration_id, 'document' => $document['key']]) }}"
                                            class="ui-button-primary certificate-action-primary gap-2 px-3 py-2 text-xs sm:text-sm"
                                                >
                                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 21h16" />
                                                    </svg>
                                                     Download PDF
                                                </a>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    @if ($this->canUploadExternalDocument())
                        <div data-external-pdf-form class="flex flex-col gap-4">
                            <div>
                                <p class="text-sm leading-6 text-muted">Upload the calibration certificate issued by the external laboratory.</p>
                                <div class="mt-3 rounded-xl border border-dashed border-brand/35 bg-[#edf4fa] px-4 py-5">
                                    <div class="flex flex-col items-center gap-3 text-center">
                                        <span class="grid size-11 place-items-center rounded-full bg-brand-soft text-brand">
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 18.25h9a4.25 4.25 0 0 0 .55-8.464A5.25 5.25 0 0 0 6.8 8.25a4 4 0 0 0 .7 7.99Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V11m0 0-2 2m2-2 2 2" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-medium text-navy">Choose a PDF certificate</p>
                                            <p class="mt-1 text-xs text-muted">PDF files only. Maximum size: {{ number_format((int) config('calibration.documents.max_bytes') / 1024 / 1024, 0) }} MB</p>
                                        </div>
                                        <button type="button" class="calibration-action-primary w-fit" data-external-pdf-picker>
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.75 6.75h5l1.5 2h8A1.75 1.75 0 0 1 21 10.5v7.75A1.75 1.75 0 0 1 19.25 20H4.75A1.75 1.75 0 0 1 3 18.25V8.5a1.75 1.75 0 0 1 1.75-1.75Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14h8" />
                                            </svg>
                                            {{ $this->hasActiveExternalDocument() ? 'Replace PDF' : 'Choose PDF File' }}
                                        </button>
                                    </div>
                                    <input
                                        id="external-certificate-pdf"
                                        type="file"
                                        wire:model="externalCertificatePdf"
                                        accept=".pdf,application/pdf"
                                        class="sr-only"
                                        data-external-pdf-input
                                        data-calibration-recording-pending-input
                                    >
                                    <div wire:ignore class="mt-4 hidden items-center justify-between gap-3 rounded-lg border border-brand/15 bg-white px-3 py-3" data-external-pdf-summary>
                                        <div class="flex min-w-0 items-center gap-3">
                                            <svg class="size-5 shrink-0 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3V20.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v3h3" />
                                            </svg>
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-medium text-navy" data-external-pdf-name></p>
                                                <p class="text-xs text-navy/70" data-external-pdf-meta></p>
                                                <div class="mt-2 hidden min-w-0" data-external-pdf-progress-container>
                                                    <div class="flex items-center justify-between gap-3 text-xs text-navy/70">
                                                        <span data-external-pdf-progress-label>Uploading PDF...</span>
                                                        <span data-external-pdf-progress-value>0%</span>
                                                    </div>
                                                    <div
                                                        class="mt-1 h-2 overflow-hidden rounded-full bg-brand-soft"
                                                        role="progressbar"
                                                        aria-label="PDF upload progress"
                                                        aria-valuemin="0"
                                                        aria-valuemax="100"
                                                        aria-valuenow="0"
                                                        data-external-pdf-progress
                                                    >
                                                        <div class="h-full rounded-full bg-brand transition-[width] duration-150 ease-out" data-external-pdf-progress-fill style="width: 0%"></div>
                                                    </div>
                                                </div>
                                                <p class="mt-2 hidden text-xs font-medium text-navy" data-external-pdf-ready>Pending save</p>
                                            </div>
                                        </div>
                                        <button type="button" class="ui-button-secondary shrink-0 px-3 py-2" data-external-pdf-remove aria-label="Remove selected PDF">
                                            <span aria-hidden="true">×</span>
                                            <span class="sr-only">Remove selected PDF</span>
                                        </button>
                                    </div>
                                </div>
                                @error('externalCertificatePdf')
                                    <p class="ui-error mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endif
                    @endif
                </div>
            </section>
        @endif

        @if ((string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED && ! $isCancellationAcknowledgement)
            <section class="overflow-hidden rounded-2xl border border-[#eed8d8] bg-[#fff7f7]" aria-labelledby="cancellation-details-heading">
                <div class="flex items-center gap-3 border-b border-[#eed8d8] px-5 py-4 sm:px-6">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-red-100 text-[#b83232]" aria-hidden="true">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="12" r="8.5" />
                            <path stroke-linecap="round" d="m9 9 6 6m0-6-6 6" />
                        </svg>
                    </span>
                    <h2 id="cancellation-details-heading" class="text-base font-semibold tracking-tight text-[#a52d2d]">Cancellation Details</h2>
                </div>
                <dl class="grid gap-x-6 gap-y-5 px-5 py-5 sm:px-6 lg:grid-cols-[2fr_1fr_1fr] lg:gap-y-0">
                    <div class="min-w-0 lg:pr-6">
                        <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancellation Reason</dt>
                        <dd class="mt-2 whitespace-pre-line break-words text-sm font-semibold leading-6 text-navy">{{ $this->currentCalibration()->cancelled_reason ?? 'â€”' }}</dd>
                    </div>
                    <div class="min-w-0 border-t border-[#eed8d8] pt-5 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                        <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled By</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $this->cancellationActorLabel() }}</dd>
                    </div>
                    <div class="min-w-0 border-t border-[#eed8d8] pt-5 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0">
                        <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled At</dt>
                        <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $this->cancellationTimestampLabel() }}</dd>
                    </div>
                </dl>
            </section>
        @endif

        @if ($this->tab === 'detail')
            <div class="{{ $isOperationalCalibration ? 'flex flex-col gap-6' : 'grid items-start gap-6 xl:grid-cols-2' }}">
            @if ((string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS)
                <section class="ui-card overflow-hidden" aria-labelledby="calibration-information-heading">
                    <div class="border-b border-line/80 bg-white px-5 py-4">
                        <h2 id="calibration-information-heading" class="text-base font-semibold tracking-tight text-navy">Calibration Information</h2>
                    </div>
                    <dl class="divide-y divide-line/80 px-5 py-1">
                        <div class="flex items-center justify-between gap-6 py-3">
                            <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Calibration Date</dt>
                            <dd class="text-right text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_date?->format('Y-m-d') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-6 py-3">
                            <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Calibration Due</dt>
                            <dd class="text-right text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_due?->format('Y-m-d') ?? '—' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-6 py-3">
                            <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Action Date</dt>
                            <dd class="text-right text-sm font-semibold text-navy">{{ $this->currentCalibration()->calibration_date?->format('Y-m-d') ?? '—' }}</dd>
                        </div>
                    </dl>
                    @if (false && (string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED)
                        <section class="mx-5 mb-5 overflow-hidden rounded-xl border border-[#eed8d8] bg-[#fff7f7]" aria-labelledby="legacy-cancellation-details-heading">
                            <div class="flex items-center gap-2 border-b border-[#eed8d8] px-4 py-3">
                                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-red-100 text-[#a52d2d]" aria-hidden="true">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <circle cx="12" cy="12" r="8.5" />
                                        <path stroke-linecap="round" d="m9 9 6 6m0-6-6 6" />
                                    </svg>
                                </span>
                                <h3 id="legacy-cancellation-details-heading" class="text-sm font-semibold text-[#a52d2d]">Cancellation Details</h3>
                            </div>
                            <dl class="divide-y divide-[#eed8d8] px-4">
                                <div class="py-3">
                                    <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancellation Reason</dt>
                                    <dd class="mt-1 whitespace-pre-line break-words text-sm font-semibold text-navy">{{ $this->currentCalibration()->cancelled_reason ?? '—' }}</dd>
                                </div>
                                <div class="grid gap-3 py-3 sm:grid-cols-2">
                                    <div class="min-w-0">
                                        <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled By</dt>
                                        <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $this->cancellationActorLabel() }}</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">Cancelled At</dt>
                                        <dd class="mt-1 break-words text-sm font-semibold text-navy">{{ $this->cancellationTimestampLabel() }}</dd>
                                    </div>
                                </div>
                            </dl>
                        </section>
                    @endif
                </section>
            @endif

            @if ($this->isExternalSession() && (string) $this->currentCalibration()->session_status !== Calibration::STATUS_IN_PROGRESS)
                <section class="ui-card overflow-hidden" aria-labelledby="finalized-external-vendor-heading">
                    <div class="border-b border-line/80 bg-white px-5 py-4">
                        <h2 id="finalized-external-vendor-heading" class="text-base font-semibold tracking-tight text-navy">Vendor Information</h2>
                    </div>
                    <dl class="px-5 py-4">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-[0.1em] text-muted">External Calibration Vendor</dt>
                            <dd class="mt-2 break-words text-sm font-semibold text-navy">{{ $this->recordedVendorName() ?? '—' }}</dd>
                        </div>
                    </dl>
                </section>
            @endif

        @if (false && $this->requirementModes() !== [])
            <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]" aria-labelledby="requirement-modes-heading">
                <div class="bg-navy px-5 py-4">
                    <h2 id="requirement-modes-heading" class="text-base font-semibold tracking-tight text-white">Requirement Modes</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="ui-table">
                        <thead class="bg-navy text-xs font-medium text-white">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-medium">Category</th>
                                <th scope="col" class="px-5 py-3 font-medium">Frozen</th>
                                <th scope="col" class="px-5 py-3 font-medium">Resolved</th>
                                <th scope="col" class="px-5 py-3 font-medium">Effective</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/70">
                            @foreach ($this->requirementModes() as $requirement)
                                <tr wire:key="requirement-mode-{{ $requirement['category'] }}" class="odd:bg-[#d6e4f0] even:bg-[#c5d8ec]">
                                    <td class="px-5 py-3.5 font-medium text-navy">{{ $requirement['category'] }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ $requirement['frozen'] }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ $requirement['resolved'] }}</td>
                                    <td class="px-5 py-3.5 text-navy">{{ $requirement['effective'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if (! $this->isExternalSession())
            <section class="ui-card overflow-hidden" aria-labelledby="environment-heading">
            <div class="flex items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4">
                <h2 id="environment-heading" class="text-base font-semibold tracking-tight text-navy">Environment</h2>
                @if ($isInProgressCalibration)
                    <span class="calibration-required-indicator">Required</span>
                @endif
            </div>

            @if ($this->hasCanonicalEnvironmentSnapshots())
                @if ($environmentStatus !== null)
                    <p class="px-5 pt-5 text-sm text-navy">{{ $environmentStatus }}</p>
                @endif

                @error('saveEnvironmentMeasurement')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror

                @if (false && $this->canShowEnvironmentResolveControl())
                    <form wire:submit="resolveEnvironmentRequirement" class="flex flex-col gap-4 px-5 py-5">
                        <p class="text-sm text-navy/70">The environment requirement is not configured. Choose required or optional before recording measurements.</p>
                        <div>
                            <label for="environment-resolved-mode" class="ui-label">Resolved Mode</label>
                            <select id="environment-resolved-mode" wire:model="environmentResolvedMode" class="ui-input">
                                <option value="">Select a mode</option>
                                <option value="{{ InstrumentTypeRequirement::MODE_REQUIRED }}">required</option>
                                <option value="{{ InstrumentTypeRequirement::MODE_OPTIONAL }}">optional</option>
                            </select>
                            @error('environmentResolvedMode')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="environment-resolution-reason" class="ui-label">Reason</label>
                            <textarea id="environment-resolution-reason" wire:model="environmentResolutionReason" rows="3" class="ui-input"></textarea>
                            @error('environmentResolutionReason')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <button
                            type="submit"
                            class="calibration-action-primary w-fit"
                            wire:loading.attr="disabled"
                            wire:target="resolveEnvironmentRequirement"
                        >
                            Apply Environment Mode
                        </button>
                    </form>
                @endif

                @if ($this->recordedEnvironmentParameters() === [])
                    <p class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                        No environment parameters frozen for this session.
                    </p>
                @else
                    @if ($isOperationalCalibration && $this->canEditEnvironmentMeasurements())
                    <div class="grid gap-5 px-5 py-5 sm:grid-cols-2">
                        @foreach ($this->recordedEnvironmentParameters() as $parameter)
                            <div wire:key="environment-form-parameter-{{ $parameter['key'] }}" class="min-w-0">
                                <label for="environment-input-{{ $parameter['key'] }}" class="ui-label">
                                    {{ $parameter['name'] }}
                                    @if ($parameter['required'])<span class="text-overdue">*</span>@endif
                                </label>
                                <div class="flex overflow-hidden rounded-lg border border-brand/20 bg-white focus-within:border-navy focus-within:ring-2 focus-within:ring-navy/15">
                                    <input
                                        id="environment-input-{{ $parameter['key'] }}"
                                        type="text"
                                        wire:model="environmentInputs.{{ $parameter['key'] }}"
                                        data-calibration-recording-pending-input
                                        class="ui-input min-w-0 flex-1 rounded-none border-0 focus:border-transparent focus:ring-0"
                                        autocomplete="off"
                                    >
                                    @if (str_contains(strtolower($parameter['name']), 'temperature'))
                                        <span class="flex shrink-0 items-center border-l border-brand/15 bg-brand-soft px-3 text-sm text-navy/70">°C</span>
                                    @elseif (str_contains(strtolower($parameter['name']), 'humidity'))
                                        <span class="flex shrink-0 items-center border-l border-brand/15 bg-brand-soft px-3 text-sm text-navy/70">{{ $parameter['unit'] }}</span>
                                    @elseif ($parameter['unit'] !== '—')
                                        <span class="flex shrink-0 items-center border-l border-brand/15 bg-brand-soft px-3 text-sm text-navy/70">{{ $parameter['unit'] }}</span>
                                    @endif
                                </div>
                                @error('environmentInputs.'.$parameter['key'])
                                    <p class="ui-error">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                    @elseif ($this->canEditEnvironmentMeasurements())
                    <div class="overflow-x-auto">
                        <table class="management-table">
                            <thead>
                                <tr>
                                    <th scope="col">Parameter</th>
                                    <th scope="col" class="text-right">Measurement</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->recordedEnvironmentParameters() as $parameter)
                                    <tr wire:key="environment-parameter-{{ $parameter['key'] }}">
                                        <td class="font-medium">{{ $parameter['name'] }}</td>
                                        @if ($this->canEditEnvironmentMeasurements())
                                            <td class="text-right">
                                                <div class="flex flex-col items-end gap-2">
                                                    <div class="flex w-full items-center justify-end gap-2">
                                                        <input
                                                            id="environment-input-{{ $parameter['key'] }}"
                                                            type="text"
                                                                wire:model="environmentInputs.{{ $parameter['key'] }}"
                                                                data-calibration-recording-pending-input
                                                            class="ui-input min-w-0"
                                                            autocomplete="off"
                                                        >
                                                        @if (str_contains(strtolower($parameter['name']), 'temperature'))
                                                            <span class="shrink-0 text-sm text-muted">°C</span>
                                                        @elseif (str_contains(strtolower($parameter['name']), 'humidity'))
                                                            <span class="shrink-0 text-sm text-muted">{{ $parameter['unit'] }}</span>
                                                        @elseif ($parameter['unit'] !== 'â€”')
                                                            <span class="shrink-0 text-sm text-muted">{{ $parameter['unit'] }}</span>
                                                        @endif
                                                    </div>
                                                    @if ($environmentStatusKey === (string) $parameter['key'] && $environmentStatus !== null)
                                                        <p class="text-xs text-navy">{{ $environmentStatus }}</p>
                                                    @endif
                                                    @error('environmentInputs.'.$parameter['key'])
                                                        <p class="ui-error">{{ $message }}</p>
                                                    @enderror
                                                </div>
                                            </td>
                                        @else
                                            <td class="text-right font-semibold text-navy">
                                                @if ($parameter['has_value'])
                                                    @if (str_contains(strtolower($parameter['name']), 'temperature'))
                                                        {{ $parameter['value'] }}&#176;C
                                                    @elseif (str_contains(strtolower($parameter['name']), 'humidity'))
                                                        {{ $parameter['value'] }}{{ $parameter['unit'] }}
                                                    @else
                                                        {{ $parameter['value'] }}{{ $parameter['unit'] !== '—' ? ' '.$parameter['unit'] : '' }}
                                                    @endif
                                                @else
                                                    {{ $parameter['value'] }}
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                        <dl class="divide-y divide-line/80 px-5 py-1">
                            @foreach ($this->recordedEnvironmentParameters() as $parameter)
                                <div wire:key="environment-read-only-{{ $parameter['key'] }}" class="flex items-center justify-between gap-6 py-3">
                                    <dt class="min-w-0 text-sm font-medium text-muted">{{ $parameter['name'] }}</dt>
                                    <dd class="text-right text-sm font-semibold tabular-nums text-navy">
                                        @if ($parameter['has_value'])
                                            @if (str_contains(strtolower($parameter['name']), 'temperature'))
                                                {{ $parameter['value'] }}&#176;C
                                            @elseif (str_contains(strtolower($parameter['name']), 'humidity'))
                                                {{ $parameter['value'] }}{{ $parameter['unit'] }}
                                            @else
                                                {{ $parameter['value'] }}{{ $parameter['unit'] !== 'â€”' ? ' '.$parameter['unit'] : '' }}
                                            @endif
                                        @else
                                            {{ $parameter['value'] }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                @endif
            @elseif ($this->canShowLegacyEnvironment())
                @if ($this->currentCalibration()->environment)
                    <dl class="grid gap-x-6 gap-y-5 px-5 py-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Temperature</dt>
                            <dd class="mt-1 text-sm">
                                @if (is_null($this->currentCalibration()->environment->temperature_value))
                                    —
                                @else
                                    {{ $this->currentCalibration()->environment->temperature_value }}{{ filled($this->currentCalibration()->environment->temperature_unit) ? ' '.$this->currentCalibration()->environment->temperature_unit : '' }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Humidity</dt>
                            <dd class="mt-1 text-sm">
                                @if (is_null($this->currentCalibration()->environment->humidity_value))
                                    —
                                @else
                                    {{ $this->currentCalibration()->environment->humidity_value }}{{ filled($this->currentCalibration()->environment->humidity_unit) ? ' '.$this->currentCalibration()->environment->humidity_unit : '' }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Pressure</dt>
                            <dd class="mt-1 text-sm">
                                @if (is_null($this->currentCalibration()->environment->pressure_value))
                                    —
                                @else
                                    {{ $this->currentCalibration()->environment->pressure_value }}{{ filled($this->currentCalibration()->environment->pressure_unit) ? ' '.$this->currentCalibration()->environment->pressure_unit : '' }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Remarks</dt>
                            <dd class="mt-1 text-sm">{{ $this->currentCalibration()->environment->remarks ?? '—' }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                        No environment data found.
                    </p>
                @endif
            @endif
            </section>
            </div>

            @if ($this->isExternalSession() && (string) $this->currentCalibration()->session_status === Calibration::STATUS_CANCELLED)
                @php
                    $retainedExternalDocument = $this->retainedVendorDocument();
                @endphp
                <section class="ui-card overflow-hidden" aria-labelledby="finalized-external-certificate-heading">
                    <div class="border-b border-line/80 bg-white px-5 py-4">
                        <h2 id="finalized-external-certificate-heading" class="text-base font-semibold tracking-tight text-navy">External Certificate</h2>
                    </div>
                    <div class="px-5 py-5 sm:px-6">
                        @if ($retainedExternalDocument !== null)
                            <div class="rounded-xl border border-line/80 bg-[#f8fafc] px-4 py-3">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-brand-soft text-brand" aria-hidden="true">
                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3V20.25H7A1.25 1.25 0 0 1 5.75 19V5A1.25 1.25 0 0 1 7 3.75Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v3h3" />
                                        </svg>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm font-semibold text-navy">{{ $retainedExternalDocument['filename'] }}</p>
                                        <p class="mt-1 text-xs text-muted">Uploaded {{ $retainedExternalDocument['uploaded_at'] }}</p>
                                    </div>
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">Retained in history</span>
                                </div>
                                <p class="mt-3 text-xs text-muted">The saved vendor certificate has been retained as part of this cancelled session's history.</p>
                            </div>
                        @else
                            <div class="rounded-xl border border-line/80 bg-slate-50 px-4 py-5 text-center">
                                <p class="font-medium text-navy">No external certificate recorded.</p>
                                <p class="mt-1 text-sm text-muted">No external certificate was saved before this session was cancelled.</p>
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            @php
                $recordedActivities = $this->canEditActivities()
                    ? $this->displayedActivitiesForForm()
                    : $this->recordedActivities();
                $activityCount = count($recordedActivities);
            @endphp

            <section class="ui-card overflow-hidden" aria-labelledby="activity-heading">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4">
                <h2 id="activity-heading" class="text-base font-semibold tracking-tight text-navy">Activity</h2>
                @if ($this->canEditActivities())
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <span class="calibration-required-indicator">Required</span>
                        <button type="button" class="calibration-action-primary shrink-0" wire:click="openAddActivityModal">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                            Add Activity
                        </button>
                    </div>
                @elseif ($isInProgressCalibration && $this->isInternalSession())
                    <span class="calibration-required-indicator">Required</span>
                @endif
            </div>

            @error('saveActivities')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('addActivity')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('removeActivity')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @if ($activityCount === 0)
                <p class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                    No activities recorded.
                </p>
            @else
                <ul class="divide-y divide-line/80 px-5 text-sm text-navy">
                    @foreach ($recordedActivities as $recordedActivity)
                                <li wire:key="calibration-activity-{{ $recordedActivity['key'] }}" class="flex min-w-0 items-center justify-between gap-4 py-3">
                                    <span class="flex min-w-0 items-start gap-2 font-medium">
                                        <svg class="mt-0.5 size-4 shrink-0 text-navy/50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" />
                                        </svg>
                                        <span class="break-words">{{ $recordedActivity['name'] }}</span>
                                    </span>
                                    @if ($this->canEditActivities())
                                        <button
                                            type="button"
                                            class="calibration-action-danger w-fit items-center gap-2"
                                            wire:click="askToRemoveActivity({{ $recordedActivity['key'] }})"
                                        >
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m9.5 14.5-1.25 1.25a3 3 0 0 1-4.25-4.25l2.25-2.25a3 3 0 0 1 4.25 0M14.5 9.5l1.25-1.25a3 3 0 0 1 4.25 4.25l-2.25 2.25a3 3 0 0 1-4.25 0M8.5 15.5l7-7" />
                                            </svg>
                                            Remove
                                        </button>
                                    @endif
                                </li>
                    @endforeach
                </ul>
            @endif

            @if ($this->canOfferActivityCandidates())
                <div
                    x-data="{ addingActivities: $wire.entangle('addingActivities') }"
                    x-cloak
                    x-show="addingActivities"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-[160ms]"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-navy/40 px-4 motion-reduce:transition-none"
                    role="presentation"
                    x-on:click.self="$wire.closeAddActivityModal()"
                >
                    <div
                        x-show="addingActivities"
                        x-transition:enter="transition ease-out duration-[220ms]"
                        x-transition:enter-start="translate-y-2 opacity-0"
                        x-transition:enter-end="translate-y-0 opacity-100"
                        x-transition:leave="transition ease-in duration-[160ms]"
                        x-transition:leave-start="translate-y-0 opacity-100"
                        x-transition:leave-end="translate-y-2 opacity-0"
                        class="flex max-h-[80vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)] motion-reduce:transition-none"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="add-activity-heading"
                        aria-describedby="add-activity-description"
                        x-on:click.stop
                    >
                        <x-modal-header icon="clipboard-list" variant="light">
                            <x-slot:title>
                                <h3 id="add-activity-heading" class="text-base font-semibold text-navy">Add Activity</h3>
                            </x-slot:title>
                            <x-slot:subtitle>
                                <p id="add-activity-description" class="mt-1 text-sm text-muted">Select activities performed during calibration.</p>
                            </x-slot:subtitle>
                            <x-slot:close>
                                <button
                                    type="button"
                                    class="grid size-9 shrink-0 place-items-center rounded-lg text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none"
                                    wire:click="closeAddActivityModal"
                                    aria-label="Close Add Activity"
                                    title="Close"
                                >
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                                    </svg>
                                </button>
                            </x-slot:close>
                        </x-modal-header>
                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5">
                            <div>
                                <label for="activity-search" class="ui-label">Search Activity</label>
                                <input
                                    id="activity-search"
                                    type="search"
                                    wire:model.live="activitySearch"
                                    class="ui-input"
                                    placeholder="Search by activity name"
                                    autocomplete="off"
                                >
                            </div>
                            <div class="mt-6 flex items-center justify-between gap-3">
                                <h4 class="text-sm font-semibold text-navy">Available Activities</h4>
                                <span class="text-xs font-medium text-muted">{{ count($modalActivityIds) }} selected</span>
                            </div>
                            @if ($this->candidateActivities() === [])
                                <p class="mt-3 rounded-xl border border-line/70 bg-[#f6f9fc] px-4 py-4 text-center text-sm text-muted">No activities found.</p>
                            @else
                                <fieldset class="mt-3 overflow-hidden rounded-xl border border-line/80">
                                    <legend class="sr-only">Available Activities</legend>
                                    @foreach ($this->candidateActivities() as $activity)
                                        <label wire:key="activity-option-{{ $activity['activity_id'] }}" class="flex cursor-pointer items-start gap-3 border-b border-line/70 px-4 py-3.5 text-sm text-navy transition last:border-b-0 has-[:checked]:bg-[#edf4fa] hover:bg-[#f6f9fc] focus-within:bg-[#edf4fa] motion-reduce:transition-none">
                                            <input
                                                type="checkbox"
                                                wire:model.live="modalActivityIds"
                                                value="{{ $activity['activity_id'] }}"
                                                class="mt-0.5 size-4 rounded border-line text-brand focus:ring-brand"
                                            >
                                            <span class="min-w-0 break-words font-medium">{{ $activity['activity_name'] }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                            @endif
                            @error('modalActivityIds')
                                <p class="ui-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                                <button type="button" class="ui-button-secondary w-fit" wire:click="closeAddActivityModal">
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    class="calibration-action-primary w-fit"
                                    wire:click="addSelectedActivities"
                                    wire:loading.attr="disabled"
                                    wire:target="addSelectedActivities"
                                    @disabled(count($modalActivityIds) === 0)
                                >
                                    Add Selected Activities
                                </button>
                            </div>
                        </div>
                    </div>
            @endif
            </section>

            <section class="ui-card overflow-hidden" aria-labelledby="standard-used-heading">
            @php
                $standardRows = $this->canPreviewAssignedStandards()
                    ? $this->displayedStandards()
                    : $this->recordedStandards();
                $standardCount = count($standardRows);
                $canReorderDraftStandards = $this->canEditStandardUsages()
                    && $standardCount > 1
                    && collect($standardRows)->every(fn (array $row): bool => (int) ($row['standard_id'] ?? 0) > 0);
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line/80 bg-white px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    <h2 id="standard-used-heading" class="text-base font-semibold tracking-tight text-navy">Standards Used</h2>
                </div>
                @if ($this->canEditStandardUsages())
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <span class="text-xs font-medium text-muted">{{ $standardCount }} {{ $standardCount === 1 ? 'standard used' : 'standards used' }}</span>
                        @if ($isInProgressCalibration && $this->isInternalSession())
                            <span class="calibration-required-indicator">Required</span>
                        @endif
                        <button type="button" class="calibration-action-primary shrink-0" wire:click="openAddStandardModal">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                            Add Standard
                        </button>
                    </div>
                @else
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <span class="text-xs font-medium text-muted">{{ $standardCount }} {{ $standardCount === 1 ? 'standard used' : 'standards used' }}</span>
                        @if ($isInProgressCalibration && $this->isInternalSession())
                            <span class="calibration-required-indicator">Required</span>
                        @endif
                    </div>
                @endif
            </div>

            @error('saveStandards')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('addSelectedStandards')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('addStandardUsage')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('removeStandardUsage')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('removeDraftStandard')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            @error('draftStandardIds')
                <p class="ui-error px-5 pt-5">{{ $message }}</p>
            @enderror

            <div class="overflow-x-auto">
                <table class="management-table" @if ($canReorderDraftStandards) data-session-standard-sort-list data-component-id="{{ $this->getId() }}" @endif>
                    <thead>
                        <tr>
                            @if ($canReorderDraftStandards)
                                <th scope="col" class="w-16 whitespace-nowrap px-4 py-3"><span class="sr-only">Reorder</span></th>
                            @endif
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Standard Instrument</th>
                            <th scope="col" class="hidden whitespace-nowrap px-4 py-3">Standard Code</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Type / Specification</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Serial Number</th>
                            @if ($this->canEditStandardUsages())
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($standardRows as $standardUsage)
                            <tr wire:key="standard-usage-{{ $standardUsage['key'] }}" @if ($canReorderDraftStandards) data-session-standard-sort-item data-standard-id="{{ $standardUsage['standard_id'] }}" @endif>
                                @if ($canReorderDraftStandards)
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center gap-1">
                                            <span
                                                draggable="true"
                                                data-standard-sort-handle
                                                class="inline-flex cursor-grab touch-none select-none rounded-md px-2 py-1 text-lg leading-none text-muted transition hover:bg-slate-100 hover:text-navy active:cursor-grabbing motion-reduce:transition-none"
                                                aria-label="Drag to reorder {{ $standardUsage['name'] }}"
                                                title="Drag to reorder"
                                            >⋮⋮</span>
                                            <span class="sr-only">Use the Move up and Move down controls for keyboard or touch reordering.</span>
                                            <button type="button" wire:click="moveDraftStandard({{ $standardUsage['standard_id'] }}, -1)" class="management-action px-2 py-1" aria-label="Move {{ $standardUsage['name'] }} up">↑</button>
                                            <button type="button" wire:click="moveDraftStandard({{ $standardUsage['standard_id'] }}, 1)" class="management-action px-2 py-1" aria-label="Move {{ $standardUsage['name'] }} down">↓</button>
                                        </div>
                                    </td>
                                @endif
                                <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $standardUsage['name'] }}</td>
                                <td class="hidden whitespace-nowrap px-4 py-3">{{ $standardUsage['code'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $standardUsage['type'] }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $standardUsage['serial_number'] }}</td>
                                @if ($this->canEditStandardUsages())
                                    <td class="px-4 py-3">
                                        <button
                                            type="button"
                                            class="calibration-action-danger w-fit items-center gap-2"
                                            wire:click="askToRemoveDraftStandard({{ $standardUsage['standard_id'] }})"
                                            wire:loading.attr="disabled"
                                            wire:target="askToRemoveDraftStandard({{ $standardUsage['standard_id'] }})"
                                        >
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m9.5 14.5-1.25 1.25a3 3 0 0 1-4.25-4.25l2.25-2.25a3 3 0 0 1 4.25 0M14.5 9.5l1.25-1.25a3 3 0 0 1 4.25 4.25l-2.25 2.25a3 3 0 0 1-4.25 0M8.5 15.5l7-7" />
                                            </svg>
                                            Remove
                                        </button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $this->canEditStandardUsages() ? 4 : 3 }}" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                                    No standards used.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($this->canOfferStandardCandidates())
                <div
                    x-data="{ addingStandards: $wire.entangle('addingStandards') }"
                    x-cloak
                    x-show="addingStandards"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-[160ms]"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-navy/40 px-4 motion-reduce:transition-none"
                    role="presentation"
                    x-on:click.self="$wire.closeAddStandardModal()"
                >
                    <div
                        x-show="addingStandards"
                        x-transition:enter="transition ease-out duration-[220ms]"
                        x-transition:enter-start="translate-y-2 opacity-0"
                        x-transition:enter-end="translate-y-0 opacity-100"
                        x-transition:leave="transition ease-in duration-[160ms]"
                        x-transition:leave-start="translate-y-0 opacity-100"
                        x-transition:leave-end="translate-y-2 opacity-0"
                        class="flex max-h-[80vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-line/80 bg-white shadow-[0_20px_50px_rgba(15,39,64,0.16)] motion-reduce:transition-none"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="add-standard-heading"
                        aria-describedby="add-standard-description"
                        x-on:click.stop
                    >
                        <x-modal-header icon="layers" variant="light">
                            <x-slot:title>
                                <h3 id="add-standard-heading" class="text-base font-semibold text-navy">Add Standard</h3>
                            </x-slot:title>
                            <x-slot:subtitle>
                                <p id="add-standard-description" class="mt-1 text-sm text-muted">Select standards used during calibration.</p>
                            </x-slot:subtitle>
                            <x-slot:close>
                                <button
                                    type="button"
                                    class="grid size-9 shrink-0 place-items-center rounded-lg text-muted transition hover:bg-slate-100 hover:text-navy focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none"
                                    wire:click="closeAddStandardModal"
                                    aria-label="Close Add Standard"
                                    title="Close"
                                >
                                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                                    </svg>
                                </button>
                            </x-slot:close>
                        </x-modal-header>
                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5">
                            <div>
                                <label for="standard-search" class="ui-label">Search Standard</label>
                                <input
                                    id="standard-search"
                                    type="search"
                                    wire:model.live="standardSearch"
                                    class="ui-input"
                                    placeholder="Name, type / specification, or serial number"
                                    autocomplete="off"
                                >
                            </div>
                            <div class="mt-6 flex items-center justify-between gap-3">
                                <h4 class="text-sm font-semibold text-navy">Available Standards</h4>
                                <span class="text-xs font-medium text-muted">{{ count($modalStandardIds) }} selected</span>
                            </div>
                            @if ($this->searchableStandards() === [])
                                <p class="mt-3 rounded-xl border border-line/70 bg-[#f6f9fc] px-4 py-4 text-center text-sm text-muted">No standards found.</p>
                            @else
                                <fieldset class="mt-3 overflow-hidden rounded-xl border border-line/80">
                                    <legend class="sr-only">Available Standards</legend>
                                    <div class="grid grid-cols-[auto_minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)] gap-3 bg-[#edf4fa] px-4 py-3 text-xs font-semibold uppercase tracking-[0.08em] text-muted">
                                        <span class="sr-only">Select</span>
                                        <span>Standard Instrument</span>
                                        <span>Type / Specification</span>
                                        <span>Serial Number</span>
                                    </div>
                                    @foreach ($this->searchableStandards() as $candidate)
                                        <label wire:key="standard-option-{{ $candidate['standard_id'] }}" class="grid cursor-pointer grid-cols-[auto_minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)] items-start gap-3 border-b border-line/70 px-4 py-3.5 text-sm text-navy transition last:border-b-0 has-[:checked]:bg-[#edf4fa] hover:bg-[#f6f9fc] focus-within:bg-[#edf4fa] motion-reduce:transition-none">
                                            <input
                                                type="checkbox"
                                                wire:model.live="modalStandardIds"
                                                value="{{ $candidate['standard_id'] }}"
                                                class="mt-0.5 size-4 rounded border-line text-brand focus:ring-brand"
                                            >
                                            <span class="min-w-0 break-words font-medium">{{ $candidate['instrument_name'] }}</span>
                                            <span class="min-w-0 break-words text-muted">{{ $candidate['type_specification'] !== '' ? $candidate['type_specification'] : '—' }}</span>
                                            <span class="min-w-0 break-words text-muted">{{ $candidate['serial_number'] !== '' ? $candidate['serial_number'] : '—' }}</span>
                                            <span class="hidden">
                                                {{ $candidate['instrument_name'] }}
                                                @if ($candidate['type_specification'] !== '')
                                                    · {{ $candidate['type_specification'] }}
                                                @endif
                                                @if ($candidate['serial_number'] !== '')
                                                    · {{ $candidate['serial_number'] }}
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                </fieldset>
                            @endif
                            @error('modalStandardIds')
                                <p class="ui-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-line/80 bg-white px-5 py-4">
                                <button type="button" class="ui-button-secondary w-fit" wire:click="closeAddStandardModal">
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    class="calibration-action-primary w-fit"
                                    wire:click="addSelectedStandards"
                                    wire:loading.attr="disabled"
                                    wire:target="addSelectedStandards"
                                    @disabled(count($modalStandardIds) === 0)
                                >
                                    Add Selected Standards
                                </button>
                            </div>
                        </div>
                    </div>
            @endif
            </section>
        @else
            </div>
        @endif

        @if ($this->testComponents['state'] !== 'hidden' || $isFinalizedReadOnlyEmptyTestResults)
            <section class="ui-card overflow-hidden" aria-labelledby="test-components-heading">
                <div class="border-b border-line/80 bg-white px-5 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="test-components-heading" class="text-base font-semibold tracking-tight text-navy">{{ $isFinalizedReadOnlyEmptyTestResults || ! $isOperationalCalibration ? 'Test Results' : 'Test Components' }}</h2>
                        @if ($isInProgressCalibration && $this->isInternalSession() && ! $isFinalizedReadOnlyEmptyTestResults)
                            <span class="calibration-required-indicator">Required</span>
                        @endif
                    </div>
                </div>

                @error('pinTestTables')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror

                @error('recoverTemplateValues')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror

                @if (false && $this->canShowResolveControl())
                    <form wire:submit="resolveTestProfileRequirement" class="flex flex-col gap-4 px-5 py-5">
                        <p class="text-sm text-navy/70">The test profile requirement is not configured. Choose required or optional before pinning Test Tables.</p>
                        <div>
                            <label for="resolved-mode" class="ui-label">Resolved Mode</label>
                            <select id="resolved-mode" wire:model="resolvedMode" class="ui-input">
                                <option value="">Select a mode</option>
                                <option value="{{ InstrumentTypeRequirement::MODE_REQUIRED }}">required</option>
                                <option value="{{ InstrumentTypeRequirement::MODE_OPTIONAL }}">optional</option>
                            </select>
                            @error('resolvedMode')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="resolution-reason" class="ui-label">Reason</label>
                            <textarea id="resolution-reason" wire:model="resolutionReason" rows="3" class="ui-input"></textarea>
                            @error('resolutionReason')
                                <p class="ui-error mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                        <button
                            type="submit"
                            class="ui-button-primary w-fit"
                            wire:loading.attr="disabled"
                            wire:target="resolveTestProfileRequirement"
                        >
                            Resolve Requirement
                        </button>
                    </form>
                @endif

                @if ($isFinalizedReadOnlyEmptyTestResults)
                    <div class="flex flex-col items-center gap-3 px-5 py-8 text-center">
                        <span class="grid size-10 place-items-center rounded-full bg-brand-soft text-navy/70" aria-hidden="true">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3v12.5H7A1.25 1.25 0 0 1 5.75 18V5A1.25 1.25 0 0 1 7 3.75Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 11h6M9 14.5h6" />
                            </svg>
                        </span>
                        <div>
                            <p class="font-medium text-navy">No test results recorded</p>
                            <p class="mt-1 text-sm text-muted">No measurement results were recorded before this session was cancelled.</p>
                        </div>
                    </div>
                @elseif ($this->testComponents['state'] === 'unpinned')
                    <div class="flex flex-col items-center gap-4 px-5 py-8 text-center">
                        <div class="flex max-w-xl flex-col items-center gap-3">
                            <span class="grid size-10 place-items-center rounded-full bg-brand-soft text-navy/70">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7l3 3v12.5H7A1.25 1.25 0 0 1 5.75 18V5A1.25 1.25 0 0 1 7 3.75Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 11h6M9 14.5h6" />
                            </svg>
                            </span>
                            <div>
                                <p class="font-medium text-navy">No test tables pinned.</p>
                                <p class="mt-1 text-sm text-navy/70">Pin the configured test tables to begin recording measurements.</p>
                            </div>
                        </div>
                        @if ($this->canShowPinControl() && ! $this->hasEligibleActiveTable())
                            <p class="max-w-xl text-sm text-navy/70">An Active Test Table is required before this session can pin Test Components.</p>
                        @endif
                        @if ($this->canShowPinControl())
                            <button
                                type="button"
                                class="calibration-action-primary w-fit"
                                wire:click="pinTestTables"
                                wire:loading.attr="disabled"
                                wire:target="pinTestTables"
                                @disabled(! $this->hasEligibleActiveTable())
                            >
                                Pin Test Tables
                            </button>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col gap-6 px-5 py-5">
                        @if ($this->canEditTestResults())
                            @foreach ($this->entryGrid['tables'] as $table)
                                <div wire:key="test-component-scope-{{ $table['key'] }}">
                                    <h3 class="text-sm font-semibold text-navy">{{ $table['title'] }}</h3>
                                    @php
                                        $showPointColumn = false;
                                        foreach ($table['rows'] as $pointIndex => $pointRow) {
                                            if ((string) ($pointRow['point_order'] ?? '') !== (string) ($pointIndex + 1)) {
                                                $showPointColumn = true;
                                                break;
                                            }
                                        }
                                    @endphp
                                    @php
                                        $materialization = $this->scopeTemplateMaterialization($table['key']);
                                    @endphp
                                    @if ($materialization !== null && $materialization['state'] !== 'complete')
                                        <p class="mt-2 text-sm text-navy/70">{{ $materialization['label'] }}</p>
                                    @endif
                                    @if ($this->canRecoverTemplateValues($table['key']))
                                        <button
                                            type="button"
                                            class="calibration-action-primary mt-3 w-fit"
                                            wire:click="requestRecoverTemplateValues({{ $table['key'] }})"
                                            wire:loading.attr="disabled"
                                            wire:target="requestRecoverTemplateValues({{ $table['key'] }})"
                                        >
                                            Recover Template Values
                                        </button>
                                    @endif
                                    @if ($table['state'] === 'unsupported')
                                        <p class="mt-3 text-sm text-navy/70">This Test Table snapshot is unavailable.</p>
                                    @else
                                        <div class="precision-measurement-table-wrap mt-3 overflow-x-auto rounded-lg border border-line/80">
                                            <table class="precision-measurement-table">
                                                <thead>
                                                    <tr>
                                                        @if ($showPointColumn)
                                                            <th scope="col" class="precision-measurement-header-cell">Point</th>
                                                        @endif
                                                        @foreach ($table['columns'] as $column)
                                                            <th scope="col" class="precision-measurement-header-cell" wire:key="test-component-column-{{ $table['key'] }}-{{ $column['key'] }}">
                                                                <span class="precision-measurement-header-label">{{ $column['label'] }}</span>
                                                                @if ($column['unit'] !== '—')
                                                                    <span class="precision-measurement-header-unit">({{ $column['unit'] }})</span>
                                                                @endif
                                                            </th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($table['rows'] as $row)
                                                        <tr wire:key="test-component-row-{{ $table['key'] }}-{{ $row['key'] }}">
                                                            @if ($showPointColumn)
                                                                <td class="precision-measurement-point-cell">{{ $row['point_order'] }}</td>
                                                            @endif
                                                            @foreach ($row['cells'] as $cell)
                                                                <td class="precision-measurement-cell {{ $cell['value_source'] === 'template' ? 'precision-measurement-cell-template' : '' }} {{ $cell['value_source'] === 'calculated' && ! $cell['editable'] ? 'precision-measurement-cell-calculated' : '' }}" wire:key="test-component-cell-{{ $cell['id'] }}">
                                                                    @if ($cell['editable'])
                                                                        <div class="flex flex-col gap-2">
                                                                            <input
                                                                                id="result-{{ $cell['id'] }}"
                                                                                type="text"
                                                                                wire:model="resultInputs.{{ $cell['id'] }}"
                                                                                data-calibration-recording-pending-input
                                                                                value="{{ $resultInputs[$cell['id']] ?? $cell['input'] }}"
                                                                                aria-label="{{ $table['title'] }} {{ $cell['column_key'] }} {{ $row['point_order'] }}"
                                                                                class="precision-measurement-input ui-input"
                                                                                autocomplete="off"
                                                                            >
                                                                            @error('resultInputs.'.$cell['id'])
                                                                                <p class="ui-error">{{ $message }}</p>
                                                                            @enderror
                                                                        </div>
                                                                    @else
                                                                        <span class="precision-measurement-value">{{ $cell['display'] }}</span>
                                                                    @endif
                                                                </td>
                                                            @endforeach
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                                <td colspan="{{ max(1, count($table['columns']) + ($showPointColumn ? 1 : 0)) }}" class="px-5 py-8 text-center text-sm text-navy/70">
                                                                No frozen test points found.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                        @if (filled($table['remarks'] ?? null))
                                            <div class="precision-measurement-remarks mt-4">
                                                <svg class="precision-measurement-remarks-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7.5L19 8.25v12H7A2.25 2.25 0 0 1 4.75 18V6A2.25 2.25 0 0 1 7 3.75Z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v4.5h5M8.5 12h6.5M8.5 15.5h6.5" />
                                                </svg>
                                                <div class="min-w-0">
                                                    <p class="precision-measurement-remarks-label">Remarks</p>
                                                    <p class="precision-measurement-remarks-text">{{ $table['remarks'] }}</p>
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        @else
                            @foreach ($this->entryGrid['tables'] as $table)
                                <div wire:key="test-component-scope-{{ $table['key'] }}">
                                    <h3 class="text-sm font-semibold text-navy">{{ $table['title'] }}</h3>
                                    @php
                                        $showPointColumn = false;
                                        foreach ($table['rows'] as $pointIndex => $pointRow) {
                                            if ((string) ($pointRow['point_order'] ?? '') !== (string) ($pointIndex + 1)) {
                                                $showPointColumn = true;
                                                break;
                                            }
                                        }
                                    @endphp
                                    @php
                                        $materialization = $this->scopeTemplateMaterialization($table['key']);
                                    @endphp
                                    @if ($materialization !== null && $materialization['state'] !== 'complete')
                                        <p class="mt-2 text-sm text-navy/70">{{ $materialization['label'] }}</p>
                                    @endif
                                    @if ($table['state'] === 'unsupported')
                                        <p class="mt-3 text-sm text-navy/70">This Test Table snapshot is unavailable.</p>
                                    @else
                                        <div class="precision-measurement-table-wrap mt-3 overflow-x-auto rounded-lg border border-line/80">
                                            <table class="precision-measurement-table">
                                                <thead>
                                                    <tr>
                                                        @if ($showPointColumn)
                                                            <th scope="col" class="precision-measurement-header-cell">Point</th>
                                                        @endif
                                                        @foreach ($table['columns'] as $column)
                                                            <th scope="col" class="precision-measurement-header-cell" wire:key="test-component-column-{{ $table['key'] }}-{{ $column['key'] }}">
                                                                <span class="precision-measurement-header-label">{{ $column['label'] }}</span>
                                                                @if (filled($column['unit'] ?? null))
                                                                    <span class="precision-measurement-header-unit">({{ $column['unit'] }})</span>
                                                                @endif
                                                            </th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @forelse ($table['rows'] as $row)
                                                        <tr wire:key="test-component-row-{{ $table['key'] }}-{{ $row['key'] }}">
                                                            @if ($showPointColumn)
                                                                <td class="precision-measurement-point-cell">{{ $row['point_order'] }}</td>
                                                            @endif
                                                            @foreach ($row['cells'] as $cell)
                                                                <td class="precision-measurement-cell {{ $cell['value_source'] === 'template' ? 'precision-measurement-cell-template' : '' }} {{ $cell['value_source'] === 'calculated' && ! $cell['editable'] ? 'precision-measurement-cell-calculated' : '' }}">
                                                                    <span class="precision-measurement-value">{{ $cell['display'] }}</span>
                                                                </td>
                                                            @endforeach
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                                <td colspan="{{ max(1, count($table['columns']) + ($showPointColumn ? 1 : 0)) }}" class="px-5 py-8 text-center text-sm text-navy/70">
                                                                No frozen test points found.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                        @if (filled($table['remarks'] ?? null))
                                            <div class="mt-4 flex items-start gap-3 rounded-xl border border-line/70 bg-[#edf4fa] px-4 py-3">
                                                <svg class="mt-0.5 size-4 shrink-0 text-navy/60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7.5L19 8.25v12H7A2.25 2.25 0 0 1 4.75 18V6A2.25 2.25 0 0 1 7 3.75Z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v4.5h5M8.5 12h6.5M8.5 15.5h6.5" />
                                                </svg>
                                                <div class="min-w-0">
                                                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-muted">Remarks</p>
                                                    <p class="mt-1 whitespace-pre-line break-words text-sm text-navy/80">{{ $table['remarks'] }}</p>
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @endforeach
                        @endif
                    </div>
                @endif
            </section>
        @endif

        <section class="ui-card overflow-hidden" aria-labelledby="resume-heading">
            <div class="border-b border-line/80 bg-white px-5 py-4">
                <div class="flex items-center justify-between gap-4">
                    <h2 id="resume-heading" class="text-base font-semibold tracking-tight text-navy">Resume</h2>
                    @if ($isInProgressCalibration && ($this->isInternalSession() || $this->isExternalSession()))
                        <span class="calibration-required-indicator">Required</span>
                    @endif
                </div>
            </div>
            @if ($this->currentCalibration()->session_status === Calibration::STATUS_IN_PROGRESS && Gate::allows(ApplicationCapability::SessionRecord->value))
                @error('saveResume')
                    <p class="ui-error px-5 pt-5">{{ $message }}</p>
                @enderror
                <div class="flex flex-col gap-4 px-5 py-5">
                <p class="mb-1 text-sm text-muted">Record the instrument condition or calibration conclusion.</p>
                    <textarea id="calibration-resume" wire:model="resume" rows="4" maxlength="5000" class="ui-input" placeholder="Enter the instrument condition or conclusion." data-calibration-recording-pending-input></textarea>
                </div>
            @else
                <div class="flex items-start gap-3 border-t border-line/70 bg-[#edf4fa] px-5 py-5">
                            <svg class="mt-0.5 size-4 shrink-0 text-navy/60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7.5L19 8.25v12H7A2.25 2.25 0 0 1 4.75 18V6A2.25 2.25 0 0 1 7 3.75Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3.75v4.5h5M8.5 12h6.5M8.5 15.5h6.5" />
                            </svg>
                            <p class="min-w-0 whitespace-pre-line break-words text-sm font-semibold leading-6 text-navy">{{ filled($this->currentCalibration()->resume) ? $this->currentCalibration()->resume : '—' }}</p>
                </div>
            @endif
        </section>

        @if ($this->canShowCompleteSection())
            @php
                $formStatusState = $this->calibrationFormStatusState();
                $formStatusIconClass = match ($formStatusState) {
                    'completed' => 'bg-emerald-50 text-emerald-700',
                    'cancelled' => 'bg-brand-soft text-navy',
                    'dirty' => 'bg-amber-50 text-amber-700',
                    'ready' => 'bg-emerald-50 text-emerald-700',
                    'saving' => 'bg-brand-soft text-navy',
                    'saved' => 'bg-brand-soft text-brand',
                    default => 'bg-brand-soft text-navy',
                };
            @endphp
            <section class="ui-card overflow-hidden" aria-labelledby="calibration-form-status-heading">
                <div class="px-5 py-5 sm:px-6">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $formStatusIconClass }}" data-calibration-recording-status-icon data-calibration-recording-status-icon-class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $formStatusIconClass }}" aria-hidden="true">
                            @if (in_array($formStatusState, ['ready', 'completed', 'cancelled'], true))
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg>
                            @elseif ($formStatusState === 'dirty')
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            @elseif ($formStatusState === 'saving')
                                <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M12 3v3M12 18v3M3 12h3M18 12h3M5.64 5.64l2.12 2.12M16.24 16.24l2.12 2.12M18.36 5.64l-2.12 2.12M7.76 16.24l-2.12 2.12" /></svg>
                            @else
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <h2 id="calibration-form-status-heading" class="text-base font-semibold tracking-tight text-navy" data-calibration-recording-status-title="{{ $this->calibrationFormStatusTitle() }}">
                                {{ $this->calibrationFormStatusTitle() }}
                            </h2>
                            <p class="mt-1 text-sm text-muted" data-calibration-recording-status-text="{{ $this->calibrationFormStatusText() }}">
                                {{ $this->calibrationFormStatusText() }}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="border-t border-line/80 px-5 py-5 sm:px-6">
                @error('completeSession')
                    <p class="ui-error mb-3">{{ $message }}</p>
                @enderror

                @error('cancelSession')
                    <p class="ui-error mb-3">{{ $message }}</p>
                @enderror

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    @if ($this->canShowCancelSection())
                        <button
                            type="button"
                            class="calibration-action-danger w-fit items-center gap-2"
                            wire:click="openCancellationModal"
                            wire:loading.attr="disabled"
                            wire:target="openCancellationModal"
                            @disabled($savingCalibrationChanges)
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                            </svg>
                            Cancel Calibration
                        </button>
                    @endif
                    <div class="flex flex-wrap justify-end gap-3">
                        @if (Gate::allows(ApplicationCapability::SessionRecord->value))
                        <button
                            type="button"
                            class="calibration-action-primary w-fit items-center gap-2"
                            wire:click="saveChanges"
                            data-calibration-save-confirm
                            data-calibration-save-action="saveChanges"
                            data-calibration-recording-save-button
                            data-calibration-recording-save-eligible="{{ $this->canRecordSession() ? 'true' : 'false' }}"
                            wire:loading.attr="disabled"
                            wire:target="saveChanges"
                            @disabled(! $this->canRecordSession() || ! $hasUnsavedChanges || $savingCalibrationChanges)
                        >
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5.75A1.75 1.75 0 0 1 6.75 4h8.5L19 7.75v10.5A1.75 1.75 0 0 1 17.25 20h-10.5A1.75 1.75 0 0 1 5 18.25V5.75Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M8 4v5h7V4M8 20v-5h8v5" /></svg>
                            Save Changes
                        </button>
                        @endif
                        @if (Gate::allows(ApplicationCapability::SessionComplete->value))
                        <form wire:submit="requestCompleteSession">
                            <button
                                type="submit"
                                class="calibration-action-primary w-fit items-center gap-2"
                                data-calibration-recording-complete-button
                                data-calibration-recording-complete-eligible="{{ $this->canCompleteSession() ? 'true' : 'false' }}"
                                wire:loading.attr="disabled"
                                wire:target="requestCompleteSession"
                                @disabled(! $this->canCompleteSession() || $savingCalibrationChanges)
                            >
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg>
                                Complete Calibration
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
                </div>
            </section>
        @endif

        @if ($this->canShowExternalCompleteSection())
            @php
                $externalFormStatusState = $this->externalFormStatusState();
                $externalFormStatusReady = $externalFormStatusState === 'ready';
                $externalFormStatusIconClass = match ($externalFormStatusState) {
                    'ready' => 'bg-emerald-50 text-emerald-700',
                    'dirty' => 'bg-amber-50 text-amber-700',
                    'saving' => 'bg-brand-soft text-navy',
                    'saved' => 'bg-slate-100 text-slate-600',
                    default => 'bg-brand-soft text-navy',
                };
            @endphp
            <section class="ui-card overflow-hidden" aria-labelledby="external-form-status-heading">
                <div class="px-5 py-5 sm:px-6">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $externalFormStatusIconClass }}" data-calibration-recording-status-icon data-calibration-recording-status-icon-class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $externalFormStatusIconClass }}" aria-hidden="true">
                            @if ($externalFormStatusReady)
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg>
                            @elseif ($externalFormStatusState === 'saving')
                                <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M12 3v3M12 18v3M3 12h3M18 12h3M5.64 5.64l2.12 2.12M16.24 16.24l2.12 2.12M18.36 5.64l-2.12 2.12M7.76 16.24l-2.12 2.12" /></svg>
                            @elseif ($externalFormStatusState === 'dirty')
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            @else
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 1.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <h2 id="external-form-status-heading" class="text-base font-semibold tracking-tight text-navy" data-calibration-recording-status-title="{{ $this->externalFormStatusTitle() }}">{{ $this->externalFormStatusTitle() }}</h2>
                            <p class="mt-1 text-sm text-muted" data-calibration-recording-status-text="{{ $this->externalFormStatusText() }}">{{ $this->externalFormStatusText() }}</p>
                        </div>
                    </div>
                </div>
                <div class="border-t border-line/80 px-5 py-5 sm:px-6">
                    @error('completeExternalSession')
                        <p class="ui-error mb-3">{{ $message }}</p>
                    @enderror

                    @error('saveExternalChanges')
                        <p class="ui-error mb-3">{{ $message }}</p>
                    @enderror

                    @error('cancelSession')
                        <p class="ui-error mb-3">{{ $message }}</p>
                    @enderror

                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                        @if ($this->canShowCancelSection())
                            <button
                                type="button"
                                class="calibration-action-danger w-fit items-center gap-2"
                                wire:click="openCancellationModal"
                                wire:loading.attr="disabled"
                                wire:target="openCancellationModal"
                                @disabled($savingCalibrationChanges)
                            >
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" />
                                </svg>
                                Cancel Calibration
                            </button>
                        @endif
                        <div class="flex flex-wrap justify-end gap-3">
                            @if (Gate::allows(ApplicationCapability::SessionRecord->value))
                                <button
                                    type="button"
                                    class="calibration-action-primary w-fit items-center gap-2"
                                    wire:click="saveExternalChanges"
                                    data-calibration-save-confirm
                                    data-calibration-save-action="saveExternalChanges"
                                    data-calibration-recording-save-button
                                    data-calibration-recording-save-eligible="{{ $this->canRecordSession() ? 'true' : 'false' }}"
                                    wire:loading.attr="disabled"
                                    wire:target="saveExternalChanges"
                                    @disabled(! $this->canRecordSession() || (! $hasUnsavedChanges && $this->externalCertificatePdf === null) || $savingCalibrationChanges)
                                >
                                    <svg class="size-4" wire:loading.remove wire:target="saveExternalChanges" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 5.75A1.75 1.75 0 0 1 6.75 4h8.5L19 7.75v10.5A1.75 1.75 0 0 1 17.25 20h-10.5A1.75 1.75 0 0 1 5 18.25V5.75Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M8 4v5h7V4M8 20v-5h8v5" /></svg>
                                    <svg class="size-4 animate-spin" wire:loading.inline-flex wire:target="saveExternalChanges" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v3M12 18v3M3 12h3M18 12h3M5.64 5.64l2.12 2.12M16.24 16.24l2.12 2.12M18.36 5.64l-2.12 2.12M7.76 16.24l-2.12 2.12" /></svg>
                                    <span wire:loading.remove wire:target="saveExternalChanges">Save Changes</span>
                                    <span wire:loading.inline wire:target="saveExternalChanges">Saving...</span>
                                </button>
                            @endif
                            @if ($this->canCompleteExternalSession())
                                <form wire:submit="requestCompleteExternalSession">
                                <button
                                    type="submit"
                                    class="calibration-action-primary w-full items-center justify-center gap-2 sm:w-fit"
                                    data-calibration-recording-complete-button
                                    data-calibration-recording-complete-eligible="{{ $this->externalCompletionBlockers() === [] ? 'true' : 'false' }}"
                                    wire:loading.attr="disabled"
                                    wire:target="requestCompleteExternalSession"
                                    @disabled($this->externalCompletionBlockers() !== [] || $savingCalibrationChanges)
                                >
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg>
                                    Complete Calibration
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        @endif

        @endif

        @if (false)
            {{-- Calibration scope data remains available in the backend; it is not part of the session detail UI. --}}
        <section class="overflow-hidden rounded-2xl border border-brand/15 bg-brand-soft shadow-[0_16px_32px_-22px_rgb(22_49_114/0.45)]">
            <div class="bg-navy px-5 py-4">
                <h2 class="text-base font-semibold tracking-tight text-white">Calibration Scope</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-800">
                    <thead class="bg-brand-soft text-xs font-medium text-navy">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Scope Order</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Instrument Type</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Test Profile ID</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Remarks</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                        @forelse ($this->currentCalibration()->calibrationScopes as $calibrationScope)
                            @php
                                $scopeType = $calibrationScope->relationLoaded('instrumentType')
                                    ? $calibrationScope->getRelation('instrumentType')
                                    : null;
                                $scopeProfile = $calibrationScope->relationLoaded('testProfile')
                                    ? $calibrationScope->getRelation('testProfile')
                                    : null;
                            @endphp
                            <tr wire:key="calibration-scope-{{ $calibrationScope->calibration_scope_id }}" class="align-top">
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-400">
                                    {{ $calibrationScope->scope_order }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span class="font-medium">{{ $scopeType?->type_name ?? '—' }}</span>
                                    @if ($scopeType)
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">
                                            ID: {{ $scopeType->instrument_type_id }}
                                        </span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $calibrationScope->test_profile_id ?? '—' }}</td>
                                <td class="min-w-64 px-4 py-3">{{ $calibrationScope->remarks ?? '—' }}</td>
                            </tr>
                            @if ($this->showsLegacyScopeDetails($calibrationScope))
                            <tr wire:key="calibration-scope-details-{{ $calibrationScope->calibration_scope_id }}">
                                <td colspan="4" class="bg-gray-50 px-4 py-4 dark:bg-gray-800">
                                    <div class="mb-4">
                                        <h3 class="text-sm font-semibold text-gray-950 dark:text-gray-100">
                                            Test Profile:
                                            {{ $scopeProfile?->profile_name ?? '—' }}
                                        </h3>
                                        @if ($scopeProfile)
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                ID: {{ $scopeProfile->test_profile_id }}
                                                &middot;
                                                {{ $scopeProfile->description ?? '—' }}
                                            </p>
                                        @endif
                                    </div>

                                    @if ($scopeProfile)
                                        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                                            <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-800">
                                                <thead class="bg-brand-soft text-xs font-medium text-navy">
                                                    <tr>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Point</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Nominal</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Unit</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">+Tol</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">-Tol</th>
                                                        <th scope="col" class="min-w-64 px-3 py-2">Description</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-800 dark:bg-gray-900">
                                                    @forelse ($scopeProfile->relationLoaded('testPoints') ? $scopeProfile->testPoints : [] as $testPoint)
                                                        <tr wire:key="test-point-{{ $testPoint->test_point_id }}">
                                                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-gray-600 dark:text-gray-400">
                                                                {{ $testPoint->point_order }}
                                                            </td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $testPoint->nominal_value ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $testPoint->unit ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $testPoint->tolerance_plus ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $testPoint->tolerance_minus ?? '—' }}</td>
                                                            <td class="px-3 py-2">{{ $testPoint->description ?? '—' }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="6" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                                                                No test points found.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif

                                    <div class="mt-6">
                                        <h4 class="mb-2 text-sm font-semibold text-gray-950 dark:text-gray-100">Test Results</h4>

                                        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                                            <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-800">
                                                <thead class="bg-brand-soft text-xs font-medium text-navy">
                                                    <tr>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Point</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Nominal</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Unit</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Result</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Standard</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Average</th>
                                                        <th scope="col" class="whitespace-nowrap px-3 py-2">Correction</th>
                                                        <th scope="col" class="min-w-64 px-3 py-2">Remarks</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-800 dark:bg-gray-900">
                                                    @forelse ($calibrationScope->calibrationTestResults as $calibrationTestResult)
                                                        <tr wire:key="test-result-{{ $calibrationTestResult->calibration_test_result_id }}">
                                                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-gray-600 dark:text-gray-400">
                                                                {{ $calibrationTestResult->testPoint?->point_order ?? '—' }}
                                                            </td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $calibrationTestResult->testPoint?->nominal_value ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $calibrationTestResult->testPoint?->unit ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">
                                                                @if (is_null($calibrationTestResult->result_status))
                                                                    —
                                                                @elseif ($calibrationTestResult->result_status === 'PASS')
                                                                    <span class="inline-flex rounded-full bg-green-100 px-2 py-1 text-xs font-medium text-green-700 dark:bg-green-950 dark:text-green-300">
                                                                        {{ $calibrationTestResult->result_status }}
                                                                    </span>
                                                                @elseif ($calibrationTestResult->result_status === 'FAIL')
                                                                    <span class="inline-flex rounded-full bg-red-100 px-2 py-1 text-xs font-medium text-red-700 dark:bg-red-950 dark:text-red-300">
                                                                        {{ $calibrationTestResult->result_status }}
                                                                    </span>
                                                                @else
                                                                    {{ $calibrationTestResult->result_status }}
                                                                @endif
                                                            </td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $calibrationTestResult->standard_value ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $calibrationTestResult->average_value ?? '—' }}</td>
                                                            <td class="whitespace-nowrap px-3 py-2">{{ $calibrationTestResult->correction_value ?? '—' }}</td>
                                                            <td class="px-3 py-2">{{ $calibrationTestResult->remarks ?? '—' }}</td>
                                                        </tr>
                                                        <tr wire:key="test-result-readings-{{ $calibrationTestResult->calibration_test_result_id }}">
                                                            <td colspan="8" class="bg-gray-50 px-3 py-3 dark:bg-gray-950">
                                                                <h5 class="mb-2 text-xs font-medium text-muted">
                                                                    Readings
                                                                </h5>
                                                                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-800">
                                                                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-800">
                                                                        <thead class="bg-brand-soft text-xs font-medium text-navy">
                                                                            <tr>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Reading</th>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Reference</th>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Instrument</th>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Error</th>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Uncertainty</th>
                                                                                <th scope="col" class="whitespace-nowrap px-3 py-2">Unit</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-800 dark:bg-gray-900">
                                                                            @forelse ($calibrationTestResult->calibrationReadings as $calibrationReading)
                                                                                <tr wire:key="calibration-reading-{{ $calibrationReading->calibration_reading_id }}">
                                                                                    <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-gray-600 dark:text-gray-400">
                                                                                        {{ $calibrationReading->reading_order }}
                                                                                    </td>
                                                                                    <td class="whitespace-nowrap px-3 py-2">{{ $calibrationReading->reference_value ?? '—' }}</td>
                                                                                    <td class="whitespace-nowrap px-3 py-2">{{ $calibrationReading->instrument_value ?? '—' }}</td>
                                                                                    <td class="whitespace-nowrap px-3 py-2">{{ $calibrationReading->error_value ?? '—' }}</td>
                                                                                    <td class="whitespace-nowrap px-3 py-2">{{ $calibrationReading->uncertainty_value ?? '—' }}</td>
                                                                                    <td class="whitespace-nowrap px-3 py-2">{{ $calibrationReading->unit ?? '—' }}</td>
                                                                                </tr>
                                                                            @empty
                                                                                <tr>
                                                                                    <td colspan="6" class="px-3 py-4 text-center text-gray-500 dark:text-gray-400">
                                                                                        No readings found.
                                                                                    </td>
                                                                                </tr>
                                                                            @endforelse
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="8" class="px-3 py-6 text-center text-gray-500 dark:text-gray-400">
                                                                No test results found.
                                                            </td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">
                                    No calibration scopes found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @endif

        @endif
        </div>
    </main>
</div>
