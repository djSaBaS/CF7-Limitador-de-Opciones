<?php
/**
 * Generador de catálogo .pot para CF7 Option Limiter.
 *
 * Extrae las cadenas traducibles de los archivos PHP del plugin usando el
 * dominio de texto 'cf7-option-limiter' y produce un archivo .pot estándar
 * compatible con herramientas de internacionalización de WordPress.
 *
 * Soporta tanto cadenas singulares (__ , _e, _x, etc.) como plurales
 * (_n, _nx) generando las entradas msgid/msgid_plural/msgstr[N] correctas.
 *
 * Uso: php scripts/make-pot.php [ruta_del_plugin] [ruta_salida.pot]
 */

$plugin_dir = $argv[1] ?? dirname( __DIR__ ); // Directorio raíz del plugin (por defecto el padre de scripts/).
$output     = $argv[2] ?? $plugin_dir . '/languages/cf7-option-limiter.pot'; // Archivo .pot de salida.
$domain     = 'cf7-option-limiter'; // Dominio de texto que deben usar las llamadas traducibles.
$domain_re  = preg_quote( $domain, '/' ); // Escapa el dominio para usarlo dentro de una regex.

// Funciones de localización singulares (WordPress).
$single_funcs = array( '__', 'esc_html__', 'esc_attr__', '_e', 'esc_html_e', 'esc_attr_e', '_x', 'esc_html_x', 'esc_attr_x' );
// Funciones de localización con plurales.
$plural_funcs = array( '_n', '_nx' );

// Patrón para singulares: func( 'cadena' [, 'contexto']?, 'dominio' ).
$single_pattern = '/(' . implode( '|', array_map( 'preg_quote', $single_funcs, array_fill( 0, count( $single_funcs ), '/' ) ) ) . ')\s*\(\s*' .
                  '[\'"]' . '([^\'"]*)' . '[\'"]\s*' . // Primer argumento: la cadena.
                  '(?:,\s*[\'"][^\'"]*[\'"]\s*)?' . // Argumento opcional (contexto en _x).
                  ',\s*[\'"]' . $domain_re . '[\'"]\s*' . // Dominio obligatorio al final.
                  '\)/U'; // Modo "ungreedy" para no tragarse varias llamadas.

// Patrón para plurales: func( 'singular', 'plural' [, $count o contexto...], 'dominio' ).
// Permite un argumento no citado (p. ej. $count) antes del dominio, ya que _n/_nx lo requieren.
$plural_pattern = '/(' . implode( '|', array_map( 'preg_quote', $plural_funcs, array_fill( 0, count( $plural_funcs ), '/' ) ) ) . ')\s*\(\s*' .
                  '[\'"]' . '([^\'"]*)' . '[\'"]\s*,\s*' . // Primer argumento: cadena singular.
                  '[\'"]' . '([^\'"]*)' . '[\'"]\s*' . // Segundo argumento: cadena plural.
                  '(?:,\s*[^,\'"]+?)?\s*' . // Argumento no citado opcional (p. ej. $count) o contexto.
                  '(?:,\s*[\'"][^\'"]*[\'"]\s*)?' . // Contexto opcional citado (en _nx).
                  ',\s*[\'"]' . $domain_re . '[\'"]\s*' . // Dominio obligatorio al final.
                  '\)/U'; // Modo "ungreedy".

$singular_entries = array(); // Mapa singular -> metadata (archivo, línea).
$plural_entries   = array(); // Mapa "singular\0plural" -> metadata.

