<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function forgot(): Response
    {
        return Inertia::render('Auth/Forgot');
    }

    public function send(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink(['email' => Str::lower($request->string('email'))]);

        // The answer is the same for an unknown address.
        return back()->with('notice', __('If this address has an account, a mail is on its way.'));
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/Reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => ['required', 'confirmed', Rule::min(8)]]);
        $status = Password::reset([...$data, 'email' => Str::lower($data['email'])], function (User $user, string $password) {
            // A new "remember" text signs out every browser that was remembered.
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This link does not work any more. Ask for a new one.')]);
        }

        return redirect()->route('login')->with('notice', __('Your password is changed. Sign in with it.'));
    }
}
