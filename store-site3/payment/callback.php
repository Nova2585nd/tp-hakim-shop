<?php
/* بازگشت از درگاه زیبال: ?trackId=..&success=1&status=2&orderId=.. */
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';

$trackId = (int)($_GET['trackId'] ?? 0);
$result = ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
try {
    if ($trackId > 0) $result = finalize_payment($trackId, $_GET);
} catch (Throwable $ex) {
    log_error('callback: ' . $ex->getMessage());
    $result['reason'] = 'unverified';
}

$code = $result['order']['code'] ?? preg_replace('/\D/', '', (string)($_GET['orderId'] ?? ''));
$base = site_url();
$url = $result['ok']
    ? $base . '/success?code=' . rawurlencode($code)
    : $base . '/failed?code=' . rawurlencode($code) . '&reason=' . rawurlencode($result['reason'] ?: 'failed');

header('Location: ' . $url, true, 302);
finish_response();

// پیامک‌ها بعد از ریدایرکت ارسال می‌شوند تا کاربر منتظر نماند
if (!empty($result['notify']) && $result['order']) {
    try { notify_paid($result['order']); } catch (Throwable $ex) { log_error('notify: ' . $ex->getMessage()); }
}
