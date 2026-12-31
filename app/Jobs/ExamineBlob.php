<?php

namespace App\Jobs;

use App\Drive\BlobStore;
use App\Drive\TextReader;
use App\Drive\Thumbnails;
use App\Models\Blob;
use App\Models\Version;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Makes the picture for the grid and reads the text for the search. */
class ExamineBlob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(private readonly int $blobId) {}

    public function handle(BlobStore $store, Thumbnails $thumbnails, TextReader $reader): void
    {
        $blob = Blob::query()->find($this->blobId);
        $version = Version::query()->where('blob_id', $this->blobId)->latest('id')->first();
        if (! $blob || ! $version || $blob->examined_at) {
            return;
        }

        [$picture, $text] = $store->withLocalFile($blob, fn (string $path) => [
            rescue(fn () => $thumbnails->make($path, $version->mime, $blob->size)),
            rescue(fn () => $reader->read($path, $version->mime, $version->name, $blob->size)),
        ]);

        if ($picture) {
            $store->disk()->put($blob->thumbnailPath(), $picture['webp']);
        }
        if ($text !== null && $text !== '') {
            DB::table('blob_texts')->updateOrInsert(['blob_id' => $blob->id], ['body' => $text]);
        }
        $blob->update(['examined_at' => now(), 'has_thumbnail' => $picture !== null, 'width' => $picture['width'] ?? null, 'height' => $picture['height'] ?? null]);
    }
}
