<?php
/* درگاه‌های اقساطی: ترب‌پی (CPG) و دیجی‌پی (UPG). مبلغ‌ها همه ریال. */

function http_json($method, $url, array $headers, $body = null, $form = false) {
    $ch = curl_init($url);
    $h = $headers;
    $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10];
    if ($body !== null) {
        // $form: multipart/form-data (آرایه به curl داده می‌شود)؛ وگرنه JSON
        $opts[CURLOPT_POSTFIELDS] = $form ? $body : json_encode($body, JSON_UNESCAPED_UNICODE);
        if (!$form) $h[] = 'Content-Type: application/json; charset=UTF-8';
    }
    $opts[CURLOPT_HTTPHEADER] = $h;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return ['http' => $code, 'data' => is_array($data) ? $data : [], 'raw' => (string)$raw, 'error' => $err];
}

function cached_token($key, callable $fetch) {
    $tok = setting($key . '_token'); $exp = (int)setting($key . '_exp', '0');
    if ($tok !== '' && $exp > time() + 60) return $tok;
    list($tok, $ttl) = $fetch();
    save_setting($key . '_token', $tok);
    save_setting($key . '_exp', (string)(time() + $ttl));
    return $tok;
}

/* ============================ ترب‌پی ============================ */
function torob_base() { return rtrim((string)cfg('torobpay.base_url', 'https://cpg.torobpay.com'), '/'); }

function torob_token($force = false) {
    if ($force) save_setting('torob_exp', '0');
    return cached_token('torob', function () {
        $basic = base64_encode(cfg('torobpay.client_id') . ':' . cfg('torobpay.client_secret'));
        $r = http_json('POST', torob_base() . '/api/online/v1/oauth/token', ['Authorization: Basic ' . $basic],
            ['username' => cfg('torobpay.username'), 'password' => cfg('torobpay.password')]);
        $t = $r['data']['access_token'] ?? ($r['data']['response']['access_token'] ?? '');
        if ($r['http'] !== 200 || $t === '') throw new RuntimeException('ورود به ترب‌پی ناموفق بود: ' . mb_substr($r['raw'], 0, 200));
        return [$t, 3300];   // توکن یک ساعت اعتبار دارد
    });
}

function torob_call($method, $path, $body = null) {
    for ($try = 0; $try < 2; $try++) {
        $r = http_json($method, torob_base() . $path, ['Authorization: Bearer ' . torob_token($try > 0)], $body);
        if ($r['http'] !== 401) return $r;   // توکن منقضی بود: یک‌بار دوباره
    }
    return $r;
}

/* آیا ترب‌پی برای این مبلغ (ریال) قابل نمایش است؟ مجاز: ۲۰۰٬۰۰۰ تا ۱ میلیارد ریال */
function torob_eligible($amountRial) {
    if ($amountRial < 200000 || $amountRial > 1000000000) return [false, 'مبلغ خارج از محدوده مجاز ترب‌پی است.'];
    try {
        $r = torob_call('GET', '/api/online/offer/v1/eligible?amount=' . (int)$amountRial);
        if ($r['http'] === 200 && !empty($r['data']['successful'])) return [!empty($r['data']['response']['eligible']), (string)($r['data']['response']['message_title'] ?? '')];
    } catch (Throwable $ex) { log_error('torob eligible: ' . $ex->getMessage()); }
    return [false, ''];
}

