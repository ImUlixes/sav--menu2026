<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// =================================================================
// FUNZIONE DI ORDINAMENTO AVANZATO (CORE LOGIC)
// =================================================================
function getSortedMenuData($conn, $onlyVisible = false) {
    // 1. Recupero ordine Categorie
    $catMap = []; // Mappa: slug_categoria => indice_ordinamento
    $resCat = $conn->query("SELECT * FROM categories ORDER BY ordine ASC, id ASC");
    $i = 0;
    if ($resCat) {
        while($c = $resCat->fetch_assoc()) {
            $slug = strtolower(preg_replace('/\s+/', '-', $c['nome']));
            $catMap[$slug] = $i++;
        }
    }

    // 2. Recupero Prodotti
    $where = $onlyVisible ? "WHERE visibile = 1" : "";
    $sql = "SELECT * FROM menu_items $where"; 
    $result = $conn->query($sql);
    
    $itemsById = [];
    
    if ($result) {
        while($row = $result->fetch_assoc()) {
            $row['prezzi'] = json_decode($row['prezzo_json'], true);
            unset($row['prezzo_json']);
            
            if (!empty($row['allergeni'])) {
                $all_arr = explode(',', $row['allergeni']);
                $all_arr = array_map(function($a) {
                    return mb_convert_case(trim($a), MB_CASE_TITLE, "UTF-8");
                }, $all_arr);
                $row['allergeni'] = implode(', ', $all_arr);
            }
            
            $row['linked_drinks'] = []; // Inizializza array vuoto
            $itemsById[$row['id']] = $row;
        }
    }

    // 2.2 Recupero e Mappatura Badges
    $badgeMap = [];
    $resBadges = $conn->query("SELECT * FROM product_badges");
    if ($resBadges) {
        while($b = $resBadges->fetch_assoc()) {
            $badgeMap[$b['id']] = $b;
        }
    }

    // 2.5: Risoluzione dei molteplici drink collegati & Badges
    foreach ($itemsById as $id => &$item) {
        // --- Drink Collegati ---
        if (!empty($item['linked_drink_id'])) {
            $drinkIds = explode(',', $item['linked_drink_id']);
            foreach ($drinkIds as $dId) {
                $dId = trim($dId);
                // Se il drink esiste nella nostra mappa, lo aggiungiamo
                if (isset($itemsById[$dId])) {
                     $dObj = $itemsById[$dId];
                     $item['linked_drinks'][] = [
                         'id' => $dObj['id'],
                         'nome' => $dObj['nome'],
                         'sottotitolo' => $dObj['sottotitolo'],
                         'descrizione' => $dObj['descrizione'],
                         'immagine_url' => $dObj['immagine_url'],
                         'scheda_tecnica' => $dObj['scheda_tecnica'],
                         'abbinamenti' => $dObj['abbinamenti']
                     ];
                }
            }
        }

        // --- Mappatura Badges ---
        $item['badges_list'] = [];
        if (!empty($item['badges'])) {
            $badgeIds = json_decode($item['badges'], true);
            if (is_array($badgeIds)) {
                foreach ($badgeIds as $bId) {
                    if (isset($badgeMap[$bId])) {
                        $item['badges_list'][] = $badgeMap[$bId];
                    }
                }
            }
        }
    }
    unset($item); // Rompi il riferimento by-reference per sicurezza

    $items = array_values($itemsById);

    // 3. Ordinamento PHP: Sezione > Ordine Categoria > Ordine Prodotto
    usort($items, function($a, $b) use ($catMap) {
        // A. Prima la sezione (ordine alfabetico o custom se necessario)
        $sec = strcmp($a['sezione'], $b['sezione']);
        if ($sec !== 0) return $sec;

        // B. Poi l'ordine della Categoria (usando la mappa creata prima)
        $catOrderA = isset($catMap[$a['categoria']]) ? $catMap[$a['categoria']] : 9999;
        $catOrderB = isset($catMap[$b['categoria']]) ? $catMap[$b['categoria']] : 9999;
        if ($catOrderA !== $catOrderB) {
            return $catOrderA - $catOrderB;
        }

        // C. Infine l'ordine del singolo prodotto
        return $a['ordine'] - $b['ordine'];
    });

    return $items;
}

