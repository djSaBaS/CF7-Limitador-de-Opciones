"""Pruebas de la política de distribución y del ZIP instalable."""

import importlib.util
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path

# Carga el módulo de distribución sin dependencias externas.
SPEC = importlib.util.spec_from_file_location(
    "distribution", Path(__file__).resolve().parents[2] / "scripts" / "distribution.py"
)
DIST = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(DIST)


class DistributionTests(unittest.TestCase):
    def setUp(self):
        # Crea un repositorio temporal aislado con los metadatos mínimos.
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        subprocess.run(["git", "init", "-q", str(self.root)], check=True)
        self.write("cf7-option-limiter.php", "\n".join((
            "* Plugin URI: " + DIST.PUBLIC_URI,
            "* Author: " + DIST.PUBLIC_AUTHOR,
            "* Version: 1.0.0",
            "define( 'CF7_OPTION_LIMITER_VERSION', '1.0.0' );",
        )))
        self.write("versiones.md", "# v1.0.0\n")
        self.write("LICENSE", "GPL")
        self.write("languages/cf7-option-limiter.pot", DIST.PUBLIC_URI + "/issues")
        self.write("scripts/make-pot.php", DIST.PUBLIC_URI + "/issues")
        self.write("tests/fixture.php", "<?php")
        self.stage()

    def write(self, name, content):
        # Escribe únicamente dentro del repositorio de pruebas.
        path = self.root / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")

    def stage(self):
        # Actualiza el índice para probar el mismo conjunto que usaría CI.
        subprocess.run(["git", "-C", str(self.root), "add", "."], check=True)

    def test_valid_release_and_reproducible_zip(self):
        # Comprueba auditoría, contenido instalable y reproducibilidad binaria.
        self.assertEqual(DIST.audit(self.root, True), "1.0.0")
        first = DIST.package(self.root, self.root / "output", True)
        before = first.read_bytes()
        self.assertEqual(before, DIST.package(self.root, self.root / "output", True).read_bytes())
        self.assertTrue(first.with_suffix(".zip.sha256").exists())
        with zipfile.ZipFile(first) as archive:
            self.assertIn("cf7-option-limiter/cf7-option-limiter.php", archive.namelist())
            self.assertNotIn("cf7-option-limiter/tests/fixture.php", archive.namelist())
            self.assertNotIn("cf7-option-limiter/scripts/make-pot.php", archive.namelist())

    def test_secret_and_unapproved_destination_are_blocked(self):
        # Usa una credencial sintética construida dinámicamente, nunca una real.
        self.write("sample.txt", "ghp_" + "A" * 36)
        self.stage()
        with self.assertRaisesRegex(DIST.PolicyError, "Posible credencial"):
            DIST.audit(self.root, True)
        self.write("sample.txt", "https://" + "unapproved.example/path")
        self.stage()
        with self.assertRaisesRegex(DIST.PolicyError, "Destino externo"):
            DIST.audit(self.root, True)

    def test_email_and_repository_identity_are_blocked(self):
        # Verifica que los destinos de contacto no revisados no se publiquen.
        self.write("sample.txt", "person" + "@" + "unapproved.example")
        self.stage()
        with self.assertRaisesRegex(DIST.PolicyError, "Dirección de correo"):
            DIST.audit(self.root, True)
        self.write("sample.txt", "https://" + "github.com/" + "unknown/other")
        self.stage()
        with self.assertRaisesRegex(DIST.PolicyError, "Referencia de repositorio"):
            DIST.audit(self.root, True)

    def test_version_mismatch_and_symlink_are_blocked(self):
        # Comprueba que una versión incoherente no se pueda distribuir.
        self.write("versiones.md", "# v2.0.0")
        with self.assertRaisesRegex(DIST.PolicyError, "Versiones desincronizadas"):
            DIST.audit(self.root, True)
        self.write("versiones.md", "# v1.0.0")
        (self.root / "link.txt").symlink_to(self.root / "LICENSE")
        self.stage()
        with self.assertRaisesRegex(DIST.PolicyError, "Modo Git"):
            DIST.audit(self.root, True)


if __name__ == "__main__":
    # Ejecuta las pruebas cuando se invoca el archivo directamente.
    unittest.main()
