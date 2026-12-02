<?php
/**
 * Tests de internacionalizacion (Fase 3 Lote 5, i18n).
 *
 * Verifica que CF7_OptionLimiter_I18n::load_textdomain() invoca
 * load_plugin_textdomain con el dominio y la ruta de lenguaje correctos.
 * Antes de este test, el plugin declaraba Text Domain/Domain Path en la cabecera
 * pero NUNCA cargaba el text domain en runtime, asi que las traducciones (.mo)
 * no se aplicaban.
 */

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class I18nTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setup();
    }

    protected function tearDown(): void {
        Monkey\teardown();
        parent::tearDown();
    }

    /**
     * load_plugin_textdomain se invoca con el dominio y la ruta declarados.
     */
    public function test_load_textdomain_uses_correct_domain_and_path(): void {
        Functions\expect( 'load_plugin_textdomain' )
            ->once()
            ->with( 'cf7-option-limiter', false, \Mockery::type( 'string' ) )
            ->andReturn( true );

        $result = CF7_OptionLimiter_I18n::load_textdomain();

        $this->assertTrue( $result );
    }

    /**
     * La ruta pasada a load_plugin_textdomain apunta a /languages del plugin.
     */
    public function test_load_textdomain_path_points_to_languages(): void {
        $captured = null;
        Functions\expect( 'load_plugin_textdomain' )
            ->once()
            ->andReturnUsing( function ( $domain, $override, $path ) use ( &$captured ) {
                $captured = $path;
                return true;
            } );

        CF7_OptionLimiter_I18n::load_textdomain();

        $this->assertStringEndsWith( '/languages', $captured );
        // La ruta es relativa al directorio del plugin (Domain Path: /languages).
        // Usa CF7_OPTION_LIMITER_BASENAME para ser compatible con symlinks.
        $expected_dir = dirname( CF7_OPTION_LIMITER_BASENAME );
        $this->assertStringContainsString( $expected_dir, $captured );
    }
}
