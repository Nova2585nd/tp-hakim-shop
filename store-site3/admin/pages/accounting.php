<?php
/* حسابداری: هر باکس = یک سطر اکسل */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'hide_order') {
            q('UPDATE orders SET acc_hidden = 1 WHERE id = ?', [(int)$_POST['id']]);
            flash('سفارش از حسابداری حذف شد (خود سفارش در بخش سفارش‌ها می‌ماند).');
        }
        elseif ($a === 'del_sale') {
            $id = (int)$_POST['id'];
            $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
            try {
                $sale = q_one('SELECT * FROM manual_sales WHERE id = ?', [$id]);
                if ($sale && (int)$sale['stock_applied'] === 1) {
                    foreach (q_all('SELECT * FROM manual_sale_items WHERE sale_id = ? AND product_id IS NOT NULL', [$id]) as $it) {
                        q('UPDATE products SET stock = stock + ?, sold_count = MAX(sold_count - ?, 0) WHERE id = ?', [$it['qty'], $it['qty'], $it['product_id']]);
                    }
                }
                q('DELETE FROM manual_sale_items WHERE sale_id = ?', [$id]);
                q('DELETE FROM manual_sales WHERE id = ?', [$id]);
                $pdo->exec('COMMIT');
            } catch (Throwable $ex) { $pdo->exec('ROLLBACK'); throw $ex; }
            flash('فروش دستی حذف شد.');
        }
        elseif ($a === 'add_sale') {
            $platform = isset(PLATFORMS[$_POST['platform'] ?? '']) ? $_POST['platform'] : 'in_person';
            $pay = isset(PAY_METHODS[$_POST['pay_method'] ?? '']) ? $_POST['pay_method'] : 'other';
            $items = [];
            foreach ((array)($_POST['item_title'] ?? []) as $i => $title) {
                $pid = (int)($_POST['item_product'][$i] ?? 0) ?: null;
                $qty = (int)en_digits($_POST['item_qty'][$i] ?? 0);
                $price = (int)en_digits($_POST['item_price'][$i] ?? 0);
                $cost = (int)en_digits($_POST['item_cost'][$i] ?? 0);
                $title = trim((string)$title);
                if ($pid && $title === '') $title = (string)q_val('SELECT title FROM products WHERE id = ?', [$pid]);
                if ($title === '' || $qty < 1) continue;
                $items[] = ['pid' => $pid, 'title' => $title, 'qty' => $qty, 'price' => max(0, $price), 'cost' => max(0, $cost)];
            }
            if (!$items) throw new RuntimeException('حداقل یک محصول با تعداد معتبر وارد کنید.');
            $goods = 0; $costTotal = 0;
            foreach ($items as $it) { $goods += $it['price'] * $it['qty']; $costTotal += $it['cost'] * $it['qty']; }
            $vat = !empty($_POST['vat_auto']) ? (int)round($goods * (int)setting('vat_percent', '10') / 100) : max(0, (int)en_digits($_POST['vat'] ?? 0));
            $ship = max(0, (int)en_digits($_POST['ship_cost'] ?? 0));
            $comm = max(0, (int)en_digits($_POST['commission'] ?? 0));
            $by = ($_POST['commission_by'] ?? 'seller') === 'customer' ? 'customer' : 'seller';
            $final = $goods + $vat + $ship + ($by === 'customer' ? $comm : 0);
            $deduct = !empty($_POST['deduct_stock']);
            $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
            try {
                q('INSERT INTO manual_sales (platform, pay_method, ref_code, buyer_name, phone, address, goods_total, vat_amount, shipping_name, shipping_cost, commission_amount, commission_by, final_amount, cost_total, note, stock_applied, sold_at, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                  [$platform, $pay, trim((string)$_POST['ref_code']), trim((string)$_POST['buyer_name']), en_digits(trim((string)$_POST['phone'])), trim((string)$_POST['address']),
                   $goods, $vat, trim((string)$_POST['ship_name']), $ship, $comm, $by, $final, $costTotal, trim((string)$_POST['note']), $deduct ? 1 : 0, jparse($_POST['sold_at'] ?? ''), now()]);
                $sid = (int)$pdo->lastInsertId();
                foreach ($items as $it) {
                    q('INSERT INTO manual_sale_items (sale_id, product_id, title, qty, unit_price, cost_price) VALUES (?,?,?,?,?,?)', [$sid, $it['pid'], $it['title'], $it['qty'], $it['price'], $it['cost']]);
                    if ($deduct && $it['pid']) q('UPDATE products SET stock = MAX(stock - ?, 0), sold_count = sold_count + ? WHERE id = ?', [$it['qty'], $it['qty'], $it['pid']]);
                }
                $pdo->exec('COMMIT');
            } catch (Throwable $ex) { $pdo->exec('ROLLBACK'); throw $ex; }
            flash('سفارش در حسابداری ثبت شد.');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
    redirect(admin_url('accounting', array_filter(['period' => $_GET['period'] ?? '', 'platform' => $_GET['platform'] ?? ''])));
}

