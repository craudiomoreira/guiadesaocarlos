"""Publica a primeira release no WordPress do Guia pelo Dante Testa AI Connector."""
import argparse
import base64
from html import unescape
import json
import os
import re
import subprocess
from datetime import datetime, UTC
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import parse_qs, urlencode, urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener

from release import COMPONENTS, MANIFEST, OUTPUT, ROOT, WP_CONTENT, sha

ORIGIN = "https://guiadesaocarlos.com.br"
SERVER = "guiadesaocarlos-com-br-elementor"
PLUGINS = ("guia-sc/guia-sc.php", "guia-sc-agenda/guia-sc-agenda.php", "guia-sc-premium/guia-sc-premium.php")
OPTIONS = {
    "timezone_string": "America/Sao_Paulo", "permalink_structure": "/%postname%/", "WPLANG": "pt_BR",
    "blogname": "Guia de São Carlos", "blogdescription": "Comércio, serviços e agenda em São Carlos, SP",
}
PAGES = {
    "explorar", "mapa", "cadastro", "entrar", "recuperar-senha", "painel", "checkout", "noticias",
    "sobre", "contato", "ajuda", "termos", "privacidade", "agenda", "fim-de-semana",
}


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


OPENER = build_opener(NoRedirect())


def site_request(url, *, method="GET", payload=None, authorization=None):
    parts = urlsplit(url)
    if urlsplit(ORIGIN).netloc != parts.netloc or parts.scheme != "https":
        raise RuntimeError("Tentativa de conexão fora da origem autorizada.")
    headers = {"User-Agent": "GuiaSaoCarlos-Release/1.0"}
    if authorization:
        headers.update({"Authorization": authorization, "Accept": "application/json"})
    data = None
    if payload is not None:
        data = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        headers["Content-Type"] = "application/json"
    request = Request(url, data=data, headers=headers, method=method)
    try:
        with OPENER.open(request, timeout=35) as response:
            return response.status, response.headers, response.read()
    except HTTPError as response:
        return response.code, response.headers, response.read()


def connector(authorization, route, *, method="GET", query=None, payload=None):
    params = {"rest_route": "/dtai/v1" + route, **(query or {})}
    status, _, body = site_request(
        ORIGIN + "/index.php?" + urlencode(params),
        method=method, payload=payload, authorization=authorization,
    )
    try:
        result = json.loads(body)
    except (ValueError, UnicodeDecodeError):
        raise RuntimeError(f"{route} retornou HTTP {status} sem JSON válido.") from None
    if status >= 300:
        raw_code = result.get("code", "") if isinstance(result, dict) else ""
        code = raw_code if re.fullmatch(r"[a-zA-Z0-9_-]{1,60}", str(raw_code)) else ""
        raise RuntimeError(f"{route} retornou HTTP {status} {code}.".strip())
    return result


def auth_from_profile():
    profile = Path(os.environ.get("USERPROFILE", str(Path.home()))) / "mcp-config.json"
    entry = json.loads(profile.read_text(encoding="utf-8-sig"))["mcpServers"][SERVER]
    target = urlsplit(entry["url"])
    if f"{target.scheme}://{target.netloc}" != ORIGIN:
        raise RuntimeError("O perfil MCP aponta para outro domínio.")
    authorization = entry["headers"]["Authorization"]
    if not re.fullmatch(r"Basic [A-Za-z0-9+/]+={0,2}", authorization):
        raise RuntimeError("O perfil MCP não tem credencial Basic utilizável.")
    return authorization


def git(*args):
    return subprocess.run(["git", *args], cwd=ROOT, check=True, capture_output=True, text=True).stdout.strip()


