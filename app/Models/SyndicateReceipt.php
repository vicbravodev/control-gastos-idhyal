<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Recibo de dinero que un sindicato ya recibió de una empresa. Se cancela, nunca se borra. */
class SyndicateReceipt extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'syndicate_id', 'folio', 'company_id', 'amount_cents', 'concept', 'issued_on', 'issued_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'folio' => 'integer',
            'amount_cents' => 'integer',
            'issued_on' => 'date',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }
}
