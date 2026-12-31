<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\SessionController;
use App\Models\ApiToken;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;

class SettingsController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Settings', [
            'tokens' => $request->user()->tokens()->latest('id')->get()->map(fn (ApiToken $t) => [
                'id' => $t->id, 'name' => $t->name, 'readOnly' => $t->read_only,
                'used' => $t->last_used_at?->toIso8601ZuluString(), 'expires' => $t->expires_at?->toIso8601ZuluString(),
            ]),
            'recoveryLeft' => count($request->user()->recovery_codes ?? []),
            'address' => url('/'),
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['name' => 'required|string|max:100']));

        return back()->with('notice', __('Saved.'));
    }

    public function locale(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(['en', 'bn'])]])['locale'];
        $request->user()?->update(['locale' => $locale]);

        return back()->withCookie(cookie()->forever('locale', $locale));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate(['current' => 'required|current_password', 'password' => ['required', 'confirmed', Password::min(8)]], ['current.current_password' => __('This password is not right.')]);
        // Other browsers are signed out, because their sessions hold the old hash.
        $request->user()->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        Auth::guard('web')->login($request->user());

        return back()->with('notice', __('Your password is changed. Other browsers are signed out.'));
    }

    public function twoFactorBegin(Request $request, Google2FA $google): JsonResponse
    {
        $this->confirmPassword($request);
        $secret = $google->generateSecretKey(32);
        $request->user()->update(['two_factor_secret' => $secret, 'two_factor_at' => null]);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($google->getQRCodeUrl(config('app.name'), $request->user()->email, $secret));

        return response()->json(['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg)]);
    }

    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string']);
        $user = $request->user();
        if (! $user->two_factor_secret || ! SessionController::codeIsRight($user, str_replace(' ', '', $request->string('code')->value()))) {
            throw ValidationException::withMessages(['code' => __('This code is not right.')]);
        }
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->update(['two_factor_at' => now(), 'recovery_codes' => $codes]);

        return response()->json(['codes' => $codes]);
    }

    public function twoFactorOff(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $request->user()->update(['two_factor_at' => null, 'two_factor_secret' => null, 'recovery_codes' => null]);

        return back()->with('notice', __('Sign-in with a code is off.'));
    }

    public function createToken(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'readOnly' => 'boolean', 'days' => ['nullable', Rule::in([30, 90, 365])]]);

        return response()->json(['token' => ApiToken::issue($request->user(), $data['name'], $data['readOnly'] ?? false, isset($data['days']) ? Carbon::now()->addDays((int) $data['days']) : null)], 201);
    }

    public function deleteToken(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->delete();

        return back();
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['password' => 'required|current_password'], ['password.current_password' => __('This password is not right.')]);
    }
}
