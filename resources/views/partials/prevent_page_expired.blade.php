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
            pending = fetch(@json(request()->attributes->has('localio.edge') && request()->attributes->get('localio.edge') !== 'disclosure' ? '/'.app()->getLocale().'/refresh-csrf' : '/refresh-csrf'), {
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

        @if(request()->attributes->has('localio.edge'))
        // No session on a shared document. Hold the first Livewire input or
        // login submit until the existing private endpoint issues a token.
        const needsToken = () => !document.querySelector('meta[name="csrf-token"]').content;
        @if(request()->attributes->get('localio.edge') !== 'disclosure')
        // Livewire 3 builds its body before its synchronous request hook. Wait only
        // for known same-origin interactive POSTs, never analytics or third parties.
        window.localioEdgeToken = async () => {
            const token = needsToken() ? await refreshCsrfToken() : document.querySelector('meta[name="csrf-token"]').content;
            if (!token) {
                location.replace(location.pathname + '?private=1');
                throw new Error('Session initialization failed');
            }
            return token;
        };
        const send = window.fetch.bind(window);
        window.fetch = function(resource, options) {
            if (options?.method !== 'POST' || typeof resource !== 'string') return send(resource, options);
            const url = new URL(resource, location.href);
            if (url.origin !== location.origin) return send(resource, options);
            const livewire = url.pathname === '/livewire/update' && new Headers(options.headers).has('X-Livewire');
            if (!livewire && !['/business-discussion/vote','/review/report'].includes(url.pathname)
                && !/^\/[a-z]{2}-[a-z]{2}\/(add|remove)-[a-z]+-comparison(\/\d+)?$/.test(url.pathname)) {
                return send(resource, options);
            }
            return window.localioEdgeToken().then(token => {
                const headers = new Headers(options.headers);
                headers.set('X-CSRF-TOKEN', token);
                let body = options.body;
                if (livewire) body = JSON.stringify({...JSON.parse(body), _token:token});
                return send(resource, {...options, headers, body});
            });
        };
        @endif
        const waiting = new WeakSet();
        function resume(target, action) {
            if (waiting.has(target)) return;
            waiting.add(target);
            refreshCsrfToken().then(token => {
                waiting.delete(target);
                if (!target.isConnected) return;
                if (token) action();
                else location.replace(location.pathname + '?private=1');
            });
        }
        document.addEventListener('input', event => {
            const input = event.target;
            if (!needsToken() || !input.matches('.search-box input[name="query"]')) return;
            event.stopImmediatePropagation();
            resume(input, () => input.dispatchEvent(new Event('input', { bubbles: true })));
        }, true);
        document.addEventListener('submit', event => {
            const form = event.target;
            if (!needsToken() || form.method !== 'post') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            resume(form, () => form.requestSubmit(event.submitter || undefined));
        }, true);
        @endif

        // Keep only one timer per document. A hidden tab catches up once on return.
        function scheduleRefresh() {
            clearTimeout(timer);
            @if(request()->attributes->has('localio.edge'))
            if (needsToken()) return;
            @endif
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
