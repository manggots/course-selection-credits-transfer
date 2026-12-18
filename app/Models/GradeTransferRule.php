<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeTransferRule extends Model
{
    protected $fillable = [
        'university_rule_id',
        'source_grade',
        'binus_grade',
    ];

    public function universityRule(): BelongsTo
    {
        return $this->belongsTo(UniversityRule::class);
    }
}
