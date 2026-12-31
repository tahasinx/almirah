<?php

namespace Tests\Feature;

use App\Drive\DriveException;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\Blob;
use App\Models\Node;
use App\Models\Upload;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DriveTest extends TestCase
{
    public function test_the_same_content_is_stored_and_counted_once(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $this->file($rina, 'a.txt', 'same');
        $this->file($rina, 'b.txt', 'same');
        $this->file($karim, 'c.txt', 'same');
        $this->assertSame(1, Blob::query()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles('blobs'));
        $this->assertSame([4, 4], [$rina->usage(), $karim->usage()]);
    }

    public function test_a_full_drive_takes_nothing_more(): void
    {
        $rina = User::factory()->create(['quota' => 10]);
        $file = $this->file($rina, 'a.txt', '12345678');
        $this->file($rina, 'copy.txt', '12345678'); // costs nothing
        $this->expectExceptionMessage('There is not enough room');
        $this->drive()->replaceContent($rina, $file, $this->blob('123')); // the old version counts too
    }

    public function test_what_lies_in_a_shared_folder_belongs_to_its_owner(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $folder = $this->folder($rina);
        app(Sharing::class)->withPerson($rina, $folder, $karim->email, Role::Writer);
        $file = $this->file($karim, 'report.txt', '12345', $folder);
        $this->assertSame([$rina->id, $karim->id], [$file->owner_id, $file->created_by]);
        $this->assertSame([5, 0], [$rina->usage(), $karim->usage()]);

        // It can be thrown away in there, but the shared folder itself cannot
        $this->actingAs($karim)->postJson('/items/trash', ['ids' => [$file->id]])->assertOk();
        $this->postJson('/items/trash', ['ids' => [$folder->id]])->assertForbidden();
        $this->postJson('/items/move', ['ids' => [$file->id, $folder->id], 'to' => $this->folder($karim)->id])->assertNotFound();
        $this->postJson('/items/move', ['ids' => [$folder->id], 'to' => $this->folder($karim)->id])->assertForbidden();
        $this->postJson('/items/delete', ['ids' => [$file->id]])->assertForbidden();
    }

    public function test_folders_cannot_be_put_into_themselves(): void
    {
        $rina = User::factory()->create();
        $a = $this->folder($rina, 'A');
        $b = $this->folder($rina, 'B', $a);
        $c = $this->folder($rina, 'C', $b);
        foreach ([$a, $c] as $to) {
            try {
                $this->drive()->move($rina, $a, $to);
                $this->fail();
            } catch (DriveException $e) {
                $this->assertSame('cannotMoveIntoItself', $e->reason);
            }
        }
        $this->drive()->move($rina, $c, null);
        $this->assertNull($c->refresh()->parent_id);
    }

    public function test_the_trash_gives_back_only_what_went_in_together(): void
    {
        $rina = User::factory()->create();
        $folder = $this->folder($rina);
        $before = $this->file($rina, 'before.txt', 'a', $folder);
        $with = $this->file($rina, 'with.txt', 'b', $folder);
        $this->actingAs($rina)->postJson('/items/trash', ['ids' => [$before->id]])->assertOk();
        $this->postJson('/items/trash', ['ids' => [$folder->id]])->assertOk();
        $this->get('/trash')->assertInertia(fn ($page) => $page->has('items', 2));
        $this->getJson("/items/{$with->id}/download")->assertOk(); // the owner still can look
        $this->patchJson("/items/{$with->id}", ['name' => 'x'])->assertNotFound();

        $this->postJson('/items/restore', ['ids' => [$folder->id]])->assertOk();
        $this->assertNull($with->refresh()->trashed_at);
        $this->assertNotNull($before->refresh()->trashed_at);

        // Its folder is gone when it comes back: it goes to "My Drive"
        $this->postJson('/items/trash', ['ids' => [$folder->id]])->assertOk();
        $this->postJson('/items/restore', ['ids' => [$before->id]])->assertOk();
        $this->assertNull($before->refresh()->parent_id);

        $this->postJson('/items/delete', ['ids' => [$before->id]])->assertUnprocessable(); // not in the trash
        $this->deleteJson('/trash')->assertOk();
        $this->assertSame([$before->id], Node::query()->pluck('id')->all());
    }

    public function test_deep_folders_can_be_deleted(): void
    {
        $rina = User::factory()->create();
        $top = $folder = $this->folder($rina);
        foreach (range(1, 40) as $i) {
            $folder = $this->folder($rina, "Level $i", $folder);
        }
        $this->file($rina, in: $folder);
        $this->drive()->deleteForever($top);
        $this->assertSame(0, Node::query()->count());
    }

    public function test_older_versions_can_come_back(): void
    {
        $rina = User::factory()->create();
        $file = $this->file($rina, 'plan.txt', 'one');
        $this->drive()->replaceContent($rina, $file, $this->blob('two'));
        $first = $file->versions()->oldest('id')->first();

        $this->actingAs($rina);
        $this->assertSame('one', $this->get("/items/{$file->id}/versions/{$first->id}")->streamedContent());
        $this->postJson("/items/{$file->id}/versions/{$first->id}/restore")->assertOk();
        $this->assertSame('one', $this->get("/items/{$file->id}/download")->streamedContent());
        $this->assertSame(3, $file->versions()->count());
        $this->deleteJson("/items/{$file->id}/versions/".$file->versions()->max('id'))->assertUnprocessable();
        $this->deleteJson("/items/{$file->id}/versions/{$first->id}")->assertOk();
    }

    public function test_a_file_arrives_in_pieces_and_goes_on_after_a_break(): void
    {
        $rina = User::factory()->create();
        $this->actingAs($rina);
        $id = $this->postJson('/uploads', ['name' => 'big.txt', 'size' => 10, 'path' => ['Photos', '2026']])->assertCreated()->json('id');
        $piece = fn (string $text, int $offset) => $this->call('PUT', "/uploads/$id", server: ['HTTP_UPLOAD_OFFSET' => $offset, 'HTTP_ACCEPT' => 'application/json'], content: $text);

        $piece('01234', 0)->assertOk()->assertJson(['received' => 5, 'item' => null]);
        $piece('01234', 0)->assertConflict()->assertJson(['received' => 5]);
        $this->getJson("/uploads/$id")->assertJson(['received' => 5]);
        $piece('5678901', 5)->assertStatus(400); // more than announced
        $item = $piece('56789', 5)->assertOk()->json('item');

        $this->assertSame('0123456789', $this->get("/items/{$item['id']}/download")->streamedContent());
        $this->assertSame(['2026', 'Photos'], [$parent = Node::find($item['parent']), $parent->parent][0] ? [$parent->name, $parent->parent->name] : []);
        $this->actingAs(User::factory()->create())->getJson("/uploads/$id")->assertNotFound();
    }

    public function test_uploading_a_known_name_asks_first(): void
    {
        $rina = User::factory()->create();
        $file = $this->file($rina, 'note.txt', 'old');
        $this->actingAs($rina)->postJson('/uploads', ['name' => 'note.txt', 'size' => 3, 'same' => 'ask'])->assertConflict()->assertJson(['taken' => $file->id]);
        $id = $this->postJson('/uploads', ['name' => 'note.txt', 'size' => 3, 'same' => 'version'])->json('id');
        $this->call('PUT', "/uploads/$id", server: ['HTTP_UPLOAD_OFFSET' => 0], content: 'new')->assertOk();
        $this->assertSame([1, 2], [Node::query()->count(), Version::query()->count()]);
        $this->postJson('/uploads', ['name' => 'empty.txt', 'size' => 0])->assertCreated()->assertJsonPath('item.size', 0);
    }

    public function test_the_right_is_checked_again_when_an_upload_ends(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $folder = $this->folder($rina);
        $permission = app(Sharing::class)->withPerson($rina, $folder, $karim->email, Role::Writer);
        $id = $this->actingAs($karim)->postJson('/uploads', ['name' => 'a.txt', 'size' => 1, 'parent' => $folder->id])->json('id');
        $permission->delete();
        $this->call('PUT', "/uploads/$id", server: ['HTTP_UPLOAD_OFFSET' => 0, 'HTTP_ACCEPT' => 'application/json'], content: 'x')->assertNotFound();
        $this->assertSame(0, Node::query()->where('is_folder', false)->count());
    }

    public function test_a_folder_downloads_as_a_zip(): void
    {
        $rina = User::factory()->create();
        $folder = $this->folder($rina, 'Trip');
        $this->file($rina, 'a.txt', 'one', $folder);
        $this->file($rina, 'a.txt', 'two', $folder);
        $this->file($rina, 'পরিকল্পনা.txt', 'three', $this->folder($rina, '../up', $folder));

        file_put_contents($path = tempnam(sys_get_temp_dir(), 'zip'), $this->actingAs($rina)->get("/items/{$folder->id}/download")->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = array_map($zip->getNameIndex(...), range(0, $zip->numFiles - 1));
        sort($names);
        $this->assertSame(['Trip/', 'Trip/..-up/', 'Trip/..-up/পরিকল্পনা.txt', 'Trip/a (2).txt', 'Trip/a.txt'], $names);
        unlink($path);
    }

    public function test_nothing_in_a_file_can_run_here(): void
    {
        $rina = User::factory()->create();
        $page = $this->file($rina, 'page.html', '<script>alert(1)</script>');
        $this->actingAs($rina);
        $response = $this->get("/items/{$page->id}/content")->assertOk();
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));

        $drawing = $this->file($rina, 'x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->assertStringContainsString("default-src 'none'", $this->get("/items/{$drawing->id}/content")->headers->get('Content-Security-Policy'));
    }

    public function test_the_sweeper_removes_only_what_nobody_needs(): void
    {
        $rina = User::factory()->create();
        $old = $this->file($rina, 'old.txt', 'old');
        $file = $this->file($rina, 'plan.txt', 'v1');
        foreach (['v2', 'v3'] as $text) {
            $this->drive()->replaceContent($rina, $file, $this->blob($text));
        }
        $file->versions()->oldest('id')->first()->update(['keep' => true]);
        $this->drive()->trash($rina, $old);
        Upload::query()->create(['id' => 'u', 'user_id' => $rina->id, 'metadata' => [], 'expires_at' => now()->addWeek()]);

        $this->artisan('almirah:sweep')->assertSuccessful();
        $this->assertSame([4, 4, 1], [Version::query()->count(), Blob::query()->count(), Upload::query()->count()]);

        $this->travel(31)->days();
        $this->artisan('almirah:sweep')->assertSuccessful();
        $this->assertSame([0, 2, 0], [Node::query()->whereKey($old->id)->count(), Version::query()->count(), Upload::query()->count()]);
        $this->assertCount(2, Storage::disk('local')->allFiles('blobs'));
    }
}
