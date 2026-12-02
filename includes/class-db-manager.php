<?php
// Impide que se acceda al archivo directamente.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la ejecución proviene de WordPress.
    exit; // Finaliza la ejecución si no es así.
}

// La clase de acceso a datos se ha dividido en tres responsabilidades separadas
// (Schema, Repository y PeriodResolver). Esta clase se mantiene como FACHADA
// pública para no romper la API externa: sigue exportando todos los métodos y
// constantes que el resto del plugin y el arnés de pruebas utilizan, pero delega
// la implementación en las clases especializadas. No debe contener lógica propia.
//
// Fase 2 (Lote 5): las clases especializadas se cargan mediante el autoloader
// del plugin en lugar de require_once manuales. Si este archivo se incluye de
// forma aislada (p. ej. desde el arnés), nos aseguramos de que el autoloader
// esté registrado antes de referenciar las clases.
if ( ! function_exists( 'cf7_option_limiter_register_autoloader' ) ) { // Comprueba si el autoloader ya esta disponible.
    require_once __DIR__ . '/class-loader.php'; // Instala el autoloader basado en mapa de clases.
}
CF7_OptionLimiter_Schema::class; // Asegura la carga de la clase de esquema (autoload).
CF7_OptionLimiter_Repository::class; // Asegura la carga de la clase de repositorio (autoload).
CF7_OptionLimiter_PeriodResolver::class; // Asegura la carga de la clase de periodos (autoload).

class CF7_OptionLimiter_DB { // Declara la fachada que conserva la API pública original.

    // Nombre de la opción que controla si se deben eliminar los datos al desactivar o desinstalar.
    const CLEANUP_OPTION = 'cf7_option_limiter_cleanup_preference'; // Constante pública usada por hooks.php y el arnés de pruebas.

    // Reexporta la constante de versión de esquema para mantener la compatibilidad del arnés.
    const SCHEMA_VERSION_OPTION = CF7_OptionLimiter_Schema::SCHEMA_VERSION_OPTION; // Permite leer la versión del esquema sin cambiar los call sites existentes.

    // Reexporta la constante de firma de esquema para mantener la compatibilidad del arnés.
    const SCHEMA_SIGNATURE_OPTION = CF7_OptionLimiter_Schema::SCHEMA_SIGNATURE_OPTION; // Permite leer la firma del esquema sin cambiar los call sites existentes.

    /**
     * Inicializa la capa de datos registrando el nombre de tabla con prefijo dinámico.
     *
     * @return void
     */
    public static function init() { // Método de arranque conservado por compatibilidad.
        CF7_OptionLimiter_Schema::init(); // Prepara los nombres de tabla en el esquema.
        CF7_OptionLimiter_Repository::init(); // Prepara el repositorio (sin estado propio).
        CF7_OptionLimiter_PeriodResolver::init(); // Prepara el resolvedor de periodos (sin estado propio).
    }

    /**
     * Crea la tabla personalizada durante la activación del plugin.
     *
     * @return void
     */
    public static function activate() { // Delega la activación en el esquema.
        CF7_OptionLimiter_Schema::activate(); // El esquema se encarga de dbDelta y migraciones.
    }

    /**
     * Limpia las preferencias temporales durante la desactivación.
     *
     * @return void
     */
    public static function deactivate() { // Delega la desactivación en el esquema.
        CF7_OptionLimiter_Schema::deactivate(); // El esquema conserva la lógica de limpieza al desactivar.
    }

    /**
     * Elimina las tablas y opciones del plugin durante la desinstalación.
     *
     * @return void
     */
    public static function uninstall() { // Delega la desinstalación en el esquema.
        CF7_OptionLimiter_Schema::uninstall(); // El esquema conserva la lógica de eliminación definitiva.
    }

    /**
     * Reinicia los contadores de las opciones según el periodo configurado.
     *
     * @return void
     */
    public static function reset_periods() { // Delega el reinicio periódico en el resolvedor de periodos.
        CF7_OptionLimiter_PeriodResolver::reset_periods(); // El resolvedor decide y aplica los reseteos.
    }

