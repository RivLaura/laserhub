<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HatchConfiguration extends Model
{
    protected $fillable = [
        'experience_revision_id',
        'name',
        'observation',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ExperienceRevision, $this>
     */
    public function experienceRevision(): BelongsTo
    {
        return $this->belongsTo(ExperienceRevision::class);
    }

    /**
     * @return HasMany<HatchParameter, $this>
     */
    public function hatchParameters(): HasMany
    {
        return $this->hasMany(HatchParameter::class);
    }
}
