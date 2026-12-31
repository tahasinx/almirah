<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A folder or a file. An item without a parent lies in "My Drive" of its owner.
 *
 * @property string $id
 * @property int $owner_id
 * @property ?string $parent_id
 * @property bool $is_folder
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property ?int $blob_id
 * @property ?string $color
 * @property ?string $description
 * @property ?array<string, array<string, string>> $properties
 * @property bool $writers_can_share
 * @property ?int $created_by
 * @property ?int $updated_by
 * @property ?Carbon $trashed_at
 * @property ?string $trash_root
 * @property Carbon $modified_at
 * @property Carbon $created_at
 * @property-read User $owner
 * @property-read ?User $editor
 * @property-read ?Blob $blob
 */
class Node extends Model
{
    public const FOLDER = 'application/vnd.google-apps.folder';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = ['parent_id' => null, 'blob_id' => null, 'size' => 0, 'color' => null, 'description' => null, 'properties' => null, 'writers_can_share' => true, 'trashed_at' => null, 'trash_root' => null];

    protected $guarded = [];

    protected $casts = [
        'is_folder' => 'boolean', 'size' => 'integer', 'properties' => 'array', 'writers_can_share' => 'boolean',
        'trashed_at' => 'datetime', 'modified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Node $node) {
            // The id is the secret of a link, so it is long and random.
            $node->id ??= Str::random(28);
            $node->modified_at ??= now();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<Blob, $this> */
    public function blob(): BelongsTo
    {
        return $this->belongsTo(Blob::class);
    }

    /** @return BelongsTo<Node, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Node::class, 'parent_id');
    }

    /** @return HasMany<Node, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Node::class, 'parent_id');
    }

    /** @return HasMany<Version, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(Version::class);
    }

    /** @return HasMany<Permission, $this> */
    public function permissions(): HasMany
    {
        return $this->hasMany(Permission::class);
    }

    /** @return HasMany<Comment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @param Builder<Node> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('nodes.trashed_at');
    }

    public function extension(): string
    {
        return $this->is_folder ? '' : Str::lower(pathinfo($this->name, PATHINFO_EXTENSION));
    }
}
