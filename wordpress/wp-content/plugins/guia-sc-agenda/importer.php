<?php
/**
 * Importador de eventos (RSS/Atom e iCal) para a Agenda do Guia.
 * Reaproveita o tipo gsc_evento, gsc_save_event_meta() e gsc_event_ready().
 */

defined('ABSPATH') || exit;

const GSC_IMP_OPTION = 'gsc_import_settings';
const GSC_IMP_LOG = 'gsc_import_log';
const GSC_IMP_IGNORED = 'gsc_import_ignored';
const GSC_IMP_HOOK = 'gsc_event_import_cron';
const GSC_IMP_PRIORITY = ['Cultura', 'Saúde', 'Ciência e educação'];

function gsc_imp_defaults(): array {
    return [
        'sources' => [[
            'id' => 'prefeitura', 'label' => 'Prefeitura de São Carlos – notícias',
            'url' => 'https://www.saocarlos.sp.gov.br/index.php/noticias-2026.html?format=feed&type=rss',
            'type' => 'rss', 'organizer' => 'Prefeitura de São Carlos', 'enabled' => 1, 'trusted' => 0,
        ], [
            'id' => 'icmc', 'label' => 'ICMC/USP – eventos', 'url' => 'https://www.icmc.usp.br/eventos?format=feed',
            'type' => 'rss', 'organizer' => 'ICMC/USP São Carlos', 'place' => 'ICMC/USP, São Carlos (confira o local na fonte)',
            'fetch_page' => 1, 'enabled' => 1, 'trusted' => 0,
        ]],
        'categories' => [
            'Cultura' => 'teatro, show, música, musical, exposição, cinema, festival, dança, arte, cultura, concerto, orquestra, sarau, literatura, livro, biblioteca, museu, carnaval, folclore, coral, coros, artesanato, banda, espetáculo, feira, natal',
            'Saúde' => 'saúde, vacina, vacinação, mutirão, UBS, hospital, sangue, exame, atendimento, prevenção, outubro rosa, novembro azul, dengue, consulta, bem-estar, enfermagem',
            'Ciência e educação' => 'educação, escola, curso, oficina, palestra, vestibular, cursinho, formatura, aula, seminário, universidade, UFSCar, USP, ciência, ciências, tecnologia, inovação, workshop, congresso, simpósio, FESC, alunos',
        ],
        'event_words' => 'evento, show, exposição, oficina, palestra, festival, feira, curso, vacinação, mutirão, apresentação, lançamento, encontro, seminário, workshop, congresso, simpósio, torneio, campeonato, corrida, caminhada, sarau, espetáculo, cinema, teatro, concerto, campanha, celebração, formatura, inauguração, programação, aula aberta',
    ];
}

function gsc_imp_settings(): array {
    $saved = (array) get_option(GSC_IMP_OPTION, []);
    $defaults = gsc_imp_defaults();
    return [
        'sources' => isset($saved['sources']) && is_array($saved['sources']) ? $saved['sources'] : $defaults['sources'],
        'categories' => !empty($saved['categories']) && is_array($saved['categories']) ? $saved['categories'] : $defaults['categories'],
        'event_words' => isset($saved['event_words']) && is_string($saved['event_words']) && $saved['event_words'] !== '' ? $saved['event_words'] : $defaults['event_words'],
    ];
}

function gsc_imp_csv(string $value): array {
    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn(string $w): bool => $w !== '' && mb_strlen($w) <= 60));
}

function gsc_imp_norm(string $text): string {
    return strtolower(remove_accents($text));
}

/* ---------- Agendamento ---------- */

add_action('init', static function (): void {
    if (!wp_next_scheduled(GSC_IMP_HOOK)) {
        wp_schedule_event(time() + 10 * MINUTE_IN_SECONDS, 'twicedaily', GSC_IMP_HOOK);
    }
});

add_action(GSC_IMP_HOOK, static function (): void {
    gsc_imp_run(false);
});

/* ---------- robots.txt ---------- */

