# Carpeta `sql`

En este directorio se almacenan los archivos SQL que definen y evolucionan el esquema del plugin:

- `create_table.sql`: script de creación inicial de las tablas personalizadas.
- `update_001_rename_last_reset.sql`, `update_003_add_hide_exhausted_column.sql`: migraciones incrementales que se aplican automáticamente cuando la versión del plugin cambia.

---

## Documentación técnica

### Contenido de la carpeta
La carpeta `sql/` almacena los scripts de definición y migración de la base de datos del plugin. Siguiendo el patrón de migraciones incrementales, cualquier cambio estructural futuro debe añadirse como un nuevo `update_NNN_*.sql` en lugar de modificar los existentes.

### Archivos
|| Archivo | Responsabilidad principal |
||---------|---------------------------|
|| `create_table.sql` | Definición inicial de la tabla `wp_cf7_option_limits` y su firma de control. |
|| `update_001_rename_last_reset.sql` | Migración 001: renombra/ajusta la columna de último reinicio. |
|| `update_003_add_hide_exhausted_column.sql` | Migración 003: añade la columna `hide_exhausted` a la tabla principal. |

### Estructura de tablas (resumen)

#### `wp_cf7_option_limits` (reglas globales)
Columnas típicas: `id`, `form_id`, `field_name`, `option_value`, `max_count`, `current_count`, `limit_period` (`hour`/`day`/`week`/`none`), `last_reset` (datetime), `custom_message`, `hide_exhausted` (tinyint 0/1).
Índice sugerido: único sobre `(form_id, field_name, option_value)` para priorizar consultas de regla efectiva y evitar duplicados.

### Funciones / clases principales (consumo desde PHP)
El punto de entrada público al esquema es `CF7_OptionLimiter_DB::activate()` (se invoca al activar el plugin). La lógica de migración/compatibilidad está en métodos **protegidos**, no en los nombres documentados erróneamente en versiones previas:
- `activate()` — Orquesta el esquema: llama a `maybe_run_pending_migrations()` y `maybe_upgrade_columns()`.
- `maybe_run_pending_migrations()` *(protegido)* — Si la versión de esquema almacenada difiere, ejecuta `run_migrations()`.
- `run_migrations()` *(protegido)* — Recorre y aplica los scripts incrementales `sql/update_NNN_*.sql`.
- `maybe_upgrade_columns()` *(protegido)* — Garantiza columnas críticas (p. ej. `hide_exhausted`); compatible con MySQL 5.7 porque comprueba la existencia de la columna antes de alterar (MySQL 5.7 no soporta `ADD COLUMN IF NOT EXISTS`).
- El bootstrap compara la **firma** de `create_table.sql` con la almacenada en una opción para decidir si ejecutar `dbDelta` automáticamente en cada arranque (dentro de `init()`).

### Explicación de la lógica
1. **`dbDelta` automático**: al iniciar, el plugin compara la firma hash de `create_table.sql` con la guardada; si difiere, ejecuta `dbDelta` para sincronizar sin requerir reactivar el plugin.
2. **Migraciones incrementales**: `maybe_upgrade_schema` aplica `update_001` → `update_003` en orden, registrando la versión de esquema aplicada.
3. **MySQL 5.7**: la migración 003 y `ensure_column_exists` contemplan que MySQL 5.7 no soporta `ADD COLUMN IF NOT EXISTS`, por lo que se hacen comprobaciones previas de existencia de columna antes de alterar.
4. **Reinicios por periodo**: `last_reset` se usa en `should_reset()` (PHP) para decidir cuándo poner `current_count` a 0 según `limit_period` y la zona horaria de WordPress.

> Las secciones **Posibles problemas** y **Posibles mejoras** de esta carpeta se encuentran centralizadas en `../correcciones.md` y `../mejoras.md` (en la raíz del repositorio), etiquetadas como `sql/`.