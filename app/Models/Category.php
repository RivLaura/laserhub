<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    protected $fillable = [
        'name',
        'type',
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
     * @return BelongsToMany<Material, $this>
     */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'category_material');
    }

    /**
     * @return BelongsToMany<WorkType, $this>
     */
    public function workTypes(): BelongsToMany
    {
        return $this->belongsToMany(WorkType::class, 'category_work_type');
    }
}
