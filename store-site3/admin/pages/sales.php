<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'global_discount') {
            $v = max(0, min(90, (float)str_replace(',', '.', en_digits($_POST['value'] ?? 0))));
            save_setting('global_discount', (string)$v); reprice_all();
            flash($v > 0 ? 'تخفیف کلی ٪' . fa_digits($v) . ' روی همه کالاها اعمال شد.' : 'تخفیف کلی برداشته شد و تخفیف خود کالاها برگشت.');
        } elseif ($a === 'price_increase') {
            $v = max(0, min(300, (float)str_replace(',', '.', en_digits($_POST['value'] ?? 0))));
            save_setting('price_increase', (string)$v); reprice_all();
            flash($v > 0 ? 'قیمت همه کالاها ٪' . fa_digits($v) . ' بالا رفت.' : 'افزایش قیمت برداشته شد و قیمت‌ها به حالت اول برگشت.');
        }
    } catch (Throwable $ex) { log_error('reprice: ' . $ex->getMessage()); flash('انجام نشد.', 'err'); }
    redirect(admin_url('sales'));
}
$S = sales_summary();
$tab = $_GET['chart'] ?? 'day';
$names = ['day' => 'روزانه (۱۴ روز اخیر)', 'week' => 'هفتگی (۸ هفته)', 'month' => 'ماهانه (۱۲ ماه)', 'year' => 'سالانه (۵ سال)'];
if (!isset($names[$tab])) $tab = 'day';
$ser = array_values($S['series'][$tab]);
admin_header('فروش و سود', 'sales');
?>
<h1>فروش و سود</h1>
<p class="muted">درآمد = جمع قیمت کالاها (بدون مالیات و ارسال). سود خالص = درآمد − بهای تمام‌شده کالاهای فروخته‌شده − کارمزد پلتفرم (کارمزدی که مشتری پرداخته حساب نمی‌شود). سفارش‌های لغوشده و حذف‌شده از حسابداری شمرده نمی‌شوند.</p>
<div class="grid">
<?php foreach ($S['periods'] as $p): ?>
  <div class="card"><b><?= e($p['label']) ?></b>
    <div class="muted">درآمد</div><h2 style="margin:0"><?= e(money($p['goods'])) ?> <small class="muted">تومان</small></h2>
    <div class="muted" style="margin-top:6px">سود خالص</div><h2 style="margin:0;color:<?= $p['profit'] < 0 ? '#b4233c' : '#14733f' ?>"><?= e(money($p['profit'])) ?> <small class="muted">تومان</small></h2>
    <div class="muted" style="margin-top:6px"><?= e(fa_digits($p['count'])) ?> سفارش • کل دریافتی <?= e(money($p['final'])) ?></div></div>
<?php endforeach; ?>
</div>

<div class="grid">
  <div class="card"><h2 style="margin-top:0">تخفیف کلی</h2>
    <form method="post" onsubmit="return confirm('این تخفیف روی همه کالاها اعمال شود؟ تخفیف خود کالاها تا برداشتن این تخفیف کنار می‌رود.')"><?= csrf_field() ?><input type="hidden" name="action" value="global_discount">
      <div class="row"><input type="number" step="0.1" min="0" max="90" name="value" value="<?= e(setting('global_discount', '0')) ?>" style="width:100px"> ٪ <button class="btn">اعمال</button></div></form>
    <p class="muted">درصدی که بنویسید جای تخفیف همه کالاها می‌نشیند (حتی کالاهایی که تخفیف جدا داشتند). با نوشتن ۰ همه‌چیز به قبل برمی‌گردد. الان: <b><?= e(fa_digits(setting('global_discount', '0'))) ?>٪</b></p></div>
  <div class="card"><h2 style="margin-top:0">افزایش قیمت</h2>
    <form method="post" onsubmit="return confirm('قیمت همه کالاها افزایش پیدا کند؟')"><?= csrf_field() ?><input type="hidden" name="action" value="price_increase">
      <div class="row"><input type="number" step="0.1" min="0" max="300" name="value" value="<?= e(setting('price_increase', '0')) ?>" style="width:100px"> ٪ <button class="btn">اعمال</button></div></form>
    <p class="muted">قیمت اصلی (قبل از تخفیف) همه کالاها این درصد بالا می‌رود و تخفیف هر کالا روی قیمت جدید حساب می‌شود. درصد جایگزین مقدار قبلی می‌شود (جمع نمی‌شود) و ۰ قیمت‌ها را به حالت اول برمی‌گرداند. الان: <b><?= e(fa_digits(setting('price_increase', '0'))) ?>٪</b></p></div>
</div>
<p class="muted">تغییر قیمت‌ها به حسابداری و سود دست نمی‌زند: هر سفارش با همان قیمت و بهای خریدی که در لحظه فروش داشته ثبت شده و ثابت می‌ماند.</p>

<div class="card"><h2 style="margin-top:0">تراز کلی</h2>
  <table>
    <tr><th>مجموع خریدها (همه کالاهایی که خریده‌اید)</th><td><?= e(money($S['purchases'])) ?> تومان</td></tr>
    <tr><th>مجموع درآمد فروش (قیمت کالاها)</th><td><?= e(money($S['all']['goods'])) ?> تومان</td></tr>
    <tr><th>تراز (درآمد − خریدها)</th><td><b style="color:<?= $S['balance'] < 0 ? '#b4233c' : '#14733f' ?>"><?= $S['balance'] < 0 ? 'ضرر ' : 'سود ' ?><?= e(money(abs($S['balance']))) ?> تومان</b> <span class="muted">(<?= e(($S['balance'] < 0 ? '-' : '') . fa_digits(number_format(abs($S['balance'])))) ?>)</span></td></tr>
    <tr><th>سود خالص همه فروش‌ها</th><td><?= e(money($S['all']['profit'])) ?> تومان</td></tr>
    <tr><th>ارزش موجودی انبار (به قیمت خرید)</th><td><?= e(money($S['stock_value'])) ?> تومان</td></tr>
  </table>
  <p class="muted">خرید هنگام ثبت کالا و هر بار که موجودی را بالا ببرید (با «قیمت خرید» همان لحظه) ثبت می‌شود. مثال: ۱۰ کالا به قیمت ۵ تومان = ۵۰ هزینه؛ ۲ تا به قیمت ۷ فروخته شد = ۱۴ درآمد؛ تراز می‌شود ۳۶- (ضرر).</p></div>

<div class="card"><h2 style="margin-top:0">نمودار مقایسه</h2>
  <div class="tabs"><?php foreach ($names as $k => $v) echo '<a class="' . ($tab === $k ? 'on' : '') . '" href="' . e(admin_url('sales', ['chart' => $k])) . '">' . $v . '</a>'; ?></div>
  <?= svg_bars(array_column($ser, 'label'), array_column($ser, 'rev'), array_column($ser, 'profit'), ['درآمد', 'سود خالص']) ?>
  <p class="muted">ستون سمت چپ دوره جاری است و دوره‌های قبل به‌ترتیب سمت راست قرار می‌گیرند. هفته از شنبه شروع می‌شود و ماه و سال شمسی‌اند.</p></div>
<?php admin_footer();
