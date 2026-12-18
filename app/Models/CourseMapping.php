<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseMapping extends Model
{
    protected $fillable = [
        'student_id',
        'transcript_course_id',
        'binus_course_id',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function transcriptCourse(): BelongsTo
    {
        return $this->belongsTo(TranscriptCourse::class);
    }

    public function binusCourse(): BelongsTo
    {
        return $this->belongsTo(BinusCourse::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
