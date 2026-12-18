<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_id
 * @property int $university_rule_id
 * @property int|null $generated_by
 * @property int $version
 * @property string $status
 * @property array $snapshot
 * @property string|null $file_path
 * @property Carbon $generated_at
 * @property Carbon|null $invalidated_at
 * @property string|null $invalidation_reason
 */
class Ftn extends Model
{
    protected $fillable = [
        'student_id',
        'university_rule_id',
        'generated_by',
        'version',
        'status',
        'snapshot',
        'file_path',
        'generated_at',
        'invalidated_at',
        'invalidation_reason',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'generated_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function universityRule(): BelongsTo
    {
        return $this->belongsTo(UniversityRule::class);
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
