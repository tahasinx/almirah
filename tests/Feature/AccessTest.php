<?php

namespace Tests\Feature;

use App\Drive\Access;
use App\Drive\Role;
use App\Drive\Sharing;
use App\Mail\ItemShared;
use App\Models\Permission;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_a_permission_on_a_folder_holds_for_everything_in_it_and_the_best_one_counts(): void
    {
        [$rina, $karim, $other] = User::factory(3)->create();
        $top = $this->folder($rina, 'Top');
        $sub = $this->folder($rina, 'Sub', $top);
        $file = $this->file($rina, in: $sub);
        app(Sharing::class)->withPerson($rina, $top, $karim->email, Role::Reader);
        app(Sharing::class)->withPerson($rina, $sub, $karim->email, Role::Writer);

        $access = app(Access::class);
        $this->assertSame(Role::Reader, $access->role($karim, $top));
        $this->assertSame(Role::Writer, $access->role($karim, $file));
        $this->assertSame(Role::Owner, $access->role($rina, $file));
        $this->assertNull($access->role($other, $file));
        $this->assertNull($access->role(null, $file));
    }

    public function test_strangers_learn_nothing_and_readers_change_nothing(): void
    {
        [$rina, $karim, $other] = User::factory(3)->create();
        $file = $this->file($rina);
        app(Sharing::class)->withPerson($rina, $file, $karim->email, Role::Reader);

        $this->actingAs($other);
        foreach (["/items/{$file->id}", "/items/{$file->id}/download", "/items/{$file->id}/content", "/items/{$file->id}/comments"] as $url) {
            $this->getJson($url)->assertNotFound();
        }
        $this->patchJson("/items/{$file->id}", ['name' => 'x'])->assertNotFound();

        $this->actingAs($karim);
        $this->getJson("/items/{$file->id}")->assertOk();
        $this->assertSame('Hello', $this->get("/items/{$file->id}/download")->streamedContent());
        $this->patchJson("/items/{$file->id}", ['name' => 'x'])->assertForbidden();
        $this->postJson("/items/{$file->id}/comments", ['body' => 'x'])->assertForbidden();
        $this->postJson('/items/trash', ['ids' => [$file->id]])->assertForbidden();
        $this->postJson("/items/{$file->id}/people", ['emails' => [$other->email], 'role' => 'reader'])->assertForbidden();
    }

    public function test_writers_can_share_unless_the_owner_forbids_it(): void
    {
        [$rina, $karim, $other] = User::factory(3)->create();
        $file = $this->file($rina);
        app(Sharing::class)->withPerson($rina, $file, $karim->email, Role::Writer);

        $this->actingAs($karim)->postJson("/items/{$file->id}/people", ['emails' => [$other->email], 'role' => 'reader'])->assertCreated();
        $this->patchJson("/items/{$file->id}", ['writersCanShare' => false])->assertForbidden();
        $this->actingAs($rina)->patchJson("/items/{$file->id}", ['writersCanShare' => false])->assertOk();
        $this->actingAs($karim)->putJson("/items/{$file->id}/link", ['role' => 'reader'])->assertForbidden();
        $this->deleteJson('/permissions/'.Permission::query()->where('user_id', $other->id)->value('id'))->assertForbidden();
        // Leaving is always possible
        $this->deleteJson('/permissions/'.Permission::query()->where('user_id', $karim->id)->value('id'))->assertOk();
        $this->getJson("/items/{$file->id}")->assertNotFound();
    }

    public function test_a_link_lets_visitors_look_until_it_ends(): void
    {
        $rina = User::factory()->create();
        $folder = $this->folder($rina);
        $file = $this->file($rina, in: $folder);
        $this->get("/files/{$file->id}")->assertInertia(fn ($page) => $page->component('Missing'));

        app(Sharing::class)->withLink($rina, $folder, Role::Writer, expiresAt: now()->addDay());
        $this->get("/files/{$file->id}")->assertInertia(fn ($page) => $page->component('File')->where('item.role', 'reader')->where('item.owner.email', null));
        $this->get("/folders/{$folder->id}")->assertInertia(fn ($page) => $page->component('Browse')->has('items', 1));
        $this->get("/items/{$file->id}/download")->assertOk();
        $this->patchJson("/items/{$file->id}", ['name' => 'x'])->assertUnauthorized();

        // Somebody with an account may use the whole role
        $this->actingAs(User::factory()->create())->patchJson("/items/{$file->id}", ['name' => 'By link.txt'])->assertOk();

        $this->travel(2)->days();
        auth()->logout();
        $this->get("/items/{$file->id}/download")->assertNotFound();
    }

    public function test_a_link_can_have_a_password(): void
    {
        $rina = User::factory()->create();
        $file = $this->file($rina);
        $this->actingAs($rina)->putJson("/items/{$file->id}/link", ['role' => 'reader', 'password' => 'open sesame'])->assertOk();
        $this->assertStringNotContainsString('sesame', (string) Permission::query()->toBase()->value('password'));
        auth()->logout();

        $this->get("/files/{$file->id}")->assertInertia(fn ($page) => $page->component('Locked')->missing('item'));
        $this->get("/items/{$file->id}/download")->assertNotFound();
        $this->from('/')->post("/unlock/{$file->id}", ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post("/unlock/{$file->id}", ['password' => 'open sesame'])->assertRedirect("/open/{$file->id}");
        $this->get("/items/{$file->id}/download")->assertOk();

        // A new password locks it again
        Permission::query()->first()->update(['password' => 'another one']);
        $this->get("/items/{$file->id}/download")->assertNotFound();
    }

    public function test_an_invitation_by_email_becomes_access_when_the_person_joins(): void
    {
        $rina = User::factory()->create();
        $file = $this->file($rina);
        $this->actingAs($rina)->postJson("/items/{$file->id}/people", ['emails' => ['New@Example.com'], 'role' => 'commenter', 'message' => 'Have a look'])->assertCreated();
        Mail::assertQueued(ItemShared::class, fn (ItemShared $mail) => $mail->hasTo('new@example.com') && str_contains($mail->render(), 'Have a look'));
        auth()->logout();

        $url = ItemShared::invitation('new@example.com');
        $this->get(str_replace('new%40', 'evil%40', $url))->assertInertia(fn ($page) => $page->component('Auth/Closed'));
        $this->post($url, ['name' => 'New', 'password' => 'long enough', 'password_confirmation' => 'long enough'])->assertRedirect('/shared');
        $new = User::query()->firstWhere('email', 'new@example.com');
        $this->assertSame(Role::Commenter, app(Access::class)->role($new, $file));
        $this->assertFalse($new->is_admin);
    }

    public function test_the_administrator_can_switch_off_links_and_invitations(): void
    {
        $rina = User::factory()->create();
        $file = $this->file($rina);
        foreach (array_keys(Setting::DEFAULTS) as $key) {
            Setting::query()->create(['key' => $key, 'value' => false]);
        }
        $this->actingAs($rina)->putJson("/items/{$file->id}/link", ['role' => 'reader'])->assertForbidden();
        $this->postJson("/items/{$file->id}/people", ['emails' => ['nobody@example.com'], 'role' => 'reader'])->assertForbidden();
        $this->postJson("/items/{$file->id}/people", ['emails' => [User::factory()->create()->email], 'role' => 'reader'])->assertCreated();
    }
}
