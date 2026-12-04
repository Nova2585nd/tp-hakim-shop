<?php
/* منطق سفارش: ساخت، پرداخت، تأیید، تغییر وضعیت */
require_once __DIR__ . '/zibal.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/gateways.php';

function order_by_code($code) { return q_one('SELECT * FROM orders WHERE code = ?', [(string)$code]); }
function order_by_id($id) { return q_one('SELECT * FROM orders WHERE id = ?', [(int)$id]); }
function order_items($orderId) { return q_all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [(int)$orderId]); }

function gen_order_code() {
    for ($i = 0; $i < 30; $i++) {
        $code = (string)random_int(100000, 999999);
        if (!q_val('SELECT 1 FROM orders WHERE code = ?', [$code])) return $code;
    }
    throw new RuntimeException('code generation failed');
}

/* ساخت سفارش (وضعیت pending). خروجی: [سفارش|null, خطاها] */
function create_order(array $in) {
    $err = [];
    $name = trim((string)($in['name'] ?? ''));
    $phone = en_digits(trim((string)($in['phone'] ?? '')));
    $province = trim((string)($in['province'] ?? ''));
    $city = trim((string)($in['city'] ?? ''));
    $address = trim((string)($in['address'] ?? ''));
    $postal = en_digits(trim((string)($in['postal'] ?? '')));
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500);

    if (mb_strlen($name) < 3 || mb_strlen($name) > 100) $err['name'] = 'نام و نام خانوادگی را کامل بنویسید.';
    if (!preg_match('/^09\d{9}$/', $phone)) $err['phone'] = 'شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.';
    if (!in_array($province, PROVINCES, true)) $err['province'] = 'استان را انتخاب کنید.';
    if (mb_strlen($city) < 2 || mb_strlen($city) > 80) $err['city'] = 'نام شهر را وارد کنید.';
    if (mb_strlen($address) < 10 || mb_strlen($address) > 600) $err['address'] = 'نشانی را کامل‌تر بنویسید (حداقل ۱۰ حرف).';
    if (!preg_match('/^\d{10}$/', $postal)) $err['postal'] = 'کد پستی باید دقیقاً ۱۰ رقم باشد.';

    $method = q_one('SELECT * FROM shipping_methods WHERE id = ?', [(int)($in['shipping_method_id'] ?? 0)]);
    if (!$method || !(int)$method['is_active']) $err['shipping'] = 'روش ارسال معتبر انتخاب کنید.';

    $gwId = (string)($in['gateway'] ?? 'zibal');
    $gws = [];
    foreach (active_gateways() as $g) $gws[$g['id']] = $g;
    if (!isset($gws[$gwId])) $err['gateway'] = 'روش پرداخت معتبر انتخاب کنید.';

    $agg = [];
    foreach ((array)($in['items'] ?? []) as $it) {
        $id = (int)($it['id'] ?? 0); $qty = (int)($it['qty'] ?? 0);
        if ($id > 0 && $qty > 0) $agg[$id] = ($agg[$id] ?? 0) + min($qty, 999);
    }
    if (!$agg || count($agg) > 60) $err['items'] = 'سبد خرید خالی است.';
    if ($err) return [null, $err];

    $ids = array_keys($agg);
    $rows = [];
    foreach (q_all('SELECT id, title, final_price, stock, buy_price FROM products WHERE is_active = 1 AND id IN (' . implode(',', array_map('intval', $ids)) . ')') as $r) $rows[(int)$r['id']] = $r;
    $goods = 0;
    foreach ($agg as $id => $qty) {
        if (!isset($rows[$id])) { $err['items'] = 'یکی از کالاهای سبد دیگر موجود نیست.'; break; }
        if ($qty > (int)$rows[$id]['stock']) { $err['items'] = 'موجودی «' . $rows[$id]['title'] . '» فقط ' . fa_digits($rows[$id]['stock']) . ' عدد است.'; break; }
        $goods += (int)$rows[$id]['final_price'] * $qty;
    }
    if ($err) return [null, $err];

    $vatPercent = max(0, (int)setting('vat_percent', '10'));
    $vat = (int)round($goods * $vatPercent / 100);
    $cod = $method['cost'] === null ? 1 : 0;
    $shipCost = $cod ? 0 : (int)$method['cost'];
    $base = $goods + $vat + $shipCost;
    $percent = (float)$gws[$gwId]['percent'];
    $commission = (int)round($base * $percent / 100);
    $payable = $base + $commission;
    if ($gwId === 'torob' && ($payable * 10 < 200000 || $payable * 10 > 1000000000)) return [null, ['gateway' => 'مبلغ سفارش برای ترب‌پی مجاز نیست. روش دیگری را انتخاب کنید.']];

    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $code = gen_order_code();
        q('INSERT INTO orders (code, name, phone, province, city, address, postal, note, goods_total, vat_percent, vat_amount, shipping_name, shipping_cost, shipping_cod, payable, status, ip, created_at, gateway, commission_percent, commission_amount)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
          [$code, $name, $phone, $province, $city, $address, $postal, $note, $goods, $vatPercent, $vat, $method['name'], $shipCost, $cod, $payable, 'pending', client_ip(), now(), $gwId, $percent, $commission]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($agg as $id => $qty) {
            q('INSERT INTO order_items (order_id, product_id, title, unit_price, qty, cost_price) VALUES (?, ?, ?, ?, ?, ?)', [$oid, $id, $rows[$id]['title'], (int)$rows[$id]['final_price'], $qty, (int)$rows[$id]['buy_price']]);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) {
        $pdo->exec('ROLLBACK');
        throw $ex;
    }
    return [order_by_id($oid), []];
}

