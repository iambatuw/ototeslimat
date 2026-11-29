@php $platforms = config('guard.platforms'); @endphp
<x-layouts.app title="Hesaplar">
    <header class="head">
        <div>
            <h1>Hesaplar</h1>
            <p>Sattığın hesaplar. Düzenlemek ya da anahtar üretmek için birine dokun.</p>
        </div>
        <a href="{{ route('admin.accounts.create') }}" class="btn btn--primary">Hesap ekle</a>
    </header>

    <div class="toolbar">
        @include('admin.partials.catalog-tabs')
        @unless ($accounts->isEmpty() && ! array_filter($filters))
            <form method="GET" class="toolbar__filters" role="search">
                <label for="q" class="visually-hidden">Ara</label>
                <input id="q" name="q" type="search" class="input" value="{{ $filters['q'] ?? '' }}" placeholder="Hesap ara">
                <label for="platform" class="visually-hidden">Platform</label>
                <select id="platform" name="platform" class="select" data-autosubmit>
                    <option value="">Tüm platformlar</option>
                    @foreach ($platforms as $key => $p)
                        <option value="{{ $key }}" @selected(($filters['platform'] ?? '') === $key)>{{ $p['label'] }}</option>
                    @endforeach
                </select>
            </form>
        @endunless
    </div>

    @if ($accounts->isEmpty() && ! array_filter($filters))
        <div class="blank">
            <div class="blank__art" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <h2>Henüz hesap yok</h2>
            <p>Sattığın hesabın kodlarının geldiği e-posta kutusunu ya da 2FA anahtarını ekle. Sonra o hesap için anahtar üretirsin.</p>
            <a href="{{ route('admin.accounts.create') }}" class="btn btn--primary">İlk hesabı ekle</a>
        </div>
    @elseif ($accounts->isEmpty())
        <div class="blank blank--s"><p>Bu aramaya uyan hesap yok.</p></div>
    @else
        <ul class="tiles stagger" role="list">
            @foreach ($accounts as $account)
                @php
                    $game = $account->game;
                    $wide = $game?->wideUrl();
                    $cover = $game?->coverUrl();
                    $hasArt = (bool) ($wide || $cover);
                    $eager = $loop->index < 6;
                @endphp
                <li>
                    <a href="{{ route('admin.accounts.edit', $account) }}" @class(['tile', 'tile--art', 'spot', 'is-dim' => ! $account->is_active])>
                        @if ($hasArt)
                            <span class="tile__art" aria-hidden="true">
                                @if ($wide)
                                    <img class="tile__img" src="{{ $wide }}" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" @if ($loop->index < 3) fetchpriority="high" @endif referrerpolicy="no-referrer">
                                @else
                                    <img class="tile__blur" src="{{ $cover }}" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" referrerpolicy="no-referrer">
                                    <img class="tile__poster" src="{{ $cover }}" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" @if ($loop->index < 3) fetchpriority="high" @endif referrerpolicy="no-referrer">
                                @endif
                                <span class="tile__badge">
                                    <span @class(['state', 'state--on' => $account->is_active])>{{ $account->is_active ? 'Kod veriyor' : 'Durduruldu' }}</span>
                                </span>
                            </span>
                        @else
                            <span class="tile__art tile__art--brand" data-p="{{ $account->platform }}" aria-hidden="true">
                                <span class="tile__brandmark" lang="en">
                                    @switch($account->platform)
                                        @case('netflix')
                                            <svg class="tile__logo tile__logo--netflix" viewBox="0 0 220 56" role="img" aria-label="Netflix">
                                                <text x="110" y="42" text-anchor="middle" fill="#E50914" font-family="'Arial Black', Impact, sans-serif" font-size="42" font-weight="900" letter-spacing="3">NETFLIX</text>
                                            </svg>
                                            @break
                                        @case('chatgpt')
                                            <svg class="tile__logo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3a4.5 4.5 0 0 1 4.2 2.9 4.5 4.5 0 0 1 2.9 6.6 4.5 4.5 0 0 1-2.6 6.7A4.5 4.5 0 0 1 12 21a4.5 4.5 0 0 1-4.2-2.9 4.5 4.5 0 0 1-2.9-6.6 4.5 4.5 0 0 1 2.6-6.7A4.5 4.5 0 0 1 12 3Z"/></svg>
                                            <span class="tile__brandname">ChatGPT</span>
                                            @break
                                        @case('prime')
                                            <span class="tile__brandname tile__brandname--lg">prime video</span>
                                            <svg class="tile__arc" viewBox="0 0 120 18" fill="none"><path d="M10 4c32 14 68 14 100 0" stroke="#00A8E1" stroke-width="3.5" stroke-linecap="round"/><path d="m103 2 9 2-4 8" stroke="#00A8E1" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @break
                                        @case('disney')
                                            <svg class="tile__arc" viewBox="0 0 120 22" fill="none"><path d="M12 18c26-16 68-16 96-2" stroke="#60A5FA" stroke-width="2.5" stroke-linecap="round"/></svg>
                                            <span class="tile__brandname tile__brandname--lg">Disney+</span>
                                            @break
                                        @default
                                            <span class="tile__brandname tile__brandname--lg">{{ $account->platformLabel() }}</span>
                                    @endswitch
                                </span>
                                <span class="tile__badge">
                                    <span @class(['state', 'state--on' => $account->is_active])>{{ $account->is_active ? 'Kod veriyor' : 'Durduruldu' }}</span>
                                </span>
                            </span>
                        @endif
                        <span class="tile__body">
                            <span class="tile__title">{{ $account->title }}</span>
                            <span class="tile__sub">{{ $account->platformLabel() }}</span>
                            <span class="chips">
                                @if ($account->hasMailbox())<span class="chip">Mail kodu</span>@endif
                                @if ($account->hasTotp())<span class="chip">2FA</span>@endif
                            </span>
                            <span class="tile__foot"><strong>{{ $account->unused_count }}</strong> satılmamış anahtar</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>
