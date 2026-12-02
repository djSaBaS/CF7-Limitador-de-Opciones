<?php
/**
 * Bootstrap de PHPUnit para CF7 Option Limiter (Fase 3 Lote 5, Opción A).
 *
 * Carga el autoloader de Composer (PHPUnit + Brain\Monkey) y el autoloader
 * propio del plugin (includes/class-loader.php) sin ejecutar el bootstrap
 * completo de WordPress. Los tests unitarios stubbean las funciones y el
 * objeto $wpdb mediante Brain\Monkey.
 *
 * El arnes original tests/run-tests.php se mantiene en paralelo y NO se toca.
 */

// Constantes minimas para que el autoloader del plugin resuelva rutas.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', sys_get_temp_dir() . '/cf7-ol-wp/' );
}
if ( ! defined( 'CF7_OPTION_LIMITER_DIR' ) ) {
    define( 'CF7_OPTION_LIMITER_DIR', dirname( __DIR__, 2 ) . '/' );
}
if ( ! defined( 'CF7_OPTION_LIMITER_FILE' ) ) {
    define( 'CF7_OPTION_LIMITER_FILE', CF7_OPTION_LIMITER_DIR . 'cf7-option-limiter.php' );
}
if ( ! defined( 'CF7_OPTION_LIMITER_BASENAME' ) ) {
    // Valor que plugin_basename() devolvería para este plugin.
    // Necesario para class-i18n.php que necesita el directorio relativo del plugin.
    define( 'CF7_OPTION_LIMITER_BASENAME', 'cf7-option-limiter/cf7-option-limiter.php' );
}
// Constantes de WordPress usadas por las clases bajo prueba.
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}

// Stubs de funciones de WordPress puras (deterministas) usadas por las clases
// bajo prueba. Se definen como funciones reales para que Brain\Monkey las deje
// pasar y los tests sean reproducibles sin depender del conteo de expectativas.
if ( ! function_exists( 'wp_timezone' ) ) {
    function wp_timezone() { // Devuelve una zona horaria fija (UTC) en tests.
        return new DateTimeZone( 'UTC' );
    }
}
if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( $value ) { // En tests no hay slashes magicos: devuelve el valor tal cual.
        return $value;
    }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $str ) { // Sanitizacion mínima para tests: limpia tags y espacios.
        return trim( strip_tags( (string) $str ) );
    }
}
if ( ! function_exists( 'current_time' ) ) {
    function current_time( $type = 'U', $gmt = false ) { // Devuelve un instante fijo (2026-01-01 00:00:00 UTC) para determinismo.
        $fixed = 1767225600; // 2026-01-01 00:00:00 UTC.
        return ( 'U' === $type || 'timestamp' === $type ) ? $fixed : gmdate( 'Y-m-d H:i:s', $fixed );
    }
}

// Mock mínimo del objeto $wpdb (global) usado por las clases de esquema/repositorio.
if ( empty( $GLOBALS['wpdb'] ) ) {
    $wpdb_mock = new stdClass(); // Objeto ligero que simula la propiedad prefix.
    $wpdb_mock->prefix = 'wp_'; // Prefijo de tabla usado en los nombres de tabla del plugin.
    $GLOBALS['wpdb'] = $wpdb_mock; // Expone el mock como la variable global $wpdb.
}

// Autoloader de Composer (PHPUnit, Brain\Monkey, Mockery).
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

// Autoloader propio del plugin (mapea CF7_OptionLimiter_* a sus archivos).
require_once CF7_OPTION_LIMITER_DIR . 'includes/class-loader.php';
