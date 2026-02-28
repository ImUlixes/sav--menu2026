<?php
// Avvio la sessione PHP (Deve essere chiamato prima di qualsiasi output)
session_start();

// Include le costanti e il DB
require_once __DIR__ . '/config.php';

// Auth Check (Controllo generico dello stato amministratore)
$isAdmin = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// =================================================================
// GESTIONE AZIONI DI AUTENTICAZIONE E CSRF
// =================================================================

// Genera un CSRF Token se non esiste
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if ($action === 'login') {
    $pass_sent = isset($input['password']) ? $input['password'] : '';
    global $admin_pass; // Viene da config.php
    
    if ($pass_sent === $admin_pass) {
        $_SESSION['admin_logged_in'] = true;
        echo json_encode(["success" => true, "message" => "Login effettuato", "csrf_token" => $csrf_token]);
    } else {
        echo json_encode(["success" => false, "message" => "Password errata"]);
    }
    exit;
}

if ($action === 'logout') {
    session_destroy();
    echo json_encode(["success" => true]);
    exit;
}

if ($action === 'check_auth') {
    echo json_encode(["is_admin" => $isAdmin, "csrf_token" => $isAdmin ? $csrf_token : null]);
    exit;
}

// =================================================================
// CONTROLLO PERMESSI GLOBALE (ACL)
// =================================================================
// Tutte le azioni pubbliche consentite a utenti non loggati
$public_actions = ['read', 'get_categories', 'track_view', 'get_hero_images', 'track_action', 'get_badges'];

// Se l'azione non è pubblica e l'utente non è admin, viene bloccato.
// IMPORTANTE: Le API esposte non includono le azioni di autenticazione stesse, 
// per le quali usciamo esplicitamente (exit) nei blocchi if sopra.
if (!in_array($action, $public_actions) && !$isAdmin) {
    echo json_encode(["success" => false, "message" => "Sessione scaduta o accesso negato.", "code" => "AUTH_ERROR"]);
    exit;
}

// -----------------------------------------------------------------
// CSRF VALIDATION PER AZIONI PROTETTE
// -----------------------------------------------------------------
// Tutte le azioni non pubbliche che alterano lo stato necessitano del token CSRF
if (!in_array($action, $public_actions)) {
    $headers = getallheaders();
    $provided_token = isset($headers['X-CSRF-Token']) ? $headers['X-CSRF-Token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');

    if (empty($provided_token) || !hash_equals($_SESSION['csrf_token'], $provided_token)) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "CSRF Token mancante o non valido. Ricarica la pagina.", "code" => "CSRF_ERROR"]);
        exit;
    }
}

?>
