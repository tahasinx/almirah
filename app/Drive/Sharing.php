<?php

namespace App\Drive;

use App\Mail\ItemShared;
use App\Models\Node;
use App\Models\Permission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class Sharing
{
    public function __construct(private readonly Access $access, private readonly Drive $drive) {}

    public function withPerson(User $by, Node $node, string $email, Role $role, bool $notify = true, ?string $message = null): Permission
    {
        $this->mayShare($by, $node, $role);
        $email = mb_strtolower(trim($email));
        $user = User::query()->where('email', $email)->first();
        if ($user?->id === $node->owner_id) {
            throw new DriveException('This person owns the item.', 400, 'cannotShareWithOwner');
        }
        if (! $user && ! $by->is_admin && ! Setting::allows('members_can_invite')) {
            throw new DriveException('Nobody here has this email address. Only an administrator can invite new people.', 403, 'invalidSharingRequest');
        }

        $permission = DB::transaction(function () use ($by, $node, $user, $email, $role) {
            $permission = Permission::query()->updateOrCreate(
                ['node_id' => $node->id, ...($user ? ['user_id' => $user->id] : ['email' => $email])],
                ['type' => 'user', 'role' => $role, 'created_by' => $by->id],
            );
            $this->drive->log($node, $by, 'shared', ['with' => $user->name ?? $email, 'role' => $role->value]);

            return $permission;
        });

        if ($notify) {
            Mail::to($user ?? $email)->locale($user->locale ?? $by->locale)->queue(new ItemShared($node, $by, $permission, $message));
        }

        return $permission;
    }

    /**
     * Opens the item to everybody who has the link.
     *
     * @param  string|false|null  $password  false leaves it as it is
     */
    public function withLink(User $by, Node $node, Role $role, string|false|null $password = false, Carbon|false|null $expiresAt = false): Permission
    {
        $this->mayShare($by, $node, $role);
        if (! $by->is_admin && ! Setting::allows('members_can_link')) {
            throw new DriveException('Links for everybody are switched off here.', 403, 'publishOutNotPermitted');
        }

        return DB::transaction(function () use ($by, $node, $role, $password, $expiresAt) {
            $permission = Permission::query()->firstOrNew(['node_id' => $node->id, 'type' => 'anyone'], ['created_by' => $by->id]);
            $isNew = ! $permission->exists;
            $permission->role = $role;
            if ($password !== false) {
                $permission->password = $password;
            }
            if ($expiresAt !== false) {
                $permission->expires_at = $expiresAt;
            }
            $permission->save();
            if ($isNew) {
                $this->drive->log($node, $by, 'link_on', ['role' => $role->value]);
            }

            return $permission;
        });
    }

    public function changeRole(User $by, Permission $permission, Role $role): Permission
    {
        $this->mayShare($by, $permission->node, $role);
        $permission->update(['role' => $role]);

        return $permission;
    }

    public function remove(User $by, Permission $permission): void
    {
        $node = $permission->node;
        // Everybody may leave. Taking others out needs the right to share.
        if ($permission->user_id !== $by->id) {
            $this->mayShare($by, $node, Role::Reader);
        }

        DB::transaction(function () use ($by, $permission, $node) {
            $this->drive->log($node, $by, $permission->type === 'anyone' ? 'link_off' : 'unshared', ['with' => $permission->user->name ?? $permission->email]);
            $permission->delete();
        });
    }

    public function canShare(User $by, Node $node): bool
    {
        $role = $this->access->role($by, $node);

        return $role === Role::Owner || ($role === Role::Writer && $node->writers_can_share);
    }

    /** Whoever was invited by email gets what was shared, once the address is proven to be theirs. */
    public function claim(User $user): void
    {
        Permission::query()->where('email', $user->email)->get()->each(function (Permission $permission) use ($user) {
            $taken = Permission::query()->where('node_id', $permission->node_id)->where('user_id', $user->id)->exists();
            $taken || $permission->node->owner_id === $user->id ? $permission->delete() : $permission->update(['user_id' => $user->id, 'email' => null]);
        });
    }

    private function mayShare(User $by, Node $node, Role $role): void
    {
        if ($role === Role::Owner) {
            throw new DriveException('The owner of an item cannot be changed.', 403, 'invalidSharingRequest');
        }
        if (! $this->canShare($by, $node)) {
            throw DriveException::forbidden();
        }
    }
}