/* شروع پرداخت با درگاهی که سفارش انتخاب کرده. خروجی: آدرس درگاه */
function start_payment(array $order) {
    if (($order['gateway'] ?? 'zibal') === 'zibal') return start_zibal_payment($order);
    $items = q_all('SELECT oi.*, c.name AS category, b.name AS brand FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN brands b ON b.id = p.brand_id WHERE oi.order_id = ?', [$order['id']]);
    $ref = $order['code'] . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
    try {
        $r = $order['gateway'] === 'torob' ? torob_start($order, $items, $ref) : digipay_start($order, $items, $ref);
    } catch (Throwable $ex) {
        $msg = $ex->getMessage();
        if (strpos($msg, 'اتصال به') !== 0) {                       // خطای لاگین یا شبکه: جزئیات فقط در پنل مدیریت
            gw_log($order['gateway'], 'login/start', 0, $msg);
            $msg = 'اتصال به درگاه پرداخت برقرار نشد. کمی بعد دوباره تلاش کنید یا روش دیگری را انتخاب کنید.';
        }
        throw new RuntimeException($msg);
    }
    q('INSERT INTO gw_payments (order_id, gateway, ref, token, amount_rial, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
      [$order['id'], $order['gateway'], $ref, $r['token'], (int)$order['payable'] * 10, 'pending', now()]);
    return $r['url'];
}

/* درخواست پرداخت از زیبال */
function start_zibal_payment(array $order) {
    $res = zibal_request((int)$order['payable'] * 10, $order['code'], $order['phone'], 'سفارش ' . $order['code']);
    if ((int)($res['result'] ?? 0) !== 100 || empty($res['trackId'])) {
        log_error('zibal request failed: ' . json_encode($res, JSON_UNESCAPED_UNICODE));
        throw new RuntimeException('اتصال به درگاه پرداخت برقرار نشد. کمی بعد دوباره تلاش کنید.');
    }
    q('INSERT INTO payments (order_id, track_id, amount_rial, status, created_at) VALUES (?, ?, ?, ?, ?)',
      [$order['id'], (int)$res['trackId'], (int)$order['payable'] * 10, 'pending', now()]);
    return 'https://gateway.zibal.ir/start/' . (int)$res['trackId'];
}

/* بعد از بازگشت از درگاه: تأیید (verify) و نهایی کردن سفارش.
   خروجی: ['ok'=>bool, 'reason'=>..., 'order'=>سفارش|null, 'notify'=>bool] */
