<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $action
 * @property ?array<string, mixed> $data
 * @property Carbon $created_at
 * @property-read ?User $user
 */
class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