def validate_inventory():
    data = json.loads(MANIFEST.read_text(encoding="utf-8"))
    if tuple(data) != COMPONENTS:
        raise RuntimeError("O manifesto não corresponde aos componentes previstos.")
    for component, unit in data.items():
        name = Path(component)
        if unit["package"] != f"{name.parent.name}-{name.name}.zip":
            raise RuntimeError("Nome de pacote inesperado.")
        package = OUTPUT / unit["package"]
        if sha(package.read_bytes()) != unit["sha256"]:
            raise RuntimeError(f"Pacote divergente: {component}.")
        actual_files = {p.relative_to(WP_CONTENT).as_posix() for p in (WP_CONTENT / component).rglob("*") if p.is_file()}
        if actual_files != {entry["path"] for entry in unit["files"]}:
            raise RuntimeError(f"Conteúdo fora do inventário: {component}.")
        for entry in unit["files"]:
            source = WP_CONTENT / entry["path"]
            if not source.resolve().is_relative_to(WP_CONTENT.resolve()) or sha(source.read_bytes()) != entry["sha256"]:
                raise RuntimeError(f"Arquivo divergente: {entry['path']}.")
    return data


def stock_items(pages, posts):
    checks = (
        ("page", pages, "sample-page", "Sample Page", "This is an example page. It's different from a blog post"),
        ("post", posts, "hello-world", "Hello world!", "Welcome to WordPress. This is your first post."),
    )
    for kind, records, slug, title, text_start in checks:
        for record in records:
            text = unescape(re.sub(r"<[^>]*>", "", record.get("content", ""))).strip()
            if record.get("name") == slug and record.get("title") == title and record.get("status") == "publish" and text.startswith(text_start):
                yield kind, record


def post_id(record):
    value = record.get("ID", record.get("id"))
    if isinstance(value, bool) or not str(value).isdigit() or int(value) < 1:
        raise RuntimeError("O conector não identificou um conteúdo por ID.")
    return int(value)


def post_status(endpoint, kind, record, status):
    result = endpoint("/posts", method="POST", payload={
        "type": kind, "id": post_id(record), "name": record["name"], "status": status,
        "title": record["title"], "content": record["content"], "menu_order": record.get("menu_order", 0),
    })
    if result.get("saved") is not True:
        raise RuntimeError("Estado do conteúdo não confirmado.")


def connector_file(endpoint, path):
    value = endpoint("/fs", query={"path": path, "base64": "1"})
    return base64.b64decode(value["content"], validate=True)


def replace_connector_file(endpoint, path, content):
    endpoint("/fs", method="POST", payload={
        "path": path, "content": base64.b64encode(content).decode("ascii"), "base64": True,
    })
    if connector_file(endpoint, path) != content:
        raise RuntimeError(f"Arquivo remoto divergente após gravação: {path}.")


def wordpress_rewrite_file(content):
    marker = rb"(?ms)^# BEGIN WordPress(\r?\n)(.*?)^# END WordPress(?:\r?\n|$)"
    blocks = list(re.finditer(marker, content))
    if len(blocks) != 1:
        raise RuntimeError("O .htaccess não tem um único bloco gerenciado pelo WordPress.")
    block = blocks[0]
    newline, body = block.groups()
    if b"RewriteEngine On" in body and b"RewriteRule . /index.php [L]" in body:
        return content
    if any(line.strip() and not line.lstrip().startswith(b"#") for line in body.splitlines()):
        raise RuntimeError("O bloco WordPress contém regras próprias que exigem revisão.")
    rules = (
        b"<IfModule mod_rewrite.c>",
        b"RewriteEngine On",
        b"RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]",
        b"RewriteBase /",
        rb"RewriteRule ^index\.php$ - [L]",
        b"RewriteCond %{REQUEST_FILENAME} !-f",
        b"RewriteCond %{REQUEST_FILENAME} !-d",
        b"RewriteRule . /index.php [L]",
        b"</IfModule>",
    )
    return content[:block.end(2)] + newline.join(rules) + newline + content[block.end(2):]


