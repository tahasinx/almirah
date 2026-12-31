<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Http\Controllers\Controller;
use App\Models\Node;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class ApiController extends Controller
{
    public function __construct(protected readonly Access $access) {}

    protected function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    protected function find(string $id, Role $needed = Role::Reader, bool $trashed = true): Node
    {
        try {
            return $this->access->find($this->me(), $id, $needed, $trashed);
        } catch (DriveException $e) {
            throw $e->status === 404 ? new DriveException('File not found: :id.', 404, 'notFound', ['id' => $id]) : $e;
        }
    }

    /** A folder to put something in, null for "My Drive". */
    protected function folder(?string $id): ?Node
    {
        return $id === null || $this->isRoot($id) ? null : $this->find($id, Role::Writer, false);
    }

    protected function isRoot(string $id): bool
    {
        return $id === 'root' || $id === FileResource::rootId($this->me());
    }

    protected function fields(Request $request, string $default): Fields
    {
        return Fields::parse($request->string('fields')->trim()->value() ?: $default);
    }

    /** @param array<string, mixed> $data */
    protected function json(array $data): JsonResponse
    {
        return response()->json($data ?: (object) [], options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
