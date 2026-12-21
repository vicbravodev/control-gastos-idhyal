<?php

namespace App\Cuentas\Models;

use App\Cuentas\Notifications\Invitation;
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

    /** Manda el correo para crear contraseña y deja anotado cuándo, sin avisar a los sistemas. */
    public function invite(): void
    {
        $this->forceFill(['invited_at' => now()])->saveQuietly();
        $this->notify(new Invitation);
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
