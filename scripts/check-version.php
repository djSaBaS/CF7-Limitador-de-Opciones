<?php
/**
 * Verifica que la versión del plugin esté sincronizada en tres lugares:
 *   1. Cabecera del plugin (campo `Version:` en cf7-option-limiter.php).
 *   2. Constante CF7_OPTION_LIMITER_VERSION.
 *   3. Última entrada `# vX.Y.Z` en versiones.md.
 *
 * Uso: php scripts/check-version.php
 * Sale con código 0 si todo coincide, 1 si hay discrepancia.
 */

$root = dirname( __DIR__ ); // Directorio raíz del plugin.
$fail = false; // Bandera de fallo acumulado.

// 1. Cabecera del plugin.
$main = file_get_contents( $root . '/cf7-option-limiter.php' ); // Lee el archivo principal.
if ( ! preg_match( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/m', $main, $m ) ) { // Extrae la versión de la cabecera.
    fwrite( STDERR, "No se pudo leer la versión de la cabecera del plugin.\n" );
    $fail = true;
    $header_version = null;
} else {
    $header_version = $m[1]; // Versión declarada en la cabecera.
}

// 2. Constante.
if ( ! preg_match( "/define\(\s*'CF7_OPTION_LIMITER_VERSION',\s*'([0-9]+\.[0-9]+\.[0-9]+)'\s*\)/i", $main, $m ) ) { // Extrae la constante.
    fwrite( STDERR, "No se pudo leer CF7_OPTION_LIMITER_VERSION.\n" );
    $fail = true;
    $const_version = null;
} else {
    $const_version = $m[1]; // Versión de la constante.
}

// 3. Última entrada de versiones.md.
$changelog = file( $root . '/versiones.md' ); // Lee el archivo de control de versiones.
$changelog_version = null; // Versión más reciente registrada.
if ( false !== $changelog ) { // Procesa línea a línea buscando la primera entrada de versión.
    foreach ( $changelog as $line ) { // Recorre el archivo.
        if ( preg_match( '/^#\s+v?([0-9]+\.[0-9]+\.[0-9]+)/', $line, $m ) ) { // Detecta una cabecera de versión.
            $changelog_version = $m[1]; // La primera encontrada (la más reciente, al inicio del archivo).
            break;
        }
    }
}
if ( null === $changelog_version ) { // Avisa si no hay entrada de versión.
    fwrite( STDERR, "No se encontró ninguna entrada de versión en versiones.md.\n" );
    $fail = true;
}

// Compara los valores disponibles.
if ( $header_version !== null && $const_version !== null && $header_version !== $const_version ) { // Comprueba cabecera vs constante.
    fwrite( STDERR, "Discrepancia: cabecera ({$header_version}) != constante ({$const_version}).\n" );
    $fail = true;
}
if ( $header_version !== null && $changelog_version !== null && $header_version !== $changelog_version ) { // Comprueba cabecera vs changelog.
    fwrite( STDERR, "Discrepancia: cabecera ({$header_version}) != versiones.md ({$changelog_version}).\n" );
    $fail = true;
}

if ( $fail ) { // Finaliza con error si hubo alguna discrepancia.
    fwrite( STDERR, "ERROR: la versión no está sincronizada.\n" );
    exit( 1 );
}

echo "OK: versión sincronizada en {$header_version}.\n"; // Informa éxito.
exit( 0 );
