<?php

namespace App\Console\Commands;

use App\Drive\BlobStore;
use App\Drive\Tree;
use App\Models\Blob;
use App\Models\Node;
use App\Models\Upload;
use App\Models\Version;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Runs every hour. */
class Sweep extends Command
{
    protected $signature = 'almirah:sweep';

    protected $description = 'Empties old trash, thins out versions, and removes contents that nothing uses any more';

    public function handle(BlobStore $store): int
    {
        $trash = 0;
        Node::query()->whereColumn('trash_root', 'id')->where('trashed_at', '<', now()->subDays(config('almirah.trash_days')))
            ->pluck('id')->each(function (string $id) use (&$trash) {
                DB::transaction(fn () => Tree::delete($id));
                $trash++;
            });

        $versions = $this->thinOut();

        $uploads = 0;
        Upload::query()->where('expires_at', '<', now())->each(function (Upload $upload) use (&$uploads) {
            File::delete(storage_path("app/uploads/{$upload->id}"));
            $upload->delete();
            $uploads++;
        });

        // A day of grace: an upload that finds its content here already may be about to use it.
        $blobs = 0;
        Blob::query()->where('used_at', '<', now()->subDay())
            ->whereNotExists(fn ($q) => $q->from('versions')->whereColumn('versions.blob_id', 'blobs.id'))
            ->whereNotExists(fn ($q) => $q->from('nodes')->whereColumn('nodes.blob_id', 'blobs.id'))
            ->eachById(function (Blob $blob) use ($store, &$blobs) {
                DB::transaction(function () use ($blob, $store, &$blobs) {
                    $still = Blob::query()->lockForUpdate()->where('used_at', '<', now()->subDay())->find($blob->id);
                    if ($still) {
                        $store->delete($still);
                        $blobs++;
                    }
                });
            });

        $this->info("Trash: $trash, versions: $versions, uploads: $uploads, contents: $blobs");

        return self::SUCCESS;
    }

    /** The current version and those marked to be kept always stay. */
    private function thinOut(): int
    {
        $gone = 0;
        Version::query()->select('node_id')->groupBy('node_id')->havingRaw('count(*) > 1')->pluck('node_id')->each(function (string $id) use (&$gone) {
            $old = Version::query()->where('node_id', $id)->latest('id')->get()
                ->filter(fn (Version $v, int $i) => $i > 0 && ! $v->keep && ($i >= config('almirah.version_count') || $v->created_at < now()->subDays(config('almirah.version_days'))));
            $gone += Version::query()->whereKey($old->modelKeys())->delete();
        });

        return $gone;
    }
}
