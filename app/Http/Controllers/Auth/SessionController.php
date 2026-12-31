<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

class SessionController extends Controller
{
    public function create(): Response|RedirectResponse
    {
        return User::query()->exists() ? Inertia::render('Auth/Login', ['demo' => config('almirah.demo')]) : redirect()->route('register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|string|email', 'password' => 'required|string']);
        $email = Str::lower($request->string('email')->value());
        $this->slowDown($key = 'login:'.$email.'|'.$request->ip(), 'email');

        $user = User::query()->where('email', $email)->first();
        // A password is compared in any case, so that the time does not tell which addresses exist.
        $right = Hash::check($request->string('password')->value(), $user->password ?? '$2y$12$MOiRJQrDiRvMsxFsbCJCuuyiYVV3rBxMfLzP0b9YbEUWyqSMCdM.O');
        if (! $user || ! $right || $user->disabled_at) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['email' => __('The email or the password is not right.')]);
        }
        RateLimiter::clear($key);

        if ($user->two_factor_at) {
            $request->session()->put('login', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'until' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('two-factor');
        }

        return $this->enter($request, $user, $request->boolean('remember'));
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        return $this->waiting($request) ? Inertia::render('Auth/TwoFactor') : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:50']);
        $user = $this->waiting($request);
        if (! $user) {
            return redirect()->route('login');
        }
        $this->slowDown($key = "two-factor:{$user->id}", 'code');

        $code = str_replace(' ', '', $request->string('code')->value());
        if (! self::codeIsRight($user, $code) && ! $this->useRecoveryCode($user, $code)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['code' => __('This code is not right.')]);
        }
        RateLimiter::clear($key);

        return $this->enter($request, $user, (bool) $request->session()->pull('login')['remember']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /** Each code works once, even within its half minute. */
    public static function codeIsRight(User $user, string $code): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $last = (int) Cache::get($key = "two-factor-used:{$user->id}", 0);
        $step = app(Google2FA::class)->verifyKeyNewer((string) $user->two_factor_secret, $code, $last, 1);
        if ($step === false) {
            return false;
        }
        Cache::put($key, $step === true ? app(Google2FA::class)->getTimestamp() : $step, now()->addMinutes(5));

        return true;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->recovery_codes ?? [];
        $found = array_filter($codes, fn (string $known) => hash_equals($known, Str::lower($code)));
        if (! $found) {
            return false;
        }
        $user->update(['recovery_codes' => array_values(array_diff($codes, $found))]);

        return true;
    }

    private function waiting(Request $request): ?User
    {
        $login = $request->session()->get('login');

        return $login && $login['until'] > now()->timestamp ? User::query()->whereNull('disabled_at')->find($login['id']) : null;
    }

    private function enter(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('drive'));
    }

    private function slowDown(string $key, string $field): void
    {
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => __('Too many attempts. Try again in :n minutes.', ['n' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }
    }
}
