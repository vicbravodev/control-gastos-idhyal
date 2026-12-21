<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Servicio que se le da a una empresa cliente; agrupa sus facturas. */
class ClientService extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['client_id', 'name', 'description', 'starts_on', 'ends_on', 'amount_cents', 'created_by_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'amount_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<IssuedInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(IssuedInvoice::class);
    }

    public function filesDirectory(string $type): string
    {
        return sprintf('ventas/%d/servicio-%d/%s', ($this->created_at ?? now())->year, $this->getKey(), $type);
    }
}
