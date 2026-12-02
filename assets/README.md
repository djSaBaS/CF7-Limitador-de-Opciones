# Carpeta `assets`

Esta carpeta agrupa los recursos estáticos que acompañan al plugin:

- `admin.css`: hoja de estilos aplicada en la página de administración y en la pestaña incrustrada del editor de Contact Form 7.
- `admin.js`: script principal que gestiona la interfaz de límites tanto en la página general como en el panel del editor. Reutiliza los nonces localizados para recrear formularios ocultos en el pie del administrador, sincroniza los contadores tras liberar usos y silencia temporalmente la alerta de cambios de Contact Form 7 durante las acciones rápidas.
- `index.js`: utilidades ligeras para normalizar los toggles declarados mediante `data-toggle` en los metaboxes.
- `frontend-check.js`: utilidades compartidas en el frontal para bloquear opciones agotadas sin recargar la página.
- `plugins.js`: script que controla el cuadro de confirmación mostrado al desactivar el plugin desde el listado de extensiones.
- `survey.js`: inicializa la pestaña de encuestas sólo cuando el botón existe en la vista actual.

---

## Documentación técnica

### Contenido de la carpeta
La carpeta `assets/` contiene los recursos estáticos del plugin: hojas de estilo (CSS) y scripts (JS) tanto para el área de administración como para el frontend público. Todos los JS están envueltos en IIFE con `'use strict'` y documentados con bloques JSDoc incluyendo una sección "Explicación".

### Archivos
| Archivo | Tipo | Responsabilidad principal |
|---------|------|---------------------------|
| `frontend-check.js` | JS (~34 KB) | Verificación en vivo de disponibilidad en el formulario público; oculta opciones agotadas y bloquea el envío. |
| `frontend.css` | CSS (~4 KB) | Estilos de la "pastilla" de aviso (fondo rojo pastel, contorno) y contenedores vacíos ocultos. |
| `admin.js` | JS (~51 KB) | Lógica de la pestaña del editor CF7: desplegables dependientes, guardado AJAX, formularios ocultos de respaldo, edición, avisos accesibles. |
| `admin.css` | CSS (~12 KB) | Estilos del panel incrustado, botones icónicos, estados activo/inactivo, visor de log. |
| `index.js` | JS (~18 KB) | Normaliza atributos `data-toggle` (toggles) en los metaboxes del editor, p. ej. Redirect. |
| `survey.js` | JS (~2 KB) | Activa la pestaña de encuestas (`#survey-tab`) exponiendo `window.configureSurveyTabListener`. |
| `plugins.js` | JS (~5 KB) | Confirmación al desactivar/borrar el plugin para limpiar datos de límites. |

### Funciones / componentes principales

#### `frontend-check.js`
- `normalizeFieldName()`, `getFormId()` — Identifican campo y formulario desde el DOM/marcado CF7.
- `findChoiceElement()`, `resolveLabel()` — Localizan la opción y su etiqueta legible.
- `ensureMessageContainer()`, `renderMessages()`, `formatUnavailableMessage()` — Gestionan los contenedores de aviso.
- `disableChoice()`, `markChoiceDepleted()`, `enableChoice()` — Aplican estado visual a opciones agotadas.
- `requestAvailability()`, `handleResults()` — Llaman al endpoint AJAX y aplican cambios.
- `gatherValues()`, `onFieldChange()` — Reaccionan a la selección del usuario.
- `collectLimitableFields()`, `runInitialChecks()` — Comprobación inicial al cargar el formulario.
- `onFormSubmit()`, `bindSubmitListener()` — Interceptan `submit` en **fase de captura** para bloquear envíos con opciones agotadas antes de que CF7 dispare su AJAX.
- `attachHandlers()` — Orquesta el arranque por formulario.

