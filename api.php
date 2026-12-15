<?php
/**
 * api.php - Reseller / Public API  (https://সাইট/api.php)
 * actions: balance | services | add | status
 */
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');

function api_out($data)
{
    echo json_encode($data);
    exit;
}
function api_err($msg)
{
    api_out(['error' => $msg]);
}
function api_money($n)
{
    return number_format((float)$n, 4, '.', '');
}
function api_time_text($s)
{
    $v = (int)($s['avg_time_value'] ?? 0);
    $u = in_array($s['avg_time_unit'] ?? '', ['minutes', 'hours', 'days'], true) ? $s['avg_time_unit'] : 'minutes';
    return ($v > 0 ? $v . ' ' . $u . ' ' : '') . 'Recent orders';
}

if (!isset($is_installed) || !$is_installed || !$pdo) api_err('Service unavailable');

$req    = array_merge($_GET, $_POST);
$key    = trim((string)($req['key'] ?? ''));
$action = strtolower(trim((string)($req['action'] ?? '')));

if ($key === '' || !preg_match('/^[a-f0-9]{32}$/', $key)) api_err('Invalid API key');

$st = $pdo->prepare("SELECT * FROM users WHERE api_key = ?");
$st->execute([$key]);
$user = $st->fetch(PDO::FETCH_ASSOC);
if (!$user) api_err('Invalid API key');
if (!empty($user['is_banned'])) api_err('Account is banned');

// ---------------------------------------------------------------- balance
if ($action === 'balance') {
    api_out(['balance' => api_money($user['balance']), 'currency' => 'BDT']);
}

// ---------------------------------------------------------------- services
if ($action === 'services') {
    $cats = [];
    foreach ($pdo->query("SELECT * FROM categories WHERE status = 1")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cats[$c['id']] = (string)$c['name'];
    }
    $list = [];
    foreach ($pdo->query("SELECT * FROM services WHERE status = 1")->fetchAll(PDO::FETCH_ASSOC) as $s) {
        if (!isset($cats[$s['category_id']])) continue;
        $cat  = $cats[$s['category_id']];
        $main = trim(preg_split('/\s[-–|]\s/u', $cat)[0]);
        $list[] = [
            'service'       => (int)$s['api_service_id'],
            'name'          => $s['name'],
            'type'          => 'Default',
            'main_category' => $main !== '' ? $main : $cat,
            'category'      => $cat,
            'rate'          => api_money($s['sell_price']),
            'min'           => (string)(int)$s['min_qty'],
            'max'           => (string)(int)$s['max_qty'],
            'refill'        => false,
            'cancel'        => false,
            'time'          => api_time_text($s),
        ];
    }
    usort($list, function ($a, $b) { return $a['service'] <=> $b['service']; });
    api_out($list);
}

// ---------------------------------------------------------------- add
if ($action === 'add') {
    $service_id = (int)($req['service'] ?? 0);
    $link       = trim((string)($req['link'] ?? ''));
    $quantity   = (int)($req['quantity'] ?? 0);

    if ($service_id <= 0) api_err('Invalid service');
    $ss = $pdo->prepare("SELECT * FROM services WHERE api_service_id = ? AND status = 1");
    $ss->execute([$service_id]);
    $service = $ss->fetch(PDO::FETCH_ASSOC);
    if (!$service) api_err('Invalid service');

    if (!(strlen($link) >= 3 && strlen($link) <= 500 && !preg_match('/[\x00-\x1F\x7F\s]/', $link))) api_err('Invalid link');

    if ($quantity <= 0) api_err('Invalid quantity');
    if ($quantity < (int)$service['min_qty']) api_err('Quantity less than minimal');
    if ($quantity > (int)$service['max_qty']) api_err('Quantity more than maximal');

    $charge = round(($service['sell_price'] / 1000) * $quantity, 2);
    if ($charge <= 0) api_err('Invalid quantity');

    $settings = $pdo->query("SELECT smm_api_key, smm_api_url FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if (!$settings || empty($settings['smm_api_key'])) api_err('Service unavailable');

    // অ্যাটমিক ব্যালেন্স কাটা
    $ded = $pdo->prepare("UPDATE users SET balance = balance - ?, total_spent = total_spent + ? WHERE id = ? AND balance >= ?");
    $ded->execute([$charge, $charge, $user['id'], $charge]);
    if ($ded->rowCount() < 1) api_err('Not enough funds on balance');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $settings['smm_api_url']);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'key' => $settings['smm_api_key'], 'action' => 'add',
        'service' => $service['api_service_id'], 'link' => $link, 'quantity' => $quantity,
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $response = curl_exec($ch);
    curl_close($ch);
    $res = json_decode((string)$response, true);

    if (isset($res['order'])) {
        $oid = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$res['order']);
        $pdo->prepare("INSERT INTO orders (user_id, api_order_id, service_id, link, quantity, charge, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')")
            ->execute([$user['id'], $oid, $service['id'], $link, $quantity, $charge]);
        api_out(['order' => ctype_digit($oid) ? (int)$oid : $oid]);
    }

    $pdo->prepare("UPDATE users SET balance = balance + ?, total_spent = total_spent - ? WHERE id = ?")->execute([$charge, $charge, $user['id']]);
    api_err('Order failed, please try again later');
}

// ---------------------------------------------------------------- status
if ($action === 'status') {
    $oid = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($req['order'] ?? ''));
    if ($oid === '') api_err('Incorrect order ID');
    $os = $pdo->prepare("SELECT * FROM orders WHERE api_order_id = ? AND user_id = ?");
    $os->execute([$oid, $user['id']]);
    $ord = $os->fetch(PDO::FETCH_ASSOC);
    if (!$ord) api_err('Incorrect order ID');

    $status = $ord['status'];
    $start  = (string)($ord['start_count'] ?? '0');
    $remain = (string)($ord['remains'] ?? '0');

    $final = in_array(strtolower($status), ['completed', 'canceled', 'refunded', 'partial'], true);
    if (!$final || $start === '0') {
        $settings = $pdo->query("SELECT smm_api_key, smm_api_url FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if ($settings && !empty($settings['smm_api_key'])) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $settings['smm_api_url']);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['key' => $settings['smm_api_key'], 'action' => 'status', 'order' => $oid]));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $r = json_decode((string)curl_exec($ch), true);
            curl_close($ch);
            if (is_array($r) && isset($r['status'])) {
                $ns = substr(ucfirst(strtolower(preg_replace('/[^A-Za-z ]/', '', (string)$r['status']))), 0, 30);
                if ($ns !== '') $status = $ns;
                if (isset($r['start_count'])) $start  = preg_replace('/[^0-9]/', '', (string)$r['start_count']) ?: '0';
                if (isset($r['remains']))     $remain = preg_replace('/[^0-9]/', '', (string)$r['remains']) ?: '0';
                $pdo->prepare("UPDATE orders SET status = ?, start_count = ?, remains = ? WHERE id = ?")->execute([$status, $start, $remain, $ord['id']]);
            }
        }
    }

    api_out([
        'charge'      => api_money($ord['charge']),
        'start_count' => $start,
        'status'      => $status,
        'remains'     => $remain,
        'currency'    => 'BDT',
    ]);
}

api_err('Invalid action');
