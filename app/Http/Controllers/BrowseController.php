<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Query\Conditions;
use App\Drive\Query\SearchBox;
use App\Drive\Role;
use App\Drive\Tree;
use App\Http\Items;
use App\Models\Node;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The pages that show items. */
class BrowseController extends Controller
{
    private const PAGE = 100;

    public function __construct(private readonly Access $access, private readonly Items $items) {}

    public function drive(Request $request): Response|JsonResponse
    {
        return $this->page($request, 'drive', $this->me($request)->nodes()->getQuery()->live()->whereNull('parent_id'), role: Role::Owner);
    }

    public function recent(Request $request): Response|JsonResponse
    {
        $user = $this->me($request);

        return $this->page($request, 'recent', $this->access->reachable($user)->live()->where('is_folder', false)
            ->leftJoin('views', fn ($join) => $join->on('views.node_id', 'nodes.id')->where('views.user_id', $user->id))
            ->select('nodes.*')->orderByRaw('case when views.at is null or views.at < nodes.modified_at then nodes.modified_at else views.at end desc'), sort: false);
    }

    public function starred(Request $request): Response|JsonResponse
    {
        $user = $this->me($request);

        return $this->page($request, 'starred', tap($this->access->reachable($user)->live(), fn ($q) => Conditions::starredBy($q, $user)));
    }

    public function shared(Request $request): Response|JsonResponse
    {
        $user = $this->me($request);

        return $this->page($request, 'shared', tap(Node::query()->live(), fn ($q) => Conditions::sharedWith($q, $user)));
    }

    public function trash(Request $request): Response|JsonResponse
    {
        return $this->page($request, 'trash', $this->me($request)->nodes()->getQuery()->whereColumn('trash_root', 'id'), role: Role::Owner);
    }

    /** The largest files first: what to look at when the room runs out. */
    public function storage(Request $request): Response|JsonResponse
    {
        return $this->page($request, 'storage', $this->me($request)->nodes()->getQuery()->where('is_folder', false)->orderByDesc('size')->orderBy('id'), sort: false, role: Role::Owner);
    }

    public function search(Request $request): Response|JsonResponse
    {
        $user = $this->me($request);
        $text = $request->string('q')->limit(300, '')->trim()->value();
        $query = $this->access->reachable($user)->live();
        $text === '' ? $query->whereRaw('1 = 0') : SearchBox::apply($query, $text, $user);

        return $this->page($request, 'search', $query, ['q' => $text]);
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $node = Node::query()->find($id);

        return redirect()->route($node && ! $node->is_folder ? 'file' : 'folder', $id);
    }

    public function folder(Request $request, string $id): Response|JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $node = Node::query()->find($id);
        if ($node && ! $node->trashed_at && $this->access->lockedLink($user, $node)) {
            return $this->locked($node);
        }
        try {
            $folder = $this->access->find($user, $id);
        } catch (DriveException $e) {
            return $this->missing($request, $e);
        }
        if (! $folder->is_folder) {
            return redirect()->route('file', $id);
        }

        $path = $this->path($user, $folder);
        $role = $this->access->role($user, $folder);

        return $this->page($request, 'folder', $folder->children()->getQuery()->live(), [
            'folder' => $this->items->one($folder, $user), 'path' => $path,
        ], role: $role, sharedAbove: $this->access->permissions($folder)->isNotEmpty());
    }

    public function file(Request $request, Drive $drive, string $id): Response|JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $node = Node::query()->find($id);
        if ($node && ! $node->trashed_at && $this->access->lockedLink($user, $node)) {
            return $this->locked($node);
        }
        try {
            $file = $this->access->find($user, $id);
        } catch (DriveException $e) {
            return $this->missing($request, $e);
        }
        if ($file->is_folder) {
            return redirect()->route('folder', $id);
        }
        $user && $drive->viewed($user, $file);

        return Inertia::render('File', ['item' => $this->items->one($file, $user)]);
    }

    public function unlock(Request $request, string $id): RedirectResponse
    {
        $request->validate(['password' => 'required|string']);
        $node = Node::query()->find($id);
        $locks = $node ? $this->access->permissions($node)->where('type', 'anyone')->whereNotNull('password') : collect();
        $right = $locks->first(fn ($p) => password_verify($request->string('password')->value(), (string) $p->password));
        if (! $right) {
            return back()->withErrors(['password' => __('This password is not right.')]);
        }
        $this->access->unlock($right);

        return redirect()->route('open', $id);
    }

    /**
     * @param  Builder<Node>  $query
     * @param  array<string, mixed>  $more
     */
    private function page(Request $request, string $view, Builder $query, array $more = [], bool $sort = true, ?Role $role = null, bool $sharedAbove = false): Response|JsonResponse
    {
        $user = $request->user();
        $by = in_array($request->query('sort'), ['name', 'modified', 'size'], true) ? $request->query('sort') : ($view === 'shared' || $view === 'trash' ? 'modified' : 'name');
        $down = $request->has('dir') ? $request->query('dir') === 'desc' : $by !== 'name';
        if ($sort) {
            $query->orderByDesc('nodes.is_folder')
                ->orderBy(['name' => $query->getQuery()->raw('lower(nodes.name)'), 'modified' => $view === 'trash' ? 'nodes.trashed_at' : 'nodes.modified_at', 'size' => 'nodes.size'][$by], $down ? 'desc' : 'asc')
                ->orderBy('nodes.id');
        }

        $page = max(1, $request->integer('page', 1));
        $nodes = $query->offset(($page - 1) * self::PAGE)->limit(self::PAGE + 1)->get();
        $list = [
            'items' => fn () => $this->items->many($nodes->take(self::PAGE)->values(), $user, $sharedAbove, $role),
            'next' => $nodes->count() > self::PAGE ? $page + 1 : null,
        ];
        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json([...$list, 'items' => $list['items']()]);
        }

        return Inertia::render('Browse', [
            'view' => $view, 'sort' => $sort ? ['by' => $by, 'down' => $down] : null, 'folder' => null, 'path' => [], 'q' => null, ...$list, ...$more,
        ]);
    }

    /** @return array<int, array{id: string, name: string}> from the first folder this person may see */
    private function path(?User $user, Node $node): array
    {
        $ids = Tree::ancestors($node->id);
        $nodes = Node::query()->whereKey($ids)->get()->keyBy('id');
        $path = [];
        foreach ($ids as $id) {
            /** @var Node $step */
            $step = $nodes[$id];
            if ($node->owner_id !== $user?->id && ! $this->access->role($user, $step)) {
                break;
            }
            array_unshift($path, ['id' => $step->id, 'name' => $step->name]);
        }

        return $path;
    }

    private function locked(Node $node): Response
    {
        return Inertia::render('Locked', ['id' => $node->id]);
    }

    private function missing(Request $request, DriveException $e): Response
    {
        if ($request->expectsJson() && ! $request->inertia()) {
            throw $e;
        }
        if (! $request->user()) {
            redirect()->setIntendedUrl($request->fullUrl());
        }

        return Inertia::render('Missing');
    }

    private function me(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
