<?php

defined('ABSPATH') || exit;

function gsc_cep_digits(string $value): string {
    $value = trim($value);
    return preg_match('/^\d{5}-?\d{3}$/D', $value) ? str_replace('-', '', $value) : '';
}

function gsc_cep_lookup(string $cep): array|WP_Error {
    if (!gsc_cep_digits($cep)) {
        return new WP_Error('gsc_cep_format', 'Informe os oito dígitos do CEP.', ['status' => 400]);
    }
    $cep = gsc_cep_digits($cep);
    $key = 'gsc_cep_' . $cep;
    $cached = get_transient($key);
    if ($cached !== false) {
        return $cached;
    }

    $response = wp_safe_remote_get("https://viacep.com.br/ws/{$cep}/json/", [
        'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 4096,
    ]);
    $result = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($result)) {
        return new WP_Error('gsc_cep_offline', 'A consulta de CEP está indisponível. Preencha o endereço manualmente.', ['status' => 503]);
    }
    if (!empty($result['erro'])) {
        $error = new WP_Error('gsc_cep_unknown', 'CEP não encontrado. Confira os dígitos ou preencha o endereço manualmente.', ['status' => 404]);
        set_transient($key, $error, HOUR_IN_SECONDS);
        return $error;
    }
    $city = sanitize_text_field($result['localidade'] ?? '');
    $state = sanitize_text_field($result['uf'] ?? '');
    $ibge = (string) ($result['ibge'] ?? '');
    if ($state !== 'SP' || ($ibge !== '' ? $ibge !== '3548906' : sanitize_title($city) !== 'sao-carlos')) {
        $error = new WP_Error('gsc_cep_outside', 'Esse CEP não pertence ao município de São Carlos, SP.', ['status' => 422]);
        set_transient($key, $error, DAY_IN_SECONDS);
        return $error;
    }
    $address = [
        'street' => sanitize_text_field($result['logradouro'] ?? ''),
        'district' => sanitize_text_field($result['bairro'] ?? ''),
        'city' => 'São Carlos', 'state' => 'SP',
    ];
    set_transient($key, $address, 7 * DAY_IN_SECONDS);
    return $address;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('gsc/v1', '/cep', [
        'methods' => 'GET',
        'permission_callback' => static fn (): bool => current_user_can('gsc_submit_business'),
        'args' => ['cep' => ['type' => 'string', 'required' => true]],
        'callback' => static function (WP_REST_Request $request): WP_REST_Response|WP_Error {
            if (!gsc_limit_requests('cep_lookup', 20, 5)) {
                return new WP_Error('gsc_cep_limit', 'Muitas consultas. Você pode preencher o endereço manualmente.', ['status' => 429]);
            }
            $result = gsc_cep_lookup($request->get_param('cep'));
            return is_wp_error($result) ? $result : rest_ensure_response($result);
        },
    ]);
});

function gsc_district_catalog(): array {
    static $catalog;
    if ($catalog === null) {
        $catalog = [];
        foreach (require dirname(__DIR__) . '/data/districts.php' as $name) {
            $catalog[gsc_district_slug($name)] = $name;
        }
    }
    return $catalog;
}

function gsc_district_slug(string $name): string {
    $slug = sanitize_title($name);
    return $slug === 'parque-santa-felicia' ? 'santa-felicia' : $slug;
}

function gsc_district_options(): array {
    $options = gsc_district_catalog();
    foreach (gsc_terms(GSC_DISTRICT) as $term) {
        $options[$term->slug] = $term->name;
    }
    ksort($options);
    return $options;
}

function gsc_district_input(array $input, array $previous): string {
    if (array_key_exists('district_name', $input)) {
        return mb_substr(trim(sanitize_text_field(gsc_input($input, 'district_name'))), 0, 111);
    }
    if (array_key_exists('district', $input)) {
        $term = get_term(absint(gsc_input($input, 'district')), GSC_DISTRICT);
        return $term instanceof WP_Term ? $term->name : '';
    }
    return $previous['district_input'];
}

