<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Pasife alınan kullanıcının açık oturumunu kapatır. */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Bu hesap kullanıma kapatıldı.']);
        }

        // Oturum çerezi başka bir tarayıcıya/cihaza kopyalanırsa oturumu düşür.
        if ($user && $request->hasSession()) {
            $boundUa = $request->session()->get('device_ua');
            $currentUa = hash('sha256', (string) $request->userAgent());

            if ($boundUa !== null && ! hash_equals($boundUa, $currentUa)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['email' => 'Cihaz değişikliği algılandı. Güvenlik için tekrar giriş yap.']);
            }
        }

        return $next($request);
    }
}
