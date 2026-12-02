# Correcciones / Problemas identificados

Este archivo centraliza los **posibles problemas** detectados durante la documentación técnica del plugin, etiquetados por carpeta. Cuando se aborde una corrección, añadir aquí la fecha y el cambio realizado.

---

## `includes/`
- **Código muerto / deuda técnica (reglas por post)**: `get_effective_limit( $form_id, $field_name, $option, $post_id )`, `get_effective_limits_for_options( ..., $post_id )` e `increment_counter_for_context( ..., $post_id )` **reciben** `$post_id` pero lo **ignoran** en runtime: solo resuelven/incrementan la regla **global** y nunca consultan la tabla `overrides`. El README raíz afirma que las excepciones por página se eliminaron en v1.0.12, y efectivamente la lógica de priorización desapareció, pero el parámetro `$post_id`, la tabla `overrides` y su migración (`update_002`) **persisten como código muerto**. Esto confunde a quienes mantienen el plugin y sugiere una priorización que no ocurre. Las pruebas (`tests/`) aún verifican "eliminación de excepciones por página", confirmando la migración incompleta.
- **Nombres de API de migración mal documentados**: la documentación técnica citaba `create_table()`, `maybe_upgrade_schema()` y `ensure_column_exists()` como métodos de `CF7_OptionLimiter_DB`, pero **no existen**. Los reales son el público `activate()` y los protegidos `maybe_run_pending_migrations()`, `run_migrations()` y `maybe_upgrade_columns()`. Usar los nombres inventados impide seguir la sección "consumo desde PHP".
- **Logging en cada petición**: `maybe_rotate()` se llama dentro de `write_entry()` en cada línea, implicando `filesize()`+`rename()` por cada evento. Con tráfico alto y debug activo puede ser costoso (I/O por petición).
- **Filtro `wpcf7_form_tag` con `hide_exhausted`**: al reconstruir `$tag->values`/`$tag->labels` y `WPCF7_Pipes`, si un campo es obligatorio y quedan todas las opciones ocultas, el campo se marca `disabled` pero el mensaje "Todas las opciones agotadas" no impide el envío por sí solo (depende de la validación de CF7).
- **`resolve_render_post_id()` / `resolve_submission_post_id()`**: dependen del loop global o `$_POST['_wpcf7_unit_tag']`; en contextos fuera del loop (p. ej. shortcode en widget) podrían devolver 0. Hoy no afecta a la resolución de reglas (que es global), pero el código sugiere una priorización por post que ya no existe.
- **Nonces públicos**: `ajax_check_availability` usa `wp_ajax_nopriv` con un nonce de acción fija (`cf7_option_limiter_public`). Aceptable, pero el nonce no se rota.
- **`dbDelta` en cada arranque**: comparar firmas en `init` está bien, pero `dbDelta` es sensible a espacios/índices; un cambio de firma podría disparar alteraciones inesperadas si el SQL no está exactamente formateado.

---

## `admin/`
- **HTML duplicado de nonces**: el README advierte que `cf7_option_limiter_release_nonce` u otros `id` repetidos deben sustituirse por clases/sufijos. Aunque `render_release_form` usa `wp_nonce_field(..., false)` por fila, si varias filas comparten el mismo `id` de input oculto se incumple el estándar HTML (IDs deben ser únicos). Conviene verificar que `admin.js` recree con sufijo `-<rule_id>`.
- **`current_user_can('manage_options')`**: se usa para toda la gestión, pero las reglas de CF7 suelen gestionarse con `wpcf7_edit_contact_form`/`manage_options`. Coherente pero muy permisivo si hay editores sin permiso de opciones.
- **Paginación de 10 fija**: `$per_page = 10` está hardcodeado; no es configurable.
- **`class-admin-page.php` (~976 líneas)** mezcla renderizado HTML, lógica de negocio y manejo de peticiones; difícil de mantener.
- **JavaScript inline**: `render_release_form` devuelve HTML con comentarios HTML dentro de cadenas PHP; frágil si se reformatea.

---

