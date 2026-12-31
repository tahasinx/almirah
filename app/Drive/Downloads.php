<?php

namespace App\Drive;

use App\Models\Blob;
use App\Models\Node;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

class Downloads
{
    /**
     * Files come from strangers, so nothing in them may run on this address: types that a browser
     * would execute are only ever offered as a download, and the rest is shown in a closed box.
     */
    private const GUARD = ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; media-src 'self'; sandbox", 'Cache-Control' => 'private, max-age=0, must-revalidate'];

    public function __construct(private readonly BlobStore $store) {}

    public function send(Request $request, Blob $blob, string $name, string $mime, bool $inline = false): Response
    {
        $inline = $inline && Mime::isSafeInline($mime);
        $type = $inline || ! Mime::isText($mime) ? $mime : 'text/plain; charset=utf-8';
        $disposition = HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', str_replace(['/', '\\'], '-', $name), $this->ascii($name));
        $etag = '"'.$blob->sha256.'"';
        $headers = [...self::GUARD, 'Content-Type' => $type, 'Content-Disposition' => $disposition, 'ETag' => $etag];

        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304, $headers);
        }

        $disk = config('almirah.disk');
        if (config("filesystems.disks.$disk.driver") === 'local') {
            // Answers requests for a part of the file, which films need to jump forward.
            return response()->file($this->store->disk()->path($blob->path()), $headers);
        }

        return redirect()->away(Storage::disk($disk)->temporaryUrl($blob->path(), now()->addMinutes(10), [
            'ResponseContentType' => $type, 'ResponseContentDisposition' => $disposition,
        ]));
    }

    /**
     * Folders and files as one zip, written while it is sent.
     *
     * @param  Collection<int, Node>  $nodes
     */
    public function zip(Collection $nodes, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($nodes) {
            set_time_limit(0);
            $zip = new ZipStream(sendHttpHeaders: false, defaultEnableZeroHeader: true, flushOutput: true);
            $this->add($zip, $nodes, '');
            $zip->finish();
        }, $name, ['Content-Type' => 'application/zip', 'X-Accel-Buffering' => 'no']);
    }

    /** @param Collection<int, Node> $nodes */
    private function add(ZipStream $zip, Collection $nodes, string $folder): void
    {
        $taken = [];
        foreach ($nodes as $node) {
            // Two files in a folder may have the same name here, but not in a zip.
            $name = $safe = trim(str_replace(['/', '\\', "\0"], '-', $node->name), ' ') === '..' ? '__' : str_replace(['/', '\\', "\0"], '-', $node->name);
            for ($i = 2; isset($taken[mb_strtolower($name)]); $i++) {
                $dot = $node->is_folder ? false : strrpos($safe, '.');
                $name = $dot ? substr($safe, 0, $dot)." ($i)".substr($safe, $dot) : "$safe ($i)";
            }
            $taken[mb_strtolower($name)] = true;

            if ($node->is_folder) {
                $zip->addDirectory($folder.$name);
                $this->add($zip, $node->children()->live()->with('blob')->orderBy('name')->get(), "$folder$name/");
            } elseif ($node->blob) {
                $stream = $this->store->read($node->blob);
                $zip->addFileFromStream($folder.$name, $stream, lastModificationDateTime: $node->modified_at->toDateTimeImmutable(),
                    compressionMethod: preg_match('#^(image|video|audio)/|zip|compressed#', $node->mime) ? CompressionMethod::STORE : CompressionMethod::DEFLATE);
                is_resource($stream) && fclose($stream);
            }
        }
    }

    private function ascii(string $name): string
    {
        $ascii = trim((string) preg_replace('/[^\x20-\x7E]|["%\/\\\\]/', '', $name));

        return ltrim($ascii, '.') === '' || str_starts_with($ascii, '.') ? 'file'.($ascii === '' ? '' : $ascii) : $ascii;
    }
}
