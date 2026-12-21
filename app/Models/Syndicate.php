<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Syndicate extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'short_name', 'address', 'registration', 'city', 'logo_path', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'previous_logos' => 'array'];
    }

    /**
     * Sindicatos que la persona ve (recibos, empresas, PDFs): todos con `syndicate.view_all` (super admin,
     * secretario general y contabilidad); los demás, los asignados, aunque ya estén inactivos.
     *
     * @param  Builder<Syndicate>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('syndicate.view_all')) {
            $query->whereHas('users', fn ($q) => $q->whereKey($user->id));
        }
    }

    /**
     * Sindicatos con los que la persona puede emitir o registrar algo nuevo: los visibles y activos.
     *
     * @param  Builder<Syndicate>  $query
     */
    public function scopeUsableBy(Builder $query, User $user): void
    {
        $query->visibleTo($user)->where('is_active', true);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return HasMany<Company, $this>
     */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    /**
     * @return HasMany<SyndicateReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(SyndicateReceipt::class);
    }

    public function label(): string
    {
        return $this->short_name ?: $this->name;
    }
}
