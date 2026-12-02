# Carpeta `includes`

Aquí se encuentran las clases compartidas que conforman el núcleo del plugin:

- `class-db-manager.php`: capa de acceso a datos responsable de crear las tablas, ejecutar migraciones y exponer operaciones CRUD.
- `class-docs-page.php`: renderiza la página de documentación accesible desde el listado de plugins.
- `class-limiter-handler.php`: aplica los límites durante el envío de los formularios y filtra las opciones agotadas en tiempo real.
- `class-logger.php`: gestiona la escritura y rotación de los archivos de log.
- `hooks.php`: registra los hooks generales, localiza los nonces utilizados por los formularios ocultos y prepara los recursos compartidos en administración.

---

## Documentación técnica

### Contenido de la carpeta
La carpeta `includes/` contiene el núcleo lógico del plugin CF7 Option Limiter. Aquí residen las clases PHP que implementan la gestión de la base de datos, la aplicación de los límites sobre Contact Form 7 (CF7), el sistema de logging, la página de documentación y el punto de enganche común (`hooks.php`). Es el corazón del plugin: todo lo demás (el bootstrap raíz, la administración y los assets) depende de las clases definidas aquí.

### Archivos
| Archivo | Tamaño aprox. | Responsabilidad principal |
|---------|--------------|---------------------------|
| `class-i18n.php` | ~1 KB | i18n: `CF7_OptionLimiter_I18n::load_textdomain()` centraliza la carga del dominio `cf7-option-limiter` desde `/languages` (Fase 3). |
| `class-loader.php` | ~4 KB | Autoloader (Fase 2): registra `spl_autoload_register` con un mapa explícito clase→archivo para resolver `CF7_OptionLimiter_*` bajo demanda, eliminando los `require_once` manuales del bootstrap. |
| `class-db-manager.php` | ~17 KB | **FACHADA** que conserva la API pública/protegida de `CF7_OptionLimiter_DB` y delega en `CF7_OptionLimiter_Schema`, `CF7_OptionLimiter_Repository` y `CF7_OptionLimiter_PeriodResolver`. No contiene lógica propia. |
| `class-schema.php` | ~20 KB | Esquema de BD: nombres de tabla con prefijo, SQL (`sql/create_table.sql`), firma de esquema, `dbDelta`, migraciones incrementales, `maybe_upgrade_columns`, versión de esquema y `activate`/`deactivate`/`uninstall`. |
| `class-repository.php` | ~46 KB | Repositorio: lecturas/escrituras de reglas, contadores, reglas efectivas, sanitización, caché por petición y stubs de `overrides` (retirados en v1.0.12). |
|| `class-period-resolver.php` | ~8 KB | Periodos: `reset_periods`, `reset_periods_for_table()` y `should_reset` (hour/day/week con `wp_timezone`, sin post_id desde v1.3.1). |
| `class-limiter-handler.php` | ~43 KB | Aplica los límites en el frontend: filtra etiquetas CF7, valida envíos, incrementa contadores tras `mail_sent`, atiende AJAX de disponibilidad. |
| `class-logger.php` | ~42 KB | Sistema de logs en texto plano con rotación, modo depuración persistente y trazas de guardado. |
| `class-docs-page.php` | ~18 KB | Registra y renderiza la página de documentación/FAQ accesible desde el listado de plugins y el editor. |
| `hooks.php` | ~22 KB | Punto de enganche único: instancia las clases, registra scripts, maneja activación/desactivación y la confirmación de limpieza. |

### Funciones / clases principales

#### `CF7_OptionLimiter_DB` (`class-db-manager.php`) — *FACHADA*
> Desde v1.1.0 (Lote 5 Fase 1) esta clase **no contiene lógica**: reexporta la API pública y protegida y delega en las tres clases de responsabilidad única que se listan debajo. Los call sites de `admin/`, `includes/` y el arnés `tests/run-tests.php` siguen funcionando sin cambios.
- `init()` / `activate()` / `deactivate()` / `uninstall()` — Delegados en `CF7_OptionLimiter_Schema`.
- `reset_periods()` — Delegado en `CF7_OptionLimiter_PeriodResolver`.
- `should_reset()` *(protegido)* / `maybe_upgrade_columns()` *(protegido)* — Delegados en `PeriodResolver`/`Schema` (conservados como protegidos para que el arnés los invoque por reflexión).
- `get_effective_limit()` / `get_effective_limits_for_options()` / `upsert_limit()` / `increment_counter_for_context()` / `decrement_counter_by_id()` / `get_limits_*()` — Delegados en `CF7_OptionLimiter_Repository`.
- Constantes `CLEANUP_OPTION`, `SCHEMA_VERSION_OPTION`, `SCHEMA_SIGNATURE_OPTION` — Reexportadas desde `Schema`.

#### `CF7_OptionLimiter_Schema` (`class-schema.php`)
- `init()` — Calcula nombres de tabla, ejecuta migraciones pendientes (`maybe_run_pending_migrations`) y sincroniza la estructura (`ensure_schema_alignment`).
- `activate()` — **Punto de entrada público** al activar el plugin: `dbDelta` desde `sql/create_table.sql`, firma de esquema, `maybe_upgrade_columns()`, `run_migrations()` y `mark_schema_version()`.
- `maybe_run_pending_migrations()` *(protegido)* — Si la versión de esquema almacenada es menor que `CF7_OPTION_LIMITER_VERSION`, ejecuta `run_migrations()`.
- `run_migrations()` *(protegido)* — Recorre los scripts SQL incrementales `sql/update_NNN_*.sql` y los aplica (soporta patrón de tabla de versión opt-in vía filtro `cf7_option_limiter_use_schema_version_table`).
- `maybe_upgrade_columns()` — Garantiza columnas críticas (p. ej. `hide_exhausted`); compatible con MySQL 5.7.
- `get_table_name()` — Nombre real con prefijo dinámico.

