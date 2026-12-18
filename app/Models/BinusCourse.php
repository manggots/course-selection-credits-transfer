<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $sks
 * @property int $sort_order
 */
class BinusCourse extends Model
{
    protected $fillable = [
        'code',
        'name',
        'sks',
        'sort_order',
    ];

    public function mappings(): HasMany
    {
        return $this->hasMany(CourseMapping::class);
    }
}