def public(path):
    url = ORIGIN + path
    for _ in range(5):
        status, headers, body = site_request(url)
        if status not in (301, 302, 303, 307, 308) or not headers.get("Location"):
            return status, url, headers, body
        url = urljoin(url, headers["Location"])
    raise RuntimeError(f"Redirecionamentos excessivos em {path}.")


def protect_backup(data, extension):
    stamp = datetime.now(UTC).strftime("guia-sc-%Y%m%d-%H%M%S")
    destination = ROOT / ".local/backups" / f"{stamp}.{extension}.dpapi"
    destination.parent.mkdir(parents=True, exist_ok=True)
    env = dict(os.environ, GSC_BACKUP_DEST=str(destination))
    code = """
    $ErrorActionPreference = 'Stop'
    Add-Type -AssemblyName System.Security
    $raw = [Convert]::FromBase64String([Console]::In.ReadToEnd())
    $mode = [Security.Cryptography.DataProtectionScope]::CurrentUser
    $wrapped = [Security.Cryptography.ProtectedData]::Protect($raw, $null, $mode)
    [IO.File]::WriteAllBytes($env:GSC_BACKUP_DEST, $wrapped)
    $opened = [Security.Cryptography.ProtectedData]::Unprotect([IO.File]::ReadAllBytes($env:GSC_BACKUP_DEST), $null, $mode)
    $sum = [Security.Cryptography.SHA256]::Create()
    $actual = [Convert]::ToBase64String($sum.ComputeHash($opened))
    $expected = [Convert]::ToBase64String($sum.ComputeHash($raw))
    if ($actual -cne $expected) { exit 2 }
    """
    encoded = base64.b64encode(code.encode("utf-16le")).decode("ascii")
    process = subprocess.run(
        ["powershell", "-NoProfile", "-NonInteractive", "-EncodedCommand", encoded],
        input=base64.b64encode(data).decode("ascii"), text=True, capture_output=True, env=env, check=False,
    )
    if process.returncode or not destination.is_file():
        raise RuntimeError("Não foi possível salvar e validar o backup criptografado.")
    return destination


def encrypted_backup(result):
    data = base64.b64decode(result["base64"], validate=True)
    if len(data) != int(result["bytes"]) or b"CREATE TABLE" not in data or b"INSERT INTO" not in data:
        raise RuntimeError("O backup retornado não contém um dump íntegro.")
    return protect_backup(data, "sql")


