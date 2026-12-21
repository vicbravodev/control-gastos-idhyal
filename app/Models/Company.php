<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Empresa afiliada a un sindicato: a quien se le hacen los recibos. */
class Company extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['syndicate_id', 'name', 'created_by_user_id'];

    /**
     * @return BelongsTo<Syndicate, $this>
     */
    public function syndicate(): BelongsTo
    {
        return $this->belongsTo(Syndicate::class);
    }

    /**
     * @return HasMany<SyndicateReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(SyndicateReceipt::class);
    }
}
