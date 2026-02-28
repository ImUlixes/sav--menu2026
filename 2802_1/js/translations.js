// js/translations.js
import { SUPPORTED_LANGS, store } from './config.js';
import { renderFilters, renderMenu } from './ui.js';

export let currentLang = localStorage.getItem('savi_lang') || 'it';

export const UI_TRANS = {
    'it': {
        'tutti_food': 'TUTTI',
        'tutti_drinks': 'TUTTE',
        'specials': 'Specials',
        'crepes salate': 'Crepes Salate',
        'crepes dolci': 'Crepes Dolci',
        'pancakes & waffles': 'Pancakes & Waffles',
        'bevande': 'Bevande',
        'birre': 'Birre',
        'vini': 'Vini',
        'caffetteria': 'Caffetteria',
        'primi': 'Primi',
        'secondi': 'Secondi',
        'gelati': 'Gelati',
        'antipasti': 'Antipasti'
    },
    'en': {
        'tutti_food': 'ALL',
        'tutti_drinks': 'ALL',
        'specials': 'Specials',
        'crepes salate': 'Savory Crepes',
        'crepes dolci': 'Sweet Crepes',
        'pancakes & waffles': 'Pancakes & Waffles',
        'bevande': 'Drinks',
        'birre': 'Beers',
        'vini': 'Wines',
        'caffetteria': 'Cafeteria',
        'primi': 'Pasta',
        'secondi': 'Meat & Fish',
        'gelati': 'Ice Cream',
        'antipasti': 'Appetizers'
    }
};

export function getUiT(key) {
    if (!key) return '';
    if (!UI_TRANS[currentLang]) return key;
    const normalizedKey = key.toLowerCase().trim();
    return UI_TRANS[currentLang][normalizedKey] || key;
}

export function getT(item, field) {
    if (currentLang === 'it') return item[field];

    if (item.traduzioni) {
        let t = {};
        try {
            t = typeof item.traduzioni === 'string' ? JSON.parse(item.traduzioni) : item.traduzioni;
        } catch (e) { }

        if (t && t[currentLang] && t[currentLang][field] && t[currentLang][field].trim() !== '') {
            return t[currentLang][field];
        }
    }
    return item[field];
}

export function updateLangUI() {
    ['it', 'en'].forEach(lang => {
        const btn = document.getElementById('btn-lang-' + lang);
        if (btn) {
            if (lang === currentLang) {
                btn.style.backgroundColor = '#cda45e';
                btn.style.color = '#000000';
                btn.style.borderColor = '#cda45e';
            } else {
                btn.style.backgroundColor = 'transparent';
                btn.style.color = '#ffffff';
                btn.style.borderColor = '#333333';
            }
        }
    });
}

export function setLanguage(lang, uiState) {
    if (SUPPORTED_LANGS.includes(lang)) {
        currentLang = lang;
        localStorage.setItem('savi_lang', lang);
        updateLangUI();

        // Soft Reload (Re-render DOM e reinizializzazione layout)
        if (store.globalMenuData && store.globalCategoriesData) {

            // Svuota contenitori per forzare CSR re-render
            const containers = ['food-container', 'drinks-container', 'specials-container'];
            containers.forEach(id => {
                const el = document.getElementById(id);
                if (el) el.innerHTML = '';
            });

            // Distruzione istanze isotope prima del re-render tramite metodo esposto di ui.js
            if (uiState && typeof uiState.destroyIsotope === 'function') {
                uiState.destroyIsotope();
            }

            renderFilters(store.globalCategoriesData);
            renderMenu(store.globalMenuData, store.globalCategoriesData);
        } else {
            location.reload();
        }
    }
}
