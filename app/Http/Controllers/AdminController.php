<?php

namespace App\Http\Controllers;

use App\Mail\Invitation;
use App\Mail\ItemShared;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Admin', [
            'users' => User::query()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'admin' => $u->is_admin, 'disabled' => $u->disabled_at !== null,
                'twoFactor' => $u->two_factor_at !== null, 'quota' => $u->quota, 'usage' => $u->usage(), 'since' => $u->created_at->toIso8601ZuluString(),
            ]),
            'settings' => Setting::everything(),
            'stored' => (int) DB::table('blobs')->sum('size'),
            // What the files would need if every copy were kept apart.
            'counted' => (int) DB::table('versions')->join('blobs', 'blobs.id', '=', 'versions.blob_id')->sum('blobs.size'),
            'files' => DB::table('nodes')->where('is_folder', false)->count(),
        ]);
    }

    public function invite(Request $request): JsonResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email:rfc', Rule::unique('users', 'email')]], ['email.unique' => __('This person has an account already.')])['email']);
        $url = ItemShared::invitation($email);
        Mail::to($email)->locale($request->user()->locale)->queue(new Invitation($request->user(), $url));

        // Shown as well, for servers that cannot send mail.
        return response()->json(['url' => $url]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['quota' => 'sometimes|nullable|integer|min:0', 'admin' => 'sometimes|boolean', 'disabled' => 'sometimes|boolean']);
        DB::transaction(function () use ($data, $user) {
            User::query()->where('is_admin', true)->lockForUpdate()->get();
            $user->update([
                ...array_intersect_key($data, ['quota' => 1]),
                ...(isset($data['admin']) ? ['is_admin' => $data['admin']] : []),
                ...(isset($data['disabled']) ? ['disabled_at' => $data['disabled'] ? now() : null] : []),
            ]);
            // Somebody has to be left who can open this page.
            abort_unless(User::query()->where('is_admin', true)->whereNull('disabled_at')->exists(), 422, __('There has to be at least one administrator.'));
        });

        return back()->with('notice', __('Saved.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        foreach ($request->validate(['members_can_invite' => 'boolean', 'members_can_link' => 'boolean']) as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => (bool) $value]);
        }

        return back()->with('notice', __('Saved.'));
    }
}
