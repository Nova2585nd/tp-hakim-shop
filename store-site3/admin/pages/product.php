<?php
$id = (int)($_GET['id'] ?? 0);
$prod = $id ? q_one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$prod) redirect(admin_url('products'));
$cats = q_all('SELECT id, name FROM categories ORDER BY sort, name');
$brands = q_all('SELECT id, name FROM brands ORDER BY name');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $title = trim((string)$_POST['title']);
        $price = max(0, (int)en_digits($_POST['price'] ?? 0));
        $disc = min(100.0, max(0.0, (float)str_replace(',', '.', en_digits($_POST['discount_percent'] ?? 0))));
        $gd = (float)setting('global_discount', '0'); $pi = (float)setting('price_increase', '0');
        $baseIn = $price; $ownDisc = $disc;                       // آنچه در فرم نوشته شده
        list($price, $disc, $final) = price_calc($baseIn, $ownDisc, $gd, $pi);   // با افزایش قیمت و تخفیف کلی فعلی
        if ($title === '' || $price <= 0) throw new RuntimeException('نام و قیمت اصلی الزامی است.');
        if (!q_val('SELECT 1 FROM categories WHERE id = ?', [(string)$_POST['category_id']])) throw new RuntimeException('دسته‌بندی را انتخاب کنید (از تنظیمات اضافه کنید).');
        $brandId = (int)$_POST['brand_id'] ?: null;
        $vals = [$_POST['category_id'], $brandId, trim((string)$_POST['sku']), $title, trim((string)$_POST['description']), $price, $disc, $final,
                 max(0, (int)en_digits($_POST['stock'] ?? 0)), max(0, (int)en_digits($_POST['weight'] ?? 0)), isset($_POST['is_active']) ? 1 : 0];
        if ($prod) {
            q('UPDATE products SET category_id=?, brand_id=?, sku=?, title=?, description=?, price=?, discount_percent=?, final_price=?, stock=?, weight=?, is_active=? WHERE id=?', array_merge($vals, [$id]));
        } else {
            q('INSERT INTO products (category_id, brand_id, sku, title, description, price, discount_percent, final_price, stock, weight, is_active, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', array_merge($vals, [now()]));
            $id = (int)db()->lastInsertId();
        }
        q('UPDATE products SET base_price = ?, own_discount = ? WHERE id = ?', [$baseIn, $ownDisc, $id]);
        // قیمت خرید و ثبت خرید (برای تراز و سود)
        $buy = max(0, (int)en_digits($_POST['buy_price'] ?? 0));
        q('UPDATE products SET buy_price = ? WHERE id = ?', [$buy, $id]);
        $delta = (int)$vals[8] - ($prod ? (int)$prod['stock'] : 0);
        if ($delta > 0) q('INSERT INTO purchases (product_id, title, qty, unit_cost, total, note, created_at) VALUES (?,?,?,?,?,?,?)',
                          [$id, $title, $delta, $buy, $delta * $buy, $prod ? 'افزایش موجودی' : 'ثبت اولیه کالا', now()]);
        // مشخصات
        q('DELETE FROM product_specs WHERE product_id = ?', [$id]);
        $labels = (array)($_POST['spec_label'] ?? []); $values = (array)($_POST['spec_value'] ?? []); $n = 0;
        foreach ($labels as $i => $l) {
            $l = trim((string)$l); $v = trim((string)($values[$i] ?? ''));
            if ($l !== '' && $v !== '') q('INSERT INTO product_specs (product_id, label, value, sort) VALUES (?,?,?,?)', [$id, $l, $v, ++$n]);
        }
        // حذف تصاویر انتخاب‌شده
        foreach ((array)($_POST['del_img'] ?? []) as $imgId) {
            $path = q_val('SELECT path FROM product_images WHERE id = ? AND product_id = ?', [(int)$imgId, $id]);
            if ($path) { delete_upload($path); q('DELETE FROM product_images WHERE id = ?', [(int)$imgId]); }
        }
        // تصاویر جدید
        $sort = (int)q_val('SELECT COALESCE(MAX(sort),0) FROM product_images WHERE product_id = ?', [$id]);
        foreach (upload_many('images', 'p') as $path) q('INSERT INTO product_images (product_id, path, is_main, sort) VALUES (?,?,0,?)', [$id, $path, ++$sort]);
        // تصویر اصلی
        $main = (int)($_POST['main_img'] ?? 0);
        if ($main && q_val('SELECT 1 FROM product_images WHERE id = ? AND product_id = ?', [$main, $id])) {
            q('UPDATE product_images SET is_main = 0 WHERE product_id = ?', [$id]);
            q('UPDATE product_images SET is_main = 1 WHERE id = ?', [$main]);
        }
        if (!q_val('SELECT 1 FROM product_images WHERE product_id = ? AND is_main = 1', [$id])) {
            $first = q_val('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort, id LIMIT 1', [$id]);
            if ($first) q('UPDATE product_images SET is_main = 1 WHERE id = ?', [$first]);
        }
        flash('کالا ذخیره شد.');
        redirect(admin_url('product', ['id' => $id]));
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'err');
        redirect(admin_url('product', $id ? ['id' => $id] : []));
    }
}

