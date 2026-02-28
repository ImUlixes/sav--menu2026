// js/ui.js
import { getUiT, getT } from './translations.js';

// Exported State Object to hold Isotope instances to be reachable by translations script
export const uiState = {
    isoFood: null,
    isoDrinks: null,
    isoSpecials: null,

    destroyIsotope: function () {
        if (this.isoFood) { this.isoFood.destroy(); this.isoFood = null; }
        if (this.isoDrinks) { this.isoDrinks.destroy(); this.isoDrinks = null; }
        if (this.isoSpecials) { this.isoSpecials.destroy(); this.isoSpecials = null; }
    }
};

export function getPricesHTML(prezziObj) {
    if (!prezziObj || Object.keys(prezziObj).length === 0) return '';
    let html = '';
    for (const [formato, prezzo] of Object.entries(prezziObj)) {
        if (formato === 'UNICO' || formato === '') {
            html += `<span class="card-price">${prezzo}</span>`;
            break;
        } else {
            html += `<span class="card-price" style="font-size:1rem; margin-left:10px;"><span style="text-transform: uppercase; color: #aaa; font-size: 0.85em; font-weight: 500; letter-spacing: 0.5px;">${formato}</span> <span style="color: inherit; margin: 0 4px;">|</span> ${prezzo}</span>`;
        }
    }
    return html;
}

export function getCategoryNameJS(catSlug, categories) {
    if (!catSlug) return '';
    const slug = catSlug.toLowerCase().trim().replace(/\s+/g, '-');
    const catObj = categories.find(c => {
        const cSlug = c.nome.toLowerCase().trim().replace(/\s+/g, '-');
        if (cSlug === slug) return true;
        const sSlug = c.sezione.toLowerCase().trim().replace(/\s+/g, '-');
        if (sSlug === slug && slug === 'specials') return true;
        return false;
    });
    return catObj ? getUiT(catObj.nome) : catSlug.replace(/-/g, ' ').toUpperCase();
}

export function renderFilters(categories) {
    const foodUl = document.getElementById('food-filters');
    const drinkUl = document.getElementById('drink-filters');

    if (!foodUl || !drinkUl) return;

    foodUl.innerHTML = `<li class="filter-active" data-filter="*">${getUiT('tutti_food')}</li>`;
    drinkUl.innerHTML = `<li class="filter-active" data-filter="*">${getUiT('tutti_drinks')}</li>`;

    categories.forEach(cat => {
        const slug = '.' + cat.nome.toLowerCase().replace(/\s+/g, '-');
        const translatedName = getUiT(cat.nome);
        const li = `<li data-filter="${slug}"><span>${translatedName}</span></li>`;

        if (cat.sezione === 'food') foodUl.insertAdjacentHTML('beforeend', li);
        if (cat.sezione === 'drinks') drinkUl.insertAdjacentHTML('beforeend', li);
    });

    setupFilters('food-filters');
    setupFilters('drink-filters');
}