#### `admin.js`
- `preloadFromMarkup()`, `refreshEmbeddedFormsContext()`, `ensureEmbeddedFormsPresence()` — Gestión de los formularios ocultos de respaldo.
- `createEmbedded*Form()`, `hydrate*Form()`, `ensureNonceValue()`, `ensureRefererValue()`, `setHiddenFieldValue()` — Construyen/sincronizan formularios ocultos con nonces localizados.
- `suppressEditorBeforeUnloadWarning()` / `restoreEditorWarning()` — Silencia temporalmente la alerta "cambios sin guardar" del editor CF7.
- `syncEmbeddedFormValues()`, `collectAjaxPayload()`, `submitRuleViaAjax()`, `submitViaLegacyFallback()` — Envío de reglas (AJAX con fallback a `admin-post`).
- `loadFieldsForForm()`, `populateFieldInput()`, `populateOptionsForField()` — Desplegables dependientes.
- `ensureTemporaryOption()`, `injectMissingFieldPlaceholder()`, `injectMissingOptionPlaceholder()` — Permiten editar reglas cuyo campo/opción ya no existe.
- `startRuleEdit()`, `finalizeRuleEdit()`, `clearEditMode()` — Edición de reglas precargadas.
- `hasCompleteSelection()`, `updateSubmitState()` — Habilitan el botón Guardar sólo con formulario+campo+opción válidos.
- `ensureAccessibleNotice()`, `showInlineNotice()`, `announceForAssistiveTech()` — Avisos accesibles (`aria-live`).
- `updateTableWithRule()`, `createRuleRow()`, `removeEmptyPlaceholderRow()` — Actualizan la tabla sin recargar.
- `validateSelectionsBeforeSubmit()`, `focusElementSafely()` — Validación client-side y foco automático.

#### `index.js`
- `qs()`, `qsa()` — Helpers de selección con raíz opcional.
- `normalizeSelectorFragment()`, `normalizeSelectorList()` — Limpian `data-toggle` (añaden `#` a IDs, respetan `.`/`[`).
- `getToggleTargets()`, `isControlActive()`, `applyToggleState()`, `bindToggles()` — Aplican mostrar/ocultar (clases/`hidden`) según estado del control.

#### `survey.js`
- `configureSurveyTabListener()` — Adjunta click a `#survey-tab` delegando en `window.CF7OptionLimiterSurvey` si existe.

#### `plugins.js`
- `attachPrompt()` (interno) — Intercepta clic en desactivar/borrar, pregunta confirmación y añade el parámetro de limpieza conservando el nonce.

### Explicación de la lógica
1. **Frontend**: al cargar, `runInitialChecks` consulta disponibilidad de valores preseleccionados. En cada cambio (`onFieldChange`) se llama a `requestAvailability` (AJAX `cf7_option_limiter_check`). Las opciones agotadas se ocultan o marcan. En `submit`, `bindSubmitListener` usa captura para detener el envío si hay opciones agotadas sin aviso visible.
2. **Admin (editor)**: `admin.js` sincroniza formularios ocultos en `admin_footer` (recreándolos si faltan con nonces localizados) para no anidar `<form>` dentro del editor CF7. El guardado usa AJAX y, si falla la red, recurre al formulario oculto. Al borrar reglas se suprime la alerta "antes de salir" del editor y se restablece si la navegación no continúa.
3. **Toggles (`index.js`)**: normaliza `data-toggle` (listas separadas por comas, prefijos `#`/`.`/`[`) y aplica estado inicial para evitar parpadeos.
4. **CSS**: `frontend.css` pinta la pastilla y oculta contenedores vacíos (`[hidden]`); `admin.css` da estilo a botones icónicos y al visor de log (texto negro sobre fondo claro para legibilidad con estilos de otros plugins).

> Las secciones **Posibles problemas** y **Posibles mejoras** de esta carpeta se encuentran centralizadas en `../correcciones.md` y `../mejoras.md` (en la raíz del repositorio), etiquetadas como `assets/`.
