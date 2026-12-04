<?php
/* ابزارهای پنل مدیریت: نشست، CSRF، آپلود، قالب صفحه */
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
    session_name('store_admin');
    session_start();
}

function admin_url($p, array $extra = []) { return '/admin/?' . http_build_query(['p' => $p] + $extra); }
function redirect($url) { header('Location: ' . $url); exit; }
function flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function is_admin() { return !empty($_SESSION['admin_id']); }
function require_admin() { if (!is_admin()) redirect(admin_url('login')); }
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(csrf_token(), (string)$t)) { http_response_code(419); exit('نشست منقضی شده؛ صفحه را دوباره باز کنید.'); }
}

/* ---------- آپلود تصویر ---------- */
function upload_one(array $f, $dir) {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('آپلود فایل انجام نشد.');
    if ($f['size'] > 4 * 1024 * 1024) throw new RuntimeException('حجم هر تصویر حداکثر ۴ مگابایت است.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) throw new RuntimeException('فقط تصویر JPG، PNG یا WebP مجاز است.');
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = ROOT . '/uploads/' . $dir . '/' . $name;
    if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('ذخیره تصویر ممکن نشد (دسترسی پوشه uploads را بررسی کنید).');
    return '/uploads/' . $dir . '/' . $name;
}
function upload_many($field, $dir) {
    $out = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return $out;
    foreach ($_FILES[$field]['name'] as $i => $_) {
        $p = upload_one(['name' => $_FILES[$field]['name'][$i], 'tmp_name' => $_FILES[$field]['tmp_name'][$i], 'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i]], $dir);
        if ($p) $out[] = $p;
    }
    return $out;
}
function delete_upload($path) {
    if (strpos((string)$path, '/uploads/') !== 0) return;
    $full = realpath(ROOT . $path);
    if ($full && strpos($full, realpath(ROOT . '/uploads')) === 0 && is_file($full)) @unlink($full);
}

/* ---------- قالب صفحه ---------- */
function admin_header($title, $active = '') {
    $nav = ['dashboard' => 'داشبورد', 'orders' => 'سفارش‌ها', 'products' => 'محصولات', 'accounting' => 'حسابداری', 'sales' => 'فروش و سود', 'settings' => 'تنظیمات'];
    $f = flash();
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    echo '<title>' . e($title) . ' | پنل مدیریت</title><style>' . admin_css() . '</style></head><body>';
    echo '<header class="top"><b>پنل مدیریت — ' . e(setting('store_name')) . '</b><nav>';
    foreach ($nav as $k => $v) echo '<a class="' . ($active === $k ? 'on' : '') . '" href="' . e(admin_url($k)) . '">' . $v . '</a>';
    echo '<a href="/" target="_blank">مشاهده سایت</a><a href="' . e(admin_url('logout')) . '">خروج</a></nav></header><main>';
    if ($f) echo '<div class="flash ' . e($f[1]) . '">' . e($f[0]) . '</div>';
}
function admin_footer() { echo '</main></body></html>'; }

function admin_css() {
    return <<<'CSS'
*{box-sizing:border-box}body{margin:0;font:14px/1.7 Tahoma,"Segoe UI",sans-serif;background:#f3f5fa;color:#1b2340}
a{color:#1c3a8a;text-decoration:none}.top{background:#0f1d4a;color:#fff;padding:12px 20px;display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.top nav{display:flex;gap:6px;margin-inline-start:auto;flex-wrap:wrap}.top nav a{color:#cfd8ff;padding:6px 12px;border-radius:8px}.top nav a.on,.top nav a:hover{background:#243a8a;color:#fff}
main{max-width:1000px;margin:20px auto;padding:0 14px}h1{font-size:20px;margin:0 0 14px}h2{font-size:16px;margin:22px 0 10px}
.flash{padding:10px 14px;border-radius:10px;margin-bottom:14px}.flash.ok{background:#e3f6ea;color:#14532d}.flash.err{background:#fde8e8;color:#8a1c1c}
.bar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px}.bar form{display:flex;gap:8px;flex-wrap:wrap}
input,select,textarea{font:inherit;padding:8px 10px;border:1px solid #cdd4ea;border-radius:8px;background:#fff;max-width:100%}textarea{width:100%;min-height:90px}
input[type=text],input[type=number],input[type=password],input[type=tel],input[type=url],select{min-width:0}
.btn{display:inline-block;border:0;border-radius:8px;padding:8px 16px;background:#1c3a8a;color:#fff;cursor:pointer;font:inherit}.btn.gray{background:#e5e9f5;color:#1b2340}.btn.red{background:#b4233c}.btn.sm{padding:4px 10px;font-size:12.5px}
.box{background:#fff;border:1px solid #dfe4f2;border-radius:12px;margin-bottom:10px;overflow:hidden}
.box-head{display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:12px 14px;cursor:pointer}.box-head:hover{background:#fafbff}
.box-body{display:none;padding:14px;border-top:1px solid #edf0f8;background:#fcfdff}.box.open .box-body{display:block}
.grow{flex:1;min-width:150px}.muted{color:#6b7597;font-size:12.5px}.tag{display:inline-block;padding:2px 10px;border-radius:99px;font-size:12px;background:#e5e9f5}
.tag.new{background:#fff1c9;color:#7a5200;font-weight:bold}.tag.paid{background:#dde9ff}.tag.processing{background:#e7defa}.tag.shipped{background:#d9f3e3}.tag.cancelled{background:#fbdcdc;color:#8a1c1c}.tag.off{background:#eee;color:#777}
.steps{display:flex;gap:4px;align-items:center}.steps i{width:26px;height:6px;border-radius:4px;background:#dde2f0;display:block}.steps i.on{background:#1c3a8a}
.box[data-status=cancelled] .steps i{background:#e9b9b9}.thumb{width:54px;height:54px;border-radius:8px;object-fit:cover;background:#eef1fa;flex-shrink:0}
table{border-collapse:collapse;width:100%;margin:8px 0}th,td{padding:6px 8px;border-bottom:1px solid #edf0f8;text-align:right;font-size:13px}th{background:#f5f7fd;width:30%}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.field label{display:block;font-size:12.5px;color:#46507a;margin-bottom:3px}.field input,.field select{width:100%}
.card{background:#fff;border:1px solid #dfe4f2;border-radius:12px;padding:16px;margin-bottom:14px}.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}.tabs a{padding:7px 14px;border-radius:99px;background:#e5e9f5}.tabs a.on{background:#1c3a8a;color:#fff}
.imgs{display:flex;gap:10px;flex-wrap:wrap}.imgs figure{margin:0;border:1px solid #dfe4f2;border-radius:10px;padding:6px;text-align:center;font-size:12px;background:#fff}.imgs img{width:96px;height:96px;object-fit:cover;border-radius:8px;display:block;margin-bottom:4px}
.row{display:flex;gap:8px;margin-bottom:6px;flex-wrap:wrap;align-items:center}.row input[type=text]{flex:1;min-width:120px}
.login{max-width:340px;margin:12vh auto}.toast{position:fixed;bottom:18px;inset-inline:0;margin:auto;width:fit-content;background:#1b2340;color:#fff;padding:10px 18px;border-radius:10px;display:none}
CSS;
}
