<?php
/**
 * Tests unitarios para CF7_OptionLimiter_Schema (Fase 3 Lote 5, Opción A).
 *
 * Se cubre el calculo de nombres de tabla con el prefijo del mock $wpdb.
 * El resto (activate/migraciones) depende de dbDelta y queda cubierto por el
 * arnes tests/run-tests.php que se mantiene en paralelo.
 */

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setup();
        // Asegura un prefijo conocido para los nombres de tabla.
        $GLOBALS['wpdb'] = new stdClass();
        $GLOBALS['wpdb']->prefix = 'wp_';
    }

    protected function tearDown(): void {
        Monkey\teardown();
        parent::tearDown();
    }

    /**
     * El nombre de la tabla principal respeta el prefijo.
     */
    public function test_get_table_name_uses_prefix(): void {
        $this->assertSame( 'wp_cf7_option_limits', CF7_OptionLimiter_Schema::get_table_name() );
    }

    /**
     * Un prefijo distinto se refleja en la tabla principal.
     */
    public function test_get_table_name_respects_custom_prefix(): void {
        $GLOBALS['wpdb']->prefix = 'xyz_';
        $this->assertSame( 'xyz_cf7_option_limits', CF7_OptionLimiter_Schema::get_table_name() );
    }
}