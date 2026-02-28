// js/api.js
import { API_DB, CAT_DB, API_STATIC, CAT_STATIC, store } from './config.js';
import { currentLang } from './translations.js';
import { renderFilters, renderMenu, uiState } from './ui.js';

export async function fetchWithFallback(primaryUrl, backupUrl) {
    try {
        const ts = new Date().getTime();
        const connector = primaryUrl.includes('?') ? '&' : '?';
        const response = await fetch(primaryUrl + connector + 'v=' + ts);
        if (!response.ok) throw new Error("Errore Network Principale");
        const data = await response.json();
        return data;
    } catch (error) {
        console.warn(`Fallback attivato per ${backupUrl}. Causa: ${error.message}`);
        try {
            const ts = new Date().getTime();
            const backupResponse = await fetch(backupUrl + '?v=' + ts);
            if (!backupResponse.ok) throw new Error("Errore anche nel backup");
            return await backupResponse.json();
        } catch (backupError) {
            console.error("Failover fallito completamente:", backupError);
            throw new Error("Impossibile caricare i dati.");
        }
    }
}

export async function loadMenu() {
    try {
        const [categories, data] = await Promise.all([
            fetchWithFallback(CAT_DB, CAT_STATIC),
            fetchWithFallback(API_DB, API_STATIC)
        ]);

        store.globalCategoriesData = categories;
        store.globalMenuData = data;

        // SSR LOGIC: Hydration vs CSR
        const foodContainer = document.getElementById('food-container');
        const hasServerRenderedContent = foodContainer && foodContainer.querySelectorAll('.menu-item').length > 0;

        if (currentLang === 'it' && hasServerRenderedContent) {
            console.log("SSG: Menu già renderizzato dal server. Eseguo solo l'Hydration.");

            const foodFilters = document.getElementById('food-filters');
            if (foodFilters && !foodFilters.querySelector('li[data-filter]')) {
                renderFilters(categories);
            } else {
                // Dynamic import to break circular dependency with ui.js -> setupFilters
                import('./ui.js').then(module => {
                    module.setupFilters('food-filters');
                    module.setupFilters('drink-filters');
                });
            }

            import('./ui.js').then(module => {
                module.initIsotope();
            });

        } else {
            renderFilters(categories);
            renderMenu(data, categories);
        }

    } catch (e) {
        console.error(e);
        const fc = document.getElementById('food-container');
        if (fc) fc.innerHTML = '<p class="text-center text-white">Caricamento menu fallito.</p>';
    }
}