// =================================================================
// FUNZIONI DI CACHING (JSON) E STATIC SITE GENERATION (HTML)
// =================================================================
function rigeneraMenuJson($conn) {
    $data = getSortedMenuData($conn, true); // True = Solo visibili
    file_put_contents(__DIR__ . '/../menu.json', json_encode($data));
    update_static_menu_html($conn);
}

function rigeneraCategoriesJson($conn) {
    $sql = "SELECT * FROM categories ORDER BY ordine ASC, id ASC";
    $result = $conn->query($sql);
    $data = [];
    if ($result) {
        while($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    }
    file_put_contents(__DIR__ . '/../categories.json', json_encode($data));
    update_static_menu_html($conn);
}

function update_static_menu_html($conn) {
    $menuFile = __DIR__ . '/../menu.html';
    if (!file_exists($menuFile)) return false;

    $htmlContent = file_get_contents($menuFile);
    $data = getSortedMenuData($conn, true); 
    
    // -- LEGGI CATEGORIE --
    $sql = "SELECT * FROM categories ORDER BY ordine ASC, id ASC";
    $result = $conn->query($sql);
    $categories = [];
    if ($result) { while($row = $result->fetch_assoc()) $categories[] = $row; }

    function getCategoryNamePhp($catSlug, $categories) {
        if (!$catSlug) return '';
        $slug = strtolower(str_replace(' ', '-', trim($catSlug)));
        foreach ($categories as $c) {
            $cSlug = strtolower(str_replace(' ', '-', trim($c['nome'])));
            if ($cSlug === $slug) return $c['nome'];
            if (strtolower(str_replace(' ', '-', trim($c['sezione']))) === $slug && $slug === 'specials') return $c['nome'];
        }
        return strtoupper(str_replace('-', ' ', $catSlug));
    }

    // -------------------
    // GENERAZIONE FILTRI E CARD
    // -------------------
    $foodFiltersHtml = '<li class="filter-active" data-filter="*"><span>Tutti</span></li>';
    $drinkFiltersHtml = '<li class="filter-active" data-filter="*"><span>Tutti</span></li>';

    foreach ($categories as $cat) {
        $slug = '.' . strtolower(str_replace(' ', '-', trim($cat['nome'])));
        $li = '<li data-filter="' . $slug . '"><span>' . htmlspecialchars($cat['nome']) . '</span></li>';
        if ($cat['sezione'] === 'food') $foodFiltersHtml .= $li;
        if ($cat['sezione'] === 'drinks') $drinkFiltersHtml .= $li;
    }

    $foodCardsHtml = '';
    $drinkCardsHtml = '';
    $specialsCardsHtml = '';

    foreach ($data as $item) {
        if ($item['visibile'] == 0) continue; 

        $isSoldOut = $item['sold_out'] == 1;
        $soldOutClass = $isSoldOut ? 'item-soldout' : '';
        $soldOutBadge = $isSoldOut ? '<div class="soldout-overlay">SOLD OUT</div>' : '';
        
        $safeNome = htmlspecialchars($item['nome'], ENT_QUOTES);
        $safeSottotitolo = htmlspecialchars($item['sottotitolo'], ENT_QUOTES);
        $safeDesc = strip_tags($item['descrizione'] ?? '', '<br><b><strong><i><em><u>'); 
        
        // Drink Pairing Html (PHP)
        $drinkPairingHtml = '';
        if (!empty($item['linked_drinks'])) {
            $chipsHtml = '';
            foreach ($item['linked_drinks'] as $drink) {
                // Info modale (escaping accurato)
                $mTitle = htmlspecialchars($drink['nome'] ?? '', ENT_QUOTES);
                $mSub = htmlspecialchars($drink['sottotitolo'] ?? '', ENT_QUOTES);
                $mDesc = htmlspecialchars(strip_tags($drink['descrizione'] ?? ''), ENT_QUOTES);
                $mImg = htmlspecialchars($drink['immagine_url'] ?? '', ENT_QUOTES);
                $mScheda = htmlspecialchars($drink['scheda_tecnica'] ?? '', ENT_QUOTES);
                $mAbbin = htmlspecialchars($drink['abbinamenti'] ?? '', ENT_QUOTES);
                
                $chipsHtml .= '
                    <button type="button" class="flex items-center gap-1.5 bg-[#1a1a1a] border border-[#333] hover:border-brand rounded-full px-3 py-1 transition-colors group"
                        onclick="trackClick('.$drink['id'].', false, true)"
                        data-bs-toggle="modal" data-bs-target="#drinkModal"
                        data-title="'.$mTitle.'" 
                        data-sub="'.$mSub.'"
                        data-desc="'.$mDesc.'" 
                        data-img="'.$mImg.'"
                        data-scheda="'.$mScheda.'" 
                        data-abbin="'.$mAbbin.'">
                        <i class="bi bi-cup-straw text-brand"></i>
                        <span class="text-[11px] font-semibold text-[#ccc] group-hover:text-white">'.$mTitle.'</span>
                    </button>';
            }
            $drinkPairingHtml = '
                <div class="mt-3 flex flex-col gap-1.5">
                    <div class="text-[10px] uppercase tracking-widest text-[#888] font-bold"><i class="bi bi-stars text-brand mr-1"></i> Abbinamenti consigliati <span class="text-gray-500 font-normal lowercase">(clicca sul drink per info)</span></div>
                    <div class="flex flex-wrap gap-2">
                        '.$chipsHtml.'
                    </div>
                </div>';
        }

        if ($item['sezione'] === 'food' || $item['sezione'] === 'specials') {
            
            $imgHTML = !empty($item['immagine_url'])
                ? '<div class="menu-img-wrapper"><img src="'.$item['immagine_url'].'" loading="lazy" class="menu-img" onerror="this.parentElement.style.display=\'none\'" alt="'.$safeNome.'"></div>'
                : '';

            // Prezzi Food
            $pricesHtml = '';
            if (!empty($item['prezzi'])) {
                foreach($item['prezzi'] as $k => $v) {
                    if ($k === 'UNICO' || $k === '') {
                        $pricesHtml = '<span class="card-price">'.$v.'</span>';
                        break;
                    } else {
                        $pricesHtml .= '<span class="card-price" style="font-size:1rem; margin-left:10px;">'.$k.' '.$v.'</span>';
                    }
                }
            }

            $catName = getCategoryNamePhp($item['categoria'], $categories);
            $specialsSubtitle = ($item['sezione'] === 'specials') ? '<div class="special-category-subtitle">'.$catName.'</div>' : '';
            
            // Render Dynamic Badges Overlay
            $badgesOverlayHtml = '';
            if (!empty($item['badges_list'])) {
                $posClasses = ($item['sezione'] === 'specials' && !empty($item['immagine_url'])) 
                    ? 'top-[15px] left-[15px] flex-col items-start' 
                    : 'top-0 left-[15px] -translate-y-1/2 flex-row flex-wrap';

                $badgesOverlayHtml .= '<div class="absolute '.$posClasses.' flex gap-1 z-20">';
                foreach ($item['badges_list'] as $b) {
                    $cIcon = trim($b['icon'] ?? '');
                    $bIcon = '';
                    $textColorStyle = !empty($b['text_color']) ? "color: ".htmlspecialchars($b['text_color']).";" : '';
                    $iconColorStyle = !empty($b['icon_color']) ? "color: ".htmlspecialchars($b['icon_color']).";" : '';
                    $iColor = !empty($b['icon_color']) ? htmlspecialchars($b['icon_color']) : '#ffffff';

                    if ($cIcon !== '') {
                        if (preg_match('/\.(jpeg|jpg|gif|png|webp|svg)$/i', $cIcon) || strpos($cIcon, '/') !== false) {
                            $bIcon = '<span class="inline-block mr-1.5" style="width:1.2em; height:1.2em; mask-image:url(\''.htmlspecialchars($cIcon).'\'); -webkit-mask-image:url(\''.htmlspecialchars($cIcon).'\'); mask-size:contain; -webkit-mask-size:contain; mask-repeat:no-repeat; -webkit-mask-repeat:no-repeat; mask-position:center; -webkit-mask-position:center; background-color:'.$iColor.';"></span>';
                        } else {
                            $iconClass = (strpos($cIcon, 'bi-') === 0 && strpos($cIcon, ' ') === false) ? 'bi ' . $cIcon : $cIcon;
                            $bIcon = '<i class="'.$iconClass.' mr-1.5" style="'.$iconColorStyle.'"></i>';
                        }
                    }
                    $badgesOverlayHtml .= '<span class="inline-flex items-center px-2 py-[3px] rounded text-[10px] font-bold uppercase tracking-wide shadow-md" style="background-color:'.htmlspecialchars($b['color']).'; '.$textColorStyle.'">'.$bIcon.htmlspecialchars($b['label']).'</span>';
                }
                $badgesOverlayHtml .= '</div>';
            }

            $cardHTML = '
            <div class="w-full md:w-1/2 lg:w-1/2 px-2 md:px-3 mb-6 menu-item '.htmlspecialchars($item['categoria']).'">
                <div class="menu-item-card '.$soldOutClass.'" onclick="trackClick('.$item['id'].', '.($isSoldOut?"true":"false").')"> 
                    '.$badgesOverlayHtml.'
                    '.$soldOutBadge.' 
                    '.$imgHTML.'
                    <div class="menu-content flex-1 flex flex-col">
                        '.$specialsSubtitle.'
                        <div class="card-header-flex">
                            <h3 class="card-title">'.$safeNome.'</h3>
                            <div style="text-align:right;">'.$pricesHtml.'</div>
                        </div>
                        <div class="card-desc flex-1">'.$safeDesc.'</div>
                        '.(!empty($item['allergeni']) ? '<div class="card-footer-info"><strong>Allergeni:</strong> '.htmlspecialchars($item['allergeni']).'</div>' : '').'
                        '.$drinkPairingHtml.'
                    </div>
                </div>
            </div>';

            if ($item['sezione'] === 'specials') $specialsCardsHtml .= $cardHTML;
            else $foodCardsHtml .= $cardHTML;
        } 
        else if ($item['sezione'] === 'drinks') {
            
            $indColor = !empty($item['indicatore_colore']) ? $item['indicatore_colore'] : '#d63333';
            
            // Dynamic Custom Badges per i Drinks
            $badgesOverlayHtml = '';
            if (!empty($item['badges_list'])) {
                $badgesOverlayHtml .= '<div class="absolute top-0 left-0 flex flex-row flex-wrap gap-1 z-10 -translate-y-1/2">';
                foreach ($item['badges_list'] as $b) {
                    $cIcon = trim($b['icon'] ?? '');
                    $bIcon = '';
                    $textColorStyle = !empty($b['text_color']) ? "color: ".htmlspecialchars($b['text_color']).";" : '';
                    $iconColorStyle = !empty($b['icon_color']) ? "color: ".htmlspecialchars($b['icon_color']).";" : '';
                    $iColor = !empty($b['icon_color']) ? htmlspecialchars($b['icon_color']) : '#ffffff';

                    if ($cIcon !== '') {
                        if (preg_match('/\.(jpeg|jpg|gif|png|webp|svg)$/i', $cIcon) || strpos($cIcon, '/') !== false) {
                            $bIcon = '<span class="inline-block mr-1.5" style="width:1.2em; height:1.2em; mask-image:url(\''.htmlspecialchars($cIcon).'\'); -webkit-mask-image:url(\''.htmlspecialchars($cIcon).'\'); mask-size:contain; -webkit-mask-size:contain; mask-repeat:no-repeat; -webkit-mask-repeat:no-repeat; mask-position:center; -webkit-mask-position:center; background-color:'.$iColor.';"></span>';
                        } else {
                            $iconClass = (strpos($cIcon, 'bi-') === 0 && strpos($cIcon, ' ') === false) ? 'bi ' . $cIcon : $cIcon;
                            $bIcon = '<i class="'.$iconClass.' mr-1.5" style="'.$iconColorStyle.'"></i>';
                        }
                    }
                    $badgesOverlayHtml .= '<span class="inline-flex items-center px-2 py-[2px] rounded text-[9px] font-bold uppercase tracking-wide shadow-sm" style="background-color:'.htmlspecialchars($b['color']).'; '.$textColorStyle.'">'.$bIcon.htmlspecialchars($b['label']).'</span>';
                }
                $badgesOverlayHtml .= '</div>';
            }
            
            $pricesDrinkHtml = '';
            if (!empty($item['prezzi'])) {
                foreach($item['prezzi'] as $k => $v) {
                    if ($k === 'UNICO' || $k === '') {
                        $pricesDrinkHtml .= '<div class="drink-price-row"><span class="drink-val">'.$v.'</span></div>';
                    } else {
                        $pricesDrinkHtml .= '
                        <div class="drink-price-row">
                            <span class="drink-format">'.htmlspecialchars($k).'</span>
                            <span class="drink-sep">|</span>
                            <span class="drink-val">'.$v.'</span>
                        </div>';
                    }
                }
            }

            $mostraColore = ($item['mostra_colore'] == 1 || !isset($item['mostra_colore'])) 
                ? '<div class="drink-indicator" style="background-color:'.$indColor.'; box-shadow:0 0 8px '.$indColor.'99;"></div>' : '';

            $btnInfo = '';
            if ($item['mostra_modale'] == 1 || !isset($item['mostra_modale'])) {
                $mTitle = htmlspecialchars($item['nome'], ENT_QUOTES);
                $mSub = htmlspecialchars($item['sottotitolo'] ?? '', ENT_QUOTES);
                $mDesc = htmlspecialchars(strip_tags($item['descrizione'] ?? ''), ENT_QUOTES); 
                $mImg = htmlspecialchars($item['immagine_url'] ?? '', ENT_QUOTES);
                $mScheda = htmlspecialchars($item['scheda_tecnica'] ?? '', ENT_QUOTES);
                $mAbbin = htmlspecialchars($item['abbinamenti'] ?? '', ENT_QUOTES);
                
                $btnInfo = '
                <button class="badge-info" 
                    onclick="trackClick('.$item['id'].', '.($isSoldOut?"true":"false").')"
                    data-bs-toggle="modal" data-bs-target="#drinkModal"
                    data-title="'.$mTitle.'" data-sub="'.$mSub.'"
                    data-desc="'.$mDesc.'" data-img="'.$mImg.'"
                    data-scheda="'.$mScheda.'" data-abbin="'.$mAbbin.'"
                    aria-label="Info su '.$mTitle.'">
                    INFO
                </button>';
            }

            $cardHtml = '
            <div class="w-full lg:w-1/2 px-2 md:px-3 mb-4 drinks-item '.htmlspecialchars($item['categoria']).'">
                <div class="drink-list-card '.$soldOutClass.'">
                    '.$badgesOverlayHtml.'
                    '.$soldOutBadge.'
                    '.$mostraColore.'
                    <div class="drink-info">
                        <h3 class="drink-title">'.$safeNome.'</h3>
                        <div class="drink-subtitle">'.$safeSottotitolo.'</div>
                        <div class="drink-details">'.htmlspecialchars($item['scheda_tecnica'] ?? '').'</div>
                        '.$btnInfo.'
                    </div>
                    <div class="drink-prices">'.$pricesDrinkHtml.'</div>
                </div>
            </div>';

            $drinkCardsHtml .= $cardHtml;
        }
    }

    // REPLACE WITH REGEX
    $htmlContent = preg_replace('/<!--\s*SSR_FOOD_FILTERS_START\s*-->.*?<!--\s*SSR_FOOD_FILTERS_END\s*-->/s', "<!-- SSR_FOOD_FILTERS_START -->\n$foodFiltersHtml\n<!-- SSR_FOOD_FILTERS_END -->", $htmlContent);
    $htmlContent = preg_replace('/<!--\s*SSR_FOOD_MENU_START\s*-->.*?<!--\s*SSR_FOOD_MENU_END\s*-->/s', "<!-- SSR_FOOD_MENU_START -->\n$foodCardsHtml\n<!-- SSR_FOOD_MENU_END -->", $htmlContent);
    
    $htmlContent = preg_replace('/<!--\s*SSR_DRINKS_FILTERS_START\s*-->.*?<!--\s*SSR_DRINKS_FILTERS_END\s*-->/s', "<!-- SSR_DRINKS_FILTERS_START -->\n$drinkFiltersHtml\n<!-- SSR_DRINKS_FILTERS_END -->", $htmlContent);
    $htmlContent = preg_replace('/<!--\s*SSR_DRINKS_MENU_START\s*-->.*?<!--\s*SSR_DRINKS_MENU_END\s*-->/s', "<!-- SSR_DRINKS_MENU_START -->\n$drinkCardsHtml\n<!-- SSR_DRINKS_MENU_END -->", $htmlContent);

    // Specials Logic
    $htmlContent = preg_replace('/<!--\s*SSR_SPECIALS_START\s*-->.*?<!--\s*SSR_SPECIALS_END\s*-->/s', "<!-- SSR_SPECIALS_START -->\n$specialsCardsHtml\n<!-- SSR_SPECIALS_END -->", $htmlContent);
    
    if ($specialsCardsHtml !== '') {
        $htmlContent = preg_replace('/<section id="specials" class="menu\-section py\-20"\s*style=".*?"/s', '<section id="specials" class="menu-section py-20" style="display:block;"', $htmlContent);
    } else {
        $htmlContent = preg_replace('/<section id="specials" class="menu\-section py\-20"\s*style=".*?"/s', '<section id="specials" class="menu-section py-20" style="display:none;"', $htmlContent);
    }

    file_put_contents($menuFile, $htmlContent);
}

// =================================================================
// ESECUZIONE AZIONI CRUD
// =================================================================

switch ($action) {

    case 'read':
        $onlyVisible = !$isAdmin;
        $data = getSortedMenuData($conn, $onlyVisible); 
        echo json_encode($data);
        break;

    case 'get_categories':
        $sql = "SELECT * FROM categories ORDER BY ordine ASC, id ASC";
        $result = $conn->query($sql);
        $data = [];
        if($result) while($row = $result->fetch_assoc()) { $data[] = $row; }
        echo json_encode($data);
        break;

    case 'cat_add':
        if (!$isAdmin) exit;
        $stmt = $conn->prepare("INSERT INTO categories (sezione, nome, ordine) VALUES (?, ?, 9999)");
        $stmt->bind_param("ss", $input['sezione'], $input['nome']);
        if($stmt->execute()) { rigeneraCategoriesJson($conn); echo json_encode(["success" => true]); }
        else echo json_encode(["success" => false]);
        break;

    case 'cat_update':
        if (!$isAdmin) exit;
        $stmt = $conn->prepare("UPDATE categories SET nome = ? WHERE id = ?");
        $stmt->bind_param("si", $input['nome'], $input['id']);
        if($stmt->execute()) { rigeneraCategoriesJson($conn); echo json_encode(["success" => true]); }
        else echo json_encode(["success" => false]);
        break;

    case 'cat_delete':
        if (!$isAdmin) exit;
        $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->bind_param("i", $input['id']);
        if($stmt->execute()) { rigeneraCategoriesJson($conn); echo json_encode(["success" => true]); }
        else echo json_encode(["success" => false]);
        break;

    case 'cat_reorder':
        if (!$isAdmin) exit;
        $ids = $input['ids'];
        if (is_array($ids)) {
            $stmt = $conn->prepare("UPDATE categories SET ordine = ? WHERE id = ?");
            foreach ($ids as $index => $id) {
                $newOrder = ($index + 1) * 10;
                $stmt->bind_param("ii", $newOrder, $id);
                $stmt->execute();
            }
            rigeneraCategoriesJson($conn);
            rigeneraMenuJson($conn);
            echo json_encode(["success" => true]);
        } else echo json_encode(["success" => false]);
        break;

    case 'add':
        if (!$isAdmin) exit;
        $traduzioni = isset($input['traduzioni']) ? $input['traduzioni'] : null;
        if(is_array($traduzioni)) $traduzioni = json_encode($traduzioni);
        
        $linked_drink_id = null;
        if (isset($input['linked_drink_id']) && $input['linked_drink_id'] !== '') {
            $linked_drink_id = is_array($input['linked_drink_id']) ? implode(',', $input['linked_drink_id']) : $input['linked_drink_id'];
        }

        $badges = null;
        if (isset($input['badges'])) {
            $badges = is_array($input['badges']) ? json_encode($input['badges']) : $input['badges'];
        }

        $stmt = $conn->prepare("INSERT INTO menu_items (sezione, categoria, nome, sottotitolo, descrizione, prezzo_json, immagine_url, allergeni, scheda_tecnica, abbinamenti, indicatore_colore, mostra_modale, mostra_colore, traduzioni, linked_drink_id, badges, ordine) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 9999)");
        $stmt->bind_param("sssssssssssiisss", 
            $input['sezione'], $input['categoria'], $input['nome'], $input['sottotitolo'], 
            $input['descrizione'], $input['prezzo_json'], $input['immagine_url'], $input['allergeni'],
            $input['scheda_tecnica'], $input['abbinamenti'], $input['indicatore_colore'], $input['mostra_modale'], $input['mostra_colore'], $traduzioni, $linked_drink_id, $badges
        );
        if($stmt->execute()) { rigeneraMenuJson($conn); echo json_encode(["success" => true]); } 
        else echo json_encode(["success" => false, "message" => $conn->error]);
        break;

    case 'update':
        if (!$isAdmin) exit;
        $traduzioni = isset($input['traduzioni']) ? $input['traduzioni'] : null;
        if(is_array($traduzioni)) $traduzioni = json_encode($traduzioni);

        $linked_drink_id = null;
        if (isset($input['linked_drink_id']) && $input['linked_drink_id'] !== '') {
            $linked_drink_id = is_array($input['linked_drink_id']) ? implode(',', $input['linked_drink_id']) : $input['linked_drink_id'];
        }

        $badges = null;
        if (isset($input['badges'])) {
            $badges = is_array($input['badges']) ? json_encode($input['badges']) : $input['badges'];
        }

        $stmt = $conn->prepare("UPDATE menu_items SET sezione=?, categoria=?, nome=?, sottotitolo=?, descrizione=?, prezzo_json=?, immagine_url=?, allergeni=?, scheda_tecnica=?, abbinamenti=?, indicatore_colore=?, mostra_modale=?, mostra_colore=?, traduzioni=?, linked_drink_id=?, badges=? WHERE id=?");
        $stmt->bind_param("sssssssssssiisssi", 
            $input['sezione'], $input['categoria'], $input['nome'], $input['sottotitolo'], 
            $input['descrizione'], $input['prezzo_json'], $input['immagine_url'], $input['allergeni'],
            $input['scheda_tecnica'], $input['abbinamenti'], $input['indicatore_colore'], $input['mostra_modale'], $input['mostra_colore'], $traduzioni, $linked_drink_id, $badges,
            $input['id']
        );
        if($stmt->execute()) { rigeneraMenuJson($conn); echo json_encode(["success" => true]); }
        else echo json_encode(["success" => false, "message" => $conn->error]);
        break;

    case 'reorder_items':
        if (!$isAdmin) exit;
        $ids = $input['ids'];
        if (is_array($ids)) {
            $stmt = $conn->prepare("UPDATE menu_items SET ordine = ? WHERE id = ?");
            foreach ($ids as $index => $id) {
                $newOrder = ($index + 1) * 10;
                $stmt->bind_param("ii", $newOrder, $id);
                $stmt->execute();
            }
            rigeneraMenuJson($conn); 
            echo json_encode(["success" => true]);
        } else echo json_encode(["success" => false]);
        break;

    case 'toggle_visibility':
        if (!$isAdmin) exit;
        $id = intval($input['id']);
        $conn->query("UPDATE menu_items SET visibile = NOT visibile WHERE id = $id");
        rigeneraMenuJson($conn); 
        echo json_encode(["success" => true]);
        break;

    case 'toggle_soldout':
        if (!$isAdmin) exit;
        $id = intval($input['id']);
        $conn->query("UPDATE menu_items SET sold_out = NOT sold_out WHERE id = $id");
        rigeneraMenuJson($conn); 
        echo json_encode(["success" => true]);
        break;

    case 'delete':
        if (!$isAdmin) exit;
        $stmt = $conn->prepare("DELETE FROM menu_items WHERE id = ?");
        $stmt->bind_param("i", $input['id']);
        if($stmt->execute()) { rigeneraMenuJson($conn); echo json_encode(["success" => true]); }
        else echo json_encode(["success" => false, "message" => $conn->error]);
        break;
}
?>
