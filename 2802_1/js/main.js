// js/main.js
import { loadMenu } from './api.js';
import { handleCookieConsent, trackClick } from './analytics.js';
import { setLanguage, currentLang } from './translations.js';
import { uiState } from './ui.js';

// --- ESPOSIZIONE GLOBALE (Interoperabilità Vanilla JS on-click) ---
// Poiché stiamo usando JS Modules (type="module"), le funzioni non
// sono globali per default. Dobbiamo esporre le funzioni che vengono 
// chiamate direttamente dagli onClick dell'HTML (ad es. trackClick)
window.trackClick = trackClick;

window.setLanguage = function (lang) {
    setLanguage(lang, uiState);
}

// Configurazione Recensioni esportata per bottoni global
import { REVIEW_URLS } from './config.js';
window.rate = function (platform, rating) {
    if (rating >= 4) {
        window.open(REVIEW_URLS[platform], '_blank');
    } else {
        const modal = document.getElementById('feedbackModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }
};

// --- ESECUZIONE AL CARICAMENTO DELLA PAGINA ---
document.addEventListener('DOMContentLoaded', function () {

    // Gestione Scroll Iniziale
    if (history.scrollRestoration) {
        history.scrollRestoration = 'manual';
    }
    window.scrollTo(0, 0);

    // Carica Consensi & Analytics
    handleCookieConsent();

    // Inizializza Menu Dati
    loadMenu();

    // ----------------------------------------------------
    // LOGICA UI (VANILLA JS ACCORDIONS / SCROLL EVENT)
    // ----------------------------------------------------
    setTimeout(() => {
        const hero = document.getElementById('hero');
        if (hero) hero.style.opacity = '1';
    }, 100);

    // Accordion Allergens Logic
    const ab = document.getElementById('allergen-btn');
    const ac = document.getElementById('allergen-content');
    const ai = document.getElementById('allergen-icon');

    if (ab && ac && ai) {
        ab.addEventListener('click', () => {
            ac.classList.toggle('hidden');
            if (ac.classList.contains('hidden')) {
                ai.style.transform = 'rotate(0deg)';
                ab.style.color = '#fff';
            } else {
                ai.style.transform = 'rotate(180deg)';
                ab.style.color = '#cda45e';
            }
        });
    }

    // Info & Termini di Servizio Accordion Logic
    const infoBtn = document.querySelector('#flush-headingOne button');
    const infoContent = document.getElementById('flush-collapseOne');
    if (infoBtn && infoContent) {
        infoBtn.addEventListener('click', () => {
            const icon = infoBtn.querySelector('.bi-chevron-down');
            if (infoContent.classList.contains('grid-rows-[0fr]')) {
                // APRI
                infoContent.classList.remove('grid-rows-[0fr]');
                infoContent.classList.add('grid-rows-[1fr]');
                icon.style.transform = 'rotate(180deg)';
                infoBtn.style.color = '#cda45e';
            } else {
                // CHIUDI
                infoContent.classList.remove('grid-rows-[1fr]');
                infoContent.classList.add('grid-rows-[0fr]');
                icon.style.transform = 'rotate(0deg)';
                infoBtn.style.color = '#888';
            }
        });
    }

    // Navbar Scroll Effect
    const header = document.getElementById('header');
    if (header) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                header.classList.add('nav-scrolled');
                header.classList.remove('py-4');
                header.classList.add('py-2');
            } else {
                header.classList.remove('nav-scrolled');
                header.classList.add('py-4');
                header.classList.remove('py-2');
            }
        });
    }

    // HERO IMAGE CAROUSEL DINAMICO
    const heroSection = document.getElementById('hero');

    if (heroSection) {
        fetch('hero.json?v=' + new Date().getTime())
            .then(res => res.json())
            .then(data => {
                const isMobile = window.innerWidth <= 768;
                // Seleziona il pool corretto. Se mobile è vuoto, usa desktop come fallback.
                let pool = (isMobile && data.mobile && data.mobile.length > 0) ? data.mobile : data.desktop;

                // Fallback d'emergenza se anche desktop è vuoto (admin ha eliminato tutto)
                if (!pool || pool.length === 0) {
                    pool = ['assets/img/menu/specials/gagliarda.webp', 'assets/img/menu/crepes-salate/peperoni.webp'];
                }

                const randomIndex = Math.floor(Math.random() * pool.length);
                heroSection.style.backgroundImage = `url('${pool[randomIndex]}')`;
            })
            .catch(err => {
                console.warn('Hero JSON failed, using fallback', err);
                heroSection.style.backgroundImage = `url('assets/img/menu/specials/gagliarda.webp')`;
            });
    }

    // Modals Initialization triggers setupModals da ui.js implicitamente se lo portiamo qua
    // Per semplificare, siccome usiamo il BS-like toggle nativo in UI.js:
    import('./ui.js').then(module => {
        if (typeof module.setupModals === 'function') {
            module.setupModals();
        }
    });

    // Specials alert modal confirm button
    const alertBtn = document.getElementById('btn-alert-confirm');
    if (alertBtn) {
        alertBtn.addEventListener('click', function () {
            const specialsSection = document.getElementById('specials');
            if (specialsSection) {
                setTimeout(() => {
                    specialsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 300); // Wait for modal to close
            }
        });
    }

});
