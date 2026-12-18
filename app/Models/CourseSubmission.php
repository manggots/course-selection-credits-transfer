<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseSubmission extends Model
{
    protected $fillable = [
        'student_id',
        'submitted_by',
        'reviewed_by',
        'course_code',
        'course_name',
        'credits',
        'description',
        'category',
        'schedule',
        'status',
        'is_active',
        'submitted_at',
        'decided_at',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'decimal:2',
            'is_active' => 'boolean',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
