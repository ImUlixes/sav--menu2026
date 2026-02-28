<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// Tutte le azioni media richiedono l'autenticazione admin (gestito da auth.php)

if ($action === 'upload') {
    if (!isset($_FILES['file'])) { 
        echo json_encode(["success" => false, "message" => "Nessun file"]); 
        exit; 
    }
    
    $file = $_FILES['file'];
    $uploadDir = '../assets/img/uploads/'; // Aggiustiamo il path relativo visto che siamo in /api
    if (!file_exists($uploadDir)) { 
        mkdir($uploadDir, 0755, true); 
    }
    
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];
    
    if (!in_array($mime, $allowed)) { 
        echo json_encode(["success" => false, "message" => "Formato non valido"]); 
        exit; 
    }
    
    $filename = uniqid('img_') . '.webp';
    $targetFile = $uploadDir . $filename;
    
    list($width, $height) = getimagesize($file['tmp_name']);
    $newWidth = 800; 
    $newHeight = ($height / $width) * $newWidth;
    
    if ($width <= $newWidth) { 
        $newWidth = $width; 
        $newHeight = $height; 
    }
    
    $thumb = imagecreatetruecolor($newWidth, $newHeight);
    switch ($mime) {
        case 'image/jpeg': $source = imagecreatefromjpeg($file['tmp_name']); break;
        case 'image/png': $source = imagecreatefrompng($file['tmp_name']); break;
        case 'image/webp': $source = imagecreatefromwebp($file['tmp_name']); break;
    }
    
    imagealphablending($thumb, false); 
    imagesavealpha($thumb, true);
    imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    
    if (imagewebp($thumb, $targetFile, 80)) {
        // Ritorna il path relativo come se fosse stato caricato dalla root (per il DB)
        echo json_encode(["success" => true, "url" => 'assets/img/uploads/' . $filename]);
    } else {
        echo json_encode(["success" => false]);
    }
    
    imagedestroy($thumb); 
    imagedestroy($source);
    exit;
}

if ($action === 'batch_convert_webp') {
    global $conn;
    require_once __DIR__ . '/menu_controller.php'; // Serve rigeneraMenuJson
    
    $uploadDir = '../assets/img/uploads/';
    if (!file_exists($uploadDir)) { 
        echo json_encode(["success" => false, "message" => "Directory non trovata", "converted" => 0]); 
        exit; 
    }
    
    $files = glob($uploadDir . "*.{jpg,jpeg,png}", GLOB_BRACE);
    $convertedCount = 0;
    $errors = [];

    foreach ($files as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $filenameWithoutExt = pathinfo($file, PATHINFO_FILENAME);
        $newTarget = $uploadDir . $filenameWithoutExt . '.webp';
        
        list($width, $height) = getimagesize($file);
        if(!$width || !$height) continue;
        
        $thumb = imagecreatetruecolor($width, $height);
        imagealphablending($thumb, false); imagesavealpha($thumb, true);
        
        $source = null;
        if ($ext === 'jpg' || $ext === 'jpeg') {
            $source = @imagecreatefromjpeg($file);
        } else if ($ext === 'png') {
            $source = @imagecreatefrompng($file);
        }

        if ($source !== false && $source !== null) {
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $width, $height, $width, $height);
            if (imagewebp($thumb, $newTarget, 80)) {
                // Update Database (replace old extension with .webp in DB)
                // Usiamo il basename perché i path nel DB sono relativi ("assets/img/uploads/...")
                $oldUrlPattern = "%" . basename($file) . "%";
                $newTargetRelativeDB = 'assets/img/uploads/' . $filenameWithoutExt . '.webp'; 
                
                $updateSql = "UPDATE menu_items SET immagine_url = REPLACE(immagine_url, ?, ?) WHERE immagine_url LIKE ?";
                $stmt = $conn->prepare($updateSql);
                $oldBase = basename($file);
                $newBase = basename($newTarget);
                $stmt->bind_param("sss", $oldBase, $newBase, $oldUrlPattern);
                $stmt->execute();
                
                // Unlink the old heavy file
                @unlink($file);
                $convertedCount++;
            } else {
                $errors[] = "Convert fallita per " . basename($file);
            }
            imagedestroy($thumb);
            imagedestroy($source);
        }
    }
    
    if($convertedCount > 0) rigeneraMenuJson($conn);
    
    echo json_encode([
        "success" => true, 
        "message" => "Ottimizzazione completata.", 
        "converted" => $convertedCount,
        "errors" => $errors
    ]);
    exit;
}

// =================================================================
// INTEGRAZIONE API GOOGLE TRANSLATE
// =================================================================
if ($action === 'translate') {
    global $input;
    $text = isset($input['text']) ? $input['text'] : '';
    $sourceLang = 'it';
    $targetLangs = ['en', 'de', 'es', 'fr'];
    $apiKey = 'SUA_API_KEY_QUI'; // TODO: Idealmente in config o variables d'ambiente
    
    $translations = [];
    
    if (empty($text) || !$apiKey) {
        echo json_encode(["success" => false, "message" => "Testo mancante o API non configurata."]);
        exit;
    }
    
    $url = "https://translation.googleapis.com/language/translate/v2?key=" . $apiKey;
    
    // ... Implementazione Google API (incompleta volutamente da originale, o la lasciamo finta per ora) ...
    // Il cliente nel codice originale sembrava non aver completato la chiamata curl (manca l'invio HTTP e il parsing JSON).
    // Riportiamo lo skeleton originale se voleva implementarla in futuro:
    /*
    $data = [
        'q' => $text,
        'source' => $sourceLang,
        'format' => 'text'
    ];
    */
    echo json_encode(["success" => false, "message" => "Google Translate API not fully configured."]);
    exit;
}
?>
