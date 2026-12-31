<?php

namespace Tests;

use App\Drive\BlobStore;
use App\Drive\Drive;
use App\Models\ApiToken;
use App\Models\Blob;
use App\Models\Node;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->withoutVite();
    }

    protected function drive(): Drive
    {
        return app(Drive::class);
    }

    protected function blob(string $content): Blob
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);
        try {
            return app(BlobStore::class)->put($path);
        } finally {
            unlink($path);
        }
    }

    protected function file(User $user, string $name = 'note.txt', string $content = 'Hello', ?Node $in = null): Node
    {
        return $this->drive()->createFile($user, $in, $name, $this->blob($content));
    }

    protected function folder(User $user, string $name = 'Folder', ?Node $in = null): Node
    {
        return $this->drive()->createFolder($user, $in, $name);
    }

    protected function key(User $user, bool $readOnly = false): static
    {
        return $this->withToken(ApiToken::issue($user, 'Test', $readOnly));
    }
}