function finalize_payment($trackId, array $cb = []) {
    $pay = q_one('SELECT * FROM payments WHERE track_id = ?', [(int)$trackId]);
    if (!$pay) return ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
    $order = order_by_id($pay['order_id']);
    if (in_array($order['status'], ['paid', 'processing', 'shipped'], true)) {
        return ['ok' => true, 'reason' => '', 'order' => $order, 'notify' => false];
    }

    // کاربر در درگاه انصراف داده یا پرداخت انجام نشده
    if ($cb && (string)($cb['success'] ?? '') !== '1') {
        q('UPDATE payments SET status = ?, raw = ? WHERE id = ?', ['failed', json_encode($cb), $pay['id']]);
        if ($order['status'] === 'pending') q('UPDATE orders SET status = ? WHERE id = ?', ['failed', $order['id']]);
        return ['ok' => false, 'reason' => ((int)($cb['status'] ?? 0) === 3 ? 'cancelled' : 'failed'), 'order' => order_by_id($order['id']), 'notify' => false];
    }

    $v = zibal_verify($trackId);
    if (!empty($v['_net'])) return ['ok' => false, 'reason' => 'unverified', 'order' => $order, 'notify' => false];

    $result = (int)($v['result'] ?? -1);
    $amountOk = isset($v['amount']) && (int)$v['amount'] === (int)$pay['amount_rial'];
    if (!(($result === 100 || $result === 201) && $amountOk)) {
        q('UPDATE payments SET status = ?, raw = ? WHERE id = ?', ['failed', json_encode($v, JSON_UNESCAPED_UNICODE), $pay['id']]);
        if ($order['status'] === 'pending') q('UPDATE orders SET status = ? WHERE id = ?', ['failed', $order['id']]);
        if ($result === 100 || $result === 201) log_error('zibal amount mismatch track ' . $trackId);
        return ['ok' => false, 'reason' => 'failed', 'order' => order_by_id($order['id']), 'notify' => false];
    }

    q('UPDATE payments SET status = ?, ref_id = ?, card = ?, raw = ?, verified_at = ? WHERE id = ?',
      ['paid', (string)($v['refNumber'] ?? ''), (string)($v['cardNumber'] ?? ''), json_encode($v, JSON_UNESCAPED_UNICODE), now(), $pay['id']]);
    $just = mark_paid($order['id']);
    $fresh = order_by_id($order['id']);
    // اگر سفارش در این فاصله لغو شده بود، پرداخت ثبت شده ولی سفارش تأیید نمی‌شود (برگشت وجه دستی)
    return ['ok' => $just || $fresh['status'] !== 'cancelled', 'reason' => $fresh['status'] === 'cancelled' ? 'failed' : '', 'order' => $fresh, 'notify' => $just];
}


/* تأیید نهایی سفارش بعد از پرداخت موفق (مشترک بین همه درگاه‌ها): وضعیت، موجودی، تعداد فروش. فقط یک‌بار اثر می‌کند. */
function mark_paid($orderId) {
    $pdo = db();
    $just = false;
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $cur = order_by_id($orderId);
        if ($cur && in_array($cur['status'], ['pending', 'failed'], true)) {
            q('UPDATE orders SET status = ?, paid_at = ?, status_changed_at = ?, stock_applied = 1 WHERE id = ?', ['paid', now(), now(), $cur['id']]);
            foreach (order_items($cur['id']) as $it) {
                q('UPDATE products SET stock = MAX(stock - ?, 0), sold_count = sold_count + ? WHERE id = ?', [$it['qty'], $it['qty'], $it['product_id']]);
            }
            $just = true;
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) {
        $pdo->exec('ROLLBACK');
        throw $ex;
    }
    return $just;
}

function gw_fail($pay, $order, $reason, $raw = '') {
    q('UPDATE gw_payments SET status = ?, raw = ? WHERE id = ?', ['failed', mb_substr((string)$raw, 0, 1500), $pay['id']]);
    if ($order['status'] === 'pending') q('UPDATE orders SET status = ? WHERE id = ?', ['failed', $order['id']]);
    return ['ok' => false, 'reason' => $reason, 'order' => order_by_id($order['id']), 'notify' => false];
}

