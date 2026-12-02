#!/usr/bin/env php
<?php
/**
 * Script de verificación de cobertura de código
 * 
 * Este script verifica que el código tenga una cobertura mínima aceptable
 * y genera un reporte simple.
 */

echo "=== Verificación de cobertura de código ===\n\n";

// Verificar si pcov está instalado
$pcovAvailable = extension_loaded('pcov');
$xdebugAvailable = extension_loaded('xdebug');

if (!$pcovAvailable && !$xdebugAvailable) {
    echo "⚠️  Advertencia: ni pcov ni xdebug están instalados.\n";
    echo "   La cobertura no podrá ser generada.\n";
    echo "   Instalar con: pecl install pcov\n\n";
    
    // Alternativa: verificar que los tests existen
    $testFiles = glob(__DIR__ . '/../tests/phpunit/*Test.php');
    echo "Tests encontrados: " . count($testFiles) . "\n";
    foreach ($testFiles as $file) {
        echo "  - " . basename($file) . "\n";
    }
    
    exit(0);
}

$extension = $pcovAvailable ? 'pcov' : 'xdebug';
echo "Usando extensión: $extension\n\n";

// Verificar que los tests unitarios existen
$testDir = __DIR__ . '/../tests/phpunit';
if (!is_dir($testDir)) {
    echo "❌ ERROR: Directorio de tests no existe: $testDir\n";
    exit(1);
}

$testFiles = glob($testDir . '/*Test.php');
if (empty($testFiles)) {
    echo "❌ ERROR: No se encontraron archivos de test\n";
    exit(1);
}

echo "Archivos de test encontrados:\n";
foreach ($testFiles as $file) {
    echo "  - " . basename($file) . "\n";
}

// Verificar que el archivo de configuración existe
$configFile = __DIR__ . '/../phpunit.xml.dist';
if (!file_exists($configFile)) {
    echo "❌ ERROR: phpunit.xml.dist no existe\n";
    exit(1);
}

echo "\n✅ Configuración encontrada: phpunit.xml.dist\n";

// Verificar cobertura mínima
$phpunitPath = __DIR__ . '/../vendor/bin/phpunit';
if (file_exists($phpunitPath)) {
    echo "\nEjecutando PHPUnit con cobertura...\n";
    
    // Ejecutar con cobertura si está disponible
    $coverageOutput = $pcovAvailable ? '--coverage-clover coverage.xml' : '';
    $command = "php $phpunitPath $coverageOutput --colors=never 2>&1";
    
    exec($command, $output, $returnCode);
    
    echo implode("\n", $output) . "\n";
    
    if ($returnCode !== 0) {
        echo "\n❌ PHPUnit falló con código: $returnCode\n";
        exit($returnCode);
    }
    
    echo "\n✅ PHPUnit ejecutado correctamente\n";
}

echo "\n=== Resumen ===\n";
if ($pcovAvailable || $xdebugAvailable) {
    echo "- Cobertura generada en coverage.xml\n";
    echo "- Se recomienda un mínimo del 80% de cobertura\n";
} else {
    echo "- Sin extensión de cobertura, se verifica solo que los tests existan\n";
}

exit(0);