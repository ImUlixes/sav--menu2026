<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// =================================================================
// FUNZIONE DI CACHING (JSON)
// =================================================================
function rigeneraHeroJson($conn) {
    // Esporta solo le immagini visibili ordinate per tipo
    $sql = "SELECT id, url, tipo FROM hero_images WHERE visibile = 1 ORDER BY id DESC";
    $result = $conn->query($sql);
    
    $data = [
        "desktop" => [],
        "mobile" => []
    ];
    
    if ($result) {
        while($row = $result->fetch_assoc()) {
            if ($row['tipo'] === 'mobile') {
                $data['mobile'][] = $row['url'];
            } else {
                $data['desktop'][] = $row['url'];
            }
        }
    }
    
    file_put_contents(__DIR__ . '/../hero.json', json_encode($data));
}

// =================================================================
// ESECUZIONE AZIONI CRUD
// =================================================================

switch ($action) {

    case 'get_hero_images':
        if (!$isAdmin) {
             // Lettura pubblica fallback se serve, ma idealmente usiamo json
             echo json_encode(["success" => false, "message" => "Unauthorized"]);
             exit;
        }
        $sql = "SELECT * FROM hero_images ORDER BY tipo ASC, id DESC";
        $result = $conn->query($sql);
        $data = [];
        if($result) {
            while($row = $result->fetch_assoc()) { 
                $data[] = $row; 
            }
        }
        echo json_encode($data);
        break;

    case 'add_hero_image':
        if (!$isAdmin) exit;
        
        $url = $input['url'] ?? '';
        $tipo = $input['tipo'] ?? 'desktop'; // desktop o mobile
        
        if (empty($url)) {
             echo json_encode(["success" => false, "message" => "URL vuoto"]);
             exit;
        }

        $stmt = $conn->prepare("INSERT INTO hero_images (url, tipo, visibile) VALUES (?, ?, 1)");
        $stmt->bind_param("ss", $url, $tipo);
        
        if($stmt->execute()) { 
            rigeneraHeroJson($conn); 
            echo json_encode(["success" => true]); 
        } else {
            echo json_encode(["success" => false, "message" => $conn->error]);
        }
        break;

    case 'toggle_hero_image':
        if (!$isAdmin) exit;
        $id = intval($input['id']);
        
        $conn->query("UPDATE hero_images SET visibile = NOT visibile WHERE id = $id");
        rigeneraHeroJson($conn); 
        
        echo json_encode(["success" => true]);
        break;

    case 'delete_hero_image':
        if (!$isAdmin) exit;
        $id = intval($input['id']);
        
        $stmt = $conn->prepare("DELETE FROM hero_images WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if($stmt->execute()) { 
            rigeneraHeroJson($conn); 
            echo json_encode(["success" => true]); 
        } else {
            echo json_encode(["success" => false, "message" => $conn->error]);
        }
        break;
}
?>
