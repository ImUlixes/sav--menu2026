<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// =================================================================
// ESECUZIONE AZIONI CRUD BADGES
// =================================================================

switch ($action) {

    case 'get_badges':
        $sql = "SELECT * FROM product_badges ORDER BY id DESC";
        $result = $conn->query($sql);
        $data = [];
        if($result) {
            while($row = $result->fetch_assoc()) { 
                $data[] = $row; 
            }
        }
        echo json_encode($data);
        break;

    case 'add_badge':
        // Solo amministratori
        if (!$isAdmin) exit;
        
        $label = $input['label'] ?? '';
        $color = $input['color'] ?? '#b38b45';
        $icon = $input['icon'] ?? 'bi-star-fill';
        $text_color = $input['text_color'] ?? '#ffffff';
        $icon_color = $input['icon_color'] ?? '#ffffff';
        
        if (empty($label)) {
             echo json_encode(["success" => false, "message" => "Etichetta vuota"]);
             exit;
        }

        $stmt = $conn->prepare("INSERT INTO product_badges (label, color, icon, text_color, icon_color) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $label, $color, $icon, $text_color, $icon_color);
        
        if($stmt->execute()) { 
            echo json_encode(["success" => true]); 
        } else {
            echo json_encode(["success" => false, "message" => $conn->error]);
        }
        break;

    case 'edit_badge':
        if (!$isAdmin) exit;
        
        $id = intval($input['id'] ?? 0);
        $label = $input['label'] ?? '';
        $color = $input['color'] ?? '#b38b45';
        $icon = $input['icon'] ?? 'bi-star-fill';
        $text_color = $input['text_color'] ?? '#ffffff';
        $icon_color = $input['icon_color'] ?? '#ffffff';
        
        if ($id <= 0 || empty($label)) {
             echo json_encode(["success" => false, "message" => "ID o Etichetta mancanti"]);
             exit;
        }

        $stmt = $conn->prepare("UPDATE product_badges SET label=?, color=?, icon=?, text_color=?, icon_color=? WHERE id=?");
        $stmt->bind_param("sssssi", $label, $color, $icon, $text_color, $icon_color, $id);
        
        if($stmt->execute()) { 
            echo json_encode(["success" => true]); 
        } else {
            echo json_encode(["success" => false, "message" => $conn->error]);
        }
        break;

    case 'delete_badge':
        // Solo amministratori
        if (!$isAdmin) exit;
        $id = intval($input['id']);
        
        $stmt = $conn->prepare("DELETE FROM product_badges WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if($stmt->execute()) { 
            echo json_encode(["success" => true]); 
        } else {
            echo json_encode(["success" => false, "message" => $conn->error]);
        }
        break;

    case 'upload_badge_icon':
        if (!$isAdmin) exit;
        
        if (!isset($_FILES['badge_icon']) || $_FILES['badge_icon']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(["success" => false, "message" => "Errore nell'upload del file."]);
            exit;
        }

        $file = $_FILES['badge_icon'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'];
        
        // Controllo peso massimo (es. 2MB)
        if ($file['size'] > 2 * 1024 * 1024) {
            echo json_encode(["success" => false, "message" => "Il file è troppo grande. Massimo 2MB."]);
            exit;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, $allowedTypes)) {
            echo json_encode(["success" => false, "message" => "Formato file non supportato. (Solo PNG, JPG, WEBP, SVG)"]);
            exit;
        }

        $uploadDir = __DIR__ . '/../uploads/badges/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $timestamp = time();
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '', pathinfo($file['name'], PATHINFO_FILENAME));
        
        // Se è SVG, salviamo direttamente il file originale
        if ($mime === 'image/svg+xml' || $ext === 'svg') {
            $newFilename = $safeName . '_' . $timestamp . '.svg';
            $destPath = $uploadDir . $newFilename;
            
            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                echo json_encode([
                    "success" => true,
                    "url" => 'uploads/badges/' . $newFilename
                ]);
            } else {
                echo json_encode(["success" => false, "message" => "Impossibile salvare il file SVG."]);
            }
        } else {
            // È un'immagine raster (JPG/PNG/WEBP): usiamo GD per ottimizzarla e salvarla in WEBP
            $newFilename = $safeName . '_' . $timestamp . '.webp';
            $destPath = $uploadDir . $newFilename;
            
            $sourceImg = null;
            if ($mime === 'image/jpeg') {
                $sourceImg = @imagecreatefromjpeg($file['tmp_name']);
            } elseif ($mime === 'image/png') {
                $sourceImg = @imagecreatefrompng($file['tmp_name']);
            } elseif ($mime === 'image/webp') {
                $sourceImg = @imagecreatefromwebp($file['tmp_name']);
            }
            
            if (!$sourceImg) {
                echo json_encode(["success" => false, "message" => "Errore nella lettura dell'immagine."]);
                exit;
            }
            
            $origWidth = imagesx($sourceImg);
            $origHeight = imagesy($sourceImg);
            
            // Ridimensioniamo se è più grande di 300x300 pixel, essendo un'icona badge
            $maxWidth = 300;
            $maxHeight = 300;
            
            if ($origWidth > $maxWidth || $origHeight > $maxHeight) {
                $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight);
                $newWidth = (int)($origWidth * $ratio);
                $newHeight = (int)($origHeight * $ratio);
                
                $resizedImg = imagecreatetruecolor($newWidth, $newHeight);
                
                // Gestione trasparenza per PNG e WEBP
                imagealphablending($resizedImg, false);
                imagesavealpha($resizedImg, true);
                $transparent = imagecolorallocatealpha($resizedImg, 255, 255, 255, 127);
                imagefilledrectangle($resizedImg, 0, 0, $newWidth, $newHeight, $transparent);
                
                imagecopyresampled($resizedImg, $sourceImg, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
                
                // Salviamo la nuova immagine in WEBP (qualità 85)
                $success = imagewebp($resizedImg, $destPath, 85);
                imagedestroy($resizedImg);
            } else {
                // Se le dimensioni vanno già bene, salviamo solo in WEBP preservando se possibile la trasparenza
                $newImg = imagecreatetruecolor($origWidth, $origHeight);
                imagealphablending($newImg, false);
                imagesavealpha($newImg, true);
                $transparent = imagecolorallocatealpha($newImg, 255, 255, 255, 127);
                imagefilledrectangle($newImg, 0, 0, $origWidth, $origHeight, $transparent);
                imagecopy($newImg, $sourceImg, 0, 0, 0, 0, $origWidth, $origHeight);
                
                $success = imagewebp($newImg, $destPath, 85);
                imagedestroy($newImg);
            }
            
            imagedestroy($sourceImg);
            
            if ($success) {
                echo json_encode([
                    "success" => true,
                    "url" => 'uploads/badges/' . $newFilename
                ]);
            } else {
                echo json_encode(["success" => false, "message" => "Errore durante il salvataggio dell'immagine ottimizzata."]);
            }
        }
        break;

    case 'get_uploaded_icons':
        // Restituisce la lista delle icone personalizzate già caricate
        $uploadDir = __DIR__ . '/../uploads/badges/';
        $icons = [];
        
        if (is_dir($uploadDir)) {
            $files = array_diff(scandir($uploadDir), array('..', '.'));
            foreach ($files as $file) {
                if (is_file($uploadDir . '/' . $file)) {
                    // Controlliamo che l'estensione sia un'immagine supportata
                    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'])) {
                        $icons[] = 'uploads/badges/' . $file;
                    }
                }
            }
        }
        
        // Ordiniamo l'array (opzionale, per avere i più recenti in base al nome se contiene timestamp)
        rsort($icons);
        
        echo json_encode(["success" => true, "icons" => $icons]);
        break;
}
?>
