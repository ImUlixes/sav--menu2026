<?php
// =================================================================
// 1. CONFIGURAZIONE DATABASE & GLOBALS
// =================================================================
$host = 'localhost';
$user = 'saviconversano';       // Username Altervista
$password = '9JQ7UpFk9kt9';     // Password Database
$dbname = 'my_saviconversano';  // Nome Database
$admin_pass = 'savi9526!';      // Password Admin

// Configurazione Headers Generali
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Preflight CORS
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') { 
    http_response_code(200); 
    exit(); 
}

// =================================================================
// 2. CONNESSIONE AL DATABASE
// =================================================================
$conn = new mysqli($host, $user, $password, $dbname);
$conn->set_charset("utf8");

if ($conn->connect_error) { 
    die(json_encode(["success" => false, "message" => "DB Error: " . $conn->connect_error])); 
}

// =================================================================
// 3. CHECK & UPDATE SCHEMA IDEMPOTENTE
// =================================================================
// Aggiunge la colonna 'mostra_modale' se non esiste
$colCheck = $conn->query("SHOW COLUMNS FROM menu_items LIKE 'mostra_modale'");
if ($colCheck && $colCheck->num_rows == 0) {
    $conn->query("ALTER TABLE menu_items ADD COLUMN mostra_modale TINYINT(1) DEFAULT 1");
}

// CHECK & UPDATE SCHEMA (COLORE)
$colCheck2 = $conn->query("SHOW COLUMNS FROM menu_items LIKE 'mostra_colore'");
if ($colCheck2 && $colCheck2->num_rows == 0) {
    $conn->query("ALTER TABLE menu_items ADD COLUMN mostra_colore TINYINT(1) DEFAULT 1");
}

// CHECK & UPDATE SCHEMA (TRADUZIONI IN MULTILINGUA)
$colCheck3 = $conn->query("SHOW COLUMNS FROM menu_items LIKE 'traduzioni'");
if ($colCheck3 && $colCheck3->num_rows == 0) {
    $conn->query("ALTER TABLE menu_items ADD COLUMN traduzioni JSON DEFAULT NULL");
}

// CHECK & UPDATE SCHEMA (DRINK PAIRING) - ORA MULTIPLO (VARCHAR)
$colCheck4 = $conn->query("SHOW COLUMNS FROM menu_items LIKE 'linked_drink_id'");
if ($colCheck4 && $colCheck4->num_rows == 0) {
    $conn->query("ALTER TABLE menu_items ADD COLUMN linked_drink_id VARCHAR(255) DEFAULT NULL");
} else {
    // Se esiste già, assicuriamoci che sia VARCHAR e non INT
    $colData = $colCheck4->fetch_assoc();
    if (strpos(strtolower($colData['Type']), 'int') !== false) {
        $conn->query("ALTER TABLE menu_items MODIFY COLUMN linked_drink_id VARCHAR(255) DEFAULT NULL");
    }
}

// CHECK & UPDATE SCHEMA (NEW ADVANCED STATS TRACKING)
$conn->query("CREATE TABLE IF NOT EXISTS menu_clicks_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    click_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    device_type VARCHAR(20) DEFAULT 'desktop',
    is_soldout TINYINT(1) DEFAULT 0,
    is_pairing_click TINYINT(1) DEFAULT 0,
    INDEX idx_product (product_id),
    INDEX idx_time (click_time)
)");

// CHECK & UPDATE SCHEMA (ARCHIVED COMPRESSED DATA TIMELINES)
$conn->query("CREATE TABLE IF NOT EXISTS menu_clicks_daily_summary (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    click_date DATE NOT NULL,
    click_hour TINYINT(2) NOT NULL,
    device_type VARCHAR(20) DEFAULT 'desktop',
    is_soldout TINYINT(1) DEFAULT 0,
    is_pairing_click TINYINT(1) DEFAULT 0,
    total_clicks INT DEFAULT 0,
    UNIQUE KEY daily_group (product_id, click_date, click_hour, device_type, is_soldout, is_pairing_click)
)");

// CHECK & UPDATE SCHEMA (HERO IMAGES)
$conn->query("CREATE TABLE IF NOT EXISTS hero_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    url VARCHAR(255) NOT NULL,
    tipo ENUM('desktop', 'mobile') NOT NULL DEFAULT 'desktop',
    visibile TINYINT(1) DEFAULT 1
)");

// CHECK & UPDATE SCHEMA (ACTION CLICKS)
$conn->query("CREATE TABLE IF NOT EXISTS action_clicks_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    action_name VARCHAR(50) NOT NULL,
    click_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    device_type VARCHAR(20) DEFAULT 'desktop',
    INDEX idx_action (action_name),
    INDEX idx_time (click_time)
)");

// CHECK & UPDATE SCHEMA (PRODUCT BADGES)
$conn->query("CREATE TABLE IF NOT EXISTS product_badges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    color VARCHAR(20) DEFAULT '#b38b45',
    icon VARCHAR(255) DEFAULT 'bi-star-fill'
)");

// NEW COLUMNS FOR PRODUCT BADGES
$colCheckBadgeTextColors = $conn->query("SHOW COLUMNS FROM product_badges LIKE 'text_color'");
if ($colCheckBadgeTextColors && $colCheckBadgeTextColors->num_rows == 0) {
    $conn->query("ALTER TABLE product_badges ADD COLUMN text_color VARCHAR(20) DEFAULT '#ffffff'");
}
$colCheckBadgeIconColors = $conn->query("SHOW COLUMNS FROM product_badges LIKE 'icon_color'");
if ($colCheckBadgeIconColors && $colCheckBadgeIconColors->num_rows == 0) {
    $conn->query("ALTER TABLE product_badges ADD COLUMN icon_color VARCHAR(20) DEFAULT '#ffffff'");
}

// CHECK & UPDATE SCHEMA (MENU ITEMS BADGES)
$colCheckBadges = $conn->query("SHOW COLUMNS FROM menu_items LIKE 'badges'");
if ($colCheckBadges && $colCheckBadges->num_rows == 0) {
    $conn->query("ALTER TABLE menu_items ADD COLUMN badges JSON DEFAULT NULL");
}

// =================================================================
// 4. PARSING INPUT JSON/POST
// =================================================================
$inputJSON = json_decode(file_get_contents('php://input'), true);
$input = $inputJSON ? $inputJSON : $_POST;
$action = isset($input['action']) ? $input['action'] : (isset($_GET['action']) ? $_GET['action'] : 'read');

?>
