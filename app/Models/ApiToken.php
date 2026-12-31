<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property bool $read_only
 * @property ?Carbon $last_used_at
 * @property ?Carbon $expires_at
 * @property-read User $user
 */
class ApiToken extends Model
{
    protected $guarded = [];

    protected $hidden = ['hash'];

    protected $casts = ['read_only' => 'boolean', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Only the hash is stored, so the text is shown once. */
    public static function issue(User $user, string $name, bool $readOnly = false, ?Carbon $expiresAt = null): string
    {
        $plain = 'alm_'.Str::random(44);
        $user->tokens()->create(['name' => $name, 'hash' => hash('sha256', $plain), 'read_only' => $readOnly, 'expires_at' => $expiresAt]);

        return $plain;
    }

    public static function find(string $plain): ?self
    {
        return self::query()->with('user')->where('hash', hash('sha256', $plain))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
    }
}
