<?php
/**
 * uninstall.php
 *
 * Se ejecuta cuando el usuario elimina el plugin desde el escritorio de
 * WordPress (Plugins → Eliminar). WordPress carga este archivo directamente,
 * por lo que NO se ejecuta el bootstrap principal del plugin.
 *
 * Explicación:
 * - Reutiliza la lógica ya existente y probada en CF7_OptionLimiter_DB::uninstall(),
 *   que respeta la preferencia de limpieza del usuario (CLEANUP_OPTION) y elimina
 *   las tablas, la opción de esquema, los archivos de log y la traza de desinstalación.
 * - Se mantiene la protección ABSPATH para evitar ejecuciones fuera de WordPress.
 */

// Evita ejecuciones directas fuera del contexto de WordPress.
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Carga ligera de las clases necesarias sin el bootstrap completo del plugin.
// durante la desinstalación WordPress NO carga el bootstrap principal, así que
// debemos incluir tanto el gestor de BD como el registrador (uninstall() llama a ambos).
if ( ! class_exists( 'CF7_OptionLimiter_DB' ) ) {
    $db_manager = dirname( __FILE__ ) . '/includes/class-db-manager.php';
    if ( file_exists( $db_manager ) ) {
        require_once $db_manager;
    }
}

if ( ! class_exists( 'CF7_OptionLimiter_Logger' ) ) {
    $logger = dirname( __FILE__ ) . '/includes/class-logger.php';
    if ( file_exists( $logger ) ) {
        require_once $logger;
    }
}

// Ejecuta la limpieza definitiva delegando en la lógica centralizada del plugin.
// Se protege con class_exists para no fallar si alguna clase no pudo cargarse.
if ( class_exists( 'CF7_OptionLimiter_DB' ) ) {
    CF7_OptionLimiter_DB::uninstall();
}
