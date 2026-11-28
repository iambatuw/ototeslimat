@if (\App\Support\Recaptcha::enabled())
    <div class="field">
        <div class="captcha-box">
            <div class="g-recaptcha" data-sitekey="{{ \App\Support\Recaptcha::siteKey() }}" data-theme="dark"></div>
        </div>
    </div>
    @once
        <script src="https://www.google.com/recaptcha/enterprise.js?hl=tr" async defer nonce="{{ Vite::cspNonce() }}"></script>
    @endonce
@endif
@if (\App\Support\Turnstile::enabled())
    <div class="cf-turnstile" data-sitekey="{{ \App\Support\Turnstile::siteKey() }}" data-theme="dark" data-appearance="interaction-only"></div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ Vite::cspNonce() }}"></script>
    @endonce
@endif
