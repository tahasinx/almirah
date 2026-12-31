<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => config('app.name'),
            'locale' => app()->getLocale(),
            'me' => $user ? [
                'name' => $user->name, 'email' => $user->email, 'admin' => $user->is_admin,
                'quota' => $user->quota, 'usage' => fn () => $user->usage(), 'twoFactor' => $user->two_factor_at !== null,
                'canLink' => fn () => $user->is_admin || Setting::allows('members_can_link'), 'canInvite' => fn () => $user->is_admin || Setting::allows('members_can_invite'),
            ] : null,
            'notice' => fn () => $request->session()->get('notice'),
        ];
    }
}
