<?php

namespace App\Drive\Query;

use App\Drive\Tree;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * What people type into the search box: words, "exact words", and filters such as
 *     type:pdf  owner:me  owner:rina@example.com  is:starred  in:<folder>  before:2026-05-01  after:2026-01-01  -draft
 */
class SearchBox
{
    /** Kinds that people think in, and the types behind them. */
    public const TYPES = [
        'folder' => [Node::FOLDER],
        'image' => ['image/%'], 'video' => ['video/%'], 'audio' => ['audio/%'],
        'pdf' => ['application/pdf'],
        'document' => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.%', 'application/vnd.oasis.opendocument.text', 'text/plain', 'text/markdown', 'application/rtf'],
        'spreadsheet' => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.%', 'application/vnd.oasis.opendocument.spreadsheet', 'text/csv'],
        'presentation' => ['application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.%', 'application/vnd.oasis.opendocument.presentation'],
        'archive' => ['application/zip', 'application/x-7z-compressed', 'application/gzip', 'application/x-tar', 'application/vnd.rar', 'application/x-rar-compressed'],
    ];

    /** @param Builder<Node> $query */
    public static function apply(Builder $query, string $text, User $user): void
    {
        preg_match_all('/(?<not>-)?(?:(?<key>type|owner|is|in|before|after):)?(?:"(?<quoted>[^"]*)"|(?<word>\S+))/u', $text, $parts, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach (array_slice($parts, 0, 20) as $part) {
            $value = $part['quoted'] ?? $part['word'] ?? '';
            if ($value === '') {
                continue;
            }
            $condition = self::condition($part['key'] ?? null, $value, $user);
            $part['not'] ? $query->whereNot($condition) : $query->where($condition);
        }
    }

    private static function condition(?string $key, string $value, User $user): callable
    {
        return match ($key) {
            'type' => fn (Builder $q) => self::type($q, Str::lower($value)),
            'owner' => fn (Builder $q) => Conditions::ownedBy($q, $user, $value),
            'is' => match ($value) {
                'starred' => fn (Builder $q) => Conditions::starredBy($q, $user),
                'shared' => fn (Builder $q) => $q->whereHas('permissions'),
                default => fn (Builder $q) => $q->whereRaw('1 = 0'),
            },
            'in' => fn (Builder $q) => $q->whereRaw('nodes.id in ('.Tree::below('?').')', [$value])->where('nodes.id', '!=', $value),
            'before' => fn (Builder $q) => $q->where('nodes.modified_at', '<', self::day($value)),
            'after' => fn (Builder $q) => $q->where('nodes.modified_at', '>=', self::day($value)),
            default => fn (Builder $q) => Conditions::anywhereHas($q, $value),
        };
    }

    /** @param Builder<Node> $q */
    private static function type(Builder $q, string $value): void
    {
        $patterns = self::TYPES[$value] ?? null;
        $patterns ? array_walk($patterns, fn (string $pattern) => $q->orWhereLike('nodes.mime', $pattern))
            : $q->whereLike('nodes.name', '%.'.Conditions::escape($value));
    }

    private static function day(string $value): Carbon
    {
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (Throwable) {
            return Carbon::create(1970);
        }
    }
}
