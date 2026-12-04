<?php
/** Publicação editorial em massa na tabela da Agenda, com as validações de cada evento. */
defined('ABSPATH') || exit;

function gsc_event_bulk_actions(array $actions): array {
    $type = get_post_type_object(GSC_EVENT);
    if ($type && current_user_can($type->cap->publish_posts)) $actions['gsc_publish_events'] = 'Publicar selecionados';
    return $actions;
}
add_filter('bulk_actions-edit-' . GSC_EVENT, 'gsc_event_bulk_actions');

function gsc_event_bulk_publish(string $redirect, string $action, array $ids): string {
    if ($action !== 'gsc_publish_events') return $redirect;
    check_admin_referer('bulk-posts');
    $type = get_post_type_object(GSC_EVENT);
    if (!$type || !current_user_can($type->cap->publish_posts)) wp_die('Você não tem permissão para publicar eventos.', '', ['response' => 403]);
    $counts = ['published' => 0, 'already' => 0, 'invalid' => 0, 'denied' => 0, 'failed' => 0];
    foreach (array_unique(array_map('absint', $ids)) as $id) {
        if (!$id || get_post_type($id) !== GSC_EVENT || !current_user_can('edit_post', $id)) { $counts['denied']++; continue; }
        $status = get_post_status($id);
        if ($status === 'publish') { $counts['already']++; continue; }
        // Não publica registros privados, na lixeira ou agendados por meio desta ação.
        if (!in_array($status, ['pending', 'draft'], true) || !gsc_event_ready(gsc_event_fields($id))) { $counts['invalid']++; continue; }
        $result = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        if (is_wp_error($result) || !$result || get_post_status($id) !== 'publish') $counts['failed']++;
        else $counts['published']++;
    }
    set_transient('gsc_event_bulk_' . get_current_user_id(), $counts, 5 * MINUTE_IN_SECONDS);
    return add_query_arg('gsc_event_bulk', '1', $redirect);
}
add_filter('handle_bulk_actions-edit-' . GSC_EVENT, 'gsc_event_bulk_publish', 10, 3);

function gsc_event_bulk_notice(): void {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'edit-' . GSC_EVENT) return;
    $key = 'gsc_event_bulk_' . get_current_user_id();
    $counts = get_transient($key);
    if (!is_array($counts)) return;
    delete_transient($key);
    $message = sprintf('Eventos publicados: %d. Já publicados: %d. Não publicados por dados incompletos ou estado incompatível: %d. Sem acesso: %d. Falhas: %d.',
        (int) $counts['published'], (int) $counts['already'], (int) $counts['invalid'], (int) $counts['denied'], (int) $counts['failed']);
    $warning = $counts['invalid'] || $counts['denied'] || $counts['failed'];
    echo '<div class="notice ' . ($warning ? 'notice-warning' : 'notice-success') . ' is-dismissible" role="status"><p>' . esc_html($message) . '</p></div>';
}
add_action('admin_notices', 'gsc_event_bulk_notice');
