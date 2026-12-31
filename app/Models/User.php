<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property bool $is_admin
 * @property ?int $quota
 * @property string $locale
 * @property ?string $two_factor_secret
 * @property ?array<int, string> $recovery_codes
 * @property ?Carbon $two_factor_at
 * @property ?Carbon $disabled_at
 * @property Carbon $created_at
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['is_admin' => false, 'quota' => null, 'locale' => 'en', 'two_factor_secret' => null, 'recovery_codes' => null, 'two_factor_at' => null, 'disabled_at' => null];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'is_admin' => 'boolean', 'quota' => 'integer',
            'two_factor_secret' => 'encrypted', 'recovery_codes' => 'encrypted:array',
            'two_factor_at' => 'datetime', 'disabled_at' => 'datetime',
        ];
    }

    public function preferredLocale(): string
    {
        return $this->locale;
    }

    /** @return HasMany<Node, $this> */
    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class, 'owner_id');
    }

    /** @return HasMany<ApiToken, $this> */
    public function tokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /** @return BelongsToMany<Node, $this> */
    public function stars(): BelongsToMany
    {
        return $this->belongsToMany(Node::class, 'stars')->withPivot('at');
    }

    /** @return BelongsToMany<Node, $this> */
    public function views(): BelongsToMany
    {
        return $this->belongsToMany(Node::class, 'views')->withPivot('at');
    }

    /** Bytes in use, older versions and the trash included. The same content counts once. */
    public function usage(): int
    {
        return (int) DB::table('blobs')->whereIn('id', DB::table('versions')
            ->join('nodes', 'nodes.id', '=', 'versions.node_id')
            ->where('nodes.owner_id', $this->id)->select('versions.blob_id'))->sum('size');
    }
}
