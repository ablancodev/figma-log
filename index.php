<?php
/**
 * Figma API POC - Descarga JSON y Screenshot de archivos Figma
 */

// Configuración
date_default_timezone_set('Europe/Madrid');
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Evitar cache del navegador
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Función para cargar variables del .env
function loadEnv($path = '.env') {
    if (!file_exists($path)) {
        return false;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Ignorar comentarios
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        // Parsear línea
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Remover comillas si las tiene
            $value = trim($value, '"\'');

            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }

    return true;
}

// Función para hacer llamadas a la API de Figma
function callFigmaAPI($endpoint, $accessToken) {
    $url = "https://api.figma.com/v1/" . ltrim($endpoint, '/');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-Figma-Token: ' . $accessToken
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['error' => $error, 'http_code' => $httpCode];
    }

    return [
        'data' => json_decode($response, true),
        'http_code' => $httpCode,
        'raw' => $response
    ];
}

// Función para descargar imagen desde URL
function downloadImage($url, $destPath, &$debugInfo = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_HEADER, true);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $error = curl_error($ch);
    curl_close($ch);

    $debugInfo['http_code'] = $httpCode;
    $debugInfo['content_type'] = $contentType;
    $debugInfo['error'] = $error;

    if ($error || $httpCode !== 200) {
        $debugInfo['response_preview'] = substr($response, 0, 500);
        return false;
    }

    // Separar headers y body
    $imageData = substr($response, $headerSize);
    $debugInfo['size'] = strlen($imageData);
    $debugInfo['first_bytes'] = bin2hex(substr($imageData, 0, 16));

    // Verificar que no sea un JSON de error (los primeros bytes)
    if (substr(trim($imageData), 0, 1) === '{') {
        $debugInfo['is_json'] = true;
        $debugInfo['json_content'] = json_decode($imageData, true);
        return false;
    }

    return file_put_contents($destPath, $imageData);
}

// Función para mostrar log en pantalla
function logMessage($message, $type = 'info') {
    $colors = [
        'info' => '#2196F3',
        'success' => '#4CAF50',
        'error' => '#F44336',
        'warning' => '#FF9800'
    ];

    $color = $colors[$type] ?? $colors['info'];
    $timestamp = date('Y-m-d H:i:s');

    echo "<div style='margin: 10px 0; padding: 10px; background: {$color}22; border-left: 4px solid {$color}; font-family: monospace;'>";
    echo "<strong style='color: {$color}'>[{$timestamp}]</strong> {$message}";
    echo "</div>";
}

// Inicio del script
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>Figma API POC - <?php echo date('H:i:s'); ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 900px;
            margin: 40px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        h1 {
            color: #333;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Figma API POC - Exportación de Archivos</h1>
        <p style="color: #666; font-size: 0.9em; margin-bottom: 20px;">
            Página cargada: <strong><?php echo date('Y-m-d H:i:s'); ?></strong> (timezone: <?php echo date_default_timezone_get(); ?>)
        </p>

<?php

// Mostrar timestamp de ejecución
$executionTime = date('Y-m-d H:i:s');
logMessage("=== INICIO DE EJECUCIÓN: {$executionTime} ===", 'info');

// Cargar variables de entorno
logMessage('Cargando configuración del archivo .env...', 'info');

if (!loadEnv('.env')) {
    logMessage('ERROR: No se encontró el archivo .env. Copia .env.example a .env y configúralo.', 'error');
    exit;
}

// Validar variables requeridas
$accessToken = $_ENV['FIGMA_ACCESS_TOKEN'] ?? '';
$fileKey = $_ENV['FIGMA_FILE_KEY'] ?? '';
$nodeId = $_ENV['FIGMA_NODE_ID'] ?? '';
$imageFormat = $_ENV['FIGMA_IMAGE_FORMAT'] ?? 'png';
$imageScale = $_ENV['FIGMA_IMAGE_SCALE'] ?? '1';

if (empty($accessToken) || $accessToken === 'your_figma_access_token_here') {
    logMessage('ERROR: FIGMA_ACCESS_TOKEN no está configurado en el archivo .env', 'error');
    exit;
}

if (empty($fileKey) || $fileKey === 'your_figma_file_key_here') {
    logMessage('ERROR: FIGMA_FILE_KEY no está configurado en el archivo .env', 'error');
    exit;
}

logMessage('Configuración cargada correctamente', 'success');
logMessage("File Key: {$fileKey}", 'info');
if (!empty($nodeId)) {
    logMessage("Node ID personalizado: {$nodeId}", 'info');
}

// Paso 1: Obtener JSON del archivo
logMessage('Obteniendo JSON del archivo de Figma...', 'info');

$result = callFigmaAPI("files/{$fileKey}", $accessToken);

if (isset($result['error'])) {
    logMessage("ERROR en la llamada a la API: {$result['error']}", 'error');
    exit;
}

if ($result['http_code'] !== 200) {
    $errorMsg = $result['data']['err'] ?? $result['data']['message'] ?? 'Error desconocido';
    logMessage("ERROR HTTP {$result['http_code']}: {$errorMsg}", 'error');
    exit;
}

logMessage('JSON obtenido correctamente', 'success');

// Guardar JSON con timestamp
$timestamp = date('Y-m-d_His');
logMessage("Timestamp generado: {$timestamp}", 'info');

$fileName = $result['data']['name'] ?? 'figma_file';
$fileName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $fileName); // Sanitizar nombre
logMessage("Nombre del archivo Figma (sanitizado): {$fileName}", 'info');

