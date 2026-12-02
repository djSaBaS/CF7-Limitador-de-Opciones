<?php
// Impide el acceso directo fuera de WordPress.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Control de frecuencia por cliente y sitio para el endpoint público.
 */
class CF7_OptionLimiter_RateLimiter {
    // Limita las comprobaciones a una ventana fija de un minuto.
    const WINDOW = 60;

    // Admite ráfagas normales y redes con IP compartida.
    const DEFAULT_LIMIT = 120;

    /**
     * Devuelve 200 si se admite la solicitud, 429 si supera la cuota
     * o 503 si no se puede comprobar el contador de forma segura.
     */
    public static function check(): int {
        // Utiliza exclusivamente la dirección conocida por el servidor, no cabeceras enviadas por el cliente.
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        // Agrupa direcciones ausentes o inválidas en una cuota compartida.
        $identity = is_string( $address ) && filter_var( $address, FILTER_VALIDATE_IP ) ? inet_pton( $address ) : 'unknown';
        // Obtiene el identificador de sitio para aislar las cuotas en instalaciones multisitio.
        $site = (string) get_current_blog_id();
        // Pseudonimiza la identidad con una clave local de WordPress.
        $digest = hash_hmac( 'sha256', $site . ':' . $identity, wp_salt( 'nonce' ) );
        // Acota las configuraciones para evitar desactivar el control accidentalmente.
        $limit = max( 1, min( 600, (int) apply_filters( 'cf7_option_limiter_rate_limit', self::DEFAULT_LIMIT ) ) );
        // Usa un nombre de transient de longitud compatible con WordPress.
        $key = 'cf7ol_rl_' . $digest;
        // Serializa la actualización del contador incluso entre procesos PHP.
        return self::consume( $key, $limit );
    }

    /**
     * Actualiza un contador temporal bajo un bloqueo de base de datos.
     */
    protected static function consume( string $key, int $limit, ?int $timestamp = null ): int {
        // Reutiliza la conexión de base de datos de WordPress.
        global $wpdb;
        // Mantiene el nombre del bloqueo dentro del máximo de 64 caracteres de MySQL.
        $lock = hash( 'sha256', $wpdb->prefix . ':' . $key );
        // Espera como máximo un segundo para evitar bloquear los procesos PHP.
        $acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 1)', $lock ) );
        // Rechaza de forma segura si el almacenamiento o el bloqueo no están disponibles.
        if ( '1' !== (string) $acquired ) {
            return 503;
        }
        try {
            // Determina la ventana temporal después de adquirir el bloqueo.
            $now = $timestamp ?? time();
            // Identifica la ventana fija en la que se contabiliza la solicitud.
            $window = intdiv( $now, self::WINDOW );
            // Recupera el contador almacenado con caducidad automática.
            $state = get_transient( $key );
            // Reinicia el contador cuando la ventana anterior ha terminado.
            $count = is_array( $state ) && ( $state['window'] ?? null ) === $window ? (int) ( $state['count'] ?? 0 ) : 0;
            // Impide nuevas consultas de disponibilidad tras consumir la cuota.
            if ( $count >= $limit ) {
                return 429;
            }
            // Conserva el contador únicamente hasta el final de la ventana.
            $ttl = self::WINDOW - ( $now % self::WINDOW );
            // Persiste la solicitud antes de permitir el acceso a la consulta de negocio.
            $saved = set_transient( $key, array( 'window' => $window, 'count' => $count + 1 ), $ttl );
            // No admite la solicitud si no se pudo registrar su consumo.
            return $saved ? 200 : 503;
        } finally {
            // Libera siempre el bloqueo, incluso si falla el almacenamiento temporal.
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }
}
