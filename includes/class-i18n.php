<?php
// Impide que se acceda al archivo directamente.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la ejecución proviene de WordPress.
    exit; // Finaliza la ejecución si no es así.
}

// Clase responsable exclusivamente de la carga de traducciones (i18n) del plugin.
// Centraliza la llamada a load_plugin_textdomain para evitar duplicarla y para
// poder testearla de forma aislada (la cabecera declara Text Domain y Domain
// Path, pero sin esta llamada WordPress no cargaria el .mo en runtime).
class CF7_OptionLimiter_I18n { // Declara la clase encargada de la internacionalizacion.

    /**
     * Carga el dominio de texto del plugin desde el directorio /languages.
     *
     * @return bool True si WordPress pudo cargar el dominio, false en caso contrario.
     */
    public static function load_textdomain() { // Metodo que delega en WordPress la resolucion del .mo.
        // Usa CF7_OPTION_LIMITER_BASENAME (plugin_basename) para obtener el nombre
        // del directorio del plugin de forma segura, incluso si está enlazado simbólicamente.
        $plugin_dir = dirname( CF7_OPTION_LIMITER_BASENAME ); // Directorio relativo del plugin (p.ej. cf7-option-limiter).
        return load_plugin_textdomain( // Registra el dominio de traduccion del plugin.
            'cf7-option-limiter', // Dominio de traduccion declarado en la cabecera del plugin.
            false, // Ruta personalizada desactivada; usa Domain Path y WP_LANG_DIR/plugins.
            $plugin_dir . '/languages' // Relativo al directorio del plugin (Domain Path: /languages).
        );
    }
}
