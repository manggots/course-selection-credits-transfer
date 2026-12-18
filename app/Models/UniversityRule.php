<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UniversityRule extends Model
{
    protected $fillable = [
        'university_id',
        'version',
        'minimum_credits',
        'credit_unit',
        'valid_from',
        'valid_until',
        'notes',
        'is_current',
    ];

    protected function casts(): array
    {
        return [
            'minimum_credits' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function gradeTransferRules(): HasMany
    {
        return $this->hasMany(GradeTransferRule::class);
    }
}
