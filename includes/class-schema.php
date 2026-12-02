<?php
// Impide que se acceda al archivo directamente.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la ejecución proviene de WordPress.
    exit; // Finaliza la ejecución si no es así.
}

// Clase responsable exclusivamente del esquema de base de datos: nombres de
// tabla, definición SQL, firma, creación con dbDelta, migraciones incrementales
// y control de versión del esquema. No contiene lógica de negocio ni lecturas.
class CF7_OptionLimiter_Schema { // Declara la clase encargada del esquema.

    // Nombre completo de la tabla principal incluyendo el prefijo dinámico.
    protected static $table_name = ''; // Almacena el nombre de la tabla calculado en tiempo de ejecución.

    // Nombre de la opción que conserva la última versión del esquema aplicada correctamente.
    const SCHEMA_VERSION_OPTION = 'cf7_option_limiter_schema_version'; // Constante que permitirá ejecutar migraciones sólo cuando la versión cambie.

    // Nombre de la opción que almacena la firma del esquema vigente para detectar cambios en el archivo SQL base.
    const SCHEMA_SIGNATURE_OPTION = 'cf7_option_limiter_schema_signature'; // Constante que ayuda a sincronizar automáticamente la estructura de la tabla.

    // Nombre de la opción que controla si se deben eliminar los datos al desactivar o desinstalar.
    const CLEANUP_OPTION = 'cf7_option_limiter_cleanup_preference'; // Constante reutilizada por la fachada y por la lógica de limpieza.

    /**
     * Calcula el nombre completo de la tabla principal respetando el prefijo.
     *
     * @return string
     */
    public static function get_table_name(): string { // Devuelve el nombre real de la tabla principal.
        self::resolve_table_names(); // Asegura que el nombre esté calculado.
        return self::$table_name; // Devuelve el nombre con prefijo.
    }

    /**
     * Calcula los nombres completos de las tablas personalizadas respetando el prefijo de WordPress.
     *
     * @return void
     */
    protected static function resolve_table_names() { // Método protegido que establece los nombres de las tablas personalizadas.
        global $wpdb; // Accede al objeto global de base de datos para conocer el prefijo activo.
        self::$table_name = $wpdb->prefix . 'cf7_option_limits'; // Calcula el nombre de la tabla principal utilizando el prefijo dinámico.
    }

    /**
     * Crea la tabla personalizada durante la activación del plugin.
     *
     * @return void
     */
    public static function activate() { // Método ejecutado al activar el plugin.
        self::resolve_table_names(); // Calcula inmediatamente los nombres completos de las tablas antes de trabajar con ellas.
        global $wpdb; // Obtiene el objeto global de base de datos.
        $schema = self::get_schema(); // Recupera el SQL de creación de tabla desde el archivo correspondiente.
        $upgrade_path = trailingslashit( ABSPATH ) . 'wp-admin/includes/upgrade.php'; // Calcula la ruta al archivo de utilidades de base de datos de WordPress.
        if ( file_exists( $upgrade_path ) ) { // Comprueba si el archivo existe en el entorno actual.
            require_once $upgrade_path; // Incluye las funciones de actualización cuando están disponibles.
        }
        if ( ! function_exists( 'dbDelta' ) ) { // Comprueba que la función dbDelta esté disponible tras la inclusión condicional.
            return; // Finaliza silenciosamente si no se puede acceder a dbDelta para evitar errores fatales en entornos reducidos.
        }
        dbDelta( $schema ); // Ejecuta el SQL usando dbDelta para crear o actualizar la tabla principal y dependencias declaradas.
        self::store_schema_signature( self::get_schema_signature( $schema ) ); // Registra la firma del esquema aplicado durante la activación para detectar cambios futuros.
        self::maybe_upgrade_columns(); // Ejecuta comprobaciones adicionales para mantener el esquema actualizado.
        self::run_migrations(); // Ejecuta los scripts incrementales para garantizar la existencia de tablas y columnas nuevas.
        self::mark_schema_version(); // Registra la versión actual del esquema tras aplicar correctamente la actualización.
        CF7_OptionLimiter_Logger::log( 'plugin_activated', array( 'operation' => 'activate_tables' ), true ); // Registra que la activación completó la preparación de tablas.
    }

