<?php
/**
* Plugin Name: CF7 Option Limiter
* Plugin URI: https://github.com/djSaBaS/CF7-Limitador-de-Opciones
* Description: Amplía Contact Form 7 permitiendo limitar el número de selecciones por opción y mostrando mensajes personalizados cuando se agotan.
* Version: 1.3.1
* Author: Juan Antonio Sánchez Plaza
* Author URI: https://www.linkedin.com/in/juanantoniosanchezplaza/
* Text Domain: cf7-option-limiter
* Domain Path: /languages
* License: GPLv2 or later
* License URI: https://www.gnu.org/licenses/gpl-2.0.html
* Requires PHP: 8.0
* Requires at least: 4.7
*
* Explicación:
* - Resume la tarea principal: Plugin Name: CF7 Option Limiter.
* - Describe brevemente los pasos clave ejecutados internamente.
* - Clarifica el uso de parámetros y valores de retorno para mantener el contexto.
*
*/

// Evita ejecuciones directas fuera del contexto de WordPress.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la constante base de WordPress está definida.
    exit; // Finaliza el script inmediatamente para proteger el archivo.
}

// Define la ruta absoluta del plugin para reutilizarla en todo el código.
define( 'CF7_OPTION_LIMITER_DIR', plugin_dir_path( __FILE__ ) ); // Constante con el directorio físico del plugin.

// Declara la versión actual del plugin para reutilizarla en recursos y pantallas.
define( 'CF7_OPTION_LIMITER_VERSION', '1.3.1' ); // Sincroniza la versión real del plugin, los recursos estáticos y las migraciones.

// Guarda el basename del plugin para reutilizarlo en filtros y enlaces personalizados.
define( 'CF7_OPTION_LIMITER_BASENAME', plugin_basename( __FILE__ ) ); // Constante con el identificador único del plugin.

// Define la URL base del plugin por si fuese necesaria para cargar recursos externos.
define( 'CF7_OPTION_LIMITER_URL', plugin_dir_url( __FILE__ ) ); // Constante con la URL pública del plugin.

// Define el nombre del archivo principal del plugin útil para hooks de activación y desactivación.
define( 'CF7_OPTION_LIMITER_FILE', __FILE__ ); // Constante con la ruta completa del plugin.

// Registra el autoloader del plugin (Fase 2 Lote 5): resuelve las clases bajo
// demanda sin require_once manuales, respetando los nombres globales existentes.
require_once CF7_OPTION_LIMITER_DIR . 'includes/class-loader.php'; // Instala el autoloader basado en mapa de clases.

// Carga el gestor de base de datos que contiene todas las operaciones SQL.
CF7_OptionLimiter_DB::class; // Asegura la carga de la fachada de datos (autoload).

// Carga el registrador de eventos que crea y rota los archivos de log.
CF7_OptionLimiter_Logger::class; // Asegura la carga del logger (autoload).

// Carga el manejador principal de límites que se enlaza con los hooks de Contact Form 7.
CF7_OptionLimiter_Limiter::class; // Asegura la carga del manejador de límites (autoload).

// Carga los hooks comunes que inicializan el plugin y validan dependencias.
CF7_OptionLimiter_Hooks::class; // Asegura la carga de los hooks compartidos (autoload).

// Carga el panel de administración para gestionar las reglas desde la interfaz de WordPress.
CF7_OptionLimiter_Admin::class; // Asegura la carga de la página de administración (autoload).

// Carga la integración con el editor de Contact Form 7 para gestionar límites sin abandonar el formulario.
CF7_OptionLimiter_CF7_Panel::class; // Asegura la carga del panel incrustado (autoload).

// Carga la página de documentación y preguntas frecuentes accesible desde el listado de plugins.
CF7_OptionLimiter_Docs::class; // Asegura la carga de la página de documentación (autoload).

// Registra la creación de la tabla personalizada durante la activación del plugin.
register_activation_hook( CF7_OPTION_LIMITER_FILE, array( 'CF7_OptionLimiter_DB', 'activate' ) ); // Ejecuta la rutina de activación.

// Registra el limpiado de recursos temporales durante la desactivación del plugin.
register_deactivation_hook( CF7_OPTION_LIMITER_FILE, array( 'CF7_OptionLimiter_DB', 'deactivate' ) ); // Ejecuta la rutina de desactivación.