/* بازگشت از ترب‌پی: POST transactionId, state, amount */
function finalize_torob(array $post) {
    $pay = q_one('SELECT * FROM gw_payments WHERE ref = ? AND gateway = ?', [(string)($post['transactionId'] ?? ''), 'torob']);
    if (!$pay) return ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
    $order = order_by_id($pay['order_id']);
    if (in_array($order['status'], ['paid', 'processing', 'shipped'], true)) return ['ok' => true, 'reason' => '', 'order' => $order, 'notify' => false];
    if (($post['state'] ?? '') !== 'OK') return gw_fail($pay, $order, 'failed', json_encode($post));
    try {
        list($ok, $why) = torob_confirm($pay['token'], $pay['amount_rial']);
    } catch (Throwable $ex) {
        log_error('torob confirm: ' . $ex->getMessage());
        return ['ok' => false, 'reason' => 'unverified', 'order' => $order, 'notify' => false];
    }
    if (!$ok) return gw_fail($pay, $order, 'failed', $why);
    $just = mark_paid($order['id']);
    $fresh = order_by_id($order['id']);
    if ($fresh['status'] === 'cancelled' || (!$just && !in_array($fresh['status'], ['paid', 'processing', 'shipped'], true))) {
        torob_revert($pay['token']);
        return gw_fail($pay, $fresh, 'failed', 'order not payable');
    }
    q('UPDATE gw_payments SET status = ?, verified_at = ? WHERE id = ?', ['paid', now(), $pay['id']]);
    try { torob_settle($pay['token']); } catch (Throwable $ex) { log_error('torob settle: ' . $ex->getMessage()); }
    return ['ok' => true, 'reason' => '', 'order' => $fresh, 'notify' => $just];
}

/* بازگشت از دیجی‌پی (POST با result, providerId, trackingCode, amount, type؛ در انصراف ممکن است GET خالی باشد) */
function finalize_digipay(array $post) {
    $ref = (string)($post['providerId'] ?? '');
    if ($ref === '') $ref = (string)($post['__ref'] ?? '');
    $pay = q_one('SELECT * FROM gw_payments WHERE ref = ? AND gateway = ?', [$ref, 'digipay']);
    if (!$pay) return ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
    $order = order_by_id($pay['order_id']);
    if (in_array($order['status'], ['paid', 'processing', 'shipped'], true)) return ['ok' => true, 'reason' => '', 'order' => $order, 'notify' => false];

    $tracking = (string)($post['trackingCode'] ?? '');
    if ($tracking === '') return gw_fail($pay, $order, 'cancelled', json_encode($post));          // انصراف
    if (strtoupper((string)($post['result'] ?? 'SUCCESS')) === 'FAILURE') return gw_fail($pay, $order, 'failed', json_encode($post));
    if ((int)($post['amount'] ?? 0) !== (int)$pay['amount_rial']) return gw_fail($pay, $order, 'failed', 'amount mismatch ' . json_encode($post));

    $type = (int)($post['type'] ?? 0);
    try {
        list($ok, $r) = digipay_verify($tracking, $pay['ref'], $type);
    } catch (Throwable $ex) {
        log_error('digipay verify: ' . $ex->getMessage());
        return ['ok' => false, 'reason' => 'unverified', 'order' => $order, 'notify' => false];
    }
    if (!$ok) return gw_fail($pay, $order, 'failed', $r['raw'] ?? '');
    if ((int)($r['data']['amount'] ?? 0) !== (int)$pay['amount_rial']) return gw_fail($pay, $order, 'failed', 'verify amount mismatch ' . ($r['raw'] ?? ''));
    $just = mark_paid($order['id']);
    q('UPDATE gw_payments SET status = ?, tracking = ?, ptype = ?, verified_at = ?, raw = ? WHERE id = ?',
      ['paid', $tracking, (string)$type, now(), mb_substr($r['raw'] ?? '', 0, 1500), $pay['id']]);
    return ['ok' => true, 'reason' => '', 'order' => order_by_id($order['id']), 'notify' => $just];
}

