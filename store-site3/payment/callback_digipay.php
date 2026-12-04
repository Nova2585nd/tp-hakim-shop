<?php
/* بازگشت از دیجی‌پی (POST): result=SUCCESS|FAILURE, providerId, trackingCode, amount, type, isCredit */
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';

$in = $_POST ?: [];
$in['__ref'] = (string)($_GET['r'] ?? '');   // شناسه خرید برای بازگشت خالی (انصراف)
if (!$in['__ref'] && !empty($_GET['providerId'])) $in = $_GET + $in;
$result = ['ok' => false, 'reason' => 'failed', 'order' => null, 'notify' => false];
try { $result = finalize_digipay($in); } catch (Throwable $ex) { log_error('callback_digipay: ' . $ex->getMessage()); $result['reason'] = 'unverified'; }

$code = $result['order']['code'] ?? '';
$base = site_url();
$url = $result['ok'] ? $base . '/success?code=' . rawurlencode($code)
                     : $base . '/failed?code=' . rawurlencode($code) . '&reason=' . rawurlencode($result['reason'] ?: 'failed');
header('Location: ' . $url, true, 303);
finish_response();
if (!empty($result['notify']) && $result['order']) { try { notify_paid($result['order']); } catch (Throwable $ex) { log_error('notify: ' . $ex->getMessage()); } }
