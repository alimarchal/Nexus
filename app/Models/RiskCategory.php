<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Customer risk category set by the Regional Officer (Low, Medium, High ... editable in Settings, e.g. for SBP
 * changes). "requires_compliance" only suggests sending the case to Compliance; the desk decides.
 */
class RiskCategory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['requires_compliance' => 'boolean', 'is_active' => 'boolean', 'level' => 'integer'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('level')->orderBy('name');
    }

    public function accountOpeningRequests(): HasMany
    {
        return $this->hasMany(AccountOpeningRequest::class);
    }
}
