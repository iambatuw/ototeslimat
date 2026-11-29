<?php

namespace App\Providers;

use App\Support\Activity;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (str_starts_with(config('app.url'), 'https://') || $this->app->isProduction()) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Model::shouldBeStrict(! $this->app->isProduction());
        Carbon::setLocale('tr');

        if ($proxies = config('guard.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));

        $this->rateLimits();
        $this->authLogging();
    }

    private function rateLimits(): void
    {
        // Anahtar denemesi: kullanıcı ve IP ayrı ayrı sınırlanır, kaba kuvvet işe yaramaz.
        // Giriş yapmamış ziyaretçi (hızlı onay sayfası) IP'siyle sayılır; hepsi tek kovada toplanmasın.
        $who = fn (Request $request) => $request->user() ? 'u:'.$request->user()->id : 'g:'.$request->ip();

        RateLimiter::for('redeem', function (Request $request) use ($who) {
            $limit = config('guard.limits.redeem_per_minute');

            return [
                Limit::perMinute($limit)->by($who($request)),
                Limit::perMinute($limit * 3)->by('ip:'.$request->ip()),
                Limit::perHour($limit * 6)->by('h:'.$who($request)),
            ];
        });

        RateLimiter::for('guard-code', function (Request $request) use ($who) {
            $limit = config('guard.limits.code_per_minute');
            $reply = fn () => response()->json([
                'message' => 'Çok sık istek gönderdin. Bir dakika bekleyip tekrar dene.',
            ], 429);

            return [
                Limit::perMinute($limit)->by($who($request))->response($reply),
                Limit::perMinute($limit * 2)->by('code-ip:'.$request->ip())->response($reply),
            ];
        });
    }

    private function authLogging(): void
    {
        Event::listen(Login::class, function (Login $event) {
            $req = request();
            $event->user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => $req->ip(),
            ])->saveQuietly();

            if ($req->hasSession()) {
                $req->session()->put('device_ua', hash('sha256', (string) $req->userAgent()));
                $req->session()->put('device_fp', \App\Support\FormGuard::sessionFingerprint($req));
            }

            Activity::log('auth.login', [
                'user_id' => $event->user->id,
                'meta' => array_filter(['fp' => \App\Support\FormGuard::shortClientFingerprint($req)]),
            ]);
        });

        Event::listen(Failed::class, function (Failed $event) {
            Activity::log('auth.failed', [
                'user_id' => $event->user?->id,
                'meta' => ['email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 120)],
            ]);
        });

        Event::listen(Registered::class, function (Registered $event) {
            Activity::log('auth.registered', ['user_id' => $event->user->id]);
        });
    }
}
