# Ejemplos de Código - API de Figma

Ejemplos prácticos de cómo extender y modificar este POC para diferentes casos de uso.

## Tabla de Contenidos

1. [Exportar múltiples nodos](#exportar-múltiples-nodos)
2. [Extraer componentes](#extraer-componentes)
3. [Comparar versiones](#comparar-versiones)
4. [Exportar design tokens](#exportar-design-tokens)
5. [Procesamiento batch](#procesamiento-batch)
6. [Integración con webhooks](#integración-con-webhooks)

---

## Exportar múltiples nodos

Modifica el script para exportar varios nodos en una sola ejecución.

### .env
```env
# Múltiples nodos separados por comas
FIGMA_NODE_IDS=1:5,1:6,1:7,2:10
```

### index.php (añadir después de línea 167)
```php
// Soportar múltiples nodos
$nodeIds = $_ENV['FIGMA_NODE_IDS'] ?? $_ENV['FIGMA_NODE_ID'] ?? '';

if (!empty($nodeIds)) {
    $nodeIdArray = array_map('trim', explode(',', $nodeIds));
    logMessage("Nodos a exportar: " . count($nodeIdArray), 'info');
} else {
    $nodeIdArray = [];
}

// Después de obtener el JSON...
if (empty($nodeIdArray)) {
    // Usar primera página (comportamiento actual)
    $nodeIdArray = [$result['data']['document']['children'][0]['id']];
}

// Exportar cada nodo
foreach ($nodeIdArray as $index => $nodeId) {
    logMessage("Exportando nodo {$nodeId} (" . ($index + 1) . "/" . count($nodeIdArray) . ")", 'info');

    $imageEndpoint = "images/{$fileKey}?ids={$nodeId}&format={$imageFormat}&scale={$imageScale}";
    $imageResult = callFigmaAPI($imageEndpoint, $accessToken);

    // ... resto del código de exportación
    $imagePath = "exports/{$fileName}_{$nodeId}_{$timestamp}.{$imageFormat}";
    // ... descargar y guardar
}
```

---

## Extraer componentes

Parsea el JSON para encontrar todos los componentes y exportarlos.

### extract_components.php
```php
<?php
require_once 'index.php'; // Reutilizar funciones

// Obtener archivo
$result = callFigmaAPI("files/{$fileKey}", $accessToken);
$document = $result['data']['document'];

// Función recursiva para encontrar componentes
function findComponents($node, &$components = []) {
    if ($node['type'] === 'COMPONENT') {
        $components[] = [
            'id' => $node['id'],
            'name' => $node['name'],
            'width' => $node['absoluteBoundingBox']['width'] ?? null,
            'height' => $node['absoluteBoundingBox']['height'] ?? null,
        ];
    }

    if (isset($node['children'])) {
        foreach ($node['children'] as $child) {
            findComponents($child, $components);
        }
    }

    return $components;
}

$components = findComponents($document);

echo "Componentes encontrados: " . count($components) . "\n\n";

// Exportar como JSON
file_put_contents(
    "exports/components_{$timestamp}.json",
    json_encode($components, JSON_PRETTY_PRINT)
);

// Exportar como CSV
$csv = fopen("exports/components_{$timestamp}.csv", 'w');
fputcsv($csv, ['ID', 'Nombre', 'Ancho', 'Alto']);

foreach ($components as $comp) {
    fputcsv($csv, [
        $comp['id'],
        $comp['name'],
        $comp['width'],
        $comp['height']
    ]);
}

fclose($csv);

echo "Archivos generados:\n";
echo "- exports/components_{$timestamp}.json\n";
echo "- exports/components_{$timestamp}.csv\n";
```

**Ejecución:**
```bash
php extract_components.php
```

---

## Comparar versiones

Detecta cambios entre dos versiones del archivo.

### compare_versions.php
```php
<?php
require_once 'index.php';

// Obtener versión actual
$current = callFigmaAPI("files/{$fileKey}", $accessToken);

// Obtener versiones disponibles
$versions = callFigmaAPI("files/{$fileKey}/versions", $accessToken);

if (count($versions['data']['versions']) < 2) {
    die("No hay suficientes versiones para comparar\n");
}

// Obtener versión anterior
$previousVersionId = $versions['data']['versions'][1]['id'];
$previous = callFigmaAPI("files/{$fileKey}?version={$previousVersionId}", $accessToken);

// Comparar nombres de páginas
$currentPages = array_map(function($page) {
    return $page['name'];
}, $current['data']['document']['children']);

$previousPages = array_map(function($page) {
    return $page['name'];
}, $previous['data']['document']['children']);

echo "=== COMPARACIÓN DE VERSIONES ===\n\n";

echo "Versión actual: {$current['data']['version']}\n";
echo "Versión anterior: {$previousVersionId}\n\n";

// Páginas añadidas
$added = array_diff($currentPages, $previousPages);
if (!empty($added)) {
    echo "✅ Páginas añadidas:\n";
    foreach ($added as $page) {
        echo "  - {$page}\n";
    }
    echo "\n";
}

// Páginas eliminadas
$removed = array_diff($previousPages, $currentPages);
if (!empty($removed)) {
    echo "❌ Páginas eliminadas:\n";
    foreach ($removed as $page) {
        echo "  - {$page}\n";
    }
    echo "\n";
}

// Cambios en metadatos
if ($current['data']['lastModified'] !== $previous['data']['lastModified']) {
    echo "📝 Última modificación:\n";
    echo "  Anterior: {$previous['data']['lastModified']}\n";
    echo "  Actual: {$current['data']['lastModified']}\n";
}
```

---

## Exportar design tokens

Extrae colores, tipografías y otros tokens de diseño.

### extract_tokens.php
```php
<?php
require_once 'index.php';

$result = callFigmaAPI("files/{$fileKey}", $accessToken);

$tokens = [
    'colors' => [],
    'typography' => [],
    'spacing' => []
];

// Extraer estilos publicados
if (isset($result['data']['styles'])) {
    foreach ($result['data']['styles'] as $styleId => $style) {
        if ($style['styleType'] === 'FILL') {
            // Color
            $tokens['colors'][$style['name']] = $style;
        } elseif ($style['styleType'] === 'TEXT') {
            // Tipografía
            $tokens['typography'][$style['name']] = $style;
        }
    }
}

// Función para extraer colores de nodos
function extractColors($node, &$colors) {
    // Fills (rellenos)
    if (isset($node['fills'])) {
        foreach ($node['fills'] as $fill) {
            if ($fill['type'] === 'SOLID' && isset($fill['color'])) {
                $color = $fill['color'];
                $hex = sprintf(
                    "#%02x%02x%02x",
                    $color['r'] * 255,
                    $color['g'] * 255,
                    $color['b'] * 255
                );
                $colors[$hex] = $color;
            }
        }
    }

    // Recursivo
    if (isset($node['children'])) {
        foreach ($node['children'] as $child) {
            extractColors($child, $colors);
        }
    }
}

$allColors = [];
extractColors($result['data']['document'], $allColors);

// Ordenar por frecuencia (simplificado)
$tokens['colors_used'] = array_keys($allColors);

// Guardar como JSON
file_put_contents(
    "exports/design_tokens_{$timestamp}.json",
    json_encode($tokens, JSON_PRETTY_PRINT)
);

// Guardar como CSS Variables
$css = ":root {\n";
$index = 1;
foreach ($tokens['colors_used'] as $hex) {
    $css .= "  --color-{$index}: {$hex};\n";
    $index++;
}
$css .= "}\n";

file_put_contents("exports/design_tokens_{$timestamp}.css", $css);

echo "Tokens extraídos:\n";
echo "- Colores: " . count($tokens['colors_used']) . "\n";
echo "- Estilos de color: " . count($tokens['colors']) . "\n";
echo "- Estilos de texto: " . count($tokens['typography']) . "\n";
```

---

## Procesamiento batch

Procesar múltiples archivos en batch.

### batch_export.php
```php
<?php
require_once 'index.php';

// Lista de archivos a procesar
$files = [
    'ABC123' => 'Design System',
    'DEF456' => 'Mobile App',
    'GHI789' => 'Web Dashboard'
];

foreach ($files as $fileKey => $projectName) {
    echo "\n=== Procesando: {$projectName} ===\n";

    try {
        // Obtener JSON
        $result = callFigmaAPI("files/{$fileKey}", $accessToken);

        if ($result['http_code'] !== 200) {
            echo "❌ Error al obtener {$projectName}\n";
            continue;
        }

        $timestamp = date('Y-m-d_His');
        $fileName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $projectName);

        // Guardar JSON
        $jsonPath = "exports/{$fileName}_{$timestamp}.json";
        file_put_contents($jsonPath, $result['raw']);
        echo "✅ JSON guardado: {$jsonPath}\n";

        // Obtener primera página
        $pageId = $result['data']['document']['children'][0]['id'];

        // Exportar imagen
        $imageResult = callFigmaAPI(
            "images/{$fileKey}?ids={$pageId}&format=png&scale=1",
            $accessToken
        );

        if (isset($imageResult['data']['images'][$pageId])) {
            $imageUrl = $imageResult['data']['images'][$pageId];
            $imagePath = "exports/{$fileName}_{$timestamp}.png";

            $debugInfo = [];
            if (downloadImage($imageUrl, $imagePath, $debugInfo)) {
                echo "✅ Imagen guardada: {$imagePath}\n";
            } else {
                echo "❌ Error al descargar imagen\n";
            }
        }

        // Pausa para respetar rate limit
        sleep(1);

    } catch (Exception $e) {
        echo "❌ Excepción: {$e->getMessage()}\n";
    }
}

echo "\n=== Proceso completado ===\n";
```

---

## Integración con webhooks

Responder a eventos de Figma en tiempo real.

### webhook_receiver.php
```php
<?php
/**
 * Receptor de webhooks de Figma
 * Configura la URL de este archivo en: https://www.figma.com/developers/webhooks
 */

// Verificar que la petición viene de Figma
$signature = $_SERVER['HTTP_X_FIGMA_SIGNATURE'] ?? '';
$webhookSecret = $_ENV['FIGMA_WEBHOOK_SECRET'] ?? '';

$payload = file_get_contents('php://input');
$expectedSignature = hash_hmac('sha256', $payload, $webhookSecret);

if (!hash_equals($expectedSignature, $signature)) {
    http_response_code(401);
    die('Invalid signature');
}

// Parsear evento
$event = json_decode($payload, true);

// Registrar evento
$logEntry = [
    'timestamp' => date('Y-m-d H:i:s'),
    'event_type' => $event['event_type'] ?? 'unknown',
    'file_key' => $event['file_key'] ?? null,
    'payload' => $event
];

file_put_contents(
    'logs/webhooks.log',
    json_encode($logEntry) . "\n",
    FILE_APPEND
);

// Procesar según tipo de evento
switch ($event['event_type']) {
    case 'FILE_UPDATE':
        // Archivo actualizado - re-exportar
        $fileKey = $event['file_key'];

        exec("php export_file.php {$fileKey} > /dev/null 2>&1 &");

        break;

    case 'FILE_VERSION_UPDATE':
        // Nueva versión - guardar snapshot
        exec("php snapshot.php {$event['file_key']} > /dev/null 2>&1 &");

        break;

    case 'FILE_COMMENT':
        // Nuevo comentario - notificar equipo
        // Integración con Slack, email, etc.
        break;
}

// Responder a Figma
http_response_code(200);
echo json_encode(['status' => 'ok']);
```

### Configurar webhook en Figma

1. Ve a https://www.figma.com/developers/webhooks
2. Crea un nuevo webhook
3. URL: `https://tu-dominio.com/webhook_receiver.php`
4. Eventos: Selecciona los que necesites
5. Copia el secret y añádelo al `.env`:
   ```env
   FIGMA_WEBHOOK_SECRET=tu_secret_aqui
   ```

---

## CLI con argumentos

Convertir el POC en una herramienta CLI.

### figma-export (script CLI)
```php
#!/usr/bin/env php
<?php
/**
 * Herramienta CLI para exportar archivos de Figma
 * Uso: php figma-export --file=ABC123 --node=1:5 --format=svg
 */

require_once __DIR__ . '/index.php';

// Parsear argumentos
$options = getopt('', [
    'file:',
    'node::',
    'format::',
    'scale::',
    'output::',
    'help'
]);

if (isset($options['help'])) {
    echo <<<HELP
Figma Export CLI

Uso:
  php figma-export --file=FILE_KEY [opciones]

Opciones:
  --file=KEY        ID del archivo de Figma (requerido)
  --node=ID         ID del nodo a exportar (opcional)
  --format=FORMAT   Formato: png, jpg, svg, pdf (default: png)
  --scale=NUMBER    Escala: 0.01 - 4 (default: 1)
  --output=PATH     Ruta de salida (default: exports/)
  --help            Muestra esta ayuda

Ejemplos:
  php figma-export --file=ABC123XYZ
  php figma-export --file=ABC123 --node=1:5 --format=svg
  php figma-export --file=ABC123 --scale=2 --output=./assets/

HELP;
    exit(0);
}

if (!isset($options['file'])) {
    die("Error: --file es requerido. Usa --help para más información.\n");
}

$fileKey = $options['file'];
$nodeId = $options['node'] ?? null;
$format = $options['format'] ?? 'png';
$scale = $options['scale'] ?? '1';
$outputDir = $options['output'] ?? 'exports';

// Crear directorio si no existe
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0755, true);
}

echo "Exportando archivo: {$fileKey}\n";

// Obtener archivo
$result = callFigmaAPI("files/{$fileKey}", $accessToken);

if ($result['http_code'] !== 200) {
    die("Error al obtener archivo\n");
}

$timestamp = date('Y-m-d_His');
$fileName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $result['data']['name']);

// Guardar JSON
$jsonPath = "{$outputDir}/{$fileName}_{$timestamp}.json";
file_put_contents($jsonPath, $result['raw']);
echo "✅ JSON: {$jsonPath}\n";

// Determinar nodo
if (!$nodeId && isset($result['data']['document']['children'][0])) {
    $nodeId = $result['data']['document']['children'][0]['id'];
}

if ($nodeId) {
    // Exportar imagen
    $imageResult = callFigmaAPI(
        "images/{$fileKey}?ids={$nodeId}&format={$format}&scale={$scale}",
        $accessToken
    );

    if (isset($imageResult['data']['images'][$nodeId])) {
        $imageUrl = $imageResult['data']['images'][$nodeId];
        $imagePath = "{$outputDir}/{$fileName}_{$timestamp}.{$format}";

        $debugInfo = [];
        if (downloadImage($imageUrl, $imagePath, $debugInfo)) {
            echo "✅ Imagen: {$imagePath}\n";
        } else {
            echo "❌ Error al descargar imagen\n";
        }
    }
}

echo "\n✨ Exportación completada\n";
```

**Hacer ejecutable:**
```bash
chmod +x figma-export
./figma-export --file=ABC123 --format=svg
```

---

## Automatización con Cron

Exportar automáticamente cada día.

### crontab
```bash
# Exportar diseño diariamente a las 3 AM
0 3 * * * cd /ruta/al/proyecto && php index.php >> logs/cron.log 2>&1

# Exportar componentes semanalmente (domingos a las 2 AM)
0 2 * * 0 cd /ruta/al/proyecto && php extract_components.php >> logs/cron.log 2>&1
```

---

## Notificaciones por email

Enviar email cuando se complete la exportación.

### Añadir al final de index.php
```php
// Después de guardar archivos...

// Configuración de email
$to = $_ENV['NOTIFY_EMAIL'] ?? null;

if ($to) {
    $subject = "Exportación de Figma completada: {$fileName}";

    $message = "
    La exportación se ha completado exitosamente.

    Archivo: {$result['data']['name']}
    Versión: {$result['data']['version']}
    Última modificación: {$result['data']['lastModified']}

    Archivos generados:
    - JSON: {$jsonPath}
    - Imagen: {$imagePath}

    Tamaño JSON: " . number_format(filesize($jsonPath) / 1024, 2) . " KB
    Tamaño imagen: " . number_format(filesize($imagePath) / 1024, 2) . " KB
    ";

    $headers = "From: noreply@tudominio.com\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    mail($to, $subject, $message, $headers);

    logMessage("Notificación enviada a: {$to}", 'success');
}
```

### .env
```env
NOTIFY_EMAIL=tu-email@ejemplo.com
```

---

## Integración con Slack

Notificar a un canal de Slack.

### slack_notify.php
```php
<?php
function notifySlack($message, $webhookUrl) {
    $payload = json_encode([
        'text' => $message,
        'username' => 'Figma Export Bot',
        'icon_emoji' => ':figma:'
    ]);

    $ch = curl_init($webhookUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $result = curl_exec($ch);
    curl_close($ch);

    return $result;
}

// Usar después de exportar
$slackWebhook = $_ENV['SLACK_WEBHOOK_URL'] ?? null;

if ($slackWebhook) {
    $message = "✅ Exportación completada: *{$fileName}*\n" .
               "Versión: {$result['data']['version']}\n" .
               "Archivos: `{$jsonPath}`, `{$imagePath}`";

    notifySlack($message, $slackWebhook);
}
```

---

## Conclusión

Estos ejemplos demuestran cómo extender el POC base para diferentes necesidades:

- ✅ Exportación múltiple y batch
- ✅ Extracción de componentes y tokens
- ✅ Comparación de versiones
- ✅ Webhooks y automatización
- ✅ Herramientas CLI
- ✅ Notificaciones (email, Slack)

Combina y modifica estos ejemplos según tus necesidades específicas.

**Siguiente paso:** Consulta [README_FORMACION.md](README_FORMACION.md) para entender los conceptos detrás de estos ejemplos.
