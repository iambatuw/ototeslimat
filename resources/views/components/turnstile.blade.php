@if (\App\Support\Turnstile::enabled())
    <div class="field">
        <div class="cf-turnstile" data-sitekey="{{ \App\Support\Turnstile::siteKey() }}" data-theme="dark"></div>
    </div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="{{ Vite::cspNonce() }}"></script>
    @endonce
@endif
@if (\App\Support\Recaptcha::enabled())
    <input type="hidden" name="g-recaptcha-response" value="" data-recaptcha-token="{{ \App\Support\Recaptcha::siteKey() }}">
    @once
        <script src="https://www.google.com/recaptcha/api.js?render={{ \App\Support\Recaptcha::siteKey() }}" async defer nonce="{{ Vite::cspNonce() }}"></script>
    @endonce
@endif
