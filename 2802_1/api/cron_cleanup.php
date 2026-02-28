<?php
// =================================================================
// CRON SCRIPT: DATABASE CLEANUP E AGGREGAZIONE
// =================================================================
// Questo script condensa la logica granulare dei click in una 
// tabella riassuntiva giornaliera/oraria. Mantiene il DB
// leggero e performante nel lungo periodo.
// 
// Esecuzione consigliata da server: 1 volta a settimana/mese (es: 0 0 1 * * )

require_once __DIR__ . '/config.php';

// Sicurezza: lo script può essere eseguito o da riga di comando (CRON)
// o tramite chiamata web (aggiungendo controllo per evitare abusi pubblici, anche se solo sposta dati)
if (php_sapi_name() !== 'cli' && (!isset($_GET['token']) || $_GET['token'] !== 'savi_cron_secret_123')) {
    http_response_code(403);
    die("Accesso negato al Cron Job."); // Previene esecuzione casuale
}

global $conn;
$days_to_keep = 60; // Giorni di log "crudi" da mantenere in menu_clicks_log

// 1. Dichiariamo una query per accorpare i log vecchi di X giorni
// estraendone giorno, ora, attributi e conteggiandoli
$sql_aggregate = "
    SELECT 
        product_id, 
        DATE(click_time) as click_date, 
        HOUR(click_time) as click_hour, 
        device_type, 
        is_soldout, 
        is_pairing_click, 
        COUNT(*) as total_clicks
    FROM menu_clicks_log
    WHERE click_time < DATE_SUB(CURDATE(), INTERVAL $days_to_keep DAY)
    GROUP BY product_id, click_date, click_hour, device_type, is_soldout, is_pairing_click
";

$res = $conn->query($sql_aggregate);
$processed_rows = 0;
$archived_clicks = 0;

if ($res && $res->num_rows > 0) {
    // 2. Prepariamo lo statement di inserimento nella tabella riassuntiva (UPSERT per sicurezza)
    $stmt_insert = $conn->prepare("
        INSERT INTO menu_clicks_daily_summary 
            (product_id, click_date, click_hour, device_type, is_soldout, is_pairing_click, total_clicks) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE total_clicks = total_clicks + VALUES(total_clicks)
    ");

    while ($row = $res->fetch_assoc()) {
        $stmt_insert->bind_param(
            "isisiii",
            $row['product_id'],
            $row['click_date'],
            $row['click_hour'],
            $row['device_type'],
            $row['is_soldout'],
            $row['is_pairing_click'],
            $row['total_clicks']
        );
        $stmt_insert->execute();
        $processed_rows++;
        $archived_clicks += $row['total_clicks'];
    }

    // 3. Eliminazione sicura dei records archiviati
    // Viene fatto solo dopo che le metriche sono state travasate al sicuro
    $sql_delete = "DELETE FROM menu_clicks_log WHERE click_time < DATE_SUB(CURDATE(), INTERVAL $days_to_keep DAY)";
    $conn->query($sql_delete);
    
    // Riduci spazio DB dopo mass delete
    // $conn->query("OPTIMIZE TABLE menu_clicks_log"); // Optional ma consigliato su host dedicati
    
    echo "CRON OK: Archiviati $archived_clicks click da $processed_rows casistiche storiche uniche. Rimossi i record grezzi vecchi di $days_to_keep giorni.\n";
} else {
    echo "CRON SKIP: Nessun record più vecchio di $days_to_keep giorni trovato.\n";
}

$conn->close();
?>
