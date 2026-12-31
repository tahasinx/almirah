<?php

namespace App\Http\Middleware;

use App\Drive\DriveException;
use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Reads "Authorization: Bearer alm_...", which is what the client libraries of Google send. */
class ApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiToken::find((string) $request->bearerToken());
        if (! $token || $token->user->disabled_at) {
            throw new DriveException('Invalid Credentials', 401, 'authError');
        }
        if ($token->read_only && ! $request->isMethodSafe()) {
            throw new DriveException('This key may only read.', 403, 'insufficientPermissions');
        }
        if (! $token->last_used_at || $token->last_used_at < now()->subMinute()) {
            $token->update(['last_used_at' => now()]);
        }

        Auth::setUser($token->user);
        app()->setLocale('en');

        return $next($request);
    }
}
