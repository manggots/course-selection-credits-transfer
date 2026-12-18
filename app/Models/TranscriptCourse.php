<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $transcript_id
 * @property int|null $course_submission_id
 * @property string $course_code
 * @property string $course_name
 * @property string $credits
 * @property string $original_grade
 * @property string $category
 * @property bool $requires_review
 * @property bool $reviewed
 * @property bool $is_additional
 */
class TranscriptCourse extends Model
{
    protected $fillable = [
        'transcript_id',
        'course_submission_id',
        'course_code',
        'course_name',
        'credits',
        'original_grade',
        'category',
        'requires_review',
        'reviewed',
        'is_additional',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'decimal:2',
            'requires_review' => 'boolean',
            'reviewed' => 'boolean',
            'is_additional' => 'boolean',
        ];
    }

    public function transcript(): BelongsTo
    {
        return $this->belongsTo(Transcript::class);
    }

    public function courseSubmission(): BelongsTo
    {
        return $this->belongsTo(CourseSubmission::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(CourseMapping::class);
    }
}
