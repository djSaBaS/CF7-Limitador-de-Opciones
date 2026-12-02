# Estado de las correcciones de seguridad

Versión 1.3.2: cambios implementados para minimizar los logs y controlar la frecuencia del endpoint público. La validación depende de las pruebas automatizadas y de la configuración real de WordPress, MySQL/MariaDB, proxy y servidor web. No constituye una auditoría integral.

## Seguridad y privacidad

- El log conserva únicamente identificadores numéricos, métricas y metadatos de diagnóstico autorizados, incluso con depuración activa. No registra valores de opciones, mensajes libres, payloads, consultas SQL ni alias. Los logs históricos anteriores a 1.3.2 pueden contener datos: revisarlos y eliminarlos conforme a la política de conservación. Impedir acceso HTTP directo al directorio de logs en el servidor (incluido Nginx).
- El endpoint de disponibilidad admite 120 comprobaciones por minuto por IP y sitio, configurable mediante el filtro `cf7_option_limiter_rate_limit` (1–600). Usa una ventana fija y una clave HMAC derivada de la sal local de WordPress; no persiste la IP en claro. Las solicitudes que excedan la cuota reciben HTTP 429; si falla el almacenamiento o el bloqueo, HTTP 503.
- Detrás de un proxy inverso, configurar el servidor para proporcionar la IP real de forma confiable en REMOTE_ADDR; no se aceptan cabeceras de origen sin verificar. Una IP compartida consume una cuota común. El control requiere MySQL/MariaDB con GET_LOCK y almacenamiento temporal compartido; complementar con protección de tráfico en el servidor o WAF, especialmente ante ataques distribuidos.
