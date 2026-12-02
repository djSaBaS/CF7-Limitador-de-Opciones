<?php
// Importa el entorno de funciones simuladas y el ejecutor de pruebas.
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Valida la minimización del registro y los límites del endpoint.
 */
class SecurityTest extends TestCase {
    // Conserva la conexión simulada anterior para evitar interferencias entre pruebas.
    private $originalDb;

    // Almacena el contador temporal sin acceder a una base de datos real.
    private $state = false;

    // Permite simular fallos de persistencia.
    private bool $canSave = true;

    protected function setUp(): void {
        // Inicializa el entorno de pruebas.
        parent::setUp();
        // Prepara las funciones de WordPress simuladas.
        Monkey\setup();
        // Conserva el objeto global anterior.
        $this->originalDb = $GLOBALS['wpdb'];
        // Simula la conexión y registra las llamadas de bloqueo.
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public bool $canLock = true;
            public int $released = 0;
            public function prepare( $query, $value ) {
                // Devuelve una consulta identificable para la simulación.
                return $query;
            }
            public function get_var( $query ) {
                // Simula la liberación del bloqueo.
                if ( strpos( $query, 'RELEASE_LOCK' ) !== false ) {
                    ++$this->released;
                    return '1';
                }
                // Devuelve el resultado de la adquisición del bloqueo.
                return $this->canLock ? '1' : '0';
            }
        };
        // Recupera el estado temporal simulado.
        Functions\when( 'get_transient' )->alias( function () { return $this->state; } );
        // Guarda el contador únicamente cuando el almacenamiento está disponible.
        Functions\when( 'set_transient' )->alias( function ( $key, $value, $ttl ) {
            if ( ! $this->canSave ) {
                return false;
            }
            $this->state = $value;
            return true;
        } );
    }

    protected function tearDown(): void {
        // Restaura la conexión previa.
        $GLOBALS['wpdb'] = $this->originalDb;
        // Finaliza las simulaciones.
        Monkey\tearDown();
        // Completa el cierre del entorno.
        parent::tearDown();
    }

    private function consume( int $timestamp ): int {
        // Invoca el contador protegido con un reloj fijo para evitar pruebas inestables.
        $method = new ReflectionMethod( CF7_OptionLimiter_RateLimiter::class, 'consume' );
        // Habilita el acceso exclusivamente para esta prueba.
        $method->setAccessible( true );
        // Utiliza una cuota pequeña para comprobar los límites.
        return $method->invoke( null, 'test_key', 2, $timestamp );
    }

    public function test_rate_limit_blocks_and_recovers(): void {
        // Verifica las dos solicitudes permitidas.
        $this->assertSame( 200, $this->consume( 120 ) );
        $this->assertSame( 200, $this->consume( 121 ) );
        // Bloquea la tercera solicitud dentro de la misma ventana.
        $this->assertSame( 429, $this->consume( 122 ) );
        // Restablece el contador en la ventana siguiente.
        $this->assertSame( 200, $this->consume( 180 ) );
        // Verifica que se libera el bloqueo también al rechazar una solicitud.
        $this->assertSame( 4, $GLOBALS['wpdb']->released );
    }

    public function test_rate_limit_fails_closed_when_storage_fails(): void {
        // Simula un error de escritura del contador.
        $this->canSave = false;
        // Comprueba que no se concede acceso sin contabilizar la solicitud.
        $this->assertSame( 503, $this->consume( 120 ) );
        // Confirma que el bloqueo se libera pese al error.
        $this->assertSame( 1, $GLOBALS['wpdb']->released );
    }

    public function test_rate_limit_fails_closed_when_lock_fails(): void {
        // Simula un bloqueo de base de datos no disponible.
        $GLOBALS['wpdb']->canLock = false;
        // Verifica el rechazo y que no se modifica el estado temporal.
        $this->assertSame( 503, $this->consume( 120 ) );
        $this->assertFalse( $this->state );
        $this->assertSame( 0, $GLOBALS['wpdb']->released );
    }

    public function test_logger_drops_sensitive_context_in_both_modes(): void {
        // Prepara datos sintéticos que nunca deben llegar al archivo.
        $context = array(
            'form_id' => 42, 'success' => true, 'option_value' => 'private@example.test',
            'field_name' => 'private', 'payload_recibido' => array( 'password' => 'secret' ),
            'query' => 'SELECT private', 'db_error' => 'private error',
            'custom_message' => 'private message', 'message' => 'private text',
            'raw_signature' => 'hash', 'rule_id' => 'private',
        );
        // Accede a la política central de minimización.
        $method = new ReflectionMethod( CF7_OptionLimiter_Logger::class, 'normalize_context' );
        // Permite probar el método protegido.
        $method->setAccessible( true );
        // Comprueba que ambos modos conservan exclusivamente las métricas válidas.
        $expected = array( 'form_id' => 42, 'success' => true );
        $this->assertSame( $expected, $method->invoke( null, $context, false ) );
        $this->assertSame( $expected, $method->invoke( null, $context, true ) );
        // Comprueba que un contexto totalmente sensible no activa ningún retorno alternativo.
        $this->assertSame( array(), $method->invoke( null, array( 'query' => 'secret' ), false ) );
    }
}
