<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'delete') {
        $id = (int)$_POST['id'];
        foreach (q_all('SELECT path FROM product_images WHERE product_id = ?', [$id]) as $i) delete_upload($i['path']);
        q('DELETE FROM product_images WHERE product_id = ?', [$id]);
        q('DELETE FROM product_specs WHERE product_id = ?', [$id]);
        q('DELETE FROM products WHERE id = ?', [$id]);
        flash('کالا حذف شد.');
    } elseif (($_POST['action'] ?? '') === 'toggle') {
        q('UPDATE products SET is_active = 1 - is_active WHERE id = ?', [(int)$_POST['id']]);
        flash('وضعیت نمایش تغییر کرد.');
    }
    redirect(admin_url('products', array_filter(['q' => $_GET['q'] ?? ''])));
}
$search = trim((string)($_GET['q'] ?? ''));
$params = []; $where = '1=1';
if ($search !== '') { $where = '(p.title LIKE ? OR p.sku LIKE ?)'; $params = ['%' . $search . '%', '%' . $search . '%']; }
$rows = q_all("SELECT p.*, b.name AS brand, c.name AS cat FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id WHERE $where ORDER BY p.id DESC LIMIT 400", $params);

admin_header('محصولات', 'products');
?>
<h1>محصولات</h1>
<div class="bar">
  <form method="get"><input type="hidden" name="p" value="products"><input type="text" name="q" value="<?= e($search) ?>" placeholder="نام یا کد کالا"><button class="btn gray">جستجو</button></form>
  <a class="btn" style="margin-inline-start:auto" href="<?= e(admin_url('product')) ?>">+ محصول جدید</a>
</div>
<?php if (!$rows) echo '<div class="card muted">کالایی ثبت نشده است.</div>'; ?>
<?php foreach ($rows as $r):
    $img = q_val('SELECT path FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort, id LIMIT 1', [$r['id']]);
    $imgs = q_all('SELECT path FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort, id', [$r['id']]);
    $specs = q_all('SELECT label, value FROM product_specs WHERE product_id = ? ORDER BY sort, id', [$r['id']]);
?>
<div class="box">
  <div class="box-head" onclick="this.parentNode.classList.toggle('open')">
    <?php if ($img): ?><img class="thumb" src="<?= e($img) ?>" alt=""><?php else: ?><div class="thumb"></div><?php endif; ?>
    <span class="grow"><b><?= e($r['title']) ?></b><br><span class="muted"><?= e(money($r['final_price'])) ?> تومان • موجودی <?= e(fa_digits($r['stock'])) ?></span></span>
    <?php if (!$r['is_active']): ?><span class="tag off">مخفی</span><?php endif; ?>
    <?php if ((int)$r['stock'] === 0): ?><span class="tag cancelled">ناموجود</span><?php endif; ?>
  </div>
  <div class="box-body">
    <table>
      <tr><th>دسته‌بندی / برند</th><td><?= e($r['cat']) ?> / <?= e($r['brand'] ?: '—') ?></td></tr>
      <tr><th>کد کالا</th><td><?= e($r['sku'] ?: '—') ?> <span class="muted">(شناسه <?= e(fa_digits($r['id'])) ?>)</span></td></tr>
      <tr><th>قیمت اصلی / تخفیف / نهایی</th><td><?= e(money($r['price'])) ?> / <?= e(fa_digits($r['discount_percent'])) ?>٪ / <b><?= e(money($r['final_price'])) ?></b> تومان</td></tr>
      <tr><th>قیمت خرید (فقط برای شما)</th><td><?= e(money($r['buy_price'])) ?> تومان <?= $r['buy_price'] > 0 ? '<span class="muted">(حاشیه سود هر عدد ' . e(money($r['final_price'] - $r['buy_price'])) . ' تومان)</span>' : '' ?></td></tr>
      <tr><th>موجودی / وزن</th><td><?= e(fa_digits($r['stock'])) ?> عدد / <?= $r['weight'] ? e(fa_digits($r['weight'])) . ' گرم' : '—' ?></td></tr>
      <tr><th>توضیحات</th><td><?= nl2br(e($r['description'])) ?></td></tr>
    </table>
    <?php if ($specs): ?><table><?php foreach ($specs as $s) echo '<tr><th>' . e($s['label']) . '</th><td>' . e($s['value']) . '</td></tr>'; ?></table><?php endif; ?>
    <?php if ($imgs): ?><div class="imgs"><?php foreach ($imgs as $i) echo '<img class="thumb" style="width:80px;height:80px" src="' . e($i['path']) . '" alt="">'; ?></div><?php endif; ?>
    <div class="row" style="margin-top:12px">
      <a class="btn" href="<?= e(admin_url('product', ['id' => $r['id']])) ?>">ویرایش</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="toggle"><button class="btn gray"><?= $r['is_active'] ? 'مخفی کردن' : 'نمایش در سایت' ?></button></form>
      <form method="post" onsubmit="return confirm('این کالا برای همیشه حذف شود؟')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn red">حذف</button></form>
    </div>
  </div>
</div>
<?php endforeach; admin_footer();
