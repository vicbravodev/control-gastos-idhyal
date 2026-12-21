<?php

namespace App\Models;

use App\Enums\EvidenceKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Evidencia de materialidad de una comprobación: un archivo, una nota o ambos.
 */
class ExpenseReportEvidence extends Model
{
    protected $table = 'expense_report_evidence';

    protected $fillable = ['expense_report_id', 'kind', 'note', 'uploaded_by_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EvidenceKind::class,
        ];
    }

    /**
     * @return BelongsTo<ExpenseReport, $this>
     */
    public function expenseReport(): BelongsTo
    {
        return $this->belongsTo(ExpenseReport::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    /**
     * @return MorphOne<Attachment, $this>
     */
    public function attachment(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable');
    }

    public function hasContent(): bool
    {
        return $this->attachment !== null || trim((string) $this->note) !== '';
    }
}