    /**
     * Obtiene el esquema SQL desde el archivo de definición.
     *
     * @return string
     */
    protected static function get_schema() { // Método protegido que devuelve el SQL de creación.
        $schema_path = CF7_OPTION_LIMITER_DIR . 'sql/create_table.sql'; // Calcula la ruta absoluta del archivo SQL.
        $schema_sql  = file_get_contents( $schema_path ); // Lee el contenido del archivo con la definición de la tabla.
        return str_replace( '{prefix}', self::get_table_prefix(), $schema_sql ); // Reemplaza el marcador con el prefijo real.
    }

    /**
     * Calcula una firma hash del esquema recibido para detectar cambios estructurales.
     *
     * @param string $schema_sql Contenido SQL con la definición completa de la tabla.
     *
     * @return string
     */
    protected static function get_schema_signature( $schema_sql ) { // Método protegido que resume el esquema en un hash estable.
        return md5( (string) $schema_sql ); // Devuelve un hash MD5 del SQL recibido para comparar versiones del esquema.
    }

    /**
     * Almacena de forma persistente la firma del esquema actualmente aplicado.
     *
     * @param string $signature Hash del esquema que se desea almacenar.
     *
     * @return void
     */
    protected static function store_schema_signature( $signature ) { // Método protegido que persiste la firma del esquema vigente.
        if ( empty( $signature ) ) { // Comprueba si la firma calculada es válida.
            return; // Finaliza sin realizar cambios cuando no existe firma que almacenar.
        }
        update_option( self::SCHEMA_SIGNATURE_OPTION, $signature ); // Guarda la firma del esquema para futuras comparaciones.
    }

    /**
     * Garantiza que la tabla personalizada exista y coincida con la definición distribuida con el plugin.
     *
     * @return void
     */
    protected static function ensure_schema_alignment() { // Método protegido que sincroniza la estructura de la tabla cuando sea necesario.
        $schema_sql = self::get_schema(); // Obtiene la definición actual del esquema desde el archivo SQL.
        if ( empty( $schema_sql ) ) { // Comprueba si no se pudo recuperar el SQL de referencia.
            return; // Finaliza porque no es posible comparar ni aplicar la definición.
        }
        $upgrade_path = trailingslashit( ABSPATH ) . 'wp-admin/includes/upgrade.php'; // Calcula la ruta al archivo que expone dbDelta.
        if ( file_exists( $upgrade_path ) ) { // Comprueba si el archivo está disponible en el entorno actual.
            require_once $upgrade_path; // Incluye las funciones necesarias para ejecutar dbDelta cuando sea posible.
        }
        if ( ! function_exists( 'dbDelta' ) ) { // Comprueba si dbDelta sigue sin estar disponible tras la inclusión condicional.
            return; // Finaliza silenciosamente para evitar errores fatales en entornos de pruebas limitados.
        }
        global $wpdb; // Accede al objeto global de base de datos para ejecutar las comprobaciones.
        $table_exists = $wpdb->get_var( // Ejecuta una consulta directa para comprobar la existencia de la tabla principal.
            $wpdb->prepare( // Prepara la consulta utilizando parámetros seguros.
                'SHOW TABLES LIKE %s', // Consulta SQL que busca la tabla según su nombre completo.
                self::$table_name // Nombre dinámico de la tabla principal con prefijo.
            )
        );
        $expected_signature = self::get_schema_signature( $schema_sql ); // Calcula el hash esperado del esquema distribuido.
        $stored_signature   = get_option( self::SCHEMA_SIGNATURE_OPTION ); // Recupera el hash almacenado la última vez que se sincronizó la estructura.
        if ( ! $table_exists || $stored_signature !== $expected_signature ) { // Comprueba si la tabla no existe o si la definición cambió.
            dbDelta( $schema_sql ); // Ejecuta dbDelta para crear o actualizar la estructura según el SQL actual.
            self::store_schema_signature( $expected_signature ); // Actualiza la firma almacenada tras aplicar la definición.
        }
    }

    /**
     * Devuelve el prefijo actual de la base de datos respetando instalaciones multisitio.
     *
     * @return string
     */
    protected static function get_table_prefix() { // Método protegido para obtener el prefijo actual.
        global $wpdb; // Accede al objeto global de base de datos.
        return $wpdb->prefix; // Devuelve el prefijo estándar correspondiente al sitio actual.
    }

