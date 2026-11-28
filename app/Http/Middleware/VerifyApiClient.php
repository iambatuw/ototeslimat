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

        // Oturumda cihaz parmak izi bağlıysa AJAX isteklerinde de aynı parmak izi aranır.
        if ($request->expectsJson() && $request->hasSession() && ($bound = $request->session()->get('device_fp'))) {
            $incoming = FormGuard::sessionFingerprint($request);
            if (! hash_equals($bound, $incoming)) {
                abort(403, 'Cihaz doğrulaması uyuşmuyor. Sayfayı yenileyip tekrar giriş yap.');
            }
        }

        return $next($request);
    }
}
