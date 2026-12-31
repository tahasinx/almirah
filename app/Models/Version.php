<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $node_id
 * @property int $blob_id
 * @property string $mime
 * @property string $name
 * @property bool $keep
 * @property Carbon $created_at
 * @property-read Blob $blob
 * @property-read ?User $user
 */
class Version extends Model
{
    public const UPDATED_AT = null;

    protected $attributes = ['keep' => false];

    protected $guarded = [];

    protected $casts = ['keep' => 'boolean'];

    /** @return BelongsTo<Blob, $this> */
    public function blob(): BelongsTo
    {
        return $this->belongsTo(Blob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
