/**
 * KaiMail Smart Ads Controller
 * - Supports 3 shared placements across Mail / 2FA / QR:
 *   1. left_sidebar (Desktop fixed Image/GIF)
 *   2. right_sidebar (Desktop fixed Image/GIF)
 *   3. header_marquee (Desktop & Mobile scrolling ticker below header)
 * - Clean UI: no sponsor label, no close/dismiss button
 * - IntersectionObserver: counts impression after >=50% visible for >=1000ms
 */

export class KaiMailAdsController {
    constructor(options = {}) {
        this.baseUrl = (options.baseUrl || "").replace(/\/+$/, "");
        this.slots = [];
        this.adsByPlacement = {};
        this.recordedImpressions = new Set();
        this.visibleTimers = new Map();
        this.observer = null;
        this.sessionHash = this.getOrCreateSessionHash();
        this.currentMode = "mail";
    }

    init() {
        this.slots = Array.from(document.querySelectorAll("[data-ad-placement]"));
        if (this.slots.length === 0) return;

        this.setupObserver();
        this.loadAds();
    }

    getDeviceType() {
        return window.innerWidth <= 768 ? "mobile" : "desktop";
    }

    getOrCreateSessionHash() {
        const key = "kaimail_ad_sid";
        let sid = sessionStorage.getItem(key);
        if (!sid) {
            sid = "s_" + Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
            sessionStorage.setItem(key, sid);
        }
        return sid;
    }

    getTodayKey() {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
    }

    isCapped(campaignId) {
        const sessKey = `kaimail_ad_sess_${campaignId}`;
        const sessCount = parseInt(sessionStorage.getItem(sessKey) || "0", 10);
        if (sessCount >= 2) return true;

        const dayKey = `kaimail_ad_day_${this.getTodayKey()}_${campaignId}`;
        const dayCount = parseInt(localStorage.getItem(dayKey) || "0", 10);
        if (dayCount >= 5) return true;

        return false;
    }

    incrementCap(campaignId) {
        const sessKey = `kaimail_ad_sess_${campaignId}`;
        const sessCount = parseInt(sessionStorage.getItem(sessKey) || "0", 10);
        sessionStorage.setItem(sessKey, String(sessCount + 1));

        const dayKey = `kaimail_ad_day_${this.getTodayKey()}_${campaignId}`;
        const dayCount = parseInt(localStorage.getItem(dayKey) || "0", 10);
        localStorage.setItem(dayKey, String(dayCount + 1));
    }

    async loadAds() {
        try {
            const placements = [...new Set(this.slots.map(s => s.dataset.adPlacement).filter(Boolean))];
            if (placements.length === 0) return;

            const device = this.getDeviceType();
            const url = `${this.baseUrl}/api/ads.php?placements=${encodeURIComponent(placements.join(","))}&device=${encodeURIComponent(device)}`;
            const res = await fetch(url, { credentials: "same-origin" });
            if (!res.ok) return;

            const data = await res.json();
            if (!data || !data.success || !data.ads) return;

            this.adsByPlacement = data.ads;
            this.renderAllSlots();
        } catch (err) {
            // Fail silently
        }
    }

    renderAllSlots() {
        for (const slot of this.slots) {
            const placement = slot.dataset.adPlacement;
            const placementData = this.adsByPlacement[placement];
            const ad = placementData?.selected || (Array.isArray(placementData?.variants) ? placementData.variants[0] : null);
            if (!ad) {
                slot.classList.add("hidden");
                slot.innerHTML = "";
                continue;
            }
            this.renderSlot(slot, ad);
        }
        this.syncVisibility();
    }

