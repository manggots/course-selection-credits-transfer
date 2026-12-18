<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class University extends Model
{
    protected $fillable = [
        'code',
        'name',
        'country',
    ];

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(UniversityRule::class);
    }

    public function currentRule(): HasOne
    {
        $date = now()->toDateString();

        return $this->hasOne(UniversityRule::class)
            ->whereDate('valid_from', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', $date);
            })
            ->orderByDesc('valid_from');
    }

    public function ruleForDate(string $date): ?UniversityRule
    {
        if ($this->relationLoaded('rules')) {
            $rule = $this->rules
                ->filter(fn (UniversityRule $rule): bool => $rule->valid_from->toDateString() <= $date
                    && ($rule->valid_until === null || $rule->valid_until->toDateString() >= $date))
                ->sortByDesc(fn (UniversityRule $rule): int => $rule->valid_from->getTimestamp())
                ->first();

            return $rule?->loadMissing('gradeTransferRules');
        }

        return $this->rules()
            ->with('gradeTransferRules')
            ->whereDate('valid_from', '<=', $date)
            ->where(function ($query) use ($date): void {
                $query->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', $date);
            })
            ->orderByDesc('valid_from')
            ->first();
    }
}