// ---------- فیلترها ----------
$period = $_GET['period'] ?? 'all';
$platform = isset(PLATFORMS[$_GET['platform'] ?? '']) ? $_GET['platform'] : '';
$jf = trim((string)($_GET['jf'] ?? '')); $jt = trim((string)($_GET['jt'] ?? ''));
list($from, $to) = in_array($period, ['today', 'week', 'month', 'year'], true) ? period_bounds($period) : [null, null];
if ($period === 'custom') {
    if ($jf !== '') $from = substr(jparse($jf . ' 00:00'), 0, 10) . ' 00:00:00';
    if ($jt !== '') $to = ymd_add(substr(jparse($jt . ' 00:00'), 0, 10), 1) . ' 00:00:00';
}
$rows = ledger_rows(['from' => $from, 'to' => $to, 'platform' => $platform]);
$T = ledger_totals($rows);

// ---------- خروجی اکسل: هر سطر = یک سفارش ----------
if (isset($_GET['xlsx'])) {
    $head = ['ردیف', 'تاریخ و ساعت فروش', 'پلتفرم', 'روش پرداخت', 'کد سفارش', 'نام خریدار', 'شماره تماس', 'آدرس', 'محصولات (تعداد × قیمت واحد)', 'مجموع قیمت کالاها (تومان)',
             'مالیات (تومان)', 'هزینه ارسال (تومان)', 'روش ارسال', 'کارمزد (تومان)', 'پرداخت‌کننده کارمزد', 'مبلغ نهایی پرداخت‌شده (تومان)', 'بهای تمام‌شده کالاها (تومان)', 'سود خالص (تومان)', 'وضعیت', 'توضیحات'];
    $out = [];
    foreach ($rows as $i => $r) {
        $out[] = [$i + 1, jdate($r['sold_at']), $r['platform_label'], $r['pay_label'], (string)$r['code'], $r['name'], (string)$r['phone'], $r['address'], items_text($r['items']),
                  (int)$r['goods'], (int)$r['vat'], (int)$r['ship_cost'], $r['ship_name'] . ($r['ship_cod'] ? ' (پس‌کرایه)' : ''), (int)$r['commission'], $r['commission_by'] === 'customer' ? 'مشتری' : 'فروشنده',
                  (int)$r['final'], (int)$r['cost'], (int)$r['profit'], $r['status'], $r['note']];
    }
    $tot = array_fill(0, count($head), '');
    $tot[0] = 'جمع کل'; $tot[1] = $T['count'] . ' سفارش';
    $tot[9] = $T['goods']; $tot[10] = $T['vat']; $tot[11] = $T['ship']; $tot[13] = $T['commission']; $tot[15] = $T['final']; $tot[16] = $T['cost']; $tot[17] = $T['profit'];
    xlsx_output('accounting-' . date('Ymd-His'), $head, $out, $tot);
}

