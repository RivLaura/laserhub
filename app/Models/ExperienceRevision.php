<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read numeric-string|null $material_thickness
 * @property-write numeric-string|int|float|null $material_thickness
 */
class ExperienceRevision extends Model
{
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
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'material_thickness' => 'decimal:3',
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Experience, $this>
     */
    public function experience(): BelongsTo
    {
        return $this->belongsTo(Experience::class);
    }

    /**
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /**
     * @return BelongsTo<WorkType, $this>
     */
    public function workType(): BelongsTo
    {
        return $this->belongsTo(WorkType::class);
    }

    /**
     * @return BelongsTo<LaserTechnology, $this>
     */
    public function laserTechnology(): BelongsTo
    {
        return $this->belongsTo(LaserTechnology::class);
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * @return BelongsTo<Software, $this>
     */
    public function software(): BelongsTo
    {
        return $this->belongsTo(Software::class);
    }

    /**
     * @return HasMany<TechnicalParameter, $this>
     */
    public function technicalParameters(): HasMany
    {
        return $this->hasMany(TechnicalParameter::class);
    }

    /**
     * @return HasMany<HatchConfiguration, $this>
     */
    public function hatchConfigurations(): HasMany
    {
        return $this->hasMany(HatchConfiguration::class);
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * @return HasMany<Moderation, $this>
     */
    public function moderations(): HasMany
    {
        return $this->hasMany(Moderation::class);
    }

    /**
     * @return HasMany<ExperienceEmbedding, $this>
     */
    public function embeddings(): HasMany
    {
        return $this->hasMany(ExperienceEmbedding::class);
    }
}
