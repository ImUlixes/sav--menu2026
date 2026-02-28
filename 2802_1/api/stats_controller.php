<?php
// Include le dipendenze
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// Sicurezza: `track_view` è permessa a tutti (public_actions in auth.php)
// `get_stats` richiede admin (gestito implicitamente da auth.php che blocca se non si è admin per le action non in public_actions)

if ($action === 'track_view') {
    $id = isset($input['id']) ? intval($input['id']) : 0;
    $is_soldout = isset($input['is_soldout']) ? intval($input['is_soldout']) : 0;
    $is_pairing = isset($input['is_pairing_click']) ? intval($input['is_pairing_click']) : 0;
    
    // Estrai Device dal User Agent
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
    $device_type = 'desktop';
    if (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false) {
        $device_type = 'mobile';
    }
    if (strpos($ua, 'tablet') !== false || strpos($ua, 'ipad') !== false) {
        $device_type = 'tablet';
    }

    if($id > 0) {
        global $conn;
        // Logica legacy (Manteniamo aggregato per retrocompatibilità)
        $sql_legacy = "INSERT INTO menu_stats (product_id, click_date, clicks) VALUES (?, CURDATE(), 1) 
                ON DUPLICATE KEY UPDATE clicks = clicks + 1";
        $stmt_leg = $conn->prepare($sql_legacy);
        $stmt_leg->bind_param("i", $id);
        $stmt_leg->execute();

        // Nuova logica granulare
        $sql = "INSERT INTO menu_clicks_log (product_id, click_time, device_type, is_soldout, is_pairing_click) 
                VALUES (?, NOW(), ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isii", $id, $device_type, $is_soldout, $is_pairing);
        $stmt->execute();
    }
    echo json_encode(["success" => true]);
    exit;
}

if ($action === 'track_action') {
    $action_name = isset($input['action_name']) ? $conn->real_escape_string($input['action_name']) : '';
    
    // Estrai Device dal User Agent
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower($_SERVER['HTTP_USER_AGENT']) : '';
    $device_type = 'desktop';
    if (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false) {
        $device_type = 'mobile';
    }
    if (strpos($ua, 'tablet') !== false || strpos($ua, 'ipad') !== false) {
        $device_type = 'tablet';
    }

    if(!empty($action_name)) {
        global $conn;
        $sql = "INSERT INTO action_clicks_log (action_name, click_time, device_type) VALUES (?, NOW(), ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $action_name, $device_type);
        $stmt->execute();
    }
    echo json_encode(["success" => true]);
    exit;
}

if ($action === 'get_stats') {
    $days = isset($input['days']) ? intval($input['days']) : 30; // Default a 30 giorni
    $start_date = isset($input['start_date']) ? $conn->real_escape_string($input['start_date']) : null;
    $end_date = isset($input['end_date']) ? $conn->real_escape_string($input['end_date']) : null;
    
    $whereClauseS = ""; $whereClause = ""; $whereClauseLog = ""; $actionWhereLog = "";
    $pastWhereS = ""; // Per calcolo trend vs periodo precedente
    
    if ($start_date && $end_date) {
        $whereClauseS = "WHERE s.click_date >= '$start_date' AND s.click_date <= '$end_date'";
        $whereClause = "WHERE click_date >= '$start_date' AND click_date <= '$end_date'";
        $whereClauseLog = "WHERE DATE(click_time) >= '$start_date' AND DATE(click_time) <= '$end_date'";
        $whereClauseArchive = "WHERE click_date >= '$start_date' AND click_date <= '$end_date'";
        $actionWhereLog = "WHERE DATE(click_time) >= '$start_date' AND DATE(click_time) <= '$end_date'";
        
        // Per il lasso temporale customizato, prendiamo lo stesso intervallo prima
        $diff = (strtotime($end_date) - strtotime($start_date)) / (60 * 60 * 24);
        $past_start = date('Y-m-d', strtotime("$start_date - " . ($diff + 1) . " days"));
        $past_end = date('Y-m-d', strtotime("$start_date - 1 day"));
        $pastWhereS = "WHERE click_date >= '$past_start' AND click_date <= '$past_end'";
        
        $days = -1; // Flag custom range
    } else if ($days > 0) {
        $whereClauseS = "WHERE s.click_date >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        $whereClause = "WHERE click_date >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        $whereClauseLog = "WHERE click_time >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        $whereClauseArchive = "WHERE click_date >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        $actionWhereLog = "WHERE click_time >= DATE_SUB(CURDATE(), INTERVAL $days DAY)";
        
        // Trend precedente
        $pastWhereS = "WHERE click_date >= DATE_SUB(CURDATE(), INTERVAL " . ($days * 2) . " DAY) AND click_date < DATE_SUB(CURDATE(), INTERVAL $days DAY)";
    }

    // Costruiamo una Common Table Expression (o Subquery derivata se MySQL vecchia) per fondere i log live con l'archivio.
    // Usiamo una subquery per la massima compatibilità con MySQL 5.7+
    $unifiedLogQuery = "
        SELECT product_id, click_time as interaction_time, device_type, is_soldout, is_pairing_click, 1 as clicks_weight
        FROM menu_clicks_log
        $whereClauseLog
        UNION ALL
        SELECT product_id, CONCAT(click_date, ' ', LPAD(click_hour, 2, '0'), ':00:00') as interaction_time, device_type, is_soldout, is_pairing_click, total_clicks as clicks_weight
        FROM menu_clicks_daily_summary
        $whereClauseArchive
    ";

    $data = [
        'overview' => ['today' => 0, 'week' => 0, 'month' => 0, 'custom' => 0],
        'trend_pct' => ['custom' => 0], // Percentuale di crescita vs periodo precedente
        'missed_opportunities' => 0, // Click su articoli sold out
        'devices' => ['desktop' => 0, 'mobile' => 0, 'tablet' => 0],
        'hourly_trend' => [],
        'top_pairings' => [],
        'top_products' => [],
        'top_categories' => [],
        'daily_trend' => [],
        'filter_days' => $days,
        'start_date' => $start_date,
        'end_date' => $end_date
    ];

    global $conn;

    // 1. Overview (Totali fissi)
    $overviewQuery = "SELECT 
        SUM(CASE WHEN click_date = CURDATE() THEN clicks ELSE 0 END) as click_oggi,
        SUM(CASE WHEN click_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN clicks ELSE 0 END) as click_settimana,
        SUM(CASE WHEN click_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN clicks ELSE 0 END) as click_mese
        FROM menu_stats";
    $resOverview = $conn->query($overviewQuery);
    if($resOverview && $row = $resOverview->fetch_assoc()) {
        $data['overview']['today'] = intval($row['click_oggi']);
        $data['overview']['week'] = intval($row['click_settimana']);
        $data['overview']['month'] = intval($row['click_mese']);
    }
    
    // Overview Filtro Corrente e Precedente (Per Calcolo Trend %)
    $currentSumQuery = "SELECT SUM(clicks) as total FROM menu_stats " . ($days == -1 ? $whereClause : $whereClause);
    $resCurrSum = $conn->query($currentSumQuery);
    $currSum = ($resCurrSum && $row = $resCurrSum->fetch_assoc()) ? intval($row['total']) : 0;
    $data['overview']['custom'] = $currSum;
    
    if ($pastWhereS !== "") {
        $pastSumQuery = "SELECT SUM(clicks) as total FROM menu_stats $pastWhereS";
        $resPastSum = $conn->query($pastSumQuery);
        $pastSum = ($resPastSum && $row = $resPastSum->fetch_assoc()) ? intval($row['total']) : 0;
        
        if ($pastSum > 0) {
            // formula crescita ((V2 - V1) / V1) * 100
            $data['trend_pct']['custom'] = round((($currSum - $pastSum) / $pastSum) * 100, 1);
        } else {
            $data['trend_pct']['custom'] = ($currSum > 0) ? 100 : 0; // Se prima era 0 e ora > 0, consideriamo +100%
        }
    }

    // 2. Top Products (Legacy/Accurate)
    $topProdQuery = "SELECT m.nome, SUM(s.clicks) as total 
            FROM menu_stats s JOIN menu_items m ON s.product_id = m.id 
            $whereClauseS GROUP BY s.product_id ORDER BY total DESC LIMIT 20";
    $resTopProd = $conn->query($topProdQuery);
    if($resTopProd) { while($row = $resTopProd->fetch_assoc()) $data['top_products'][] = $row; }

    // 3. Top Categories (Legacy/Accurate)
    $topCatQuery = "SELECT m.categoria, SUM(s.clicks) as total 
            FROM menu_stats s JOIN menu_items m ON s.product_id = m.id 
            $whereClauseS GROUP BY m.categoria ORDER BY total DESC LIMIT 10";
    $resTopCat = $conn->query($topCatQuery);
    if($resTopCat) {
        while($row = $resTopCat->fetch_assoc()) {
            $catName = str_replace('-', ' ', strtoupper($row['categoria']));
            $data['top_categories'][] = ['nome' => $catName, 'total' => intval($row['total'])];
        }
    }

    // 4. Daily Trend
    $trendQuery = "SELECT click_date as data, SUM(clicks) as total FROM menu_stats $whereClause GROUP BY click_date ORDER BY click_date ASC";
    $resTrend = $conn->query($trendQuery);
    if($resTrend) {
        while($row = $resTrend->fetch_assoc()) {
            $dateObj = new DateTime($row['data']);
            $data['daily_trend'][] = ['date' => $dateObj->format('d/m'), 'clicks' => intval($row['total'])];
        }
    }
    
    // ----------------------------------------------------
    // NUOVE ANALITICHE GRANULARI (FUSE TRA LIVE & ARCHIVE)
    // ----------------------------------------------------
    
    // A. Missed Opportunities (Sold-Out)
    $soldoutQuery = "SELECT SUM(clicks_weight) as missed FROM ($unifiedLogQuery) as u WHERE u.is_soldout = 1";
    $resSoldout = $conn->query($soldoutQuery);
    if ($resSoldout && $row = $resSoldout->fetch_assoc()) {
        $data['missed_opportunities'] = intval($row['missed']);
    } else if ($conn->error) {
        error_log("DB Err Soldout: " . $conn->error);
    }
    
    // B. Device Types
    $deviceQuery = "SELECT u.device_type, SUM(u.clicks_weight) as amount FROM ($unifiedLogQuery) as u GROUP BY u.device_type";
    $resDevice = $conn->query($deviceQuery);
    if ($resDevice) {
        while($row = $resDevice->fetch_assoc()) {
            $dt = strtolower($row['device_type']);
            if (isset($data['devices'][$dt])) $data['devices'][$dt] = intval($row['amount']);
        }
    } else if ($conn->error) {
        error_log("DB Err Device: " . $conn->error);
    }
    
    // C. Hourly Heatmap
    $hourlyQuery = "SELECT HOUR(u.interaction_time) as h, SUM(u.clicks_weight) as amount FROM ($unifiedLogQuery) as u GROUP BY h ORDER BY h ASC";
    for ($i=0; $i<24; $i++) { $data['hourly_trend'][$i] = 0; } // Inizializza tutto a 0
    $resHourly = $conn->query($hourlyQuery);
    if ($resHourly) {
        while($row = $resHourly->fetch_assoc()) {
            $data['hourly_trend'][intval($row['h'])] = intval($row['amount']);
        }
    } else if ($conn->error) {
        error_log("DB Err Hourly: " . $conn->error);
    }
    
    // D. Top Pairings
    $pairingQuery = "SELECT m.nome, SUM(u.clicks_weight) as total 
            FROM ($unifiedLogQuery) as u JOIN menu_items m ON u.product_id = m.id 
            WHERE u.is_pairing_click = 1
            GROUP BY u.product_id ORDER BY total DESC LIMIT 10";
    $resPairing = $conn->query($pairingQuery);
    if ($resPairing) {
        while($row = $resPairing->fetch_assoc()) {
            $data['top_pairings'][] = ['nome' => $row['nome'], 'total' => intval($row['total'])];
        }
    }

    // E. Action Clicks (Reviews, Mails, etc.)
    $data['action_clicks'] = [];
    $actionQuery = "SELECT action_name, COUNT(*) as total FROM action_clicks_log $actionWhereLog GROUP BY action_name ORDER BY total DESC";
    $resAction = $conn->query($actionQuery);
    if ($resAction) {
        while($row = $resAction->fetch_assoc()) {
            $data['action_clicks'][] = ['action_name' => $row['action_name'], 'total' => intval($row['total'])];
        }
    }

    echo json_encode($data);
    exit;
}
?>