$products = q_all('SELECT id, title, final_price, buy_price FROM products ORDER BY title');
$qs = array_filter(['period' => $period === 'all' ? '' : $period, 'platform' => $platform, 'jf' => $jf, 'jt' => $jt]);

admin_header('حسابداری', 'accounting');
?>
<h1>حسابداری</h1>
<div class="bar">
  <form method="get"><input type="hidden" name="p" value="accounting">
    <select name="period" onchange="document.getElementById('cust').style.display=this.value==='custom'?'inline':'none';this.form.submit()">
      <?php foreach (['all' => 'همه زمان‌ها', 'today' => 'امروز', 'week' => 'این هفته', 'month' => 'این ماه', 'year' => 'امسال', 'custom' => 'بازه دلخواه'] as $k => $v) echo '<option value="' . $k . '"' . ($period === $k ? ' selected' : '') . '>' . $v . '</option>'; ?>
    </select>
    <span id="cust" style="display:<?= $period === 'custom' ? 'inline' : 'none' ?>"><input type="text" name="jf" value="<?= e($jf) ?>" placeholder="از ۱۴۰۵/۰۹/۰۱" size="12"> <input type="text" name="jt" value="<?= e($jt) ?>" placeholder="تا ۱۴۰۵/۰۹/۳۰" size="12"> <button class="btn gray">اعمال</button></span>
    <select name="platform" onchange="this.form.submit()"><option value="">همه پلتفرم‌ها</option><?php foreach (PLATFORMS as $k => $v) echo '<option value="' . $k . '"' . ($platform === $k ? ' selected' : '') . '>' . $v . '</option>'; ?></select>
  </form>
  <a class="btn gray" style="margin-inline-start:auto" href="<?= e(admin_url('accounting', $qs + ['xlsx' => 1])) ?>">دریافت اکسل</a>
  <button class="btn" type="button" onclick="document.getElementById('addbox').classList.toggle('open')">+ ثبت سفارش دستی</button>
</div>

<div class="card" id="addbox" style="display:none">
<script>document.getElementById('addbox').classList.add('x');</script>
<style>#addbox.open{display:block!important}</style>
<h2 style="margin-top:0">ثبت سفارش دستی (فروش حضوری، دیجی‌کالا، باسلام یا وبسایت)</h2>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_sale">
  <div class="grid">
    <div class="field"><label>پلتفرم خریداری‌شده</label><select name="platform"><?php foreach (PLATFORMS as $k => $v) echo '<option value="' . $k . '">' . $v . '</option>'; ?></select></div>
    <div class="field"><label>روش خرید / پرداخت</label><select name="pay_method"><?php foreach (PAY_METHODS as $k => $v) echo '<option value="' . $k . '">' . $v . '</option>'; ?></select></div>
    <div class="field"><label>شماره سفارش در پلتفرم</label><input type="text" name="ref_code"></div>
    <div class="field"><label>تاریخ و ساعت فروش (شمسی)</label><input type="text" name="sold_at" value="<?= e(jdate(now())) ?>" placeholder="۱۴۰۵/۰۹/۰۵ ۱۴:۳۰"></div>
    <div class="field"><label>نام خریدار</label><input type="text" name="buyer_name"></div>
    <div class="field"><label>شماره تماس خریدار</label><input type="text" name="phone"></div>
  </div>
  <div class="field" style="margin-top:10px"><label>آدرس خریدار</label><input type="text" name="address" style="width:100%"></div>
  <h2>محصولات</h2>
  <div id="items"></div>
  <button type="button" class="btn gray sm" onclick="addItem()">+ محصول</button>
  <div class="grid" style="margin-top:12px">
    <div class="field"><label>روش ارسال</label><input type="text" name="ship_name" placeholder="پست / پیک / حضوری"></div>
    <div class="field"><label>هزینه ارسال (تومان)</label><input type="number" min="0" name="ship_cost" id="ship" value="0" oninput="calc()"></div>
    <div class="field"><label>مالیات (تومان)</label><input type="number" min="0" name="vat" id="vat" value="0" oninput="calc()"><label><input type="checkbox" name="vat_auto" id="vatauto" value="1" checked onchange="calc()"> محاسبه خودکار <?= e(fa_digits(setting('vat_percent', '10'))) ?>٪</label></div>
    <div class="field"><label>کارمزد (تومان)</label><input type="number" min="0" name="commission" id="comm" value="0" oninput="calc()"></div>
    <div class="field"><label>کارمزد را چه کسی می‌دهد؟</label><select name="commission_by" id="by" onchange="calc()"><option value="seller">فروشنده (از سود کم می‌شود)</option><option value="customer">مشتری (به مبلغ نهایی اضافه می‌شود)</option></select></div>
    <div class="field"><label>مبلغ نهایی پرداخت‌شده</label><input type="text" id="final" readonly></div>
  </div>
  <div class="field" style="margin-top:10px"><label>توضیحات</label><input type="text" name="note" style="width:100%"></div>
  <p><label><input type="checkbox" name="deduct_stock" value="1" checked> موجودی کالاهای انتخاب‌شده از فروشگاه کم شود</label></p>
  <button class="btn">ثبت</button>
