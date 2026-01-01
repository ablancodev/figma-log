# Figma API POC

Prueba de concepto para exportar archivos de Figma (JSON + Screenshot) usando PHP sin base de datos.

## 📚 Documentación

- **README actual** - Guía rápida de instalación y uso del POC
- **[Guía de Formación](README_FORMACION.md)** - Aprende cómo funciona la API de Figma, estructura de datos, mejores prácticas y casos de uso
- **[Ejemplos de Código](EJEMPLOS.md)** - Código listo para usar: exportación múltiple, componentes, CLI, webhooks, y más

---

## Requisitos

- PHP 7.4 o superior
- Extensión cURL habilitada
- Servidor web (Apache, Nginx, o servidor incorporado de PHP)

## Configuración

### 1. Obtener Access Token de Figma

1. Ve a https://www.figma.com/developers/api#access-tokens
2. Inicia sesión en tu cuenta de Figma
3. En la sección "Personal access tokens", haz clic en "Create new token"
4. Dale un nombre descriptivo y copia el token generado

### 2. Obtener File Key

El File Key es el identificador del archivo de Figma que quieres exportar. Lo encuentras en la URL del archivo:

```
https://www.figma.com/file/ABC123XYZ/Nombre-del-archivo
                           ^^^^^^^^^
                           Este es el File Key
```

### 3. Obtener Node ID (opcional)

Si quieres capturar un nodo específico en lugar de la primera página completa:

**Opción 1: Copiar link del nodo**
1. Selecciona el elemento en Figma
2. Clic derecho > Copy/Paste as > Copy link
3. El ID está en la URL después de `?node-id=`
   ```
   https://www.figma.com/file/ABC123XYZ/...?node-id=123-456
                                                      ^^^^^^^
                                                      Este es el Node ID (usa: 123:456)
   ```
4. **IMPORTANTE**: Reemplaza el guión `-` por dos puntos `:` (ejemplo: `123-456` → `123:456`)

**Opción 2: Del JSON exportado**
1. Ejecuta el script una vez sin `FIGMA_NODE_ID`
2. Abre el archivo JSON generado
3. Busca el elemento que quieres capturar y copia su `id`

### 4. Configurar variables de entorno

1. Copia el archivo de ejemplo:
```bash
cp .env.example .env
```

2. Edita `.env` y configura tus credenciales:
```env
FIGMA_ACCESS_TOKEN=tu_token_aqui
FIGMA_FILE_KEY=tu_file_key_aqui
FIGMA_NODE_ID=123:456
FIGMA_IMAGE_FORMAT=png
FIGMA_IMAGE_SCALE=1
```

**Variables:**
- `FIGMA_ACCESS_TOKEN`: Tu token de acceso personal (requerido)
- `FIGMA_FILE_KEY`: ID del archivo de Figma (requerido)
- `FIGMA_NODE_ID`: ID del nodo específico a capturar (opcional, si está vacío captura la primera página)
- `FIGMA_IMAGE_FORMAT`: Formato de imagen - `png`, `jpg`, `svg`, `pdf` (default: `png`)
- `FIGMA_IMAGE_SCALE`: Escala de la imagen - valores entre `0.01` y `4` (default: `1`)

## Uso

### Con XAMPP (Apache)

1. Asegúrate de que XAMPP está corriendo
2. Accede a: http://localhost/figma-log/

### Con servidor incorporado de PHP

```bash
cd /Applications/XAMPP/xamppfiles/htdocs/figma-log
php -S localhost:8000
```

Luego accede a: http://localhost:8000

## Funcionamiento

Al acceder a `index.php`, el script:

1. Carga las variables del archivo `.env`
2. Llama a la API de Figma para obtener el **JSON completo del archivo** (siempre el archivo completo)
3. Guarda el JSON en `exports/` con timestamp
4. Obtiene un render/screenshot del nodo especificado:
   - Si `FIGMA_NODE_ID` está definido: captura ese nodo específico
   - Si está vacío: captura la primera página del archivo
5. Descarga y guarda la imagen en `exports/`
6. Muestra un log en pantalla con el resultado y debugging

**Nota:** El JSON siempre contiene el archivo completo de Figma para poder importarlo posteriormente. Solo el screenshot es del nodo específico.

## Estructura de archivos generados

Los archivos se guardan en el directorio `exports/` con el siguiente formato:

```
exports/
├── nombre_archivo_2025-01-01_143022.json
└── nombre_archivo_2025-01-01_143022.png
```

## Solución de problemas

### Error: "No se encontró el archivo .env"
- Asegúrate de haber copiado `.env.example` a `.env` y configurado las variables

### Error: "FIGMA_ACCESS_TOKEN no está configurado"
- Verifica que has pegado correctamente tu token en el archivo `.env`

### Error HTTP 403
- El token no es válido o ha expirado. Genera un nuevo token en Figma

### Error HTTP 404
- El File Key no es correcto. Verifica la URL de tu archivo en Figma

### Error: "No se pudo descargar la imagen"
- La URL de la imagen puede haber expirado (duran 30 días)
- Intenta ejecutar el script nuevamente

### Error: "No se pudo determinar qué nodo renderizar"
- Verifica que el archivo tenga al menos una página
- O especifica un `FIGMA_NODE_ID` válido en el `.env`

### Error al renderizar un nodo específico
- Asegúrate de que el Node ID tenga el formato correcto: `123:456` (con dos puntos)
- No todos los nodos se pueden renderizar (ej: el nodo raíz DOCUMENT no funciona)
- Prueba con nodos de tipo: PAGE, FRAME, COMPONENT, INSTANCE, etc.

## API de Figma

Documentación oficial: https://developers.figma.com/docs/rest-api/

Endpoints utilizados:
- `GET /v1/files/:key` - Obtiene el JSON del archivo
- `GET /v1/images/:key` - Genera renders/imágenes del archivo

---

## 🎓 Aprende más

### [📖 Guía de Formación](README_FORMACION.md)

Entiende cómo funciona la API de Figma en profundidad:

- Conceptos fundamentales de la API REST de Figma
- Tipos de autenticación (Personal Tokens vs OAuth)
- Estructura de datos y jerarquía de nodos
- Casos de uso reales (automatización, documentación, versionado)
- Explicación detallada del código PHP
- Buenas prácticas y limitaciones
- Ejercicios prácticos (básico, intermedio, avanzado)
- Recursos adicionales y herramientas

### [💻 Ejemplos de Código](EJEMPLOS.md)

Código listo para usar y extender:

- Exportar múltiples nodos simultáneamente
- Extraer componentes a JSON/CSV
- Comparar versiones y detectar cambios
- Exportar design tokens (colores, tipografía)
- Procesamiento batch de múltiples archivos
- Webhooks para automatización en tiempo real
- Herramienta CLI con argumentos
- Integración con Slack y notificaciones

---

## Licencia

Este es un proyecto de aprendizaje y demostración. Úsalo libremente para tus proyectos.
