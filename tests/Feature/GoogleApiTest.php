<?php

namespace Tests\Feature;

use App\Drive\Role;
use App\Drive\Sharing;
use App\Http\Controllers\Api\Fields;
use App\Http\Controllers\Api\FileResource;
use App\Models\Node;
use App\Models\User;
use Tests\TestCase;

class GoogleApiTest extends TestCase
{
    public function test_a_key_is_needed_and_a_reading_key_only_reads(): void
    {
        $rina = User::factory()->create();
        $this->getJson('/drive/v3/files')->assertUnauthorized()->assertJsonPath('error.errors.0.reason', 'authError');
        $this->key($rina, readOnly: true)->getJson('/drive/v3/files')->assertOk();
        $this->postJson('/drive/v3/files', ['name' => 'x'])->assertForbidden()->assertJsonPath('error.code', 403);
    }

    public function test_the_query_language(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $folder = $this->folder($rina, 'Plans');
        $this->file($rina, 'Project plan.pdf', 'x', $folder);
        $this->file($rina, "Rina's notes.txt", 'the quick brown fox');
        $trashed = $this->file($rina, 'old.txt', 'y');
        $this->drive()->trash($rina, $trashed);
        $shared = $this->file($karim, 'From Karim.txt', 'z');
        app(Sharing::class)->withPerson($karim, $shared, $rina->email, Role::Reader);
        $this->file($karim, 'Private.txt', 'p');
        $this->drive()->star($rina, $folder, true);
        $this->key($rina);

        $root = FileResource::rootId($rina);
        foreach ([
            '' => ['From Karim.txt', 'Plans', 'Project plan.pdf', "Rina's notes.txt", 'old.txt'],
            'trashed = false' => ['From Karim.txt', 'Plans', 'Project plan.pdf', "Rina's notes.txt"],
            "'root' in parents and trashed=false" => ['Plans', "Rina's notes.txt"],
            "'$root' in parents and not trashed = true" => ['Plans', "Rina's notes.txt"],
            "'{$folder->id}' in parents" => ['Project plan.pdf'],
            "mimeType = 'application/vnd.google-apps.folder'" => ['Plans'],
            "mimeType contains 'text/' and trashed = false" => ['From Karim.txt', "Rina's notes.txt"],
            "name contains 'plan'" => ['Plans', 'Project plan.pdf'],
            "name contains 'lan'" => [],
            "name = 'Rina\\'s notes.txt'" => ["Rina's notes.txt"],
            "fullText contains 'brown fox'" => ["Rina's notes.txt"],
            'sharedWithMe' => null,
            'sharedWithMe = true' => ['From Karim.txt'],
            'starred = true or (trashed = true and name != \'x\')' => ['Plans', 'old.txt'],
            "'me' in owners and trashed = false" => ['Plans', 'Project plan.pdf', "Rina's notes.txt"],
            "modifiedTime > '2020-01-01T00:00:00' and modifiedTime < '2021-01-01T00:00:00Z'" => [],
            "name = 'x' and" => null, 'drop table' => null, "name like 'x'" => null, "(name = 'x'" => null, "nonsense = 'x'" => null,
        ] as $q => $expected) {
            $response = $this->getJson('/drive/v3/files?'.http_build_query(['q' => $q]));
            if ($expected === null) {
                $response->assertStatus(400)->assertJsonPath('error.errors.0.reason', 'invalid');

                continue;
            }
            $names = array_column($response->assertOk()->json('files'), 'name');
            sort($names);
            $this->assertSame($expected, $names, $q);
        }
    }

