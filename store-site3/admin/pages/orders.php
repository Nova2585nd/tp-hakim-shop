<?php
$filter = $_GET['s'] ?? 'all';
$search = trim((string)($_GET['q'] ?? ''));
$where = ["status IN ('paid','processing','shipped','cancelled')"];
$params = [];
if (isset(ORDER_STATUSES[$filter])) { $where = ['status = ?']; $params[] = $filter; }
elseif ($filter === 'unpaid') { $where = ["status IN ('pending','failed')"]; }
if ($search !== '') {
    $where[] = '(code LIKE ? OR name LIKE ? OR phone LIKE ?)';
    $like = '%' . en_digits($search) . '%';
    array_push($params, $like, $like, $like);
}
$orders = q_all('SELECT * FROM orders WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 300', $params);
$newCount = (int)q_val("SELECT COUNT(*) FROM orders WHERE status = 'paid'");

admin_header('سفارش‌ها', 'orders');
?>
<h1>سفارش‌ها <span class="muted">(جدیدترین بالا)</span></h1>
<div class="bar">
  <form method="get"><input type="hidden" name="p" value="orders">
    <select name="s" onchange="this.form.submit()">
      <option value="all">همه سفارش‌ها</option>
      <?php foreach (ORDER_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($filter === $k ? ' selected' : '') . '>' . $v . '</option>'; ?>
      <option value="unpaid"<?= $filter === 'unpaid' ? ' selected' : '' ?>>پرداخت‌نشده / ناموفق</option>
    </select>
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="کد، نام یا موبایل">
    <button class="btn gray">جستجو</button>
  </form>
  <a class="btn" style="margin-inline-start:auto" href="<?= e(admin_url('export_new')) ?>">دانلود JSON سفارش‌های جدید (<?= fa_digits($newCount) ?>)</a>
</div>

<?php if (!$orders) echo '<div class="card muted">سفارشی پیدا نشد.</div>'; ?>
<?php foreach ($orders as $o):
    $items = order_items($o['id']);
    $pay = q_one('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o['id']]);
    $sms = q_all('SELECT * FROM sms_log WHERE order_id = ? ORDER BY id DESC LIMIT 8', [$o['id']]);
    $paidFlow = ['paid' => 1, 'processing' => 2, 'shipped' => 3];
    $step = $paidFlow[$o['status']] ?? 0;
    $unpaid = in_array($o['status'], ['pending', 'failed'], true);
?>
<div class="box" data-id="<?= (int)$o['id'] ?>" data-status="<?= e($o['status']) ?>">
  <div class="box-head" onclick="this.parentNode.classList.toggle('open')">
    <b>#<?= e(fa_digits($o['code'])) ?></b>
    <span class="grow"><?= e($o['name']) ?> <span class="muted">— <?= e(fa_digits($o['phone'])) ?></span><br><span class="muted"><?= e(jdate($o['created_at'])) ?> • <?= e(money($o['payable'])) ?> تومان</span></span>
    <?php if ($o['status'] === 'paid'): ?><span class="tag new">سفارش جدید</span><?php endif; ?>
    <?php if ($unpaid): ?><span class="tag off"><?= $o['status'] === 'failed' ? 'پرداخت ناموفق' : 'در انتظار پرداخت' ?></span><?php endif; ?>
    <?php if (!$unpaid): ?>
      <span class="steps" title="مرحله سفارش"><i class="<?= $step >= 1 ? 'on' : '' ?>"></i><i class="<?= $step >= 2 ? 'on' : '' ?>"></i><i class="<?= $step >= 3 ? 'on' : '' ?>"></i></span>
      <span class="tag <?= e($o['status']) ?> st-label"><?= e(ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
    <?php endif; ?>
    <select class="st-select" onclick="event.stopPropagation()" onchange="setStatus(this)" data-prev="<?= e($o['status']) ?>">
      <?php if ($unpaid): ?><option value="" selected>—</option><option value="cancelled">لغو شده</option>
      <?php else: foreach (ORDER_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($o['status'] === $k ? ' selected' : '') . '>' . $v . '</option>'; endif; ?>
    </select>
  </div>
  <div class="box-body">
    <table>
      <tr><th>گیرنده</th><td><?= e($o['name']) ?> — <?= e(fa_digits($o['phone'])) ?></td></tr>
      <tr><th>نشانی</th><td><?= e($o['province'] . '، ' . $o['city'] . '، ' . $o['address']) ?> <span class="muted">(کد پستی <?= e(fa_digits($o['postal'])) ?>)</span></td></tr>
      <?php if ($o['note']): ?><tr><th>یادداشت</th><td><?= e($o['note']) ?></td></tr><?php endif; ?>
      <tr><th>روش ارسال</th><td><?= e($o['shipping_name']) ?> <?= $o['shipping_cod'] ? '<span class="tag">پس‌کرایه</span>' : '(' . e(money($o['shipping_cost'])) . ' تومان)' ?></td></tr>
      <tr><th>روش پرداخت</th><td><?= e(GATEWAY_LABELS[$o['gateway']] ?? $o['gateway']) ?><?= (int)$o['commission_amount'] ? ' — کارمزد ' . e(fa_digits($o['commission_percent'])) . '٪: ' . e(money($o['commission_amount'])) . ' تومان' : '' ?></td></tr>
      <tr><th>زمان تغییر وضعیت</th><td><?= e(jdate($o['status_changed_at'] ?: $o['created_at'])) ?></td></tr>
    </table>
    <table>
      <tr><th style="width:auto">کالا</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr>
      <?php foreach ($items as $it): ?>
      <tr><td><?= e($it['title']) ?></td><td><?= e(fa_digits($it['qty'])) ?></td><td><?= e(money($it['unit_price'])) ?></td><td><?= e(money($it['unit_price'] * $it['qty'])) ?></td></tr>
      <?php endforeach; ?>
    </table>
    <table>
      <tr><th>جمع کالاها</th><td><?= e(money($o['goods_total'])) ?> تومان</td></tr>
      <tr><th>مالیات بر ارزش افزوده (<?= e(fa_digits($o['vat_percent'])) ?>٪)</th><td><?= e(money($o['vat_amount'])) ?> تومان</td></tr>
      <?php if ((int)$o['commission_amount']): ?><tr><th>کارمزد خرید اقساطی (<?= e(fa_digits($o['commission_percent'])) ?>٪)</th><td><?= e(money($o['commission_amount'])) ?> تومان</td></tr><?php endif; ?>
      <tr><th>هزینه ارسال</th><td><?= $o['shipping_cod'] ? 'پس‌کرایه (در مبلغ پرداختی نیست)' : e(money($o['shipping_cost'])) . ' تومان' ?></td></tr>
      <tr><th>مبلغ پرداختی</th><td><b><?= e(money($o['payable'])) ?> تومان</b></td></tr>
      <?php if ($pay): ?><tr><th>پرداخت زیبال</th><td>trackId <?= e($pay['track_id']) ?> — <?= e($pay['status']) ?><?= $pay['ref_id'] ? ' — مرجع ' . e($pay['ref_id']) : '' ?></td></tr><?php endif; ?>
    </table>
    <?php if ($sms): ?><div class="muted"><b>پیامک‌ها:</b>
      <?php foreach ($sms as $s) echo '<div>' . e(jdate($s['created_at'])) . ' — الگو ' . e($s['pattern']) . ' → ' . e($s['mobile']) . ' — ' . ($s['ok'] ? 'ارسال شد' : '<span style="color:#b4233c">ناموفق: ' . e(mb_substr((string)$s['response'], 0, 120)) . '</span>') . '</div>'; ?>
    </div><?php endif; ?>
  </div>
</div>
<?php endforeach; ?>

<div class="toast" id="toast"></div>
<script>
var CSRF = <?= json_encode(csrf_token()) ?>;
var LABELS = <?= json_encode(ORDER_STATUSES, JSON_UNESCAPED_UNICODE) ?>;
function toast(t){var x=document.getElementById('toast');x.textContent=t;x.style.display='block';clearTimeout(x._t);x._t=setTimeout(function(){x.style.display='none'},3500)}
function setStatus(sel){
  var box=sel.closest('.box'), status=sel.value; if(!status){return}
  if(status==='cancelled' && !confirm('سفارش لغو شود؟ پیامک لغو برای مشتری ارسال می‌شود و موجودی برمی‌گردد.')){sel.value=sel.dataset.prev;return}
  sel.disabled=true;
  var fd=new FormData(); fd.append('id',box.dataset.id); fd.append('status',status); fd.append('_csrf',CSRF);
  fetch('<?= e(admin_url('order_status')) ?>',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(d){
    sel.disabled=false; toast(d.msg||'');
    if(!d.ok){sel.value=sel.dataset.prev;return}
    sel.dataset.prev=d.status; box.dataset.status=d.status;
    var order={paid:1,processing:2,shipped:3}, n=order[d.status]||0, bars=box.querySelectorAll('.steps i');
    for(var i=0;i<bars.length;i++){bars[i].className=(i<n)?'on':''}
    var lab=box.querySelector('.st-label'); if(lab){lab.textContent=LABELS[d.status]; lab.className='tag '+d.status+' st-label'}
    var nt=box.querySelector('.tag.new'); if(nt && d.status!=='paid') nt.remove();
  }).catch(function(){sel.disabled=false;sel.value=sel.dataset.prev;toast('ارتباط با سرور برقرار نشد')});
}
</script>
<?php admin_footer();
