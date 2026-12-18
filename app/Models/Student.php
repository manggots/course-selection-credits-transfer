<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int $university_id
 * @property string $nim
 * @property string $name
 * @property string $csa_period
 * @property string $status
 */
class Student extends Model
{
    protected $fillable = [
        'user_id',
        'university_id',
        'nim',
        'name',
        'csa_period',
        'status',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function courseSubmissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class);
    }

    public function transcript(): HasOne
    {
        return $this->hasOne(Transcript::class);
    }

    public function csaPeriodStartDate(): ?Carbon
    {
        return self::csaPeriodStartDateFor($this->csa_period);
    }

    public static function csaPeriodStartDateFor(string $period): ?Carbon
    {
        if (! preg_match('/^(Odd|Even)\s+(\d{4})\/(\d{4})$/i', trim($period), $matches)) {
            return null;
        }

        $firstYear = (int) $matches[2];
        $secondYear = (int) $matches[3];

        if ($secondYear !== $firstYear + 1) {
            return null;
        }

        return strtolower($matches[1]) === 'odd'
            ? Carbon::create($firstYear, 8, 1, 0, 0, 0)
            : Carbon::create($secondYear, 2, 1, 0, 0, 0);
    }

    public function universityRuleForCsaPeriod(): ?UniversityRule
    {
        $periodStart = $this->csaPeriodStartDate();

        return $periodStart
            ? $this->university->ruleForDate($periodStart->toDateString())
            : null;
    }
}
