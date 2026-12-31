<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\Node;
use App\Models\Permission;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionController extends ApiController
{
    private const FIELDS = 'kind,id,type,role';

    public function __construct(Access $access, private readonly Sharing $sharing, private readonly FileResource $files)
    {
        parent::__construct($access);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        return $this->json($this->fields($request, 'kind,permissions('.self::FIELDS.')')->of([
            'kind' => 'drive#permissionList', 'permissions' => $this->files->permissions($this->find($id, Role::Writer), $this->me()),
        ]));
    }

    public function show(Request $request, string $id, string $permission): JsonResponse
    {
        $found = collect($this->files->permissions($this->find($id, Role::Writer), $this->me()))->firstWhere('id', $permission) ?? $this->missing($permission);

        return $this->json($this->fields($request, self::FIELDS)->of($found));
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $node = $this->find($id, Role::Writer, false);
        $role = $this->role($request);
        $created = match ($request->json('type')) {
            'user' => $this->sharing->withPerson($this->me(), $node, (string) filter_var($request->json('emailAddress'), FILTER_VALIDATE_EMAIL) ?: throw new DriveException('The specified emailAddress is invalid or not applicable for the given permission type.', 400, 'invalid'),
                $role, $request->query('sendNotificationEmail') !== 'false', $request->query('emailMessage')),
            'anyone' => $this->sharing->withLink($this->me(), $node, $role, expiresAt: $request->json('expirationTime') ? Carbon::parse($request->json('expirationTime'))->utc() : false),
            default => throw new DriveException('Only the permission types "user" and "anyone" exist here.', 400, 'invalid'),
        };

        return $this->json($this->fields($request, self::FIELDS)->of(FileResource::permission($created->load('user'))));
    }

    public function update(Request $request, string $id, string $permission): JsonResponse
    {
        $found = $this->own($this->find($id, Role::Writer, false), $permission);

        return $this->json($this->fields($request, self::FIELDS)->of(FileResource::permission($this->sharing->changeRole($this->me(), $found, $this->role($request)))));
    }

    public function destroy(string $id, string $permission): Response
    {
        $this->sharing->remove($this->me(), $this->own($this->find($id), $permission));

        return response()->noContent();
    }

    private function role(Request $request): Role
    {
        return Role::tryFrom((string) $request->json('role')) ?? throw new DriveException('The specified role is invalid.', 400, 'invalid');
    }

    /** A permission that comes from a folder above is changed there. */
    private function own(Node $node, string $id): Permission
    {
        return ($id === 'anyoneWithLink' ? $node->permissions()->where('type', 'anyone')->first() : $node->permissions()->find((int) $id)) ?? $this->missing($id);
    }

    private function missing(string $id): never
    {
        throw new DriveException('Permission not found: :id.', 404, 'notFound', ['id' => $id]);
    }
}
