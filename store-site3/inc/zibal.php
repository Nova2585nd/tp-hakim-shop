<?php
/* درگاه پرداخت زیبال: https://gateway.zibal.ir  (مبلغ‌ها به ریال) */
function zibal_post($path, array $body) {
    $ch = curl_init('https://gateway.zibal.ir' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['result' => -1, 'message' => 'curl: ' . $err, '_net' => true];
    $data = json_decode($raw, true);
    if (!is_array($data)) return ['result' => -1, 'message' => 'پاسخ نامعتبر', '_net' => true];
    return $data;
}

function zibal_request($amountRial, $orderId, $mobile, $description) {
    return zibal_post('/v1/request', [
        'merchant'    => cfg('zibal.merchant'),
        'amount'      => (int)$amountRial,
        'callbackUrl' => site_url() . '/payment/callback.php',
        'orderId'     => (string)$orderId,
        'mobile'      => (string)$mobile,
        'description' => $description,
    ]);
}

function zibal_verify($trackId) {
    return zibal_post('/v1/verify', ['merchant' => cfg('zibal.merchant'), 'trackId' => (int)$trackId]);
}
