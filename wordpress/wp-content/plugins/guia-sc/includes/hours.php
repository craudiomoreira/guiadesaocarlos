<?php

defined('ABSPATH') || exit;

const GSC_WEEKLY_HOURS_MAX = 1200;

function gsc_weekdays(): array {
    return [
        'mon' => 'Segunda-feira', 'tue' => 'Terça-feira', 'wed' => 'Quarta-feira',
        'thu' => 'Quinta-feira', 'fri' => 'Sexta-feira', 'sat' => 'Sábado', 'sun' => 'Domingo',
    ];
}

function gsc_clean_weekly_hours(mixed $raw): array {
    if (!is_array($raw)) {
        return [];
    }
    $result = [];
    foreach (gsc_weekdays() as $day => $label) {
        $value = $raw[$day] ?? '';
        if (is_string($value) && ($hours = sanitize_text_field($value)) !== '') {
            $result[$day] = mb_substr($hours, 0, GSC_WEEKLY_HOURS_MAX);
        }
    }
    return $result;
}

function gsc_weekly_hours(int $id): array {
    return $id ? gsc_clean_weekly_hours(get_post_meta($id, '_gsc_weekly_hours', true)) : [];
}

function gsc_save_weekly_hours_from_form(int $id, array $input): void {
    if (isset($input['gsc_weekly_hours']) && is_array($input['gsc_weekly_hours'])) {
        update_post_meta($id, '_gsc_weekly_hours', wp_slash(gsc_clean_weekly_hours(wp_unslash($input['gsc_weekly_hours']))));
    }
}

function gsc_hours_lines(string $hours): array {
    return preg_split('/\s+·\s+/u', $hours) ?: [$hours];
}

function gsc_hours_form(array $week): void {
    $days = gsc_weekdays();
    wp_enqueue_script('gsc-hours', plugins_url('assets/hours.js', GSC_PLUGIN), [], GSC_VERSION, true);
    ?>
    <div data-gsc-hours>
        <p class="gsc-help" data-hours-fallback>Informe os horários de cada dia ou escreva “Fechado”.</p>
        <p class="gsc-help" data-hours-help hidden>Escolha a situação de cada dia. Se houver uma pausa, adicione outro turno.</p>
        <div class="gsc-form-grid">
            <?php foreach ($days as $day => $label) : ?>
                <fieldset class="gsc-fields" data-hours-day="<?php echo esc_attr($day); ?>">
                    <legend><?php echo esc_html($label); ?></legend>
                    <label data-hours-fallback>Horário
                        <input name="gsc_weekly_hours[<?php echo esc_attr($day); ?>]" maxlength="<?php echo esc_attr((string) GSC_WEEKLY_HOURS_MAX); ?>"
                            value="<?php echo esc_attr($week[$day] ?? ''); ?>" placeholder="Ex.: 9h às 18h">
                    </label>
                    <div data-hours-editor hidden>
                        <label>Situação de <?php echo esc_html($label); ?>
                            <select data-hours-status>
                                <option value="">Não informado</option>
                                <option value="open">Aberto</option>
                                <option value="closed">Fechado</option>
                            </select>
                        </label>
                        <div data-hours-open hidden>
                            <div data-hours-turns></div>
                            <button type="button" class="button gsc-text-link" data-hours-add>Adicionar turno</button>
                        </div>
                    </div>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <details data-hours-copy hidden>
            <summary>Copiar horários para outros dias</summary>
            <label>Copiar de
                <select data-hours-source>
                    <?php foreach ($days as $day => $label) : ?>
                        <option value="<?php echo esc_attr($day); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <fieldset>
                <legend>Copiar para</legend>
                <?php foreach ($days as $day => $label) : ?>
                    <label class="gsc-check"><input type="checkbox" value="<?php echo esc_attr($day); ?>" data-hours-destination> <?php echo esc_html($label); ?></label>
                <?php endforeach; ?>
            </fieldset>
            <p class="gsc-help">A cópia substitui os horários dos dias selecionados. As mudanças são gravadas quando você salva o perfil.</p>
            <button type="button" class="button gsc-text-link" data-hours-apply>Aplicar cópia</button>
            <p class="gsc-help" role="status" data-hours-message></p>
        </details>
        <template data-hours-template>
            <div class="gsc-actions" data-hours-turn>
                <label><span>Turno</span><input type="text" placeholder="Ex.: Almoço 11h30 às 14h30"></label>
                <button type="button" class="button gsc-text-link" data-hours-remove>Remover</button>
            </div>
        </template>
    </div>
    <?php
}

add_action('rest_api_init', static function (): void {
    register_rest_field(GSC_BUSINESS, 'gsc_weekly_hours', [
        'schema' => [
            'description' => 'Horários por dia da semana no perfil do negócio.',
            'type' => 'object', 'context' => ['edit'], 'additionalProperties' => false,
            'properties' => array_fill_keys(array_keys(gsc_weekdays()), ['type' => 'string', 'maxLength' => GSC_WEEKLY_HOURS_MAX]),
        ],
        'get_callback' => static fn (array $object): object =>
            (object) gsc_weekly_hours((int) $object['id']),
        'update_callback' => static function ($value, WP_Post $post): bool|WP_Error {
            if (!current_user_can('moderate_gsc_directory') || !current_user_can('edit_post', $post->ID)) {
                return new WP_Error('gsc_hours_forbidden', 'Esta edição exige acesso de moderador.', ['status' => 403]);
            }
            update_post_meta($post->ID, '_gsc_weekly_hours', wp_slash(gsc_clean_weekly_hours($value)));
            return true;
        },
    ]);
});
