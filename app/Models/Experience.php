<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Experience extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'user_id',
        'status',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ExperienceRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(ExperienceRevision::class);
    }

    /**
     * @return HasOne<ExperienceRevision, $this>
     */
    public function latestRevision(): HasOne
    {
        return $this->hasOne(ExperienceRevision::class)
            ->ofMany('version_number', 'max');
    }
}
