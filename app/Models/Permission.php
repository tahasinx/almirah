<?php

namespace App\Models;

use App\Drive\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $node_id
 * @property string $type
 * @property Role $role
 * @property ?int $user_id
 * @property ?string $email
 * @property ?string $password
 * @property ?Carbon $expires_at
 * @property-read ?User $user
 * @property-read Node $node
 */
class Permission extends Model
{
    protected $attributes = ['user_id' => null, 'email' => null, 'password' => null, 'expires_at' => null];

    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['role' => Role::class, 'password' => 'hashed', 'expires_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Node, $this> */
    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
