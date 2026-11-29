<?php

namespace App\Http\Middleware;

use App\Support\FormGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** API / AJAX uç noktalarında tarayıcı kökeni ve cihaz parmak izi doğrulaması yapar. */
class VerifyApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests()) {
            return $next($request);
        }

        // Tarayıcı Sec-Fetch-Site başlığı gönderiyorsa yalnızca same-origin kabul edilir.
        $fetchSite = strtolower((string) $request->header('Sec-Fetch-Site', ''));
        if ($fetchSite !== '' && $fetchSite !== 'same-origin') {
            abort(403, 'Geçersiz istek kaynağı.');
        }

        if (trim((string) $request->userAgent()) === '') {
            abort(403, 'Geçersiz istemci.');
        }

        // Oturumda tarayıcı/cihaz bağlıysa farklı tarayıcıdan veya sahte parmak iziyle gelen istekleri reddet.
        if ($request->expectsJson() && $request->hasSession()) {
            $boundUa = $request->session()->get('device_ua');
            $currentUa = hash('sha256', (string) $request->userAgent());

            if ($boundUa !== null && ! hash_equals($boundUa, $currentUa)) {
                abort(403, 'Cihaz doğrulaması uyuşmuyor. Sayfayı yenileyip tekrar giriş yap.');
            }

            $incomingFp = trim((string) $request->header('X-Device-FP', ''));
            if ($incomingFp !== '' && ($boundFp = $request->session()->get('device_fp'))) {
                if (! hash_equals($boundFp, FormGuard::sessionFingerprint($request))) {
                    abort(403, 'Cihaz doğrulaması uyuşmuyor. Sayfayı yenileyip tekrar giriş yap.');
                }
            }
        }

        return $next($request);
    }
}