</form></div>

<div class="card"><b>جمع کل<?= $period !== 'all' || $platform ? ' (طبق فیلتر)' : '' ?>:</b> <?= e(fa_digits($T['count'])) ?> سفارش
  <div class="grid" style="margin-top:8px">
    <div>مجموع مبلغ نهایی: <b><?= e(money($T['final'])) ?></b></div>
    <div>مجموع قیمت کالاها: <b><?= e(money($T['goods'])) ?></b></div>
    <div>مجموع مالیات: <b><?= e(money($T['vat'])) ?></b></div>
    <div>مجموع هزینه ارسال: <b><?= e(money($T['ship'])) ?></b></div>
    <div>مجموع کارمزدها: <b><?= e(money($T['commission'])) ?></b></div>
    <div>مجموع سود خالص: <b style="color:<?= $T['profit'] < 0 ? '#b4233c' : '#14733f' ?>"><?= e(money($T['profit'])) ?></b></div>
  </div></div>

<?php if (!$rows) echo '<div class="card muted">سفارشی در این بازه نیست.</div>'; ?>
<?php foreach ($rows as $r): ?>
<div class="box">
  <div class="box-head" onclick="this.parentNode.classList.toggle('open')">
    <span class="tag"><?= e($r['platform_label']) ?></span>
    <span class="grow"><b><?= e($r['name'] ?: 'بدون نام') ?></b> <span class="muted">— <?= e(fa_digits($r['phone'])) ?></span><br><span class="muted"><?= e(jdate($r['sold_at'])) ?> • <?= e($r['pay_label']) ?><?= $r['code'] ? ' • #' . e(fa_digits($r['code'])) : '' ?></span></span>
    <span><b><?= e(money($r['final'])) ?></b> <span class="muted">تومان</span><br><span class="muted" style="color:<?= $r['profit'] < 0 ? '#b4233c' : '#14733f' ?>">سود <?= e(money($r['profit'])) ?></span></span>
  </div>
  <div class="box-body">
    <table>
      <tr><th>آدرس خریدار</th><td><?= e($r['address'] ?: '—') ?></td></tr>
      <tr><th>روش و هزینه ارسال</th><td><?= e($r['ship_name'] ?: '—') ?> — <?= $r['ship_cod'] ? 'پس‌کرایه' : e(money($r['ship_cost'])) . ' تومان' ?></td></tr>
      <tr><th>وضعیت / توضیحات</th><td><?= e($r['status']) ?><?= $r['note'] ? ' — ' . e($r['note']) : '' ?></td></tr>
    </table>
    <table>
      <tr><th style="width:auto">محصول</th><th>تعداد</th><th>قیمت واحد (آن زمان)</th><th>قیمت خرید واحد</th><th>جمع</th></tr>
      <?php foreach ($r['items'] as $it): ?><tr><td><?= e($it['title']) ?></td><td><?= e(fa_digits($it['qty'])) ?></td><td><?= e(money($it['unit_price'])) ?></td><td><?= e(money($it['cost_price'])) ?></td><td><?= e(money($it['unit_price'] * $it['qty'])) ?></td></tr><?php endforeach; ?>
    </table>
    <table>
      <tr><th>مجموع قیمت کالاها</th><td><?= e(money($r['goods'])) ?> تومان</td></tr>
      <tr><th>مالیات</th><td><?= e(money($r['vat'])) ?> تومان</td></tr>
      <tr><th>کارمزد</th><td><?= e(money($r['commission'])) ?> تومان <span class="muted">(<?= $r['commission_by'] === 'customer' ? 'پرداخت مشتری' : 'پرداخت فروشنده' ?>)</span></td></tr>
      <tr><th>بهای تمام‌شده کالاها</th><td><?= e(money($r['cost'])) ?> تومان</td></tr>
      <tr><th>مبلغ نهایی پرداخت‌شده</th><td><b><?= e(money($r['final'])) ?> تومان</b></td></tr>
      <tr><th>سود خالص</th><td><b><?= e(money($r['profit'])) ?> تومان</b></td></tr>
    </table>
    <form method="post" onsubmit="return confirm('این سطر از حسابداری حذف شود؟')" style="margin-top:8px"><?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $r['kind'] === 'manual' ? 'del_sale' : 'hide_order' ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button class="btn red sm">حذف</button>
      <?php if ($r['kind'] === 'web'): ?><span class="muted">سفارش وبسایت فقط از حسابداری کنار می‌رود و در بخش سفارش‌ها باقی می‌ماند.</span><?php endif; ?>
    </form>
  </div>
