<?php

namespace App\Models;

use App\Enums\SaleEvidenceKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Evidencia de una factura emitida: un archivo, una nota o ambos. */
class IssuedInvoiceEvidence extends Model
{
    use SoftDeletes;

    protected $table = 'issued_invoice_evidence';

    /**
     * @var list<string>
     */
    protected $fillable = ['issued_invoice_id', 'kind', 'note', 'uploaded_by_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => SaleEvidenceKind::class];
    }

    public function removeBy(User $user): void
    {
        $this->attachment?->removeBy($user);
        $this->forceFill(['deleted_by_user_id' => $user->id])->save();
        $this->delete();
    }

    /**
     * @return BelongsTo<IssuedInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(IssuedInvoice::class, 'issued_invoice_id');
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
}
