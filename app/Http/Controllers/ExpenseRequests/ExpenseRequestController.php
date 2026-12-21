<?php

namespace App\Http\Controllers\ExpenseRequests;

use App\Enums\ApprovalInstanceStatus;
use App\Enums\ApprovalPolicyDocumentType;
use App\Enums\DocumentEventType;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestApprovalReason;
use App\Enums\ExpenseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequests\CancelExpenseRequestRequest;
use App\Http\Requests\ExpenseRequests\StoreExpenseRequestRequest;
use App\Http\Requests\ExpenseRequests\StoreExpenseRequestSubmissionAttachmentsRequest;
use App\Http\Requests\ExpenseRequests\StoreReimbursementExpenseRequest;
use App\Http\Requests\ExpenseRequests\UpdateExpenseRequestRequest;
use App\Models\AppSetting;
use App\Models\Attachment;
use App\Models\DocumentEvent;
use App\Models\ExpenseConcept;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Models\Region;
use App\Models\State;
use App\Models\Syndicate;
use App\Models\User;
use App\Services\Approvals\ApprovalPolicyResolver;
use App\Services\Approvals\Exceptions\InvalidApprovalStateException;
use App\Services\Approvals\Exceptions\NoActiveApprovalPolicyException;
use App\Services\Approvals\ExpenseRequestApprovalService;
use App\Services\Budgets\ExpenseRequestBudgetCheck;
use App\Services\Budgets\ExpenseRequestBudgetResolver;
use App\Services\ExpenseReports\CreateReimbursement;
use App\Services\ExpenseReports\Exceptions\InvalidExpenseReportException;
use App\Services\ExpenseReports\ExpenseReportAttachmentWriter;
use App\Services\ExpenseRequests\CancelExpenseRequest;
use App\Services\ExpenseRequests\ExpenseRequestApprovalProgressResolver;
use App\Services\ExpenseRequests\ExpenseRequestDocumentEventTimelinePresenter;
use App\Services\ExpenseRequests\ExpenseRequestExpenseReportVerificationReceiptPdf;
use App\Services\ExpenseRequests\ExpenseRequestExporter;
use App\Services\ExpenseRequests\ExpenseRequestFinalApprovalReceiptPdf;
use App\Services\ExpenseRequests\ExpenseRequestFolioGenerator;
use App\Services\ExpenseRequests\ExpenseRequestList;
use App\Services\ExpenseRequests\ExpenseRequestNotificationDispatcher;
use App\Services\ExpenseRequests\ExpenseRequestPaymentReceiptPdf;
use App\Services\ExpenseRequests\ExpenseRequestSettlementLiquidationReceiptPdf;
use App\Services\ExpenseRequests\ExpenseRequestSubmissionAttachmentWriter;
use App\Services\ExpenseRequests\ExpenseRequestSubmissionReceiptPdf;
use App\Services\Materiality\ExpenseEvidencePresenter;
use App\Services\Materiality\ExpenseEvidenceRequirements;
use App\Services\Materiality\TravelExpenseWarnings;
use App\Services\Materiality\TripDetails;
use App\Services\Sat\ExpenseReportFiscalWarnings;
use App\Support\Approvals\ApprovalChainHumanSummary;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ExpenseRequestController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $this->authorize('viewAny', ExpenseRequest::class);

        /** @var User $user */
        $user = $request->user();
        $filters = ExpenseRequestList::filters($request);
        $base = ExpenseRequestList::base($user, $filters);

        $counts = (clone $base)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $groups = [['id' => '', 'label' => 'Todas', 'count' => (int) $counts->sum()]];
        foreach (ExpenseRequestList::GROUPS as $id => [$label, $statuses]) {
            $groups[] = [
                'id' => $id,
                'label' => $label,
                'count' => (int) collect($statuses)->sum(fn ($s) => $counts[$s->value] ?? 0),
            ];
        }

        $filtered = ExpenseRequestList::inGroup($base, $filters['group']);

        return Inertia::render('expense-requests/index', [
            'expenseRequests' => (clone $filtered)
                ->with(['expenseConcept', 'user.state.region', 'state.region'])
                ->latest()
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (ExpenseRequest $r) => $this->toListItem($r)),
            'totalCents' => (int) (clone $filtered)->sum('requested_amount_cents'),
            'filters' => $filters,
            'groups' => $groups,
            'supervises' => $user->hasExpenseRequestOversight(),
            // El filtro de región solo sirve a quien ve todo el país.
            'regions' => $user->hasExpenseRequestOversight() && ! ExpenseRequestList::hasTerritory($user)
                ? Region::query()->orderBy('name')->get(['id', 'name'])
                : [],
            // Estados: todo el país sin territorio, los de su región si solo tiene región.
            'states' => $user->hasExpenseRequestOversight() && $user->state_id === null
                ? State::query()
                    ->when($user->region_id !== null, fn ($q) => $q->where('region_id', $user->region_id))
                    ->orderBy('name')
                    ->get(['id', 'name', 'region_id'])
                : [],
        ]);
    }

    /** Buscador de la barra (⌘K): folio, persona o concepto, con lo que la persona puede ver en Solicitudes. */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ExpenseRequest::class);

        /** @var User $user */
        $user = $request->user();
        $filters = ExpenseRequestList::filters($request);

        if (mb_strlen($filters['search']) < 2) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => ExpenseRequestList::base($user, $filters)
                ->with(['expenseConcept', 'user'])
                ->latest()
                ->orderByDesc('id')
                ->limit(8)
                ->get()
                ->map(fn (ExpenseRequest $r): array => [
                    'id' => $r->id,
                    'folio' => $r->folio,
                    'status' => $r->status->value,
                    'requested_amount_cents' => $r->requested_amount_cents,
                    'concept_label' => $r->conceptLabel(),
                    'requester_name' => $r->user?->name,
                ]),
        ]);
    }

    public function export(Request $request, ExpenseRequestExporter $exporter): SymfonyResponse
    {
        $this->authorize('viewAny', ExpenseRequest::class);

        /** @var User $user */
        $user = $request->user();
        $filters = ExpenseRequestList::filters($request);

        return $exporter->download(ExpenseRequestList::inGroup(ExpenseRequestList::base($user, $filters), $filters['group']));
    }

    public function create(): InertiaResponse
    {
        $this->authorize('create', ExpenseRequest::class);

        /** @var User $user */
        $user = request()->user();
        $requiresStatePick = StoreExpenseRequestRequest::requiresStatePick($user);

        return Inertia::render('expense-requests/create', [
            'expenseConcepts' => $this->conceptOptions(ExpenseConcept::query()->active()),
            'availableStates' => $requiresStatePick
                ? State::query()
                    ->where('region_id', $user->region_id)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
            // null: la marca no usa sindicatos.
            'syndicates' => Brand::module('syndicates')
                ? Syndicate::query()->usableBy($user)->orderBy('name')->get()->map(fn (Syndicate $s): array => ['id' => $s->id, 'name' => $s->label()])
                : null,
            'requiresStatePick' => $requiresStatePick,
            'approvalChain' => $this->approvalChainFor($user),
            'budgets' => $this->budgetsFor($user, $requiresStatePick),
        ]);
    }

    /**
     * Presupuesto que cubriría la solicitud, por estado elegido ('' = el de la persona).
     * Solo de coordinador para arriba: el asesor no ve presupuestos.
     *
     * @return array<string, array{label: string, limit_cents: int, available_cents: int}|null>|null
     */
    private function budgetsFor(User $user, bool $requiresStatePick): ?array
    {
        if (! $user->hasPermission('expense_request.oversight') && ! $user->hasPermission('budget.view_any')) {
            return null;
        }

        $stateIds = $requiresStatePick
            ? State::query()->where('region_id', $user->region_id)->pluck('id')->all()
            : [null];
        $resolver = app(ExpenseRequestBudgetResolver::class);
        $out = [];

        foreach ($stateIds as $stateId) {
            $draft = (new ExpenseRequest(['state_id' => $stateId]))->setRelation('user', $user);
            $draft->created_at = now();
            $budget = $resolver->resolve($draft);
            $out[(string) $stateId] = $budget === null ? null : [
                'label' => $budget->budgetableLabel(),
                'limit_cents' => (int) $budget->amount_limit_cents,
                'available_cents' => (int) $budget->amount_limit_cents - $budget->netCommittedCents(),
            ];
        }

        return $out;
    }

    /**
     * Conceptos para elegir, con si piden datos del viaje (viáticos).
     *
     * @param  Builder<ExpenseConcept>  $query
     * @return list<array{id: int, name: string, is_active: bool, requires_trip: bool}>
     */
    private function conceptOptions($query): array
    {
        $tripsEnabled = ExpenseEvidenceRequirements::enabled();

        return $query->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (ExpenseConcept $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'is_active' => $c->is_active,
                'requires_trip' => $tripsEnabled && $c->evidence_profile->requiresTrip(),
            ])->values()->all();
    }

    /**
     * La cadena que firmaría hoy una solicitud de esta persona, para "Quién la aprueba".
     *
     * @return list<array{mode: string, steps: list<array{order: int, label: string, kind: string, min_amount_cents: int|null}>}>
     */
    private function approvalChainFor(User $user): array
    {
        try {
            return ApprovalChainHumanSummary::groups(
                app(ApprovalPolicyResolver::class)->resolve(ApprovalPolicyDocumentType::ExpenseRequest, $user),
            );
        } catch (NoActiveApprovalPolicyException) {
            return [];
        }
    }

    public function createReimbursement(): InertiaResponse
    {
        $this->authorize('create', ExpenseRequest::class);

        return Inertia::render('expense-requests/reimbursements/create', [
            'expenseConcepts' => $this->conceptOptions(ExpenseConcept::query()->active()),
        ]);
    }

    public function storeReimbursement(
        StoreReimbursementExpenseRequest $request,
        CreateReimbursement $createReimbursement,
    ): RedirectResponse {
        try {
            $expenseRequest = $createReimbursement->create(
                $request->user(),
                $request->integer('reported_amount_cents'),
                $request->integer('expense_concept_id'),
                $request->filled('concept_description')
                    ? $request->string('concept_description')->toString()
                    : null,
                $request->documentType(),
                $request->file('pdf'),
                $request->file('xml'),
                TripDetails::attributes($request),
                $request->filled('no_cfdi_reason') ? $request->string('no_cfdi_reason')->toString() : null,
            );
        } catch (InvalidExpenseReportException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['expense_report' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Comprobación directa enviada a contabilidad para revisión.'));
    }

    public function store(
        StoreExpenseRequestRequest $request,
        ExpenseRequestFolioGenerator $folioGenerator,
        ExpenseRequestApprovalService $approvalService,
        ExpenseRequestNotificationDispatcher $notificationDispatcher,
        ExpenseRequestSubmissionAttachmentWriter $submissionAttachments,
    ): RedirectResponse {
        try {
            $expenseRequest = DB::transaction(function () use ($request, $folioGenerator, $approvalService, $submissionAttachments): ExpenseRequest {
                $expenseRequest = ExpenseRequest::query()->create([
                    'user_id' => $request->user()->id,
                    // Solo quien cubre varios estados elige; los demás cargan a su propio estado.
                    'state_id' => StoreExpenseRequestRequest::requiresStatePick($request->user())
                        ? $request->integer('state_id')
                        : null,
                    'status' => ExpenseRequestStatus::Submitted,
                    'folio' => null,
                    'requested_amount_cents' => $request->integer('requested_amount_cents'),
                    'approved_amount_cents' => null,
                    'expense_concept_id' => $request->integer('expense_concept_id'),
                    'concept_description' => $request->filled('concept_description')
                        ? $request->string('concept_description')->toString()
                        : null,
                    ...TripDetails::attributes($request),
                    'delivery_method' => $request->input('delivery_method'),
                    'syndicate_id' => $request->filled('syndicate_id') ? $request->integer('syndicate_id') : null,
                ]);

                $folioGenerator->assign($expenseRequest);
                $approvalService->startWorkflow($expenseRequest);

                $expenseRequest = $expenseRequest->fresh();

                DocumentEvent::query()->create([
                    'subject_type' => $expenseRequest->getMorphClass(),
                    'subject_id' => $expenseRequest->getKey(),
                    'event_type' => DocumentEventType::ExpenseRequestSubmitted,
                    'actor_user_id' => $request->user()->id,
                    'note' => '-',
                    'metadata' => [
                        'folio' => $expenseRequest->folio,
                    ],
                ]);

                $files = $request->file('attachments', []);
                if (is_array($files) && $files !== []) {
                    $submissionAttachments->attachMany(
                        $expenseRequest,
                        $request->user(),
                        $files,
                    );
                }

                return $expenseRequest;
            });
        } catch (NoActiveApprovalPolicyException) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors([
                    'approval_policy' => __('No hay una política de aprobación activa para tu rol.'),
                ]);
        } catch (InvalidApprovalStateException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors([
                    'approval_policy' => $e->getMessage(),
                ]);
        }

        $notificationDispatcher->notifyApproversOnSubmitted(
            $expenseRequest->load(['user', 'approvals']),
        );

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Solicitud creada y enviada a aprobación.'));
    }

    public function show(
        ExpenseRequest $expenseRequest,
        ExpenseRequestApprovalService $approvalService,
        ExpenseRequestApprovalProgressResolver $approvalProgress,
        ExpenseReportAttachmentWriter $expenseReportAttachments,
        ExpenseRequestDocumentEventTimelinePresenter $documentEventTimeline,
        ExpenseRequestBudgetCheck $budgetCheck,
    ): InertiaResponse {
        $this->authorize('view', $expenseRequest);

        $expenseRequest->load([
            'approvals.approver',
            'user',
            'expenseConcept',
            'attachments',
            'payments.recordedBy',
            'payments.attachments',
            'expenseReports.attachments',
            'expenseReports.evidence.attachment',
            'expenseReports.reviewer',
            'expenseReports.cfdiTraslados',
            'expenseReports.cfdiRetenciones',
            'expenseReports.cfdiImpuestosLocales',
            'settlement.attachments',
            'documentEvents.actor',
        ]);
        $user = auth()->user();

        $paymentEvidenceAttachment = $expenseRequest->payments
            ->sortBy('id')
            ->first()
            ?->attachments
            ->sortBy('id')
            ->first();

        $latestReport = $expenseRequest->expenseReport;
        $verificationPdfAttachment = $latestReport !== null
            ? $expenseReportAttachments->findVerificationAttachment($latestReport, 'pdf')
            : null;
        $verificationXmlAttachment = $latestReport !== null
            ? $expenseReportAttachments->findVerificationAttachment($latestReport, 'xml')
            : null;

        $activeApprovalId = $user instanceof User
            ? $this->activeApprovalIdForUser($expenseRequest, $user, $approvalService)
            : null;

        return Inertia::render('expense-requests/show', [
            'expenseRequest' => array_merge($this->toDetail($expenseRequest), [
                'approval_progress' => $approvalProgress->snapshot($expenseRequest),
                'payment' => $this->toPaymentSummary($expenseRequest),
                'expense_reports' => $this->toExpenseReportsPayload($expenseRequest, $expenseReportAttachments),
                'balance' => $this->toBalancePayload($expenseRequest),
                'settlement' => $this->toSettlementSummary($expenseRequest),
                'submission_attachments' => $this->toSubmissionAttachmentsPayload($expenseRequest, $user),
                'document_timeline' => $documentEventTimeline->present(Collection::make($expenseRequest->documentEvents)),
                // Avisos de límites de viáticos: solo para contabilidad.
                'travel_warnings' => $user?->hasPermission('expense_request.review_accounting')
                    ? TravelExpenseWarnings::for($expenseRequest)
                    : [],
            ]),
            'canDownloadDossier' => $user?->hasPermission('expense_request.review_accounting') ?? false,
            'canUpdate' => $user?->can('update', $expenseRequest) ?? false,
            'canDownloadSubmissionReceipt' => $user?->can('downloadSubmissionReceipt', $expenseRequest) ?? false,
            'canDownloadFinalApprovalReceipt' => $user?->can('downloadFinalApprovalReceipt', $expenseRequest) ?? false,
            'canDownloadPaymentReceipt' => $user?->can('downloadPaymentReceipt', $expenseRequest) ?? false,
            'canDownloadSettlementLiquidationReceipt' => $user?->can('downloadSettlementLiquidationReceipt', $expenseRequest) ?? false,
            'canDownloadExpenseReportVerificationReceipt' => $user?->can('downloadExpenseReportVerificationReceipt', $expenseRequest) ?? false,
            'canDownloadExpenseReportVerificationPdf' => $verificationPdfAttachment !== null
                && ($user?->can('downloadExpenseReportVerificationAttachment', [$expenseRequest, $verificationPdfAttachment]) ?? false),
            'canDownloadExpenseReportVerificationXml' => $verificationXmlAttachment !== null
                && ($user?->can('downloadExpenseReportVerificationAttachment', [$expenseRequest, $verificationXmlAttachment]) ?? false),
            'canDownloadPaymentEvidence' => $paymentEvidenceAttachment !== null
                && ($user?->can('downloadPaymentEvidence', [$expenseRequest, $paymentEvidenceAttachment]) ?? false),
            'canRecordPayment' => $user?->can('recordPayment', $expenseRequest) ?? false,
            'canSubmitExpenseReport' => $user?->can('submitExpenseReport', $expenseRequest) ?? false,
            'canReviewExpenseReport' => $user?->can('reviewExpenseReport', $expenseRequest) ?? false,
            'canRecordSettlementLiquidation' => $user?->can('recordSettlementLiquidation', $expenseRequest) ?? false,
            'canCloseSettlement' => $user?->can('closeSettlement', $expenseRequest) ?? false,
            'canCancel' => $user?->can('cancel', $expenseRequest) ?? false,
            'canAddSubmissionAttachments' => $user?->can('addSubmissionAttachments', $expenseRequest) ?? false,
            'canRebuildWorkflow' => $user?->can('rebuildWorkflow', $expenseRequest) ?? false,
            'activeApprovalId' => $activeApprovalId,
            // Solo quien tiene que aprobar ve cómo queda el presupuesto.
            'budgetCheck' => $activeApprovalId !== null ? $budgetCheck->check($expenseRequest) : null,
        ]);
    }

    public function downloadSubmissionReceipt(
        ExpenseRequest $expense_request,
        ExpenseRequestSubmissionReceiptPdf $receiptPdf,
    ): Response {
        $this->authorize('downloadSubmissionReceipt', $expense_request);

        return $receiptPdf->download($expense_request);
    }

    public function downloadFinalApprovalReceipt(
        ExpenseRequest $expense_request,
        ExpenseRequestFinalApprovalReceiptPdf $receiptPdf,
    ): Response {
        $this->authorize('downloadFinalApprovalReceipt', $expense_request);

        return $receiptPdf->download($expense_request);
    }

    public function downloadPaymentReceipt(
        ExpenseRequest $expense_request,
        ExpenseRequestPaymentReceiptPdf $receiptPdf,
    ): Response {
        $this->authorize('downloadPaymentReceipt', $expense_request);

        return $receiptPdf->download($expense_request);
    }

    public function downloadSettlementLiquidationReceipt(
        ExpenseRequest $expense_request,
        ExpenseRequestSettlementLiquidationReceiptPdf $receiptPdf,
    ): Response {
        $this->authorize('downloadSettlementLiquidationReceipt', $expense_request);

        return $receiptPdf->download($expense_request);
    }

    public function downloadSettlementLiquidationEvidence(
        ExpenseRequest $expense_request,
        Attachment $attachment,
    ): SymfonyResponse {
        $this->authorize('downloadSettlementLiquidationEvidence', [$expense_request, $attachment]);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_filename,
        );
    }

    public function downloadPaymentEvidence(
        ExpenseRequest $expense_request,
        Attachment $attachment,
    ): SymfonyResponse {
        $this->authorize('downloadPaymentEvidence', [$expense_request, $attachment]);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_filename,
        );
    }

    public function downloadExpenseReportVerificationAttachment(
        ExpenseRequest $expense_request,
        Attachment $attachment,
    ): SymfonyResponse {
        $this->authorize('downloadExpenseReportVerificationAttachment', [$expense_request, $attachment]);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_filename,
        );
    }

    public function downloadExpenseReportVerificationReceipt(
        ExpenseRequest $expense_request,
        ExpenseRequestExpenseReportVerificationReceiptPdf $receiptPdf,
    ): Response {
        $this->authorize('downloadExpenseReportVerificationReceipt', $expense_request);

        return $receiptPdf->download($expense_request);
    }

    public function edit(ExpenseRequest $expenseRequest): InertiaResponse
    {
        $this->authorize('update', $expenseRequest);

        $expenseRequest->load('attachments');

        return Inertia::render('expense-requests/edit', [
            'expenseRequest' => $this->toFormPayload($expenseRequest),
            'expenseConcepts' => $this->conceptOptions(ExpenseConcept::query()
                ->where(function ($q) use ($expenseRequest): void {
                    $q->where('is_active', true)
                        ->orWhere('id', $expenseRequest->expense_concept_id);
                })),
        ]);
    }

    public function update(
        UpdateExpenseRequestRequest $request,
        ExpenseRequest $expenseRequest,
        ExpenseRequestSubmissionAttachmentWriter $submissionAttachments,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $expenseRequest, $submissionAttachments): void {
            $expenseRequest->update([
                'requested_amount_cents' => $request->integer('requested_amount_cents'),
                'expense_concept_id' => $request->integer('expense_concept_id'),
                'concept_description' => $request->filled('concept_description')
                    ? $request->string('concept_description')->toString()
                    : null,
                'delivery_method' => $request->input('delivery_method'),
                ...TripDetails::attributes($request),
            ]);

            $files = $request->file('attachments', []);
            if (is_array($files) && $files !== []) {
                $submissionAttachments->attachMany(
                    $expenseRequest,
                    $request->user(),
                    $files,
                );
            }
        });

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Solicitud actualizada.'));
    }

    public function storeSubmissionAttachments(
        StoreExpenseRequestSubmissionAttachmentsRequest $request,
        ExpenseRequest $expense_request,
        ExpenseRequestSubmissionAttachmentWriter $submissionAttachments,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $expense_request, $submissionAttachments): void {
            $files = $request->file('attachments', []);
            if (! is_array($files) || $files === []) {
                return;
            }
            $submissionAttachments->attachMany(
                $expense_request,
                $request->user(),
                $files,
            );
        });

        return redirect()
            ->route('expense-requests.show', $expense_request)
            ->with('status', __('Archivos adjuntos actualizados.'));
    }

    public function destroySubmissionAttachment(
        Request $request,
        ExpenseRequest $expense_request,
        Attachment $attachment,
        ExpenseRequestSubmissionAttachmentWriter $submissionAttachments,
    ): RedirectResponse {
        $this->authorize('deleteSubmissionAttachment', [$expense_request, $attachment]);

        $submissionAttachments->deleteAttachment($expense_request, $attachment, $request->user());

        return redirect()
            ->route('expense-requests.show', $expense_request)
            ->with('status', __('Archivo eliminado.'));
    }

    public function downloadSubmissionAttachment(
        ExpenseRequest $expense_request,
        Attachment $attachment,
    ): SymfonyResponse {
        $this->authorize('downloadSubmissionAttachment', [$expense_request, $attachment]);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_filename,
        );
    }

    public function cancel(
        CancelExpenseRequestRequest $request,
        ExpenseRequest $expenseRequest,
        CancelExpenseRequest $cancelExpenseRequest,
    ): RedirectResponse {
        try {
            $cancelExpenseRequest->cancel(
                $expenseRequest,
                $request->user(),
                $request->string('note')->toString(),
            );
        } catch (InvalidApprovalStateException $e) {
            return redirect()
                ->back()
                ->withErrors(['note' => $e->getMessage()]);
        }

        return redirect()
            ->route('expense-requests.show', $expenseRequest)
            ->with('status', __('Solicitud cancelada.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function toListItem(ExpenseRequest $r): array
    {
        return [
            'id' => $r->id,
            'folio' => $r->folio,
            'status' => $r->status->value,
            'requested_amount_cents' => $r->requested_amount_cents,
            'concept_label' => $r->conceptLabel(),
            'concept_description' => $r->concept_description,
            'created_at' => $r->created_at?->toIso8601String(),
            'requester_name' => $r->user?->name,
            'is_reimbursement' => (bool) $r->is_reimbursement,
            'region' => ExpenseRequestList::region($r),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toDetail(ExpenseRequest $r): array
    {
        return [
            'id' => $r->id,
            'folio' => $r->folio,
            'status' => $r->status->value,
            'requested_amount_cents' => $r->requested_amount_cents,
            'approved_amount_cents' => $r->approved_amount_cents,
            'concept_label' => $r->conceptLabel(),
            'concept_description' => $r->concept_description,
            'syndicate' => $r->syndicate?->label(),
            'trip' => $r->trip_destination === null ? null : [
                'destination' => $r->trip_destination,
                'starts_on' => $r->trip_starts_on?->toDateString(),
                'ends_on' => $r->trip_ends_on?->toDateString(),
                'purpose' => $r->trip_purpose,
            ],
            'delivery_method' => $r->delivery_method->value,
            'created_at' => $r->created_at?->toIso8601String(),
            'region' => ExpenseRequestList::region($r),
            'user' => [
                'id' => $r->user->id,
                'name' => $r->user->name,
            ],
            'approvals' => $r->approvals->sortBy('step_order')->values()->map(fn ($a) => [
                'id' => $a->id,
                'step_order' => $a->step_order,
                'reason' => ($a->reason ?? ExpenseRequestApprovalReason::Initial)->value,
                'status' => $a->status->value,
                'approver' => [
                    'type' => $a->approver_type->value,
                    'type_label' => $a->approver_type->label(),
                    'id' => $a->approver_id,
                    'name' => $a->approver?->name ?? '—',
                ],
                'note' => $a->note,
                'acted_at' => $a->acted_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toFormPayload(ExpenseRequest $r): array
    {
        $attachments = $r->relationLoaded('attachments')
            ? $r->attachments
            : collect();

        return [
            'id' => $r->id,
            'requested_amount_cents' => $r->requested_amount_cents,
            'expense_concept_id' => $r->expense_concept_id,
            'concept_description' => $r->concept_description,
            'trip_destination' => $r->trip_destination,
            'trip_starts_on' => $r->trip_starts_on?->toDateString(),
            'trip_ends_on' => $r->trip_ends_on?->toDateString(),
            'trip_purpose' => $r->trip_purpose,
            'delivery_method' => $r->delivery_method->value,
            'submission_attachments' => $attachments->sortBy('id')->values()->map(fn (Attachment $a) => [
                'id' => $a->id,
                'original_filename' => $a->original_filename,
            ])->all(),
        ];
    }

    /**
     * @return list<array{id: int, original_filename: string, mime_type: string|null, size_bytes: int|null, can_download: bool, can_delete: bool}>
     */
    private function toSubmissionAttachmentsPayload(ExpenseRequest $expenseRequest, ?User $user): array
    {
        $attachments = $expenseRequest->relationLoaded('attachments')
            ? $expenseRequest->attachments
            : $expenseRequest->attachments()->orderBy('id')->get();

        return $attachments->sortBy('id')->values()->map(function (Attachment $a) use ($user, $expenseRequest): array {
            return [
                'id' => $a->id,
                'original_filename' => $a->original_filename,
                'mime_type' => $a->mime_type,
                'size_bytes' => $a->size_bytes,
                'can_download' => $user instanceof User
                    && $user->can('downloadSubmissionAttachment', [$expenseRequest, $a]),
                'can_delete' => $user instanceof User
                    && $user->can('deleteSubmissionAttachment', [$expenseRequest, $a]),
            ];
        })->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function toPaymentSummary(ExpenseRequest $expenseRequest): ?array
    {
        $payment = $expenseRequest->payments->sortBy('id')->first();
        if ($payment === null) {
            return null;
        }

        $attachment = $payment->attachments->first();

        return [
            'id' => $payment->id,
            'amount_cents' => $payment->amount_cents,
            'payment_method' => $payment->payment_method->value,
            'paid_on' => $payment->paid_on->toDateString(),
            'transfer_reference' => $payment->transfer_reference,
            'recorded_by' => $payment->recordedBy->name,
            'evidence_original_filename' => $attachment?->original_filename,
            'evidence_attachment_id' => $attachment?->id,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function toExpenseReportsPayload(
        ExpenseRequest $expenseRequest,
        ExpenseReportAttachmentWriter $writer,
    ): array {
        $reports = $expenseRequest->relationLoaded('expenseReports')
            ? $expenseRequest->expenseReports
            : $expenseRequest->expenseReports()->orderBy('id')->get();

        return $reports->sortBy('id')->values()->map(fn (ExpenseReport $report) => [
            'id' => $report->id,
            'status' => $report->status->value,
            'label' => $report->label,
            'reported_amount_cents' => $report->reported_amount_cents,
            'document_type' => $report->document_type->value,
            'document_type_label' => $report->document_type->label(),
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'reviewer_name' => $report->reviewed_at !== null ? $report->reviewer?->name : null,
            'reviewed_at' => $report->reviewed_at?->toIso8601String(),
            'has_pdf_and_xml' => $writer->hasPdfAndXml($report),
            'verification_pdf_attachment_id' => $writer->findVerificationAttachment($report, 'pdf')?->id,
            'verification_xml_attachment_id' => $writer->findVerificationAttachment($report, 'xml')?->id,
            'evidence' => ExpenseEvidencePresenter::present($report, auth()->user()),
            // Los avisos fiscales son para contabilidad; quien comprueba no los ve.
            'fiscal_warnings' => auth()->user()?->hasPermission('expense_request.review_accounting')
                ? ExpenseReportFiscalWarnings::for($report)
                : [],
            'cfdi' => $report->cfdi_uuid === null ? null : [
                'uuid' => $report->cfdi_uuid,
                'sat_estado' => $report->sat_estado?->value,
                'sat_estado_label' => $report->sat_estado?->label(),
                'sat_emisor_69b' => $report->sat_emisor_69b?->value,
                'sat_checked_at' => $report->sat_checked_at?->toIso8601String(),
                'emisor_rfc' => $report->cfdi_emisor_rfc,
                'emisor_nombre' => $report->cfdi_emisor_nombre,
                'emisor_regimen_fiscal' => $report->cfdi_emisor_regimen_fiscal,
                'receptor_rfc' => $report->cfdi_receptor_rfc,
                'receptor_nombre' => $report->cfdi_receptor_nombre,
                'fecha' => $report->cfdi_fecha?->toIso8601String(),
                'serie' => $report->cfdi_serie,
                'folio' => $report->cfdi_folio,
                'forma_pago' => $report->cfdi_forma_pago,
                'metodo_pago' => $report->cfdi_metodo_pago,
                'uso_cfdi' => $report->cfdi_uso_cfdi,
                'conceptos' => $report->cfdi_conceptos ?? [],
                'has_hidrocarburos_complement' => (bool) $report->cfdi_has_hidrocarburos_complement,
                'traslados' => $report->cfdiTraslados->map(fn ($t) => [
                    'impuesto' => $t->impuesto,
                    'impuesto_label' => $t->impuesto_label,
                    'tipo_factor' => $t->tipo_factor,
                    'tasa_o_cuota' => $t->tasa_o_cuota !== null ? (float) $t->tasa_o_cuota : null,
                    'base_cents' => (int) $t->base_cents,
                    'importe_cents' => (int) $t->importe_cents,
                    'nivel' => $t->nivel,
                    'concepto_index' => $t->concepto_index,
                ])->values()->all(),
                'retenciones' => $report->cfdiRetenciones->map(fn ($r) => [
                    'impuesto' => $r->impuesto,
                    'impuesto_label' => $r->impuesto_label,
                    'tipo_factor' => $r->tipo_factor,
                    'tasa_o_cuota' => $r->tasa_o_cuota !== null ? (float) $r->tasa_o_cuota : null,
                    'base_cents' => $r->base_cents !== null ? (int) $r->base_cents : null,
                    'importe_cents' => (int) $r->importe_cents,
                    'nivel' => $r->nivel,
                    'concepto_index' => $r->concepto_index,
                ])->values()->all(),
                'impuestos_locales' => $report->cfdiImpuestosLocales->map(fn ($l) => [
                    'clave' => $l->clave,
                    'tipo' => $l->tipo,
                    'tasa' => $l->tasa !== null ? (float) $l->tasa : null,
                    'importe_cents' => (int) $l->importe_cents,
                ])->values()->all(),
            ],
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function toBalancePayload(ExpenseRequest $expenseRequest): array
    {
        $approved = (int) ($expenseRequest->approved_amount_cents ?? 0);
        $reports = $expenseRequest->relationLoaded('expenseReports')
            ? $expenseRequest->expenseReports
            : $expenseRequest->expenseReports()->get();
        $reported = (int) $reports
            ->reject(fn ($r) => in_array($r->status, [ExpenseReportStatus::Rejected, ExpenseReportStatus::Cancelled], true))
            ->sum('reported_amount_cents');

        $approvals = $expenseRequest->relationLoaded('approvals')
            ? $expenseRequest->approvals
            : $expenseRequest->approvals()->get();
        $overCapPending = $approvals->contains(
            fn ($a) => ($a->reason ?? ExpenseRequestApprovalReason::Initial) === ExpenseRequestApprovalReason::OverCapExtension
                && $a->status === ApprovalInstanceStatus::Pending,
        );

        return [
            'approved_cents' => $approved,
            'reported_cents' => $reported,
            'remaining_cents' => $approved - $reported,
            'over_cap' => $approved > 0 && $reported > $approved,
            'over_cap_within_tolerance' => $approved > 0 && $reported > $approved
                && $reported - $approved <= AppSetting::overCapToleranceCents($approved),
            'over_cap_pending_extra_approval' => $overCapPending,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function toSettlementSummary(ExpenseRequest $expenseRequest): ?array
    {
        $settlement = $expenseRequest->settlement;
        if ($settlement === null) {
            return null;
        }

        $liquidationAttachment = $settlement->relationLoaded('attachments')
            ? $settlement->attachments->sortBy('id')->first()
            : $settlement->attachments()->orderBy('id')->first();

        return [
            'id' => $settlement->id,
            'status' => $settlement->status->value,
            'basis_amount_cents' => $settlement->basis_amount_cents,
            'reported_amount_cents' => $settlement->reported_amount_cents,
            'difference_cents' => $settlement->difference_cents,
            'liquidation_evidence_original_filename' => $liquidationAttachment?->original_filename,
            'liquidation_evidence_attachment_id' => $liquidationAttachment?->id,
        ];
    }

    private function activeApprovalIdForUser(
        ExpenseRequest $expenseRequest,
        User $user,
        ExpenseRequestApprovalService $approvalService,
    ): ?int {
        foreach ($expenseRequest->approvals as $approval) {
            if (! $approvalService->isPendingStepActive($approval)) {
                continue;
            }
            if (! $user->can('approve', $approval)) {
                continue;
            }

            return $approval->id;
        }

        return null;
    }
}
