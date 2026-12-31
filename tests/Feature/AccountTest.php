<?php

namespace Tests\Feature;

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccountTest extends TestCase
{
    public function test_the_first_person_becomes_administrator_and_then_the_door_is_closed(): void
    {
        $this->get('/')->assertRedirect('/register');
        $data = ['name' => 'Rina', 'email' => 'Rina@Example.com', 'password' => 'long enough', 'password_confirmation' => 'long enough'];
        $this->post('/register', $data)->assertRedirect('/drive');
        $this->assertTrue(User::query()->firstWhere('email', 'rina@example.com')->is_admin);
        auth()->logout();
        $this->post('/register', [...$data, 'email' => 'second@example.com'])->assertForbidden();
        $this->get('/register')->assertInertia(fn ($page) => $page->component('Auth/Closed'));
    }

    public function test_guessing_is_slowed_down_and_blocked_people_stay_out(): void
    {
        $rina = User::factory()->create();
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => $rina->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $rina->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 5 minutes.']);
        $this->travel(6)->minutes();
        $this->post('/login', ['email' => $rina->email, 'password' => 'password'])->assertRedirect('/drive');

        $rina->update(['disabled_at' => now()]);
        $this->actingAs($rina->refresh())->get('/drive')->assertRedirect('/login');
        $this->key($rina)->getJson('/drive/v3/about')->assertUnauthorized();
    }

    public function test_sign_in_with_a_code(): void
    {
        $rina = User::factory()->create();
        $google = new Google2FA;
        $this->actingAs($rina)->postJson('/settings/two-factor', ['password' => 'wrong'])->assertUnprocessable();
        $secret = str_replace(' ', '', $this->postJson('/settings/two-factor', ['password' => 'password'])->assertOk()->json('secret'));
        $codes = $this->putJson('/settings/two-factor', ['code' => $google->getCurrentOtp($secret)])->assertOk()->json('codes');
        $this->assertCount(8, $codes);
        $this->post('/logout');

        $this->post('/login', ['email' => $rina->email, 'password' => 'password'])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => $google->getCurrentOtp($secret)])->assertSessionHasErrors('code'); // used a moment ago
        $this->post('/two-factor', ['code' => $codes[0]])->assertRedirect('/drive');
        $this->assertAuthenticatedAs($rina);
        $this->post('/logout');
        $this->post('/login', ['email' => $rina->email, 'password' => 'password']);
        $this->post('/two-factor', ['code' => $codes[0]])->assertSessionHasErrors('code'); // works once
    }

    public function test_only_administrators_manage_people_and_one_always_stays(): void
    {
        [$rina, $karim] = [User::factory()->admin()->create(), User::factory()->create()];
        $this->actingAs($karim)->get('/admin')->assertForbidden();
        $this->patch("/admin/users/{$karim->id}", ['admin' => true])->assertForbidden();

        $this->actingAs($rina)->get('/admin')->assertInertia(fn ($page) => $page->component('Admin')->has('users', 2));
        $this->patch("/admin/users/{$rina->id}", ['admin' => false])->assertStatus(422);
        $this->assertTrue($rina->refresh()->is_admin);
        $this->patch("/admin/users/{$karim->id}", ['quota' => 5000, 'admin' => true])->assertRedirect();
        $this->assertSame([5000, true], [$karim->refresh()->quota, $karim->is_admin]);
        $this->assertStringContainsString('signature=', $this->postJson('/admin/invitations', ['email' => 'new@example.com'])->assertOk()->json('url'));
        $this->postJson('/admin/invitations', ['email' => $karim->email])->assertUnprocessable();
    }
}
