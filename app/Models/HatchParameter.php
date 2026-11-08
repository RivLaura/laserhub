<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HatchParameter extends Model
{
    use HasFactory;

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
        ];
    }

    public function hatchConfiguration(): BelongsTo
    {
        return $this->belongsTo(HatchConfiguration::class);
    }
}