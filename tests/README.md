# Carpeta `tests`

Contiene el script `run-tests.php`, encargado de ejecutar las comprobaciones automáticas sin depender de una instalación completa de WordPress. Este archivo define stubs de funciones, carga el plugin y verifica los flujos principales: migraciones, hooks, guardado de reglas, reseteo de contadores y operaciones de limpieza durante la desactivación o desinstalación. También comprueba que los formularios ocultos se impriman en el pie del administrador, que el script los reconstruya con los nonces localizados y que las acciones de liberar o eliminar mantengan las protecciones originales de Contact Form 7.

---

## Documentación técnica

### Contenido de la carpeta

La carpeta `tests/` contiene el arnés de pruebas del plugin. A diferencia de un suite PHPUnit estándar, el plugin implementa su **propio corredor de tests** (`run-tests.php`) con stubs de las clases de WordPress/CF7 y un sistema de aserciones mínimo. Esto permite ejecutar las pruebas sin un entorno WordPress completo.

```
tests/
├── phpunit/           # Tests unitarios con PHPUnit + Brain\Monkey
│   ├── bootstrap.php  # Bootstrap de PHPUnit
│   ├── PeriodResolverTest.php
│   ├── RepositoryTest.php
│   ├── I18nTest.php
│   ├── SchemaTest.php
│   └── LimiterTest.php
├── e2e/               # Tests end-to-end con Playwright
│   └── limiter.spec.js
├── run-tests.php      # Arnés principal
└── README.md          # Este archivo
```

### Archivos

| Archivo | Tamaño aprox. | Responsabilidad principal |
|---------|--------------|---------------------------|
| `run-tests.php` | ~30 KB | Corredor autónomo: define stubs (WP_Error, WPCF7_Submission, $wpdb, etc.), carga las clases del plugin y ejecuta los casos de prueba. |
| `README.md` | ~1 KB | Instrucciones breves de ejecución (este archivo). |
| `phpunit/` | ~4 KB | Tests unitarios con PHPUnit + Brain\Monkey. |
| `e2e/limiter.spec.js` | ~3.3 KB | Tests E2E con Playwright para flujos críticos. |

### Funciones / clases principales (en `run-tests.php`)

- **Stubs de WordPress/CF7** (declarados en el archivo):
  - `WP_Error` — Implementación mínima de la clase de errores de WP.
  - `CF7_Option_Limiter_Test_JSON_Response` (extiende `RuntimeException`) — Intercepta respuestas JSON en pruebas AJAX.
  - `CF7_Option_Limiter_Test_Redirect` (extiende `RuntimeException`) — Intercepta redirecciones (`wp_safe_redirect`) para verificar destinos.
  - `WPCF7_Submission` — Sumisión simulada con `get_posted_data()`.
  - `WPCF7_ContactForm` — Formulario simulado con `id()`.
  - `WPCF7_ValidationResult` — Sustituto compatible con `invalidate()`.
  - `WP_Query` — Versión simplificada para resolución resiliente de formularios.
  - `CF7_Option_Limiter_Test_WPDB` — Sustituto de `$wpdb` que simula cola de resultados y operaciones.

- **Carga de clases**: requiere `cf7-option-limiter.php` y las clases de `includes/`, `admin/` (con stubs suficientes).

- **Casos de prueba** (no usa `function test_`, sino un patrón propio con `ReflectionClass`, p. ej. `$panelReflection = new ReflectionClass(CF7_OptionLimiter_CF7_Panel::class)`).

- **Aserciones**: helpers propios que comparan resultados y registran éxito/fallo, mostrando un resumen por consola.

---

### Ejecutar pruebas

**1. Arnés principal (sin WordPress)**
```bash
php tests/run-tests.php
```

**2. Tests unitarios con PHPUnit**
```bash
php vendor/bin/phpunit --configuration phpunit.xml.dist
```

**3. Tests E2E con Playwright** (requiere entorno WordPress)
```bash
npm run test:e2e
```

---

### Ejemplos de uso del arnés

#### Ejemplo 1: Ejecutar todas las pruebas
```bash
# Desde la raíz del plugin:
php tests/run-tests.php
```
El corredor imprime en consola un resumen de éxitos/fallos por caso.

#### Ejemplo 2: Cómo añadir un caso de prueba nuevo

El arnés no usa PHPUnit, sino un patrón propio. Un caso típico:

