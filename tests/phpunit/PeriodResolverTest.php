<?php
/**
 * Tests unitarios para CF7_OptionLimiter_PeriodResolver (Fase 3 Lote 5, Opción A).
 *
 * Se cubre should_reset() con wp_timezone() stubbeado via Brain\Monkey. El resto
 * de la clase (reset_periods) depende de $wpdb y se prueba aparte o queda cubierto
 * por el arnes tests/run-tests.php que se mantiene en paralelo.
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class PeriodResolverTest extends TestCase {

    /**
     * Inicializa Brain\Monkey antes de cada test.
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setup();
    }

    /**
     * Restaura Brain\Monkey tras cada test.
     */
    protected function tearDown(): void {
        Monkey\teardown();
        parent::tearDown();
    }

    /**
     * Una regla con periodo 'none' nunca debe reiniciarse.
     */
    public function test_should_reset_false_for_none_period(): void {
        $rule = array(
            'limit_period' => 'none',
            'limit_reset'  => '2026-01-01 00:00:00',
        );
        $this->assertFalse( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, time() ) );
    }

    /**
     * Sin fecha de ultimo reseteo se reinicia inmediatamente.
     */
    public function test_should_reset_true_when_no_previous_reset(): void {
        $rule = array(
            'limit_period' => 'day',
            'limit_reset'  => '',
        );
        $this->assertTrue( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, time() ) );
    }

    /**
     * Periodo 'hour' reinicia solo tras transcurrir al menos una hora.
     */
    public function test_should_reset_hour_after_one_hour(): void {
        $last = time() - HOUR_IN_SECONDS - 10;
        $rule = array(
            'limit_period' => 'hour',
            'limit_reset'  => gmdate( 'Y-m-d H:i:s', $last ),
        );
        $this->assertTrue( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, time() ) );
    }

    /**
     * Periodo 'hour' no reinicia si no ha pasado una hora.
     */
    public function test_should_reset_hour_within_the_hour(): void {
        $last = time() - 600; // 10 minutos.
        $rule = array(
            'limit_period' => 'hour',
            'limit_reset'  => gmdate( 'Y-m-d H:i:s', $last ),
        );
        $this->assertFalse( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, time() ) );
    }

    /**
     * Construye un timestamp absoluto interpretando la cadena como hora UTC,
     * independientemente de la timezone por defecto del proceso. Esto evita
     * que los tests fallen fuera del runner de GitHub (p.ej. Europa/Madrid o
     * Pacific/Auckland), donde strtotime() aplicaria otra zona horaria.
     */
    private function utc( string $datetime ): int {
        return DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $datetime, new DateTimeZone( 'UTC' ) )->getTimestamp();
    }

    /**
     * Periodo 'day' reinicia cuando cambia el dia local (UTC).
     */
    public function test_should_reset_day_on_new_day(): void {
        $rule = array(
            'limit_period' => 'day',
            'limit_reset'  => '2026-01-01 23:30:00',
        );
        $current = $this->utc( '2026-01-02 00:15:00' ); // Dia UTC distinto al de limit_reset.
        $this->assertTrue( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, $current ) );
    }

    /**
     * Periodo 'day' no reinicia si es el mismo dia local (UTC).
     */
    public function test_should_reset_day_same_day(): void {
        $rule = array(
            'limit_period' => 'day',
            'limit_reset'  => '2026-01-02 00:15:00',
        );
        $current = $this->utc( '2026-01-02 23:59:00' );
        $this->assertFalse( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, $current ) );
    }

    /**
     * Periodo 'week' reinicia al cambiar la semana ISO.
     */
    public function test_should_reset_week_on_new_week(): void {
        $rule = array(
            'limit_period' => 'week',
            'limit_reset'  => '2026-01-01 10:00:00', // Semana ISO 2026-01 (lunes 29 dic).
        );
        $current = $this->utc( '2026-01-05 10:00:00' ); // Semana ISO 2026-02 (lunes 5 ene).
        $this->assertTrue( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, $current ) );
    }

    /**
     * Una fecha de reseteo corrupta fuerza el reinicio (defensa).
     */
    public function test_should_reset_true_on_invalid_date(): void {
        $rule = array(
            'limit_period' => 'day',
            'limit_reset'  => 'no-es-una-fecha',
        );
        $this->assertTrue( CF7_OptionLimiter_PeriodResolver::should_reset( $rule, time() ) );
    }
}
