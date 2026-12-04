<?php
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/orders.php';
require __DIR__ . '/../inc/admin.php';
require __DIR__ . '/../inc/accounting.php';
require __DIR__ . '/../inc/visits.php';

header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
$p = $_GET['p'] ?? 'dashboard';

if ($p === 'logout') { $_SESSION = []; session_destroy(); redirect('/admin/?p=login'); }
if ($p === 'login') { require __DIR__ . '/pages/login.php'; exit; }
require_admin();

try {
    switch ($p) {
        case 'order_status':   // تغییر وضعیت (AJAX)
            csrf_check();
            list($ok, $msg) = change_order_status((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''));
            $o = order_by_id((int)($_POST['id'] ?? 0));
            json_out(['ok' => $ok, 'msg' => $msg, 'status' => $o ? $o['status'] : null]);
        case 'export_new':     // دانلود سفارش‌های جدید (تأیید شده) به‌صورت JSON
            $out = [];
            foreach (q_all("SELECT * FROM orders WHERE status = 'paid' ORDER BY id DESC") as $o) {
                $items = [];
                foreach (order_items($o['id']) as $it) $items[] = ['product_id' => (int)$it['product_id'], 'title' => $it['title'], 'unit_price' => (int)$it['unit_price'], 'qty' => (int)$it['qty']];
                $out[] = ['code' => $o['code'], 'created_at' => $o['created_at'], 'paid_at' => $o['paid_at'],
                    'customer' => ['name' => $o['name'], 'phone' => $o['phone'], 'province' => $o['province'], 'city' => $o['city'], 'address' => $o['address'], 'postal' => $o['postal']],
                    'note' => $o['note'], 'items' => $items,
                    'goods_total' => (int)$o['goods_total'], 'vat_percent' => (int)$o['vat_percent'], 'vat_amount' => (int)$o['vat_amount'],
                    'shipping' => ['method' => $o['shipping_name'], 'cost' => (int)$o['shipping_cost'], 'pay_on_delivery' => (bool)$o['shipping_cod']],
                    'payment' => ['gateway' => $o['gateway'], 'commission_percent' => (float)$o['commission_percent'], 'commission_amount' => (int)$o['commission_amount']],
                    'payable' => (int)$o['payable']];
            }
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="new-orders-' . date('Ymd-His') . '.json"');
            echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            exit;
        case 'dashboard': case 'orders': case 'products': case 'product': case 'settings': case 'accounting': case 'sales':
            require __DIR__ . '/pages/' . $p . '.php';
            exit;
        default:
            redirect(admin_url('dashboard'));
    }
} catch (Throwable $ex) {
    log_error('admin: ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    flash('خطا: ' . (cfg('debug') ? $ex->getMessage() : 'عملیات انجام نشد.'), 'err');
    redirect(admin_url('dashboard'));
}