    /**
     * Comprueba si existe una actualización pendiente del esquema y, en caso afirmativo, ejecuta las migraciones correspondientes.
     *
     * @return void
     */
    protected static function maybe_run_pending_migrations() { // Método protegido que controla la ejecución condicional de migraciones.
        if ( ! defined( 'CF7_OPTION_LIMITER_VERSION' ) ) { // Comprueba que la constante de versión del plugin esté disponible antes de continuar.
            return; // Finaliza sin hacer nada cuando la constante todavía no ha sido definida.
        }
        self::maybe_upgrade_columns(); // Ejecuta comprobaciones estructurales incluso cuando la versión almacenada coincide para garantizar columnas críticas.
        $stored_version = get_option( self::SCHEMA_VERSION_OPTION ); // Recupera la última versión del esquema aplicada en el sitio.
        $target_version = CF7_OPTION_LIMITER_VERSION; // Determina la versión objetivo coincidente con el código actual del plugin.
        if ( is_string( $stored_version ) && version_compare( $stored_version, $target_version, '>=' ) ) { // Comprueba si la base de datos ya está en la versión esperada o en una superior.
            return; // Evita ejecutar migraciones nuevamente cuando no son necesarias.
        }
        self::run_migrations(); // Ejecuta los scripts SQL incrementales para adaptar el esquema a la versión actual.
        self::mark_schema_version(); // Actualiza la opción persistente para reflejar que la migración ya se ejecutó.
    }

    /**
     * Actualiza la opción persistente que almacena la versión del esquema aplicada.
     *
     * @return void
     */
    protected static function mark_schema_version() { // Método protegido que almacena la versión del esquema en la base de datos de opciones.
        if ( ! defined( 'CF7_OPTION_LIMITER_VERSION' ) ) { // Comprueba que la constante de versión del plugin esté disponible.
            return; // Finaliza silenciosamente cuando la constante aún no existe (por ejemplo, durante pruebas parciales).
        }
        update_option( self::SCHEMA_VERSION_OPTION, CF7_OPTION_LIMITER_VERSION ); // Guarda la versión del esquema para evitar ejecutar migraciones en cada carga.
        self::store_schema_signature( self::get_schema_signature( self::get_schema() ) ); // Actualiza la firma almacenada para mantener sincronizado el registro con la definición actual.
    }

    /**
     * Comprueba si existen columnas desfasadas y las actualiza para mantener el esquema consistente.
     *
     * @return void
     */
    public static function maybe_upgrade_columns() { // Método público para permitir la delegación desde la fachada y la reflexión en pruebas.
        global $wpdb; // Accede al objeto global de base de datos.
        self::resolve_table_names(); // Asegura que los nombres de las tablas estén disponibles sin disparar recursivamente la inicialización completa.
        $column = $wpdb->get_var( // Consulta para verificar la existencia de la columna legacy last_reset.
            $wpdb->prepare( // Prepara la consulta con parámetros seguros.
                "SHOW COLUMNS FROM " . self::$table_name . " LIKE %s", // Consulta SQL que busca la columna legacy.
                'last_reset' // Nombre de la columna antigua a comprobar.
            )
        );
        if ( $column ) { // Comprueba si la columna antigua existe.
            $wpdb->query( "ALTER TABLE " . self::$table_name . " CHANGE `last_reset` `limit_reset` DATETIME NULL" ); // Renombra la columna utilizando SQL directo.
        }
        $hide_column = $wpdb->get_var( // Consulta para verificar si la columna hide_exhausted ya existe en la tabla principal.
            $wpdb->prepare( // Prepara la consulta que buscará la columna moderna.
                "SHOW COLUMNS FROM " . self::$table_name . " LIKE %s", // Consulta SQL parametrizada que busca la columna actual.
                'hide_exhausted' // Nombre de la columna cuyo estado se verificará.
            )
        );
        if ( ! $hide_column ) { // Comprueba si la columna aún no existe para añadirla de forma segura.
            $wpdb->query( "ALTER TABLE " . self::$table_name . " ADD `hide_exhausted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `option_value`" ); // Añade la columna garantizando compatibilidad con MySQL 5.7.
        }
    }

    /**
     * Crea la tabla de control de versión de esquema si no existe.
     *
     * @return void
     */
    protected static function ensure_schema_version_table(): void { // Crea la tabla de control de migraciones cuando está habilitada.
        if ( ! apply_filters( 'cf7_option_limiter_use_schema_version_table', false ) ) { // Comprueba si el patrón de tabla de versión está activado.
            return; // Mantiene el flujo idempotente por defecto cuando el filtro no se habilita.
        }
        global $wpdb; // Accede al objeto de base de datos global.
        $table = self::get_table_prefix() . 'cf7_option_limiter_schema_version'; // Calcula el nombre de la tabla de control.
        $charset = $wpdb->get_charset_collate(); // Recupera la configuración de charset del sitio.
        $sql = "CREATE TABLE IF NOT EXISTS `{$table}` ( version INT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (version) ) {$charset}"; // Sentencia de creación de la tabla de control.
        $wpdb->query( $sql ); // Ejecuta la creación de la tabla de forma idempotente.
    }

