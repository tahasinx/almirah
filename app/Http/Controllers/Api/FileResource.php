<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\Node;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Items in the shape of files in the Google Drive API v3. */
class FileResource
{
    public const DEFAULT_FIELDS = 'kind,id,name,mimeType';

    /** The colours of the interface and what Google writes for them. */
    public const COLORS = ['brass' => '#fad165', 'red' => '#f83a22', 'orange' => '#ff7537', 'green' => '#7bd148', 'teal' => '#92e1c0', 'blue' => '#4986e7', 'purple' => '#a47ae2', 'pink' => '#f691b2', 'grey' => '#8f8f8f'];

    public function __construct(private readonly Access $access, private readonly Sharing $sharing) {}

    /** The id of "My Drive", which is not a row here. */
    public static function rootId(User $user): string
    {
        return '0A'.substr(hash('sha256', "root:{$user->id}"), 0, 17);
    }

    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @return array<string, mixed> */
    public static function user(?User $user, User $me): ?array
    {
        return $user ? [
            'kind' => 'drive#user', 'displayName' => $user->name, 'me' => $user->id === $me->id,
            'permissionId' => (string) $user->id, 'emailAddress' => $user->email,
        ] : null;
    }

    /** @return array<string, mixed> */
    public function root(User $me): array
    {
        return [
            'kind' => 'drive#file', 'id' => self::rootId($me), 'name' => 'My Drive', 'mimeType' => Node::FOLDER, 'starred' => false, 'trashed' => false,
            'explicitlyTrashed' => false, 'spaces' => ['drive'], 'createdTime' => self::time($me->created_at), 'modifiedTime' => self::time($me->created_at),
            'owners' => [self::user($me, $me)], 'ownedByMe' => true, 'shared' => false,
            'capabilities' => ['canAddChildren' => true, 'canListChildren' => true, 'canEdit' => true, 'canShare' => false, 'canRename' => false, 'canTrash' => false, 'canDelete' => false],
        ];
    }

    /** @return array<string, mixed> */
    public function one(Node $node, User $me, Fields $fields): array
    {
        $role = $this->access->role($me, $node);
        $mine = $role === Role::Owner;
        $writes = $role?->atLeast(Role::Writer) ?? false;

        // Things that cost a query are only worked out if somebody asked for them.
        $lazy = [
            'parents' => fn () => $node->parent_id === null ? ($mine ? [self::rootId($me)] : null)
                : ($mine || $this->access->role($me, $node->parent()->firstOrFail()) ? [$node->parent_id] : null),
            'starred' => fn () => DB::table('stars')->where(['user_id' => $me->id, 'node_id' => $node->id])->exists(),
            'viewedByMeTime' => fn () => ($at = DB::table('views')->where(['user_id' => $me->id, 'node_id' => $node->id])->value('at')) ? self::time(now()->parse($at)) : null,
            'viewedByMe' => fn () => DB::table('views')->where(['user_id' => $me->id, 'node_id' => $node->id])->exists(),
            'owners' => fn () => [self::user($node->owner, $me)],
            'lastModifyingUser' => fn () => self::user($node->editor, $me),
            'shared' => fn () => $this->access->permissions($node)->isNotEmpty(),
            'sharedWithMeTime' => fn () => self::time(Permission::query()->where(['node_id' => $node->id, 'user_id' => $me->id])->first()?->created_at),
            'permissions' => fn () => $writes ? $this->permissions($node, $me) : null,
            'permissionIds' => fn () => $writes ? array_column($this->permissions($node, $me), 'id') : null,
            'headRevisionId' => fn () => $node->is_folder ? null : (string) $node->versions()->max('id'),
            'version' => fn () => (string) ($node->activities()->max('id') ?? 1),
            'md5Checksum' => fn () => $node->blob?->md5,
            'sha256Checksum' => fn () => $node->blob?->sha256,
            'hasThumbnail' => fn () => (bool) $node->blob?->has_thumbnail,
            'thumbnailLink' => fn () => $node->blob?->has_thumbnail ? route('thumbnail', $node->id) : null,
            'capabilities' => fn () => [
                'canAddChildren' => $node->is_folder && $writes, 'canListChildren' => $node->is_folder, 'canComment' => $role?->atLeast(Role::Commenter) ?? false,
                'canCopy' => ! $node->is_folder, 'canDelete' => $mine, 'canDownload' => ! $node->is_folder, 'canEdit' => $writes, 'canModifyContent' => $writes && ! $node->is_folder,
                'canRename' => $writes, 'canReadRevisions' => ! $node->is_folder, 'canShare' => $this->sharing->canShare($me, $node), 'canTrash' => $writes, 'canUntrash' => $writes,
            ],
        ];

        $plain = [
            'kind' => 'drive#file', 'id' => $node->id, 'name' => $node->name, 'mimeType' => $node->mime, 'description' => $node->description,
            'trashed' => $node->trashed_at !== null, 'explicitlyTrashed' => $node->trash_root === $node->id, 'trashedTime' => self::time($node->trashed_at),
            'spaces' => ['drive'], 'createdTime' => self::time($node->created_at), 'modifiedTime' => self::time($node->modified_at),
            'ownedByMe' => $mine, 'writersCanShare' => $node->writers_can_share, 'viewersCanCopyContent' => true, 'copyRequiresWriterPermission' => false,
            'webViewLink' => route('open', $node->id), 'webContentLink' => $node->is_folder ? null : route('download', $node->id),
            'properties' => $node->properties['properties'] ?? null, 'appProperties' => $node->properties['appProperties'] ?? null,
            'folderColorRgb' => $node->is_folder ? self::COLORS[$node->color ?? 'brass'] : null,
            ...($node->is_folder ? [] : [
                'size' => (string) $node->size, 'quotaBytesUsed' => (string) $node->size, 'originalFilename' => $node->name,
                'fileExtension' => $node->extension(), 'fullFileExtension' => $node->extension(),
            ]),
        ];

        foreach ($lazy as $key => $value) {
            if ($fields->wants($key)) {
                $plain[$key] = $value();
            }
        }

        return $fields->of(array_filter($plain, fn ($value) => $value !== null));
    }

    /** @return array<int, array<string, mixed>> */
    public function permissions(Node $node, User $me): array
    {
        return [
            ['kind' => 'drive#permission', 'id' => 'owner', 'type' => 'user', 'role' => 'owner', 'emailAddress' => $node->owner->email, 'displayName' => $node->owner->name, 'deleted' => false, 'pendingOwner' => false],
            ...$this->access->permissions($node)->load('user')->map(fn (Permission $p) => self::permission($p))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function permission(Permission $p): array
    {
        return array_filter([
            'kind' => 'drive#permission', 'id' => (string) $p->id, 'type' => $p->type, 'role' => $p->role->value,
            'emailAddress' => $p->user->email ?? $p->email, 'displayName' => $p->user?->name, 'expirationTime' => self::time($p->expires_at),
            'allowFileDiscovery' => $p->type === 'anyone' ? false : null, 'deleted' => $p->type === 'user' ? false : null,
        ], fn ($value) => $value !== null);
    }
}
