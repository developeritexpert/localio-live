(() => {
if (window.localioTrackerScheduled) return;
window.localioTrackerScheduled = true;

class UserTracker {
    constructor() {
        this.userId = window.userId || null;
        this.userTrackToken = window.userTrackToken || null;
        this.sessionId = this.getSessionId();
        this.startTime = Date.now();
        this.currentPage = {
            productId: null,
            categoryId: null,
            businessId: null
        };
        this.hasTrackedView = false;
        this.init();
    }

    getSessionId() {
        let sessionId = localStorage.getItem('session_id');
        if (!sessionId) {
            sessionId = 'sess_' + Math.random().toString(36).substr(2, 9) + Date.now();
            localStorage.setItem('session_id', sessionId);
        }
        return sessionId;
    }

    init() {
        // Set current page context
        this.currentPage = {
            productId: this.getProductId(),
            categoryId: this.getCategoryId(),
            businessId: this.getBusinessId()
        };

        // Only track if we're on a relevant page
        if (this.isRelevantPage()) {
            this.trackPageView();
            this.trackTimeSpent();
        }
        
        // Always track clicks regardless of page
        this.trackClicks();
    }

    isRelevantPage() {
        // Only track pages with specific content (product, category, or business pages)
        return this.currentPage.productId || this.currentPage.categoryId || this.currentPage.businessId;
    }

    trackPageView() {
        if (this.hasTrackedView) return; // Prevent duplicate view tracking

        const viewData = {
            type: 'view',
            product_id: this.currentPage.productId,
            category_id: this.currentPage.categoryId,
            business_id: this.currentPage.businessId,
            metadata: {
                url: window.location.href,
                referrer: document.referrer,
                page_type: this.getPageType()
            }
        };

        this.hasTrackedView = true;
        this.sendActivity(viewData);
    }

    // Mirror InterestTracker's Redis signature. Preserve numeric vs string IDs.
    // No URL, click text, authentication token or other metadata is stored.
    recentEvents(now) {
        try {
            const entries = JSON.parse(localStorage.getItem('localio:activity:v1') || '[]');
            return entries.filter(entry => Number.isFinite(entry.at)
                && now >= entry.at && now - entry.at < 300000);
        } catch {
            return [];
        }
    }

    trackClicks() {
        let lastClick = null;
        document.addEventListener('click', (e) => {
            const target = e.target.closest('[data-track]');
            if (target) {
                // Collapse rapid repeats on the same control, not clicks on different controls.
                const now = Date.now();
                if (lastClick && lastClick.target === target && lastClick.data === target.dataset.track
                    && now - lastClick.time < 500) return;
                lastClick = { target, data: target.dataset.track, time: now };
                let trackData = {};
                try {
                    trackData = JSON.parse(target.dataset.track);
                } catch (err) {
                    return;
                }
                this.sendActivity({
                    type: 'click',
                    ...trackData,
                    metadata: {
                        element: target.tagName,
                        text: target.textContent?.trim().substring(0, 100),
                        page_context: this.getPageType()
                    }
                });
            }
        });
    }

    trackTimeSpent() {
        let isActive = true;
        let timeSpent = 0;
        
        // Track user activity to determine if they're actually engaging
        const resetActivity = () => { isActive = true; };
        document.addEventListener('mousemove', resetActivity);
        document.addEventListener('scroll', resetActivity);
        document.addEventListener('keypress', resetActivity);
        document.addEventListener('click', resetActivity);

        // Check activity every 5 seconds while tab is visible
        const interval = setInterval(() => {
            if (!document.hidden && isActive) {
                timeSpent += 5;
                isActive = false; // Reset for next interval
            }
        }, 5000);

        // Send time spent when user leaves (only if they spent meaningful time)
        window.addEventListener('beforeunload', () => {
            clearInterval(interval);
            const totalTime = Math.floor((Date.now() - this.startTime) / 1000);
            
            // Only send if user spent more than 10 seconds on the page
            if (totalTime >= 10) {
                this.sendActivity({
                    type: 'engagement', // Changed from 'time_spent' to 'engagement'
                    product_id: this.currentPage.productId,
                    category_id: this.currentPage.categoryId,
                    business_id: this.currentPage.businessId,
                    duration: totalTime,
                    metadata: { 
                        active_time: timeSpent,
                        engagement_ratio: timeSpent / totalTime
                    }
                }, true); // true for synchronous send
            }
        });

        // Also track when user switches tabs/windows
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                isActive = false;
            }
        });
    }

    sendActivity(data, synchronous = false) {
        const payload = {
            user_id: this.userId,
            user_track_token: this.userTrackToken,
            session_id: this.sessionId,
            activity: data
        };
        const csrfTokenEl = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfTokenEl ? csrfTokenEl.content : '';
        if (synchronous) {
            // For beforeunload events, use sendBeacon for reliability
            if (navigator.sendBeacon) {
                navigator.sendBeacon('/api/track-activity',
                    new Blob([JSON.stringify(payload)], {type: 'application/json'})
                );
            }
            return Promise.resolve(false);
        }

        // Only suppress acknowledged views/clicks. An unload beacon has no acknowledgement.
        const key = JSON.stringify([this.userId, this.sessionId, data.type,
            data.product_id ?? null, data.category_id ?? null, data.business_id ?? null]);
        const sentAt = Date.now();
        const dedupe = data.type === 'view' || data.type === 'click';
        if (dedupe && this.recentEvents(sentAt).some(entry => entry.key === key)) {
            return Promise.resolve(false);
        }

        return fetch('/api/track-activity', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(payload)
        })
        .then((res) => res.ok ? res.json() : null)
        .then(json => {
            if (!dedupe || json?.status !== 'success' || json.recorded !== true) return false;
            // Start at dispatch, never at acknowledgement or a Redis duplicate hit.
            // Read again to include events accepted in other tabs while fetch was pending.
            const entries = this.recentEvents(Date.now());
            entries.push({ key, at: sentAt });
            try {
                localStorage.setItem('localio:activity:v1', JSON.stringify(entries.slice(-32)));
            } catch {
                // Storage unavailable: leave duplicate prevention to Redis.
            }
            return true;
        })
        .catch(() => false);
    }

    getPageType() {
        if (this.currentPage.productId) return 'product';
        if (this.currentPage.categoryId) return 'category';
        if (this.currentPage.businessId) return 'business';
        return 'general';
    }

    getProductId() {
        return document.querySelector('[data-product-id]')?.dataset.productId || null;
    }

    getCategoryId() {
        // Ignore shared navigation/mega-menu items and FAQ filter tabs ("all", non-numeric slugs).
        const el = Array.from(document.querySelectorAll('[data-category-id]')).find((node) => {
            if (node.closest('.sidebar-menu-list, .category-sidebar-panel, .parent-category-item, .faq-cat-tab, header, nav')) {
                return false;
            }
            const val = node.dataset.categoryId?.trim();
            return Boolean(val) && /^\d+$/.test(val);
        });
        return el ? el.dataset.categoryId.trim() : null;
    }

    getBusinessId() {
        return document.querySelector('[data-business-id]')?.dataset.businessId || null;
    }
}

// Initialize tracker after critical load window so /api/track-activity never blocks LCP
function scheduleTracker() {
    const startTracker = () => new UserTracker();
    if ('requestIdleCallback' in window) {
        requestIdleCallback(startTracker, { timeout: 2000 });
    } else {
        setTimeout(startTracker, 1500);
    }
}

// A speculative prerender may be discarded without ever becoming a visit.
if (document.prerendering) document.addEventListener('prerenderingchange', scheduleTracker, { once: true });
else if (document.readyState === 'complete') scheduleTracker();
else window.addEventListener('load', scheduleTracker, { once: true });
})();
