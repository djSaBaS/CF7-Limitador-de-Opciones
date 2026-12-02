# Carpeta `admin`

Esta carpeta contiene los componentes relacionados con la administración del plugin CF7 Option Limiter:

- `class-admin-page.php`: página de configuración dentro del menú de Contact Form 7 para consultar límites, alternar el modo de depuración, mostrar el visor del log en texto plano, verificar el esquema antes de permitir guardados y exponer los nonces utilizados por los formularios ocultos que gestionan las acciones rápidas (liberar o eliminar reglas) sin recargar la vista.
- `class-cf7-editor-panel.php`: integración directa con el editor de Contact Form 7 que permite crear y editar límites sin salir del formulario, imprime los formularios ocultos en el pie global y delega en ellos las acciones de liberar y borrar para evitar que el formulario principal se cierre inesperadamente.

---

## Documentación técnica

### Contenido de la carpeta
La carpeta `admin/` contiene la interfaz de administración del plugin: la página de listado de reglas (submenú de Contact Form 7) y el panel incrustado en el editor de formularios de CF7 (pestaña "Limitador de opciones"). Es la capa de presentación y gestión; depende de `includes/class-db-manager.php` para leer/escribir y de `assets/admin.js` para la interactividad.

### Archivos
| Archivo | Tamaño aprox. | Responsabilidad principal |
|---------|--------------|---------------------------|
| `class-admin-page.php` | ~90 KB | Página de consulta "Contact Form 7 → Option Limiter": tabla de reglas, filtrado, paginación, liberación manual, borrado, modo debug y visor de log. |
| `class-cf7-editor-panel.php` | ~39 KB | Pestaña incrustada en el editor de CF7: crear/editar reglas con desplegables dependientes, formularios ocultos de respaldo y acciones icónicas (editar/liberar/eliminar). |

### Funciones / clases principales

#### `CF7_OptionLimiter_Admin` (`class-admin-page.php`)
- `init()` — Registra menú, assets, `admin-post` handlers (`save`/`delete`/`release`/`toggle_debug`) y AJAX `scan_form`/`save_rule`.
- `render_page()` — HTML del panel: tabla de reglas (10 por página), filtro por formulario, paginación, bloque de depuración + visor de log.
- `handle_save()` / `ajax_save_rule()` — Procesan guardado (POST tradicional y AJAX) reutilizando `process_save_operation()`.
- `collect_save_params_from_request()` — Normaliza y sanitiza todos los parámetros de entrada.
- `process_save_operation()` — Valida, comprueba conflictos y persiste vía `CF7_OptionLimiter_DB::upsert_limit()`.
- `handle_release()` / `handle_delete()` / `handle_toggle_debug()` — Acciones `admin-post` con nonce.
- `render_release_form()` — Genera el mini-formulario de liberación manual por fila.
- `build_redirect_with_context()` — Conserva filtro y página tras acciones.
- `get_localization_data()` — Expone a JS: URL `admin-post.php`, nonces (`save`, `delete`, `release`, `ajax`), textos, formularios.
- `get_forms()` / `get_form_title()` / `resolve_form_id()` — Resolución resiliente de formularios CF7 (con respaldo `WP_Query`).

#### `CF7_OptionLimiter_CF7_Panel` (`class-cf7-editor-panel.php`)
- `init()` — Engancha la pestaña en el editor CF7 (`wpcf7_editor_panels`).
- `render_panel()` — Desplegables dependientes (formulario → campo → opción), botón Guardar/Cancelar, listado lateral de reglas.
- `print_hidden_forms()` / `render_hidden_forms()` — Formularios ocultos de respaldo en `admin_footer` para no interferir con el formulario principal de CF7.
- `ajax_scan_form()` — Devuelve campos y opciones detectados automáticamente en el formulario.
- `enqueue_assets()` — Carga `admin.js` + `admin.css` y localiza `CF7OptionLimiterAdmin`.

### Explicación de la lógica
1. **Tabla de reglas (panel principal)**: `render_page` lee con `get_limits_filtered()` y pagina de 10 en 10. Cada fila tiene acciones icónicas accesibles: editar (lleva al editor CF7 con `active-tab=cf7-option-limiter`), liberar un uso (decrementa contador si `>0`) y eliminar (con confirmación `onclick`).
2. **Guardado unificado**: tanto `admin-post` como AJAX llaman a `process_save_operation()`, lo que evita duplicar validación. Si falta formulario/campo/opción, se rechaza antes de tocar la BD y se registra `limit_admin_rejected` (si debug activo).
3. **Pestaña del editor**: usa desplegables en cadena para que el usuario sólo elija campos/opciones reales del formulario (reduce errores tipográficos). El botón **Guardar límite** usa AJAX; si la red falla, cae al formulario oculto (`admin-post.php`).
4. **Formularios ocultos de respaldo**: se imprimen en `admin_footer` (no dentro del formulario principal de CF7) para evitar anidar `<form>` y que el botón "Guardar" de CF7 deje de funcionar. `admin.js` los localiza o recrea dinámicamente con nonces localizados.
5. **Liberación manual**: decrementa el contador (`decrement_counter_by_id`) sin tocar el máximo, permitiendo reabrir plazas cuando un usuario cancela.
6. **Contexto persistente**: después de liberar/eliminar se conservan filtro y página vía `build_redirect_with_context`.

> Las secciones **Posibles problemas** y **Posibles mejoras** de esta carpeta se encuentran centralizadas en `../correcciones.md` y `../mejoras.md` (en la raíz del repositorio), etiquetadas como `admin/`.
