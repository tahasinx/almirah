<?php

namespace App\Http\Controllers;

use App\Drive\Access;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function __construct(private readonly Access $access, private readonly Drive $drive) {}

    public function index(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $node = $this->access->find($user, $id);

        return response()->json($node->comments()->whereNull('parent_id')->with('user:id,name', 'replies.user:id,name')->latest('id')->limit(200)->get()
            ->map(fn (Comment $c) => [...$this->shape($c, $user), 'resolved' => $c->resolved_at !== null, 'replies' => $c->replies->map(fn (Comment $r) => $this->shape($r, $user))]));
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['body' => 'required|string|max:5000', 'parent' => 'nullable|integer']);
        $node = $this->access->find($request->user(), $id, Role::Commenter);
        $parent = isset($data['parent']) ? $node->comments()->whereNull('parent_id')->findOr($data['parent'], fn () => throw DriveException::notFound()) : null;
        $comment = $node->comments()->create(['user_id' => $request->user()->id, 'parent_id' => $parent?->id, 'body' => trim($data['body'])]);
        $this->drive->log($node, $request->user(), 'commented');

        return response()->json($this->shape($comment, $request->user()), 201);
    }

    public function update(Request $request, Comment $comment): JsonResponse
    {
        $data = $request->validate(['body' => 'sometimes|required|string|max:5000', 'resolved' => 'sometimes|boolean']);
        $this->access->find($request->user(), $comment->node_id, Role::Commenter);
        if (isset($data['body'])) {
            abort_unless($comment->user_id === $request->user()->id, 403);
            $comment->body = trim($data['body']);
        }
        if (isset($data['resolved'])) {
            $comment->resolved_at = $data['resolved'] ? now() : null;
        }
        $comment->save();

        return response()->json();
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        $node = $this->access->find($request->user(), $comment->node_id);
        abort_unless($comment->user_id === $request->user()->id || $node->owner_id === $request->user()->id, 403);
        $comment->delete();

        return response()->json();
    }

    /** @return array<string, mixed> */
    private function shape(Comment $comment, ?User $user): array
    {
        return ['id' => $comment->id, 'by' => $comment->user->name, 'mine' => $comment->user_id === $user?->id, 'body' => $comment->body, 'at' => $comment->created_at->toIso8601ZuluString()];
    }
}
