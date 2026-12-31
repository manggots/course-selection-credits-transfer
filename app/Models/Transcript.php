<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transcript extends Model
{
    protected $fillable = [
        'student_id',
        'uploaded_by',
        'file_path',
        'uploaded_at',
        'confirmed_at',
        'version',
        'additional_reviewed_by',
        'additional_reviewed_at',
        'additional_review_note',
        'conversion_confirmed_by',
        'conversion_confirmed_at',
        'conversion_university_rule_id',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'uploaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'additional_reviewed_at' => 'datetime',
            'conversion_confirmed_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(TranscriptCourse::class)->where('is_current', true);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(TranscriptRevision::class)->orderByDesc('version');
    }
}