    /**
     * Lee la versión de esquema registrada.
     *
     * @return int Versión actual (0 si no hay registro).
     */
    protected static function get_schema_version(): int { // Devuelve la última versión de migración aplicada.
        global $wpdb; // Accede al objeto de base de datos global.
        $table = self::get_table_prefix() . 'cf7_option_limiter_schema_version'; // Calcula el nombre de la tabla de control.
        $value = $wpdb->get_var( "SELECT version FROM `{$table}` ORDER BY version DESC LIMIT 1" ); // Consulta la versión más reciente.
        return $value ? (int) $value : 0; // Devuelve la versión entera o cero cuando no hay registro.
    }

    /**
     * Registra la versión de esquema aplicada.
     *
     * @param int $version Número de migración más alto ejecutado.
     *
     * @return void
     */
    protected static function record_schema_version( int $version ): void { // Persiste la versión de esquema aplicada.
        global $wpdb; // Accede al objeto de base de datos global.
        $table = self::get_table_prefix() . 'cf7_option_limiter_schema_version'; // Calcula el nombre de la tabla de control.
        $wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (version, updated_at) VALUES (%d, %s) ON DUPLICATE KEY UPDATE version = VALUES(version), updated_at = VALUES(updated_at)", $version, current_time( 'mysql' ) ) ); // Inserta o actualiza la versión registrada.
    }

    /**
     * Ejecuta los scripts SQL incrementales para mantener el esquema actualizado.
     *
     * @return void
     */
    protected static function run_migrations() { // Método protegido que recorre los scripts incrementales disponibles.
        global $wpdb; // Accede al objeto global de base de datos para ejecutar sentencias directas.
        self::resolve_table_names(); // Asegura que los nombres de las tablas estén actualizados respetando el prefijo activo.
        $directory = CF7_OPTION_LIMITER_DIR . 'sql/'; // Determina la ruta que contiene los archivos SQL incrementales.
        $files = glob( $directory . 'update_*.sql' ); // Localiza todos los archivos de actualización siguiendo la convención establecida.
        if ( empty( $files ) ) { // Comprueba si no se encontraron archivos.
            return; // Finaliza sin ejecutar consultas adicionales cuando no hay migraciones pendientes.
        }
        sort( $files ); // Ordena la lista para aplicar los scripts en el orden correcto.
        $use_version_table = (bool) apply_filters( 'cf7_option_limiter_use_schema_version_table', false ); // Determina si se usa el patrón de tabla de versión.
        if ( $use_version_table ) { // Comprueba si el patrón de tabla de versión está habilitado.
            self::ensure_schema_version_table(); // Crea la tabla de control antes de consultar la versión aplicada.
        }
        $current_version = $use_version_table ? self::get_schema_version() : 0; // Recupera la versión aplicada cuando el patrón está activo.
        foreach ( $files as $file ) { // Recorre cada archivo localizado.
            $migration_number = 0; // Inicializa el número de secuencia de la migración actual.
            if ( preg_match( '/update_(\d+)_/', basename( $file ), $matches ) ) { // Extrae el número de secuencia del nombre del archivo.
                $migration_number = (int) $matches[1]; // Conserva el número identificado para compararlo con la versión registrada.
            }
            if ( $use_version_table && $migration_number > 0 && $migration_number <= $current_version ) { // Comprueba si la migración ya fue aplicada.
                continue; // Omite los scripts ya registrados en la tabla de versión para no re-ejecutar operaciones no idempotentes.
            }
            $sql = file_get_contents( $file ); // Lee el contenido completo del script actual.
            if ( ! $sql ) { // Comprueba si el archivo está vacío o no se pudo leer.
                continue; // Omite el archivo cuando no hay contenido ejecutable.
            }
            $prepared_sql = str_replace( '{prefix}', self::get_table_prefix(), $sql ); // Sustituye el marcador del prefijo por el valor real del sitio.
            $statements = array_filter( array_map( 'trim', explode( ';', $prepared_sql ) ) ); // Divide el script en sentencias individuales eliminando espacios en blanco.
            foreach ( $statements as $statement ) { // Recorre cada sentencia lista para ejecutarse.
                if ( '' === $statement ) { // Comprueba si la sentencia quedó vacía tras el recorte.
                    continue; // Evita ejecutar consultas vacías.
                }
                $wpdb->query( $statement ); // Ejecuta la sentencia SQL directamente sobre la base de datos.
            }
            if ( $use_version_table && $migration_number > 0 ) { // Comprueba si debe registrar la migración recién aplicada.
                self::record_schema_version( $migration_number ); // Persiste la versión aplicada para no volver a ejecutarla en futuras actualizaciones.
            }
        }
    }

