<?php
/* پیامک الگویی لیمو اس‌ام‌اس */
function limo_send($patternKey, array $tokens, $mobile, $orderId = null) {
    $otpId = (int)cfg('limo.patterns.' . $patternKey, 0);
    $mobile = en_digits($mobile);
    if (!$otpId || !preg_match('/^09\d{9}$/', $mobile)) return false;

    $ch = curl_init(cfg('limo.url'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['OtpId' => (string)$otpId, 'ReplaceToken' => array_values($tokens), 'MobileNumber' => $mobile], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'ApiKey:' . cfg('limo.api_key')],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    // پاسخ لیمو معمولاً شامل Success یا success است؛ اگر نبود، کد HTTP ملاک است.
    $ok = $http >= 200 && $http < 300;
    if (is_array($data)) {
        foreach (['Success', 'success', 'IsSuccess'] as $k) { if (array_key_exists($k, $data)) { $ok = (bool)$data[$k]; break; } }
    }
    q('INSERT INTO sms_log (order_id, pattern, mobile, ok, response, created_at) VALUES (?, ?, ?, ?, ?, ?)',
      [$orderId, $otpId, $mobile, $ok ? 1 : 0, mb_substr(($err ? 'ERR ' . $err . ' ' : '') . 'HTTP ' . $http . ' ' . (string)$raw, 0, 500), now()]);
    if (!$ok) log_error('SMS failed pattern ' . $otpId . ' ' . $raw);
    return $ok;
}

function sms_amount($n) { return number_format((int)$n) . ' تومان'; }

/* پیامک «تأیید سفارش» به مشتری + پیامک «سفارش جدید» به ادمین‌ها */
function notify_paid(array $o) {
    limo_send('paid', [$o['name'], $o['code'], sms_amount($o['payable'])], $o['phone'], $o['id']);
    foreach ((array)cfg('admin_mobiles', []) as $m) {
        if ($m) limo_send('admin', [$o['code']], $m, $o['id']);
    }
}

/* پیامک تغییر وضعیت: processing / shipped / cancelled */
function notify_status(array $o, $status) {
    if ($status === 'processing') return limo_send('processing', [$o['name'], $o['code']], $o['phone'], $o['id']);
    if ($status === 'cancelled')  return limo_send('cancelled', [$o['code']], $o['phone'], $o['id']);
    if ($status === 'shipped') {
        $vals = ['name' => $o['name'], 'code' => $o['code'], 'method' => $o['shipping_name'], 'amount' => sms_amount($o['payable']), '' => ''];
        $tokens = [];
        foreach ((array)cfg('limo.shipped_tokens', []) as $key) $tokens[] = $vals[$key] ?? '';
        return limo_send('shipped', $tokens, $o['phone'], $o['id']);
    }
    return false;
}
