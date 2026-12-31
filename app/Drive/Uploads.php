<?php

namespace App\Drive;

use App\Models\Node;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Takes a file in pieces, so that a broken connection costs one piece and not the whole file.
 * The browser and the resumable uploads of the API both end here.
 */
class Uploads
{
    public function __construct(private readonly Drive $drive, private readonly BlobStore $blobs, private readonly Access $access) {}

    /** @param array{name: string, mime?: ?string, more?: array<string, mixed>} $metadata */
    public function begin(User $user, ?Node $parent, array $metadata, ?int $size, ?Node $replaces = null): Upload
    {
        if ($size !== null && $size > config('almirah.max_file_bytes')) {
            throw new DriveException('This file is larger than allowed here.', 413, 'uploadTooLarge');
        }
        $owner = $replaces ? $replaces->owner : $this->drive->ownerIn($user, $parent);
        if ($size !== null && $owner->quota !== null && $owner->usage() + $size > $owner->quota) {
            throw new DriveException('There is not enough room left in this drive.', 403, 'storageQuotaExceeded');
        }

        return Upload::create([
            'id' => Str::random(40), 'user_id' => $user->id, 'parent_id' => $parent?->id, 'node_id' => $replaces?->id,
            'metadata' => $metadata, 'size' => $size, 'expires_at' => now()->addWeek(),
        ]);
    }

    /**
     * @param  resource  $body
     * @param  ?int  $offset  where the piece begins; must be where the last one ended
     * @param  ?int  $total  size of the whole file, once it is known
     * @return ?Node the file, after its last piece
     */
    public function append(Upload $upload, $body, ?int $offset, ?int $total): ?Node
    {
        $lock = Cache::lock("upload:{$upload->id}", 600);
        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            throw new DriveException('This upload is busy. Try again in a moment.', 409, 'conflict');
        }

        try {
            $upload->refresh();
            if ($upload->result_id) {
                return Node::query()->find($upload->result_id);
            }
            if ($total !== null) {
                if ($upload->size !== null && $upload->size !== $total) {
                    throw new DriveException('The size of the file changed during the upload.', 400);
                }
                $upload->size = $total;
            }

            $path = $this->path($upload);
            File::ensureDirectoryExists(dirname($path));
            $file = fopen($path, 'cb') ?: throw new RuntimeException("Cannot write $path");
            try {
                if ($offset !== null && $offset !== $upload->received) {
                    throw new DriveException('This piece does not follow the last one.', 409, 'conflict', ['received' => $upload->received]);
                }
                // What a broken piece left behind is cut off.
                ftruncate($file, $upload->received);
                fseek($file, $upload->received);
                $limit = ($upload->size ?? config('almirah.max_file_bytes')) - $upload->received;
                $written = (int) stream_copy_to_stream($body, $file, $limit + 1);
            } finally {
                fclose($file);
            }
            if ($written > $limit) {
                throw new DriveException('More arrived than was announced.', 400);
            }

            $upload->received += $written;
            $upload->expires_at = now()->addWeek();
            $upload->save();

            return $upload->size !== null && $upload->received === $upload->size ? $this->finish($upload) : null;
        } finally {
            $lock->release();
        }
    }

    /** For contents of which nobody said how long they are. */
    public function finish(Upload $upload): Node
    {
        $path = $this->path($upload);
        if (! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            touch($path);
        }

        // The upload may have taken days: what was allowed then may not be now.
        $user = $upload->user;
        $replaces = $upload->node_id ? $this->access->find($user, $upload->node_id, Role::Writer) : null;
        $parent = $upload->parent_id ? $this->access->find($user, $upload->parent_id, Role::Writer) : null;

        $blob = $this->blobs->put($path);
        $meta = $upload->metadata;
        $node = $replaces
            ? $this->drive->replaceContent($user, $replaces, $blob, $meta['mime'] ?? null)
            : $this->drive->createFile($user, $parent, $meta['name'], $blob, $meta['mime'] ?? null, $meta['more'] ?? []);

        $upload->update(['result_id' => $node->id]);
        @unlink($path);

        return $node;
    }

    public function cancel(Upload $upload): void
    {
        @unlink($this->path($upload));
        $upload->delete();
    }

    public function path(Upload $upload): string
    {
        return storage_path("app/uploads/{$upload->id}");
    }
}
