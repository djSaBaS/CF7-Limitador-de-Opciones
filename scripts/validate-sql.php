#!/usr/bin/env php
<?php
/**
 * Script de validación SQL para dbDelta
 * 
 * Este script valida que el SQL del esquema sea compatible con dbDelta
 * y verifica que no haya problemas de formato que puedan causar errores.
 */

// Cargar el archivo SQL
$sql_file = __DIR__ . '/../sql/create_table.sql';
$sql_content = file_get_contents($sql_file);

if ($sql_content === false) {
    echo "ERROR: No se pudo leer el archivo SQL: $sql_file\n";
    exit(1);
}

echo "=== Validación SQL para dbDelta ===\n\n";

// Reemplazar el prefijo
$sql_content = str_replace('{prefix}', 'wp_', $sql_content);

// Verificar requisitos de dbDelta
$errors = [];

// 1. Verificar que cada línea de columna tenga dos espacios al inicio (requisito de dbDelta)
$lines = explode("\n", $sql_content);

foreach ($lines as $line_num => $line) {
    // Saltar comentarios y líneas vacías
    if (trim($line) === '' || strpos($line, '--') === 0) {
        continue;
    }
    
    // Verificar que las líneas de columna tengan al menos 2 espacios de indentación
    if (preg_match('/^\s{0,1}[a-zA-Z]/', $line) && !preg_match('/^\s{2,}/', $line)) {
        // Línea de columna sin indentación adecuada
        if (!preg_match('/^CREATE TABLE|^PRIMARY KEY|^UNIQUE KEY|^ENGINE|^COLLATE|^DEFAULT/', trim($line))) {
            $errors[] = "Línea " . ($line_num + 1) . ": Falta indentación adecuada para dbDelta";
        }
    }
}

// 2. Verificar cláusulas clave
$sql_lower = strtolower($sql_content);
if (strpos($sql_lower, 'create table') === false) {
    $errors[] = "Falta cláusula CREATE TABLE";
}
if (strpos($sql_lower, 'primary key') === false) {
    $errors[] = "Falta cláusula PRIMARY KEY";
}

// 3. Verificar que no haya comentarios dentro de las definiciones de columnas
foreach ($lines as $line_num => $line) {
    $trimmed = trim($line);
    
    // Detectar inicio de definición de columnas
    if (preg_match('/^\w+\s+\w+\s+/', $trimmed) && !preg_match('/^(PRIMARY|UNIQUE|KEY|FOREIGN|CONSTRAINT|ENGINE|COLLATE|DEFAULT)/i', $trimmed)) {
        // Línea que parece ser definición de columna
        if (strpos($trimmed, '--') !== false || strpos($trimmed, '#') !== false) {
            $errors[] = "Línea " . ($line_num + 1) . ": Comentario dentro de definición de columna (dbDelta lo ignorará)";
        }
    }
}

// 4. Verificar espacio doble después de PRIMARY KEY (requisito de dbDelta)
// dbDelta requiere dos espacios entre "PRIMARY KEY" y el nombre de la clave
if (preg_match('/PRIMARY KEY (?!\s)/', $sql_content)) {
    $errors[] = "PRIMARY KEY debe tener dos espacios después: 'PRIMARY KEY  key_name'";
}

// 5. Verificar clave única - debe tener dos espacios después de "UNIQUE KEY"
if (preg_match('/UNIQUE KEY (?!\s)/', $sql_content)) {
    $errors[] = "UNIQUE KEY debe tener dos espacios después: 'UNIQUE KEY  key_name'";
}

// Mostrar resultados
if (empty($errors)) {
    echo "✅ SQL válido para dbDelta\n";
    echo "✅ No se detectaron problemas de formato críticos\n";
    echo "\nNotas:\n";
    echo "- dbDelta requiere dos espacios entre cláusulas clave (PRIMARY KEY, UNIQUE KEY)\n";
    echo "- Las líneas de columnas deben tener al menos 2 espacios de indentación\n";
    echo "- Comentarios SQL (--) pueden causar problemas en definiciones de columnas\n";
    echo "- dbDelta es sensible a espacios en blanco y formatos específicos\n";
    exit(0);
} else {
    echo "❌ Se encontraron " . count($errors) . " problema(s) potencial(es):\n\n";
    foreach ($errors as $error) {
        echo "  - $error\n";
    }
    echo "\nRevisa el archivo: $sql_file\n";
    exit(1);
}