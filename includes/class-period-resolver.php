<?php
// Impide que se acceda al archivo directamente.
if ( ! defined( 'ABSPATH' ) ) { // Comprueba si la ejecución proviene de WordPress.
    exit; // Finaliza la ejecución si no es así.
}

// Clase responsable exclusivamente de la lógica de periodos: decide cuándo un
// contador debe reiniciarse según su política (hora/día/semana) y aplica los
// reinicios sobre la tabla principal. No gestiona lecturas ni escrituras de reglas.
class CF7_OptionLimiter_PeriodResolver { // Declara la clase encargada de los periodos.

    /**
     * Inicializa la clase. No requiere estado propio porque delega en el esquema.
     *
     * @return void
     */
    public static function init() { // Método de arranque conservado por compatibilidad con la fachada.
        // Esta clase es estática y no necesita inicialización; el nombre de tabla
        // se resuelve bajo demanda a través de CF7_OptionLimiter_Schema.
    }

    /**
     * Reinicia los contadores de las opciones según el periodo configurado en la tabla principal.
     *
     * @return void
     */
    public static function reset_periods() { // Método encargado de evaluar y resetear los contadores por periodo en la tabla principal.
        self::reset_periods_for_table( CF7_OptionLimiter_Schema::get_table_name() ); // Procesa los reseteos en la tabla principal (overrides eliminados en v1.3.1).
    }

    /**
     * Aplica el reinicio periódico a la tabla principal.
     *
     * @param string $table_name Nombre de la tabla sobre la que se ejecutará el reinicio.
     *
     * @return void
     */
    protected static function reset_periods_for_table( $table_name ) { // Método auxiliar que procesa reseteos para la tabla indicada.
        global $wpdb; // Objeto global de base de datos.
        $query = "SELECT id, form_id, field_name, option_value, limit_period, limit_reset FROM " . $table_name . " WHERE limit_period != 'none'"; // Consulta que recupera las reglas con periodo activo (solo tabla principal, sin post_id).
        $rules = $wpdb->get_results( $query, ARRAY_A ); // Ejecuta la consulta y obtiene las reglas relevantes.
        if ( empty( $rules ) ) { // Comprueba si no se encontraron reglas con periodo.
            return; // Finaliza si no hay reglas que procesar.
        }
        $now = current_time( 'timestamp' ); // Obtiene la marca temporal actual con la zona horaria de WordPress.
        foreach ( $rules as $rule ) { // Recorre cada regla recuperada.
            $needs_reset = self::should_reset( $rule, $now ); // Determina si el contador debe reiniciarse.
            if ( ! $needs_reset ) { // Si no es necesario reiniciar para esta regla.
                continue; // Pasa a la siguiente regla.
            }
            $wpdb->update( // Ejecuta la actualización para reiniciar contadores y fecha de reseteo.
                $table_name, // Tabla objetivo.
                array( // Datos a actualizar.
                    'current_count' => 0, // Resetea el contador a cero.
                    'limit_reset'   => current_time( 'mysql' ), // Guarda la fecha actual como último reseteo.
                    'updated_at'    => current_time( 'mysql' ), // Actualiza la columna updated_at para mantener trazabilidad.
                ),
                array( 'id' => (int) $rule['id'] ), // Condición de actualización por ID.
                array( '%d', '%s', '%s' ), // Formatos de los valores actualizados.
                array( '%d' ) // Formato del identificador en la cláusula WHERE.
            );
            $log_context = array( // Construye el contexto que se registrará en el log.
                'form_id'      => isset( $rule['form_id'] ) ? (int) $rule['form_id'] : 0, // Identificador del formulario reiniciado.
                'field_name'   => isset( $rule['field_name'] ) ? $rule['field_name'] : '', // Nombre del campo asociado a la regla.
                'option_value' => isset( $rule['option_value'] ) ? $rule['option_value'] : '', // Valor concreto de la opción reiniciada.
                'message'      => __( 'Reinicio automático por periodo.', 'cf7-option-limiter' ), // Mensaje estándar para reglas globales.
                'table'        => $table_name, // Tabla afectada por el reinicio automático.
                'override'     => false, // Indicador fijo: siempre false tras la eliminación de excepciones.
            );
            if ( CF7_OptionLimiter_Logger::is_debug_enabled() ) { // Añade datos adicionales únicamente cuando la depuración está activa.
                $log_context['rule_id'] = (int) $rule['id']; // Identificador de la regla procesada.
            }
            CF7_OptionLimiter_Logger::log( 'reset', $log_context ); // Registra el reinicio respetando el modo de depuración configurado.
        }
    }

    /**
     * Determina si una regla requiere reinicio según su periodo y fecha de último reseteo.
     *
     * @param array<string, mixed> $rule              Datos de la regla almacenada.
     * @param int                  $current_timestamp Marca temporal actual.
     *
     * @return bool
     */
    public static function should_reset( $rule, $current_timestamp ) { // Método público para permitir la delegación desde la fachada y la reflexión en pruebas.
        $period = $rule['limit_period']; // Recupera el periodo configurado para la regla.
        $timezone = wp_timezone(); // Obtiene la zona horaria configurada en WordPress respetando desfases y horario de verano.
        $last_reset_string = isset( $rule['limit_reset'] ) ? (string) $rule['limit_reset'] : ''; // Captura la fecha almacenada como cadena para procesarla con la zona horaria del sitio.
        if ( '' === $last_reset_string ) { // Comprueba si no existe una fecha previa registrada.
            return true; // Se debe reiniciar inmediatamente porque no hay un punto de partida conocido.
        }
        $last_reset_datetime = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $last_reset_string, $timezone ); // Convierte la fecha almacenada en un objeto inmutable respetando la zona horaria local.
        if ( false === $last_reset_datetime ) { // Comprueba si la conversión falló por un formato inesperado.
            return true; // Se opta por reiniciar para evitar inconsistencias cuando la marca previa no es válida.
        }
        $last_reset_timestamp = $last_reset_datetime->getTimestamp(); // Obtiene la marca temporal absoluta asociada a la fecha registrada.
        $current_datetime = ( new DateTimeImmutable( '@' . $current_timestamp ) )->setTimezone( $timezone ); // Crea la fecha actual en zona UTC y la ajusta a la configuración del sitio para comparaciones locales.
        switch ( $period ) { // Evalúa según el tipo de periodo configurado.
            case 'hour': // Cuando el periodo es por hora.
                return ( $current_timestamp - $last_reset_timestamp ) >= HOUR_IN_SECONDS; // Comprueba si ha transcurrido al menos una hora completa desde el último reseteo.
            case 'day': // Cuando el periodo es diario.
                return $current_datetime->format( 'Y-m-d' ) !== $last_reset_datetime->format( 'Y-m-d' ); // Compara la fecha local actual con la almacenada para detectar cambios de día.
            case 'week': // Cuando el periodo es semanal.
                return $current_datetime->format( 'oW' ) !== $last_reset_datetime->format( 'oW' ); // Compara la semana ISO local actual con la de la última ejecución para detectar cambios semanales.
            default: // Para cualquier otro valor (incluyendo 'none').
                return false; // No se requiere reinicio.
        }
    }
}
