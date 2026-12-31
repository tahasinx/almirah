<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Drive\Uploads;
use App\Http\Items;
use App\Models\Upload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UploadController extends Controller
{
    public function __construct(private readonly Access $access, private readonly Drive $drive, private readonly Uploads $uploads, private readonly Items $items) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string', 'size' => 'required|integer|min:0', 'mime' => 'nullable|string|max:255', 'parent' => 'nullable|string',
            'path' => 'array|max:50', 'path.*' => 'required|string', // the folders, if a whole folder is uploaded
            'same' => ['nullable', Rule::in(['ask', 'version', 'both'])], // what to do if the name is taken
            'replaces' => 'nullable|string',
        ]);
        $user = $request->user();
        $replaces = isset($data['replaces']) ? $this->access->find($user, $data['replaces'], Role::Writer) : null;
        $parent = isset($data['parent']) ? $this->access->find($user, $data['parent'], Role::Writer) : null;
        $parent = $this->drive->folderAt($user, $parent, $data['path'] ?? []);

        if (! $replaces && ($data['same'] ?? 'both') !== 'both' && $taken = $this->drive->sameName($user, $parent, $data['name'])) {
            if ($data['same'] === 'ask') {
                return response()->json(['taken' => $taken->id], 409);
            }
            $replaces = $taken;
        }

        $upload = $this->uploads->begin($user, $parent, ['name' => $data['name'], 'mime' => $data['mime'] ?? null], $data['size'], $replaces);

        return response()->json(['id' => $upload->id, 'received' => 0,
            'item' => $data['size'] === 0 ? $this->items->one($this->uploads->finish($upload), $user) : null], 201);
    }

    /** The next piece, as the plain body of the request. */
    public function append(Request $request, string $id): JsonResponse
    {
        $upload = $this->mine($request, $id);
        $offset = $request->header('Upload-Offset');
        try {
            $node = $this->uploads->append($upload, $request->getContent(true), is_numeric($offset) ? (int) $offset : null, null);
        } catch (DriveException $e) {
            if ($e->status === 409) {
                return response()->json(['message' => $e->text(), 'received' => $upload->received], 409);
            }
            throw $e;
        }

        return response()->json(['received' => $upload->received, 'item' => $node ? $this->items->one($node, $request->user()) : null]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['received' => $this->mine($request, $id)->received]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->uploads->cancel($this->mine($request, $id));

        return response()->json();
    }

    private function mine(Request $request, string $id): Upload
    {
        return Upload::query()->where('user_id', $request->user()->id)->findOr($id, fn () => throw DriveException::notFound());
    }
}
