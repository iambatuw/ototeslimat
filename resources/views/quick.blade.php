<x-layouts.guest title="Hızlı onay" :bare="true">
    <x-slot:end>
        <span class="bare-bar__ask"><span class="bare-bar__q">Hesabın var mı?</span> <a href="{{ route('login') }}">Giriş yap</a></span>
    </x-slot:end>

    <div @class(['quick-stage', 'quick-stage--open' => (bool) $key, 'enter'])>
        @if (! $key)
            <header class="quick-intro">
                <h1>Kodunu al</h1>
                <p>Hesap açmana gerek yok. Sana verilen anahtarı yaz, giriş kodun birkaç saniyede buraya gelsin.</p>
            </header>

            <section class="quick-card glass" aria-label="Anahtar girişi">
                <form method="POST" action="{{ route('quick.open') }}" class="stack" data-busy novalidate>
                    @csrf
                    <div class="field">
                        <label for="key">Ürün anahtarı</label>
                        <input id="key" name="key" type="text" class="input mono quick-key-input" value="{{ old('key') }}" placeholder="{{ config('guard.key_prefix') }}-XXXXXXXX-XXXXXXXX"
                            autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus data-key-input @error('key') aria-invalid="true" aria-describedby="key-error" @enderror>
                        <p class="error" id="key-error">@error('key'){{ $message }}@enderror</p>
                    </div>
                    <button type="submit" class="btn btn--primary btn--l btn--block" data-busy-text="Kontrol ediliyor">Anahtarı aç</button>
                </form>

                <ul class="quick-guide" role="list">
                    <li>
                        <span class="quick-guide__icon" aria-hidden="true">
                            <svg viewBox="0 0 20 20"><circle cx="7" cy="13" r="3"/><path d="m9.2 10.8 7.3-7.3M14 6l2.5 2.5M12 8l1.5 1.5"/></svg>
                        </span>
                        <span><strong>Giriş bilgilerini al.</strong> Anahtarı açınca hesap adı ve şifreyi tek tıkla kopyalarsın.</span>
                    </li>
                    <li>
                        <span class="quick-guide__icon" aria-hidden="true">
                            <svg viewBox="0 0 20 20"><rect x="3" y="4.5" width="14" height="11" rx="2.5"/><path d="m4 6 6 4.5L16 6"/></svg>
                        </span>
                        <span><strong>Kodu iste.</strong> Platform kod sorduğunda düğmeye bas; sayfa 3 saniyede bir kontrol edip kodu getirir.</span>
                    </li>
                </ul>
            </section>

            <p class="quick-alt">
                Birden çok anahtarın varsa <a href="{{ route('login') }}">hesabınla giriş yap</a>, hepsi tek sayfada dursun.
            </p>
        @else
            @php
                $blocked = in_array($key->status(), ['revoked', 'expired', 'used_up'], true) ? $key->statusLabel() : null;
                $rules = array_filter([
                    $key->max_uses ? $key->usesLeft().' kod hakkı' : null,
                    $key->expires_at ? $key->expires_at->format('d.m.Y').' bitiş' : null,
                    $key->periodLabel() ? $key->periodLabel().($key->periodResetsAt() ? ' · yenileme '.$key->periodResetsAt()->format('d.m H:i') : '') : null,
                    $key->bonus_uses ? '+'.$key->bonus_uses.' ek hak' : null,
                    $key->cooldown_minutes ? $key->cooldown_minutes.' dk ara' : null,
                ]);
                $art = $account->game?->wideUrl() ?? $account->game?->coverUrl();
            @endphp

            <section class="quick-card glass" aria-label="{{ $account->title }}">
                @if ($art)
                    <div class="quick-banner" aria-hidden="true">
                        <img src="{{ $art }}" alt="" decoding="async" referrerpolicy="no-referrer">
                    </div>
                @endif

                <header class="quick-head">
                    <span class="quick-plat" data-p="{{ $account->platform }}">{{ $account->platformLabel() }}</span>
                    <h1>{{ $account->title }}</h1>
                    <p>Önce aşağıdaki bilgilerle oturum aç, platform doğrulama kodu istediğinde düğmeye bas.</p>
                </header>

                @if ($account->login_username || $account->login_password)
                    <div class="quick-creds" aria-label="Hesap giriş bilgileri">
                        @if ($account->login_username)
                            <div class="gcard__cred">
                                <span class="gcard__cred-k">Kullanıcı</span>
                                <span class="gcard__cred-v mono">{{ $account->login_username }}</span>
                                <button type="button" class="gcard__cred-copy" data-copy="{{ $account->login_username }}">Kopyala</button>
                            </div>
                        @endif
                        @if ($account->login_password)
                            <div class="gcard__cred">
                                <span class="gcard__cred-k">Şifre</span>
                                <span class="gcard__cred-v mono">{{ $account->login_password }}</span>
                                <button type="button" class="gcard__cred-copy" data-copy="{{ $account->login_password }}">Kopyala</button>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="acct spot quick-acct">
                    @include('customer.partials.account-row', [
                        'meta' => [$account->platformLabel()],
                        'blocked' => $blocked,
                        'urlFor' => fn (string $type) => route('quick.code', $type),
                    ])
                </div>

                @if ($rules)
                    <ul class="quick-rules" role="list" aria-label="Anahtar kuralları">
                        @foreach ($rules as $rule)
                            <li>{{ $rule }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($account->customer_note)
                    <p class="notice"><strong>Satıcının notu:</strong> {{ $account->customer_note }}</p>
                @endif

                <div class="quick-foot">
                    <form method="POST" action="{{ route('quick.close') }}">
                        @csrf
                        <button type="submit" class="btn btn--ghost btn--s">Başka anahtar gir</button>
                    </form>
                    <a href="{{ route('login') }}" class="btn btn--ghost btn--s">Hesabınla giriş yap</a>
                </div>
            </section>
        @endif
    </div>
</x-layouts.guest>