$jsonPath = "exports/{$fileName}_{$timestamp}.json";
file_put_contents($jsonPath, $result['raw']);

logMessage("JSON guardado en: {$jsonPath}", 'success');
logMessage("Tamaño del archivo: " . number_format(strlen($result['raw']) / 1024, 2) . " KB", 'info');

// Paso 2: Obtener screenshot del archivo
logMessage('Solicitando render de imagen del archivo...', 'info');

// Determinar qué nodo renderizar
$renderNodeId = null;

if (!empty($nodeId)) {
    // Usar el nodo especificado en .env
    $renderNodeId = $nodeId;
    logMessage("Usando nodo personalizado del .env", 'info');
} else {
    // Fallback: usar la primera página del documento
    // El nodo raíz (document) no genera imagen válida
    if (isset($result['data']['document']['children']) && count($result['data']['document']['children']) > 0) {
        $renderNodeId = $result['data']['document']['children'][0]['id'];
        logMessage("No se especificó nodo, usando la primera página", 'info');
    }
}

if (!$renderNodeId) {
    logMessage('ERROR: No se pudo determinar qué nodo renderizar', 'error');
    logMessage('Especifica FIGMA_NODE_ID en el .env o asegúrate de que el archivo tenga al menos una página', 'warning');
    exit;
}

logMessage("ID del nodo a renderizar: {$renderNodeId}", 'info');

// Llamar al endpoint de imágenes
$imageEndpoint = "images/{$fileKey}?ids={$renderNodeId}&format={$imageFormat}&scale={$imageScale}";
logMessage("Endpoint de imagen: {$imageEndpoint}", 'info');

$imageResult = callFigmaAPI($imageEndpoint, $accessToken);

if (isset($imageResult['error'])) {
    logMessage("ERROR al obtener la imagen: {$imageResult['error']}", 'error');
    exit;
}

if ($imageResult['http_code'] !== 200) {
    $errorMsg = $imageResult['data']['err'] ?? $result['data']['message'] ?? 'Error desconocido';
    logMessage("ERROR HTTP {$imageResult['http_code']}: {$errorMsg}", 'error');
    // Mostrar la respuesta completa para debugging
    logMessage("Respuesta de la API: " . substr($imageResult['raw'], 0, 500), 'warning');
    exit;
}

if (isset($imageResult['data']['err']) && $imageResult['data']['err']) {
    logMessage("ERROR de Figma: {$imageResult['data']['err']}", 'error');
    exit;
}

// Obtener URL de la imagen
$imageUrl = $imageResult['data']['images'][$renderNodeId] ?? null;

if (!$imageUrl) {
    logMessage('ERROR: No se obtuvo URL de la imagen', 'error');
    logMessage("Respuesta de imágenes: " . json_encode($imageResult['data']), 'warning');
    exit;
}

logMessage('URL de imagen obtenida correctamente', 'success');
logMessage("URL: " . substr($imageUrl, 0, 80) . "...", 'info');

// Descargar imagen
logMessage('Descargando imagen...', 'info');

$imagePath = "exports/{$fileName}_{$timestamp}.{$imageFormat}";
$debugInfo = [];
$downloaded = downloadImage($imageUrl, $imagePath, $debugInfo);

if (!$downloaded) {
    logMessage('ERROR: No se pudo descargar la imagen', 'error');
    logMessage("HTTP Code: {$debugInfo['http_code']}", 'warning');
    logMessage("Content-Type: {$debugInfo['content_type']}", 'warning');

    if (isset($debugInfo['is_json']) && $debugInfo['is_json']) {
        logMessage('La URL devolvió un JSON en lugar de una imagen:', 'error');
        logMessage(json_encode($debugInfo['json_content'], JSON_PRETTY_PRINT), 'warning');
    }

    if (isset($debugInfo['first_bytes'])) {
        logMessage("Primeros bytes (hex): {$debugInfo['first_bytes']}", 'warning');
    }

    exit;
}

logMessage("Imagen guardada en: {$imagePath}", 'success');
logMessage("Content-Type: {$debugInfo['content_type']}", 'info');
logMessage("Tamaño de la imagen: " . number_format(filesize($imagePath) / 1024, 2) . " KB", 'info');

// Resumen final
logMessage('=== PROCESO COMPLETADO CON ÉXITO ===', 'success');
logMessage("Archivo Figma: {$result['data']['name']}", 'info');
logMessage("Última modificación: {$result['data']['lastModified']}", 'info');
logMessage("Versión: {$result['data']['version']}", 'info');
logMessage("Archivos generados:", 'info');
logMessage("  - JSON: {$jsonPath}", 'info');
logMessage("  - Imagen: {$imagePath}", 'info');

?>
    </div>
</body>
</html>
