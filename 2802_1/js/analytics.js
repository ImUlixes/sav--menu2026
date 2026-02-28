// js/analytics.js
import { TRACK_API } from './config.js';

// --- GESTIONE COOKIE BANNER E CONSENSO ---
export function handleCookieConsent() {
    const banner = document.getElementById('cookie-banner');
    const btnAccept = document.getElementById('btn-accept-cookies');
    const btnReject = document.getElementById('btn-reject-cookies');

    if (!banner || !btnAccept || !btnReject) return;

    if (!localStorage.getItem('cookie_consent')) {
        banner.style.display = 'flex';
        // Piccola animazione di entrata
        setTimeout(() => {
            banner.style.transform = 'translateY(0)';
            banner.style.opacity = '1';
        }, 100);
    } else if (localStorage.getItem('cookie_consent') === 'accepted') {
        loadAnalytics();
    }

    btnAccept.addEventListener('click', () => {
        localStorage.setItem('cookie_consent', 'accepted');
        hideBanner(banner);
        loadAnalytics();
    });

    btnReject.addEventListener('click', () => {
        localStorage.setItem('cookie_consent', 'rejected');
        hideBanner(banner);
    });
}

function hideBanner(banner) {
    banner.style.transform = 'translateY(100%)';
    banner.style.opacity = '0';
    setTimeout(() => {
        banner.style.display = 'none';
    }, 500); // Wait for transition
}

function loadAnalytics() {
    // 1. Google Analytics (GA4)
    const gaScript = document.createElement('script');
    gaScript.src = 'https://www.googletagmanager.com/gtag/js?id=G-KQ964N8RD3';
    gaScript.async = true;
    document.head.appendChild(gaScript);

    gaScript.onload = () => {
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        window.gtag = gtag; // Mettilo nel window object per accedervi da fuori
        gtag('js', new Date());
        gtag('config', 'G-KQ964N8RD3');
    };

    // 2. Microsoft Clarity
    (function (c, l, a, r, i, t, y) {
        c[a] = c[a] || function () { (c[a].q = c[a].q || []).push(arguments) };
        t = l.createElement(r); t.async = 1; t.src = "https://www.clarity.ms/tag/" + i;
        y = l.getElementsByTagName(r)[0]; y.parentNode.insertBefore(t, y);
    })(window, document, "clarity", "script", "qbd8j18nko");
}

// --- TRACKING CLICK (Granulare API) ---
export function trackClick(id, isSoldOut = false, isPairingClick = false) {
    if (!id) return;

    fetch(TRACK_API, {
        method: 'POST',
        body: JSON.stringify({
            action: 'track_view',
            id: id,
            is_soldout: isSoldOut ? 1 : 0,
            is_pairing_click: isPairingClick ? 1 : 0
        })
    }).catch(e => console.error("Tracking Error:", e));

    if (typeof window.gtag === 'function') {
        window.gtag('event', 'view_item', {
            'item_id': id
        });
    }
}
