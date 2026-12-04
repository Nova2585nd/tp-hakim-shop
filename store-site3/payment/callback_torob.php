<?php
/* بازگشت از ترب‌پی (POST): transactionId, state=OK|FAILED, amount */
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';

$in = $_POST ?: $_GET;
$result = ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
try { $result = finalize_torob($in); } catch (Throwable $ex) { log_error('callback_torob: ' . $ex->getMessage()); $result['reason'] = 'unverified'; }

$code = $result['order']['code'] ?? '';
$base = site_url();
$url = $result['ok'] ? $base . '/success?code=' . rawurlencode($code)
                     : $base . '/failed?code=' . rawurlencode($code) . '&reason=' . rawurlencode($result['reason'] ?: 'failed');
header('Location: ' . $url, true, 303);
finish_response();
if (!empty($result['notify']) && $result['order']) { try { notify_paid($result['order']); } catch (Throwable $ex) { log_error('notify: ' . $ex->getMessage()); } }