    /**
     * Determina si una regla requiere reinicio según su periodo y fecha de último reseteo.
     *
     * Método protegido conservado para que el arnés pueda invocarlo por reflexión.
     *
     * @param array<string, mixed> $rule              Datos de la regla almacenada.
     * @param int                  $current_timestamp Marca temporal actual.
     *
     * @return bool
     */
    protected static function should_reset( $rule, $current_timestamp ) { // Delega la decisión de reinicio en el resolvedor de periodos.
        return CF7_OptionLimiter_PeriodResolver::should_reset( $rule, $current_timestamp ); // El resolvedor implementa la lógica de comparación de periodos.
    }

    /**
     * Comprueba si existen columnas desfasadas y las actualiza para mantener el esquema consistente.
     *
     * Método protegido conservado para que el arnés pueda invocarlo por reflexión.
     *
     * @return void
     */
    protected static function maybe_upgrade_columns() { // Delega la comprobación de columnas en el esquema.
        CF7_OptionLimiter_Schema::maybe_upgrade_columns(); // El esquema implementa la migración de columnas legacy.
    }

    /**
     * Recupera todas las reglas almacenadas para mostrarlas en la administración.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_all_limits() { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_all_limits(); // El repositorio gestiona las lecturas.
    }

    /**
     * Recupera un subconjunto paginado de reglas filtrado opcionalmente por formulario.
     *
     * @param int $form_id   Identificador del formulario a filtrar, cero para todos.
     * @param int $per_page  Número de resultados por página.
     * @param int $offset    Desplazamiento inicial calculado a partir de la página solicitada.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_limits_filtered( $form_id, $per_page, $offset ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limits_filtered( $form_id, $per_page, $offset ); // El repositorio gestiona la paginación.
    }

    /**
     * Calcula el número total de reglas disponibles respetando el filtro opcional por formulario.
     *
     * @param int $form_id Identificador del formulario a filtrar, cero para todos.
     *
     * @return int
     */
    public static function count_limits( $form_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::count_limits( $form_id ); // El repositorio cuenta las filas.
    }

    /**
     * Obtiene una única regla asociada a formulario, campo y valor específicos.
     *
     * @param int    $form_id    Identificador del formulario.
     * @param string $field_name Nombre del campo.
     * @param string $option     Valor concreto de la opción.
     *
     * @return array<string, mixed>|null
     */
    public static function get_limit( $form_id, $field_name, $option ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limit( $form_id, $field_name, $option ); // El repositorio recupera la regla.
    }

    /**
     * Recupera una regla concreta utilizando su identificador interno.
     *
     * @param int $rule_id Identificador autoincremental de la regla.
     *
     * @return array<string, mixed>|null
     */
    public static function get_limit_by_id( $rule_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limit_by_id( $rule_id ); // El repositorio recupera por ID.
    }

    /**
     * Recupera todas las reglas asociadas a un formulario concreto.
     *
     * @param int $form_id Identificador del formulario de Contact Form 7.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_limits_by_form( $form_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limits_by_form( $form_id ); // El repositorio filtra por formulario.
    }

    /**
     * Obtiene todas las reglas asociadas a un formulario y campo específicos.
     *
     * @param int    $form_id    Identificador del formulario.
     * @param string $field_name Nombre del campo dentro del formulario.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_limits_for_field( $form_id, $field_name ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limits_for_field( $form_id, $field_name ); // El repositorio filtra por campo.
    }

    /**
     * Inserta o actualiza una regla en la tabla personalizada.
     *
     * @param array<string, mixed> $data Datos validados y sanitizados de la regla.
     *
     * @return bool
     */
    public static function upsert_limit( $data ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::upsert_limit( $data ); // El repositorio persiste la regla.
    }

