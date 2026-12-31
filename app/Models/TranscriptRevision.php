<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TranscriptRevision extends Model
{
    protected $fillable = [
        'transcript_id',
        'version',
        'uploaded_by',
        'file_path',
        'uploaded_at',
        'confirmed_at',
        'courses',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'courses' => 'array',
        ];
    }

    public function transcript(): BelongsTo
    {
        return $this->belongsTo(Transcript::class);
    }
}
