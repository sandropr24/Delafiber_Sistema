#!/usr/bin/env python3
"""Paquete de fuentes sin datos privados.

Uso: python3 scripts/package.py --output /ruta/delafiber-source.zip
No ejecuta Composer, seeders, migraciones ni comandos de la aplicación.
El despliegue requiere instalar dependencias y preparar writable/ por separado.
"""

import argparse
import os
from pathlib import Path
import re
import stat
import sys
import zipfile


ROOT_FILES = frozenset({
    "env", ".gitignore", "composer.json", "composer.lock", "spark",
    "preload.php", "phpunit.dist.xml", "README.md", "LICENSE",
})
SOURCE_DIRS = ("app", "public", "tests", "scripts")
PRIVATE_DIRS = frozenset({
    ".git", ".svn", "__pycache__", "writable", "vendor", "build", "builds",
    "dist", "node_modules", "voucher", "vouchers", "uploads",
})
SOURCE_EXTENSIONS = frozenset({
    ".php", ".js", ".cjs", ".mjs", ".py", ".json", ".lock", ".xml",
    ".css", ".md", ".txt", ".html", ".htm", ".svg", ".png", ".jpg",
    ".jpeg", ".gif", ".webp", ".ico", ".woff", ".woff2", ".ttf", ".eot",
})
ARCHIVE_EXTENSIONS = frozenset({".zip", ".gz", ".tgz", ".tar", ".rar", ".7z"})
ASSIGNMENT = re.compile(r"^\s*(?:#\s*)?([A-Za-z_][A-Za-z0-9_.]*)\s*=\s*(.*?)\s*$")


def private_identity(root):
    try:
        info = (root / ".env").stat()
    except FileNotFoundError:
        return None
    return info.st_dev, info.st_ino


def public_template(root):
    path = root / "env"
    if path.is_symlink() or not path.is_file():
        raise ValueError("Falta una plantilla pública env regular.")
    info = path.stat()
    if (info.st_dev, info.st_ino) == private_identity(root):
        raise ValueError("La plantilla pública no puede ser un alias del entorno privado.")
    contents = path.read_text(encoding="utf-8")
    for line in contents.splitlines():
        match = ASSIGNMENT.match(line)
        if not match:
            continue
        key, value = match.groups()
        key = key.lower()
        confidential = (
            any(word in key for word in ("password", "passwd", "secret", "token"))
            or key in {"encryption.key", "seed.adminuser", "seed.admindoc"}
            or (key.startswith("database.") and key.endswith((".username", ".database")))
        )
        public_test_database = key == "database.tests.database" and value == ":memory:"
        if confidential and value.strip("'\"") and not public_test_database:
            # No incluir el valor ni la línea original en el mensaje.
            raise ValueError("La plantilla pública contiene una credencial o dato privado no vacío.")
    return contents


def excluded(path):
    parts = tuple(part.lower() for part in path.parts)
    return (
        any(part in PRIVATE_DIRS or part.startswith(".env") for part in parts)
        or path.suffix.lower() in ARCHIVE_EXTENSIONS
        or ("voucher" in path.stem.lower() and path.suffix.lower() not in {
            ".php", ".js", ".cjs", ".mjs", ".py", ".css", ".md",
        })
    )


def source_files(root):
    # No leer el .env local. Su inode permite excluir también copias por hardlink.
    private_inode = private_identity(root)

    def regular(path):
        if path.is_symlink() or excluded(path.relative_to(root)):
            return False
        info = path.stat(follow_symlinks=False)
        return stat.S_ISREG(info.st_mode) and (info.st_dev, info.st_ino) != private_inode

    for name in sorted(ROOT_FILES):
        path = root / name
        if path.exists() and regular(path):
            yield path
    for name in SOURCE_DIRS:
        base = root / name
        if base.is_symlink() or not base.is_dir():
            continue
        # Podar ANTES de descender: nunca recorrer dependencias ni datos privados.
        for directory, folders, files in os.walk(base, followlinks=False):
            parent = Path(directory)
            folders[:] = sorted(
                folder for folder in folders
                if not (parent / folder).is_symlink()
                and not excluded((parent / folder).relative_to(root))
            )
            for filename in sorted(files):
                path = parent / filename
                if path.suffix.lower() not in SOURCE_EXTENSIONS and path.name != ".htaccess":
                    continue
                if regular(path):
                    yield path


def package(root, output):
    root = root.resolve(strict=True)
    if output.suffix.lower() != ".zip":
        raise ValueError("El destino debe tener extensión .zip.")
    template = public_template(root)
    private_inode = private_identity(root)
    paths = sorted(source_files(root), key=lambda path: path.relative_to(root).as_posix())
    if root / "env" not in paths:
        raise ValueError("La plantilla pública no puede ser un alias del entorno privado.")
    output.parent.mkdir(parents=True, exist_ok=True)
    created = False
    try:
        # 'xb' impide sobrescribir paquetes, enlaces o archivos operativos.
        with output.open("xb") as target:
            created = True
            os.chmod(output, 0o600)
            with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED) as archive:
                for path in paths:
                    relative = path.relative_to(root)
                    # No seguir enlaces que sustituyan un archivo durante la lectura.
                    flags = os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0) | getattr(os, "O_NONBLOCK", 0)
                    with os.fdopen(os.open(path, flags), "rb") as source:
                        info = os.fstat(source.fileno())
                        if not stat.S_ISREG(info.st_mode) or (info.st_dev, info.st_ino) == private_inode:
                            raise ValueError("Un archivo de fuentes cambió durante el empaquetado.")
                        content = source.read()
                    if relative.as_posix() == "env" and content != template.encode("utf-8"):
                        raise ValueError("La plantilla cambió durante el empaquetado.")
                    entry = zipfile.ZipInfo(relative.as_posix(), date_time=(1980, 1, 1, 0, 0, 0))
                    entry.create_system = 3
                    entry.compress_type = zipfile.ZIP_DEFLATED
                    mode = 0o755 if info.st_mode & 0o111 else 0o644
                    entry.external_attr = (stat.S_IFREG | mode) << 16
                    archive.writestr(entry, content)
        return len(paths)
    except BaseException:
        if created:
            output.unlink(missing_ok=True)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=Path(__file__).resolve().parent.parent)
    parser.add_argument("--output", type=Path)
    arguments = parser.parse_args()
    output = arguments.output or arguments.source / "dist" / "delafiber-source.zip"
    try:
        count = package(arguments.source, output)
    except (OSError, ValueError, RuntimeError, zipfile.BadZipFile):
        # Las excepciones del SO pueden incorporar nombres de archivos privados.
        print("No se generó el paquete: revisa la plantilla, el destino y los permisos. No se sobrescriben archivos.", file=sys.stderr)
        return 1
    print(f"Paquete de fuentes generado: {count} archivos.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