function gsc_imp_robots_allows(string $url): bool {
    $parts = wp_parse_url($url);
    if (empty($parts['host']) || empty($parts['scheme'])) {
        return false;
    }
    $key = 'gsc_imp_robots_' . md5($parts['host']);
    $rules = get_transient($key);
    if (!is_array($rules)) {
        $rules = [];
        $res = gsc_imp_get($parts['scheme'] . '://' . $parts['host'] . '/robots.txt', [
            'timeout' => 8, 'redirection' => 2, 'limit_response_size' => 65536, 'user-agent' => gsc_imp_agent(),
        ]);
        $code = (int) wp_remote_retrieve_response_code($res);
        if ($code === 200) {
            $applies = false;
            $seen_rule = false;
            foreach (preg_split('/\R/', (string) wp_remote_retrieve_body($res)) as $line) {
                $line = trim(preg_replace('/#.*/', '', $line));
                if (!preg_match('/^([A-Za-z\-]+)\s*:\s*(.*)$/', $line, $m)) {
                    continue;
                }
                $field = strtolower($m[1]);
                if ($field === 'user-agent') {
                    if ($seen_rule) {
                        $applies = false;
                        $seen_rule = false;
                    }
                    $agent = strtolower(trim($m[2]));
                    $applies = $applies || $agent === '*' || str_contains(strtolower(gsc_imp_agent()), $agent);
                } elseif (in_array($field, ['allow', 'disallow'], true)) {
                    $seen_rule = true;
                    if ($applies && $m[2] !== '') {
                        $rules[] = [$field, $m[2]];
                    }
                }
            }
        }
        set_transient($key, $rules, $code === 200 ? DAY_IN_SECONDS : HOUR_IN_SECONDS);
    }
    $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    $best = -1;
    $allowed = true;
    foreach ($rules as [$type, $pattern]) {
        $regex = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')) . '#';
        if (preg_match($regex, $path) && strlen($pattern) >= $best) {
            if (strlen($pattern) > $best || $type === 'allow') {
                $allowed = $type === 'allow';
            }
            $best = strlen($pattern);
        }
    }
    return $allowed;
}

/**
 * GET seguro. Alguns sites (ex.: Prefeitura) enviam só o certificado final, sem o intermediário
 * Let's Encrypt; nesse caso repete a consulta, COM verificação, usando um pacote que inclui o intermediário público.
 */
function gsc_imp_get(string $url, array $args): array|WP_Error {
    $res = wp_safe_remote_get($url, $args);
    $bundle = '';
    if (is_wp_error($res) && stripos($res->get_error_message(), 'certificate') !== false) {
        $extra = __DIR__ . '/certs/lets-encrypt-yr1.pem';
        $dir = wp_upload_dir(null, false);
        $bundle = trailingslashit($dir['basedir']) . 'gsc-ca-bundle.pem';
        $base = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
        if (is_readable($extra) && is_readable($base) && empty($dir['error'])) {
            if (!is_file($bundle) || filemtime($bundle) < filemtime($extra)) {
                file_put_contents($bundle, file_get_contents($base) . "\n" . file_get_contents($extra), LOCK_EX);
            }
            $res = wp_safe_remote_get($url, $args + ['sslcertificates' => $bundle]);
        }
    }
    return $res;
}

function gsc_imp_agent(): string {
    return 'GuiaSaoCarlosBot/1.0 (agenda local; +' . home_url('/') . ')';
}

/* ---------- Leitura das fontes ---------- */

/** @return array<int,array<string,mixed>> itens brutos: guid, title, link, text, date(int) */
function gsc_imp_parse_feed(string $body): array|WP_Error {
    if (stripos($body, '<!ENTITY') !== false) {
        return new WP_Error('xml', 'Feed recusado por conter entidades externas.');
    }
    $body = ltrim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $body), "\xEF\xBB\xBF \t\r\n");
    $xml = simplexml_load_string($body,'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    if (!$xml) {
        return new WP_Error('xml', 'O feed não é um XML válido.');
    }
    $items = [];
    $nodes = isset($xml->channel->item) ? $xml->channel->item : (isset($xml->entry) ? $xml->entry : []);
    foreach ($nodes as $node) {
        $link = (string) $node->link;
        if ($link === '' && isset($node->link['href'])) {
            $link = (string) $node->link['href'];
        }
        $content = $node->children('http://purl.org/rss/1.0/modules/content/');
        $raw = (string) ($content->encoded ?? '') ?: (string) ($node->description ?? '') ?: (string) ($node->summary ?? '') ?: (string) ($node->content ?? '');
        $date = strtotime((string) ($node->pubDate ?? $node->published ?? $node->updated ?? ''));
        $items[] = [
            'guid' => (string) ($node->guid ?? $node->id ?? '') ?: $link,
            'title' => (string) $node->title, 'link' => $link,
            'text' => gsc_imp_plain($raw), 'date' => $date ?: time(),
        ];
        if (count($items) >= 80) {
            break;
        }
    }
    return $items;
}

function gsc_imp_plain(string $html): string {
    $text = wp_strip_all_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</div>'], ' ', $html));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
}