    /**
     * Elimina una regla concreta identificada por su ID.
     *
     * @param int $rule_id Identificador de la regla a eliminar.
     *
     * @return bool
     */
    public static function delete_limit( $rule_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::delete_limit( $rule_id ); // El repositorio elimina la regla.
    }

    /**
     * Incrementa el contador de uso de una regla tras un envío del formulario.
     *
     * @param int    $form_id    Identificador del formulario.
     * @param string $field_name Nombre del campo del formulario.
     * @param string $option     Valor seleccionado.
     *
     * @return bool
     */
    public static function increment_counter( $form_id, $field_name, $option ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::increment_counter( $form_id, $field_name, $option ); // El repositorio actualiza el contador.
    }

    /**
     * Resta unidades del contador actual asegurando que nunca sea negativo.
     *
     * @param int $rule_id Identificador de la regla cuyo contador se desea ajustar.
     *
     * @return bool
     */
    public static function decrement_counter_by_id( $rule_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::decrement_counter_by_id( $rule_id ); // El repositorio ajusta el contador.
    }

    /**
     * Vacía la tabla de límites del plugin y devuelve el número de filas eliminadas.
     *
     * Método público conservado por compatibilidad con integraciones externas (Codex Review de la revisión técnica).
     *
     * @return array{limits: int} Número de filas eliminadas de la tabla principal.
     */
    public static function purge_limits() { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::purge_limits(); // El repositorio vacía la tabla y resume el resultado.
    }

    /**
     * Recupera en bloque las reglas asociadas a una lista de valores concretos.
     *
     * @param int                  $form_id    Identificador del formulario.
     * @param string               $field_name Nombre del campo dentro del formulario.
     * @param array<int, string>   $options    Lista de valores a comprobar.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_limits_for_options( $form_id, $field_name, $options ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_limits_for_options( $form_id, $field_name, $options ); // El repositorio recupera en bloque.
    }

    /**
     * Vacía la caché de petición de reglas efectivas.
     *
     * @return void
     */
    public static function clear_cache(): void { // Delega en el repositorio.
        CF7_OptionLimiter_Repository::clear_cache(); // El repositorio gestiona la caché de reglas efectivas.
    }

    /**
     * Devuelve la regla efectiva combinando excepciones y reglas globales priorizando la coincidencia por post.
     *
     * @param int    $form_id    Identificador del formulario.
     * @param string $field_name Nombre del campo dentro del formulario.
     * @param string $option     Valor específico de la opción.
     * @param int    $post_id    Identificador del post donde se evalúa la regla.
     *
     * @return array<string, mixed>|null
     */
    public static function get_effective_limit( $form_id, $field_name, $option, $post_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_effective_limit( $form_id, $field_name, $option, $post_id ); // El repositorio resuelve la regla efectiva.
    }

    /**
     * Devuelve las reglas efectivas para una lista de opciones combinando excepciones y reglas globales.
     *
     * @param int                  $form_id    Identificador del formulario.
     * @param string               $field_name Nombre del campo dentro del formulario.
     * @param array<int, string>   $options    Lista de valores a comprobar.
     * @param int                  $post_id    Identificador del post donde se evalúa la prioridad.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_effective_limits_for_options( $form_id, $field_name, $options, $post_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::get_effective_limits_for_options( $form_id, $field_name, $options, $post_id ); // El repositorio resuelve las reglas efectivas.
    }

    /**
     * Incrementa el contador adecuado priorizando excepciones cuando existan.
     *
     * @param int    $form_id    Identificador del formulario.
     * @param string $field_name Nombre del campo dentro del formulario.
     * @param string $option     Valor específico de la opción.
     * @param int    $post_id    Identificador del post asociado.
     *
     * @return bool
     */
    public static function increment_counter_for_context( $form_id, $field_name, $option, $post_id ) { // Delega en el repositorio.
        return CF7_OptionLimiter_Repository::increment_counter_for_context( $form_id, $field_name, $option, $post_id ); // El repositorio decide qué contador incrementar.
    }
}
