<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Machine extends Model
{
    use HasFactory;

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

    public function laserTechnology(): BelongsTo
    {
        return $this->belongsTo(LaserTechnology::class);
    }

    public function experienceRevisions(): HasMany
    {
        return $this->hasMany(ExperienceRevision::class);
    }
}
