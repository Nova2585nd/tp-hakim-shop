<?php
$v = visit_stats();
$newOrders = (int)q_val("SELECT COUNT(*) FROM orders WHERE status = 'paid'");
list($a, $b) = period_bounds('today');
$todayRows = ledger_rows(['from' => $a, 'to' => $b]);
$t = ledger_totals($todayRows);

// بازدید ۱۴ روز اخیر
$labels = []; $views = []; $vis = [];
$today = date('Y-m-d');
for ($i = 13; $i >= 0; $i--) {
    $d = ymd_add($today, -$i);
    $labels[] = mb_substr(jdate_only($d . ' 12:00:00'), 5);
    $views[] = (int)q_val('SELECT views FROM visits_daily WHERE day = ?', [$d]);
    $vis[] = (int)q_val('SELECT COUNT(*) FROM visitors WHERE day = ?', [$d]);
}
admin_header('داشبورد', 'dashboard');
?>
<h1>داشبورد</h1>
<div class="grid">
  <div class="card"><div class="muted">بازدید امروز</div><h1><?= e(fa_digits($v['views_today'])) ?></h1><div class="muted">بازدیدکننده امروز: <?= e(fa_digits($v['visitors_today'])) ?></div></div>
  <div class="card"><div class="muted">بازدید کل</div><h1><?= e(fa_digits(number_format($v['views_total']))) ?></h1><div class="muted">بازدیدکننده کل: <?= e(fa_digits(number_format($v['visitors_total']))) ?></div></div>
  <div class="card"><div class="muted">سفارش جدید (تأیید شده)</div><h1><a href="<?= e(admin_url('orders', ['s' => 'paid'])) ?>"><?= e(fa_digits($newOrders)) ?></a></h1></div>
  <div class="card"><div class="muted">فروش امروز</div><h1><?= e(money($t['goods'])) ?> <small class="muted">تومان</small></h1><div class="muted"><?= e(fa_digits($t['count'])) ?> سفارش • سود خالص <?= e(money($t['profit'])) ?></div></div>
</div>
<div class="card"><h2 style="margin-top:0">بازدید ۱۴ روز اخیر</h2>
<?= svg_bars($labels, $views, $vis, ['بازدید صفحه', 'بازدیدکننده'], false) ?>
<p class="muted">بازدید ربات‌های جستجو و خود ادمین شمرده نمی‌شود. هر بارگذاری صفحه یا جابه‌جایی بین صفحه‌ها یک بازدید است؛ بازدیدکننده بر اساس مرورگر (کوکی) در هر روز یک‌بار شمرده می‌شود.</p></div>
<?php admin_footer();
