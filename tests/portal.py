"""Validação local. Requer Playwright, Chrome e uma instalação WordPress de teste."""
import os
import json
import re
import secrets
import subprocess
from pathlib import Path
from urllib.parse import parse_qs, urlparse

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[1]
LOCAL = ROOT / ".local"
BASE = os.environ.get("GSC_TEST_URL", "http://127.0.0.1:8188")
if urlparse(BASE).hostname not in {"127.0.0.1", "localhost"}:
    raise SystemExit("A validação só pode rodar em uma instalação local.")
PHP = os.environ.get("GSC_TEST_PHP", "php")
WP = os.environ.get("GSC_TEST_WP_CLI", str(LOCAL / "wp-cli.phar"))
WP_ROOT = os.environ.get("GSC_TEST_WP_ROOT", str(LOCAL / "wordpress"))
CHROME = os.environ.get("GSC_TEST_CHROME")
SUFFIX = secrets.token_hex(4)
PASSWORD = secrets.token_urlsafe(24)
EMAIL = f"owner-{SUFFIX}@guia-sc.test"
TITLE = f"Oficina de teste {SUFFIX}"
OUT = LOCAL / "qa"
OUT.mkdir(parents=True, exist_ok=True)


def wp(mode, *values):
    env = dict(os.environ, GSC_TEST_SUFFIX=SUFFIX, GSC_TEST_PASSWORD=PASSWORD)
    result = subprocess.run(
        [PHP, WP, f"--path={WP_ROOT}", "eval-file", str(ROOT / "tests/fixtures.php"), mode, *map(str, values)],
        capture_output=True,
        text=True,
        encoding="utf-8",
        errors="replace",
        env=env,
        check=False,
    )
    if result.returncode:
        raise RuntimeError(result.stdout + result.stderr)
    print("\n".join(line for line in result.stdout.splitlines() if not line.startswith("RECOVERY:")))
    return result.stdout


def admin_login(page, role):
    page.goto(BASE + "/wp-login.php")
    page.locator("#user_login").fill(f"gsc_qa_{role}_{SUFFIX}")
    page.locator("#user_pass").fill(PASSWORD)
    page.locator("#wp-submit").click()
    expect(page).not_to_have_url(re.compile(r"/wp-login\.php"))


def expect_account_action(page, action, selector="form.gsc-form"):
    form = page.locator(selector)
    expect(form).to_have_attribute("method", "post")
    target = urlparse(form.get_attribute("action"))
    assert target.netloc == urlparse(BASE).netloc
    assert target.path == "/index.php" and parse_qs(target.query) == {"gsc_account": [action]}


def ensure_fits(page):
    assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), page.url
    assert page.locator("main h1").count() == 1, page.url


