<?php

namespace App\Models;

use App\Models\Concerns\ClassifiesLaserParameter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HatchParameter extends Model
{
    use ClassifiesLaserParameter;

    protected $fillable = [
        'hatch_configuration_id',
        'name',
        'value',
        'unit',
        'value_type',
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
     * @return BelongsTo<HatchConfiguration, $this>
     */
    public function hatchConfiguration(): BelongsTo
    {
        return $this->belongsTo(HatchConfiguration::class);
    }
}
