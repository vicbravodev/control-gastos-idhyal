<?php

namespace App\Models;

use App\Enums\EvidenceKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Evidencia de materialidad de una comprobación: un archivo, una nota o ambos.
 */
class ExpenseReportEvidence extends Model
{
    use SoftDeletes;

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
     * Quita la evidencia sin borrarla: queda con quién la quitó y cuándo, y su archivo se conserva (CFF).
     */
    public function removeBy(User $user): void
    {
        $this->attachment?->removeBy($user);
        $this->forceFill(['deleted_by_user_id' => $user->id])->save();
        $this->delete();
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
