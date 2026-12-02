#!/usr/bin/env python3
"""Valida y empaqueta una distribución de CF7 Option Limiter."""

import argparse
import hashlib
import re
import subprocess
import sys
import zipfile
from pathlib import Path, PurePosixPath

# Define la identidad pública autorizada y los destinos externos revisados.
PUBLIC_REPO = "djSaBaS/CF7-Limitador-de-Opciones"
PUBLIC_URI = "https://github.com/" + PUBLIC_REPO
PUBLIC_AUTHOR = "Juan Antonio Sánchez Plaza"
ALLOWED_HOSTS = {
    "github.com", "docs.github.com", "api.github.com", "www.linkedin.com",
    "www.gnu.org", "www.w3.org", "example.com", "example.test", "localhost",
}
DEPENDENCY_LOCKS = {"composer.lock", "package-lock.json"}
MAX_FILE_SIZE = 2 * 1024 * 1024

# Detecta formatos comunes de credenciales sin imprimir su contenido.
SECRET_PATTERNS = (
    re.compile(r"-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY-----"),
    re.compile(r"\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{30,})\b"),
    re.compile(r"\b(?:AKIA|ASIA)[A-Z0-9]{16}\b"),
    re.compile(r"\bsk-(?:proj-)?[A-Za-z0-9_-]{24,}\b"),
    re.compile(r"\bxox[baprs]-[A-Za-z0-9-]{15,}\b"),
    re.compile(r"\beyJ[A-Za-z0-9_-]{12,}\.eyJ[A-Za-z0-9_-]{12,}\.[A-Za-z0-9_-]{12,}\b"),
    re.compile(r"""(?i)(?:api[_-]?key|client[_-]?secret|access[_-]?token|password)\s*['"]?\s*(?:=>|=|:)\s*['"][A-Za-z0-9_+/=-]{24,}['"]"""),
)
SECRET_NAMES = re.compile(r"(?i)(?:^|/)(?:\.env(?:\..*)?|\.npmrc|auth\.json|credentials\.json|id_rsa|id_ed25519|[^/]+\.(?:pem|key|p12|pfx))$")
URL_PATTERN = re.compile(r"https?://([A-Za-z0-9.-]+)(?::[0-9]+)?(/[^\s'\"<>)]*)?", re.I)
EMAIL_PATTERN = re.compile(r"[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[A-Za-z]{2,})")


class PolicyError(ValueError):
    """Indica un incumplimiento de la política de distribución."""


def tracked(root):
    # Consulta el índice Git sin depender de archivos generados localmente.
    result = subprocess.run(
        ["git", "-C", str(root), "ls-files", "-s", "-z"],
        check=True, stdout=subprocess.PIPE,
    )
    # Valida nombres y modos antes de permitir cualquier lectura.
    files = []
    for record in result.stdout.split(b"\0"):
        if not record:
            continue
        metadata, raw_path = record.split(b"\t", 1)
        mode, _, stage = metadata.decode("ascii").split()
        path = raw_path.decode("utf-8")
        parts = PurePosixPath(path).parts
        if mode not in {"100644", "100755"} or stage != "0":
            raise PolicyError("Modo Git no permitido: " + path)
        if not re.fullmatch(r"[A-Za-z0-9._/-]+", path) or any(
            part in {".", "..", ".git"} for part in parts
        ) or path.startswith("/"):
            raise PolicyError("Ruta no permitida: " + path)
        files.append(path)
    return sorted(files)


def read_text(root, path):
    # Impide seguir enlaces simbólicos en archivos o directorios.
    target = root / path
    if any((root / Path(*PurePosixPath(path).parts[:i])).is_symlink()
           for i in range(1, len(PurePosixPath(path).parts) + 1)):
        raise PolicyError("Enlace simbólico no permitido: " + path)
    # Rechaza binarios o contenido demasiado grande para una revisión textual.
    if not target.is_file() or target.stat().st_size > MAX_FILE_SIZE:
        raise PolicyError("Archivo no válido o demasiado grande: " + path)
    try:
        # Lee UTF-8 sin transformar saltos de línea ni contenido del archivo.
        content = target.read_bytes().decode("utf-8")
    except UnicodeDecodeError as error:
        raise PolicyError("Archivo no UTF-8: " + path) from error
    if "\0" in content:
        raise PolicyError("Archivo con contenido binario: " + path)
    return content