function gsc_assign_district(int $id, array $profile, bool $can_add = false): void {
    $name = $profile['district_input'];
    $slug = gsc_district_slug($name);
    $term = $slug !== '' ? get_term_by('slug', $slug, GSC_DISTRICT) : false;
    if (!$term && $slug !== '') {
        $catalog = gsc_district_catalog();
        $cep = $profile['address_parts']['cep'] ?? '';
        $postal = $cep ? get_transient('gsc_cep_' . $cep) : false;
        $postal_name = is_array($postal) ? $postal['district'] : '';
        $matches_postal = $postal_name !== '' && gsc_district_slug($postal_name) === $slug;
        if ($can_add || isset($catalog[$slug]) || $matches_postal) {
            $result = wp_insert_term($catalog[$slug] ?? ($matches_postal ? $postal_name : $name), GSC_DISTRICT, ['slug' => $slug]);
            if (is_wp_error($result)) {
                $term = get_term_by('slug', $slug, GSC_DISTRICT);
            } else {
                $term = get_term((int) $result['term_id'], GSC_DISTRICT);
            }
        }
    }
    wp_set_object_terms($id, $term instanceof WP_Term ? [(int) $term->term_id] : [], GSC_DISTRICT);
}

function gsc_address_details(array $input, array $previous): array|WP_Error {
    $requested_mode = gsc_input($input, 'address_mode');
    $district = gsc_district_input($input, $previous);
    if (mb_strlen($district) > 110) {
        return new WP_Error('dados');
    }
    $address = '';
    $parts = [];
    if (in_array($requested_mode, ['address', 'auto'], true)) {
        $raw_cep = trim(gsc_input($input, 'address_cep'));
        $parts = [
            'cep' => gsc_cep_digits($raw_cep),
            'street' => trim(sanitize_text_field(gsc_input($input, 'address_street'))),
            'number' => trim(sanitize_text_field(gsc_input($input, 'address_number'))),
            'complement' => trim(sanitize_text_field(gsc_input($input, 'address_complement'))),
        ];
        if ($raw_cep === '' && implode('', $parts) === '') {
            if ($requested_mode === 'address') {
                $address = array_key_exists('address', $input) ? trim(sanitize_text_field(gsc_input($input, 'address'))) : $previous['address'];
                $parts = $address === $previous['address'] ? $previous['address_parts'] : [];
            } else {
                $address = !$previous['address_parts'] && empty($input['remove_legacy_address']) ? $previous['address'] : '';
                $parts = [];
            }
        } else {
            if (($raw_cep !== '' && $parts['cep'] === '') || $parts['street'] === '' || $parts['number'] === ''
                || mb_strlen($parts['street']) > 140 || mb_strlen($parts['number']) > 20 || mb_strlen($parts['complement']) > 80) {
                return new WP_Error('endereco');
            }
            $postal = $parts['cep'] ? get_transient('gsc_cep_' . $parts['cep']) : false;
            if ($postal === false && $parts['cep'] && gsc_limit_requests('cep_on_save', 10, 5)) {
                $postal = gsc_cep_lookup($parts['cep']);
            }
            if (is_wp_error($postal) && $postal->get_error_code() === 'gsc_cep_outside') {
                return new WP_Error('cep-fora');
            }
            $address = gsc_format_address($parts, $district);
        }
        if (($requested_mode === 'address' && $address === '') || mb_strlen($address) > 400) {
            return new WP_Error('endereco');
        }
    }
    return [
        'address_mode' => $address !== '' ? 'address' : 'area', 'address' => $address, 'address_parts' => $parts, 'district_input' => $district,
        'address_public' => $address !== '' && !empty($input['address_public']),
        'map_public' => $address !== '' && !empty($input['address_public']) && !empty($input['map_public']),
    ];
}

function gsc_format_address(array $parts, string $district, bool $geocode = false): string {
    if (!$parts) {
        return '';
    }
    $cep = $parts['cep'] ? substr($parts['cep'], 0, 5) . '-' . substr($parts['cep'], 5) : '';
    return implode(', ', array_filter([
        $parts['street'], $parts['number'], $geocode ? '' : $parts['complement'],
        $district, $cep, 'São Carlos', 'SP',
    ], static fn (string $value): bool => $value !== ''));
}