def check_mobile_shortcut(browser, devices, home, explore, login):
    for device, instruction in (("Pixel 7", "Criar atalho"), ("iPhone 13", "Adicionar à Tela de Início")):
        context = browser.new_context(**devices[device])
        page = context.new_page()
        page.goto(explore, wait_until="domcontentloaded")
        notice = page.get_by_role("dialog", name="Guia na sua tela inicial", include_hidden=True)
        expect(notice).to_be_visible()
        page.get_by_role("button", name="Como adicionar").click()
        expect(page.get_by_text(instruction, exact=True)).to_be_visible()
        expect(page.get_by_role("link", name="Abrir a página inicial do Guia")).to_be_visible()
        ensure_fits(page)

        page.get_by_role("link", name="Abrir a página inicial do Guia").click()
        expect(page).to_have_url(home)
        expect(page.get_by_text(instruction, exact=True)).to_be_visible()
        page.get_by_role("button", name="Não mostrar novamente").click()
        expect(notice).to_be_hidden()
        page.reload(wait_until="domcontentloaded")
        page.wait_for_timeout(1000)
        expect(notice).to_be_hidden()
        page.get_by_role("link", name="Adicionar Guia à tela inicial").click()
        expect(page.get_by_text(instruction, exact=True)).to_be_visible()
        ensure_fits(page)

        page.goto(login, wait_until="domcontentloaded")
        expect(notice).to_have_count(0)
        context.close()

    context = browser.new_context(**devices["Pixel 7"])
    page = context.new_page()
    page.goto(home, wait_until="domcontentloaded")
    expect(page.get_by_role("dialog")).to_be_visible()
    page.evaluate("""() => {
        const event = new Event('beforeinstallprompt', { cancelable: true });
        event.prompt = async () => { window.installRequested = true; };
        event.userChoice = Promise.resolve({ outcome: 'accepted' });
        window.dispatchEvent(event);
    }""")
    page.get_by_role("button", name="Adicionar à tela inicial", exact=True).click()
    expect(page.locator("[data-gsc-home-shortcut]")).to_be_hidden()
    assert page.evaluate("window.installRequested") is True
    manifest = page.request.get(page.locator('link[rel="manifest"]').get_attribute("href"))
    assert manifest.ok and manifest.json()["display"] == "standalone"
    assert [icon["sizes"] for icon in manifest.json()["icons"]] == ["192x192", "512x512"]
    context.close()

    context = browser.new_context(**devices["iPhone 13"])
    context.add_init_script("Object.defineProperty(navigator, 'standalone', {value: true})")
    page = context.new_page()
    page.goto(home, wait_until="domcontentloaded")
    expect(page.locator("[data-gsc-home-shortcut]")).to_be_hidden()
    expect(page.locator("[data-gsc-home-shortcut-link]")).to_be_hidden()
    context.close()

    page = browser.new_page(viewport={"width": 390, "height": 920})
    page.goto(home, wait_until="domcontentloaded")
    expect(page.locator("[data-gsc-home-shortcut]")).to_be_hidden()
    expect(page.locator("[data-gsc-home-shortcut-link]")).to_be_hidden()
    page.close()
    print("OK: pop-up na primeira visita, instruções, confirmação simulada, dispensa e modo independente")


def check_search_plans(browser):
    fixtures = json.loads(re.search(r"^SEARCH_PLANS:(.+)", wp("search-plans"), re.MULTILINE).group(1))
    page = browser.new_page(viewport={"width": 390, "height": 900})
    response = page.goto(BASE + f"/explorar/?busca={fixtures['keyword']}&categoria=casa-e-servicos")
    assert response.ok and "no-cache" in response.headers["cache-control"]
    expect(page.locator(".gsc-listing h3")).to_have_text(fixtures["titles"])
    expect(page.get_by_text("ordem de prioridade é Premium, Básico e Free")).to_be_visible()
    ensure_fits(page)
    page.close()
    print("OK: prioridade na busca entre perfis compatíveis e planos vigentes")


