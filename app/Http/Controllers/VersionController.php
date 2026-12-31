<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Downloads;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Models\Node;
use App\Models\Version;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VersionController extends Controller
{
    public function __construct(private readonly Access $access) {}

    public function download(Request $request, Downloads $downloads, string $id, int $version): Response
    {
        [, $version] = $this->find($request, $id, $version, Role::Reader);

        return $downloads->send($request, $version->blob, $version->name, $version->mime);
    }

    public function restore(Request $request, Drive $drive, string $id, int $version): JsonResponse
    {
        [$node, $version] = $this->find($request, $id, $version, Role::Writer);
        if ($version->id !== $node->versions()->max('id')) {
            $drive->restoreVersion($request->user(), $node, $version);
        }

        return response()->json();
    }

    public function update(Request $request, string $id, int $version): JsonResponse
    {
        $request->validate(['keep' => 'required|boolean']);
        $this->find($request, $id, $version, Role::Writer)[1]->update(['keep' => $request->boolean('keep')]);

        return response()->json();
    }

    public function destroy(Request $request, string $id, int $version): JsonResponse
    {
        [$node, $version] = $this->find($request, $id, $version, Role::Writer);
        if ($version->id === $node->versions()->max('id')) {
            throw new DriveException('The current version cannot be deleted.');
        }
        $version->delete();

        return response()->json();
    }

    /** @return array{0: Node, 1: Version} */
    private function find(Request $request, string $id, int $version, Role $needed): array
    {
        $node = $this->access->find($request->user(), $id, $needed);

        return [$node, $node->versions()->with('blob')->findOr($version, fn () => throw DriveException::notFound())];
    }
}