```php
// Dentro de run-tests.php, tras cargar las clases:

// 1) Preparar stubs necesarios (p. ej. $wpdb simulado devolviendo una fila)
$wpdb = new CF7_Option_Limiter_Test_WPDB( array( /* filas simuladas */ ) );

// 2) Ejercitar la lógica real del plugin
//    get_effective_limit() requiere 4 argumentos: $form_id, $field_name, $option, $post_id.
//    En la implementación actual $post_id se ignora (regla global); pasamos 0 por compatibilidad.
$limit = CF7_OptionLimiter_DB::get_effective_limit( 12, 'menu', 'pizza', 0 );

// 3) Aserción propia
if ( isset( $limit['max_count'] ) && 10 === (int) $limit['max_count'] ) {
    echo "OK: get_effective_limit devuelve el máximo esperado\n";
} else {
    echo "FALLO: get_effective_limit no devolvió lo esperado\n";
}
```

#### Ejemplo 3: Inspeccionar un método privado/protegido con Reflection

```php
$ref = new ReflectionClass( CF7_OptionLimiter_CF7_Panel::class );

// IMPORTANTE: render_hidden_forms() retorna vacío si la bandera privada
// $needs_hidden_forms es false. Hay que habilitarla primero con print_hidden_forms().
$enable = $ref->getMethod( 'print_hidden_forms' );
$enable->setAccessible( true );
$enable->invoke( null ); // marca $needs_hidden_forms = true

$method = $ref->getMethod( 'render_hidden_forms' );
$method->setAccessible( true );
// Comprobar que imprime el marcado de los formularios ocultos de respaldo
ob_start();
$method->invoke( null );
$output = ob_get_clean();
assert( strpos( $output, 'cf7_option_limiter_release' ) !== false );
```

#### Ejemplo 4: Verificar una redirección (sin salir del proceso)

```php
try {
    CF7_OptionLimiter_Admin::handle_release(); // dispara wp_safe_redirect
} catch ( CF7_Option_Limiter_Test_Redirect $e ) {
    $url = $e->getMessage(); // URL de redirección capturada
    // Comprobar que conserva el filtro y la página: ?form_filter=12&ol_page=2
}
```

#### Ejemplo 5: Test con PHPUnit (nuevo estilo)

Los tests unitarios con PHPUnit usan Brain\Monkey para stubbar funciones de WordPress:

```php
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class MyNewTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Brain\Monkey::install();
    }

    public function testMiMetodo() {
        // Stubbar $wpdb
        Brain\Functions\when('wpdb')->get_results()->return_on_first_call([/* datos */]);
        
        // Ejercitar código
        $result = My_Class::mi_metodo();
        
        // Aserción
        $this->assertEquals('valor_esperado', $result);
    }
}
```

---

### Separar tests unitarios de integración

Los tests unitarios usan stubs ligeros (Brain\Monkey) y se ejecutan sin base de datos real. Para tests de integración que requieren una BD temporal:

1. **SQLite para unitarios**: Usar SQLite en memoria para tests rápidos.
2. **MySQL en CI**: Añadir un job con servicio MySQL para tests de migración.

Ejemplo de configuración en `phpunit.xml.dist`:
```xml
<php>
    <env name="DB_TYPE" value="sqlite"/>
    <env name="DB_NAME" value=":memory:"/>
</php>
```

---

### Reporte de cobertura

Para habilitar cobertura de código:

1. Instalar `pcov` o `xdebug` en el entorno de desarrollo.
2. Ejecutar PHPUnit con cobertura:
```bash
php vendor/bin/phpunit --coverage-html coverage/
```

3. En CI, añadir al workflow:
```yaml
- name: Install Xdebug
  run: sudo apt-get install php-xdebug
- name: Run tests with coverage
  run: php vendor/bin/phpunit --coverage-clover coverage.xml
- name: Upload coverage to Codecov
  uses: codecov/codecov-action@v3
```

---

### Tests de migración SQL

Los tests de migración verifican que `sql/*.sql` se ejecuten correctamente contra MySQL 5.7 y 8.0:

1. Crear un script en `tests/phpunit/MigrationTest.php` que:
   - Inicie una BD temporal
   - Ejecute cada archivo SQL
   - Verifique que las tablas/columnas esperadas existan

2. En CI, usar un job con servicio MySQL:
```yaml
test-migration:
  runs-on: ubuntu-latest
  services:
    mysql:
      image: mysql:5.7
      env:
        MYSQL_ROOT_PASSWORD: password
      ports:
        - 3306:3306
  steps:
    - run: php tests/phpunit/MigrationTest.php
```

---

> Las secciones **Posibles problemas** y **Posibles mejoras** de esta carpeta se encuentran centralizadas en `../correcciones.md` y `../mejoras.md` (en la raíz del repositorio), etiquetadas como `tests/`.