@php
    $recaptchaSiteKey = config('services.recaptcha.site_key');
    // Determine whether current page should load reCAPTCHA immediately (contact or auth pages)
    $isContactPage = request()->is('*contact*') || request()->routeIs('*contact*');
    $isAuthPage = request()->is('*login*') || request()->routeIs('*login*') 
               || request()->is('*register*') || request()->routeIs('*register*')
               || request()->is('*vendor-register*');
    $shouldLoadImmediately = $isContactPage || $isAuthPage;
@endphp

@if(!empty($recaptchaSiteKey))
@once
<style id="recaptcha-v3-visibility-styles">
    /* Google inserts the badge outside the dialog, sometimes after it closes. */
    .grecaptcha-badge { visibility: hidden !important; }
    body.recaptcha-badge-visible .grecaptcha-badge {
        visibility: visible !important;
        z-index: 2147483647 !important;
    }
</style>
<script>
(function() {
    const siteKey = @js($recaptchaSiteKey);
    let loading;

    window.loadRecaptchaScript = function(callback) {
        if (typeof window.grecaptcha?.ready === 'function') {
            if (callback) callback();
            return;
        }

        if (!loading) {
            loading = new Promise(resolve => {
                const script = document.createElement('script');
                script.id = 'google-recaptcha-script';
                script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey);
                script.async = true;
                script.onload = () => resolve();
                script.onerror = () => {
                    script.remove();
                    loading = null;
                    resolve();
                };
                document.head.appendChild(script);
            });
        }
        if (callback) loading.then(callback);
    };

    const modal = document.getElementById('login-modal');
    function syncBadge() {
        const visible = modal && !modal.hidden && !modal.classList.contains('hidden')
            && getComputedStyle(modal).display !== 'none' && getComputedStyle(modal).visibility === 'visible';
        document.body.classList.toggle('recaptcha-badge-visible', Boolean(visible));
        if (visible) window.loadRecaptchaScript();
    }

    if (modal) {
        new MutationObserver(syncBadge).observe(modal, {
            attributeFilter: ['style', 'class', 'hidden', 'aria-hidden']
        });
    }
    syncBadge();
    if (@js($shouldLoadImmediately) || document.getElementById('register-profile-modal')) {
        window.loadRecaptchaScript();
    }

    /**
     * Executes reCAPTCHA v3 with the specified action and injects the token into the form.
     */
    window.executeRecaptchaForForm = function(form, actionName, onComplete) {
        const callback = typeof onComplete === 'function' ? onComplete : function() {};

        const execute = function() {
            if (!window.grecaptcha || typeof window.grecaptcha.ready !== 'function') {
                console.warn('[reCAPTCHA] grecaptcha is not available or blocked.');
                callback(null);
                return;
            }

            let executed = false;
            const timeoutId = setTimeout(function() {
                if (!executed) {
                    executed = true;
                    console.warn('[reCAPTCHA] execution timed out.');
                    callback(null);
                }
            }, 3000);

            try {
                grecaptcha.ready(function() {
                    grecaptcha.execute(siteKey, { action: actionName || 'submit' })
                        .then(function(token) {
                            if (executed) return;
                            executed = true;
                            clearTimeout(timeoutId);

                            if (form) {
                                let tokenInput = form.querySelector('input[name="g-recaptcha-response"]');
                                if (!tokenInput) {
                                    tokenInput = document.createElement('input');
                                    tokenInput.type = 'hidden';
                                    tokenInput.name = 'g-recaptcha-response';
                                    form.appendChild(tokenInput);
                                }
                                tokenInput.value = token;
                            }
                            callback(token);
                        })
                        .catch(function(err) {
                            if (executed) return;
                            executed = true;
                            clearTimeout(timeoutId);
                            console.error('[reCAPTCHA] execution error:', err);
                            callback(null);
                        });
                });
            } catch (e) {
                if (!executed) {
                    executed = true;
                    clearTimeout(timeoutId);
                    console.error('[reCAPTCHA] unexpected error:', e);
                    callback(null);
                }
            }
        };

        if (!window.grecaptcha) {
            window.loadRecaptchaScript(execute);
        } else {
            execute();
        }
    };

    /**
     * Detect matching protected form action: 'login', 'register', or 'contact'.
     */
    function getRecaptchaActionForForm(form) {
        if (!form || !(form instanceof HTMLFormElement)) return null;

        const actionAttr = (form.getAttribute('action') || '').toLowerCase();
        const formId = (form.id || '').toLowerCase();
        const classList = form.className || '';

        // Login forms
        if (classList.includes('login_form') || actionAttr.includes('loginprocc') || formId.includes('login')) {
            return 'login';
        }

        // Register forms
        if (
            classList.includes('register_form') ||
            actionAttr.includes('register-process') ||
            actionAttr.includes('sign-in/details') ||
            actionAttr.includes('vendor-register') ||
            formId.includes('register')
        ) {
            return 'register';
        }

        // Contact forms
        if (
            classList.includes('conatct_from') ||
            classList.includes('contact_form') ||
            actionAttr.includes('query-form-submit') ||
            actionAttr.includes('contact-form-submit') ||
            formId.includes('contact')
        ) {
            return 'contact';
        }

        return null;
    }

    /**
     * Intercept standard form submit events cleanly.
     */
    document.addEventListener('submit', function(e) {
        if (e.defaultPrevented) return;

        const form = e.target;
        if (!form || !(form instanceof HTMLFormElement)) return;

        const actionName = getRecaptchaActionForForm(form);
        if (!actionName) return;

        if (form.dataset.recaptchaSubmitting === 'true') {
            return;
        }

        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
        }

        window.executeRecaptchaForForm(form, actionName, function(token) {
            form.dataset.recaptchaSubmitting = 'true';
            if (submitBtn) {
                submitBtn.disabled = false;
            }
            form.submit();
        });
    }, false);
})();
</script>
@endonce
@endif
