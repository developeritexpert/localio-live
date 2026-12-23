@if(config('services.recaptcha.site_key'))
    <p class="recaptcha-branding-text text-center text-muted mt-3 mb-0" style="font-size: 11px; line-height: 1.4;">
        This site is protected by reCAPTCHA.
        (<a href="https://policies.google.com/privacy" target="_blank" rel="noopener" style="color: #06498b; text-decoration: underline;">Privacy</a> &middot; <a href="https://policies.google.com/terms" target="_blank" rel="noopener" style="color: #06498b; text-decoration: underline;">Terms</a>)
    </p>
@endif
