<?php

namespace App\Models;

use App\Models\Concerns\ClassifiesLaserParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicalParameter extends Model
{
    use ClassifiesLaserParameter;

    protected $fillable = [
        'experience_revision_id',
        'name',
        'value',
        'unit',
        'value_type',
        'observation',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'normalized_value' => 'float',
        ];
    }

    /**
     * @return BelongsTo<ExperienceRevision, $this>
     */
    public function experienceRevision(): BelongsTo
    {
        return $this->belongsTo(ExperienceRevision::class);
    }
}
