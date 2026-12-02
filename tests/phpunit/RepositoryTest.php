<?php
/**
 * Tests unitarios para CF7_OptionLimiter_Repository (Fase 3 Lote 5, Opción A).
 *
 * Se cubre sanitize_data() (protegido, invocado por reflexion) que valida
 * enteros, periodos permitidos y sanitizacion de campos. No requiere $wpdb.
 */

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class RepositoryTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setup();
    }

    protected function tearDown(): void {
        Monkey\teardown();
        parent::tearDown();
    }

    /**
     * Invoca el metodo protegido sanitize_data() por reflexion.
     */
    private function call_sanitize_data( array $data ): array {
        $method = new ReflectionMethod( CF7_OptionLimiter_Repository::class, 'sanitize_data' );
        $method->setAccessible( true );
        return $method->invoke( null, $data );
    }

    /**
     * Los campos enteros se normalizan correctamente.
     */
    public function test_sanitize_data_normalizes_integers(): void {
        $clean = $this->call_sanitize_data( array(
            'form_id'       => '42',
            'max_count'     => '10',
            'current_count' => '3',
            'hide_exhausted' => true,
        ) );
        $this->assertSame( 42, $clean['form_id'] );
        $this->assertSame( 10, $clean['max_count'] );
        $this->assertSame( 3, $clean['current_count'] );
        $this->assertSame( 1, $clean['hide_exhausted'] );
    }

    /**
     * max_count nunca baja de 1 y current_count nunca es negativo.
     */
    public function test_sanitize_data_enforces_minima(): void {
        $clean = $this->call_sanitize_data( array(
            'max_count'     => '0',
            'current_count' => '-5',
        ) );
        $this->assertSame( 1, $clean['max_count'] );
        $this->assertSame( 0, $clean['current_count'] );
    }

    /**
     * Un periodo no permitido cae a 'none'.
     */
    public function test_sanitize_data_invalid_period_defaults_none(): void {
        $clean = $this->call_sanitize_data( array( 'limit_period' => 'month' ) );
        $this->assertSame( 'none', $clean['limit_period'] );
    }

    /**
     * Un periodo permitido se conserva.
     */
    public function test_sanitize_data_valid_period_kept(): void {
        foreach ( array( 'none', 'hour', 'day', 'week' ) as $period ) {
            $clean = $this->call_sanitize_data( array( 'limit_period' => $period ) );
            $this->assertSame( $period, $clean['limit_period'] );
        }
    }

    /**
     * Los campos de texto se sanitizan (se eliminan tags) y se aplican defaults.
     */
    public function test_sanitize_data_sanitizes_text_and_defaults(): void {
        $clean = $this->call_sanitize_data( array(
            'field_name'    => '  <b>campo</b>  ',
            'option_value'  => 'opción <script>x</script>',
            'custom_message' => '  hola  ',
        ) );
        $this->assertSame( 'campo', $clean['field_name'] );
        $this->assertSame( 'opción x', $clean['option_value'] );
        $this->assertSame( 'hola', $clean['custom_message'] );
        // Defaults cuando faltan claves.
        $this->assertSame( 0, $clean['form_id'] );
        $this->assertNull( $clean['limit_reset'] );
    }
}
