# Guía de Formación: API REST de Figma

Esta guía explica cómo funciona la API de Figma y cómo utilizarla a través de este POC en PHP.

## Tabla de Contenidos

1. [Introducción a la API de Figma](#introducción-a-la-api-de-figma)
2. [Autenticación](#autenticación)
3. [Endpoints Principales](#endpoints-principales)
4. [Estructura de Datos](#estructura-de-datos)
5. [Casos de Uso](#casos-de-uso)
6. [Implementación en PHP](#implementación-en-php)
7. [Limitaciones y Buenas Prácticas](#limitaciones-y-buenas-prácticas)
8. [Recursos Adicionales](#recursos-adicionales)

**📝 Ver también:** [EJEMPLOS.md](EJEMPLOS.md) - Código de ejemplo listo para usar (exportación múltiple, componentes, CLI, webhooks, etc.)

---

## Introducción a la API de Figma

La API REST de Figma permite acceder programáticamente a los archivos, diseños y recursos de Figma. Es útil para:

- **Automatización**: Exportar diseños automáticamente
- **Integración**: Conectar Figma con otras herramientas (CMS, pipelines CI/CD)
- **Documentación**: Generar documentación de diseño
- **Versionado**: Llevar un histórico de cambios en diseños
- **Análisis**: Extraer métricas y datos de los archivos

### Características principales

- API RESTful estándar con respuestas en JSON
- Autenticación mediante tokens de acceso
- Rate limiting: 1000 requests por minuto por IP (Tier 1 endpoints)
- Versionado automático de archivos
- Imágenes renderizadas temporales (30 días de validez)

---

## Autenticación

### Tipos de autenticación

#### 1. Personal Access Token (usado en este POC)

**Ventajas:**
- Fácil de generar y usar
- Ideal para scripts y pruebas
- No requiere flujo OAuth

**Desventajas:**
- Acceso total a la cuenta del usuario
- No se puede limitar permisos granularmente
- Debe mantenerse secreto

**Cómo obtenerlo:**
1. Ve a https://www.figma.com/developers/api#access-tokens
2. Inicia sesión en Figma
3. Sección "Personal access tokens" → "Create new token"
4. Dale un nombre descriptivo
5. Copia el token (solo se muestra una vez)

**Cómo usarlo:**
```bash
curl -H "X-Figma-Token: YOUR_TOKEN" https://api.figma.com/v1/files/FILE_KEY
```

#### 2. OAuth 2.0

**Ventajas:**
- Control granular de permisos (scopes)
- Ideal para aplicaciones de terceros
- Tokens pueden ser revocados por el usuario

**Desventajas:**
- Implementación más compleja
- Requiere flujo de autorización

**Scopes disponibles:**
- `file_content:read` - Leer contenido de archivos
- `file_variables:read` - Leer variables
- `file_variables:write` - Escribar variables
- `file_dev_resources:read` - Leer recursos de desarrollo
- `file_dev_resources:write` - Escribir recursos de desarrollo

**Cómo usarlo:**
```bash
curl -H "Authorization: Bearer OAUTH_TOKEN" https://api.figma.com/v1/files/FILE_KEY
```

### Seguridad

- **NUNCA** commitear tokens en repositorios
- Usar variables de entorno (`.env`)
- Rotar tokens periódicamente
- Usar scopes mínimos necesarios (OAuth)
- Implementar rate limiting en tu aplicación

---

## Endpoints Principales

### 1. GET /v1/files/:key

Obtiene el contenido completo de un archivo de Figma.

**URL:**
```
GET https://api.figma.com/v1/files/{file_key}
```

**Parámetros opcionales:**
- `version` - ID de versión específica
- `ids` - Nodos específicos (separados por comas)
- `depth` - Profundidad de jerarquía (1-3)
- `geometry` - Incluir geometría de vectores (`paths`)
- `plugin_data` - Incluir datos de plugins
- `branch_data` - Incluir información de ramas

**Ejemplo de respuesta:**
```json
{
  "name": "Mi Diseño",
  "lastModified": "2025-01-01T16:00:00Z",
  "thumbnailUrl": "https://...",
  "version": "1234567890",
  "document": {
    "id": "0:0",
    "name": "Document",
    "type": "DOCUMENT",
    "children": [
      {
        "id": "1:2",
        "name": "Page 1",
        "type": "CANVAS",
        "children": [...]
      }
    ]
  },
  "components": {...},
  "componentSets": {...},
  "styles": {...}
}
```

**Uso típico:**
- Obtener estructura completa del diseño
- Exportar para versionado
- Análisis de componentes
- Documentación automática

**Rate Limit:** Tier 1 (1000/min)

---

### 2. GET /v1/images/:key

Renderiza nodos de un archivo como imágenes.

**URL:**
```
GET https://api.figma.com/v1/images/{file_key}
```

**Parámetros requeridos:**
- `ids` - IDs de nodos a renderizar (separados por comas)

**Parámetros opcionales:**
- `scale` - Escala (0.01 - 4, default: 1)
- `format` - Formato: `jpg`, `png`, `svg`, `pdf` (default: `png`)
- `svg_include_id` - Incluir IDs en SVG (default: `false`)
- `svg_outline_text` - Convertir texto a paths en SVG (default: `true`)
- `use_absolute_bounds` - Usar límites absolutos (default: `false`)
- `version` - Versión específica del archivo

**Ejemplo de respuesta:**
```json
{
  "err": null,
  "images": {
    "1:5": "https://s3-alpha.figma.com/img/abc123...",
    "1:6": "https://s3-alpha.figma.com/img/def456..."
  }
}
```

**Importante:**
- Las URLs expiran en **30 días**
- Imágenes limitadas a 32 megapíxeles
- No todos los nodos se pueden renderizar (DOCUMENT no funciona)
- Usar PAGE, FRAME, COMPONENT, INSTANCE, etc.

**Uso típico:**
- Exportar assets para desarrollo
- Generar thumbnails
- Documentación visual
- Automatización de entrega de diseños

**Rate Limit:** Tier 1 (1000/min)

---

### 3. Otros endpoints importantes

#### GET /v1/files/:key/versions
Lista el historial de versiones de un archivo.

#### GET /v1/files/:key/comments
Obtiene comentarios de un archivo.

#### GET /v1/teams/:team_id/projects
Lista proyectos de un equipo.

#### GET /v1/teams/:team_id/components
Busca componentes publicados.

---

## Estructura de Datos

### Jerarquía de nodos

Figma organiza los diseños en una jerarquía de nodos:

```
DOCUMENT (raíz)
└── CANVAS (página)
    ├── FRAME (marco/artboard)
    │   ├── GROUP (grupo)
    │   │   ├── RECTANGLE (forma)
    │   │   ├── TEXT (texto)
    │   │   └── VECTOR (vector)
    │   ├── COMPONENT (componente maestro)
    │   └── INSTANCE (instancia de componente)
    └── FRAME
        └── ...
```

### Tipos de nodos principales

| Tipo | Descripción | Renderable |
|------|-------------|------------|
| `DOCUMENT` | Nodo raíz del archivo | ❌ No |
| `CANVAS` | Página/lienzo | ✅ Sí |
| `FRAME` | Marco/artboard | ✅ Sí |
| `GROUP` | Grupo de elementos | ✅ Sí |
| `COMPONENT` | Componente maestro | ✅ Sí |
| `COMPONENT_SET` | Set de variantes | ✅ Sí |
| `INSTANCE` | Instancia de componente | ✅ Sí |
| `RECTANGLE` | Rectángulo | ✅ Sí |
| `ELLIPSE` | Elipse | ✅ Sí |
| `VECTOR` | Vector/path | ✅ Sí |
| `TEXT` | Texto | ✅ Sí |
| `SECTION` | Sección (organización) | ✅ Sí |

### Propiedades comunes de nodos

```json
{
  "id": "1:5",
  "name": "Button Primary",
  "type": "COMPONENT",
  "visible": true,
  "locked": false,
  "opacity": 1,
  "absoluteBoundingBox": {
    "x": 100,
    "y": 200,
    "width": 120,
    "height": 40
  },
  "backgroundColor": {
    "r": 0.2,
    "g": 0.5,
    "b": 1,
    "a": 1
  },
  "children": [...]
}
```

### Formato de IDs de nodos

Los IDs de nodos tienen el formato: `{page_number}:{node_number}`

**Ejemplos:**
- `0:0` - Nodo raíz (DOCUMENT)
- `1:2` - Primera página
- `123:456` - Nodo específico

**Importante para la API de imágenes:**
- En URLs de Figma: `?node-id=123-456` (guión `-`)
- En la API: `ids=123:456` (dos puntos `:`)

---

## Casos de Uso

### 1. Exportación automática de assets

**Escenario:** Exportar iconos de un archivo de Figma al repositorio del proyecto.

**Flujo:**
1. Obtener JSON del archivo con `GET /v1/files/:key`
2. Buscar componentes que matcheen un patrón (ej: "icon-*")
3. Extraer IDs de esos componentes
4. Renderizar como SVG con `GET /v1/images/:key?format=svg`
5. Descargar y guardar en `/assets/icons/`

**Beneficios:**
- Diseñadores actualizan iconos en Figma
- Pipeline CI/CD ejecuta script automáticamente
- Assets siempre sincronizados

---

### 2. Documentación de sistema de diseño

**Escenario:** Generar documentación HTML de componentes.

**Flujo:**
1. Obtener archivo con componentes (`GET /v1/files/:key`)
2. Extraer metadata de componentes (nombre, descripción, propiedades)
3. Generar screenshots de cada variante (`GET /v1/images/:key`)
4. Crear HTML con información + imágenes
5. Publicar en sitio de documentación

**Beneficios:**
- Documentación siempre actualizada
- Single source of truth
- Reducción de trabajo manual

---

### 3. Sistema de versionado de diseños

**Escenario:** Guardar snapshots de diseños con cada versión.

**Flujo:**
1. Webhook/scheduled task ejecuta script
2. `GET /v1/files/:key` obtiene JSON completo
3. `GET /v1/images/:key` genera screenshot de páginas principales
4. Guardar en base de datos con timestamp
5. Comparar con versión anterior para detectar cambios

**Beneficios:**
- Historial de evolución del diseño
- Rollback a versiones anteriores
- Análisis de cambios

---

### 4. Handoff de diseño a desarrollo

**Escenario:** Entregar diseños finalizados a desarrolladores.

**Flujo:**
1. Diseñador marca frames como "ready for dev" (tag o naming convention)
2. Script detecta frames marcados
3. Exporta PNG/JPG de cada pantalla
4. Extrae specs (colores, tipografía, espaciados)
5. Genera paquete ZIP con assets + specs JSON
6. Notifica a equipo de desarrollo

**Beneficios:**
- Proceso estandarizado
- Reducción de errores en handoff
- Assets organizados automáticamente

---

## Implementación en PHP

### Estructura del POC

Este proyecto implementa un ejemplo básico de integración con la API de Figma:

```
figma-log/
├── .env                 # Configuración (no commiteado)
├── .env.example         # Plantilla de configuración
├── .gitignore           # Excluye .env y exports/
├── index.php            # Script principal
├── exports/             # Archivos generados
│   ├── design_2025-01-01_160000.json
│   └── design_2025-01-01_160000.png
└── README.md            # Documentación de uso
```

### Funciones principales

#### 1. `loadEnv()` - Cargar variables de entorno

```php
function loadEnv($path = '.env') {
    // Lee archivo .env línea por línea
    // Parsea variables KEY=value
    // Las añade a $_ENV y putenv()
}
```

**Por qué es importante:**
- No hardcodear credenciales en código
- Diferentes configuraciones por entorno
- Seguridad (`.env` no se commitea)

---

#### 2. `callFigmaAPI()` - Llamar a la API de Figma

```php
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
    curl_close($ch);

    return [
        'data' => json_decode($response, true),
        'http_code' => $httpCode,
        'raw' => $response
    ];
}
```

**Conceptos clave:**
- **cURL**: Biblioteca PHP para hacer peticiones HTTP
- **CURLOPT_RETURNTRANSFER**: Devolver respuesta en lugar de imprimirla
- **X-Figma-Token**: Header de autenticación para Personal Access Token
- **json_decode()**: Convertir JSON a array PHP

---

#### 3. `downloadImage()` - Descargar imágenes renderizadas

```php
function downloadImage($url, $destPath, &$debugInfo = []) {
    // Descarga desde URL temporal de Figma
    // Verifica que sea imagen real (no JSON de error)
    // Guarda en disco
}
```

**Detalles importantes:**
- Las URLs de imágenes son temporales (30 días)
- Usar `CURLOPT_FOLLOWLOCATION` para seguir redirects
- Verificar Content-Type para detectar errores
- Validar que no sea JSON antes de guardar

---

### Flujo de ejecución

```
1. Cargar .env
   ↓
2. Validar credenciales
   ↓
3. GET /v1/files/:key
   ↓
4. Guardar JSON completo
   ↓
5. Determinar nodo a renderizar
   ├─ Si FIGMA_NODE_ID existe → usar ese
   └─ Si no → usar primera página
   ↓
6. GET /v1/images/:key?ids=...
   ↓
7. Extraer URL temporal
   ↓
8. Descargar imagen
   ↓
9. Guardar con timestamp
   ↓
10. Mostrar resultado
```

---

### Manejo de errores

El POC implementa varios niveles de validación:

**1. Validación de configuración:**
```php
if (empty($accessToken) || $accessToken === 'your_figma_access_token_here') {
    logMessage('ERROR: Token no configurado', 'error');
    exit;
}
```

**2. Errores de API:**
```php
if ($result['http_code'] !== 200) {
    $errorMsg = $result['data']['err'] ?? 'Error desconocido';
    logMessage("ERROR HTTP {$result['http_code']}: {$errorMsg}", 'error');
    exit;
}
```

**3. Validación de datos:**
```php
if (!$imageUrl) {
    logMessage('ERROR: No se obtuvo URL de imagen', 'error');
    logMessage("Respuesta: " . json_encode($imageResult['data']), 'warning');
    exit;
}
```

**4. Verificación de descarga:**
```php
// Detectar si la descarga es JSON (error) en lugar de imagen
if (substr(trim($imageData), 0, 1) === '{') {
    $debugInfo['is_json'] = true;
    return false;
}
```

---

## Limitaciones y Buenas Prácticas

### Limitaciones de la API

#### Rate Limiting

| Tier | Límite | Endpoints |
|------|--------|-----------|
| Tier 1 | 1000 req/min por IP | `/files`, `/images`, etc. |
| Tier 2 | 100 req/min por IP | `/comments`, `/versions` |

**Cómo manejarlo:**
- Implementar exponential backoff
- Cachear respuestas cuando sea posible
- Batch requests (múltiples IDs en un solo request)

```php
// Ejemplo: renderizar múltiples nodos en una llamada
$nodeIds = ['1:5', '1:6', '1:7'];
$endpoint = "images/{$fileKey}?ids=" . implode(',', $nodeIds);
```

#### Tamaño de imágenes

- Máximo: **32 megapíxeles** (ej: 5657 × 5657 px)
- Para diseños grandes: reducir escala o dividir en partes

```php
// Escala 0.5 = mitad de tamaño, cuarto de píxeles
FIGMA_IMAGE_SCALE=0.5
```

#### Expiración de URLs de imágenes

- URLs válidas por **30 días**
- No almacenar URLs, almacenar imágenes descargadas
- Re-generar URLs si es necesario

---

### Buenas Prácticas

#### 1. Organización de archivos en Figma

Para facilitar la automatización:

- **Naming conventions consistentes:**
  ```
  icon-home
  icon-user
  icon-settings

  component/button/primary
  component/button/secondary
  ```

- **Usar Pages para organizar:**
  - Page 1: Components
  - Page 2: Screens - Desktop
  - Page 3: Screens - Mobile

- **Tags en nombres para automatización:**
  ```
  [export] Hero Section
  [ready-dev] Login Screen
  [v2] Dashboard
  ```

#### 2. Manejo de versiones

```php
// Guardar versión en nombre de archivo
$version = $result['data']['version'];
$jsonPath = "exports/{$fileName}_v{$version}_{$timestamp}.json";
```

#### 3. Logging y debugging

```php
// Nivel de detalle configurable
$debug = $_ENV['DEBUG'] ?? false;

if ($debug) {
    logMessage("Headers: " . json_encode($headers), 'info');
    logMessage("Response: " . substr($response, 0, 500), 'info');
}
```

#### 4. Caching inteligente

```php
// Evitar llamadas innecesarias
$cacheFile = "cache/{$fileKey}_{$version}.json";

if (file_exists($cacheFile)) {
    $data = json_decode(file_get_contents($cacheFile), true);
} else {
    $data = callFigmaAPI("files/{$fileKey}", $token);
    file_put_contents($cacheFile, json_encode($data));
}
```

#### 5. Procesamiento en background

Para archivos grandes:

```php
// Guardar job en cola
$job = [
    'file_key' => $fileKey,
    'timestamp' => time()
];
file_put_contents('queue/job_' . uniqid() . '.json', json_encode($job));

// Worker procesa cola
// Evita timeouts en peticiones web
```

---

## Recursos Adicionales

### Documentación oficial

- **API Reference:** https://www.figma.com/developers/api
- **File Endpoints:** https://developers.figma.com/docs/rest-api/file-endpoints/
- **Authentication:** https://developers.figma.com/docs/rest-api/authentication/
- **Rate Limiting:** https://developers.figma.com/docs/rest-api/rate-limiting/

### Herramientas útiles

- **Postman Collection:** https://www.figma.com/developers/postman-collection
- **Figma API Inspector:** Plugin para explorar estructura de archivos
- **Figma Tokens:** Plugin para design tokens

### Bibliotecas y SDKs

- **JavaScript/TypeScript:** `figma-api` npm package
- **Python:** `figma-api` pip package
- **Ruby:** `figma` gem
- **Go:** `figma-go` module

### Ejemplos de proyectos

- **Design Token Exporter:** Exportar tokens de diseño (colores, tipografía)
- **Screenshot Bot:** Bot de Slack que genera previews de diseños
- **Version Tracker:** Sistema de tracking de cambios
- **Asset Pipeline:** Pipeline automatizado para exportar assets

---

## Ejercicios Prácticos

> 💡 **Tip:** Consulta [EJEMPLOS.md](EJEMPLOS.md) para ver código de ejemplo completo de muchos de estos ejercicios.

### Nivel Básico

1. **Modificar el formato de salida:**
   - Cambiar de PNG a SVG
   - Experimentar con diferentes escalas
   - Probar formato PDF

2. **Exportar múltiples páginas:** *(ver EJEMPLOS.md)*
   - Modificar el script para renderizar todas las páginas
   - Guardar cada página con su nombre

3. **Añadir logging a archivo:**
   - Crear `logs/` directory
   - Guardar logs en archivo además de pantalla

### Nivel Intermedio

4. **Extraer componentes:** *(ver EJEMPLOS.md)*
   - Parsear JSON para encontrar todos los COMPONENT
   - Crear lista de componentes con sus propiedades
   - Exportar como CSV o JSON

5. **Detectar cambios:** *(ver EJEMPLOS.md)*
   - Comparar versión actual con anterior
   - Identificar qué páginas cambiaron
   - Solo re-exportar las modificadas

6. **Exportar design tokens:** *(ver EJEMPLOS.md)*
   - Extraer colores, tipografías y espaciados
   - Generar CSS variables o JSON
   - Útil para sincronizar diseño y código

### Nivel Avanzado

7. **Procesamiento batch:** *(ver EJEMPLOS.md)*
   - Exportar múltiples archivos en una ejecución
   - Manejar rate limiting correctamente
   - Generar reporte consolidado

8. **CLI con argumentos:** *(ver EJEMPLOS.md)*
   - Convertir a script CLI con argumentos
   - `php export.php --file=ABC123 --node=1:5 --format=svg`
   - Usar `getopt()` para parsear argumentos

9. **Webhooks de Figma:** *(ver EJEMPLOS.md)*
   - Crear endpoint que reciba eventos de Figma
   - Auto-exportar cuando se actualiza el diseño
   - Integrar con Slack o email para notificaciones

---

## Conclusión

Este POC demuestra los conceptos fundamentales de la integración con la API de Figma:

✅ **Autenticación** con Personal Access Tokens
✅ **Consumo de endpoints** REST (`/files`, `/images`)
✅ **Manejo de respuestas** JSON
✅ **Descarga de assets** renderizados
✅ **Gestión de errores** y debugging
✅ **Buenas prácticas** de seguridad (.env)

Estos conceptos son la base para construir integraciones más complejas:

- Pipelines de automatización
- Sistemas de documentación
- Herramientas de handoff
- Exportadores de design tokens
- Bots y webhooks

**Próximos pasos sugeridos:**

1. Experimentar con diferentes endpoints
2. Explorar la estructura de datos de tus archivos
3. Implementar casos de uso específicos de tu proyecto
4. Investigar webhooks de Figma para eventos en tiempo real
5. Considerar migrar a OAuth para aplicaciones de producción

---

**¿Preguntas o sugerencias?**

Abre un issue en el repositorio o consulta la documentación oficial de Figma.

**Happy coding! 🎨✨**