function gsc_location_form(int $id): void {
    $profile = function_exists('gsc_profile_with_old') ? gsc_profile_with_old($id) : gsc_profile($id);
    $parts = $profile['address_parts'];
    $district = $profile['district_input'];
    if ($district === '' && $id) {
        $terms = wp_get_object_terms($id, GSC_DISTRICT, ['fields' => 'names']);
        $district = is_array($terms) ? ($terms[0] ?? '') : '';
    }
    $list_id = 'gsc-bairros-' . $id;
    $status_id = 'gsc-cep-status-' . $id;
    ?>
    <fieldset class="gsc-fields" data-gsc-address data-cep-url="<?php echo esc_url(rest_url('gsc/v1/cep')); ?>"
        data-cep-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
        <legend>Localização</legend>
        <input type="hidden" name="address_mode" value="auto">
        <p class="gsc-help">Informe o CEP para buscar a rua e o bairro. Se você atende on-line ou no endereço do cliente, pode deixar o endereço em branco.</p>
        <div class="gsc-form-grid gsc-cep-grid">
            <label>CEP (opcional) <input name="address_cep" inputmode="numeric" autocomplete="postal-code" maxlength="9" placeholder="00000-000"
                aria-describedby="<?php echo esc_attr($status_id); ?>" value="<?php echo esc_attr($parts['cep'] ?? ''); ?>"></label>
            <div class="gsc-cep-action"><button class="gsc-button gsc-button--outline" type="button" data-gsc-cep-retry hidden>Buscar CEP</button></div>
        </div>
        <p class="gsc-help" data-gsc-cep-status id="<?php echo esc_attr($status_id); ?>" role="status" aria-live="polite"></p>
        <?php if (!$parts && $profile['address']) : ?>
            <p class="gsc-help">Endereço salvo: <?php echo esc_html($profile['address']); ?>. Preencha os campos abaixo para atualizar.</p>
            <label class="gsc-check"><input type="checkbox" name="remove_legacy_address" value="1"> Remover o endereço salvo</label>
        <?php endif; ?>
        <label>Rua ou avenida <input name="address_street" autocomplete="address-line1" maxlength="140" value="<?php echo esc_attr($parts['street'] ?? ''); ?>"></label>
        <div class="gsc-form-grid">
            <label>Número <input name="address_number" maxlength="20" placeholder="Ex.: 123 ou s/n" value="<?php echo esc_attr($parts['number'] ?? ''); ?>"></label>
            <label>Complemento (opcional) <input name="address_complement" autocomplete="address-line2" maxlength="80" value="<?php echo esc_attr($parts['complement'] ?? ''); ?>"></label>
        </div>
        <label>Bairro <input name="district_name" list="<?php echo esc_attr($list_id); ?>" maxlength="110" value="<?php echo esc_attr($district); ?>"></label>
        <datalist id="<?php echo esc_attr($list_id); ?>">
            <?php foreach (gsc_district_options() as $name) : ?><option value="<?php echo esc_attr($name); ?>"></option><?php endforeach; ?>
        </datalist>
        <div class="gsc-form-grid">
            <label>Cidade <input name="address_city" readonly value="São Carlos"></label>
            <label>UF <input name="address_state" readonly value="SP"></label>
        </div>
        <label class="gsc-check"><input type="checkbox" name="address_public" <?php checked($profile['address_public']); ?>> Exibir endereço no perfil</label>
        <label class="gsc-check"><input type="checkbox" name="map_public" <?php checked($profile['map_public']); ?>> Autorizar o ponto exato no mapa público</label>
        <label>Região onde você atende (opcional) <input name="area" placeholder="Ex.: São Carlos e região" maxlength="120" value="<?php echo esc_attr($profile['area']); ?>">
            <small class="gsc-help">A região informada aparece no perfil do negócio.</small>
        </label>
    </fieldset>
    <?php
}

function gsc_enqueue_address(): void {
    wp_enqueue_script('gsc-address', plugins_url('assets/address.js', GSC_PLUGIN), [], GSC_VERSION, true);
}

add_action('wp_enqueue_scripts', static function (): void {
    if (is_page('painel') && current_user_can('gsc_submit_business')) {
        gsc_enqueue_address();
        wp_enqueue_script('gsc-preview', plugins_url('assets/preview.js', GSC_PLUGIN), [], GSC_VERSION . '.1', true);
    }
});
add_action('admin_enqueue_scripts', static function (string $hook): void {
    if (in_array($hook, ['post.php', 'post-new.php'], true) && get_current_screen()?->post_type === GSC_BUSINESS
        && current_user_can('moderate_gsc_directory')) {
        gsc_enqueue_address();
    }
});