## `assets/`
- **`bindSubmitListener` en captura**: interceptar `submit` en captura y llamar `event.stopPropagation()`/`preventDefault()` es robusto, pero si CF7 cambia su pipeline (p. ej. usa `requestSubmit` internamente) el orden de captura/burbuja podría variar. Ya ocurrió antes (ver `versiones.md` v1.0.27); requiere vigilancia en actualizaciones de CF7.
- **Duplicidad de IDs en formularios ocultos**: `plugins.js` y `admin.js` recrean nonces; si se imprimen varias veces sin sufijo único, el HTML es inválido (el README ya lo señala y pide clases/sufijos).
- **No hay bundling/minificado**: los JS son grandes y están comentados línea a línea; se sirven sin minificar, penalizando el peso de la página.
- **`window.CF7OptionLimiterSurvey`**: dependencia global no declarada; si la encuesta no carga, el listener simplemente no hace nada (degradación silenciosa, aceptable).
- **jQuery vs vanilla**: `frontend-check.js` usa jQuery como dependencia (`wp_register_script` declara `'jquery'`), pero el código interno es mayoritariamente vanilla DOM; mezcla innecesaria.
- **CSS global**: `admin.css` podría filtrar por la pantalla del plugin para no afectar a otros elementos del admin (aunque usa clases prefijadas `cf7-option-limiter-`, lo cual mitiga el riesgo).

---

## `sql/`
- **Incoherencia con el README**: el README afirma que las excepciones por página se eliminaron en v1.0.12, pero `update_002_add_overrides_table.sql` y la tabla `overrides` siguen presentes, y el código de `includes/` aún consulta esa tabla. Deuda técnica que puede confundir al mantenedor.
- **`dbDelta` sensible al formato**: requiere dos espacios entre `PRIMARY KEY` y el nombre, y no tolera ciertos comentarios; un SQL mal formateado podría no aplicar cambios o alterar inesperadamente.
- **Firma vs. contenido**: la comparación de firmas está bien para detectar cambios, pero si alguien formatea el SQL (espacios/comentarios) sin cambiar la estructura, se disparará `dbDelta` innecesariamente.
- **Sin rollback**: las migraciones no tienen mecanismo de reversión; ante un fallo parcial queda el esquema a medias.
- **Sin índices documentados**: el rendimiento de `get_effective_limit` por `(form_id, field_name, option_value)` depende de un índice que debe existir en `create_table.sql` (verificar que esté declarado).

---

## `tests/`
- **No es PHPUnit**: el arnés propio no produce reportes estándar (JUnit XML, cobertura) y es frágil ante cambios de API de WP/CF7. `composer.json` ya incluye `phpunit/phpunit` como dev, pero no se usa.
- **Mantenimiento de stubs**: cada vez que el plugin usa una función WP nueva, hay que añadir su stub manualmente; si falta, el test falla de forma poco clara.
- **Cobertura limitada**: al testear con stubs, no se valida la integración real con la BD ni con CF7; solo la lógica interna.
- **No corre en CI de forma nativa como PHPUnit**: el README menciona GitHub Actions, pero el lintado `php -l` y `run-tests.php` son los que se ejecutan; conviene confirmar que el workflow invoca ambos.
- **Excepciones como control de flujo**: usar `RuntimeException` para redirecciones/JSON es ingenioso pero dificulta depurar si una prueba lanza una excepción real no prevista.

---

## Raíz (`cf7-option-limiter.php`, `composer.json`)
- **`composer.json` desalineado con la práctica real**: declara PHPUnit y `scripts.test=phpunit`, pero `tests/run-tests.php` es el arnés usado. Quien ejecute `composer test` esperará PHPUnit y fallará (no hay `phpunit.xml`).
- **Versión duplicada**: `CF7_OPTION_LIMITER_VERSION`, la cabecera del plugin y `versiones.md` deben mantenerse sincronizados manualmente; un olvido rompe la coherencia del log de versión.
- **Carga de clases sin autoloader**: el bootstrap hace `require` explícitos; si se añade una clase nueva hay que recordar registrarla. Un autoloader PSR-4 para `includes/`/`admin/` reduciría fricción.
- **Sin `uninstall.php`**: la limpieza de datos depende de la confirmación en desactivación/borrado (vía `plugins.js` + `hooks.php`); convendría un `uninstall.php` oficial que borre tablas y opciones al desinstalar.
