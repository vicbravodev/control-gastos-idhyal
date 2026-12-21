<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use App\Enums\ExpenseReportStatus;
use App\Enums\ExpenseRequestStatus;
use Database\Factories\ExpenseRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ExpenseRequest extends Model
{
    /** @use HasFactory<ExpenseRequestFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'state_id',
        'status',
        'folio',
        'requested_amount_cents',
        'approved_amount_cents',
        'over_cap_approved_cents',
        'expense_concept_id',
        'concept_description',
        'trip_destination',
        'trip_starts_on',
        'trip_ends_on',
        'trip_purpose',
        'delivery_method',
        'is_reimbursement',
        'syndicate_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExpenseRequestStatus::class,
            'delivery_method' => DeliveryMethod::class,
            'is_reimbursement' => 'boolean',
            'trip_starts_on' => 'date',
            'trip_ends_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Syndicate, $this>
     */
    public function syndicate(): BelongsTo
    {
        return $this->belongsTo(Syndicate::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<State, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * @return BelongsTo<ExpenseConcept, $this>
     */
    public function expenseConcept(): BelongsTo
    {
        return $this->belongsTo(ExpenseConcept::class);
    }

    public function conceptLabel(): string
    {
        return $this->expenseConcept?->name ?? '';
    }

    /**
     * @return HasMany<ExpenseRequestApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(ExpenseRequestApproval::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<ExpenseReport, $this>
     */
    public function expenseReports(): HasMany
    {
        return $this->hasMany(ExpenseReport::class);
    }

    /**
     * Backward-compatible accessor returning the LATEST report.
     *
     * @return HasOne<ExpenseReport, $this>
     */
    public function expenseReport(): HasOne
    {
        return $this->hasOne(ExpenseReport::class)->latestOfMany();
    }

    /**
     * @return HasOne<Settlement, $this>
     */
    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class);
    }

    public function getReportedAmountCentsAttribute(): int
    {
        return $this->recognizedReportedCents();
    }

    /**
     * Hasta cuánto se puede comprobar sin otra aprobación: lo aprobado, la ampliación
     * autorizada y la tolerancia de contabilidad.
     */
    public function coveredReportedCents(): int
    {
        $approved = (int) ($this->approved_amount_cents ?? 0);

        return $approved + (int) ($this->over_cap_approved_cents ?? 0) + AppSetting::overCapToleranceCents($approved);
    }

    /**
     * Lo comprobado que cuenta: sin facturas rechazadas ni quitadas.
     */
    public function recognizedReportedCents(): int
    {
        return (int) $this->expenseReports()
            ->whereNotIn('status', [ExpenseReportStatus::Rejected, ExpenseReportStatus::Cancelled])
            ->sum('reported_amount_cents');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    /**
     * Carpeta de los archivos de la solicitud en el disco por omisión: solicitudes/{año}/{folio}/{tipo}.
     * Todo lo de un folio queda junto; la marca la pone la raíz del disco.
     */
    public function filesDirectory(string $type): string
    {
        return sprintf(
            'solicitudes/%d/%s/%s',
            ($this->created_at ?? now())->year,
            $this->folio ?? 'sin-folio-'.$this->getKey(),
            $type,
        );
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * @return MorphMany<DocumentEvent, $this>
     */
    public function documentEvents(): MorphMany
    {
        return $this->morphMany(DocumentEvent::class, 'subject');
    }
}
