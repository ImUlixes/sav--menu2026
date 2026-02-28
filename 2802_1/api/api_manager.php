<?php
// =================================================================
// MAIN API ROUTER
// =================================================================
//
// Questo file funge da "Front Controller" per preservare gli
// endpoint del frontend e dell'admin senza rompere i vecchi link.
// Delega la logica effettiva ai vari controller modulari contenuti 
// nella directory /api/
//

// 1. Configurazioni base (headers, CORS, DB) & Parsing Input
require_once __DIR__ . '/config.php';

// 2. Controllo Autenticazione & ACL (Sessioni e Permessi)
require_once __DIR__ . '/auth.php';

// 3. Routing dinamico verso i Controller specifici in base all'Azione
switch ($action) {
    
    // Auth Controller (Gestiti direttamente dentro auth.php in cima, 
    // ma li listiamo per chiarezza della documentazione API)
    case 'login':
    case 'logout':
    case 'check_auth':
        // Logica eseguita in api/auth.php
        break;

    // Menu Controller
    case 'read':
    case 'get_categories':
    case 'cat_add':
    case 'cat_update':
    case 'cat_delete':
    case 'cat_reorder':
    case 'add':
    case 'update':
    case 'delete':
    case 'reorder_items':
    case 'toggle_visibility':
    case 'toggle_soldout':
        require_once __DIR__ . '/menu_controller.php';
        break;

    // Hero Controller
    case 'get_hero_images':
    case 'add_hero_image':
    case 'toggle_hero_image':
    case 'delete_hero_image':
        require_once __DIR__ . '/hero_controller.php';
        break;

    // Badge Controller
    case 'get_badges':
    case 'add_badge':
    case 'edit_badge':
    case 'delete_badge':
    case 'upload_badge_icon':
    case 'get_uploaded_icons':
        require_once __DIR__ . '/badge_controller.php';
        break;

    // Stats Controller
    case 'track_view':
    case 'track_action':
    case 'get_stats':
        require_once __DIR__ . '/stats_controller.php';
        break;

    // Media & External Services Controller
    case 'upload':
    case 'batch_convert_webp':
    case 'translate':
        require_once __DIR__ . '/media_controller.php';
        break;

    default:
        echo json_encode(["success" => false, "message" => "Azione non riconosciuta: " . htmlspecialchars($action)]);
        break;
}

// Chiusura connessione database aperta in config.php
if (isset($conn)) {
    $conn->close();
}
?>