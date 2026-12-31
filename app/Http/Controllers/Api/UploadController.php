<?php

namespace App\Http\Controllers\Api;

use App\Drive\Access;
use App\Drive\BlobStore;
use App\Drive\Drive;
use App\Drive\DriveException;
use App\Drive\Role;
use App\Drive\Uploads;
use App\Models\Node;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/** The three ways in which Google Drive takes contents: "media", "multipart" and "resumable". */
class UploadController extends ApiController
{
    public function __construct(Access $access, private readonly FileController $files, private readonly Drive $drive, private readonly BlobStore $blobs, private readonly Uploads $uploads)
    {
        parent::__construct($access);
    }

    public function store(Request $request): Response
    {
        return $this->take($request, null);
    }

    public function update(Request $request, string $id): Response
    {
        // Pieces of a resumable upload come to the same address.
        return $request->filled('upload_id') ? $this->piece($request) : $this->take($request, $this->find($id, Role::Writer));
    }

    public function piece(Request $request): Response
    {
        $upload = Upload::query()->where('user_id', $this->me()->id)->find($request->string('upload_id'))
            ?? throw new DriveException('This upload does not exist any more.', 404, 'notFound');

        $range = $request->header('Content-Range', '');
        if (preg_match('#^bytes \*/(\d+|\*)$#', $range, $match)) {
            // "How far did you get?"
            if ($upload->result_id) {
                return $this->files->answer($request, $this->find($upload->result_id));
            }
            if ($match[1] !== '*' && (int) $match[1] === $upload->received && ($upload->size ?? (int) $match[1]) === $upload->received) {
                return $this->done($request, $upload, $this->uploads->finish($upload));
            }

            return $this->incomplete($upload);
        }
        if ($range !== '' && ! preg_match('#^bytes (\d+)-(\d+)/(\d+|\*)$#', $range, $match)) {
            throw new DriveException('Invalid Content-Range', 400, 'badRequest');
        }

        $total = $range === '' ? $upload->size ?? (int) $request->header('Content-Length', '0') : ($match[3] === '*' ? null : (int) $match[3]);
        try {
            $node = $this->uploads->append($upload, $request->getContent(true), $range === '' ? 0 : (int) $match[1], $total);
        } catch (DriveException $e) {
            // A piece that was sent twice: the answer tells where to go on.
            if ($e->status === 409 && isset($e->values['received'])) {
                return $this->incomplete($upload);
            }
            throw $e;
        }

        return $node ? $this->done($request, $upload, $node) : $this->incomplete($upload);
    }

    private function take(Request $request, ?Node $replaces): Response
    {
        return match ($request->query('uploadType', 'media')) {
            'media' => $this->save($request, $replaces, [], $this->bodyToFile($request->getContent(true)), $request->header('Content-Type')),
            'multipart' => $this->multipart($request, $replaces),
            'resumable' => $this->begin($request, $replaces),
            default => throw new DriveException('Invalid upload type', 400, 'invalidParameter'),
        };
    }

    private function begin(Request $request, ?Node $replaces): Response
    {
        $meta = $request->json()->all();
        $parent = $replaces ? null : $this->folder($this->files->parentIn($meta));
        $size = $request->header('X-Upload-Content-Length');
        $upload = $this->uploads->begin($this->me(), $parent, [
            'name' => (string) ($meta['name'] ?? 'Untitled'), 'mime' => $meta['mimeType'] ?? $request->header('X-Upload-Content-Type'),
            'more' => $replaces ? [] : $this->files->more($meta), 'meta' => Arr::except($meta, ['parents', 'mimeType', 'id']),
        ], is_numeric($size) ? (int) $size : null, $replaces);

        $query = Arr::except($request->query(), ['uploadType', 'upload_id']);

        return response('', 200, ['Location' => $request->url().'?'.Arr::query([...$query, 'uploadType' => 'resumable', 'upload_id' => $upload->id]), 'X-GUploader-UploadID' => $upload->id]);
    }

