<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Downloads;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Drive\Tree;
use App\Http\Items;
use App\Models\Activity;
use App\Models\Node;
use App\Models\Permission;
use App\Models\Version;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** What one can do with items. All answers are JSON. */
class ItemController extends Controller
{
    public const COLORS = ['brass', 'red', 'orange', 'green', 'teal', 'blue', 'purple', 'pink', 'grey'];

    public function __construct(private readonly Access $access, private readonly Drive $drive, private readonly Items $items) {}

    public function show(Request $request, Sharing $sharing, string $id): JsonResponse
    {
        $user = $request->user();
        $node = $this->access->find($user, $id, trashed: true);
        $folder = $node->is_folder ? Node::query()->whereKey(Tree::subtree($id))->where('is_folder', false)->selectRaw('count(*) as files, coalesce(sum(size), 0) as size')->toBase()->first() : null;
        $permissions = $this->access->permissions($node)->load('user:id,name,email', 'node:id,name');

        return response()->json([
            'item' => $this->items->one($node, $user),
            'description' => $node->description,
            'writersCanShare' => $node->writers_can_share,
            'content' => $folder ? ['files' => (int) $folder->files, 'size' => (int) $folder->size] : null,
            'place' => $node->parent && $this->access->role($user, $node->parent) ? ['id' => $node->parent->id, 'name' => $node->parent->name] : null,
            'canShare' => $sharing->canShare($user, $node),
            'owner' => ['name' => $node->owner->name, 'email' => $node->owner->email],
            'people' => $permissions->where('type', 'user')->map(fn (Permission $p) => [
                'id' => $p->id, 'name' => $p->user?->name, 'email' => $p->user->email ?? $p->email, 'role' => $p->role->value, 'me' => $p->user_id === $user->id,
                'from' => $p->node_id === $node->id ? null : ['id' => $p->node_id, 'name' => $p->node->name],
            ])->values(),
            'links' => $permissions->where('type', 'anyone')->map(fn (Permission $p) => [
                'id' => $p->id, 'role' => $p->role->value, 'password' => $p->password !== null, 'expires' => $p->expires_at?->toIso8601ZuluString(),
                'from' => $p->node_id === $node->id ? null : ['id' => $p->node_id, 'name' => $p->node->name],
            ])->values(),
            'versions' => $node->is_folder ? [] : $node->versions()->with('user:id,name', 'blob:id,size')->latest('id')->limit(200)->get()->map(fn (Version $v) => [
                'id' => $v->id, 'size' => $v->blob->size, 'by' => $v->user?->name, 'at' => $v->created_at->toIso8601ZuluString(), 'keep' => $v->keep,
            ]),
            'activity' => $node->activities()->with('user:id,name')->latest('id')->limit(100)->get()->map(fn (Activity $a) => [
                'id' => $a->id, 'by' => $a->user?->name, 'action' => $a->action, 'data' => $a->data ?? (object) [], 'at' => $a->created_at->toIso8601ZuluString(),
            ]),
        ]);
    }

    public function createFolder(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string', 'parent' => 'nullable|string']);
        $parent = isset($data['parent']) ? $this->access->find($request->user(), $data['parent'], Role::Writer) : null;

        return response()->json($this->items->one($this->drive->createFolder($request->user(), $parent, $data['name']), $request->user()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string', 'color' => ['sometimes', 'nullable', Rule::in(self::COLORS)],
            'description' => 'sometimes|nullable|string|max:25000', 'writersCanShare' => 'sometimes|boolean',
        ]);
        $user = $request->user();
        $node = $this->access->find($user, $id, isset($data['writersCanShare']) ? Role::Owner : Role::Writer);

        if (isset($data['name'])) {
            $this->drive->rename($user, $node, $data['name']);
        }
        $node->fill(array_intersect_key($data, ['color' => 1, 'description' => 1]));
        if (isset($data['writersCanShare'])) {
            $node->writers_can_share = $data['writersCanShare'];
        }
        $node->save();

        return response()->json($this->items->one($node->refresh(), $user));
    }

    public function move(Request $request): JsonResponse
    {
        $user = $request->user();
        $to = $request->filled('to') ? $this->access->find($user, $request->string('to'), Role::Writer) : null;
        $nodes = $this->chosen($request, Role::Writer);
        $from = $nodes->pluck('parent_id', 'id');
        $nodes->each(fn (Node $node) => $this->drive->move($user, $node, $to));

        return response()->json(['from' => $from]); // for "Undo"
    }

