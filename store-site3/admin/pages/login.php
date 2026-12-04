<?php
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ip = client_ip();
    q('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 900)]);
    if ((int)q_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ?', [$ip]) >= 5) {
        $error = 'تلاش‌های ناموفق زیاد بود. ۱۵ دقیقه بعد دوباره امتحان کنید.';
    } else {
        $u = q_one('SELECT * FROM admins WHERE username = ?', [trim((string)($_POST['username'] ?? ''))]);
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$u['id'];
            redirect(admin_url('dashboard'));
        }
        q('INSERT INTO login_attempts (ip, created_at) VALUES (?, ?)', [$ip, now()]);
        $error = 'نام کاربری یا رمز عبور درست نیست.';
    }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>ورود | پنل مدیریت</title><style><?= admin_css() ?></style></head><body>
<form class="card login" method="post"><h1>ورود به پنل مدیریت</h1>
<?php if ($error) echo '<div class="flash err">' . e($error) . '</div>'; ?>
<?= csrf_field() ?>
<div class="field"><label>نام کاربری</label><input type="text" name="username" autocomplete="username" required autofocus></div><br>
<div class="field"><label>رمز عبور</label><input type="password" name="password" autocomplete="current-password" required></div><br>
<button class="btn" style="width:100%">ورود</button></form></body></html>
