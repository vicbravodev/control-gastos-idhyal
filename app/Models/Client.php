<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Empresa cliente a la que se le dan servicios y se le facturan (materialidad de ventas). */
class Client extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['informes_id', 'name', 'rfc', 'is_active', 'created_by_user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'informes_id' => 'integer'];
    }

    /**
     * @return HasMany<ClientService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(ClientService::class);
    }
}
