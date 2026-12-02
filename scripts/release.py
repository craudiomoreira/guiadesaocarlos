"""Gera o manifesto e os pacotes dos componentes próprios do Guia."""
import hashlib
import json
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
WP_CONTENT = ROOT / "wordpress/wp-content"
OUTPUT = ROOT / ".local/release"
MANIFEST = ROOT / "wordpress/manifest.json"
COMPONENTS = ("plugins/guia-sc", "plugins/guia-sc-agenda", "plugins/guia-sc-premium", "themes/guia-sc")
EXTENSIONS = {".php", ".css", ".js", ".webp", ".jpg", ".json", ".png"}


def sha(data):
    return hashlib.sha256(data).hexdigest()


def build():
    OUTPUT.mkdir(parents=True, exist_ok=True)
    inventory = {}
    for component in COMPONENTS:
        directory = WP_CONTENT / component
        package = OUTPUT / f"{directory.parent.name}-{directory.name}.zip"
        files = []
        with zipfile.ZipFile(package, "w", compression=zipfile.ZIP_DEFLATED) as archive:
            for path in sorted(directory.rglob("*")):
                if path.is_dir():
                    continue
                if path.suffix not in EXTENSIONS or path.is_symlink():
                    raise ValueError(f"Arquivo fora do inventário permitido: {path}")
                data = path.read_bytes()
                relative = path.relative_to(WP_CONTENT).as_posix()
                filename = path.relative_to(directory.parent).as_posix()
                descriptor = zipfile.ZipInfo(filename, (2026, 1, 1, 0, 0, 0))
                descriptor.compress_type = zipfile.ZIP_DEFLATED
                descriptor.external_attr = 0o100644 << 16
                archive.writestr(descriptor, data)
                files.append({"path": relative, "sha256": sha(data), "size": len(data)})
        if not files:
            raise ValueError(f"Componente vazio: {component}")
        inventory[component] = {"package": package.name, "sha256": sha(package.read_bytes()), "files": files}
    MANIFEST.write_text(json.dumps(inventory, ensure_ascii=False, indent=2) + "\n", encoding="utf-8", newline="\n")
    return inventory


if __name__ == "__main__":
    result = build()
    print(f"{sum(len(unit['files']) for unit in result.values())} arquivos inventariados em {len(result)} pacotes.")