    public function test_pages_do_not_overlap_and_tokens_fit_one_question(): void
    {
        $rina = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->file($rina, "$i.txt", (string) $i);
        }
        $this->key($rina);
        $names = [];
        $token = null;
        do {
            $page = $this->getJson('/drive/v3/files?'.http_build_query(['pageSize' => 2, 'orderBy' => 'name desc', 'fields' => 'nextPageToken, files(name)', 'pageToken' => $token]))->assertOk()->json();
            array_push($names, ...$page['files']);
            $last = $token;
            $token = $page['nextPageToken'] ?? null;
        } while ($token);
        $this->assertSame([['name' => '5.txt'], ['name' => '4.txt'], ['name' => '3.txt'], ['name' => '2.txt'], ['name' => '1.txt']], $names);
        $this->getJson('/drive/v3/files?'.http_build_query(['pageToken' => $last, 'orderBy' => 'name']))->assertStatus(400);
    }

    public function test_contents_come_in_all_three_ways(): void
    {
        $rina = User::factory()->create();
        $folder = $this->folder($rina);
        $this->key($rina);

        $id = $this->call('POST', '/upload/drive/v3/files?uploadType=media', server: $this->headers(['Content-Type' => 'text/plain']), content: ' plain ')->assertOk()->json('id');
        $this->assertSame(' plain ', $this->get("/drive/v3/files/$id?alt=media")->streamedContent());

        $content = "line\r\n--other\r\n\0bytes\r\n";
        $body = "--b1\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".json_encode(['name' => 'two.bin', 'parents' => [$folder->id], 'appProperties' => ['k' => 'v']])."\r\n--b1\r\nContent-Type: application/x-thing\r\n\r\n$content\r\n--b1--";
        $two = $this->call('POST', '/upload/drive/v3/files?uploadType=multipart&fields=id,mimeType,parents,size,md5Checksum,appProperties', server: $this->headers(['Content-Type' => 'multipart/related; boundary=b1']), content: $body)->assertOk()->json();
        $this->assertSame([[$folder->id], (string) strlen($content), md5($content), ['k' => 'v']], [$two['parents'], $two['size'], $two['md5Checksum'], $two['appProperties']]);
        $this->assertSame($content, $this->get("/drive/v3/files/{$two['id']}?alt=media")->streamedContent());

        $begin = $this->withHeaders(['X-Upload-Content-Length' => '10', 'X-Upload-Content-Type' => 'text/plain'])->postJson('/upload/drive/v3/files?uploadType=resumable&fields=id,name', ['name' => 'three.txt'])->assertOk();
        $url = $begin->headers->get('Location');
        $put = fn (string $text, string $range) => $this->call('PUT', $url, server: $this->headers(['Content-Range' => $range]), content: $text);
        $put('01234', 'bytes 0-4/10')->assertStatus(308)->assertHeader('Range', 'bytes=0-4');
        $put('', 'bytes */10')->assertStatus(308)->assertHeader('Range', 'bytes=0-4');
        $put('01234', 'bytes 0-4/10')->assertStatus(308)->assertHeader('Range', 'bytes=0-4'); // sent twice
        $three = $put('56789', 'bytes 5-9/10')->assertOk()->json();
        $this->assertSame('three.txt', $three['name']);
        $this->assertSame('0123456789', $this->get("/drive/v3/files/{$three['id']}?alt=media")->streamedContent());

        $this->call('PATCH', "/upload/drive/v3/files/{$three['id']}?uploadType=media", server: $this->headers(['Content-Type' => 'text/plain']), content: 'new')->assertOk();
        $this->assertCount(2, $this->getJson("/drive/v3/files/{$three['id']}/revisions")->json('revisions'));
    }

    public function test_the_life_of_a_file(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $this->key($rina);
        $folder = $this->postJson('/drive/v3/files', ['name' => 'Work', 'mimeType' => Node::FOLDER, 'folderColorRgb' => '#4986e7'])->assertOk()->json('id');
        $id = $this->postJson('/drive/v3/files?fields=*', ['name' => 'a.txt', 'starred' => true])->assertOk()->assertJson(['starred' => true, 'size' => '0', 'parents' => [FileResource::rootId($rina)], 'ownedByMe' => true])->json('id');
        $this->patchJson("/drive/v3/files/$id?addParents=$folder&removeParents=root&fields=parents,name", ['name' => 'b.txt'])->assertOk()->assertExactJson(['name' => 'b.txt', 'parents' => [$folder]]);

        $permission = $this->postJson("/drive/v3/files/$id/permissions?sendNotificationEmail=false", ['type' => 'user', 'role' => 'writer', 'emailAddress' => $karim->email])->assertOk()->json('id');
        $this->assertSame(['owner', 'writer'], array_column($this->getJson("/drive/v3/files/$id/permissions")->json('permissions'), 'role'));
        $this->patchJson("/drive/v3/files/$id/permissions/$permission", ['role' => 'reader'])->assertOk()->assertJsonPath('role', 'reader');
        $this->deleteJson("/drive/v3/files/$id/permissions/$permission")->assertNoContent();
        $this->postJson("/drive/v3/files/$id/permissions", ['type' => 'domain', 'role' => 'reader'])->assertStatus(400);

        $comment = $this->postJson("/drive/v3/files/$id/comments?fields=id", ['content' => 'Look'])->assertOk()->json('id');
        $this->postJson("/drive/v3/files/$id/comments/$comment/replies?fields=action", ['action' => 'resolve'])->assertOk()->assertExactJson(['action' => 'resolve']);
        $this->getJson("/drive/v3/files/$id/comments?fields=comments(resolved,replies/content)")->assertExactJson(['comments' => [['resolved' => true, 'replies' => [['content' => 'Resolve']]]]]);

        $this->postJson("/drive/v3/files/$id/copy", ['name' => 'c.txt'])->assertOk()->assertJsonPath('name', 'c.txt');
        $this->patchJson("/drive/v3/files/$id?fields=trashed", ['trashed' => true])->assertExactJson(['trashed' => true]);
        $this->deleteJson("/drive/v3/files/$id")->assertNoContent();
        $this->getJson("/drive/v3/files/$id")->assertNotFound()->assertJsonPath('error.message', "File not found: $id.");
        $this->getJson('/drive/v3/about?fields=user,storageQuota')->assertJsonPath('user.emailAddress', $rina->email);
        $this->get("/drive/v3/files/$id")->assertNotFound()->assertJsonPath('error.code', 404); // without asking for JSON
        $this->getJson('/drive/v3/nothing')->assertNotFound()->assertJsonPath('error.code', 404);
    }

    public function test_field_masks(): void
    {
        $data = ['a' => 1, 'b' => ['c' => 2, 'd' => ['e' => 3, 'f' => 4]], 'l' => [['x' => 1, 'y' => 2], ['x' => 3, 'y' => 4]]];
        foreach (['a' => ['a' => 1], 'b/d/e' => ['b' => ['d' => ['e' => 3]]], 'b(c, d(f)), l/x' => ['b' => ['c' => 2, 'd' => ['f' => 4]], 'l' => [['x' => 1], ['x' => 3]]], '*' => $data, 'b/c,b/d/f' => ['b' => ['c' => 2, 'd' => ['f' => 4]]]] as $mask => $expected) {
            $this->assertSame($expected, Fields::parse($mask)->of($data), $mask);
        }
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function headers(array $headers): array
    {
        return $this->transformHeadersToServerVars([...$this->defaultHeaders, 'Accept' => 'application/json', ...$headers]);
    }
}
