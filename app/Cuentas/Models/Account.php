<?php

namespace App\Cuentas\Models;

use App\Cuentas\Notifications\Invitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * Persona en cuentas: nombre, correo, contraseña y a qué sistemas entra.
 * Rol, región y permisos viven en cada sistema de gastos.
 */
class Account extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens, HasUuids, Notifiable, TwoFactorAuthenticatable;

    // Sin "recordarme": la sesión de cuentas no se alarga con una cookie de un año.
    protected $rememberTokenName = '';

    protected $fillable = ['name', 'email', 'is_admin'];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'deactivated_at' => 'datetime',
            'invited_at' => 'datetime',
            'invitation_queued_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** HasUuids llena solo la columna uuid; el id sigue siendo numérico. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected static function booted(): void
    {
        static::updating(function (Account $account): void {
            $account->version++;
        });
    }

    public function systems(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'account_client', 'account_id', 'client_id');
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** Manda ya, a una sola persona, el correo para crear contraseña. Para muchas, la cola (SendInvitations). */
    public function invite(): void
    {
        $this->markInvited();
        $this->notify(new Invitation);
    }

    /** Anota cuándo se le invitó y la saca de la cola, sin avisar a los sistemas. */
    public function markInvited(): void
    {
        $this->forceFill([
            'invited_at' => now(),
            'invitation_queued_at' => null,
            'invitation_attempts' => 0,
            'invitation_error' => null,
        ])->saveQuietly();
    }

    /** Puede recibir invitación: activo, sin contraseña y con al menos un sistema. */
    public function scopeInvitable(Builder $query): void
    {
        $query->whereNull('deactivated_at')->whereNull('password')->has('systems');
    }

    /** En cola para recibir su invitación, en el orden en que salen. */
    public function scopeInvitationQueue(Builder $query): void
    {
        $query->invitable()->whereNotNull('invitation_queued_at')->orderBy('invitation_queued_at')->orderBy('id');
    }

    /**
     * Lo que un sistema sabe de la persona al entrar.
     *
     * @return array{cuentas_id: string, nombre: string, correo: string, activo: bool, version: int}
     */
    public function toPerson(): array
    {
        return [
            'cuentas_id' => $this->uuid,
            'nombre' => $this->name,
            'correo' => $this->email,
            'activo' => true,
            'version' => $this->version,
        ];
    }

    public function canEnter(Client $client): bool
    {
        return $this->isActive() && $this->systems()->whereKey($client->getKey())->exists();
    }
}
