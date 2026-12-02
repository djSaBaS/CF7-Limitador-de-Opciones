<?php
/**
 * Tests unitarios para CF7_OptionLimiter_Limiter (Fase 3 Lote 5).
 *
 * Tests de alto nivel para el filtrado de form tags.
 */

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class LimiterTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setup();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Invoca el método protegido sanitize_data por reflexión.
     */
    private function call_sanitize_data( array $data ): array {
        $method = new ReflectionMethod( CF7_OptionLimiter_Repository::class, 'sanitize_data' );
        $method->setAccessible( true );
        return $method->invoke( null, $data );
    }

    /**
     * Verifica que el método sanitize_data normaliza correctamente los enteros.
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
     * Verifica que max_count nunca baja de 1.
     */
    public function test_sanitize_data_enforces_min_max_count(): void {
        $clean = $this->call_sanitize_data( array(
            'max_count' => '0',
        ) );
        $this->assertSame( 1, $clean['max_count'] );
    }

    /**
     * Verifica que periodos inválidos se normalizan a 'none'.
     */
    public function test_sanitize_data_invalid_period_defaults_none(): void {
        $clean = $this->call_sanitize_data( array(
            'limit_period' => 'month',
        ) );
        $this->assertSame( 'none', $clean['limit_period'] );
    }

    /**
     * Verifica que los periodos válidos se conservan.
     */
    public function test_sanitize_data_valid_periods_kept(): void {
        foreach ( array( 'none', 'hour', 'day', 'week' ) as $period ) {
            $clean = $this->call_sanitize_data( array( 'limit_period' => $period ) );
            $this->assertSame( $period, $clean['limit_period'] );
        }
    }

    /**
     * Verifica que el nombre de tabla principal usa el prefijo correcto.
     */
    public function test_schema_get_table_name_uses_prefix(): void {
        $this->assertSame( 'wp_cf7_option_limits', CF7_OptionLimiter_Schema::get_table_name() );
    }

    /**
     * Verifica que el nombre de tabla respeta un prefijo personalizado.
     */
    public function test_schema_get_table_name_respects_custom_prefix(): void {
        $GLOBALS['wpdb'] = new stdClass();
        $GLOBALS['wpdb']->prefix = 'custom_';
        $this->assertSame( 'custom_cf7_option_limits', CF7_OptionLimiter_Schema::get_table_name() );
    }
}