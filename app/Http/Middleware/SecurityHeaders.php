<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);
        $nonce = Vite::cspNonce();

        // Geliştirmede Vite sunucusuna izin verilir; canlıda yalnızca kendi alan adı.
        $dev = app()->environment('local') ? ' http://localhost:* ws://localhost:* http://127.0.0.1:* ws://127.0.0.1:*' : '';
        $turnstile = \App\Support\Turnstile::enabled() ? ' https://challenges.cloudflare.com' : '';
        $recaptchaScripts = \App\Support\Recaptcha::enabled() ? ' https://www.google.com https://www.gstatic.com' : '';
        $recaptchaFrames = \App\Support\Recaptcha::enabled() ? ' https://www.google.com' : '';

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}{$turnstile}{$recaptchaScripts}",
            "style-src 'self' 'nonce-{$nonce}'{$dev}",
            "img-src 'self' data: https:", // oyun kapakları başka bir siteden (https) gelebilir
            "font-src 'self' data:{$dev}",
            "connect-src 'self'{$dev}{$turnstile}{$recaptchaScripts}",
            "frame-src 'self'{$turnstile}{$recaptchaFrames}",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ]));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Hassas sayfalar tarayıcı önbelleğine yazılmaz (DevTools'da önizleme/önbellek saklanmaz).
        if ($request->user() || $request->is('login', 'register', 'forgot-password', 'reset-password*', 'kodlarim', 'hesabim', 'yonetim*', 'kod/*', 'anahtar', 'paket/*', 'hak-iste/*', 'onay*')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
