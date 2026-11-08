<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExperienceRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'experience_id',
        'version_number',
        'material_id',
        'material_color',
        'material_variant',
        'material_thickness',
        'material_thickness_unit',
        'work_type_id',
        'laser_technology_id',
        'machine_id',
        'software_id',
        'title',
        'description',
        'result',
        'observations',
        'design_characteristics',
    ];

    protected function casts(): array
    {
        return [
            'material_thickness' => 'decimal:3',
        ];
    }

    public function experience(): BelongsTo
    {
        return $this->belongsTo(Experience::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function workType(): BelongsTo
    {
        return $this->belongsTo(WorkType::class);
    }

    public function laserTechnology(): BelongsTo
    {
        return $this->belongsTo(LaserTechnology::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function software(): BelongsTo
    {
        return $this->belongsTo(Software::class);
    }

    public function technicalParameters(): HasMany
    {
        return $this->hasMany(TechnicalParameter::class);
    }

    public function hatchConfigurations(): HasMany
    {
        return $this->hasMany(HatchConfiguration::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function moderations(): HasMany
    {
        return $this->hasMany(Moderation::class);
    }
}