/* بازگشت وجه یا ثبت تحویل/* بازگشت وجه یا ثبت تحویل در درگاه‌های اقساطی هنگام تغییر وضعیت توسط ادمین */
function gateway_after_status(array $o, $new) {
    $gw = $o['gateway'] ?? 'zibal';
    try {
        if ($new === 'cancelled') {
            if ($gw === 'zibal') return ' بازگشت وجه درگاه زیبال را دستی از پنل زیبال انجام دهید.';
            $p = q_one('SELECT * FROM gw_payments WHERE order_id = ? AND gateway = ? AND status = ? ORDER BY id DESC LIMIT 1', [$o['id'], $gw, 'paid']);
            if (!$p) return '';
            if ($gw === 'torob') { $r = torob_cancel($p['token']); return $r['http'] === 200 ? ' لغو و بازگشت وجه در ترب‌پی انجام شد.' : ' لغو در ترب‌پی ناموفق بود؛ از پنل ترب‌پی پیگیری کنید.'; }
            if (!in_array((int)$p['ptype'], [5, 11, 13], true)) return ' برای این نوع پرداخت دیجی‌پی بازگشت وجه را با پشتیبانی دیجی‌پی هماهنگ کنید.';
            $r = digipay_refund($o, $p['tracking'], (int)$p['ptype']);
            return ($r['http'] === 200 && digipay_status($r) === 0) ? ' درخواست بازگشت وجه به دیجی‌پی ثبت شد (نتیجه نهایی را از پنل دیجی‌پی ببینید).' : ' بازگشت وجه در دیجی‌پی ثبت نشد؛ از پنل دیجی‌پی پیگیری کنید.';
        }
        if ($new === 'shipped' && $gw === 'digipay') {
            $p = q_one('SELECT * FROM gw_payments WHERE order_id = ? AND gateway = ? AND status = ? ORDER BY id DESC LIMIT 1', [$o['id'], 'digipay', 'paid']);
            if ($p && in_array((int)$p['ptype'], [5, 13], true)) {
                $r = digipay_deliver($o, $p['tracking'], (int)$p['ptype'], order_items($o['id']));
                return ($r['http'] === 200 && digipay_status($r) === 0) ? ' تحویل کالا در دیجی‌پی ثبت شد.' : ' ثبت تحویل در دیجی‌پی ناموفق بود؛ از پنل دیجی‌پی ثبت کنید.';
            }
        }
    } catch (Throwable $ex) {
        log_error('gateway_after_status: ' . $ex->getMessage());
        return ' ارتباط با درگاه برقرار نشد؛ از پنل درگاه پیگیری کنید.';
    }
    return '';
}

/* وضعیت عمومی برای فرانت */
function public_order_status(array $o) {
    if (in_array($o['status'], ['paid', 'processing', 'shipped'], true)) return 'paid';
    return $o['status'];
}

/* تغییر وضعیت توسط ادمین. خروجی: [ok, پیام] */
function change_order_status($orderId, $new) {
    if (!isset(ORDER_STATUSES[$new])) return [false, 'وضعیت نامعتبر است.'];
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $o = order_by_id($orderId);
        if (!$o) { $pdo->exec('ROLLBACK'); return [false, 'سفارش پیدا نشد.']; }
        $old = $o['status'];
        if ($old === $new) { $pdo->exec('ROLLBACK'); return [true, '']; }
        $wasPaid = !empty($o['paid_at']);
        if (!$wasPaid && $new !== 'cancelled') { $pdo->exec('ROLLBACK'); return [false, 'این سفارش هنوز پرداخت نشده است.']; }

        if ($new === 'cancelled' && (int)$o['stock_applied'] === 1) {
            foreach (order_items($o['id']) as $it) {
                q('UPDATE products SET stock = stock + ?, sold_count = MAX(sold_count - ?, 0) WHERE id = ?', [$it['qty'], $it['qty'], $it['product_id']]);
            }
            q('UPDATE orders SET stock_applied = 0 WHERE id = ?', [$o['id']]);
        }
        if ($old === 'cancelled' && $new !== 'cancelled' && $wasPaid && (int)$o['stock_applied'] === 0) {
            foreach (order_items($o['id']) as $it) {
                q('UPDATE products SET stock = MAX(stock - ?, 0), sold_count = sold_count + ? WHERE id = ?', [$it['qty'], $it['qty'], $it['product_id']]);
            }
            q('UPDATE orders SET stock_applied = 1 WHERE id = ?', [$o['id']]);
        }
        q('UPDATE orders SET status = ?, status_changed_at = ? WHERE id = ?', [$new, now(), $o['id']]);
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) {
        $pdo->exec('ROLLBACK');
        throw $ex;
    }
    $o = order_by_id($orderId);
    $sms = false; $extra = '';
    if (!empty($o['paid_at'])) { $extra = gateway_after_status($o, $new); $sms = notify_status($o, $new); }
    return [true, ($sms ? 'وضعیت تغییر کرد و پیامک ارسال شد.' : 'وضعیت تغییر کرد (پیامک ارسال نشد یا برای این وضعیت پیامکی ندارد).') . $extra];
}
