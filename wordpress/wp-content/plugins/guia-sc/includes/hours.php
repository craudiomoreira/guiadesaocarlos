<?php

defined('ABSPATH') || exit;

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
            $result[$day] = mb_substr($hours, 0, 120);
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

add_action('rest_api_init', static function (): void {
    register_rest_field(GSC_BUSINESS, 'gsc_weekly_hours', [
        'schema' => [
            'description' => 'Horários por dia da semana no perfil do negócio.',
            'type' => 'object', 'context' => ['edit'], 'additionalProperties' => false,
            'properties' => array_fill_keys(array_keys(gsc_weekdays()), ['type' => 'string', 'maxLength' => 120]),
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
