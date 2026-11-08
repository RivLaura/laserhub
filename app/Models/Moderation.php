<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Moderation extends Model
{
    protected $fillable = [
        'experience_revision_id',
        'moderator_id',
        'decision',
        'reason',
        'observation',
        'reviewed_at',
        'review_type',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }
}
