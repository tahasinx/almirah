<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\BlobStore;
use App\Drive\Downloads;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Query\ApiQuery;
use App\Drive\Role;
use App\Models\Node;
use App\Models\Version;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class FileController extends ApiController
{
    public function __construct(Access $access, private readonly Drive $drive, private readonly FileResource $files)
    {
        parent::__construct($access);
    }

    public function about(Request $request): JsonResponse
    {
        $me = $this->me();
        $usage = $me->usage();
        $trash = (int) $me->nodes()->whereNotNull('trashed_at')->sum('size');

        return $this->json($this->fields($request, 'kind,user')->of([
            'kind' => 'drive#about', 'user' => FileResource::user($me, $me),
            'storageQuota' => [...($me->quota === null ? [] : ['limit' => (string) $me->quota]), 'usage' => (string) $usage, 'usageInDrive' => (string) $usage, 'usageInDriveTrash' => (string) $trash],
            'maxUploadSize' => (string) config('almirah.max_file_bytes'), 'folderColorPalette' => array_values(FileResource::COLORS),
            'canCreateDrives' => false, 'canCreateTeamDrives' => false, 'appInstalled' => true, 'importFormats' => (object) [], 'exportFormats' => (object) [],
        ]));
    }

    public function index(Request $request): JsonResponse
    {
        $me = $this->me();
        $size = max(1, min(1000, $request->integer('pageSize', 100)));
        $q = str_replace("'".FileResource::rootId($me)."' in parents", "'root' in parents", $request->string('q')->value());
        $order = $request->string('orderBy')->value();

        // A token belongs to one question and does not fit another.
        $question = substr(hash('sha256', "$q|$order"), 0, 12);
        $offset = 0;
        if ($request->filled('pageToken')) {
            [$of, $offset] = [...explode('.', (string) base64_decode(strtr($request->string('pageToken'), '-_', '+/'))), '', ''];
            if ($of !== $question || ! ctype_digit($offset)) {
                throw new DriveException('Invalid Value', 400, 'invalid');
            }
        }

        $query = $this->access->reachable($me)->where(fn (Builder $q) => $q->whereNull('nodes.trashed_at')->orWhere('nodes.owner_id', $me->id));
        ApiQuery::apply($query, $q, $me);
        $this->order($query, $order, $me->id);
        $nodes = $query->with(['owner', 'editor', 'blob'])->offset((int) $offset)->limit($size + 1)->get();

        $fields = $this->fields($request, 'kind,incompleteSearch,nextPageToken,files('.FileResource::DEFAULT_FIELDS.')');
        $each = $fields->below('files') ?? Fields::parse('*');

        return $this->json([
            ...$fields->of(array_filter([
                'kind' => 'drive#fileList', 'incompleteSearch' => false,
                'nextPageToken' => $nodes->count() > $size ? rtrim(strtr(base64_encode($question.'.'.((int) $offset + $size)), '+/', '-_'), '=') : null,
            ], fn ($v) => $v !== null)),
            ...($fields->wants('files') ? ['files' => $nodes->take($size)->map(fn (Node $node) => $this->files->one($node, $me, $each))->values()->all()] : []),
        ]);
    }

    public function show(Request $request, Downloads $downloads, string $id): Response
    {
        $fields = $this->fields($request, FileResource::DEFAULT_FIELDS);
        if ($this->isRoot($id)) {
            return $this->json($fields->of($this->files->root($this->me())));
        }
        $node = $this->find($id);
        if ($request->query('alt') === 'media') {
            if ($node->is_folder) {
                throw new DriveException('Only files with binary content can be downloaded.', 403, 'fileNotDownloadable');
            }
            $this->drive->viewed($this->me(), $node);

            return $downloads->send($request, $node->blob()->firstOrFail(), $node->name, $node->mime);
        }

        return $this->json($this->files->one($node, $this->me(), $fields));
    }

    public function store(Request $request, BlobStore $blobs): JsonResponse
    {
        $meta = $request->json()->all();
        $parent = $this->folder($this->parentIn($meta));
        $name = (string) ($meta['name'] ?? 'Untitled');
        if (($meta['mimeType'] ?? null) === Node::FOLDER) {
            $node = $this->drive->createFolder($this->me(), $parent, $name, $this->more($meta));
        } else {
            // A file without content, which can be sent later.
            $empty = tempnam(sys_get_temp_dir(), 'alm');
            $node = $this->drive->createFile($this->me(), $parent, $name, $blobs->put($empty), $meta['mimeType'] ?? null, $this->more($meta));
            @unlink($empty);
        }

        return $this->answer($request, $node, $meta);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $meta = $request->json()->all();
        $node = $this->find($id, array_keys($meta) === ['starred'] ? Role::Reader : Role::Writer);

        return $this->answer($request, $this->change($request, $node, $meta), $meta);
    }

    public function copy(Request $request, string $id): JsonResponse
    {
        $meta = $request->json()->all();
        $node = $this->find($id, trashed: false);
        if ($node->is_folder) {
            throw new DriveException('Folders cannot be copied.', 403, 'cannotCopyFile');
        }
        $to = $this->parentIn($meta) !== null ? $this->folder($this->parentIn($meta)) : ($node->owner_id === $this->me()->id ? $node->parent()->first() : null);
        $copy = $this->drive->copy($this->me(), $node, $to, $meta['name'] ?? "Copy of {$node->name}");
        $copy->fill(array_diff_key($this->more($meta), ['id' => 1]))->save();

        return $this->answer($request, $copy, $meta);
    }

    public function destroy(string $id): Response
    {
        $this->drive->deleteForever($this->find($id, Role::Owner));

        return response()->noContent();
    }

    public function emptyTrash(): Response
    {
        $this->drive->emptyTrash($this->me());

        return response()->noContent();
    }

    public function generateIds(Request $request): JsonResponse
    {
        return $this->json(['kind' => 'drive#generatedIds', 'space' => 'drive', 'ids' => array_map(fn () => Str::random(28), range(1, max(1, min(1000, $request->integer('count', 10)))))]);
    }

    public function export(string $id): never
    {
        $this->find($id);
        throw new DriveException('Export only supports Docs Editors files.', 403, 'fileNotExportable');
    }

    public function revisions(Request $request, string $id): JsonResponse
    {
        $node = $this->find($id);

        return $this->json($this->fields($request, 'kind,revisions(kind,id,mimeType,modifiedTime)')->of([
            'kind' => 'drive#revisionList', 'revisions' => $node->versions()->with('blob', 'user')->oldest('id')->limit(1000)->get()->map(fn (Version $v) => $this->revision($v))->all(),
        ]));
    }

    public function revisionShow(Request $request, Downloads $downloads, string $id, string $revision): Response
    {
        $version = $this->findRevision($id, $revision, Role::Reader);

        return $request->query('alt') === 'media' ? $downloads->send($request, $version->blob, $version->name, $version->mime)
            : $this->json($this->fields($request, 'kind,id,mimeType,modifiedTime')->of($this->revision($version)));
    }

    public function revisionUpdate(Request $request, string $id, string $revision): JsonResponse
    {
        $version = $this->findRevision($id, $revision, Role::Writer);
        $version->update(['keep' => (bool) $request->json('keepForever', $version->keep)]);

        return $this->json($this->fields($request, 'kind,id,mimeType,modifiedTime')->of($this->revision($version)));
    }

    public function revisionDestroy(string $id, string $revision): Response
    {
        $version = $this->findRevision($id, $revision, Role::Writer);
        if ($version->id === Version::query()->where('node_id', $id)->max('id')) {
            throw new DriveException('The current version cannot be deleted.', 400, 'cannotDeleteOnlyRevision');
        }
        $version->delete();

        return response()->noContent();
    }

    /**
     * Also used after an upload that brings new metadata with it.
     *
     * @param  array<string, mixed>  $meta
     */
    public function change(Request $request, Node $node, array $meta): Node
    {
        $me = $this->me();

        return DB::transaction(function () use ($request, $node, $meta, $me) {
            if (isset($meta['name'])) {
                $this->drive->rename($me, $node, (string) $meta['name']);
            }
            if ($request->filled('addParents')) {
                $this->drive->move($me, $node, $this->folder(explode(',', $request->string('addParents'))[0]));
            }
            if (isset($meta['trashed'])) {
                $meta['trashed'] ? $this->drive->trash($me, $node) : $this->drive->restore($me, $node);
            }
            if (isset($meta['starred'])) {
                $this->drive->star($me, $node, (bool) $meta['starred']);
            }
            $more = array_diff_key($this->more($meta), ['id' => 1]);
            if (isset($more['properties'])) {
                $more['properties'] = array_replace_recursive($node->properties ?? [], $more['properties']);
            }
            if (isset($meta['writersCanShare']) && $node->owner_id === $me->id) {
                $more['writers_can_share'] = (bool) $meta['writersCanShare'];
            }
            if ($more) {
                $node->fill($more)->save();
            }

            return $node;
        });
    }

    /** @param array<string, mixed> $meta */
    public function parentIn(array $meta): ?string
    {
        $parents = $meta['parents'] ?? [];
        if (! is_array($parents) || count($parents) > 1) {
            throw new DriveException('A file has one parent.', 400, 'invalid');
        }

        return isset($parents[0]) ? (string) $parents[0] : null;
    }

    /**
     * What is stored as it is.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function more(array $meta): array
    {
        $more = [];
        if (array_key_exists('description', $meta)) {
            $more['description'] = $meta['description'] === null ? null : mb_substr((string) $meta['description'], 0, 25000);
        }
        foreach (['modifiedTime' => 'modified_at', 'createdTime' => 'created_at'] as $theirs => $ours) {
            if (isset($meta[$theirs])) {
                try {
                    $more[$ours] = Carbon::parse($meta[$theirs])->utc()->format('Y-m-d H:i:s');
                } catch (Throwable) {
                    throw new DriveException('Invalid Value', 400, 'invalid');
                }
            }
        }
        foreach (['properties', 'appProperties'] as $kind) {
            if (isset($meta[$kind]) && is_array($meta[$kind])) {
                $more['properties'][$kind] = array_map(fn ($v) => $v === null ? null : (string) $v, array_slice($meta[$kind], 0, 100));
            }
        }
        if (isset($meta['folderColorRgb'])) {
            $more['color'] = array_search(strtolower((string) $meta['folderColorRgb']), FileResource::COLORS, true) ?: null;
        }
        if (isset($meta['id'])) {
            if (! preg_match('/^[A-Za-z0-9_-]{20,28}$/', (string) $meta['id'])) {
                throw new DriveException('The provided file ID is not usable.', 400, 'invalid');
            }
            if (Node::query()->whereKey($meta['id'])->exists()) {
                throw new DriveException('A file already exists with the provided ID.', 409, 'fileIdInUse');
            }
            $more['id'] = (string) $meta['id'];
        }

        return $more;
    }

    /** @param array<string, mixed> $meta */
    public function answer(Request $request, Node $node, array $meta = []): JsonResponse
    {
        if (! empty($meta['starred'])) {
            $this->drive->star($this->me(), $node, true);
        }

        return $this->json($this->files->one($node->refresh(), $this->me(), $this->fields($request, FileResource::DEFAULT_FIELDS)));
    }

    /** @return array<string, mixed> */
    private function revision(Version $v): array
    {
        return ['kind' => 'drive#revision', 'id' => (string) $v->id, 'mimeType' => $v->mime, 'modifiedTime' => FileResource::time($v->created_at), 'keepForever' => $v->keep,
            'originalFilename' => $v->name, 'size' => (string) $v->blob->size, 'md5Checksum' => $v->blob->md5, 'lastModifyingUser' => FileResource::user($v->user, $this->me()), 'published' => false];
    }

    private function findRevision(string $id, string $revision, Role $needed): Version
    {
        $versions = $this->find($id, $needed)->versions()->with('blob', 'user');

        return ($revision === 'head' ? $versions->latest('id')->first() : $versions->find((int) $revision))
            ?? throw new DriveException('Revision not found: :id.', 404, 'notFound', ['id' => $revision]);
    }

    /** @param Builder<Node> $query */
    private function order(Builder $query, string $order, int $me): void
    {
        $columns = [
            'folder' => 'nodes.is_folder', 'name' => 'lower(nodes.name)', 'name_natural' => 'lower(nodes.name)', 'createdTime' => 'nodes.created_at',
            'modifiedTime' => 'nodes.modified_at', 'modifiedByMeTime' => 'nodes.modified_at', 'recency' => 'nodes.modified_at', 'quotaBytesUsed' => 'nodes.size',
            'viewedByMeTime' => "(select at from views where views.node_id = nodes.id and views.user_id = $me)", 'starred' => "(select count(*) from stars where stars.node_id = nodes.id and stars.user_id = $me)",
            'sharedWithMeTime' => "(select created_at from permissions where permissions.node_id = nodes.id and permissions.user_id = $me)",
        ];
        foreach (array_filter(array_map(trim(...), explode(',', $order))) as $key) {
            [$name, $direction] = [...explode(' ', $key, 2), ''];
            if (! isset($columns[$name]) || ! in_array($direction, ['', 'desc', 'asc'], true)) {
                throw new DriveException('Invalid Value', 400, 'invalid');
            }
            // Folders come first, unless somebody asks for the opposite.
            $down = ($direction === 'desc') !== ($name === 'folder');
            $query->orderByRaw($columns[$name].($down ? ' desc' : ' asc'));
        }
        $order === '' && $query->orderByDesc('nodes.modified_at');
        $query->orderBy('nodes.id');
    }
}