    /**
     * Inicializa la clase de esquema.
     *
     * @return void
     */
    public static function init() { // Método de arranque conservado por compatibilidad con la fachada.
        self::resolve_table_names(); // Calcula los nombres de tabla bajo el prefijo activo.
        self::maybe_run_pending_migrations(); // Ejecuta las migraciones pendientes según la versión de esquema almacenada.
        self::ensure_schema_alignment(); // Sincroniza la estructura de la tabla con la definición distribuida.
    }

    /**
     * Limpia las preferencias temporales durante la desactivación.
     *
     * @return void
     */
    public static function deactivate() { // Delega la lógica de limpieza al desactivar.
        $cleanup = get_option( self::CLEANUP_OPTION ); // Recupera la preferencia de limpieza configurada (sin default: si no existe, se conservan los datos).
        if ( 'remove' === $cleanup ) { // Comprueba si el usuario eligió explícitamente eliminar los datos al desactivar.
            self::drop_table(); // Elimina la tabla principal cuando la preferencia lo indica.
        }
        delete_option( self::CLEANUP_OPTION ); // Siempre elimina la preferencia temporal tras la desactivación.
    }

    /**
     * Elimina las tablas y opciones del plugin durante la desinstalación.
     *
     * @return void
     */
    public static function uninstall() { // Delega la lógica de eliminación definitiva.
        $cleanup = get_option( self::CLEANUP_OPTION, 'remove' ); // Recupera la preferencia, por defecto eliminar al desinstalar.
        if ( 'remove' === $cleanup ) { // Comprueba si se debe eliminar la información persistente.
            self::drop_table(); // Elimina la tabla principal.
            self::drop_legacy_overrides_table(); // Elimina la tabla de overrides legacy (creada antes de v1.3.1).
        }
        delete_option( self::CLEANUP_OPTION ); // Elimina la preferencia de limpieza.
        delete_option( self::SCHEMA_VERSION_OPTION ); // Elimina la versión de esquema registrada.
        delete_option( self::SCHEMA_SIGNATURE_OPTION ); // Elimina la firma de esquema registrada.
        if ( class_exists( 'CF7_OptionLimiter_Logger' ) ) { // Verifica que la clase de log esté disponible antes de invocarla.
            CF7_OptionLimiter_Logger::delete_logs(); // Elimina los archivos de log creados por el plugin al desinstalarlo completamente.
        }
    }

    /**
     * Elimina la tabla principal del plugin de forma segura.
     *
     * @return void
     */
    protected static function drop_table() { // Método protegido que elimina la tabla principal.
        global $wpdb; // Accede al objeto global de base de datos.
        self::resolve_table_names(); // Asegura que el nombre de la tabla esté disponible.
        $wpdb->query( 'DROP TABLE IF EXISTS ' . self::$table_name ); // Ejecuta la sentencia de eliminación.
        self::$table_name = ''; // Reinicia el nombre en memoria para forzar recálculo posterior.
    }

    /**
     * Elimina la tabla legacy de overrides que existía antes de v1.3.1.
     *
     * Las instalaciones que actualizaron desde versiones anteriores a v1.3.1
     * pueden tener esta tabla residual. Se elimina silenciosamente si existe.
     *
     * @return void
     */
    protected static function drop_legacy_overrides_table() { // Elimina la tabla de overrides legacy sin error si no existe.
        global $wpdb; // Accede al objeto global de base de datos.
        $legacy_table = $wpdb->prefix . 'cf7_option_limits_overrides'; // Nombre legacy de la tabla de excepciones.
        $wpdb->query( 'DROP TABLE IF EXISTS ' . $legacy_table ); // Elimina silenciosamente la tabla legacy si existe.
    }
}
