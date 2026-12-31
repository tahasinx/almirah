<?php

namespace App\Drive;

use Illuminate\Support\Facades\DB;

/** Walks up and down the folders with one query each. */
class Tree
{
    /** @return array<int, string> the item itself first, the topmost folder last */
    public static function ancestors(string $id): array
    {
        return array_column(DB::select('
            with recursive up (id, parent_id, depth) as (
                select id, parent_id, 0 from nodes where id = ?
                union all
                select n.id, n.parent_id, up.depth + 1 from nodes n join up on n.id = up.parent_id
            )
            select id from up order by depth', [$id]), 'id');
    }

    /** @return array<int, string> the item itself first, then everything in it */
    public static function subtree(string $id): array
    {
        return array_column(DB::select('
            with recursive down (id, depth) as (
                select id, 0 from nodes where id = ?
                union all
                select n.id, down.depth + 1 from nodes n join down on n.parent_id = down.id
            )
            select id from down order by depth', [$id]), 'id');
    }

    /**
     * Deletes the item and all that is in it, the deepest first: MySQL follows a cascade
     * through 15 levels only, and folders can be deeper.
     */
    public static function delete(string $id): void
    {
        $levels = DB::select('
            with recursive down (id, depth) as (
                select id, 0 from nodes where id = ?
                union all
                select n.id, down.depth + 1 from nodes n join down on n.parent_id = down.id
            )
            select id, depth from down', [$id]);

        collect($levels)->groupBy('depth')->sortKeysDesc()->each(
            fn ($level) => $level->pluck('id')->chunk(500)->each(fn ($ids) => DB::table('nodes')->whereIn('id', $ids)->delete()));
    }

    /** A query for the ids of these items and everything in them. */
    public static function below(string $roots): string
    {
        return "with recursive down (id) as (
                select id from nodes where id in ($roots)
                union
                select n.id from nodes n join down on n.parent_id = down.id
            )
            select id from down";
    }
}
