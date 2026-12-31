<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TranslationTest extends TestCase
{
    public function test_every_sentence_of_the_server_has_a_bangla_one(): void
    {
        $known = json_decode(File::get(lang_path('bn.json')), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];
        foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views')), new \SplFileInfo(base_path('bootstrap/app.php'))] as $file) {
            // Programs read English, as they do from Google. People never see these.
            if (str_contains($file->getPathname(), 'Controllers/Api') || in_array($file->getFilename(), ['ApiQuery.php', 'ApiAuth.php'], true)) {
                continue;
            }
            preg_match_all("/(?:__\(|DriveException\()\s*'((?:[^'\\\\]|\\\\.)+)'/", File::get($file->getPathname()), $found);
            foreach ($found[1] as $sentence) {
                if (! isset($known[$sentence])) {
                    $missing[] = "{$file->getFilename()}: $sentence";
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_messages_come_in_the_language_of_the_person(): void
    {
        $user = User::factory()->create(['locale' => 'bn']);

        $this->actingAs($user)->postJson('/folders', ['name' => ''])->assertUnprocessable()->assertJsonPath('errors.name.0', 'নাম লিখতে হবে।');
        $this->actingAs($user)->getJson('/items/unknown')->assertNotFound()->assertJsonPath('message', 'এটি নেই, অথবা আপনার এটি খোলার অনুমতি নেই।');
    }

    public function test_the_demo_fills_an_empty_server_once(): void
    {
        $this->seed();
        $this->assertSame(4, User::query()->count());
        $rina = User::query()->where('email', 'rina@almirah.test')->firstOrFail();
        $this->actingAs($rina)->getJson('/drive')->assertOk()->assertJsonCount(13, 'items');
        $this->actingAs($rina)->getJson('/search?q=teak')->assertOk()->assertJsonFragment(['name' => 'Supply of teak 2027.docx']);
        $this->seed();
        $this->assertSame(4, User::query()->count());
    }
}
