<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Google reCAPTCHA v3 görünmez bot koruması. Anahtarlar boşsa devre dışıdır. */
class Recaptcha
{
    public static function enabled(): bool
    {
        return filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));
    }

    public static function siteKey(): ?string
    {
        return config('services.recaptcha.site_key');
    }

    public static function verify(?string $token, ?string $ip = null): bool
    {
        if (! self::enabled()) {
            return true;
        }

        if (! filled($token)) {
            return false;
        }

        try {
            $response = Http::timeout(5)
                ->asForm()
                ->post('https://www.google.com/recaptcha/api/siteverify', array_filter([
                    'secret' => config('services.recaptcha.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));

            if (! $response->ok()) {
                return false;
            }

            $data = $response->json();

            return ($data['success'] ?? false) === true
                && ((float) ($data['score'] ?? 1.0)) >= (float) config('services.recaptcha.min_score', 0.5);
        } catch (Throwable) {
            return false;
        }
    }

    public static function assertValid(Request $request, string $errorKey = 'email'): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! self::verify($request->input('g-recaptcha-response'), $request->ip())) {
            throw ValidationException::withMessages([
                $errorKey => 'Görünmez güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar dene.',
            ]);
        }
    }
}