export function renderMenu(data, categories) {
    const cFood = document.getElementById('food-container');
    const cDrinks = document.getElementById('drinks-container');
    const cSpecials = document.getElementById('specials-container');

    if (!cFood || !cDrinks || !cSpecials) return;

    // Distrugge le istanze Isotope esistenti per evitare cloni fantasma quando si ricarica il render
    uiState.destroyIsotope();

    cFood.innerHTML = ''; cDrinks.innerHTML = ''; cSpecials.innerHTML = '';

    let hasSpecials = false;

    data.forEach(item => {
        if (item.visibile == 0 || item.visibile === '0') return;

        const badgeStyle = item.badge_colore ? `background-color:${item.badge_colore}; color:#fff;` : '';
        const isSoldOut = item.sold_out == 1;
        const soldOutClass = isSoldOut ? 'item-soldout' : '';
        const soldOutBadge = isSoldOut ? '<div class="soldout-overlay">SOLD OUT</div>' : '';

        const translatedNome = getT(item, 'nome');
        const translatedSott = getT(item, 'sottotitolo');
        const translatedDesc = getT(item, 'descrizione');

        if (item.allergeni) {
            item.allergeni = item.allergeni.split(',').map(a => {
                let s = a.trim();
                return s.charAt(0).toUpperCase() + s.slice(1).toLowerCase();
            }).join(', ');
        }

        // --- DRINK PAIRING CHIPS INTERATTIVI ---
        let drinkPairingHtml = '';
        if (item.linked_drinks && item.linked_drinks.length > 0) {
            let chipsHtml = '';
            item.linked_drinks.forEach(drink => {
                const safeName = (drink.nome || '').replace(/"/g, '&quot;');
                const safeSub = (drink.sottotitolo || '').replace(/"/g, '&quot;');
                const safeDesc = (drink.descrizione || '').replace(/"/g, '&quot;');
                const safeImg = drink.immagine_url || '';
                const safeScheda = (drink.scheda_tecnica || '').replace(/"/g, '&quot;');
                const safeAbbin = (drink.abbinamenti || '').replace(/"/g, '&quot;');

                chipsHtml += `
                    <button type="button" class="flex items-center gap-1.5 bg-[#1a1a1a] border border-[#333] hover:border-brand rounded-full px-3 py-1 transition-colors group"
                        onclick="trackClick(${drink.id}, false, true)"
                        data-bs-toggle="modal" data-bs-target="#drinkModal"
                        data-title="${safeName}" 
                        data-sub="${safeSub}"
                        data-desc="${safeDesc}" 
                        data-img="${safeImg}"
                        data-scheda="${safeScheda}" 
                        data-abbin="${safeAbbin}">
                        <i class="bi bi-cup-straw text-brand"></i>
                        <span class="text-[11px] font-semibold text-[#ccc] group-hover:text-white">${drink.nome}</span>
                    </button>
                `;
            });

            drinkPairingHtml = `
                <div class="mt-3 flex flex-col gap-1.5">
                    <div class="text-[10px] uppercase tracking-widest text-[#888] font-bold"><i class="bi bi-stars text-brand mr-1"></i> Abbinamenti consigliati <span class="text-gray-500 font-normal lowercase">(clicca sul drink per info)</span></div>
                    <div class="flex flex-wrap gap-2">
                        ${chipsHtml}
                    </div>
                </div>
            `;
        }

        // --- HELPER ICONA BADGE ---
        const getBadgeIconHtml = (iconData, extraClasses = '') => {
            if (!iconData) return '';
            const cIcon = iconData.trim();
            if (cIcon === '') return '';
            if (cIcon.match(/\.(jpeg|jpg|gif|png|webp|svg)$/i) || cIcon.includes('/')) {
                return `<img src="${cIcon}" class="h-[1.2em] w-auto inline-block object-contain ${extraClasses}" alt="Icon" />`;
            } else {
                const iconClass = cIcon.startsWith('bi-') && !cIcon.includes(' ') ? `bi ${cIcon}` : cIcon;
                return `<i class="${iconClass} ${extraClasses}"></i>`;
            }
        };

        // --- FOOD & SPECIALS ---
        if (item.sezione === 'food' || item.sezione === 'specials') {
            // Dynamic Custom Badges Overlay
            let badgesOverlayHtml = '';
            if (item.badges_list && item.badges_list.length > 0) {
                // Posizionamento basato su Specials vs Food
                const posClasses = (item.sezione === 'specials' && item.immagine_url)
                    ? 'top-[15px] left-[15px] flex-col items-start'
                    : 'top-0 left-[15px] -translate-y-1/2 flex-row flex-wrap';

                badgesOverlayHtml += `<div class="absolute ${posClasses} flex gap-1 z-20">`;
                item.badges_list.forEach(b => {
                    const bIcon = getBadgeIconHtml(b.icon, 'mr-1');
                    badgesOverlayHtml += `<span class="inline-flex items-center px-2 py-[3px] rounded text-[10px] font-bold text-white uppercase tracking-wide shadow-md" style="background-color:${b.color}">${bIcon}${b.label}</span>`;
                });
                badgesOverlayHtml += '</div>';
            }

            const imgHTML = item.immagine_url
                ? `<div class="menu-img-wrapper"><img src="${item.immagine_url}" loading="lazy" class="menu-img" onerror="this.parentElement.style.display='none'" alt="${translatedNome}"></div>`
                : '';

            const catName = getCategoryNameJS(item.categoria, categories);
            const specialsSubtitle = (item.sezione === 'specials') ? `<div class="special-category-subtitle">${catName}</div>` : '';

            const cardHTML = `
            <div class="w-full md:w-1/2 lg:w-1/2 px-2 md:px-3 mb-6 menu-item ${item.categoria}">
                <div class="menu-item-card ${soldOutClass}" onclick="trackClick(${item.id}, ${isSoldOut})"> 
                    ${soldOutBadge}
                    ${badgesOverlayHtml}
                    ${imgHTML}
                    <div class="menu-content flex-1 flex flex-col">
                        ${specialsSubtitle}
                        <div class="card-header-flex">
                            <h3 class="card-title">${translatedNome}</h3>
                            <div style="text-align:right;">${getPricesHTML(item.prezzi)}</div>
                        </div>
                        <div class="card-desc flex-1">${translatedDesc}</div>
                        ${item.allergeni ? `<div class="card-footer-info"><strong>Allergeni:</strong> ${item.allergeni}</div>` : ''}
                        ${drinkPairingHtml}
                    </div>
                </div>
            </div>`;

            if (item.sezione === 'specials') {
                cSpecials.insertAdjacentHTML('beforeend', cardHTML);
                hasSpecials = true;
            } else {
                cFood.insertAdjacentHTML('beforeend', cardHTML);
            }
        }

        // --- DRINKS ---
        else if (item.sezione === 'drinks') {
            const indColor = item.indicatore_colore || '#d63333';

            // Dynamic Custom Badges per i Drinks
            let badgesOverlayHtml = '';
            if (item.badges_list && item.badges_list.length > 0) {
                badgesOverlayHtml += '<div class="absolute top-0 left-0 flex flex-row flex-wrap gap-1 z-10 -translate-y-1/2">';
                item.badges_list.forEach(b => {
                    const bIcon = getBadgeIconHtml(b.icon, 'mr-1');
                    badgesOverlayHtml += `<span class="inline-flex items-center px-2 py-[2px] rounded text-[9px] font-bold text-white uppercase tracking-wide shadow-sm" style="background-color:${b.color}">${bIcon}${b.label}</span>`;
                });
                badgesOverlayHtml += '</div>';
            }

            const html = `
            <div class="w-full lg:w-1/2 px-2 md:px-3 mb-4 drinks-item ${item.categoria}">
                <div class="drink-list-card ${soldOutClass}">
                    ${badgesOverlayHtml}
                    ${soldOutBadge}
                    ${(item.mostra_colore == 1 || item.mostra_colore === undefined) ? `<div class="drink-indicator" style="background-color:${indColor}; box-shadow:0 0 8px ${indColor}99;"></div>` : ''}
                    <div class="drink-info">
                        <h3 class="drink-title">${translatedNome}</h3>
                        <div class="drink-subtitle">${translatedSott ? translatedSott : ''}</div>
                        <div class="drink-details">${item.scheda_tecnica ? item.scheda_tecnica : ''}</div>
                        ${(item.mostra_modale == 1 || item.mostra_modale === undefined) ? `
                        <button class="badge-info" 
                            onclick="trackClick(${item.id}, ${isSoldOut})"
                            data-bs-toggle="modal" data-bs-target="#drinkModal"
                            data-title="${translatedNome.replace(/"/g, '&quot;')}" data-sub="${translatedSott ? translatedSott.replace(/"/g, '&quot;') : ''}"
                            data-desc="${translatedDesc ? translatedDesc.replace(/"/g, '&quot;') : ''}" 
                            data-img="${item.immagine_url}"
                            data-scheda="${item.scheda_tecnica}" data-abbin="${item.abbinamenti}"
                            aria-label="Info su ${translatedNome.replace(/"/g, '&quot;')}">
                            INFO
                        </button>` : ''}
                    </div>
                    <div class="drink-prices">${getPricesHTML(item.prezzi)}</div>
                </div>
            </div>`;
            cDrinks.insertAdjacentHTML('beforeend', html);
        }
    });

    const spSection = document.getElementById('specials');
    if (spSection) spSection.style.display = hasSpecials ? 'block' : 'none';

    initIsotope();
}

export function initIsotope() {
    if (typeof imagesLoaded === 'undefined' || typeof Isotope === 'undefined') return;

    imagesLoaded(document.body, function () {
        const sc = document.getElementById('specials-container');
        if (sc && sc.children.length > 0) {
            uiState.isoSpecials = new Isotope('#specials-container', { itemSelector: '.menu-item', layoutMode: 'masonry' });
        }
        uiState.isoFood = new Isotope('#food-container', { itemSelector: '.menu-item', layoutMode: 'masonry' });
        uiState.isoDrinks = new Isotope('#drinks-container', { itemSelector: '.drinks-item', layoutMode: 'masonry' });
    });
}

export function setupFilters(id) {
    const oldEl = document.getElementById(id);
    if (!oldEl) return;
    const newEl = oldEl.cloneNode(true);
    oldEl.parentNode.replaceChild(newEl, oldEl);

    newEl.querySelectorAll('li').forEach(btn => {
        btn.addEventListener('click', function () {
            const activePrev = this.parentElement.querySelector('.filter-active');
            if (activePrev) activePrev.classList.remove('filter-active');
            this.classList.add('filter-active');

            const filterValue = this.getAttribute('data-filter');
            if (id === 'food-filters' && uiState.isoFood) uiState.isoFood.arrange({ filter: filterValue });
            if (id === 'drink-filters' && uiState.isoDrinks) uiState.isoDrinks.arrange({ filter: filterValue });

            if (typeof window.gtag === 'function') {
                const categoryName = this.textContent.trim();
                window.gtag('event', 'click_category', {
                    'category_type': id === 'food-filters' ? 'Food' : 'Drinks',
                    'category_name': categoryName,
                    'filter_slug': filterValue
                });
            }

            const section = document.getElementById(id).closest('section');
            if (section) {
                setTimeout(() => {
                    section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            }
        });
    });
}

// Interactivity hooks for Vanilla JS Modals
export function setupModals() {
    document.addEventListener('click', e => {
        const toggle = e.target.closest('[data-bs-toggle="modal"]');
        if (toggle) {
            e.preventDefault();
            const targetId = toggle.getAttribute('data-bs-target').substring(1);
            const modal = document.getElementById(targetId);
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');

                requestAnimationFrame(() => {
                    modal.classList.remove('opacity-0');
                    modal.classList.add('opacity-100');
                    const content = modal.querySelector('.modal-content') || modal.querySelector('.w-full > div');
                    if (content) {
                        content.classList.remove('scale-95', 'translate-y-4');
                        content.classList.add('scale-100', 'translate-y-0');
                    }
                });

                if (targetId === 'drinkModal') {
                    document.getElementById('dm-title').textContent = toggle.getAttribute('data-title') || '';
                    document.getElementById('dm-sub').textContent = toggle.getAttribute('data-sub') || '';
                    document.getElementById('dm-desc').innerHTML = toggle.getAttribute('data-desc') || 'Nessuna descrizione disponibile.';
                    document.getElementById('dm-scheda').textContent = toggle.getAttribute('data-scheda') || '-';
                    document.getElementById('dm-abbin').textContent = toggle.getAttribute('data-abbin') || '-';

                    const img = toggle.getAttribute('data-img');
                    const imgEl = document.getElementById('dm-img');
                    if (img && img.trim() !== '' && img !== 'null') {
                        imgEl.src = img;
                        imgEl.style.display = 'block';
                    } else {
                        imgEl.style.display = 'none';
                    }
                }
            }
            return;
        }

        const dismiss = e.target.closest('[data-bs-dismiss="modal"]');
        if (dismiss) {
            const modal = dismiss.closest('.fixed.inset-0.z-50');
            if (modal) {
                modal.classList.remove('opacity-100');
                modal.classList.add('opacity-0');
                const content = modal.querySelector('.modal-content') || modal.querySelector('.w-full > div');
                if (content) {
                    content.classList.remove('scale-100', 'translate-y-0');
                    content.classList.add('scale-95', 'translate-y-4');
                }
                setTimeout(() => {
                    modal.classList.remove('flex');
                    modal.classList.add('hidden');
                }, 300);
            }
            return;
        }

        const bgClick = e.target.closest('.fixed.inset-0.z-50');
        if (bgClick && e.target === bgClick) {
            const modal = bgClick;
            modal.classList.remove('opacity-100');
            modal.classList.add('opacity-0');
            const content = modal.querySelector('.modal-content') || modal.querySelector('.w-full > div');
            if (content) {
                content.classList.remove('scale-100', 'translate-y-0');
                content.classList.add('scale-95', 'translate-y-4');
            }
            setTimeout(() => {
                modal.classList.remove('flex');
                modal.classList.add('hidden');
            }, 300);
        }
    });

}
