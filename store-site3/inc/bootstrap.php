<?php
/* هسته: تنظیمات، اتصال SQLite، ساخت خودکار جدول‌ها، ابزارهای عمومی */
define('ROOT', dirname(__DIR__));
$GLOBALS['CFG'] = require __DIR__ . '/config.php';

function cfg($key, $default = null) {
    $v = $GLOBALS['CFG'];
    foreach (explode('.', $key) as $p) {
        if (!is_array($v) || !array_key_exists($p, $v)) return $default;
        $v = $v[$p];
    }
    return $v;
}
date_default_timezone_set(cfg('timezone', 'Asia/Tehran'));
mb_internal_encoding('UTF-8');
if (cfg('debug')) { ini_set('display_errors', '1'); error_reporting(E_ALL); } else { ini_set('display_errors', '0'); }

const PROVINCES = ['تهران','اصفهان','خراسان رضوی','فارس','آذربایجان شرقی','آذربایجان غربی','همدان','گیلان','مازندران','البرز','خوزستان','کرمان','یزد','قم','مرکزی','کرمانشاه','لرستان','هرمزگان','سیستان و بلوچستان','گلستان','اردبیل','زنجان','سمنان','قزوین','کردستان','بوشهر','چهارمحال و بختیاری','کهگیلویه و بویراحمد','ایلام','خراسان شمالی','خراسان جنوبی'];

const ORDER_STATUSES = [
    'paid'       => 'تأیید شده',
    'processing' => 'در حال آماده‌سازی',
    'shipped'    => 'ارسال شده',
    'cancelled'  => 'لغو شده',
];

/* ---------- دیتابیس ---------- */
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . ROOT . '/data/store.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=8000; PRAGMA foreign_keys=ON;');
    $ver = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($ver < 1) migrate($pdo);
    if ($ver < 2) migrate2($pdo);
    if ($ver < 3) migrate3($pdo);
    if ($ver < 4) migrate4($pdo);
    return $pdo;
}