// Registra la rutina de desinstalación para permitir limpiezas controladas cuando se elimina el plugin.
register_uninstall_hook( CF7_OPTION_LIMITER_FILE, array( 'CF7_OptionLimiter_DB', 'uninstall' ) ); // Ejecuta la rutina de desinstalación personalizada.

/**
 * Convierte en HTTP 200 los errores funcionales del guardado AJAX.
 *
 * El endpoint devuelve una respuesta JSON válida con `success: false`, pero
 * históricamente utilizaba HTTP 400 para validaciones como una regla eliminada,
 * un conflicto o datos incompletos. jQuery enviaba esas respuestas a `.fail()`
 * y activaba innecesariamente el formulario clásico, ocultando el mensaje real.
 *
 * @param string $status_header Cabecera HTTP construida por WordPress.
 * @param int    $code          Código de estado solicitado.
 * @param string $description   Descripción textual del estado.
 * @param string $protocol      Protocolo HTTP utilizado.
 *
 * @return string Cabecera HTTP ajustada únicamente para este endpoint.
 */
function cf7_option_limiter_normalize_ajax_validation_status( $status_header, $code, $description, $protocol ) { // Ajusta exclusivamente la respuesta funcional del guardado AJAX.
    if ( 400 !== (int) $code ) { // Conserva intactos todos los estados que no correspondan a una validación rechazada.
        return $status_header; // Devuelve la cabecera original sin cambios.
    }

    if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) { // Limita el ajuste a peticiones AJAX reales de WordPress.
        return $status_header; // Mantiene el estado original fuera de admin-ajax.php.
    }

    $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // Recupera de forma segura la acción AJAX solicitada.
    if ( 'cf7_option_limiter_save_rule' !== $action ) { // Comprueba que la respuesta pertenezca exactamente al guardado del limitador.
        return $status_header; // No modifica errores HTTP de otros endpoints o plugins.
    }

    return $protocol . ' 200 OK'; // Permite que jQuery procese el JSON funcional en `.done()` y muestre su mensaje real.
}

// Registra el ajuste de estado antes de que WordPress envíe la cabecera HTTP definitiva.
add_filter( 'status_header', 'cf7_option_limiter_normalize_ajax_validation_status', 10, 4 ); // Evita activar el fallback clásico ante errores funcionales válidos.

// Inicializa todos los componentes del plugin una vez que WordPress y los plugins han cargado.
add_action( 'plugins_loaded', 'cf7_option_limiter_bootstrap', 5 ); // Asocia la función bootstrap al evento plugins_loaded.

if ( ! function_exists( 'cf7_option_limiter_bootstrap' ) ) { // Evita redeclaraciones en caso de múltiples inclusiones.
    /**
     * Inicializa cada subsistema del plugin asegurando el orden correcto.
     *
     * Explicación:
     * - Resume la tarea principal: Inicializa todos los componentes del plugin.
     * - Describe brevemente los pasos clave ejecutados internamente.
     * - Clarifica el orden de arranque para mantener las dependencias disponibles.
     *
     * @return void
     */
    function cf7_option_limiter_bootstrap() { // Define la función principal de arranque.
        CF7_OptionLimiter_I18n::load_textdomain(); // Carga las traducciones del plugin (Text Domain: cf7-option-limiter).
        CF7_OptionLimiter_Logger::init(); // Inicializa el logger creando el archivo y preparando la rotación.
        CF7_OptionLimiter_Logger::maybe_log_version_change(); // Registra instalación o actualización antes de continuar con el arranque.
        CF7_OptionLimiter_DB::init(); // Configura el gestor de base de datos y registra el nombre de tabla con prefijo dinámico.
        CF7_OptionLimiter_Hooks::init(); // Inicializa los hooks compartidos y las comprobaciones de dependencias.
        CF7_OptionLimiter_Limiter::init(); // Prepara los filtros y acciones que afectan a Contact Form 7.
        CF7_OptionLimiter_Admin::init(); // Carga el panel de administración y los recursos asociados.
        CF7_OptionLimiter_CF7_Panel::init(); // Registra el panel incrustado dentro del editor de Contact Form 7.
        CF7_OptionLimiter_Docs::init(); // Registra la página de documentación y los enlaces asociados en el administrador.
    }
}
