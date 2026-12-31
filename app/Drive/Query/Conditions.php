<?php

namespace App\Drive\Query;

use App\Models\Node;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder as Contract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** The conditions that both the search box and the API can ask for. */
class Conditions
{
    /** @param Builder<Node> $q */
    public static function nameHas(Builder $q, string $text): void
    {
        $q->whereLike('nodes.name', '%'.self::escape($text).'%');
    }

    /** @param Builder<Node> $q */
    public static function anywhereHas(Builder $q, string $text): void
    {
        $like = '%'.self::escape($text).'%';
        $q->where(fn (Builder $q) => $q->whereLike('nodes.name', $like)
            // The checks for null keep "not" working: in SQL, not unknown is unknown.
            ->orWhere(fn (Builder $q) => $q->whereNotNull('nodes.description')->whereLike('nodes.description', $like))
            ->orWhere(fn (Builder $q) => $q->whereNotNull('nodes.blob_id')->whereIn('nodes.blob_id', DB::table('blob_texts')->select('blob_id')->whereLike('body', $like))));
    }

    /** @param Builder<Node> $q */
    public static function starredBy(Builder $q, User $user): void
    {
        $q->whereIn('nodes.id', DB::table('stars')->select('node_id')->where('user_id', $user->id));
    }

    /** @param Builder<Node> $q */
    public static function sharedWith(Builder $q, User $user): void
    {
        $q->whereIn('nodes.id', self::permissionsOf($user));
    }

    /** @param Builder<Node> $q */
    public static function ownedBy(Builder $q, User $me, string $who): void
    {
        $who === 'me' ? $q->where('nodes.owner_id', $me->id)
            : $q->whereIn('nodes.owner_id', User::query()->select('id')->where('email', mb_strtolower($who)));
    }

    public static function permissionsOf(User $user): Contract|QueryBuilder
    {
        return DB::table('permissions')->select('node_id')->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** % and _ are ordinary letters for the person who types them. */
    public static function escape(string $text): string
    {
        return addcslashes($text, '\\%_');
    }
}