</div>
<?php endforeach; ?>

<script>
var PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>, VATP = <?= (int)setting('vat_percent', '10') ?>;
function addItem(){
  var d=document.createElement('div'); d.className='row';
  var opts='<option value="">— کالای خارج از فروشگاه —</option>'; PRODUCTS.forEach(function(p){opts+='<option value="'+p.id+'" data-price="'+p.final_price+'" data-cost="'+p.buy_price+'" data-title="'+p.title.replace(/"/g,'&quot;')+'">'+p.title+'</option>'});
  d.innerHTML='<select name="item_product[]" style="max-width:220px" onchange="pick(this)">'+opts+'</select><input type="text" name="item_title[]" placeholder="نام محصول"><input type="number" min="1" name="item_qty[]" value="1" style="width:70px" oninput="calc()" title="تعداد"><input type="number" min="0" name="item_price[]" placeholder="قیمت واحد" style="width:120px" oninput="calc()"><input type="number" min="0" name="item_cost[]" placeholder="قیمت خرید واحد" style="width:130px" oninput="calc()"><button type="button" class="btn gray sm" onclick="this.parentNode.remove();calc()">حذف</button>';
  document.getElementById('items').appendChild(d);
}
function pick(sel){var o=sel.options[sel.selectedIndex],r=sel.parentNode; if(!o.value)return; r.querySelector('[name="item_title[]"]').value=o.dataset.title; r.querySelector('[name="item_price[]"]').value=o.dataset.price; r.querySelector('[name="item_cost[]"]').value=o.dataset.cost; calc()}
function calc(){
  var g=0; document.querySelectorAll('#items .row').forEach(function(r){g+=(+r.querySelector('[name="item_qty[]"]').value||0)*(+r.querySelector('[name="item_price[]"]').value||0)});
  var vat=document.getElementById('vat'); if(document.getElementById('vatauto').checked){vat.value=Math.round(g*VATP/100);vat.readOnly=true}else{vat.readOnly=false}
  var f=g+(+vat.value||0)+(+document.getElementById('ship').value||0)+(document.getElementById('by').value==='customer'?(+document.getElementById('comm').value||0):0);
  document.getElementById('final').value=f.toLocaleString('en-US');
}
addItem(); calc();
</script>
<?php admin_footer();
