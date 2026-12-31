<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property ?string $parent_id
 * @property ?string $node_id
 * @property array<string, mixed> $metadata
 * @property ?int $size
 * @property int $received
 * @property ?string $result_id
 * @property Carbon $expires_at
 * @property-read User $user
 */
class Upload extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = ['parent_id' => null, 'node_id' => null, 'size' => null, 'received' => 0, 'result_id' => null];

    protected $guarded = [];

    protected $casts = ['metadata' => 'array', 'size' => 'integer', 'received' => 'integer', 'expires_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