def check_premium(browser):
    ids = json.loads(re.search(r"^SLIDES:(.+)", wp("premium"), re.MULTILINE).group(1))
    page = browser.new_page(viewport={"width": 320, "height": 900}, reduced_motion="reduce")
    response = page.request.get(BASE + "/index.php?rest_route=/gsc-premium/v1/slides")
    assert response.ok and "no-store" in response.headers["cache-control"]
    assert len(response.json()["slides"]) == 2 and response.json()["start_index"] == 0
    page.goto(BASE + "/")
    active = page.locator(".gsc-premium-slide:not([hidden]) h3")
    opening = active.inner_text()
    titles = {f"Primeiro {SUFFIX}", f"Segundo {SUFFIX}"}
    assert opening in titles
    other_opening = (titles - {opening}).pop()
    expect(page.get_by_role("heading", name=f"Agendado {SUFFIX}")).to_have_count(0)
    expect(page.get_by_role("heading", name=f"Expirado {SUFFIX}")).to_have_count(0)
    expect(page.get_by_role("button", name="Iniciar rotação")).to_be_visible()
    page.get_by_role("button", name="Próximo destaque").click()
    expect(active).to_have_text(other_opening)
    with page.expect_response(lambda result: "gsc-premium/v1/slides" in result.url or "gsc-premium%2Fv1%2Fslides" in result.url) as refresh:
        page.evaluate("window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}))")
    assert "new_visit" not in parse_qs(urlparse(refresh.value.url).query)
    expect(active).to_have_text(other_opening)
    ensure_fits(page)
    page.close()

    for title in (other_opening, opening):
        arrival = browser.new_page(reduced_motion="reduce")
        arrival.goto(BASE + "/")
        expect(arrival.locator(".gsc-premium-slide:not([hidden]) h3")).to_have_text(title)
        arrival.close()

    admin = browser.new_page(viewport={"width": 1280, "height": 900})
    admin_login(admin, "administrator")
    admin.goto(BASE + f"/wp-admin/post.php?post={ids['Agendado']}&action=edit")
    admin.locator('input[name="gsc_premium[start]"]').fill("2026-12-02")
    for months, date in (("1 mês", "2027-01-01"), ("2 meses", "2027-02-01"), ("3 meses", "2027-03-01")):
        admin.get_by_role("button", name=months, exact=True).click()
        expect(admin.locator('input[name="gsc_premium[last_day]"]')).to_have_value(date)

    admin.goto(BASE + "/wp-admin/edit.php?post_type=gsc_premium_slide&page=gsc-premium-order")
    order = admin.locator(".gsc-premium-order")
    first = order.locator("li").filter(has_text=f"Primeiro {SUFFIX}")
    second = order.locator("li").filter(has_text=f"Segundo {SUFFIX}")
    handle = second.locator("[data-gsc-drag]").bounding_box()
    target = first.bounding_box()
    assert handle and target
    admin.mouse.move(handle["x"] + handle["width"] / 2, handle["y"] + handle["height"] / 2)
    admin.mouse.down()
    admin.mouse.move(target["x"] + 25, target["y"] + 5, steps=8)
    admin.mouse.up()
    expect(order.locator("li").first).to_contain_text(f"Segundo {SUFFIX}")
    admin.get_by_role("button", name="Salvar ordem").click()
    expect(admin.get_by_text("Ordem salva.")).to_be_visible()
    expect(order.locator("li").first).to_contain_text(f"Segundo {SUFFIX}")
    admin.goto(BASE + "/")
    expect(admin.locator(".gsc-premium-slide h3")).to_have_text([f"Segundo {SUFFIX}", f"Primeiro {SUFFIX}"])
    admin.close()
    print("OK: agendamento, abertura alternada entre visitas, atualização sem avanço e reordenação persistida")


