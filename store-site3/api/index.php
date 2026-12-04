<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';
require __DIR__ . '/../inc/visits.php';

header('X-Content-Type-Options: nosniff');
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$pos = strpos($uri, '/api');
$path = trim($pos === false ? $uri : substr($uri, $pos + 4), '/');
$parts = $path === '' ? [] : explode('/', $path);

try {
    // GET /api/bootstrap
    if ($method === 'GET' && $parts === ['bootstrap']) {
        json_out(bootstrap_payload());
    }

    // GET /api/gateways?amount=تومان (مبلغ بدون کارمزد): کارمزد و امکان استفاده از هر درگاه
    if ($method === 'GET' && $parts === ['gateways']) {
        $base = max(0, (int)($_GET['amount'] ?? 0));
        $out = [];
        foreach (active_gateways() as $g) {
            $total = $base + (int)round($base * $g['percent'] / 100);
            $eligible = true; $msg = '';
            if ($g['id'] === 'torob') list($eligible, $msg) = torob_eligible($total * 10);
            $out[] = ['id' => $g['id'], 'percent' => $g['percent'], 'total' => $total, 'eligible' => $eligible, 'message' => $msg];
        }
        json_out(['gateways' => $out]);
    }

    // POST /api/hit: ثبت بازدید جابه‌جایی داخل سایت
    if ($method === 'POST' && $parts === ['hit']) { track_visit(); http_response_code(204); exit; }

    // POST /api/orders
    if ($method === 'POST' && $parts === ['orders']) {
        $in = json_decode(file_get_contents('php://input'), true);
        if (!is_array($in)) json_out(['message' => 'درخواست نامعتبر است.'], 400);
        // محدودیت ساده: جلوگیری از ساخت انبوه سفارش ناتمام
        $recent = (int)q_val("SELECT COUNT(*) FROM orders WHERE ip = ? AND status IN ('pending','failed') AND created_at > ?", [client_ip(), date('Y-m-d H:i:s', time() - 600)]);
        if ($recent >= 8) json_out(['message' => 'تعداد درخواست‌ها زیاد است. چند دقیقه بعد دوباره تلاش کنید.'], 429);

        list($order, $errors) = create_order($in);
        if ($errors) json_out(['message' => reset($errors), 'errors' => $errors], 422);
        try {
            $url = start_payment($order);
        } catch (RuntimeException $ex) {
            q('UPDATE orders SET status = ? WHERE id = ?', ['failed', $order['id']]);
            json_out(['message' => $ex->getMessage()], 502);
        }
        json_out(['order_code' => $order['code'], 'payment_url' => $url], 201);
    }

    // GET /api/orders/{code}
    if ($method === 'GET' && count($parts) === 2 && $parts[0] === 'orders' && preg_match('/^\d{6}$/', $parts[1])) {
        $o = order_by_code($parts[1]);
        if (!$o) json_out(['message' => 'سفارش پیدا نشد.'], 404);
        json_out(['code' => $o['code'], 'status' => public_order_status($o), 'total' => (int)$o['payable']]);
    }

    // POST /api/orders/{code}/retry
    if ($method === 'POST' && count($parts) === 3 && $parts[0] === 'orders' && $parts[2] === 'retry' && preg_match('/^\d{6}$/', $parts[1])) {
        $o = order_by_code($parts[1]);
        if (!$o || !in_array($o['status'], ['pending', 'failed'], true)) json_out(['message' => 'پرداخت مجدد برای این سفارش ممکن نیست.'], 409);
        // موجودی دوباره بررسی می‌شود
        foreach (order_items($o['id']) as $it) {
            $stock = (int)q_val('SELECT stock FROM products WHERE id = ? AND is_active = 1', [$it['product_id']]);
            if ($stock < (int)$it['qty']) json_out(['message' => 'موجودی یکی از کالاها کافی نیست. سفارش را دوباره ثبت کنید.'], 409);
        }
        try { $url = start_payment($o); }
        catch (RuntimeException $ex) { json_out(['message' => $ex->getMessage()], 502); }
        json_out(['payment_url' => $url]);
    }

    json_out(['message' => 'آدرس پیدا نشد.'], 404);
} catch (Throwable $ex) {
    log_error($ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    json_out(['message' => 'خطای داخلی سرور'], 500);
}