function q($sql, array $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function q_all($sql, array $params = []) { return q($sql, $params)->fetchAll(); }
function q_one($sql, array $params = []) { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function q_val($sql, array $params = []) { $v = q($sql, $params)->fetchColumn(); return $v === false ? null : $v; }

function migrate(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS categories (id TEXT PRIMARY KEY, name TEXT NOT NULL, icon TEXT NOT NULL DEFAULT 'box', hue INTEGER NOT NULL DEFAULT 220, sort INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS brands (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, sort INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS products (
      id INTEGER PRIMARY KEY AUTOINCREMENT, category_id TEXT NOT NULL, brand_id INTEGER, sku TEXT NOT NULL DEFAULT '',
      title TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', price INTEGER NOT NULL, discount_percent INTEGER NOT NULL DEFAULT 0,
      final_price INTEGER NOT NULL, stock INTEGER NOT NULL DEFAULT 0, weight INTEGER NOT NULL DEFAULT 0,
      sold_count INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL);
    CREATE INDEX IF NOT EXISTS idx_products_cat ON products(category_id);
    CREATE TABLE IF NOT EXISTS product_images (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, path TEXT NOT NULL, is_main INTEGER NOT NULL DEFAULT 0, sort INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS idx_pimg ON product_images(product_id);
    CREATE TABLE IF NOT EXISTS product_specs (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, label TEXT NOT NULL, value TEXT NOT NULL, sort INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS idx_pspec ON product_specs(product_id);
    CREATE TABLE IF NOT EXISTS slides (id INTEGER PRIMARY KEY AUTOINCREMENT, image TEXT NOT NULL, title TEXT NOT NULL DEFAULT '', link TEXT NOT NULL DEFAULT '', sort INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1);
    CREATE TABLE IF NOT EXISTS shipping_methods (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, cost INTEGER, note TEXT NOT NULL DEFAULT '', is_active INTEGER NOT NULL DEFAULT 1, sort INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS orders (
      id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, phone TEXT NOT NULL, province TEXT NOT NULL,
      city TEXT NOT NULL, address TEXT NOT NULL, postal TEXT NOT NULL, note TEXT NOT NULL DEFAULT '',
      goods_total INTEGER NOT NULL, vat_percent INTEGER NOT NULL DEFAULT 0, vat_amount INTEGER NOT NULL DEFAULT 0,
      shipping_name TEXT NOT NULL DEFAULT '', shipping_cost INTEGER NOT NULL DEFAULT 0, shipping_cod INTEGER NOT NULL DEFAULT 0,
      payable INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending', stock_applied INTEGER NOT NULL DEFAULT 0,
      ip TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, paid_at TEXT, status_changed_at TEXT);
    CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status);
    CREATE TABLE IF NOT EXISTS order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, product_id INTEGER NOT NULL, title TEXT NOT NULL, unit_price INTEGER NOT NULL, qty INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS idx_oitems ON order_items(order_id);
    CREATE TABLE IF NOT EXISTS payments (
      id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, track_id INTEGER NOT NULL UNIQUE, amount_rial INTEGER NOT NULL,
      status TEXT NOT NULL DEFAULT 'pending', ref_id TEXT, card TEXT, raw TEXT, created_at TEXT NOT NULL, verified_at TEXT);
    CREATE TABLE IF NOT EXISTS sms_log (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, pattern INTEGER NOT NULL, mobile TEXT NOT NULL, ok INTEGER NOT NULL DEFAULT 0, response TEXT, created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS admins (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, ip TEXT NOT NULL, created_at TEXT NOT NULL);
    ");

    $now = date('Y-m-d H:i:s');
    $defaults = [
        'store_name' => 'تجهیزات پزشکی حکیم', 'store_tagline' => 'فروشگاه تخصصی تجهیزات پزشکی', 'logo' => '',
        'vat_percent' => '10',
        'phone' => '', 'email' => '', 'address' => '', 'work_hours' => '', 'contact_text' => '',
        'footer_text' => 'فروشگاه اینترنتی تجهیزات پزشکی با تمرکز بر کالای اصل و قیمت شفاف.',
        'copyright' => 'تمام حقوق این فروشگاه محفوظ است.',
        'seo_title' => '', 'seo_description' => '',
    ];
    $ins = $pdo->prepare('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach ($defaults as $k => $v) $ins->execute([$k, $v]);

    $pdo->prepare('INSERT OR IGNORE INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)')
        ->execute([cfg('admin.username', 'admin'), password_hash((string)cfg('admin.password', '2585'), PASSWORD_DEFAULT), $now]);

    $pdo->prepare('INSERT INTO shipping_methods (name, cost, note, is_active, sort) VALUES (?, ?, ?, 1, ?)')
        ->execute(['پست پیشتاز', 120000, 'مدت ارسال ۳ تا ۵ روز کاری', 1]);
    $pdo->prepare('INSERT INTO shipping_methods (name, cost, note, is_active, sort) VALUES (?, NULL, ?, 1, ?)')
        ->execute(['باربری / تیپاکس (پس‌کرایه)', 'کرایه هنگام تحویل پرداخت می‌شود', 2]);

    $seedFile = __DIR__ . '/seed.json';
    if (is_file($seedFile)) {
        $seed = json_decode(file_get_contents($seedFile), true);
        $ci = $pdo->prepare('INSERT OR IGNORE INTO categories (id, name, icon, hue, sort) VALUES (?, ?, ?, ?, ?)');
        foreach ($seed['categories'] as $c) $ci->execute([$c['id'], $c['name'], $c['icon'], $c['hue'], $c['sort']]);
        $bi = $pdo->prepare('INSERT OR IGNORE INTO brands (name, sort) VALUES (?, ?)');
        foreach ($seed['brands'] as $i => $b) $bi->execute([$b, $i + 1]);
        if (cfg('seed_demo_products')) {
            $pi = $pdo->prepare('INSERT INTO products (category_id, brand_id, sku, title, description, price, discount_percent, final_price, stock, weight, sold_count, is_active, created_at) VALUES (?, (SELECT id FROM brands WHERE name = ?), ?, ?, ?, ?, ?, ?, ?, 0, ?, 1, ?)');
            $si = $pdo->prepare('INSERT INTO product_specs (product_id, label, value, sort) VALUES (?, ?, ?, ?)');
            foreach ($seed['products'] as $i => $p) {
                $disc = ($p['price'] > $p['final']) ? (int)round(100 - $p['final'] * 100 / $p['price']) : 0;
                $pi->execute([$p['cat'], $p['brand'], 'P' . (1001 + $i), $p['title'], $p['desc'], $p['price'], $disc, $p['final'], $p['stock'], $p['sold'], $now]);
                $pid = (int)$pdo->lastInsertId();
                $n = 0;
                foreach ((array)$p['specs'] as $l => $v) $si->execute([$pid, $l, $v, ++$n]);
            }
        }
    }
    $pdo->exec('PRAGMA user_version = 1');
}


/* مرحله ۲: قیمت خرید، حسابداری، درگاه‌های اقساطی، بازدید */
function migrate2(PDO $pdo) {
    $cols = function ($table) use ($pdo) { $o = []; foreach ($pdo->query("PRAGMA table_info($table)") as $c) $o[] = $c['name']; return $o; };
    $add = function ($table, $col, $def) use ($pdo, $cols) { if (!in_array($col, $cols($table), true)) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def"); };
    $add('products', 'buy_price', 'INTEGER NOT NULL DEFAULT 0');
    $add('order_items', 'cost_price', 'INTEGER NOT NULL DEFAULT 0');
    $add('orders', 'gateway', "TEXT NOT NULL DEFAULT 'zibal'");
    $add('orders', 'commission_percent', 'REAL NOT NULL DEFAULT 0');
    $add('orders', 'commission_amount', 'INTEGER NOT NULL DEFAULT 0');
    $add('orders', 'acc_hidden', 'INTEGER NOT NULL DEFAULT 0');
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS gw_payments (
      id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NOT NULL, gateway TEXT NOT NULL, ref TEXT NOT NULL UNIQUE,
      token TEXT, tracking TEXT, ptype TEXT, amount_rial INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending',
      raw TEXT, created_at TEXT NOT NULL, verified_at TEXT);
    CREATE TABLE IF NOT EXISTS purchases (
      id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, title TEXT NOT NULL, qty INTEGER NOT NULL, unit_cost INTEGER NOT NULL,
      total INTEGER NOT NULL, note TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS manual_sales (
      id INTEGER PRIMARY KEY AUTOINCREMENT, platform TEXT NOT NULL, pay_method TEXT NOT NULL DEFAULT '', ref_code TEXT NOT NULL DEFAULT '',
      buyer_name TEXT NOT NULL DEFAULT '', phone TEXT NOT NULL DEFAULT '', address TEXT NOT NULL DEFAULT '',
      goods_total INTEGER NOT NULL DEFAULT 0, vat_amount INTEGER NOT NULL DEFAULT 0, shipping_name TEXT NOT NULL DEFAULT '',
      shipping_cost INTEGER NOT NULL DEFAULT 0, commission_amount INTEGER NOT NULL DEFAULT 0, commission_by TEXT NOT NULL DEFAULT 'seller',
      final_amount INTEGER NOT NULL DEFAULT 0, cost_total INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '',
      stock_applied INTEGER NOT NULL DEFAULT 0, sold_at TEXT NOT NULL, created_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS manual_sale_items (
      id INTEGER PRIMARY KEY AUTOINCREMENT, sale_id INTEGER NOT NULL, product_id INTEGER, title TEXT NOT NULL,
      qty INTEGER NOT NULL, unit_price INTEGER NOT NULL, cost_price INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS idx_msi ON manual_sale_items(sale_id);
    CREATE TABLE IF NOT EXISTS visits_daily (day TEXT PRIMARY KEY, views INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS visitors (vid TEXT NOT NULL, day TEXT NOT NULL, PRIMARY KEY (vid, day));
    ");
    $ins = $pdo->prepare('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach (['logo_height' => '48', 'favicon' => '', 'gw_zibal_enabled' => '1', 'gw_torob_enabled' => '0', 'gw_digipay_enabled' => '0',
              'gw_torob_percent' => '9', 'gw_digipay_percent' => '9'] as $k => $v) $ins->execute([$k, $v]);
    // اگر قبلاً با نام قدیمی ساخته شده بود
    $pdo->exec("UPDATE settings SET v = 'تجهیزات پزشکی حکیم' WHERE k = 'store_name' AND v = 'ایران‌کالا'");
    $pdo->exec("UPDATE settings SET v = 'فروشگاه تخصصی تجهیزات پزشکی' WHERE k = 'store_tagline' AND v = 'بازار آنلاین کالای ایرانی'");
    $pdo->exec('PRAGMA user_version = 2');
}

/* مرحله ۳: تخفیف کلی و افزایش قیمت (قیمت پایه و تخفیف اختصاصی هر کالا جدا نگه داشته می‌شود) */
function migrate3(PDO $pdo) {
    $cols = []; foreach ($pdo->query('PRAGMA table_info(products)') as $c) $cols[] = $c['name'];
    if (!in_array('base_price', $cols, true)) { $pdo->exec('ALTER TABLE products ADD COLUMN base_price INTEGER NOT NULL DEFAULT 0'); $pdo->exec('UPDATE products SET base_price = price'); }
    if (!in_array('own_discount', $cols, true)) { $pdo->exec('ALTER TABLE products ADD COLUMN own_discount REAL NOT NULL DEFAULT 0'); $pdo->exec('UPDATE products SET own_discount = discount_percent'); }
    $ins = $pdo->prepare('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)');
    $ins->execute(['global_discount', '0']); $ins->execute(['price_increase', '0']);
    $pdo->exec('PRAGMA user_version = 3');
}

/* مرحله ۴: لاگ خطاهای درگاه‌ها (برای دیدن در پنل، بدون نیاز به لاگ سرور) */
function migrate4(PDO $pdo) {
    $pdo->exec('CREATE TABLE IF NOT EXISTS gw_log (id INTEGER PRIMARY KEY AUTOINCREMENT, gateway TEXT NOT NULL, action TEXT NOT NULL, http INTEGER NOT NULL DEFAULT 0, response TEXT, created_at TEXT NOT NULL)');
    $pdo->exec('PRAGMA user_version = 4');
}
function gw_log($gateway, $action, $http, $response) {
    try {
        q('INSERT INTO gw_log (gateway, action, http, response, created_at) VALUES (?, ?, ?, ?, ?)', [$gateway, $action, (int)$http, mb_substr((string)$response, 0, 900), now()]);
        q('DELETE FROM gw_log WHERE id NOT IN (SELECT id FROM gw_log ORDER BY id DESC LIMIT 100)');
    } catch (Throwable $ex) { log_error('gw_log: ' . $ex->getMessage()); }
}

/* قیمت‌گذاری یک کالا از روی قیمت پایه، درصد افزایش و تخفیف.
   قیمت اصلی = پایه × (۱ + افزایش)؛ تخفیف = تخفیف کلی (اگر فعال) وگرنه تخفیف خود کالا؛ نهایی = اصلی × (۱ − تخفیف) */
function price_calc($base, $own, $gd, $pi) {
    $price = (int)round($base * (1 + $pi / 100));
    $disc = $gd > 0 ? $gd : $own;
    return [$price, $disc, (int)round($price * (100 - $disc) / 100)];
}
function reprice_all() {
    $gd = (float)setting('global_discount', '0'); $pi = (float)setting('price_increase', '0');
    $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
    try {
        foreach (q_all('SELECT id, base_price, own_discount FROM products') as $r) {
            list($price, $disc, $final) = price_calc((int)$r['base_price'], (float)$r['own_discount'], $gd, $pi);
            q('UPDATE products SET price = ?, discount_percent = ?, final_price = ? WHERE id = ?', [$price, $disc, $final, $r['id']]);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) { $pdo->exec('ROLLBACK'); throw $ex; }
}

/* ---------- تنظیمات ---------- */
function settings_all($refresh = false) {
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (q_all('SELECT k, v FROM settings') as $r) $cache[$r['k']] = (string)$r['v'];
    }
    return $cache;
}
function setting($k, $default = '') { $s = settings_all(); return isset($s[$k]) && $s[$k] !== '' ? $s[$k] : $default; }
function save_setting($k, $v) {
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, (string)$v]);
    settings_all(true);
}

/* ---------- ابزارهای عمومی ---------- */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now() { return date('Y-m-d H:i:s'); }
function site_url() {
    $u = rtrim((string)cfg('site_url', ''), '/');
    if ($u === '' || strpos($u, 'example.ir') !== false) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $u = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return $u;
}
function client_ip() { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function en_digits($s) {
    return strtr((string)$s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
}
function fa_digits($s) { return strtr((string)$s, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']); }
function money($n) { return fa_digits(number_format((int)$n)); }
function slugify($t) {
    $t = preg_replace('/[^\x{0600}-\x{06FF}a-zA-Z0-9\s-]+/u', '', (string)$t);
    $t = preg_replace('/\s+/u', '-', trim($t));
    return mb_substr($t, 0, 60);
}
function g2j($gy, $gm, $gd) {
    $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + (int)(($gy2 + 3) / 4) - (int)(($gy2 + 99) / 100) + (int)(($gy2 + 399) / 400) + $gd + $gdm[$gm - 1];
    $jy = -1595 + (33 * (int)($days / 12053)); $days %= 12053;
    $jy += 4 * (int)($days / 1461); $days %= 1461;
    if ($days > 365) { $jy += (int)(($days - 1) / 365); $days = ($days - 1) % 365; }
    if ($days < 186) { $jm = 1 + (int)($days / 31); $jd = 1 + ($days % 31); }
    else { $jm = 7 + (int)(($days - 186) / 30); $jd = 1 + (($days - 186) % 30); }
    return [$jy, $jm, $jd];
}
function jdate($datetime) {
    if (!$datetime) return '—';
    $ts = strtotime($datetime);
    if (!$ts) return '—';
    list($y, $m, $d) = g2j((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
    return fa_digits(sprintf('%04d/%02d/%02d %s', $y, $m, $d, date('H:i', $ts)));
}
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function log_error($msg) { error_log('[store] ' . $msg); }
function finish_response() {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
}

/* ---------- محصولات (برای API و صفحه‌های سئو) ---------- */
function upload_url($path) { return $path ? $path : ''; }

function load_products($onlyActive = true, $ids = null) {
    $where = $onlyActive ? 'WHERE p.is_active = 1' : 'WHERE 1=1';
    $params = [];
    if ($ids) { $where .= ' AND p.id IN (' . implode(',', array_map('intval', $ids)) . ')'; }
    $rows = q_all("SELECT p.*, b.name AS brand FROM products p LEFT JOIN brands b ON b.id = p.brand_id $where ORDER BY p.sold_count DESC, p.id DESC", $params);
    if (!$rows) return [];
    $imgs = []; $specs = [];
    foreach (q_all('SELECT product_id, path, is_main FROM product_images ORDER BY is_main DESC, sort ASC, id ASC') as $i) $imgs[$i['product_id']][] = $i['path'];
    foreach (q_all('SELECT product_id, label, value FROM product_specs ORDER BY sort ASC, id ASC') as $s) $specs[$s['product_id']][$s['label']] = $s['value'];
    $out = [];
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        $list = $imgs[$id] ?? [];
        $out[] = [
            'id' => $id, 'cat' => $r['category_id'], 'brand' => (string)$r['brand'], 'sku' => $r['sku'],
            'title' => $r['title'], 'desc' => $r['description'],
            'price' => (int)$r['final_price'], 'old' => ((int)$r['discount_percent'] > 0 ? (int)$r['price'] : 0),
            'stock' => (int)$r['stock'], 'weight' => (int)$r['weight'],
            'image' => $list[0] ?? '', 'images' => $list,
            'specs' => (object)($specs[$id] ?? []),
        ];
        // تعداد فروش عمداً در خروجی نیست؛ فقط ترتیب لیست (پرفروش‌ترین اول) آن را نشان می‌دهد.
    }
    return $out;
}

/* درگاه‌های پرداخت: نام، فعال بودن، کارمزد. درگاه اقساطی بدون اطلاعات اتصال در config نمایش داده نمی‌شود. */
function gateway_defs() {
    return [
        'zibal'   => ['name' => 'پرداخت آنلاین', 'desc' => 'پرداخت امن با تمام کارت‌های بانکی', 'installment' => false],
        'torob'   => ['name' => 'پرداخت اقساطی ترب‌پی', 'desc' => 'خرید اعتباری و اقساطی با ترب‌پی', 'installment' => true],
        'digipay' => ['name' => 'پرداخت اقساطی دیجی‌پی', 'desc' => 'خرید اعتباری و اقساطی با دیجی‌پی', 'installment' => true],
    ];
}
function gateway_configured($id) {
    if ($id === 'zibal') return (string)cfg('zibal.merchant') !== '';
    $key = $id === 'torob' ? 'torobpay' : 'digipay';
    foreach (['client_id', 'client_secret', 'username', 'password'] as $f) if ((string)cfg($key . '.' . $f) === '') return false;
    return true;
}
function gateway_enabled($id) { return setting('gw_' . $id . '_enabled', $id === 'zibal' ? '1' : '0') === '1'; }
function gateway_percent($id) { return gateway_defs()[$id]['installment'] ? (float)setting('gw_' . $id . '_percent', '9') : 0.0; }
function active_gateways() {
    $out = [];
    foreach (gateway_defs() as $id => $d) {
        if (!gateway_enabled($id) || !gateway_configured($id)) continue;
        $out[] = ['id' => $id, 'name' => $d['name'], 'desc' => $d['desc'], 'installment' => $d['installment'],
                  'percent' => gateway_percent($id), 'tag' => $d['installment'] ? 'خرید ۴ قسطه' : ''];
    }
    if (!$out) { $d = gateway_defs()['zibal']; $out[] = ['id' => 'zibal', 'name' => $d['name'], 'desc' => $d['desc'], 'installment' => false, 'percent' => 0.0, 'tag' => '']; }
    return $out;
}

function public_settings() {
    $methods = [];
    foreach (q_all('SELECT id, name, cost, note, is_active FROM shipping_methods ORDER BY sort ASC, id ASC') as $m) {
        $methods[] = ['id' => (int)$m['id'], 'name' => $m['name'], 'cost' => $m['cost'] === null ? null : (int)$m['cost'],
                      'note' => $m['note'], 'active' => (bool)$m['is_active']];
    }
    return [
        'brand' => setting('store_name', 'تجهیزات پزشکی حکیم'), 'tagline' => setting('store_tagline'), 'logo' => setting('logo'),
        'logo_height' => (int)setting('logo_height', '48'), 'favicon' => setting('favicon'), 'gateways' => active_gateways(),
        'vat_percent' => (int)setting('vat_percent', '10'),
        'phone' => setting('phone'), 'email' => setting('email'), 'address' => setting('address'),
        'work_hours' => setting('work_hours'), 'contact_text' => setting('contact_text'),
        'footer_text' => setting('footer_text'), 'copyright' => setting('copyright'),
        'shipping_methods' => $methods,
    ];
}

function bootstrap_payload() {
    $cats = q_all('SELECT id, name, icon, hue FROM categories ORDER BY sort ASC, name ASC');
    foreach ($cats as &$c) $c['hue'] = (int)$c['hue'];
    $slides = q_all('SELECT image, title, link FROM slides WHERE is_active = 1 ORDER BY sort ASC, id ASC');
    return ['categories' => $cats, 'products' => load_products(true), 'slides' => $slides, 'settings' => public_settings()];
}
