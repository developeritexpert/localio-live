<script>
    (function () {
        if (window.localioCsrfActive) return;
        window.localioCsrfActive = true;

        const interval = 10 * 60 * 1000;
        let lastAttempt = Date.now();
        let pending = null;
        let timer;

        function refreshCsrfToken() {
            if (pending) return pending;
            clearTimeout(timer);
            lastAttempt = Date.now();
            pending = fetch('/refresh-csrf', {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function(response) {
                if (response.ok) {
                    return response.json();
                }
                throw new Error('Failed to refresh CSRF token');
            })
            .then(function(data) {
                if (data && data.token) {
                    // Update meta tag
                    var metaToken = document.querySelector('meta[name="csrf-token"]');
                    if (metaToken) {
                        metaToken.setAttribute('content', data.token);
                    }
                    // Livewire reads the meta tag first, then its script configuration.
                    document.querySelectorAll('script[data-csrf]').forEach(function(script) {
                        script.setAttribute('data-csrf', data.token);
                    });
                    if (window.livewireScriptConfig) window.livewireScriptConfig.csrf = data.token;
                    // Update any form inputs
                    document.querySelectorAll('input[name="_token"]').forEach(function(input) {
                        input.value = data.token;
                    });
                    if (window.Laravel) {
                        window.Laravel.csrfToken = data.token;
                    }
                    return data.token;
                }
            })
            .catch(function(err) {
                console.warn('CSRF refresh warning:', err);
            })
            .finally(() => {
                pending = null;
                scheduleRefresh();
            });
            return pending;
        }

        // Keep only one timer per document. A hidden tab catches up once on return.
        function scheduleRefresh() {
            clearTimeout(timer);
            if (document.hidden || pending) return;
            const remaining = interval - (Date.now() - lastAttempt);
            if (remaining <= 0) refreshCsrfToken();
            else timer = setTimeout(scheduleRefresh, remaining);
        }
        scheduleRefresh();
        document.addEventListener('visibilitychange', scheduleRefresh);

        let handlerRegistered = false;
        function setupLivewireExpiredHandler() {
            if (handlerRegistered) return;
            if (window.Livewire) {
                if (typeof window.Livewire.onPageExpired === 'function') {
                    handlerRegistered = true;
                    window.Livewire.onPageExpired(function (response, message) {
                        if (response && typeof response.preventDefault === 'function') {
                            response.preventDefault();
                        }
                        refreshCsrfToken().then(function (newToken) {
                            if (!newToken) {
                                window.location.reload();
                            }
                        }).catch(function () {
                            window.location.reload();
                        });
                        return false;
                    });
                }
            }
        }

        document.addEventListener('livewire:init', setupLivewireExpiredHandler);
        if (document.readyState === 'complete' || document.readyState === 'interactive') {
            setupLivewireExpiredHandler();
        } else {
            document.addEventListener('DOMContentLoaded', setupLivewireExpiredHandler);
        }
    })();
</script>
