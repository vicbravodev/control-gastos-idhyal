<?php

namespace App\Models;

use App\Enums\EvidenceProfile;
use Database\Factories\ExpenseConceptFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseConcept extends Model
{
    /** @use HasFactory<ExpenseConceptFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'is_active',
        'evidence_profile',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'evidence_profile' => EvidenceProfile::class,
        ];
    }

    /**
     * @param  Builder<ExpenseConcept>  $query
     * @return Builder<ExpenseConcept>
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * @return HasMany<ExpenseRequest, $this>
     */
    public function expenseRequests(): HasMany
    {
        return $this->hasMany(ExpenseRequest::class);
    }
}