#### `CF7_OptionLimiter_Repository` (`class-repository.php`)
- Lecturas: `get_all_limits`, `get_limits_filtered`, `count_limits`, `get_limit`, `get_limit_by_id`, `get_limits_by_form`, `get_limits_for_field`, `get_limits_for_options`.
- Escritura: `upsert_limit` (con auditoría y `sanitize_data`), `delete_limit`, `increment_counter` (respeta `max_count`), `decrement_counter_by_id`.
- Efectivos: `get_effective_limit( $form_id, $field_name, $option, $post_id )` — **solo regla global**; ignora `$post_id` (excepciones retiradas en v1.0.12) y usa caché estático por petición. `get_effective_limits_for_options()` análogo para varias opciones. `increment_counter_for_context()` **siempre incrementa el contador global**.
|- `clear_cache()` — Invalida la caché de reglas efectivas (llamado tras escrituras).

#### `CF7_OptionLimiter_PeriodResolver` (`class-period-resolver.php`)
- `reset_periods()` — Reinicia contadores de la tabla principal según su periodo.
- `should_reset( $rule, $timestamp )` — Calcula si un contador debe reiniciarse (`hour`/`day`/`week`/`none`) usando `wp_timezone()` y `DateTimeImmutable`.

#### `CF7_OptionLimiter_Limiter` (`class-limiter-handler.php`)
- `init()` — Engancha filtros (`wpcf7_form_tag`, `wpcf7_form_elements`, `wpcf7_validate_*`), acciones (`wpcf7_mail_sent`, `init`) y endpoints AJAX (`cf7_option_limiter_check`).
- `filter_form_tag()` — Oculta o marca opciones agotadas antes del renderizado.
- `validate_choice()` — Bloquea el envío en el servidor si la opción elegida ya está agotada.
- `after_submit()` / `process_choice()` — Incrementan contadores tras envío exitoso.
- `ajax_check_availability()` — Endpoint público que devuelve disponibilidad/remaining por opción.
- `enqueue_front_assets()` / `autoload_front_assets()` — Asegura la carga de CSS/JS incluso si CF7 no dispara sus hooks.

#### `CF7_OptionLimiter_Logger` (`class-logger.php`)
- `init()` / `log()` / `set_debug_mode()` / `is_debug_enabled()`.
- `maybe_log_version_change()` — Detecta instalación/actualización.
- `get_recent_lines()` / `get_last_error()` / `get_log_file_path()`.
- `maybe_rotate()` — Rota el archivo al superar 1 MB.
- `normalize_context()` / `stringify_context()` — Filtra y serializa el contexto (lista de metadatos permitidos en ambos modos).

#### `CF7_OptionLimiter_Docs` (`class-docs-page.php`)
- `init()` / `register_docs_page()` — Añade submenú de documentación.
- `get_page_url()` — URL usada por el enlace "info" del panel y el editor.
- `render_page()` — Renderiza documentación/FAQ con estilos propios.

#### `hooks.php`
- Funciones `cf7_option_limiter_init()`, `cf7_option_limiter_activate()`, `cf7_option_limiter_deactivate()`, `cf7_option_limiter_maybe_handle_cleanup()`, `cf7_option_limiter_enqueue_admin_assets()`, etc.
- Registra `assets/index.js` y `assets/survey.js` en el editor CF7.
- Muestra la confirmación de limpieza al desactivar/borrar el plugin (`plugins.js`).

### Explicación de la lógica
1. **Arranque**: `hooks.php` llama a `init()` de cada clase estática. No hay instanciación de objetos; todo es procedural-estático por simplicidad.
2. **Resolución de reglas**: `get_effective_limit()` (y `get_effective_limits_for_options()`) devuelven **solo la regla global** para la opción; en la implementación actual **no consultan** la tabla `overrides` ni usan `$post_id` (el parámetro se ignora por compatibilidad). Las excepciones por página fueron retiradas en v1.0.12 y la tabla `overrides` eliminada en v1.3.1. *(Ver `../correcciones.md` → `includes/`.)*
3. **Renderizado**: `filter_form_tag` recorre los valores de la etiqueta; los agotados se ocultan (`hide_exhausted=1`) o se marcan "(agotada temporalmente)" y se registra un mensaje que luego `inject_messages` inserta en el HTML.
4. **Envío**: tras `wpcf7_mail_sent`, `after_submit` incrementa contadores. La validación en servidor (`validate_choice`) es una segunda barrera de seguridad.
5. **Tiempo real**: `frontend-check.js` llama a `ajax_check_availability` para ocultar opciones agotadas mientras el usuario interactúa, y bloquea el `submit` en fase de captura.
6. **Periodos**: `should_reset` usa la zona horaria de WordPress, no `gmt_offset`, para respetar horario de verano.
7. **Logs**: cada `log()` pasa por `init()` (idempotente) y respeta el modo debug; las entradas son líneas de texto plano `clave=valor` separadas por `;`.

> Las secciones **Posibles problemas** y **Posibles mejoras** de esta carpeta se encuentran centralizadas en `../correcciones.md` y `../mejoras.md` (en la raíz del repositorio), etiquetadas como `includes/`.


`class-rate-limiter.php`: limita las peticiones públicas antes de consultar las reglas; utiliza una cuota temporal pseudonimizada con actualización serializada.
