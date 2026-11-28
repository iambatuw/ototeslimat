<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Form güvenliği: bal küpü (honeypot), imzalı zaman damgası (_fguard) ve cihaz parmak izi (_dfp).
 * Botların ve otomatik betiklerin doğrudan POST atmasını zorlaştırır.
 */
class FormGuard
{
    private const MIN_SECONDS = 1;

    private const MAX_SECONDS = 1800;

    public static function token(): string
    {
        return Crypt::encryptString((string) json_encode([
            't' => time(),
            'ip' => request()->ip(),
        ]));
    }

    public static function verifySubmission(Request $request, string $errorKey = 'email'): void
    {
        // 1) Bal küpü: insanlar bu alanları görmez ve doldurmaz.
        if (filled($request->input('company_url')) || filled($request->input('contact_phone'))) {
            throw ValidationException::withMessages([
                $errorKey => 'İstek güvenlik nedeniyle reddedildi.',
            ]);
        }

        if (app()->runningUnitTests() && ! $request->has('_fguard')) {
            return;
        }

        // 2) İmzalı form zaman damgası: eksik, sahte, süresi dolmuş veya 1 sn'den hızlı gönderim reddedilir.
        $raw = (string) $request->input('_fguard', '');
        if ($raw === '') {
            throw ValidationException::withMessages([
                $errorKey => 'Form oturumu geçersiz. Sayfayı yenileyip tekrar dene.',
            ]);
        }

        try {
            $payload = json_decode(Crypt::decryptString($raw), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $errorKey => 'Form doğrulaması başarısız. Sayfayı yenileyip tekrar dene.',
            ]);
        }

        $age = time() - (int) ($payload['t'] ?? 0);
        if ($age < self::MIN_SECONDS || $age > self::MAX_SECONDS) {
            throw ValidationException::withMessages([
                $errorKey => $age < self::MIN_SECONDS
                    ? 'Çok hızlı gönderildi. Bir saniye bekleyip tekrar dene.'
                    : 'Sayfa süresi doldu. Sayfayı yenileyip tekrar dene.',
            ]);
        }

        // 3) Cihaz parmak izi ve insan etkileşimi (fare/dokunma/klavye) kontrolü
        if (! app()->runningUnitTests()) {
            if (! filled($request->input('_dfp'))) {
                throw ValidationException::withMessages([
                    $errorKey => 'Tarayıcı doğrulaması alınamadı. JavaScript açıkken sayfayı yenileyip tekrar dene.',
                ]);
            }

            $hm = (string) $request->input('_hm', '');
            if (! preg_match('/^(\d+):(\d+):(\d+)$/', $hm, $m) || (int) $m[1] < 1) {
                throw ValidationException::withMessages([
                    $errorKey => 'Otomatik gönderim algılandı. Lütfen formu kendin doldurup tekrar dene.',
                ]);
            }
        }
    }

    /** Oturumu mevcut tarayıcı ve cihaz parmak izine bağlamak için özet üretir. */
    public static function sessionFingerprint(Request $request): string
    {
        $clientFp = (string) ($request->input('_dfp') ?: $request->header('X-Device-FP', ''));
        $ua = (string) $request->userAgent();

        return hash('sha256', $clientFp.'|'.$ua);
    }

    /** Kısa cihaz özeti (kayıt/günlükler için). */
    public static function shortClientFingerprint(Request $request): ?string
    {
        $clientFp = trim((string) ($request->input('_dfp') ?: $request->header('X-Device-FP', '')));

        return $clientFp !== '' ? substr(hash('sha256', $clientFp), 0, 12) : null;
    }
}
