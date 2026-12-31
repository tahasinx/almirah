<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    public const DEFAULTS = ['members_can_invite' => true, 'members_can_link' => true];

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    public static function allows(string $key): bool
    {
        return (bool) (self::query()->find($key)->value ?? self::DEFAULTS[$key]);
    }

    /** @return array<string, bool> */
    public static function everything(): array
    {
        return array_map(boolval(...), [...self::DEFAULTS, ...self::query()->whereIn('key', array_keys(self::DEFAULTS))->get()->mapWithKeys(fn (Setting $s) => [$s->key => $s->value])->all()]);
    }
}