def check_text(path, content, public=False):
    # Bloquea archivos de configuración de credenciales y patrones de secretos.
    if SECRET_NAMES.search(path) or any(pattern.search(content) for pattern in SECRET_PATTERNS):
        raise PolicyError("Posible credencial en: " + path)
    # Los manifiestos de dependencias contienen metadatos de terceros.
    if not public or path in DEPENDENCY_LOCKS:
        return
    # Restringe los enlaces a destinos expresamente revisados.
    for match in URL_PATTERN.finditer(content):
        host = match.group(1).lower()
        url_path = (match.group(2) or "").lower()
        if host not in ALLOWED_HOSTS:
            raise PolicyError("Destino externo no autorizado: " + path)
        if host == "github.com" and url_path.strip("/") and not (
            url_path.rstrip("/") == "/" + PUBLIC_REPO.lower()
            or url_path.startswith("/" + PUBLIC_REPO.lower() + "/")
        ):
            raise PolicyError("Referencia de repositorio no autorizada: " + path)
    # No permite publicar direcciones de correo reales no revisadas.
    for match in EMAIL_PATTERN.finditer(content):
        if match.group(1).lower() not in {"example.com", "example.test", "users.noreply.github.com"}:
            raise PolicyError("Dirección de correo no autorizada: " + path)


def version(root):
    # Comprueba que las tres fuentes de versión están sincronizadas.
    header = read_text(root, "cf7-option-limiter.php")
    changelog = read_text(root, "versiones.md")
    expressions = (
        (r"(?m)^\s*\*\s*Version:\s*(\d+\.\d+\.\d+)\s*$", header),
        (r"define\(\s*'CF7_OPTION_LIMITER_VERSION',\s*'(\d+\.\d+\.\d+)'\s*\)", header),
        (r"(?m)^# v(\d+\.\d+\.\d+)\s*$", changelog),
    )
    matches = [re.search(pattern, source) for pattern, source in expressions]
    if any(match is None for match in matches):
        raise PolicyError("No se pudo determinar la versión")
    versions = {match.group(1) for match in matches}
    if len(versions) != 1:
        raise PolicyError("Versiones desincronizadas")
    return versions.pop()


def audit(root, public=False):
    # Revisa todos los archivos versionados y no únicamente los distribuibles.
    files = tracked(root)
    for path in files:
        check_text(path, read_text(root, path), public)
    # Exige la identidad pública exacta en la cabecera y la plantilla.
    if public:
        header = read_text(root, "cf7-option-limiter.php")
        for field, expected in (("Plugin URI", PUBLIC_URI), ("Author", PUBLIC_AUTHOR)):
            match = re.search(r"(?m)^\s*\*\s*" + field + r":\s*(.*?)\s*$", header)
            if not match or match.group(1) != expected:
                raise PolicyError("Identidad pública incorrecta: " + field)
        pot = read_text(root, "languages/cf7-option-limiter.pot")
        generator = read_text(root, "scripts/make-pot.php")
        if any(PUBLIC_URI + "/issues" not in text for text in (pot, generator)):
            raise PolicyError("Contacto de traducciones incorrecto")
    # Comprueba la licencia y versión antes de declarar válida la distribución.
    if "LICENSE" not in files:
        raise PolicyError("Falta LICENSE")
    return version(root)


def runtime_path(path):
    # Incluye únicamente archivos necesarios para instalar y utilizar el plugin.
    if path in {"cf7-option-limiter.php", "uninstall.php", "LICENSE",
                "README.md", "manual_usuario.md", "versiones.md"}:
        return True
    top = PurePosixPath(path).parts[0]
    suffix = PurePosixPath(path).suffix.lower()
    allowed = {
        "admin": {".php"}, "includes": {".php"},
        "assets": {".css", ".js"}, "languages": {".pot", ".po", ".mo"},
        "sql": {".sql"},
    }
    return suffix in allowed.get(top, set())


def package(root, destination, public=False):
    # Repite la auditoría para impedir el empaquetado directo de una edición inválida.
    release = audit(root, public)
    # Crea un ZIP determinista sin pruebas, dependencias de desarrollo ni configuración CI.
    destination.mkdir(parents=True, exist_ok=True)
    target = destination / ("cf7-option-limiter-" + release + ".zip")
    paths = [path for path in tracked(root) if runtime_path(path)]
    with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for path in paths:
            # Fija permisos y fecha para reproducir el archivo con la misma entrada.
            info = zipfile.ZipInfo("cf7-option-limiter/" + path, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            archive.writestr(info, (root / path).read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    # Genera la suma SHA-256 sin exponer rutas locales del servidor.
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    target.with_suffix(".zip.sha256").write_text(digest + "  " + target.name + "\n", encoding="utf-8")
    return target


def main():
    # Expone únicamente las operaciones de auditoría y empaquetado.
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("audit", "package"))
    parser.add_argument("--root", type=Path, default=Path.cwd())
    parser.add_argument("--output", type=Path, default=Path("dist"))
    parser.add_argument("--public", action="store_true")
    args = parser.parse_args()
    try:
        # Ejecuta la comprobación solicitada y devuelve un código de error si falla.
        if args.command == "audit":
            print("Distribución validada:", audit(args.root.resolve(), args.public))
        else:
            print("ZIP generado:", package(args.root.resolve(), args.output.resolve(), args.public).name)
    except (PolicyError, OSError, subprocess.SubprocessError, UnicodeError) as error:
        print("Error de distribución:", error, file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    # Propaga el resultado al proceso de integración continua.
    sys.exit(main())
