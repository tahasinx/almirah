<?php

namespace App\Drive;

use App\Models\Blob;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Keeps each content once, under the name of its checksum. */
class BlobStore
{
    public function disk(): Filesystem
    {
        return Storage::disk(config('almirah.disk'));
    }

    /** Takes over a file that lies on this server. The caller removes it. */
    public function put(string $path): Blob
    {
        $sha256 = hash_file('sha256', $path) ?: throw new RuntimeException("Cannot read $path");
        $known = Blob::query()->where('sha256', $sha256)->first();

        if (! $known || ! $this->disk()->exists($known->path())) {
            $stream = fopen($path, 'rb') ?: throw new RuntimeException("Cannot read $path");
            $stored = $this->disk()->writeStream((new Blob(['sha256' => $sha256]))->path(), $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (! $stored) {
                throw new RuntimeException('The storage did not take the file.');
            }
        }

        // Two people may send the same content at the same moment: the second finds the row of the first.
        DB::table('blobs')->insertOrIgnore([
            'sha256' => $sha256, 'md5' => hash_file('md5', $path), 'size' => filesize($path), 'used_at' => now(),
        ]);
        // Tells the sweeper that it is needed again.
        Blob::query()->where('sha256', $sha256)->update(['used_at' => now()]);

        return Blob::query()->where('sha256', $sha256)->firstOrFail();
    }

    /** @return resource */
    public function read(Blob $blob)
    {
        return $this->disk()->readStream($blob->path()) ?? throw new RuntimeException("The content {$blob->sha256} is missing from the storage.");
    }

    /**
     * Calls with the path of a local file, for programs that need one.
     *
     * @template T
     *
     * @param  callable(string): T  $use
     * @return T
     */
    public function withLocalFile(Blob $blob, callable $use): mixed
    {
        if (config('filesystems.disks.'.config('almirah.disk').'.driver') === 'local') {
            return $use($this->disk()->path($blob->path()));
        }

        $temporary = tempnam(sys_get_temp_dir(), 'alm');
        try {
            $to = fopen($temporary, 'wb');
            $from = $this->read($blob);
            stream_copy_to_stream($from, $to);
            fclose($from);
            fclose($to);

            return $use($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    public function delete(Blob $blob): void
    {
        $this->disk()->delete(array_filter([$blob->path(), $blob->has_thumbnail ? $blob->thumbnailPath() : null]));
        $blob->delete();
    }
}
