<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a banned user's website login on their next request. Banning revokes
 * app tokens, but a website login lives in the session (or the "remember me"
 * cookie), so it is checked here — on the website, the admin panel, and the
 * API, which also accepts the website's session (Sanctum).
 */
class LogOutBannedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        if (! $guard->user()?->is_banned) {
            return $next($request);
        }

        $guard->logout(); // also replaces the "remember me" token

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        abort_if($request->is('api/*') || $request->expectsJson(), 403, __('تم إيقاف هذا الحساب.'));

        return redirect()->route('site.login')->withErrors(['phone' => __('تم إيقاف هذا الحساب.')]);
    }
}
