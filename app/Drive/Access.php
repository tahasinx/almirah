<?php

namespace App\Drive;

use App\Models\Node;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Who may do what. A permission on a folder holds for everything in it. */
class Access
{
    public function __construct(private readonly ?Session $session = null) {}

    public function role(?User $user, Node $node): ?Role
    {
        if ($user && $node->owner_id === $user->id) {
            return Role::Owner;
        }

        $role = $this->permissions($node)->reduce(function (?Role $best, Permission $permission) use ($user) {
            $counts = $permission->type === 'anyone'
                ? $permission->password === null || $this->unlocked($permission)
                : $user && $permission->user_id === $user->id;

            return $counts ? Role::higher($best, $permission->role) : $best;
        });

        // Changes need a name to put to them, so visitors without an account only look.
        return $user || ! $role ? $role : Role::Reader;
    }

    /**
     * The item, if this person has at least this role on it. Otherwise it does not exist for them,
     * unless they can see it already.
     */
    public function find(?User $user, string $id, Role $needed = Role::Reader, bool $trashed = false): Node
    {
        $node = Node::query()->find($id) ?? throw DriveException::notFound();
        $role = $this->role($user, $node) ?? throw DriveException::notFound();

        // The trash is private to those who can put things back.
        if ($node->trashed_at && ! ($trashed && $role->atLeast(Role::Writer))) {
            throw DriveException::notFound();
        }
        if (! $role->atLeast($needed)) {
            throw DriveException::forbidden();
        }

        return $node;
    }

    /** @return Collection<int, Permission> those in force on the item, its own and those of the folders above */
    public function permissions(Node $node): Collection
    {
        return Permission::query()->whereIn('node_id', Tree::ancestors($node->id))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get();
    }

    /** A link with a password that this visitor has not entered yet. */
    public function lockedLink(?User $user, Node $node): ?Permission
    {
        if ($this->role($user, $node)) {
            return null;
        }

        return $this->permissions($node)->first(fn (Permission $p) => $p->type === 'anyone' && $p->password !== null);
    }

    public function unlock(Permission $permission): void
    {
        $this->session?->put("unlocked.{$permission->id}", sha1((string) $permission->password));
    }

    private function unlocked(Permission $permission): bool
    {
        // Changing the password locks the link again.
        return $this->session?->get("unlocked.{$permission->id}") === sha1((string) $permission->password);
    }

    /** @return Builder<Node> everything that is theirs or was shared with them by name */
    public function reachable(User $user): Builder
    {
        return Node::query()->where(fn (Builder $q) => $q
            ->where('nodes.owner_id', $user->id)
            ->orWhereRaw('nodes.id in ('.Tree::below('select node_id from permissions where user_id = ? and (expires_at is null or expires_at > ?)').')', [$user->id, now()]));
    }
}