function gsc_imp_ics_time(string $value, string $params): int {
    $value = trim($value);
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', "$m[1]-$m[2]-$m[3]", gsc_event_zone());
        return $date ? $date->getTimestamp() : 0;
    }
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z?)$/', $value, $m)) {
        return 0;
    }
    $zone = $m[7] === 'Z' ? new DateTimeZone('UTC') : gsc_event_zone();
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:" . ($m[6] ?: '00'), $zone);
    return $date ? $date->getTimestamp() : 0;
}

function gsc_imp_parse_ics(string $body): array {
    $body = preg_replace("/\r?\n[ \t]/", '', $body);
    $events = [];
    if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', (string) $body, $blocks)) {
        return [];
    }
    foreach (array_slice($blocks[1], 0, 150) as $block) {
        $f = [];
        foreach (preg_split('/\R/', $block) as $line) {
            if (preg_match('/^([A-Z\-]+)((?:;[^:]*)?):(.*)$/', $line, $m) && !isset($f[$m[1]])) {
                $f[$m[1]] = [$m[3], $m[2]];
            }
        }
        $unescape = static fn(string $v): string => str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], [' ', ' ', ',', ';', '\\'], $v);
        if (empty($f['SUMMARY']) || empty($f['DTSTART'])) {
            continue;
        }
        $events[] = [
            'guid' => $f['UID'][0] ?? '', 'title' => $unescape($f['SUMMARY'][0]), 'link' => $f['URL'][0] ?? '',
            'text' => gsc_imp_plain($unescape($f['DESCRIPTION'][0] ?? '')), 'place' => $unescape($f['LOCATION'][0] ?? ''),
            'start' => gsc_imp_ics_time($f['DTSTART'][0], $f['DTSTART'][1]),
            'end' => isset($f['DTEND']) ? gsc_imp_ics_time($f['DTEND'][0], $f['DTEND'][1]) : 0,
            'status' => strtoupper($f['STATUS'][0] ?? ''),
        ];
    }
    return $events;
}

/* ---------- Extração de data, hora e local do texto ---------- */

const GSC_IMP_MONTHS = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