    renderSlot(slot, ad) {
        const hasLink = Boolean(ad.has_link && ad.go_url);
        const goUrl = hasLink ? this.escapeHtml(`${ad.go_url}&s=${encodeURIComponent(this.sessionHash)}`) : "";

        slot.dataset.campaignId = String(ad.id);

        if (ad.placement === "header_marquee") {
            const itemHtml = this.formatMarqueeHtml(ad.title || "", hasLink ? goUrl : "");

            slot.innerHTML = `
                <div class="kaimail-marquee-bar">
                    <div class="kaimail-marquee-viewport">
                        <div class="kaimail-marquee-track">
                            <span class="kaimail-marquee-item">${itemHtml}</span>
                            <span class="kaimail-marquee-sep" aria-hidden="true">•</span>
                            <span class="kaimail-marquee-item" aria-hidden="true">${itemHtml}</span>
                        </div>
                    </div>
                </div>
            `;

            slot.querySelectorAll(".kaimail-marquee-inline-link").forEach((link) => {
                link.addEventListener("click", () => {
                    this.sendEvent(ad.id, "click", "header_marquee");
                });
            });
        } else {
            if (!ad.image_url) {
                slot.classList.add("hidden");
                slot.innerHTML = "";
                return;
            }
            const layoutClass = ad.placement === "bottom_banner" ? "is-horizontal" : "is-sidebar";
            slot.innerHTML = `
                <div class="kaimail-ad-box kaimail-ad-image-only ${layoutClass}">
                    <a href="${goUrl}" target="_blank" rel="noopener sponsored noreferrer" class="kaimail-ad-image-link">
                        <img src="${this.escapeHtml(ad.image_url)}" alt="${this.escapeHtml(ad.title || "Banner")}" loading="lazy">
                    </a>
                </div>
            `;
        }

        if (this.observer) {
            this.observer.observe(slot);
        }
    }

    setMode(mode) {
        this.currentMode = mode || "mail";
        this.syncVisibility();
    }

    syncVisibility() {
        const isDocs = this.currentMode === "docs";
        for (const slot of this.slots) {
            const hasContent = Boolean(slot.innerHTML.trim());
            slot.classList.toggle("hidden", isDocs || !hasContent);
        }
    }

    setupObserver() {
        if (typeof IntersectionObserver === "undefined") return;

        this.observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                const slot = entry.target;
                const campaignId = parseInt(slot.dataset.campaignId || "0", 10);
                const placement = slot.dataset.adPlacement || "";
                if (!campaignId || slot.classList.contains("hidden")) continue;

                const key = `${campaignId}:${placement}`;
                if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                    if (!this.recordedImpressions.has(key) && !this.visibleTimers.has(key)) {
                        const timer = setTimeout(() => {
                            this.visibleTimers.delete(key);
                            if (slot.classList.contains("hidden")) return;
                            if (!this.isCapped(campaignId)) {
                                this.recordedImpressions.add(key);
                                this.incrementCap(campaignId);
                                this.sendEvent(campaignId, "impression", placement);
                            }
                        }, 1000);
                        this.visibleTimers.set(key, timer);
                    }
                } else if (this.visibleTimers.has(key)) {
                    clearTimeout(this.visibleTimers.get(key));
                    this.visibleTimers.delete(key);
                }
            }
        }, { threshold: [0.5] });
    }

    sendEvent(campaignId, eventType, placement) {
        try {
            const payload = JSON.stringify({
                campaign_id: campaignId,
                event_type: eventType,
                placement,
                session_hash: this.sessionHash,
            });
            fetch(`${this.baseUrl}/api/ads.php`, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: payload,
                keepalive: true,
                credentials: "same-origin",
            }).catch(() => {});
        } catch (err) {
            // Ignore telemetry errors
        }
    }

    formatMarqueeHtml(rawText, fallbackGoUrl) {
        let html = this.escapeHtml(rawText);

        // Support **bold** syntax
        html = html.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>");

        // Auto-link URLs and domains like Dealhoi.tech, Kotp.tech, kaishop.id.vn
        const domainPattern = /(https?:\/\/[^\s<]+)|(\b[a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)*\.(?:tech|vn|com|net|org|io|app|dev|shop|store|xyz|info)\b(?:\/[^\s<]*)?)/gi;
        let hasInlineLinks = false;

        html = html.replace(domainPattern, (match, fullUrl, bareDomain) => {
            hasInlineLinks = true;
            const href = fullUrl ? fullUrl : `https://${bareDomain}`;
            const label = fullUrl ? fullUrl.replace(/^https?:\/\//i, "") : bareDomain;
            return `<a href="${href}" target="_blank" rel="noopener sponsored noreferrer" class="kaimail-marquee-inline-link"><strong>${label.toUpperCase()}</strong><span aria-hidden="true"> →</span></a>`;
        });

        if (!hasInlineLinks && fallbackGoUrl) {
            return `<a href="${fallbackGoUrl}" target="_blank" rel="noopener sponsored noreferrer" class="kaimail-marquee-link">${html}</a>`;
        }

        return `<span class="kaimail-marquee-text">${html}</span>`;
    }

    escapeHtml(str) {
        const div = document.createElement("div");
        div.textContent = String(str ?? "");
        return div.innerHTML;
    }
}
