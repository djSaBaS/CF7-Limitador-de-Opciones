<?php
// Impide que se acceda al archivo directamente.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la ejecución proviene de WordPress.
    exit; // Finaliza la ejecución si no es así.
}

// Autoloader basado en un mapa explícito de clases -> archivo.
//
// Objetivo de la Fase 2 (Lote 5): eliminar los `require_once` manuales del
// bootstrap y de la fachada, delegando la carga de clases en spl_autoload_register.
// Se RESPETAN los nombres de clase globales existentes (CF7_OptionLimiter_*), de
// modo que ningun call site de admin/, includes/ ni el arnes tests/run-tests.php
// necesita cambiar. No introduce namespaces para no romper la compatibilidad
// externa garantizada en la Fase 1.

if ( ! function_exists( 'cf7_option_limiter_register_autoloader' ) ) { // Evita redefinir el autoloader si el archivo se incluye varias veces.

    /**
     * Mapa estatico de clases del plugin a su ruta de archivo relativa a CF7_OPTION_LIMITER_DIR.
     *
     * Es explicito a proposito: evita heuristicas fragiles (p. ej. convertir
     * underscores en rutas) que podrian cargar el archivo equivocado.
     *
     * @return array<string, string>
     */
    function cf7_option_limiter_class_map(): array { // Devuelve la tabla de clases conocidas.
        return array(
            'CF7_OptionLimiter_DB'            => 'includes/class-db-manager.php',
            'CF7_OptionLimiter_Schema'        => 'includes/class-schema.php',
            'CF7_OptionLimiter_Repository'     => 'includes/class-repository.php',
            'CF7_OptionLimiter_PeriodResolver' => 'includes/class-period-resolver.php',
            'CF7_OptionLimiter_Logger'        => 'includes/class-logger.php',
            // Registra la clase de control de frecuencia del endpoint público.
            'CF7_OptionLimiter_RateLimiter'   => 'includes/class-rate-limiter.php',
            'CF7_OptionLimiter_Limiter'       => 'includes/class-limiter-handler.php',
            'CF7_OptionLimiter_Hooks'         => 'includes/hooks.php',
            'CF7_OptionLimiter_Admin'         => 'admin/class-admin-page.php',
            'CF7_OptionLimiter_CF7_Panel'     => 'admin/class-cf7-editor-panel.php',
            'CF7_OptionLimiter_Docs'          => 'includes/class-docs-page.php',
            'CF7_OptionLimiter_I18n'          => 'includes/class-i18n.php',
        );
    }

    /**
     * Registra el autoloader del plugin.
     *
     * @return void
     */
    function cf7_option_limiter_register_autoloader(): void { // Define e instala el callback de autocarga.
        spl_autoload_register( // Engancha la funcion de resolucion al stack de autoload de PHP.
            function ( $class ) { // Callback que intenta localizar y cargar la clase solicitada.
                $map = cf7_option_limiter_class_map(); // Obtiene el mapa de clases conocidas.
                if ( ! isset( $map[ $class ] ) ) { // Comprueba si la clase pertenece a este plugin.
                    return; // Cede el control a otros autoloaders registrados.
                }
                if ( class_exists( $class, false ) || interface_exists( $class, false ) ) { // Evita recargar una clase ya definida.
                    return;
                }
                // Base del plugin sin depender del bootstrap: el loader vive en
                // includes/, así que dirname(__DIR__) es la raíz del plugin. Esto
                // permite que uninstall.php (que se ejecuta sin el bootstrap y por
                // tanto sin CF7_OPTION_LIMITER_DIR) siga resolviendo las clases.
                $base = defined( 'CF7_OPTION_LIMITER_DIR' ) ? CF7_OPTION_LIMITER_DIR : dirname( __DIR__ ); // Resuelve la raíz del plugin en cualquier contexto.
                $path = rtrim( $base, '/' ) . '/' . $map[ $class ]; // Calcula la ruta absoluta del archivo.
                if ( file_exists( $path ) ) { // Verifica que el archivo exista antes de incluirlo.
                    require_once $path; // Carga la clase bajo demanda.
                }
            },
            true, // Lanza excepcion si no se puede registrar (tercer argumento = $prepend implícito no; $throw = true).
            true  // $prepend = true: este loader se evalua antes que los genericos de Composer.
        );
    }

    cf7_option_limiter_register_autoloader(); // Registra el autoloader en cuanto se incluye el archivo.
}
