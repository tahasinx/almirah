<?php

namespace App\Http;

use App\Drive\Access;
use App\Drive\Drive;
use App\Drive\Role;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Items as the interface gets them. */
class Items
{
    public function __construct(private readonly Access $access, private readonly Drive $drive) {}

    /**
     * @param  Collection<int, Node>  $nodes
     * @return array<int, array<string, mixed>>
     */
    public function many(Collection $nodes, ?User $user, bool $sharedAbove = false, ?Role $roleAbove = null): array
    {
        $nodes->loadMissing(['owner:id,name,email', 'editor:id,name', 'blob:id,sha256,has_thumbnail,width,height']);
        $nodes->loadExists('permissions');
        $starred = $user ? $this->drive->starred($user, $nodes) : [];

        return $nodes->map(fn (Node $node) => [
            'id' => $node->id,
            'name' => $node->name,
            'folder' => $node->is_folder,
            'mime' => $node->mime,
            'size' => $node->size,
            'color' => $node->color,
            'parent' => $node->parent_id,
            'modified' => $node->modified_at->toIso8601ZuluString(),
            'created' => $node->created_at->toIso8601ZuluString(),
            'trashed' => $node->trashed_at?->toIso8601ZuluString(),
            // Visitors who only have a link do not learn the address of the owner.
            'owner' => ['name' => $node->owner->name, 'email' => $user ? $node->owner->email : null, 'me' => $node->owner_id === $user?->id],
            'editor' => $node->updated_by && $node->updated_by === $user?->id ? null : $node->editor?->name,
            'starred' => isset($starred[$node->id]),
            'shared' => $sharedAbove || $node->getAttribute('permissions_exists'),
            'role' => ($roleAbove === Role::Owner ? $roleAbove : $this->access->role($user, $node))?->value,
            'thumbnail' => $node->blob?->has_thumbnail ? route('thumbnail', [$node->id, 'v' => substr($node->blob->sha256, 0, 12)], false) : null,
            'width' => $node->blob?->width,
            'height' => $node->blob?->height,
            'version' => $node->blob ? substr($node->blob->sha256, 0, 12) : null,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function one(Node $node, ?User $user): array
    {
        return $this->many(new Collection([$node]), $user)[0];
    }
}
