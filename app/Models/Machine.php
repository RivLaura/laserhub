<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Machine extends Model
{
    protected $fillable = [
        'laser_technology_id',
        'name',
        'brand',
        'nominal_power',
        'description',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<LaserTechnology, $this>
     */
    public function laserTechnology(): BelongsTo
    {
        return $this->belongsTo(LaserTechnology::class);
    }

    /**
     * @return HasMany<ExperienceRevision, $this>
     */
    public function experienceRevisions(): HasMany
    {
        return $this->hasMany(ExperienceRevision::class);
    }
}
