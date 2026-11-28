<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Cloudflare Turnstile sunucu tarafı doğrulaması. Anahtarlar boşsa devre dışıdır. */
class Turnstile
{
    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key'))
            && filled(config('services.turnstile.secret_key'));
    }

    public static function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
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
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));

            return $response->ok() && data_get($response->json(), 'success') === true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function assertValid(Request $request, string $errorKey = 'email'): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! self::verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                $errorKey => 'Güvenlik doğrulaması başarısız. Lütfen kutucuğu onaylayıp tekrar dene.',
            ]);
        }
    }
}
