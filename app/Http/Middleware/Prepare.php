<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** Language, blocked accounts, and headers that keep the page to itself. */
class Prepare
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->disabled_at) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }

        $cookie = $request->cookie('locale');
        app()->setLocale($user->locale ?? (in_array($cookie, ['en', 'bn'], true) ? $cookie : ($request->getPreferredLanguage(['en', 'bn']) ?? 'en')));

        Vite::useCspNonce();
        $response = $next($request);

        $response->headers->set('Referrer-Policy', 'same-origin'); // links hold the secret of an item
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! $response->headers->has('Content-Security-Policy') && ! $response instanceof BinaryFileResponse && ! Vite::isRunningHot()) {
            $nonce = Vite::cspNonce();
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "script-src 'self' 'nonce-$nonce'", "worker-src 'self' blob:", "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob: https:", "media-src 'self' https:", "connect-src 'self' https:", "font-src 'self' data:",
                "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
