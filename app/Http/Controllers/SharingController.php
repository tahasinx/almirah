<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SharingController extends Controller
{
    public function __construct(private readonly Access $access, private readonly Sharing $sharing) {}

    public function people(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'emails' => 'required|array|min:1|max:50', 'emails.*' => 'required|email:rfc|max:255', 'role' => ['required', Rule::in(['reader', 'commenter', 'writer'])],
            'notify' => 'boolean', 'message' => 'nullable|string|max:2000',
        ]);
        $node = $this->access->find($request->user(), $id, Role::Writer);
        foreach ($data['emails'] as $email) {
            $this->sharing->withPerson($request->user(), $node, $email, Role::from($data['role']), $data['notify'] ?? true, $data['message'] ?? null);
        }

        return response()->json(status: 201);
    }

    public function link(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['reader', 'commenter', 'writer'])],
            'password' => 'sometimes|nullable|string|min:4|max:100', 'expires' => 'sometimes|nullable|date|after:now',
        ]);
        $node = $this->access->find($request->user(), $id, Role::Writer);
        $this->sharing->withLink($request->user(), $node, Role::from($data['role']),
            array_key_exists('password', $data) ? $data['password'] : false,
            array_key_exists('expires', $data) ? ($data['expires'] ? Carbon::parse($data['expires'])->utc() : null) : false);

        return response()->json();
    }

    public function update(Request $request, Permission $permission): JsonResponse
    {
        $request->validate(['role' => ['required', Rule::in(['reader', 'commenter', 'writer'])]]);
        $this->access->find($request->user(), $permission->node_id, Role::Writer);
        $this->sharing->changeRole($request->user(), $permission, Role::from($request->string('role')));

        return response()->json();
    }

    public function destroy(Request $request, Permission $permission): JsonResponse
    {
        $this->access->find($request->user(), $permission->node_id);
        $this->sharing->remove($request->user(), $permission);

        return response()->json();
    }

    /** People to choose from while typing. */
    public function suggest(Request $request): JsonResponse
    {
        $q = '%'.addcslashes($request->string('q')->trim()->value(), '\\%_').'%';

        return response()->json(User::query()->whereKeyNot($request->user()->id)->whereNull('disabled_at')
            ->where(fn ($w) => $w->whereLike('name', $q)->orWhereLike('email', $q))->orderBy('name')->limit(8)->get(['name', 'email']));
    }
}