function torob_start(array $order, array $items, $ref) {
    $cartItems = [];
    foreach ($items as $it) {
        $cartItems[] = ['id' => (string)$it['product_id'], 'name' => $it['title'], 'count' => (int)$it['qty'], 'amount' => (int)$it['unit_price'] * 10,
                        'category' => (string)($it['category'] ?? 'تجهیزات پزشکی'), 'commissionType' => 0];
    }
    if ((int)$order['commission_amount'] > 0) {
        $cartItems[] = ['id' => 'fee', 'name' => 'کارمزد خرید اقساطی', 'count' => 1, 'amount' => (int)$order['commission_amount'] * 10, 'category' => 'خدمات', 'commissionType' => 0];
    }
    $total = (int)$order['payable'] * 10;
    $body = [
        'amount' => $total, 'discountAmount' => 0, 'mobile' => $order['phone'], 'paymentMethodTypeDto' => 'ONLINE_CREDIT',
        'returnURL' => site_url() . '/payment/callback_torob.php', 'transactionId' => $ref,
        'cartList' => [[
            'cartId' => $order['code'], 'totalAmount' => $total, 'taxAmount' => (int)$order['vat_amount'] * 10,
            'shippingAmount' => (int)$order['shipping_cost'] * 10, 'isTaxIncluded' => true, 'isShipmentIncluded' => true, 'cartItems' => $cartItems,
        ]],
        'address' => $order['address'], 'postalCode' => $order['postal'], 'name_full_customer' => $order['name'],
        'city' => $order['city'], 'province' => $order['province'], 'number_phone_registration' => $order['phone'],
    ];
    $r = torob_call('POST', '/api/online/payment/v1/token', $body);
    $resp = $r['data']['response'] ?? [];
    if ($r['http'] !== 200 || empty($resp['paymentToken']) || empty($resp['paymentPageUrl'])) {
        log_error('torob token failed: ' . mb_substr($r['raw'], 0, 400));
        gw_log('torob', 'payment-token', $r['http'], ($r['error'] ? 'curl: ' . $r['error'] . ' ' : '') . $r['raw']);
        throw new RuntimeException('اتصال به ترب‌پی برقرار نشد. کمی بعد دوباره تلاش کنید یا روش دیگری را انتخاب کنید.');
    }
    return ['token' => $resp['paymentToken'], 'url' => $resp['paymentPageUrl']];
}

/* verify، تطبیق مبلغ با status، و settle. خروجی: [ok, توضیح] */
function torob_confirm($token, $expectRial) {
    $v = torob_call('POST', '/api/online/payment/v1/verify', ['paymentToken' => $token]);
    if ($v['http'] !== 200 || empty($v['data']['successful'])) return [false, 'verify: ' . mb_substr($v['raw'], 0, 200)];
    $st = torob_call('GET', '/api/online/payment/v1/status?paymentToken=' . rawurlencode($token));
    $amount = (int)($st['data']['response']['amount'] ?? 0);
    if ($amount !== (int)$expectRial) {
        torob_call('POST', '/api/online/payment/v1/revert', ['paymentToken' => $token]);
        return [false, 'amount mismatch ' . $amount . ' != ' . $expectRial];
    }
    return [true, ''];
}
function torob_settle($token) { return torob_call('POST', '/api/online/payment/v1/settle', ['paymentToken' => $token]); }
function torob_revert($token) { return torob_call('POST', '/api/online/payment/v1/revert', ['paymentToken' => $token]); }
function torob_cancel($token) { return torob_call('POST', '/api/online/payment/v1/cancel', ['paymentToken' => $token]); }

/* ============================ دیجی‌پی (UPG) ============================
   طبق مستند رسمی: لاگین (oauth/token با Basic + username/password) ← تیکت (type=11) ← callback ←
   verify (با type برگشتی) ← deliver (فقط نوع ۵ و ۱۳) ← refund */
function digipay_base() { return rtrim((string)cfg('digipay.base_url', 'https://api.mydigipay.com/digipay/api'), '/'); }

function digipay_token($force = false) {
    if ($force) save_setting('digipay_exp', '0');
    return cached_token('digipay', function () {
        $basic = base64_encode(cfg('digipay.client_id') . ':' . cfg('digipay.client_secret'));
        $r = http_json('POST', digipay_base() . '/oauth/token', ['Authorization: Basic ' . $basic],
            ['username' => cfg('digipay.username'), 'password' => cfg('digipay.password'), 'grant_type' => 'password'], true);
        $t = $r['data']['access_token'] ?? '';
        if ($r['http'] !== 200 || $t === '') throw new RuntimeException('ورود به دیجی‌پی ناموفق بود (HTTP ' . $r['http'] . '): ' . mb_substr($r['raw'], 0, 200));
        return [$t, max(300, (int)($r['data']['expires_in'] ?? 3600) - 120)];
    });
}

function digipay_call($method, $path, $body = null) {
    for ($try = 0; $try < 2; $try++) {
        $r = http_json($method, digipay_base() . $path, ['Authorization: Bearer ' . digipay_token($try > 0), 'Agent: WEB', 'Digipay-Version: 2022-02-02'], $body);
        if ($r['http'] !== 401) return $r;   // ۴۰۱: توکن منقضی؛ یک‌بار دوباره لاگین
    }
    return $r;
}
function digipay_status(array $r) { return (int)($r['data']['result']['status'] ?? -1); }

