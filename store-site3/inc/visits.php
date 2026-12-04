<?php
/* شمارش بازدید: هر بارگذاری صفحه + هر جابه‌جایی داخل سایت (از طریق /api/hit)، بدون ربات‌ها و بدون ادمین */
function is_bot_ua() {
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') return true;
    return (bool)preg_match('/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|whatsapp|telegram|curl|wget|python|headless|monitor|lighthouse/', $ua);
}

function track_visit() {
    try {
        if (is_bot_ua() || isset($_COOKIE['store_admin'])) return;
        $vid = (string)($_COOKIE['vid'] ?? '');
        if (!preg_match('/^[a-f0-9]{24}$/', $vid)) {
            $vid = bin2hex(random_bytes(12));
            if (!headers_sent()) {
                $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                setcookie('vid', $vid, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
            }
        }
        $day = date('Y-m-d');
        q('INSERT INTO visits_daily (day, views) VALUES (?, 1) ON CONFLICT(day) DO UPDATE SET views = views + 1', [$day]);
        q('INSERT OR IGNORE INTO visitors (vid, day) VALUES (?, ?)', [$vid, $day]);
    } catch (Throwable $ex) { log_error('visit: ' . $ex->getMessage()); }
}

function visit_stats() {
    $day = date('Y-m-d');
    return [
        'views_today'    => (int)q_val('SELECT views FROM visits_daily WHERE day = ?', [$day]),
        'views_total'    => (int)q_val('SELECT COALESCE(SUM(views), 0) FROM visits_daily'),
        'visitors_today' => (int)q_val('SELECT COUNT(*) FROM visitors WHERE day = ?', [$day]),
        'visitors_total' => (int)q_val('SELECT COUNT(DISTINCT vid) FROM visitors'),
    ];
}
