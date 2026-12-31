<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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
 * @property bool $is_current
 * @property string $duplicate_status
 * @property string|null $review_decision
 * @property string|null $review_note
 * @property bool|null $transfer_eligible
 * @property string|null $transfer_eligibility_note
 * @property string|null $duplicate_resolution_note
 * @property int|null $duplicate_resolved_by
 * @property Carbon|null $duplicate_resolved_at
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
        'review_decision',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'is_current',
        'transfer_eligible',
        'transfer_eligibility_note',
        'is_additional',
        'duplicate_status',
        'duplicate_resolution_note',
        'duplicate_resolved_by',
        'duplicate_resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'decimal:2',
            'requires_review' => 'boolean',
            'reviewed' => 'boolean',
            'reviewed_at' => 'datetime',
            'is_current' => 'boolean',
            'transfer_eligible' => 'boolean',
            'is_additional' => 'boolean',
            'duplicate_resolved_at' => 'datetime',
        ];
    }

    public function transcript(): BelongsTo
    {
        return $this->belongsTo(Transcript::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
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
