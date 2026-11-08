<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Photo extends Model
{
    use HasFactory;

    protected $fillable = [
        'experience_revision_id',
        'path',
        'file_name',
        'mime_type',
        'file_size',
        'alt_text',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'display_order' => 'integer',
        ];
    }

    public function experienceRevision(): BelongsTo
    {
        return $this->belongsTo(ExperienceRevision::class);
    }
}