$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir, FilesystemIterator::SKIP_DOTS ) ); // Recorre el árbol de archivos.
foreach ( $iterator as $file ) { // Evalúa cada archivo encontrado.
    if ( $file->getExtension() !== 'php' ) { // Solo procesa archivos PHP.
        continue;
    }
    $path = $file->getPathname(); // Ruta completa del archivo.
    if ( strpos( $path, '/tests/' ) !== false || strpos( $path, '/node_modules/' ) !== false || strpos( $path, '/vendor/' ) !== false ) { // Excluye carpetas no del plugin.
        continue;
    }
    $lines = @file( $path ); // Lee el archivo línea a línea.
    if ( false === $lines ) { // Omite archivos que no se puedan leer.
        continue;
    }
    $rel = str_replace( $plugin_dir, '', $path ); // Quita el prefijo del directorio del plugin.
    $rel = str_replace( '\\', '/', $rel ); // Normaliza separadores a barra inclinada (Windows -> Unix).
    if ( '' === $rel ) { // Si el archivo está en la raíz del plugin, usa solo su nombre.
        $rel = '/' . basename( $path );
    }
    if ( substr( $rel, 0, 1 ) !== '/' ) { // Asegura barra inicial para que el .pot sea estable entre sistemas (Linux quita el prefijo sin barra; Windows la conserva via la barra invertida).
        $rel = '/' . $rel;
    }
    foreach ( $lines as $index => $line ) { // Examina cada línea.
        // Extrae plurales primero (tienen más argumentos).
        if ( preg_match_all( $plural_pattern, $line, $matches, PREG_SET_ORDER ) ) { // Busca llamadas _n/_nx en la línea.
            foreach ( $matches as $m ) { // Reúne cada coincidencia.
                $singular = $m[2]; // Texto singular.
                $plural   = $m[3]; // Texto plural.
                if ( '' === $singular || '' === $plural ) { // Ignora cadenas vacías.
                    continue;
                }
                $key = $singular . "\0" . $plural; // Clave compuesta para evitar colisiones.
                // Selecciona la primera ubicación por ruta ordenada, independientemente del orden de lectura.
                if ( ! isset( $plural_entries[ $key ] ) || strcmp( $rel, $plural_entries[ $key ]['file'] ) < 0 ) {
                    $plural_entries[ $key ] = array( 'file' => $rel, 'line' => $index + 1, 'singular' => $singular, 'plural' => $plural );
                }
            }
        }
        // Extrae singulares.
        if ( preg_match_all( $single_pattern, $line, $matches, PREG_SET_ORDER ) ) { // Busca llamadas singulares en la línea.
            foreach ( $matches as $m ) { // Reúne cada coincidencia.
                $string = $m[2]; // Texto traducible capturado.
                if ( '' === $string ) { // Ignora cadenas vacías.
                    continue;
                }
                // Selecciona la primera ubicación por ruta ordenada, independientemente del orden de lectura.
                if ( ! isset( $singular_entries[ $string ] ) || strcmp( $rel, $singular_entries[ $string ]['file'] ) < 0 ) {
                    $singular_entries[ $string ] = array( 'file' => $rel, 'line' => $index + 1 );
                }
            }
        }
    }
}

if ( empty( $singular_entries ) && empty( $plural_entries ) ) { // Avisa si no se extrajo ninguna cadena.
    fwrite( STDERR, "Advertencia: no se extrajeron cadenas con el dominio '{$domain}'.\n" );
}

ksort( $singular_entries ); // Ordena singulares por cadena para un diff estable.
ksort( $plural_entries ); // Ordena plurales por clave para un diff estable.

$out  = "msgid \"\"\n"; // Cabecera estándar de un archivo .pot.
$out .= "msgstr \"\"\n";
$out .= "\"Project-Id-Version: CF7 Option Limiter\\n\"\n";
$out .= "\"Report-Msgid-Bugs-To: https://github.com/djSaBaS/CF7-Limitador-de-Opciones/issues\\n\"\n";
$out .= "\"MIME-Version: 1.0\\n\"\n";
$out .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$out .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$out .= "\"X-Domain: {$domain}\\n\"\n\n";

foreach ( $singular_entries as $string => $meta ) { // Escribe cada entrada singular del catálogo.
    $out .= "#: {$meta['file']}:{$meta['line']}\n"; // Referencia al archivo de origen.
    $out .= 'msgid "' . escape_pot( $string ) . "\"\n"; // Cadena original.
    $out .= "msgstr \"\"\n\n"; // Traducción vacía (por definir).
}

foreach ( $plural_entries as $entry ) { // Escribe cada entrada plural del catálogo.
    $out .= "#: {$entry['file']}:{$entry['line']}\n"; // Referencia al archivo de origen.
    $out .= 'msgid "' . escape_pot( $entry['singular'] ) . "\"\n"; // Cadena singular.
    $out .= 'msgid_plural "' . escape_pot( $entry['plural'] ) . "\"\n"; // Cadena plural.
    $out .= "msgstr[0] \"\"\n"; // Traducción plural índice 0 (por definir).
    $out .= "msgstr[1] \"\"\n\n"; // Traducción plural índice 1 (por definir).
}

if ( ! is_dir( dirname( $output ) ) ) { // Crea la carpeta de salida si no existe.
    mkdir( dirname( $output ), 0755, true );
}

file_put_contents( $output, $out ); // Guarda el archivo .pot generado.
echo "Generado {$output} con " . count( $singular_entries ) . " singulares y " . count( $plural_entries ) . " plurales.\n"; // Informa el resultado por salida estándar.

/**
 * Escapa una cadena para su inclusión segura dentro de un msgid de gettext.
 *
 * @param string $s Texto a escapar.
 * @return string Texto con las comillas y barras escapadas.
 */
function escape_pot( $s ) { // Función auxiliar de escapado para el formato .pot.
    return str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $s ); // Duplica barras y escapa comillas.
}