def smoke(release, pages=None):
    checked = {}
    checks = {
        "/": "Encontre o melhor",
        "/explorar/": "Nenhum negócio encontrado",
        "/mapa/": "Mapa de negócios",
        "/agenda/": "Agenda de São Carlos",
        "/fim-de-semana/": "O que fazer no fim de semana",
        "/cadastro/": "Criar conta",
        "/entrar/": "Entre na sua conta",
        "/recuperar-senha/": "Recuperar senha",
        "/noticias/": "Notícias do Guia",
        "/contato/": "Contato",
        "/categoria/gastronomia/": "Gastronomia",
        "/bairro/centro/": "Centro",
    }
    def public_path(path):
        if pages is None or path == "/":
            return path
        if path.startswith("/categoria/"):
            return "/?" + urlencode({"gsc_categoria": path.strip("/").split("/")[-1]})
        if path.startswith("/bairro/"):
            return "/?" + urlencode({"gsc_bairro": path.strip("/").split("/")[-1]})
        return "/?" + urlencode({"page_id": pages[path.strip("/")]})

    for path, marker in checks.items():
        status, url, headers, body = public(public_path(path))
        if status != 200 or marker.encode() not in body:
            raise RuntimeError(f"Rota pública inesperada: {path}, HTTP {status}.")
        checked[path] = {"status": status, "url": url, "cache": headers.get("CF-Cache-Status") or headers.get("X-HCDN-Cache-Status") or headers.get("X-LiteSpeed-Cache")}
    status, url, headers, body = public(public_path("/painel/"))
    login = urlsplit(url).path.endswith("/entrar/") if pages is None else parse_qs(urlsplit(url).query).get("page_id") == [str(pages["entrar"])]
    if status != 200 or not login or b"noindex" not in body:
        raise RuntimeError("Proteção pública do painel não confirmada.")
    checked["/painel/"] = {"status": "redireciona para o login"}
    status, _, _, _ = public("/rota-que-nao-existe-guia-sc/" if pages is None else "/?page_id=2147483000")
    if status != 404:
        raise RuntimeError(f"Rota inexistente retornou HTTP {status}.")
    checked["404"] = {"status": status}
    rest = "/wp-json/wp/v2/gsc_negocio?per_page=1" if pages is None else "/index.php?rest_route=/wp/v2/gsc_negocio&per_page=1"
    status, _, _, body = public(rest)
    if status != 200 or json.loads(body) != []:
        raise RuntimeError("O diretório comercial precisa iniciar vazio.")
    checked["REST"] = {"status": status, "directory_empty": True}
    sitemap = "/wp-sitemap.xml" if pages is None else "/?sitemap=index"
    status, _, _, body = public(sitemap)
    if status != 200 or b"<sitemap" not in body:
        raise RuntimeError("Sitemap público indisponível.")
    checked["sitemap"] = {"status": status, "url": ORIGIN + sitemap}
    for filename in ("style.css", "assets/site.js", "assets/images/praca-xv.webp", "assets/images/catedral.webp"):
        path = "themes/guia-sc/" + filename
        item = next(entry for entry in release["themes/guia-sc"]["files"] if entry["path"] == path)
        status, _, _, body = public("/wp-content/" + path)
        if status != 200 or sha(body) != item["sha256"]:
            raise RuntimeError(f"Asset público divergente: {filename}.")
    checked["assets"] = {"hashes": 4}
    return checked


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--apply", action="store_true", help="Efetua backup, instalação, verificação e ativação.")
    parser.add_argument("--resume", action="store_true", help="Retoma uma implantação revertida e reutiliza os arquivos conferidos.")
    parser.add_argument("--first-attempt-page-ids", type=int, nargs="+", default=[], help="IDs observados de páginas criadas pela tentativa inicial, se o recibo anterior não registrou os IDs de origem.")
    parser.add_argument("--plain-links", action="store_true", help="Usa links nativos por ID quando a hospedagem não encaminha as URLs amigáveis.")
    args = parser.parse_args()
    if (args.resume and not args.apply) or (args.first_attempt_page_ids and not args.resume):
        parser.error("A retomada requer --apply; IDs anteriores só são aceitos com --resume.")
    authorization = auth_from_profile()
    api = lambda route, **kwargs: connector(authorization, route, **kwargs)
    info = api("/info")
    if info.get("site_url", "").rstrip("/") != ORIGIN or not info.get("is_https"):
        raise RuntimeError("A identidade HTTPS do site não corresponde ao projeto.")
    theme = info.get("theme", {}).get("stylesheet")
    if not theme:
        raise RuntimeError("Não foi possível confirmar o tema atual para rollback.")
    plugins = api("/plugins")
    themes = api("/themes")
    options = {key: api("/options/" + key)["value"] for key in OPTIONS}
    original_pages = api("/posts", query={"type": "page", "per_page": 200})
    if not all(isinstance(items, list) for items in [plugins, themes, original_pages]):
        raise RuntimeError("O Connector não devolveu inventários transitáveis.")
    present = {p["plugin"] for p in plugins} & set(PLUGINS)
    existing_theme = any(t["stylesheet"] == "guia-sc" for t in themes)
    print(f"Origem validada, WordPress {info.get('wp')}, PHP {info.get('php')}, tema ativo {theme}.", flush=True)
    print(f"Páginas existentes: {len(original_pages)}. Componentes próprios instalados: {len(present) + int(existing_theme)}.", flush=True)
    if not args.apply:
        return
    if len(original_pages) >= 200:
        raise RuntimeError("O inventário de páginas precisa caber em uma consulta para a primeira publicação.")
    if not args.resume and (present or existing_theme):
        raise RuntimeError("Este fluxo é para a primeira implantação. Revise os componentes e dados já existentes.")
    if git("status", "--porcelain"):
        raise RuntimeError("A cópia de trabalho precisa coincidir com a revisão registrada.")
    revision = git("rev-parse", "HEAD")
    release = validate_inventory()
    original_posts = api("/posts", query={"type": "post", "per_page": 30})
    stock = list(stock_items(original_pages, original_posts))
    desired = dict(OPTIONS, permalink_structure="") if args.plain_links else OPTIONS
    expected = {key: value for key, value in desired.items() if options[key] != value}
    receipt = ROOT / ".local/deploy.json"
    original_page_ids = {post_id(p) for p in original_pages}
    resumed_pages = []
    previous_hashes = {}
    if args.resume:
        previous = json.loads(receipt.read_text(encoding="utf-8"))
        verify_existing = (
            present == set(PLUGINS) and existing_theme and theme != "guia-sc"
            and all(not p["active"] for p in plugins if p["plugin"] in PLUGINS)
            and previous.get("status") in ("rollback_done", "rollback_incomplete")
            and previous.get("previous_theme") == theme and previous.get("previous_options") == options
        )
        if not verify_existing:
            raise RuntimeError("A configuração ativa precisa coincidir com o estado anterior à tentativa.")
        previous_release = json.loads(git("show", previous["commit"] + ":wordpress/manifest.json"))
        previous_hashes = {entry["path"]: entry["sha256"] for unit in previous_release.values() for entry in unit["files"]}
        if "original_page_ids" in previous:
            original_page_ids = set(previous["original_page_ids"])
        elif args.first_attempt_page_ids:
            created = set(args.first_attempt_page_ids)
            candidates = [p for p in original_pages if post_id(p) in created]
            if len(candidates) != len(created) or {p["name"] for p in candidates} != PAGES:
                raise RuntimeError("Os IDs dados não correspondem às páginas iniciais da release.")
            original_page_ids -= created
        else:
            raise RuntimeError("O recibo anterior não tem os IDs de origem. Confira as páginas antes de retomar.")
        resumed_pages = [p for p in original_pages if post_id(p) not in original_page_ids and p["name"] in PAGES]
        previous_path = receipt.with_name(datetime.now(UTC).strftime("deploy-anterior-%Y%m%d-%H%M%S.json"))
        previous_path.write_bytes(receipt.read_bytes())
    report = {
        "commit": revision, "previous_theme": theme, "previous_options": options,
        "original_page_ids": sorted(original_page_ids), "status": "preparing", "permalinks": "id" if args.plain_links else "slug",
    }

    def persist():
        receipt.write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    persist()
    export = api("/db/export")
    report["backup"] = str(encrypted_backup(export).relative_to(ROOT))
    original_rewrite = connector_file(api, ".htaccess")
    report["rewrite_backup"] = str(protect_backup(original_rewrite, "htaccess").relative_to(ROOT))
    persist()
    print("Backups do banco e das regras do servidor confirmados e criptografados.", flush=True)

    try:
        if not args.resume:
            for component, unit in release.items():
                kind = component.split("/", 1)[0]
                package = base64.b64encode((OUTPUT / unit["package"]).read_bytes()).decode("ascii")
                response = api(f"/{kind}/install", method="POST", payload={"zip_b64": package})
                if response.get("installed") is not True:
                    raise RuntimeError(f"O Connector não confirmou a instalação de {component}.")
        confirmed = 0
        replacements = []
        for unit in release.values():
            for entry in unit["files"]:
                current_hash = sha(connector_file(api, entry["path"]))
                if current_hash != entry["sha256"]:
                    if args.resume and current_hash == previous_hashes.get(entry["path"]):
                        replacements.append(entry["path"])
                    else:
                        raise RuntimeError(f"Hash remoto divergente: {entry['path']}.")
                confirmed += 1
        for path in replacements:
            replace_connector_file(api, path, (WP_CONTENT / path).read_bytes())
        report["updated_inactive_files"] = len(replacements)
        report["verified_files"] = confirmed
        print(f"{confirmed} arquivos conferidos no servidor antes da ativação.", flush=True)
        for key, value in expected.items():
            if api("/options", method="POST", payload={"key": key, "value": value}).get("value") != value:
                raise RuntimeError(f"Opção não confirmada: {key}.")
        for plugin in PLUGINS:
            result = api("/plugins/state", method="POST", payload={"plugin": plugin, "action": "activate"})
            if result.get("active") is not True:
                raise RuntimeError(f"Plugin não ativado: {plugin}.")
        if api("/themes/activate", method="POST", payload={"stylesheet": "guia-sc"}).get("active") != "guia-sc":
            raise RuntimeError("Ativação do tema não confirmada.")
        for record in resumed_pages:
            if record["status"] == "draft":
                post_status(api, "page", record, "publish")
        for kind, record in stock:
            post_status(api, kind, record, "draft")
        report["stock_drafted"] = len(stock)
        api("/maintenance", method="POST", payload={"action": "all"})
        if not args.plain_links:
            current_rewrite = connector_file(api, ".htaccess")
            prepared_rewrite = wordpress_rewrite_file(current_rewrite)
            if prepared_rewrite != current_rewrite:
                replace_connector_file(api, ".htaccess", prepared_rewrite)
                api("/maintenance", method="POST", payload={"action": "clear_cache"})
        report["rewrite_updated"] = connector_file(api, ".htaccess") != original_rewrite
        pages = None
        if args.plain_links:
            public_pages = api("/posts", query={"type": "page", "status": "publish", "per_page": 200})
            pages = {p["name"]: post_id(p) for p in public_pages if p["name"] in PAGES}
            if set(pages) != PAGES:
                raise RuntimeError("Alguma página da release está fora do inventário público.")
        report["public"] = smoke(release, pages)
        if api("/info").get("theme", {}).get("stylesheet") != "guia-sc":
            raise RuntimeError("O tema ativo diverge da release.")
        report["status"] = "public_verified"
        persist()
        print(f"Release {revision} validada em {ORIGIN}/.", flush=True)
    except Exception:
        report["status"] = "rollback_pending"
        persist()
        failures = []

        def reverse(route, payload=None, query=None, method="POST"):
            try:
                api(route, method=method, payload=payload, query=query)
            except Exception:
                failures.append(route)

        reverse("/themes/activate", {"stylesheet": theme})
        for plugin in reversed(PLUGINS):
            reverse("/plugins/state", {"plugin": plugin, "action": "deactivate"})
        for key in expected:
            if options[key] is None:
                reverse("/options/" + key, method="DELETE")
            else:
                reverse("/options", {"key": key, "value": options[key]})
        for kind, record in stock:
            try:
                post_status(api, kind, record, "publish")
            except Exception:
                failures.append("/posts")
        try:
            current = api("/posts", query={"type": "page", "per_page": 200})
            for p in current:
                if post_id(p) not in original_page_ids and p["name"] in PAGES:
                    post_status(api, "page", p, "draft")
        except Exception:
            failures.append("/posts")
        reverse("/maintenance", {"action": "all"})
        try:
            if connector_file(api, ".htaccess") != original_rewrite:
                replace_connector_file(api, ".htaccess", original_rewrite)
        except Exception:
            failures.append(".htaccess")
        report["status"] = "rollback_incomplete" if failures else "rollback_done"
        report["rollback_failures"] = failures
        persist()
        print("Estado após falha: " + report["status"], flush=True)
        raise


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        message = str(error) if isinstance(error, RuntimeError) else type(error).__name__
        raise SystemExit(message) from None