    /** Metadata and content in one body (multipart/related, RFC 2387). */
    private function multipart(Request $request, ?Node $replaces): Response
    {
        if (! preg_match('/boundary="?([^";,]+)"?/i', (string) $request->header('Content-Type'), $match)) {
            throw new DriveException('Missing end boundary in multipart body.', 400, 'badContent');
        }
        $boundary = '--'.trim($match[1]);
        $path = $this->bodyToFile($request->getContent(true));
        try {
            $file = fopen($path, 'r+b');
            [, $json] = $this->part($file, $boundary);
            $meta = json_decode($json, true);
            [$headers] = $this->part($file, $boundary, headOnly: true);
            $start = ftell($file);

            // The content ends before the last boundary, which is searched from the end.
            $tail = min(filesize($path) - $start, strlen($boundary) + 100);
            fseek($file, -$tail, SEEK_END);
            $end = strrpos((string) stream_get_contents($file), "\r\n$boundary--");
            if (! is_array($meta) || $end === false) {
                throw new DriveException('Malformed multipart body.', 400, 'badContent');
            }
            $length = filesize($path) - $tail + $end - $start;

            $content = tempnam(sys_get_temp_dir(), 'alm');
            $out = fopen($content, 'wb');
            fseek($file, $start);
            if (preg_match('/^content-transfer-encoding:\s*base64/mi', $headers)) {
                stream_filter_append($out, 'convert.base64-decode', STREAM_FILTER_WRITE);
            }
            stream_copy_to_stream($file, $out, $length);
            fclose($out);
            fclose($file);
        } finally {
            @unlink($path);
        }

        return $this->save($request, $replaces, $meta, $content, preg_match('/^content-type:\s*([^\r\n;]+)/mi', $headers, $type) ? $type[1] : null);
    }

    /**
     * @param  resource  $file
     * @return array{0: string, 1: string} headers and body
     */
    private function part($file, string $boundary, bool $headOnly = false): array
    {
        // Up to the line with the boundary, unless the last part ended with it.
        while (($line = fgets($file, 100_000)) !== false && ! str_starts_with($line, $boundary)) {
            continue;
        }
        $headers = '';
        while (($line = fgets($file, 100_000)) !== false && trim($line) !== '') {
            $headers .= $line;
        }
        if ($headOnly || $line === false) {
            return [$headers, ''];
        }
        $body = '';
        do {
            $here = ftell($file);
            $line = fgets($file, 1_000_000);
            if ($line === false || str_starts_with($line, $boundary)) {
                break;
            }
            $body .= $line;
        } while (strlen($body) < 2_000_000);
        fseek($file, $here);

        return [$headers, $body];
    }

    /** @param array<string, mixed> $meta */
    private function save(Request $request, ?Node $replaces, array $meta, string $path, ?string $mime): Response
    {
        try {
            $mime = $meta['mimeType'] ?? $mime;
            if ($replaces) {
                $node = $this->drive->replaceContent($this->me(), $this->files->change($request, $replaces, $meta), $this->blobs->put($path), $mime);
            } else {
                $parent = $this->folder($this->files->parentIn($meta));
                $node = $this->drive->createFile($this->me(), $parent, (string) ($meta['name'] ?? 'Untitled'), $this->blobs->put($path), $mime, $this->files->more($meta));
            }
        } finally {
            @unlink($path);
        }

        return $this->files->answer($request, $node, $meta);
    }

    private function done(Request $request, Upload $upload, Node $node): Response
    {
        $meta = $upload->metadata['meta'] ?? [];

        return $this->files->answer($request, $upload->node_id ? $this->files->change($request, $node, $meta) : $node, $meta);
    }

    private function incomplete(Upload $upload): Response
    {
        return response('', 308, $upload->received > 0 ? ['Range' => 'bytes=0-'.($upload->received - 1)] : []);
    }

    /** @param resource $body */
    private function bodyToFile($body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'alm');
        $file = fopen($path, 'wb');
        $written = stream_copy_to_stream($body, $file, config('almirah.max_file_bytes') + 1);
        fclose($file);
        if ($written > config('almirah.max_file_bytes')) {
            @unlink($path);
            throw new DriveException('This file is larger than allowed here.', 413, 'uploadTooLarge');
        }

        return $path;
    }
}
