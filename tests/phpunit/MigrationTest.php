<?php
/**
 * Tests de migración SQL para CF7 Option Limiter
 * 
 * Estos tests verifican que los scripts SQL se ejecuten correctamente
 * contra MySQL 5.7 y 8.0.
 */

use PHPUnit\Framework\TestCase;

class MigrationTest extends TestCase {

    private $pdo;

    protected function setUp(): void {
        parent::setUp();
        
        // Conectar a MySQL (debería ser configurado en CI)
        $host = getenv('MYSQL_HOST') ?: '127.0.0.1';
        $user = getenv('MYSQL_USER') ?: 'root';
        $pass = getenv('MYSQL_PASSWORD') ?: '';
        $db = getenv('MYSQL_DATABASE') ?: 'test_migration';
        
        try {
            $this->pdo = new PDO(
                "mysql:host=$host;dbname=$db;charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            $this->markTestSkipped('MySQL no disponible para tests de migración');
        }
    }

    protected function tearDown(): void {
        // Limpiar tablas creadas
        $this->pdo->exec('DROP TABLE IF EXISTS cf7_option_limits');
        $this->pdo->exec('DROP TABLE IF EXISTS cf7_option_limits_overrides');
        parent::tearDown();
    }

    /**
     * Ejecuta un archivo SQL contra la base de datos de prueba
     */
    private function executeSqlFile(string $filePath): void {
        if (!file_exists($filePath)) {
            $this->markTestSkipped("Archivo SQL no encontrado: $filePath");
        }
        
        $sql = file_get_contents($filePath);
        $sql = str_replace('{prefix}', 'cf7_', $sql);
        
        // Ejecutar SQL
        $this->pdo->exec($sql);
    }

    /**
     * Test que ejecuta el script de creación de tabla principal
     */
    public function testCreateMainTable(): void {
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Verificar que la tabla existe
        $stmt = $this->pdo->query("SHOW TABLES LIKE 'cf7_option_limits'");
        $this->assertGreaterThan(0, $stmt->rowCount(), 'La tabla cf7_option_limits no fue creada');
    }

    /**
     * Test que verifica la estructura de la tabla
     */
    public function testTableStructure(): void {
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Verificar columnas
        $stmt = $this->pdo->query('SHOW COLUMNS FROM cf7_option_limits');
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $expectedColumns = [
            'id',
            'form_id',
            'field_name',
            'option_value',
            'hide_exhausted',
            'max_count',
            'current_count',
            'limit_period',
            'limit_reset',
            'custom_message',
            'created_at',
            'updated_at'
        ];
        
        foreach ($expectedColumns as $column) {
            $this->assertContains($column, $columns, "Falta columna: $column");
        }
    }

    /**
     * Test que verifica el índice único
     */
    public function testUniqueIndex(): void {
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Verificar que el índice único existe
        $stmt = $this->pdo->query(
            'SHOW INDEX FROM cf7_option_limits WHERE Key_name = "unique_limit"'
        );
        
        $this->assertGreaterThan(0, $stmt->rowCount(), 'El índice único no fue creado');
    }

    /**
     * Test de inserción y recuperación de datos
     */
    public function testInsertAndRetrieve(): void {
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Insertar un registro
        $stmt = $this->pdo->prepare(
            'INSERT INTO cf7_option_limits (form_id, field_name, option_value, max_count) 
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([1, 'menu', 'pizza', 5]);
        
        // Recuperar el registro
        $stmt = $this->pdo->prepare(
            'SELECT * FROM cf7_option_limits WHERE form_id = ? AND field_name = ? AND option_value = ?'
        );
        $stmt->execute([1, 'menu', 'pizza']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($row, 'El registro no fue recuperado');
        $this->assertEquals(5, (int)$row['max_count'], 'El valor de max_count no coincide');
    }

    /**
     * Test de migración incremental: update_001_rename_last_reset.sql
     */
    public function testMigrationUpdate001(): void {
        // Primero crear la tabla base
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Verificar que limit_reset existe
        $stmt = $this->pdo->query('SHOW COLUMNS FROM cf7_option_limits LIKE "limit_reset"');
        $this->assertGreaterThan(0, $stmt->rowCount(), 'La columna limit_reset no existe');
        
        // Ejecutar migración (renombrar columna)
        $migrationFile = dirname(__DIR__, 2) . '/sql/update_001_rename_last_reset.sql';
        if (file_exists($migrationFile)) {
            $this->executeSqlFile($migrationFile);
            echo "Migración update_001 ejecutada\n";
        } else {
            $this->markTestSkipped('Archivo de migración update_001 no encontrado');
        }
    }

    /**
     * Test de migración incremental: update_003_add_hide_exhausted_column.sql
     */
    public function testMigrationUpdate003(): void {
        // Primero crear la tabla base
        $this->executeSqlFile(dirname(__DIR__, 2) . '/sql/create_table.sql');
        
        // Ejecutar migración (añadir columna)
        $migrationFile = dirname(__DIR__, 2) . '/sql/update_003_add_hide_exhausted_column.sql';
        if (file_exists($migrationFile)) {
            $this->executeSqlFile($migrationFile);
            
            // Verificar que la columna se añadió
            $stmt = $this->pdo->query('SHOW COLUMNS FROM cf7_option_limits LIKE "hide_exhausted"');
            $this->assertGreaterThan(0, $stmt->rowCount(), 'La columna hide_exhausted no fue añadida');
            echo "Migración update_003 ejecutada\n";
        } else {
            $this->markTestSkipped('Archivo de migración update_003 no encontrado');
        }
    }
}