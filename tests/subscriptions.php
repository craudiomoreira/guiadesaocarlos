<?php
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
class WP_Error {
    public function __construct(private $code, private $message = '', private $data = null) {}
    public function get_error_data() { return $this->data; }
    public function get_error_code() { return $this->code; }
}
class TestDB {
    public string $prefix = 'wp_';
    public array $orders = [];
    public function prepare($sql, ...$params) { return [$sql, $params]; }
    public function get_row($prepared) { return isset($this->orders[$prepared[1][1]]) ? (object) $this->orders[$prepared[1][1]] : null; }
    public function insert($table, $row) {
        $row['provider_id'] = null;
        $row['benefit_until'] = 0;
        $this->orders[$row['listing_id']] = $row;
        return 1;
    }
    public function update($table, $fields, $where) {
        $id = $where['listing_id'];
        if ($this->orders[$id]['reference'] !== $where['reference']) {
            return 0;
        }
        $this->orders[$id] = array_replace($this->orders[$id], $fields);
        return 1;
    }
}
$wpdb = new TestDB();
$apiSubscriptions = [];
$invoices = [];
$payments = [];
$createCalls = 0;
function add_action(...$args) {}
function add_filter(...$args) {}
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code($value) { return $value['status']; }
function wp_remote_retrieve_body($value) { return json_encode($value['body']); }
function wp_json_encode($value) { return json_encode($value); }
function gsc_integration($name) { return $name === 'GSC_MP_SUBSCRIPTIONS_TOKEN' ? 'APP_USR-dados-ficticios' : ''; }
function wp_salt($kind) { return 'fixture'; }
function gsc_route($slug, $args = []) { return 'https://example.test/' . $slug . '/?' . http_build_query($args); }
function wp_generate_uuid4() { return sprintf('10000000-1000-4000-8000-%012d', $GLOBALS['createCalls'] + 1); }
function gsc_payment_lock($listing, $callable) { return $callable(); }
function expect($result, $message) { if (!$result) { throw new RuntimeException($message); } }

function wp_remote_request($url, $args) {
    global $apiSubscriptions, $invoices, $payments, $createCalls;
    $path = parse_url($url, PHP_URL_PATH);
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
    if ($path === '/preapproval' && $args['method'] === 'POST') {
        $data = json_decode($args['body'], true, 512, JSON_THROW_ON_ERROR);
        expect($data['status'] === 'pending' && empty($data['card_token_id']), 'A criação aguarda o meio de pagamento.');
        expect($args['headers']['X-Idempotency-Key'] === $data['external_reference'], 'Chave de idempotência.');
        expect(str_contains($data['back_url'], 'assinatura_retorno=1'), 'O retorno do checkout pertence ao Guia.');
        $id = str_pad(dechex(++$createCalls), 32, '0', STR_PAD_LEFT);
        $apiSubscriptions[$id] = $data + ['id' => $id, 'collector_id' => 123, 'date_created' => gmdate('c')];
        return ['status' => 201, 'body' => $apiSubscriptions[$id]];
    }
    if ($path === '/authorized_payments/search') {
        expect((int) ($query['limit'] ?? 0) === 10, 'A API deve receber o limite de paginação de faturas validado no sandbox.');
        $expected = $query['preapproval_id'];
        $rows = $invoices[$expected] ?? [];
        return ['status' => 200, 'body' => ['results' => $rows, 'paging' => ['total' => count($rows)]]];
    }
    if (str_starts_with($path, '/preapproval/')) {
        $id = basename($path);
        return ['status' => 200, 'body' => $apiSubscriptions[$id]];
    }
    if (str_starts_with($path, '/v1/payments/')) {
        return ['status' => 200, 'body' => $payments[basename($path)]];
    }
    throw new RuntimeException('Requisição não esperada: ' . $path);
}

require getcwd() . '/wordpress/wp-content/plugins/guia-sc/includes/subscriptions.php';
foreach (['basic' => 11, 'premium' => 12] as $tier => $listing) {
    $email = 'anunciante@example.test';
    $url = gsc_subscription_create($listing, 77, $tier, $email);
    expect(is_string($url) && str_contains($url, 'preapproval_id='), 'Checkout hospedado de ' . $tier);
    $order = gsc_subscription_read($listing);
    $id = $order->provider_id;
    expect(is_wp_error(gsc_subscription_create($listing, 88, $tier, $email)), 'Outro responsável não pode reutilizar o checkout.');
    expect(gsc_subscription_create($listing, 77, $tier, $email) === $url, 'Repetir checkout reutiliza a assinatura.');
    expect(is_wp_error(gsc_subscription_create($listing, 77, $tier === 'basic' ? 'premium' : 'basic', $email)), 'Outra assinatura concorrente é bloqueada.');
    expect(gsc_subscription_reconcile($listing) && !gsc_subscription_read($listing)->benefit_until, 'Pendente não concede benefício.');
    $apiSubscriptions[$id]['status'] = 'authorized';
    expect(gsc_subscription_reconcile($listing) && !gsc_subscription_read($listing)->benefit_until, 'Autorizada sem cobrança não concede benefício.');
    $payment_id = (string) (900 + $listing);
    $amount = $order->amount_cents / 100;
    $invoices[$id] = [[
        'preapproval_id' => $id, 'currency_id' => 'BRL', 'transaction_amount' => $amount,
        'debit_date' => gmdate('c', time() - DAY_IN_SECONDS),
        'payment' => ['id' => $payment_id, 'status' => 'approved'],
    ]];
    $payments[$payment_id] = [
        'id' => $payment_id, 'status' => 'approved', 'live_mode' => true,
        'currency_id' => 'BRL', 'collector_id' => 123, 'transaction_amount' => $amount, 'transaction_amount_refunded' => 0,
    ];
    expect(gsc_subscription_reconcile($listing), 'Validação para ' . $tier);
    $end = gsc_subscription_read($listing)->benefit_until;
    expect($end > time(), 'Cobrança aprovada ativa ' . $tier);
    expect(gsc_subscription_reconcile($listing) && gsc_subscription_read($listing)->benefit_until === $end, 'Reprocessamento não estende a validade.');
    $second_id = (string) (1900 + $listing);
    $renewal = $invoices[$id][0];
    $renewal['payment']['id'] = $second_id;
    $renewal['debit_date'] = gmdate('c');
    $invoices[$id][] = $renewal;
    $payments[$second_id] = array_replace($payments[$payment_id], ['id' => $second_id]);
    expect(gsc_subscription_reconcile($listing) && gsc_subscription_read($listing)->benefit_until > $end, 'A segunda fatura aprovada renova.');
    $apiSubscriptions[$id]['status'] = 'cancelled';
    expect(gsc_subscription_reconcile($listing) && gsc_subscription_read($listing)->benefit_until > time(), 'Cancelamento preserva o período pago.');
    $payments[$payment_id]['transaction_amount_refunded'] = $amount;
    $payments[$second_id]['status'] = 'charged_back';
    expect(gsc_subscription_reconcile($listing) && gsc_subscription_read($listing)->benefit_until === 0, 'Estorno remove a validade.');
}
expect($createCalls === 2, 'Uma criação por perfil.');
$monthEnd = new DateTimeImmutable('2027-02-28T09:30:00-03:00');
expect(gsc_subscription_period_end('2027-01-31T09:30:00-03:00') === $monthEnd->getTimestamp(), 'O mês termina no último dia válido.');
echo "Básico e Premium: checkout, aprovação, renovação, cancelamento, estorno e idempotência conferidos.\n";