/** @return array{start:int,end:int,place:string}|null */
function gsc_imp_extract(string $text, int $published): ?array {
    $zone = gsc_event_zone();
    $today = (new DateTimeImmutable('today', $zone))->getTimestamp();
    $found = [];
    $text = (string) preg_replace('/\(\d{1,2}\/\d{1,2}\/\d{4}\)\s*$/u', '', $text); // data de publicação do portal
    $local = '';
    if (preg_match('/\bLocal:\s*(.+?)(?=\s+(?:Endere[çc]o|Inscri[çc][õo]es|Valor|Entrada|Informa[çc][õo]es|Data|Hor[áa]rio|Realiza[çc][ãa]o):|$)/u', $text, $lm)) {
        $local = trim($lm[1], " .,-");
    }
    if (preg_match('/\bData:\s*/u', $text, $dm, PREG_OFFSET_CAPTURE)) { // bloco "SERVIÇO" das notícias da Prefeitura
        $text = mb_strcut($text, (int) $dm[0][1]);
    }
    $month_re = 'janeiro|fevereiro|mar[çc]o|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro';
    $patterns = [
        ['/\b(\d{1,2})\s*(?:º|°)?\s+de\s+(' . $month_re . ')(?:\s+de\s+(\d{4}))?/iu', 'name'],
        ['/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?(?![\d\/])/u', 'num'],
    ];
    foreach ($patterns as [$regex, $kind]) {
        if (!preg_match_all($regex, $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            continue;
        }
        foreach ($all as $m) {
            $offset = (int) $m[0][1];
            $before = gsc_imp_norm(mb_strcut($text, max(0, $offset - 32), min(32, $offset)));
            if (preg_match('/\b(ate|termina|encerra|prazo)\b/', $before)) {
                continue;
            }
            $day = (int) $m[1][0];
            $month = $kind === 'name' ? GSC_IMP_MONTHS[gsc_imp_norm($m[2][0])] ?? 0 : (int) $m[2][0];
            $year = isset($m[3][0]) && $m[3][0] !== '' ? (int) $m[3][0] : 0;
            if ($year && $year < 100) {
                $year += 2000;
            }
            if (!$year) {
                $year = (int) wp_date('Y', $published, $zone);
            }
            if (!$month || $month > 12 || !$day || !checkdate($month, $day, $year)) {
                continue;
            }
            $base = DateTimeImmutable::createFromFormat('!Y-n-j', "$year-$month-$day", $zone);
            if (!$base) {
                continue;
            }
            if (!isset($m[3][0]) && $base->getTimestamp() < $published - 30 * DAY_IN_SECONDS) {
                $base = $base->modify('+1 year');
            }
            $ts = $base->getTimestamp();
            if ($ts >= $today && $ts <= $today + 400 * DAY_IN_SECONDS) {
                $found[] = [$ts, $offset + strlen($m[0][0]), $base];
            }
        }
    }
    if (!$found) {
        return null;
    }
    usort($found, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
    [$ts, $after, $base] = $found[0];
    $window = mb_strcut($text, $after, 220);
    $start = $ts;
    $end = 0;
    $time_re = '(\d{1,2})\s*(?:h\s*(\d{2})?|:(\d{2}))\b';
    if (preg_match('/' . $time_re . '/iu', $window, $t, PREG_OFFSET_CAPTURE) && (int) $t[1][0] < 24) {
        $minute = (int) (($t[2][0] ?? '') !== '' ? $t[2][0] : ($t[3][0] ?? 0));
        if ($minute < 60) {
            $start = $base->setTime((int) $t[1][0], $minute)->getTimestamp();
            $rest = mb_strcut($window, (int) $t[0][1] + strlen($t[0][0]), 24);
            if (preg_match('/^\s*(?:às|as|a|até)\s+' . $time_re . '/iu', $rest, $e) && (int) $e[1] < 24) {
                $end_min = (int) (($e[2] ?? '') !== '' ? $e[2] : ($e[3] ?? 0));
                $candidate = $base->setTime((int) $e[1], min(59, $end_min))->getTimestamp();
                $end = $candidate > $start ? $candidate : 0;
            }
        }
    }
    $place = '';
    if (preg_match('/\b(?:no|na|nos|nas|em)\s+((?:[A-ZÀ-Ý][\p{L}\.\-]*)(?:\s+(?:d[aeo]s?|e)?\s*[A-ZÀ-Ý0-9][\p{L}\.\-]*){0,5})/u', $window, $p)) {
        $place = trim($p[1], " .,-");
    }
    return ['start' => $start, 'end' => $end, 'place' => mb_substr($local !== '' ? $local : $place, 0, 120), 'explicit' => $local !== ''];
}

function gsc_imp_is_event(string $text, array $settings): bool {
    $norm = gsc_imp_norm($text);
    foreach (gsc_imp_csv($settings['event_words']) as $word) {
        if (preg_match('/\b' . preg_quote(gsc_imp_norm($word), '/') . '/', $norm)) {
            return true;
        }
    }
    return false;
}

function gsc_imp_category(string $text, array $settings): string {
    $norm = gsc_imp_norm($text);
    $best = '';
    $best_score = 0;
    $names = array_unique(array_merge(GSC_IMP_PRIORITY, array_keys($settings['categories'])));
    foreach ($names as $name) {
        $score = 0;
        foreach (gsc_imp_csv((string) ($settings['categories'][$name] ?? '')) as $word) {
            $score += preg_match_all('/\b' . preg_quote(gsc_imp_norm($word), '/') . '/', $norm);
        }
        if ($score > $best_score) {
            $best = $name;
            $best_score = $score;
        }
    }
    return $best ?: 'Outros';
}

function gsc_imp_term_id(string $name): int {
    $term = term_exists($name, GSC_EVENT_CATEGORY);
    if (!$term) {
        $term = wp_insert_term($name, GSC_EVENT_CATEGORY);
    }
    return is_wp_error($term) ? 0 : (int) (is_array($term) ? $term['term_id'] : $term);
}

/* ---------- Importação ---------- */

function gsc_imp_normalize(array $raw, array $source, array $settings): array {
    $title = mb_substr(sanitize_text_field(html_entity_decode($raw['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 160);
    $link = gsc_safe_web_url((string) $raw['link']);
    $guid = sanitize_text_field((string) $raw['guid']);
    if ($title === '' || !$link || $guid === '' || strlen($guid) > 300) {
        return [];
    }
    $text = $title . '. ' . $raw['text'];
    if (isset($raw['start'])) { // iCal: data estruturada
        $info = ['start' => (int) $raw['start'], 'end' => (int) $raw['end'], 'place' => sanitize_text_field((string) $raw['place'])];
    } else {
        if (!gsc_imp_is_event($text, $settings)) {
            return [];
        }
        $info = gsc_imp_extract($text, (int) $raw['date']);
    }
    if (!$info || !$info['start']) {
        return [];
    }
    $notes = [];
    if (!isset($raw['start']) && wp_date('H:i', $info['start'], gsc_event_zone()) === '00:00') {
        $notes[] = 'Horário não informado; confira na fonte.';
    }
    $event = [
        'start' => $info['start'], 'end' => $info['end'] ?: 0,
        'place' => !empty($source['place']) && empty($info['explicit']) ? $source['place']
            : ($info['place'] !== '' ? $info['place'] : 'São Carlos (confira o local na fonte)'),
        'organizer' => $source['organizer'] !== '' ? $source['organizer'] : $source['label'],
        'source' => $link, 'link' => $link,
        'state' => ($raw['status'] ?? '') === 'CANCELLED' ? 'canceled' : 'scheduled',
        'weekend' => false, 'note' => implode(' ', $notes),
    ];
    $excerpt = mb_substr($raw['text'], 0, 320);
    if (mb_strlen($raw['text']) > 320) {
        $excerpt = preg_replace('/\s+\S*$/u', '', $excerpt) . '…';
    }
    return [$guid, $title, $event, $excerpt];
}

function gsc_imp_fetch(array $source): array|WP_Error {
    if (!gsc_imp_robots_allows($source['url'])) {
        return new WP_Error('robots', 'O robots.txt do site não permite a consulta.');
    }
    $res = gsc_imp_get($source['url'], [
        'timeout' => 12, 'redirection' => 3, 'limit_response_size' => 2 * MB_IN_BYTES, 'user-agent' => gsc_imp_agent(),
        'headers' => ['Accept' => $source['type'] === 'ics' ? 'text/calendar' : 'application/rss+xml, application/atom+xml, application/xml'],
    ]);
    if (is_wp_error($res)) {
        return new WP_Error('http', 'Falha de conexão com a fonte.');
    }
    if (wp_remote_retrieve_response_code($res) !== 200) {
        return new WP_Error('http', 'A fonte respondeu com erro ' . (int) wp_remote_retrieve_response_code($res) . '.');
    }
    $body = (string) wp_remote_retrieve_body($res);
    return $source['type'] === 'ics' ? gsc_imp_parse_ics($body) : gsc_imp_parse_feed($body);
}

/** Texto da página de um item (mesmo domínio do feed já validado), após o último título repetido. */
function gsc_imp_page_text(string $url, string $title): string {
    $url = gsc_safe_web_url($url);
    if (!$url || !gsc_imp_robots_allows($url)) {
        return '';
    }
    $res = gsc_imp_get($url, ['timeout' => 12, 'redirection' => 2, 'limit_response_size' => 2 * MB_IN_BYTES, 'user-agent' => gsc_imp_agent()]);
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) {
        return '';
    }
    $html = (string) preg_replace('#<(script|style|nav|header|footer)\b[^>]*>.*?</\1>#is', ' ', (string) wp_remote_retrieve_body($res));
    $text = gsc_imp_plain($html);
    $pos = mb_strrpos($text, trim($title));
    if ($pos !== false) {
        $text = mb_substr($text, $pos + mb_strlen(trim($title)));
    }
    return mb_substr(trim($text), 0, 2500);
}

function gsc_imp_identity_post(string $identity): int {
    $ids = get_posts([
        'post_type' => GSC_EVENT, 'post_status' => ['publish', 'pending', 'draft', 'future', 'private', 'trash'],
        'fields' => 'ids', 'numberposts' => 1, 'meta_key' => '_gsc_feed_identity', 'meta_value' => $identity,
    ]);
    return $ids ? (int) $ids[0] : 0;
}

/** @return array{new:int,changed:int,skipped:int,error:string} */
function gsc_imp_run_source(array $source, array $settings): array {
    $result = ['new' => 0, 'changed' => 0, 'skipped' => 0, 'error' => ''];
    $items = gsc_imp_fetch($source);
    if (is_wp_error($items)) {
        $result['error'] = $items->get_error_message();
        return $result;
    }
    $ignored = (array) get_option(GSC_IMP_IGNORED, []);
    $deadline = microtime(true) + 20;
    foreach ($items as $raw) {
        if (microtime(true) > $deadline) {
            $result['error'] = 'Tempo limite da rodada; o restante entra na próxima.';
            break;
        }
        if (!empty($source['fetch_page'])) { // data só na página do item: lê apenas itens ainda não importados
            $known = hash('sha256', 'import|' . $source['id'] . '|' . sanitize_text_field((string) $raw['guid']));
            if (in_array($known, $ignored, true) || gsc_imp_identity_post($known)) {
                $result['skipped']++;
                continue;
            }
            $same_host = wp_parse_url((string) $raw['link'], PHP_URL_HOST) === wp_parse_url($source['url'], PHP_URL_HOST);
            $page = $same_host ? gsc_imp_page_text((string) $raw['link'], (string) $raw['title']) : '';
            if ($page === '') {
                $result['skipped']++;
                continue;
            }
            $raw['text'] = $page;
        }
        $normalized = gsc_imp_normalize($raw, $source, $settings);
        if (!$normalized) {
            $result['skipped']++;
            continue;
        }
        [$guid, $title, $event, $excerpt] = $normalized;
        $identity = hash('sha256', 'import|' . $source['id'] . '|' . $guid);
        if (in_array($identity, $ignored, true)) {
            $result['skipped']++;
            continue;
        }
        $digest = hash('sha256', wp_json_encode([$title, $event]));
        $existing = gsc_imp_identity_post($identity);
        if ($existing) {
            if (get_post_status($existing) !== 'trash' && get_post_meta($existing, '_gsc_feed_digest', true) !== $digest) {
                update_post_meta($existing, '_gsc_feed_candidate', ['title' => $title, 'event' => $event, 'found' => time()]);
                update_post_meta($existing, '_gsc_feed_digest', $digest);
                $result['changed']++;
            }
            continue;
        }
        if (($event['end'] ?: $event['start']) < time() || $event['state'] === 'canceled') {
            $result['skipped']++;
            continue;
        }
        $category = gsc_imp_category($title . ' ' . $raw['text'], $settings);
        $credit = 'Fonte original: ' . $source['label'];
        $content = '<p>' . esc_html($excerpt) . '</p><p>' . esc_html($credit) . ' – <a href="' . esc_url($event['link']) . '" rel="noopener nofollow">ver publicação completa</a>.</p>';
        $id = wp_insert_post(wp_slash([
            'post_type' => GSC_EVENT, 'post_status' => 'pending', 'post_title' => $title,
            'post_content' => wp_kses_post($content),
            'meta_input' => [
                '_gsc_feed_identity' => $identity, '_gsc_feed_digest' => $digest, '_gsc_import_source' => $source['id'],
                '_gsc_evt_priority' => in_array($category, GSC_IMP_PRIORITY, true) ? 1 : 0,
            ],
        ]), true);
        if (is_wp_error($id) || !$id) {
            $result['error'] = 'Um evento não pôde ser salvo.';
            continue;
        }
        gsc_save_event_meta($id, $event);
        $term = gsc_imp_term_id($category);
        if ($term) {
            wp_set_object_terms($id, [$term], GSC_EVENT_CATEGORY);
        }
        if (!empty($source['trusted'])) {
            wp_update_post(['ID' => $id, 'post_status' => 'publish']);
        }
        $result['new']++;
    }
    return $result;
}

function gsc_imp_run(bool $manual): array {
    if (!add_option('gsc_import_lock', time(), '', false)) {
        if ((int) get_option('gsc_import_lock') > time() - 5 * MINUTE_IN_SECONDS) {
            return [];
        }
        update_option('gsc_import_lock', time(), false);
    }
    $log = (array) get_option(GSC_IMP_LOG, []);
    $settings = gsc_imp_settings();
    $summary = [];
    try {
        foreach ($settings['sources'] as $source) {
            if (empty($source['enabled']) || empty($source['url']) || empty($source['id'])) {
                continue;
            }
            $last = (int) ($log[$source['id']]['at'] ?? 0);
            if ($last > time() - ($manual ? 2 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS)) {
                continue;
            }
            $summary[$source['id']] = gsc_imp_run_source($source, $settings);
            $log[$source['id']] = $summary[$source['id']] + ['at' => time()];
        }
        update_option(GSC_IMP_LOG, $log, false);
    } finally {
        delete_option('gsc_import_lock');
    }
    return $summary;
}

/** Evento apagado de vez pelo moderador não volta nas próximas rodadas. */
add_action('before_delete_post', static function (int $id, WP_Post $post): void {
    if ($post->post_type !== GSC_EVENT) {
        return;
    }
    $identity = (string) get_post_meta($id, '_gsc_feed_identity', true);
    if ($identity !== '' && get_post_meta($id, '_gsc_import_source', true)) {
        $ignored = (array) get_option(GSC_IMP_IGNORED, []);
        $ignored[] = $identity;
        update_option(GSC_IMP_IGNORED, array_slice(array_values(array_unique($ignored)), -3000), false);
    }
}, 10, 2);

/* ---------- Tela de administração ---------- */

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_EVENT, 'Importador de eventos', 'Importador de eventos', 'manage_options', 'gsc-event-importer', 'gsc_imp_page');
});

function gsc_imp_page(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $settings = gsc_imp_settings();
    $log = (array) get_option(GSC_IMP_LOG, []);
    $notice = get_transient('gsc_imp_notice_' . get_current_user_id());
    if ($notice) {
        delete_transient('gsc_imp_notice_' . get_current_user_id());
    }
    $rows = $settings['sources'];
    $rows[] = ['id' => '', 'label' => '', 'url' => '', 'type' => 'rss', 'organizer' => '', 'place' => '', 'fetch_page' => 0, 'enabled' => 1, 'trusted' => 0];
    ?>
    <div class="wrap"><h1>Importador de eventos</h1>
    <?php if ($notice) : ?><div class="notice notice-info" role="status"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
    <p>Consulta as fontes a cada 12 horas e também sob demanda. Novos eventos entram como <strong>pendentes</strong>, com crédito e link para a fonte original. Fontes marcadas como confiáveis publicam automaticamente.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php gsc_action_form('gsc_import_run'); ?><button class="button button-primary">Importar agora</button>
    </form>
    <?php gsc_sympla_import_form(); ?>
    <h2>Fontes</h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php gsc_action_form('gsc_import_save'); ?>
        <table class="widefat striped"><thead><tr>
            <th scope="col">Ativa</th><th scope="col">Nome</th><th scope="col">Endereço HTTPS</th><th scope="col">Tipo</th><th scope="col">Organizador</th><th scope="col">Local padrão</th><th scope="col">Ler página do item</th><th scope="col">Publicar sozinha</th><th scope="col">Última consulta</th>
        </tr></thead><tbody>
        <?php foreach ($rows as $i => $row) : $entry = $log[$row['id']] ?? []; ?>
            <tr>
                <td><input type="checkbox" name="src[<?php echo (int) $i; ?>][enabled]" value="1" <?php checked(!empty($row['enabled'])); ?> aria-label="Fonte ativa"></td>
                <td><input type="text" name="src[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr($row['label']); ?>" aria-label="Nome da fonte"></td>
                <td><input type="url" class="regular-text" name="src[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr($row['url']); ?>" aria-label="Endereço do feed"></td>
                <td><select name="src[<?php echo (int) $i; ?>][type]" aria-label="Tipo de feed"><option value="rss" <?php selected($row['type'], 'rss'); ?>>RSS/Atom</option><option value="ics" <?php selected($row['type'], 'ics'); ?>>iCal (.ics)</option></select></td>
                <td><input type="text" name="src[<?php echo (int) $i; ?>][organizer]" value="<?php echo esc_attr($row['organizer']); ?>" aria-label="Organizador"></td>
                <td><input type="text" name="src[<?php echo (int) $i; ?>][place]" value="<?php echo esc_attr($row['place'] ?? ''); ?>" aria-label="Local padrão"></td>
                <td><input type="checkbox" name="src[<?php echo (int) $i; ?>][fetch_page]" value="1" <?php checked(!empty($row['fetch_page'])); ?> aria-label="Ler a página de cada item"></td>
                <td><input type="checkbox" name="src[<?php echo (int) $i; ?>][trusted]" value="1" <?php checked(!empty($row['trusted'])); ?> aria-label="Publicar automaticamente"></td>
                <td><?php echo $entry ? esc_html(wp_date('d/m/Y H:i', (int) $entry['at'], gsc_event_zone()) . ' · novos ' . (int) $entry['new'] . ' · alterados ' . (int) $entry['changed'] . ($entry['error'] ? ' · ' . $entry['error'] : '')) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
        <p class="description">A última linha em branco cadastra uma nova fonte. Para remover, apague o endereço. A fonte da Prefeitura troca de endereço a cada ano (noticias-2027…).</p>
        <h2>Classificação por palavras-chave</h2>
        <?php foreach ($settings['categories'] as $name => $words) : ?>
            <p><label><strong><?php echo esc_html($name); ?></strong><br>
            <textarea class="large-text" rows="2" name="cat[<?php echo esc_attr($name); ?>]"><?php echo esc_textarea($words); ?></textarea></label></p>
        <?php endforeach; ?>
        <p><label><strong>Palavras que indicam um evento (obrigatório ao menos uma)</strong><br>
        <textarea class="large-text" rows="3" name="event_words"><?php echo esc_textarea($settings['event_words']); ?></textarea></label></p>
        <p class="description">Separe por vírgula. Eventos sem categoria reconhecida ficam em “Outros”. Cultura, saúde e educação aparecem primeiro na fila abaixo.</p>
        <button class="button button-primary">Salvar configurações</button>
    </form>
    <?php
    $pending = get_posts(['post_type' => GSC_EVENT, 'post_status' => 'pending', 'meta_key' => '_gsc_import_source', 'numberposts' => 60]);
    usort($pending, static fn(WP_Post $a, WP_Post $b): int => (int) get_post_meta($b->ID, '_gsc_evt_priority', true) <=> (int) get_post_meta($a->ID, '_gsc_evt_priority', true));
    ?>
    <h2>Fila de moderação (importados)</h2>
    <?php if (!$pending) : ?><p>Nenhum evento importado aguardando revisão.</p><?php else : ?><ul>
        <?php foreach ($pending as $item) : $fields = gsc_event_fields($item->ID); $terms = wp_get_object_terms($item->ID, GSC_EVENT_CATEGORY, ['fields' => 'names']); ?>
            <li><a href="<?php echo esc_url(get_edit_post_link($item->ID, 'raw')); ?>"><?php echo esc_html($item->post_title); ?></a>
            — <?php echo esc_html(gsc_event_date($fields) . ' · ' . (is_wp_error($terms) ? '' : implode(', ', $terms))); ?></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    </div>
    <?php
}

function gsc_imp_notice(string $message): never {
    set_transient('gsc_imp_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS);
    gsc_redirect(admin_url('edit.php?post_type=' . GSC_EVENT . '&page=gsc-event-importer'));
}

add_action('admin_post_gsc_import_run', static function (): void {
    check_admin_referer('gsc_import_run');
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $summary = gsc_imp_run(true);
    if (!$summary) {
        gsc_imp_notice('Nenhuma fonte consultada: já houve consulta há poucos minutos ou há outra em andamento.');
    }
    $new = array_sum(array_column($summary, 'new'));
    $changed = array_sum(array_column($summary, 'changed'));
    $errors = array_filter(array_column($summary, 'error'));
    gsc_imp_notice(sprintf('Eventos novos: %d. Atualizações para conferir: %d.', $new, $changed) . ($errors ? ' Aviso: ' . implode(' ', $errors) : ''));
});

add_action('admin_post_gsc_import_save', static function (): void {
    check_admin_referer('gsc_import_save');
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $sources = [];
    $used = [];
    $input = isset($_POST['src']) && is_array($_POST['src']) ? wp_unslash($_POST['src']) : [];
    foreach (array_slice($input, 0, 20) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $url = gsc_safe_web_url((string) ($row['url'] ?? ''));
        if (!$url || wp_parse_url($url, PHP_URL_SCHEME) !== 'https') {
            continue;
        }
        $label = mb_substr(sanitize_text_field((string) ($row['label'] ?? '')), 0, 80) ?: (string) wp_parse_url($url, PHP_URL_HOST);
        $id = substr(md5($url), 0, 10);
        if (isset($used[$id])) {
            continue;
        }
        $used[$id] = true;
        $sources[] = [
            'id' => $id, 'label' => $label, 'url' => $url,
            'type' => ($row['type'] ?? '') === 'ics' ? 'ics' : 'rss',
            'organizer' => mb_substr(sanitize_text_field((string) ($row['organizer'] ?? '')), 0, 80),
            'place' => mb_substr(sanitize_text_field((string) ($row['place'] ?? '')), 0, 120),
            'fetch_page' => empty($row['fetch_page']) ? 0 : 1,
            'enabled' => empty($row['enabled']) ? 0 : 1, 'trusted' => empty($row['trusted']) ? 0 : 1,
        ];
    }
    $categories = [];
    $cat_input = isset($_POST['cat']) && is_array($_POST['cat']) ? wp_unslash($_POST['cat']) : [];
    foreach ($cat_input as $name => $words) {
        if (is_string($words) && is_string($name) && mb_strlen($name) <= 60) {
            $categories[sanitize_text_field($name)] = mb_substr(sanitize_textarea_field($words), 0, 1500);
        }
    }
    update_option(GSC_IMP_OPTION, [
        'sources' => $sources, 'categories' => $categories ?: gsc_imp_defaults()['categories'],
        'event_words' => mb_substr(sanitize_textarea_field((string) wp_unslash($_POST['event_words'] ?? '')), 0, 2000),
    ], false);
    gsc_imp_notice('Configurações salvas.');
});
