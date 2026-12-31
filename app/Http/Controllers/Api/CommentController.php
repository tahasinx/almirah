<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Models\Comment;
use App\Models\Node;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CommentController extends ApiController
{
    private const FIELDS = 'kind,id,author,content,createdTime,modifiedTime,resolved,replies';

    public function __construct(Access $access, private readonly Drive $drive)
    {
        parent::__construct($access);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $comments = $this->find($id)->comments()->whereNull('parent_id')->with('user', 'replies.user')->latest('id')->limit(100)->get();

        return $this->json($this->fields($request, 'kind,comments('.self::FIELDS.')')->of(['kind' => 'drive#commentList', 'comments' => $comments->map(fn (Comment $c) => $this->shape($c))->all()]));
    }

    public function show(Request $request, string $id, int $comment): JsonResponse
    {
        return $this->json($this->fields($request, self::FIELDS)->of($this->shape($this->thread($this->find($id), $comment))));
    }

    public function store(Request $request, string $id): JsonResponse
    {
        return $this->add($request, $this->find($id, Role::Commenter, false), null);
    }

    public function reply(Request $request, string $id, int $comment): JsonResponse
    {
        $node = $this->find($id, Role::Commenter, false);
        $thread = $this->thread($node, $comment);
        $action = $request->json('action');
        if (in_array($action, ['resolve', 'reopen'], true)) {
            $thread->update(['resolved_at' => $action === 'resolve' ? now() : null]);
        }

        return $this->add($request, $node, $thread, $action);
    }

    public function update(Request $request, string $id, int $comment): JsonResponse
    {
        $found = $this->thread($this->find($id, Role::Commenter, false), $comment);
        if ($found->user_id !== $this->me()->id) {
            throw DriveException::forbidden();
        }
        $found->update(['body' => $this->content($request)]);

        return $this->json($this->fields($request, self::FIELDS)->of($this->shape($found)));
    }

    public function destroy(string $id, int $comment): Response
    {
        $node = $this->find($id);
        $found = $this->thread($node, $comment);
        if ($found->user_id !== $this->me()->id && $node->owner_id !== $this->me()->id) {
            throw DriveException::forbidden();
        }
        $found->delete();

        return response()->noContent();
    }

    private function add(Request $request, Node $node, ?Comment $thread, ?string $action = null): JsonResponse
    {
        $comment = $node->comments()->create(['user_id' => $this->me()->id, 'parent_id' => $thread?->id, 'body' => $action && ! $request->json('content') ? ucfirst($action) : $this->content($request)]);
        $this->drive->log($node, $this->me(), 'commented');

        return $this->json($this->fields($request, $thread ? 'kind,id,author,content,createdTime,modifiedTime,action' : self::FIELDS)->of([...$this->shape($comment, $thread !== null), ...($action ? ['action' => $action] : [])]));
    }

    private function content(Request $request): string
    {
        $text = trim((string) $request->json('content'));

        return $text !== '' ? mb_substr($text, 0, 5000) : throw new DriveException('The content of a comment is required.', 400, 'required');
    }

    private function thread(Node $node, int $id): Comment
    {
        return $node->comments()->whereNull('parent_id')->with('user', 'replies.user')->find($id) ?? throw new DriveException('Comment not found: :id.', 404, 'notFound', ['id' => $id]);
    }

    /** @return array<string, mixed> */
    private function shape(Comment $c, bool $reply = false): array
    {
        return [
            'kind' => $reply ? 'drive#reply' : 'drive#comment', 'id' => (string) $c->id, 'author' => FileResource::user($c->user, $this->me()), 'content' => $c->body, 'htmlContent' => e($c->body), 'deleted' => false,
            'createdTime' => FileResource::time($c->created_at), 'modifiedTime' => FileResource::time($c->updated_at),
            ...($reply ? [] : ['resolved' => $c->resolved_at !== null, 'replies' => $c->replies->map(fn (Comment $r) => $this->shape($r, true))->all()]),
        ];
    }
}