def main(browser):
    for width in (320, 390, 430, 1440):
        page = browser.new_page(viewport={"width": width, "height": 920})
        errors = []
        page.on("pageerror", lambda error: errors.append(str(error)))
        blocked_resources = []
        page.on("response", lambda response: blocked_resources.append(response.url) if response.status >= 400 and "/assets/" in response.url else None)
        for slug in ("", "cadastro/", "entrar/", "mapa/", "agenda/", "fim-de-semana/", "explorar/"):
            response = page.goto(f"{BASE}/{slug}", wait_until="networkidle")
            assert response.status == 200, (slug, response.status)
            ensure_fits(page)
        page.goto(BASE + "/", wait_until="networkidle")
        expect(page.locator(".gsc-hero img")).to_have_js_property("complete", True)
        assert page.locator(".gsc-hero img").evaluate("(img) => img.naturalWidth") > 0
        if width < 800:
            toggle = page.get_by_role("button", name="Menu", exact=True)
            toggle.focus()
            page.keyboard.press("Enter")
            expect(toggle).to_have_attribute("aria-expanded", "true")
            expect(page.get_by_role("navigation", name="Navegação principal")).to_be_visible()
            page.keyboard.press("Escape")
            expect(toggle).to_be_focused()
            expect(toggle).to_have_attribute("aria-expanded", "false")
        if width in (390, 1440):
            page.locator(".gsc-hero h1").click()
            page.screenshot(path=OUT / f"home-{width}.png", full_page=True)
        assert not errors, errors
        assert not blocked_resources, blocked_resources
        page.close()
        print(f"OK: home, menu e rotas públicas com viewport de {width}px")

    owner = browser.new_page(viewport={"width": 390, "height": 900})
    anon = browser.new_page(viewport={"width": 1280, "height": 900})
    mod = browser.new_page(viewport={"width": 1280, "height": 900})
    owner.goto(BASE + "/cadastro/")
    expect(owner.locator('meta[name="robots"]')).to_have_attribute("content", re.compile("noindex"))
    expect_account_action(owner, "register")
    expect(owner.locator('input[name="email"]')).to_have_attribute("required", "")
    owner.locator('input[name="name"]').fill("Anunciante de teste")
    owner.locator('input[name="email"]').fill(EMAIL)
    owner.locator('input[name="password"]').fill(PASSWORD)
    owner.locator('input[name="password_confirm"]').fill(PASSWORD)
    owner.locator('input[name="terms"]').check()
    owner.get_by_role("button", name="Criar conta", exact=True).click()
    expect(owner).to_have_url(re.compile(r"/painel/"))
    ensure_fits(owner)
    expect_account_action(owner, "submit_profile", 'form.gsc-form:has(input[name="listing"])')
    expect_account_action(owner, "update_account", 'form.gsc-form:has(input[name="name"])')
    blocked = anon.request.post(BASE + "/index.php?gsc_account=submit_profile", form={"listing": "0"})
    assert blocked.status == 403 and "Entre em sua conta do Guia" in blocked.text()

    owner.locator('input[name="title"]').fill(TITLE)
    owner.locator('select[name="category"]').select_option(label="Casa e serviços")
    owner.locator('textarea[name="description"]').fill("Serviço local usado para validação.")
    assert owner.locator('datalist option[value="Jardim Cruzeiro do Sul"]').count() == 1
    expect(owner.get_by_role("textbox", name="CEP (opcional)")).to_be_visible()
    expect(owner.get_by_role("textbox", name=re.compile("Região onde você atende"))).to_be_visible()
    expect(owner.get_by_role("combobox", name="Tipo de atendimento")).to_have_count(0)
    for width in (320, 390, 660, 820, 1440):
        owner.set_viewport_size({"width": width, "height": 900})
        ensure_fits(owner)
        cep_field = owner.get_by_role("textbox", name="CEP (opcional)")
        cep = cep_field.bounding_box()
        lookup = owner.get_by_role("button", name="Buscar CEP").bounding_box()
        assert cep and lookup, width
        cep_bottom = cep["y"] + cep["height"]
        assert abs(cep_bottom - lookup["y"] - lookup["height"]) <= 1, width
        assert lookup["x"] >= cep["x"] + cep["width"] and lookup["height"] >= 44, width
        cep_text_width, available_width = cep_field.evaluate("""async input => {
            await document.fonts.ready;
            const style = getComputedStyle(input);
            const canvas = document.createElement('canvas').getContext('2d');
            canvas.font = style.font;
            const space = input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            return [canvas.measureText(input.placeholder).width, space];
        }""")
        assert cep_text_width <= available_width, (width, cep_text_width, available_width)
    owner.set_viewport_size({"width": 390, "height": 900})
    print("OK: botão Buscar CEP ao lado do campo no painel em 320, 390, 660, 820 e 1440 px")
    owner.locator('input[name="address_cep"]').fill("01001000")
    expect(owner.get_by_text("Esse CEP não pertence ao município de São Carlos")).to_be_visible()
    owner.locator('input[name="address_cep"]').fill("13576970")
    expect(owner.get_by_text("CEP encontrado. Complete a rua e o bairro")).to_be_visible()
    expect(owner.locator('input[name="address_street"]')).to_have_value("")
    owner.locator('input[name="address_cep"]').fill("13560010")
    expect(owner.locator('input[name="address_street"]')).to_have_value("Avenida São Carlos")
    expect(owner.locator('input[name="district_name"]')).to_have_value("Centro")
    expect(owner.locator('input[name="address_number"]')).to_be_focused()
    expect(owner.locator('input[name="address_city"]')).to_have_value("São Carlos")
    expect(owner.locator('input[name="address_state"]')).to_have_value("SP")
    owner.locator('input[name="address_number"]').fill("1051")
    owner.locator('input[name="address_complement"]').fill("Endereço privado de validação")
    owner.get_by_text("Completar contatos, fotos e horários").click()
    owner.locator('input[name="cnpj"]').fill("27865757000102")
    owner.locator('input[name="whatsapp"]').fill("16999990000")
    owner.locator('input[name="show_whatsapp"]').check()
    owner.locator('textarea[name="services"]').fill("manutenção de bicicletas")
    owner.get_by_role("combobox", name="Situação de Segunda-feira").select_option("closed")
    owner.get_by_role("combobox", name="Situação de Quarta-feira").select_option("open")
    owner.get_by_role("textbox", name="Turno 1 de Quarta-feira").fill("9h às 12h")
    owner.locator('[data-hours-day="wed"]').get_by_role("button", name="Adicionar turno").click()
    owner.get_by_role("textbox", name="Turno 2 de Quarta-feira").fill("14h às 18h")
    copy_hours = owner.locator("[data-hours-copy]")
    copy_hours.locator("summary").click()
    copy_hours.get_by_role("combobox", name="Copiar de").select_option("wed")
    copy_hours.get_by_role("checkbox", name="Quinta-feira").check()
    copy_hours.get_by_role("button", name="Aplicar cópia").click()
    expect(owner.get_by_role("textbox", name="Turno 2 de Quinta-feira")).to_have_value("14h às 18h")
    owner.get_by_role("button", name="Enviar para revisão").click()
    expect(owner.get_by_text("Em revisão · Plano gratuito")).to_be_visible()
    id = int(parse_qs(urlparse(owner.get_by_role("link", name="Editar perfil").get_attribute("href")).query)["editar"][0])
    print("OK: cadastro, painel, envio com dados privados e estado pendente")

    anon.goto(BASE + "/explorar/?busca=" + SUFFIX)
    expect(anon.get_by_text("Nenhum negócio encontrado")).to_be_visible()
    anon.goto(BASE + f"/painel/?editar={id}")
    expect(anon).to_have_url(re.compile(r"/entrar/"))
    expect(anon.locator('input[name="redirect_to"]')).to_have_value(re.compile(r"/painel/"))

    admin_login(mod, "gsc_moderator")
    mod.goto(BASE + f"/wp-admin/post.php?post={id}&action=edit")
    expect(mod.locator("#gsc-review").get_by_text(f"E-mail do anunciante: {EMAIL}")).to_be_visible()
    mod.locator('input[name="gsc_reason"]').fill("Complementar as informações de atendimento.")
    mod.get_by_role("button", name="Devolver", exact=True).click()
    expect(mod).to_have_url(re.compile(r"gsc_review_result=ok"))
    owner.reload()
    expect(owner.get_by_text("Ajustes solicitados · Plano gratuito")).to_be_visible()
    expect(owner.get_by_text("Complementar as informações de atendimento.")).to_be_visible()

    owner.get_by_role("link", name="Editar perfil").click()
    expect(owner.locator('input[name="district_name"]')).to_have_value("Centro")
    expect(owner.locator('input[name="address_number"]')).to_have_value("1051")
    expect(owner.get_by_role("textbox", name="Turno 1 de Quarta-feira")).to_have_value("9h às 12h")
    expect(owner.get_by_role("textbox", name="Turno 2 de Quarta-feira")).to_have_value("14h às 18h")
    owner.get_by_role("button", name="Enviar para revisão").click()
    expect(owner.get_by_text("Em revisão · Plano gratuito")).to_be_visible()
    mod.goto(BASE + f"/wp-admin/post.php?post={id}&action=edit")
    mod.get_by_role("button", name="Aprovar e publicar").click()
    expect(mod).to_have_url(re.compile(r"gsc_review_result=ok"))
    owner.reload()
    expect(owner.get_by_text("Publicado · Plano gratuito")).to_be_visible()
    for width in (320, 390, 430, 1440):
        owner.set_viewport_size({"width": width, "height": 900})
        ensure_fits(owner)
    owner.set_viewport_size({"width": 390, "height": 900})
    owner.screenshot(path=OUT / "painel-390.png", full_page=True)
    print("OK: devolução com motivo, reenvio, publicação e painel responsivo")

    anon.goto(BASE + "/explorar/?busca=bicicletas&categoria=casa-e-servicos&bairro=centro")
    expect(anon.get_by_role("link", name=TITLE).first).to_be_visible()
    anon.get_by_role("link", name=TITLE).first.click()
    expect(anon.get_by_role("heading", name=TITLE)).to_be_visible()
    assert EMAIL not in anon.content()
    expect(anon.get_by_role("link", name="Falar no WhatsApp")).to_have_attribute("href", "https://wa.me/5516999990000")
    profile_url = anon.url
    hours = anon.get_by_role("region", name="Horários de funcionamento")
    expect(hours.locator("dt")).to_have_text(["Segunda-feira", "Quarta-feira", "Quinta-feira"])
    expect(hours.locator("dd").first).to_have_text("Fechado")
    expect(hours.locator("dd").filter(has_text="14h às 18h")).to_have_count(2)
    expect(hours.locator("dd br")).to_have_count(2)
    expect(anon.get_by_role("link", name="Abrir no Google Maps")).to_have_count(0)
    whatsapp = anon.get_by_role("link", name="Enviar no WhatsApp").get_attribute("href")
    assert urlparse(whatsapp).netloc == "wa.me"
    assert parse_qs(urlparse(whatsapp).query)["text"] == [f"{TITLE} {profile_url}"]
    anon.evaluate("""Object.defineProperty(navigator, 'clipboard', {
        value: {writeText: async url => { window.copiedProfile = url; }}
    })""")
    anon.get_by_role("button", name="Copiar link").click()
    expect(anon.get_by_text("Link copiado.", exact=True)).to_be_visible()
    assert anon.evaluate("window.copiedProfile") == profile_url
    assert "Endereço privado de validação" not in anon.content()
    assert "27865757000102" not in anon.content()
    result = anon.request.get(BASE + f"/wp-json/wp/v2/gsc_negocio/{id}")
    assert result.ok
    assert "Endereço privado de validação" not in result.text() and "27865757000102" not in result.text()
    assert "author" not in result.json() and "author" not in result.json().get("_links", {})
    users = anon.request.get(BASE + "/wp-json/wp/v2/users?per_page=100")
    assert users.ok and all(user.get("name") != "Anunciante de teste" for user in users.json())
    print("OK: busca por serviço e filtros, perfil, WhatsApp autorizado e REST sem dados privados da conta")
    wp("listings", id)
    wp("public-listing-address", id)
    anon.set_viewport_size({"width": 320, "height": 900})
    anon.reload()
    ensure_fits(anon)
    maps = anon.get_by_role("link", name="Abrir no Google Maps").get_attribute("href")
    assert urlparse(maps).netloc == "www.google.com"
    maps_query = parse_qs(urlparse(maps).query)
    assert maps_query["api"] == ["1"] and "Avenida São Carlos, 1051" in maps_query["query"][0]
    print("OK: horários por dia, cópia, compartilhamento e Maps só com endereço público")
    anon.set_viewport_size({"width": 1280, "height": 900})

    other = browser.new_page()
    other.goto(BASE + "/entrar/?redirect_to=https://example.test/externo/")
    expect_account_action(other, "login")
    expect(other.locator('input[name="email"]')).to_have_attribute("required", "")
    rejected = other.request.post(
        BASE + "/index.php?gsc_account=login",
        form={
            "_wpnonce": other.locator('form.gsc-form input[name="_wpnonce"]').input_value(),
            "email": f"gsc_qa_gsc_advertiser_{SUFFIX}",
            "password": PASSWORD,
        },
        max_redirects=0,
    )
    assert rejected.status == 303 and "aviso=login" in rejected.headers["location"]
    other.locator('input[name="email"]').fill(f"gsc_qa_gsc_advertiser_{SUFFIX}@guia-sc.test")
    other.locator('input[name="password"]').fill(PASSWORD)
    other.get_by_role("button", name="Entrar", exact=True).click()
    expect(other).to_have_url(re.compile(r"/painel/"))
    other.goto(BASE + f"/painel/?editar={id}")
    assert other.locator('input[name="title"]').count() == 0
    other.goto(BASE + f"/checkout/?negocio={id}")
    expect(other.get_by_text("Selecione um negócio publicado")).to_be_visible()
    result = other.request.get(BASE + "/wp-admin/edit.php?post_type=gsc_negocio")
    assert result.status == 403
    print("OK: acesso por registro, checkout protegido e redirecionamento interno")

    anon.goto(BASE + "/recuperar-senha/")
    expect_account_action(anon, "recover")
    anon.locator('input[name="email"]').fill(EMAIL)
    anon.get_by_role("button", name="Enviar link de recuperação").click()
    expect(anon.get_by_text("Se houver uma conta")).to_be_visible()
    recovery = re.search(r"^RECOVERY:(\S+)", wp("recovery"), re.MULTILINE).group(1)
    assert urlparse(recovery).hostname in {"127.0.0.1", "localhost"}
    anon.goto(recovery)
    expect_account_action(anon, "reset")
    new_password = secrets.token_urlsafe(24)
    anon.locator('input[name="password"]').fill(new_password)
    anon.locator('input[name="password_confirm"]').fill(new_password)
    anon.get_by_role("button", name="Atualizar senha").click()
    expect(anon.get_by_text("Senha atualizada.")).to_be_visible()
    anon.goto(recovery)
    expect(anon.get_by_text("já foi usado")).to_be_visible()
    print("OK: recuperação em português e chave de uso único")

    event_id = int(re.search(r"EVENT:(\d+)", wp("event")).group(1))
    anon.goto(BASE + "/agenda/")
    expect(anon.get_by_role("link", name=f"Evento QA {SUFFIX}")).to_be_visible()
    anon.get_by_role("link", name=f"Evento QA {SUFFIX}").click()
    url = anon.url
    wp("cancel", event_id)
    anon.goto(url)
    expect(anon.get_by_text("Evento cancelado pelo organizador.")).to_be_visible()
    wp("feed")
    response = anon.goto(BASE + "/nao-existe-guia-sc/")
    assert response.status == 404
    expect(anon.get_by_role("heading", name="Página não encontrada")).to_be_visible()
    print("OK: agenda, rota de evento cancelado e 404")

    generated = json.loads(re.search(r"^LINKS:(.+)", wp("plain-links"), re.MULTILINE).group(1))
    try:
        routes = generated["routes"]
        for slug, heading in (("explorar", "Explorar negócios"), ("agenda", "Agenda de São Carlos"), ("fim-de-semana", "O que fazer no fim de semana")):
            response = anon.goto(BASE + f"/?page_id={routes[slug]}")
            assert response.status == 200
            expect(anon.get_by_role("heading", name=heading, exact=True)).to_be_visible()
        anon.goto(BASE + "/")
        anon.get_by_role("searchbox").fill("Termo sem resultado de verificação")
        anon.get_by_role("button", name="Buscar", exact=True).click()
        expect(anon.get_by_role("heading", name="Nenhum negócio encontrado")).to_be_visible()
        assert parse_qs(urlparse(anon.url).query)["page_id"] == [str(routes["explorar"])]
        anon.goto(BASE + f"/?page_id={routes['painel']}")
        assert parse_qs(urlparse(anon.url).query)["page_id"] == [str(routes["entrar"])]
        assert anon.request.get(BASE + "/?gsc_categoria=gastronomia").status == 200
        assert anon.request.get(BASE + "/?gsc_bairro=centro").status == 200
        assert anon.request.get(BASE + "/?page_id=2147483000").status == 404
        assert anon.request.get(BASE + "/index.php?rest_route=/wp/v2/gsc_negocio").ok
        assert anon.request.get(BASE + "/?sitemap=index").ok
        print("OK: navegação, busca, sessão, taxonomias, 404, REST e sitemap com URLs por ID")
    finally:
        wp("restore-links", generated["previous"])


if __name__ == "__main__":
    try:
        wp("prepare")
        with sync_playwright() as playwright:
            config = {"headless": True}
            if CHROME:
                config["executable_path"] = CHROME
            browser = playwright.chromium.launch(**config)
            check_mobile_shortcut(browser, playwright.devices, BASE + "/", BASE + "/explorar/", BASE + "/entrar/")
            main(browser)
            check_premium(browser)
            check_search_plans(browser)
    finally:
        wp("cleanup")
