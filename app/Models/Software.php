<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Software extends Model
{
    protected $table = 'software';

    protected $fillable = [
        'name',
        'version',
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
     * @return HasMany<ExperienceRevision, $this>
     */
    public function experienceRevisions(): HasMany
    {
        return $this->hasMany(ExperienceRevision::class);
    }
}
