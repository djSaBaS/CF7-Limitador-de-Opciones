# Distribución y publicación

El plugin declara GPLv2 o posterior. El código de la rama principal se distribuye con su archivo LICENSE y sus avisos de autoría.

## Validación local

- Ejecutar `php tests/run-tests.php`, `php scripts/check-version.php` y `composer install && composer test`.
- Regenerar las traducciones con `php scripts/make-pot.php` y el JavaScript con `npm ci && npm run build:js`.
- Ejecutar `python3 -m unittest discover -s tests/distribution -v`.
- Ejecutar `python3 scripts/distribution.py audit --public` para comprobar los metadatos, la versión, destinos externos y patrones comunes de credenciales.
- Ejecutar `python3 scripts/distribution.py package --public` para crear el ZIP y su suma SHA-256 en dist/.

## GitHub Actions

La comprobación Distribution policy and ZIP se ejecuta en cada PR hacia main y en cada actualización de main. No requiere credenciales adicionales. En main conserva el ZIP y la suma SHA-256 durante tres días como artefacto de Actions. El paquete contiene solo los archivos de ejecución, documentación necesaria y licencia; no contiene pruebas, flujos CI ni dependencias de desarrollo.

Los cambios deben revisarse y superar todos los controles antes de fusionarse. La búsqueda de credenciales y la lista de destinos son controles preventivos, no una auditoría exhaustiva. Los archivos de bloqueo de dependencias incluyen contactos y URLs de terceros y se comprueban por patrones de secretos; toda actualización de dependencias requiere revisión.