    public function copy(Request $request): JsonResponse
    {
        $user = $request->user();
        $to = $request->filled('to') ? $this->access->find($user, $request->string('to'), Role::Writer) : null;
        $copies = $this->chosen($request)->map(function (Node $node) use ($request, $user, $to) {
            $here = ! $request->has('to');
            // A copy beside the original, or in "My Drive" if one may not write there.
            $parent = $here ? $node->parent()->first() : $to;
            if ($here && ($parent ? $this->access->role($user, $parent)?->atLeast(Role::Writer) !== true : $node->owner_id !== $user->id)) {
                $parent = null;
            }

            return $this->drive->copy($user, $node, $parent, $here ? mb_substr(__('Copy of :name', ['name' => $node->name]), 0, 255) : null)->id;
        });

        return response()->json(['ids' => $copies]);
    }

    public function trash(Request $request): JsonResponse
    {
        $this->chosen($request, Role::Writer)->each(fn (Node $node) => $this->drive->trash($request->user(), $node));

        return response()->json();
    }

    public function restore(Request $request): JsonResponse
    {
        $this->chosen($request, Role::Writer, trashed: true)->each(fn (Node $node) => $this->drive->restore($request->user(), $node));

        return response()->json();
    }

    public function destroy(Request $request): JsonResponse
    {
        $nodes = $this->chosen($request, Role::Owner, trashed: true);
        if ($nodes->contains(fn (Node $node) => ! $node->trashed_at)) {
            throw new DriveException('Only items in the trash can be deleted for good.');
        }
        $nodes->each(fn (Node $node) => $this->drive->deleteForever($node));

        return response()->json();
    }

    public function emptyTrash(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->drive->emptyTrash($request->user())]);
    }

    public function star(Request $request): JsonResponse
    {
        $request->validate(['on' => 'required|boolean']);
        $this->chosen($request)->each(fn (Node $node) => $this->drive->star($request->user(), $node, $request->boolean('on')));

        return response()->json();
    }

    /** Takes items off "Shared with me". */
    public function leave(Request $request): JsonResponse
    {
        Permission::query()->where('user_id', $request->user()->id)->whereIn('node_id', $this->ids($request))->delete();

        return response()->json();
    }

    /** Folders to choose from when something is moved. */
    public function folders(Request $request): JsonResponse
    {
        $user = $request->user();
        $in = $request->filled('in') ? $this->access->find($user, $request->string('in')) : null;
        $query = $in ? $in->children()->getQuery() : $user->nodes()->getQuery()->whereNull('parent_id');

        return response()->json([
            'folders' => $query->live()->where('is_folder', true)->orderByRaw('lower(name)')->limit(500)->get(['id', 'name', 'color'])->map->only(['id', 'name', 'color']),
            'writable' => ! $in || $this->access->role($user, $in)->atLeast(Role::Writer),
        ]);
    }

    public function download(Request $request, Downloads $downloads, string $id): Response
    {
        $node = $this->access->find($request->user(), $id, trashed: true);

        return $node->is_folder ? $downloads->zip(new Collection([$node]), "{$node->name}.zip")
            : $downloads->send($request, $node->blob()->firstOrFail(), $node->name, $node->mime);
    }

    public function downloadMany(Request $request, Downloads $downloads): Response
    {
        return $downloads->zip($this->chosen($request), 'almirah-'.now()->format('Y-m-d-His').'.zip');
    }

    /** For the preview. */
    public function content(Request $request, Downloads $downloads, string $id): Response
    {
        $node = $this->access->find($request->user(), $id, trashed: true);

        return $downloads->send($request, $node->blob()->firstOrFail(), $node->name, $node->mime, inline: true);
    }

    public function thumbnail(Request $request, string $id): Response
    {
        $node = $this->access->find($request->user(), $id, trashed: true);
        abort_unless((bool) $node->blob?->has_thumbnail, 404);
        $picture = Storage::disk(config('almirah.disk'))->get($node->blob->thumbnailPath()) ?? abort(404);

        // The address changes with the content, so the browser may keep the picture.
        return response($picture, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<int, string> */
    private function ids(Request $request): array
    {
        return array_values(array_unique($request->validate(['ids' => 'required|array|min:1|max:1000', 'ids.*' => 'string'])['ids']));
    }

    /** @return Collection<int, Node> */
    private function chosen(Request $request, Role $needed = Role::Reader, bool $trashed = false): Collection
    {
        return new Collection(array_map(fn (string $id) => $this->access->find($request->user(), $id, $needed, $trashed), $this->ids($request)));
    }
}
