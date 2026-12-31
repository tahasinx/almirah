<?php

namespace Tests\Feature;

use App\Drive\Role;
use App\Drive\Sharing;
use App\Models\User;
use Tests\TestCase;
use ZipArchive;

class SearchTest extends TestCase
{
    public function test_words_are_found_in_names_and_in_documents(): void
    {
        [$rina, $karim] = User::factory(2)->create();
        $this->file($rina, 'Budget 2026.csv', "item,cost\nCotton yarn,1200");
        $this->file($rina, 'Letter.docx', $this->docx('Dear Mr Rahman, the shipment is late.'));
        $this->file($karim, 'Secret yarn.txt', 'yarn');
        $shared = $this->folder($karim, 'Shared');
        $this->file($karim, 'Yarn prices.txt', 'x', $shared);
        app(Sharing::class)->withPerson($karim, $shared, $rina->email, Role::Reader);
        $this->actingAs($rina);

        $this->assertSame(['Budget 2026.csv', 'Yarn prices.txt'], $this->names('yarn'));
        $this->assertSame(['Letter.docx'], $this->names('"shipment is late"'));
        $this->assertSame([], $this->names('100%'));
        $this->assertSame(['Budget 2026.csv'], $this->names('type:spreadsheet'));
        $this->assertSame(['Letter.docx'], $this->names('type:docx rahman'));
        $this->assertSame(['Shared', 'Yarn prices.txt'], $this->names('owner:'.$karim->email));
        $this->assertSame(['Budget 2026.csv'], $this->names('yarn owner:me'));
        $this->assertSame(['Budget 2026.csv'], $this->names('yarn -prices'));
        $this->assertSame([], $this->names('before:2020-01-01'));
        $this->assertSame(['Yarn prices.txt'], $this->names("in:{$shared->id}"));
        $this->assertSame([], $this->names('is:starred'));
    }

    public function test_recent_shows_what_was_opened_or_changed_last(): void
    {
        $rina = User::factory()->create();
        [$a, $b] = [$this->file($rina, 'a.txt', 'a'), $this->file($rina, 'b.txt', 'b')];
        $this->travel(1)->minutes();
        $this->actingAs($rina)->get("/files/{$a->id}")->assertOk();
        $this->get('/recent')->assertInertia(fn ($page) => $page->where('items.0.id', $a->id)->where('items.1.id', $b->id));
    }

    /** @return array<int, string> */
    private function names(string $q): array
    {
        $names = array_column($this->getJson('/search?q='.urlencode($q))->assertOk()->json('items'), 'name');
        sort($names);

        return $names;
    }

    private function docx(string $text): string
    {
        $zip = new ZipArchive;
        $zip->open($path = tempnam(sys_get_temp_dir(), 'docx'), ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', "<w:document><w:body><w:p><w:r><w:t>$text</w:t></w:r></w:p></w:body></w:document>");
        $zip->close();

        return (string) file_get_contents($path);
    }
}
