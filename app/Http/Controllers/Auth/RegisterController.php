<?php

namespace App\Http\Controllers\Auth;

use App\Drive\Sharing;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** The first person becomes the administrator. Everybody after that needs an invitation. */
class RegisterController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $email = $this->invited($request);
        if ($email === null && User::query()->exists()) {
            return Inertia::render('Auth/Closed');
        }
        if ($email !== null && User::query()->where('email', $email)->exists()) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/Register', ['email' => $email, 'action' => $request->getRequestUri()]);
    }

    public function store(Request $request, Sharing $sharing): RedirectResponse
    {
        $email = $this->invited($request);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            ...($email ? [] : ['email' => 'required|email:rfc|max:255']), // an invitation decides the address
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = DB::transaction(function () use ($data, $email) {
            // Two people may race for the first account.
            $first = ! User::query()->lockForUpdate()->exists();
            abort_if($email === null && ! $first, 403);
            abort_if($email !== null && User::query()->where('email', $email)->exists(), 409);

            return User::create([
                'name' => $data['name'], 'email' => $email ?? Str::lower($data['email']), 'password' => $data['password'],
                'is_admin' => $first, 'locale' => app()->getLocale(), 'quota' => $first ? null : self::defaultQuota(),
            ]);
        });
        if ($email) {
            $sharing->claim($user);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route($email && $user->nodes()->doesntExist() ? 'shared' : 'drive'));
    }

    public static function defaultQuota(): ?int
    {
        $gb = config('almirah.default_quota_gb');

        return $gb === null || $gb === '' ? null : (int) ($gb * 1024 ** 3);
    }

    private function invited(Request $request): ?string
    {
        return $request->hasValidSignature() ? Str::lower((string) $request->query('email')) : null;
    }
}
