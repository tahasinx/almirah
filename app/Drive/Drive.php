<?php

namespace App\Drive;

use App\Jobs\ExamineBlob;
use App\Models\Activity;
use App\Models\Blob;
use App\Models\Node;
use App\Models\User;
use App\Models\Version;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that changes folders and files. The callers have checked the role on the item itself;
 * rules that depend on where it lies are checked here.
 */
class Drive
{
    public function __construct(private readonly Access $access) {}

    /** @param array<string, mixed> $more */
    public function createFolder(User $by, ?Node $parent, string $name, array $more = []): Node
    {
        return DB::transaction(function () use ($by, $parent, $name, $more) {
            $node = Node::create([
                ...$more, 'owner_id' => $this->ownerIn($by, $parent)->id, 'parent_id' => $parent?->id, 'is_folder' => true,
                'name' => $this->cleanName($name), 'mime' => Node::FOLDER, 'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            $this->log($node, $by, 'created');

            return $node;
        });
    }

    /** @param array<string, mixed> $more */
    public function createFile(User $by, ?Node $parent, string $name, Blob $blob, ?string $mime = null, array $more = []): Node
    {
        return DB::transaction(function () use ($by, $parent, $name, $blob, $mime, $more) {
            $owner = $this->ownerIn($by, $parent);
            $this->reserve($owner, $blob);
            $name = $this->cleanName($name);
            $node = Node::create([
                ...$more, 'owner_id' => $owner->id, 'parent_id' => $parent?->id, 'is_folder' => false, 'name' => $name,
                'mime' => Mime::of($name, $mime), 'size' => $blob->size, 'blob_id' => $blob->id, 'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            $this->addVersion($node, $by, $blob);
            $this->log($node, $by, 'uploaded');

            return $node;
        });
    }

    /** New content for a file. The old one stays as a version. */
    public function replaceContent(User $by, Node $node, Blob $blob, ?string $mime = null, string $action = 'updated'): Node
    {
        if ($node->is_folder) {
            throw new DriveException('A folder has no content.');
        }

        return DB::transaction(function () use ($by, $node, $blob, $mime, $action) {
            $this->reserve($node->owner, $blob);
            $node->update([
                'blob_id' => $blob->id, 'size' => $blob->size, 'mime' => $mime ? Mime::of($node->name, $mime) : $node->mime,
                'modified_at' => now(), 'updated_by' => $by->id,
            ]);
            $this->addVersion($node, $by, $blob);
            $this->log($node, $by, $action);

            return $node;
        });
    }

    public function restoreVersion(User $by, Node $node, Version $version): Node
    {
        return $this->replaceContent($by, $node, $version->blob, $version->mime, 'version_restored');
    }

    public function rename(User $by, Node $node, string $name): Node
    {
        $name = $this->cleanName($name);
        if ($name === $node->name) {
            return $node;
        }

        return DB::transaction(function () use ($by, $node, $name) {
            $this->log($node, $by, 'renamed', ['from' => $node->name, 'to' => $name]);
            $node->update(['name' => $name, 'updated_by' => $by->id, 'mime' => $node->is_folder ? $node->mime : Mime::of($name, $node->mime)]);

            return $node;
        });
    }

    public function move(User $by, Node $node, ?Node $to): Node
    {
        if ($node->parent_id === $to?->id) {
            return $node;
        }

        return DB::transaction(function () use ($by, $node, $to) {
            // One move at a time in one drive, or two moves could put two folders into each other.
            User::query()->whereKey($node->owner_id)->lockForUpdate()->first();

            if ($node->owner_id !== $this->ownerIn($by, $to)->id) {
                throw new DriveException('Items cannot move to the drive of somebody else. Make a copy there instead.', 403, 'crossDomainMoveRestriction');
            }
            // Out of the folder that was shared: only the owner may take things away from the others.
            if ($node->owner_id !== $by->id && ($node->parent_id === null || $this->access->role($by, $node->parent()->firstOrFail())?->atLeast(Role::Writer) !== true)) {
                throw DriveException::forbidden();
            }
            if ($to && in_array($node->id, Tree::ancestors($to->id), true)) {
                throw new DriveException('A folder cannot be moved into itself.', 403, 'cannotMoveIntoItself');
            }

            $node->update(['parent_id' => $to?->id, 'updated_by' => $by->id]);
            $this->log($node, $by, 'moved', ['to' => $to?->name]);

            return $node;
        });
    }

    /** Copies a file, or a folder with everything that lies in it now. */
    public function copy(User $by, Node $node, ?Node $to, ?string $name = null): Node
    {
        if ($to && $node->is_folder && in_array($node->id, Tree::ancestors($to->id), true)) {
            throw new DriveException('A folder cannot be copied into itself.', 403, 'cannotCopyIntoItself');
        }

        return DB::transaction(function () use ($by, $node, $to, $name) {
            $name ??= $node->name;
            if (! $node->is_folder) {
                return $this->createFile($by, $to, $name, $node->blob()->firstOrFail(), $node->mime, ['description' => $node->description, 'properties' => $node->properties]);
            }

            $copy = $this->createFolder($by, $to, $name, ['color' => $node->color, 'description' => $node->description]);
            foreach ($node->children()->live()->orderBy('name')->get() as $child) {
                $this->copy($by, $child, $copy);
            }

            return $copy;
        });
    }

    public function trash(User $by, Node $node): void
    {
        if ($node->trashed_at) {
            return;
        }
        if ($node->owner_id !== $by->id && ($node->parent_id === null || $this->access->role($by, $node->parent()->firstOrFail())?->atLeast(Role::Writer) !== true)) {
            throw new DriveException('Only the owner can remove this. You can take it off your list instead.', 403, 'insufficientFilePermissions');
        }

        DB::transaction(function () use ($by, $node) {
            Node::query()->whereIn('id', Tree::subtree($node->id))->whereNull('trashed_at')
                ->update(['trashed_at' => now(), 'trash_root' => $node->id]);
            $this->log($node, $by, 'trashed');
        });
        $node->refresh();
    }

    public function restore(User $by, Node $node): void
    {
        if (! $node->trashed_at) {
            return;
        }

        DB::transaction(function () use ($by, $node) {
            // Only what went with it: a file that was thrown away before stays in the trash.
            Node::query()->where('trash_root', $node->trash_root)->whereIn('id', Tree::subtree($node->id))
                ->update(['trashed_at' => null, 'trash_root' => null]);

            $parent = $node->parent()->first();
            if ($parent?->trashed_at) {
                $node->update(['parent_id' => null]);
            }
            $this->log($node, $by, 'restored');
        });
        $node->refresh();
    }

    /** For good. The contents follow when the sweeper finds that nothing uses them. */
    public function deleteForever(Node $node): void
    {
        DB::transaction(fn () => Tree::delete($node->id));
    }

    public function emptyTrash(User $user): int
    {
        $roots = $user->nodes()->whereColumn('trash_root', 'id')->pluck('id');
        $roots->each(fn (string $id) => DB::transaction(fn () => Tree::delete($id)));

        return $roots->count();
    }

    public function star(User $user, Node $node, bool $on): void
    {
        $on ? DB::table('stars')->insertOrIgnore(['user_id' => $user->id, 'node_id' => $node->id, 'at' => now()])
            : DB::table('stars')->where('user_id', $user->id)->where('node_id', $node->id)->delete();
    }

    public function viewed(User $user, Node $node): void
    {
        DB::table('views')->upsert([['user_id' => $user->id, 'node_id' => $node->id, 'at' => now()]], ['user_id', 'node_id'], ['at']);
    }

    /**
     * Finds or makes the folders of a path such as "Photos/2026". Used when a whole folder is uploaded.
     *
     * @param  array<int, string>  $names
     */
    public function folderAt(User $by, ?Node $parent, array $names): ?Node
    {
        foreach ($names as $name) {
            $name = $this->cleanName($name);
            // The lock keeps files that arrive side by side from making the same folder twice.
            $parent = DB::transaction(function () use ($by, $parent, $name) {
                $owner = $this->ownerIn($by, $parent);
                User::query()->whereKey($owner->id)->lockForUpdate()->first();

                return $this->siblings($owner, $parent)->where('is_folder', true)->where('name', $name)->first()
                    ?? $this->createFolder($by, $parent, $name);
            });
        }

        return $parent;
    }

    public function sameName(User $by, ?Node $parent, string $name): ?Node
    {
        return $this->siblings($this->ownerIn($by, $parent), $parent)->where('is_folder', false)->where('name', $this->cleanName($name))->latest('created_at')->first();
    }

    /** @param array<string, mixed> $data */
    public function log(Node $node, ?User $by, string $action, array $data = []): void
    {
        Activity::create(['node_id' => $node->id, 'user_id' => $by?->id, 'action' => $action, 'data' => $data ?: null]);
    }

    /** What lies in a shared folder belongs to the owner of the folder, and counts for them. */
    public function ownerIn(User $by, ?Node $parent): User
    {
        if ($parent && ! $parent->is_folder) {
            throw new DriveException('Files can only be put into folders.', 403, 'parentNotAFolder');
        }

        return $parent ? $parent->owner : $by;
    }

    public function cleanName(string $name): string
    {
        // A slash is allowed, as in Google Drive. Control characters are not.
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', Str::limit(mb_scrub($name), 255, '')));

        return $name !== '' ? $name : throw new DriveException('Write a name.');
    }

    /** Throws if there is no room for the content. Must run in a transaction. */
    public function reserve(User $owner, Blob $blob): void
    {
        $owner = User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
        if ($owner->quota === null) {
            return;
        }

        $has = DB::table('versions')->join('nodes', 'nodes.id', '=', 'versions.node_id')
            ->where('nodes.owner_id', $owner->id)->where('versions.blob_id', $blob->id)->exists();
        if (! $has && $owner->usage() + $blob->size > $owner->quota) {
            throw new DriveException('There is not enough room left in this drive.', 403, 'storageQuotaExceeded');
        }
    }

    private function addVersion(Node $node, User $by, Blob $blob): void
    {
        $node->versions()->create(['blob_id' => $blob->id, 'mime' => $node->mime, 'name' => $node->name, 'user_id' => $by->id]);
        if (! $blob->examined_at) {
            ExamineBlob::dispatch($blob->id)->afterCommit();
        }
    }

    /** @return Builder<Node> */
    private function siblings(User $owner, ?Node $parent): Builder
    {
        return Node::query()->live()->where('owner_id', $owner->id)->where('parent_id', $parent?->id);
    }

    /**
     * @param  Collection<int, Node>  $nodes
     * @return array<string, true> ids of those with a star
     */
    public function starred(User $user, Collection $nodes): array
    {
        return array_fill_keys(DB::table('stars')->where('user_id', $user->id)->whereIn('node_id', $nodes->modelKeys())->pluck('node_id')->all(), true);
    }
}