$d = $prod ?: ['category_id' => '', 'brand_id' => '', 'sku' => '', 'title' => '', 'description' => '', 'price' => '', 'base_price' => '', 'own_discount' => 0, 'discount_percent' => 0, 'final_price' => 0, 'stock' => 0, 'weight' => 0, 'buy_price' => 0, 'is_active' => 1];
$imgs = $id ? q_all('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort, id', [$id]) : [];
$specs = $id ? q_all('SELECT label, value FROM product_specs WHERE product_id = ? ORDER BY sort, id', [$id]) : [];
if (!$specs) $specs = [['label' => '', 'value' => '']];

admin_header($prod ? 'ویرایش کالا' : 'کالای جدید', 'products');
?>
<h1><?= $prod ? 'ویرایش کالا' : 'ثبت کالای جدید' ?></h1>
<?php if ((float)setting('global_discount', '0') > 0 || (float)setting('price_increase', '0') > 0): ?>
<div class="flash err">در «فروش و سود» تنظیم کلی قیمت فعال است
  (<?= (float)setting('price_increase', '0') > 0 ? 'افزایش قیمت ٪' . e(fa_digits(setting('price_increase'))) . ' ' : '' ?><?= (float)setting('global_discount', '0') > 0 ? 'تخفیف کلی ٪' . e(fa_digits(setting('global_discount'))) : '' ?>).
  قیمت و تخفیفی که اینجا می‌نویسید «پایه» است و قیمت نهایی سایت با آن تنظیم کلی محاسبه می‌شود.</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?>
  <div class="grid">
    <div class="field" style="grid-column:1/-1"><label>نام کالا *</label><input type="text" name="title" value="<?= e($d['title']) ?>" required></div>
    <div class="field"><label>دسته‌بندی *</label><select name="category_id" required><option value="">— انتخاب —</option>
      <?php foreach ($cats as $c) echo '<option value="' . e($c['id']) . '"' . ($d['category_id'] === $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>'; ?></select></div>
    <div class="field"><label>برند</label><select name="brand_id"><option value="0">— بدون برند —</option>
      <?php foreach ($brands as $b) echo '<option value="' . (int)$b['id'] . '"' . ((int)$d['brand_id'] === (int)$b['id'] ? ' selected' : '') . '>' . e($b['name']) . '</option>'; ?></select></div>
    <div class="field"><label>کد کالا</label><input type="text" name="sku" value="<?= e($d['sku']) ?>"></div>
    <div class="field"><label>قیمت اصلی (تومان) *</label><input type="number" min="0" name="price" id="price" value="<?= e($d['base_price'] !== '' ? $d['base_price'] : $d['price']) ?>" required></div>
    <div class="field"><label>درصد تخفیف (خود کالا)</label><input type="number" min="0" max="100" step="0.1" name="discount_percent" id="disc" value="<?= e($d['own_discount']) ?>"></div>
    <div class="field"><label>قیمت نهایی (خودکار)</label><input type="text" id="final" readonly value="<?= e(number_format((int)$d['final_price'])) ?>"></div>
    <div class="field"><label>قیمت خرید (تومان)</label><input type="number" min="0" name="buy_price" value="<?= e($d['buy_price']) ?>"></div>
    <div class="field"><label>موجودی</label><input type="number" min="0" name="stock" value="<?= e($d['stock']) ?>"></div>
    <div class="field"><label>وزن (گرم)</label><input type="number" min="0" name="weight" value="<?= e($d['weight']) ?>"></div>
    <div class="field"><label>نمایش در سایت</label><label><input type="checkbox" name="is_active" <?= $d['is_active'] ? 'checked' : '' ?>> فعال</label></div>
  </div>
  <div class="field" style="margin-top:12px"><label>توضیحات</label><textarea name="description"><?= e($d['description']) ?></textarea></div>

  <h2>مشخصات</h2>
  <div id="specs">
    <?php foreach ($specs as $s): ?><div class="row"><input type="text" name="spec_label[]" placeholder="مثلاً: شارژر" value="<?= e($s['label']) ?>"><input type="text" name="spec_value[]" placeholder="مثلاً: دارد" value="<?= e($s['value']) ?>"><button type="button" class="btn gray sm" onclick="this.parentNode.remove()">حذف</button></div><?php endforeach; ?>
  </div>
  <button type="button" class="btn gray sm" onclick="addSpec()">+ سطر جدید</button>

  <h2>تصاویر</h2>
  <?php if ($imgs): ?><div class="imgs"><?php foreach ($imgs as $i): ?>
    <figure><img src="<?= e($i['path']) ?>" alt=""><label><input type="radio" name="main_img" value="<?= (int)$i['id'] ?>" <?= $i['is_main'] ? 'checked' : '' ?>> تصویر اصلی</label><br><label><input type="checkbox" name="del_img[]" value="<?= (int)$i['id'] ?>"> حذف</label></figure>
  <?php endforeach; ?></div><?php endif; ?>
  <div class="field" style="margin-top:10px"><label>افزودن تصویر (چند تصویر را با هم انتخاب کنید، JPG/PNG/WebP تا ۴ مگابایت)</label><input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></div>
  <p class="muted">قیمت خرید برای محاسبه سود و تراز است و در سایت دیده نمی‌شود. هر بار موجودی را بالا ببرید، همان تعداد با قیمت خرید فعلی به «خریدها» اضافه می‌شود.</p>
  <p class="muted">برای تصویر اصلی بعد از ذخیره، یکی از تصاویر را انتخاب و دوباره ذخیره کنید. اگر انتخاب نکنید، اولین تصویر اصلی می‌شود.</p>

  <div class="row" style="margin-top:14px"><button class="btn">ذخیره</button><a class="btn gray" href="<?= e(admin_url('products')) ?>">بازگشت</a></div>
</form>
<script>
var PI=<?= (float)setting('price_increase', '0') ?>,GD=<?= (float)setting('global_discount', '0') ?>;
function calc(){var p=Math.round((+document.getElementById('price').value||0)*(1+PI/100)),d=GD>0?GD:(+document.getElementById('disc').value||0);document.getElementById('final').value=Math.round(p*(100-d)/100).toLocaleString('en-US')}
document.getElementById('price').oninput=calc;document.getElementById('disc').oninput=calc;
function addSpec(){var r=document.createElement('div');r.className='row';r.innerHTML='<input type="text" name="spec_label[]" placeholder="عنوان"><input type="text" name="spec_value[]" placeholder="مقدار"><button type="button" class="btn gray sm" onclick="this.parentNode.remove()">حذف</button>';document.getElementById('specs').appendChild(r)}
</script>
<?php admin_footer();
