<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExperienceEmbedding extends Model
{
    protected $fillable = [
        'experience_revision_id',
        'provider',
        'model',
        'dimensions',
        'vector',
        'content_hash',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'dimensions' => 'integer',
            'vector' => 'array',
            'metadata' => 'array',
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