/* کد کالا برای دیجی‌پی: کد کالای پنل، وگرنه شناسه */
function digipay_product_code($productId) {
    $c = q_val("SELECT COALESCE(NULLIF(sku, ''), CAST(id AS TEXT)) FROM products WHERE id = ?", [(int)$productId]);
    return $c === null ? (string)$productId : (string)$c;
}

/* basketDetailsDto: basketId (حداکثر ۳۰ کاراکتر) و items با productCode، brand، productType (۱ = بادوام)، count */
function digipay_basket(array $order, array $items) {
    $list = [];
    foreach ($items as $it) {
        $list[] = ['productCode' => digipay_product_code($it['product_id']),
                   'brand' => (string)(($it['brand'] ?? '') !== '' ? $it['brand'] : setting('store_name', 'حکیم')),
                   'productType' => 1, 'count' => (int)$it['qty']];
    }
    return ['basketId' => mb_substr((string)$order['code'], 0, 30), 'items' => $list];
}

function digipay_start(array $order, array $items, $ref) {
    $body = [
        'cellNumber' => $order['phone'], 'amount' => (int)$order['payable'] * 10, 'providerId' => $ref,
        // ref در آدرس برمی‌گردد تا بازگشت خالی (انصراف) هم به سفارش وصل شود
        'callbackUrl' => site_url() . '/payment/callback_digipay.php?r=' . rawurlencode($ref),
        'basketDetailsDto' => digipay_basket($order, $items),
    ];
    $r = digipay_call('POST', '/tickets/business?type=11', $body);
    $d = $r['data'];
    if ($r['http'] !== 200 || digipay_status($r) !== 0 || empty($d['redirectUrl'])) {
        log_error('digipay ticket failed: ' . mb_substr($r['raw'], 0, 400));
        gw_log('digipay', 'ticket', $r['http'], ($r['error'] ? 'curl: ' . $r['error'] . ' ' : '') . $r['raw']);
        throw new RuntimeException('اتصال به دیجی‌پی برقرار نشد. کمی بعد دوباره تلاش کنید یا روش دیگری را انتخاب کنید.');
    }
    return ['token' => (string)($d['ticket'] ?? ''), 'url' => $d['redirectUrl']];
}

/* verify: باید حداکثر ۳ دقیقه بعد از پرداخت انجام شود. خروجی: [ok, پاسخ] */
function digipay_verify($trackingCode, $providerId, $type) {
    $r = null;
    for ($i = 0; $i < 3; $i++) {
        $r = digipay_call('POST', '/purchases/verify?type=' . (int)$type, ['trackingCode' => (string)$trackingCode, 'providerId' => (string)$providerId]);
        $st = digipay_status($r);
        if ($st === 9011 || $st === 9004) { sleep(1); continue; }   // نامشخص / در حال انجام: دوباره
        return [$r['http'] === 200 && $st === 0, $r];
    }
    return [false, $r];
}

/* ثبت تحویل: فقط برای خرید اعتباری (نوع ۵) و BNPL (نوع ۱۳). products = نام فارسی کالاها */
function digipay_deliver(array $order, $trackingCode, $type, array $items) {
    $products = [];
    foreach ($items as $it) $products[] = (string)$it['title'];
    return digipay_call('POST', '/purchases/deliver?type=' . (int)$type,
        ['deliveryDate' => (int)(time() * 1000), 'invoiceNumber' => (string)$order['code'], 'trackingCode' => (string)$trackingCode, 'products' => $products]);
}

/* بازگشت کامل مبلغ. type: ۵ اعتباری، ۱۳ BNPL، ۱۱ کیف پول. وضعیت نهایی را در پنل دیجی‌پی ببینید (Pending ممکن است). */
function digipay_refund(array $order, $trackingCode, $type) {
    return digipay_call('POST', '/refunds?type=' . (int)$type,
        ['providerId' => 'RF-' . $order['code'] . '-' . time(), 'amount' => (int)$order['payable'] * 10, 'saleTrackingCode' => (string)$trackingCode,
         'customerName' => $order['name'], 'description' => 'لغو سفارش ' . $order['code']]);
}
