<?php

namespace App\Models;

use App\Enums\Sat69bSituacion;
use App\Enums\SatCfdiEstado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Factura que la empresa emitió a un cliente por un servicio, con su evidencia de materialidad. */
class IssuedInvoice extends Model
{
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'client_service_id', 'cfdi_uuid', 'serie', 'folio', 'issued_at', 'total_cents',
        'receptor_rfc', 'receptor_nombre', 'metodo_pago', 'forma_pago', 'conceptos',
        'sat_estado', 'sat_efos', 'sat_receptor_69b', 'sat_checked_at',
        'collected_on', 'collected_amount_cents', 'payment_reference', 'created_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'total_cents' => 'integer',
            'conceptos' => 'array',
            'sat_estado' => SatCfdiEstado::class,
            'sat_efos' => 'boolean',
            'sat_receptor_69b' => Sat69bSituacion::class,
            'sat_checked_at' => 'datetime',
            'collected_on' => 'date',
            'collected_amount_cents' => 'integer',
        ];
    }

    /**
     * Quita la factura sin borrarla: ella, su evidencia y sus archivos se conservan (CFF).
     */
    public function removeBy(User $user): void
    {
        foreach ($this->attachments as $attachment) {
            $attachment->removeBy($user);
        }
        foreach ($this->evidence as $evidence) {
            $evidence->removeBy($user);
        }
        $this->forceFill(['deleted_by_user_id' => $user->id])->save();
        $this->delete();
    }

    public function label(): string
    {
        $folio = trim(($this->serie ?? '').' '.($this->folio ?? ''));

        return $folio !== '' ? $folio : ($this->cfdi_uuid !== null ? substr($this->cfdi_uuid, 0, 8) : 'Factura '.$this->id);
    }

    /**
     * @return BelongsTo<ClientService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ClientService::class, 'client_service_id');
    }

    /**
     * @return HasMany<IssuedInvoiceEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(IssuedInvoiceEvidence::class);
    }

    /**
     * XML y PDF de la factura.
     *
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
