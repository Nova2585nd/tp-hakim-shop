<?php
$tab = $_GET['tab'] ?? 'general';
$tabs = ['general' => 'عمومی', 'contact' => 'تماس با ما', 'categories' => 'دسته‌بندی‌ها', 'brands' => 'برندها', 'shipping' => 'روش‌های ارسال', 'gateways' => 'درگاه‌های پرداخت', 'slider' => 'اسلایدر', 'account' => 'رمز عبور و پیامک'];
if (!isset($tabs[$tab])) $tab = 'general';
$icons = ['phone' => 'موبایل', 'laptop' => 'لپ‌تاپ', 'washer' => 'لوازم خانگی', 'shirt' => 'پوشاک', 'bottle' => 'آرایشی', 'basket' => 'خواربار', 'dumbbell' => 'ورزش', 'book' => 'کتاب', 'box' => 'عمومی'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['action'] ?? '';
    try {
        if ($a === 'general') {
            foreach (['store_name', 'store_tagline', 'footer_text', 'copyright', 'seo_title', 'seo_description'] as $k) save_setting($k, trim((string)($_POST[$k] ?? '')));
            save_setting('vat_percent', (string)min(100, max(0, (int)en_digits($_POST['vat_percent'] ?? 10))));
            save_setting('logo_height', (string)min(200, max(16, (int)en_digits($_POST['logo_height'] ?? 48))));
            if (!empty($_POST['remove_favicon'])) { delete_upload(setting('favicon')); save_setting('favicon', ''); }
            if ($fav = upload_one($_FILES['favicon'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'b')) { delete_upload(setting('favicon')); save_setting('favicon', $fav); }
            if (!empty($_POST['remove_logo'])) { delete_upload(setting('logo')); save_setting('logo', ''); }
            if ($logo = upload_one($_FILES['logo'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'b')) { delete_upload(setting('logo')); save_setting('logo', $logo); }
            flash('تنظیمات ذخیره شد.');
        }
        elseif ($a === 'gateways') {
            $any = false;
            foreach (['zibal', 'torob', 'digipay'] as $g) {
                $on = !empty($_POST['en_' . $g]);
                save_setting('gw_' . $g . '_enabled', $on ? '1' : '0');
                if ($on && gateway_configured($g)) $any = true;
                if ($g !== 'zibal') save_setting('gw_' . $g . '_percent', (string)max(0, min(50, (float)str_replace(',', '.', en_digits($_POST['pc_' . $g] ?? '9')))));
            }
            if (!$any) { save_setting('gw_zibal_enabled', '1'); throw new RuntimeException('حداقل یک درگاه باید فعال باشد؛ پرداخت آنلاین فعال ماند.'); }
            flash('درگاه‌ها ذخیره شد.');
        }
        elseif ($a === 'gw_test') {
            $g = $_POST['gw'] ?? '';
            if ($g === 'digipay') { save_setting('digipay_exp', '0'); try { digipay_token(true); flash('ورود به دیجی‌پی موفق بود (نام کاربری، رمز و شناسه درست‌اند).'); } catch (Throwable $ex) { gw_log('digipay', 'test-login', 0, $ex->getMessage()); flash('ورود به دیجی‌پی ناموفق: ' . $ex->getMessage(), 'err'); } }
            elseif ($g === 'torob') { save_setting('torob_exp', '0'); try { torob_token(true); list($ok, $m) = torob_eligible(5000000); flash('ورود به ترب‌پی موفق بود. ' . ($ok ? 'برای مبلغ آزمایشی مجاز است.' : 'برای مبلغ آزمایشی (۵۰۰ هزار تومان) مجاز نبود: ' . $m)); } catch (Throwable $ex) { gw_log('torob', 'test-login', 0, $ex->getMessage()); flash('ورود به ترب‌پی ناموفق: ' . $ex->getMessage(), 'err'); } }
        }
        elseif ($a === 'gw_log_clear') { q('DELETE FROM gw_log'); flash('لاگ پاک شد.'); }
        elseif ($a === 'contact') {
            foreach (['phone', 'email', 'address', 'work_hours', 'contact_text'] as $k) save_setting($k, trim((string)($_POST[$k] ?? '')));
            flash('اطلاعات تماس ذخیره شد.');
        }
        elseif ($a === 'cat_save') {
            foreach ((array)($_POST['c'] ?? []) as $cid => $c) {
                q('UPDATE categories SET name = ?, icon = ?, hue = ?, sort = ? WHERE id = ?', [trim($c['name']), isset($icons[$c['icon']]) ? $c['icon'] : 'box', (int)$c['hue'], (int)$c['sort'], $cid]);
            }
            flash('دسته‌بندی‌ها ذخیره شد.');
        }
        elseif ($a === 'cat_add') {
            $slug = strtolower(trim((string)$_POST['id']));
            if (!preg_match('/^[a-z0-9-]{2,30}$/', $slug)) throw new RuntimeException('شناسه دسته باید انگلیسی (حروف کوچک، عدد، خط تیره) باشد.');
            if (trim((string)$_POST['name']) === '') throw new RuntimeException('نام دسته را بنویسید.');
            if (q_val('SELECT 1 FROM categories WHERE id = ?', [$slug])) throw new RuntimeException('این شناسه قبلاً استفاده شده است.');
            q('INSERT INTO categories (id, name, icon, hue, sort) VALUES (?,?,?,?,?)', [$slug, trim($_POST['name']), isset($icons[$_POST['icon']]) ? $_POST['icon'] : 'box', (int)$_POST['hue'], (int)$_POST['sort']]);
            flash('دسته اضافه شد.');
        }
        elseif ($a === 'cat_del') {
            if (q_val('SELECT 1 FROM products WHERE category_id = ? LIMIT 1', [$_POST['id']])) throw new RuntimeException('این دسته کالا دارد؛ اول کالاها را به دسته دیگر ببرید.');
            q('DELETE FROM categories WHERE id = ?', [$_POST['id']]);
            flash('دسته حذف شد.');
        }
        elseif ($a === 'brand_save') {
            foreach ((array)($_POST['b'] ?? []) as $bid => $name) { if (trim($name) !== '') q('UPDATE brands SET name = ? WHERE id = ?', [trim($name), (int)$bid]); }
            flash('برندها ذخیره شد.');
        }
        elseif ($a === 'brand_add') {
            $n = trim((string)$_POST['name']);
            if ($n === '') throw new RuntimeException('نام برند را بنویسید.');
            q('INSERT OR IGNORE INTO brands (name, sort) VALUES (?, 0)', [$n]);
            flash('برند اضافه شد.');
        }
        elseif ($a === 'brand_del') {
            q('UPDATE products SET brand_id = NULL WHERE brand_id = ?', [(int)$_POST['id']]);
            q('DELETE FROM brands WHERE id = ?', [(int)$_POST['id']]);
            flash('برند حذف شد.');
        }
        elseif ($a === 'ship_save' || $a === 'ship_add') {
            $rows = $a === 'ship_add' ? [0 => $_POST['s']] : (array)$_POST['s'];
            foreach ($rows as $sid => $s) {
                $name = trim((string)$s['name']);
                if ($name === '') { if ($a === 'ship_add') throw new RuntimeException('نام روش ارسال را بنویسید.'); continue; }
                $cost = (($s['type'] ?? 'fixed') === 'cod') ? null : max(0, (int)en_digits($s['cost'] ?? 0));
                $vals = [$name, $cost, trim((string)($s['note'] ?? '')), isset($s['active']) ? 1 : 0, (int)($s['sort'] ?? 0)];
                if ($a === 'ship_add') q('INSERT INTO shipping_methods (name, cost, note, is_active, sort) VALUES (?,?,?,?,?)', $vals);
                else q('UPDATE shipping_methods SET name=?, cost=?, note=?, is_active=?, sort=? WHERE id=?', array_merge($vals, [(int)$sid]));
            }
            flash($a === 'ship_add' ? 'روش ارسال اضافه شد.' : 'روش‌های ارسال ذخیره شد.');
        }
        elseif ($a === 'ship_del') { q('DELETE FROM shipping_methods WHERE id = ?', [(int)$_POST['id']]); flash('روش ارسال حذف شد.'); }
        elseif ($a === 'slide_add') {
            $img = upload_one($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 's');
            if (!$img) throw new RuntimeException('یک تصویر برای اسلاید انتخاب کنید.');
            q('INSERT INTO slides (image, title, link, sort, is_active) VALUES (?,?,?,?,1)', [$img, trim((string)$_POST['title']), trim((string)$_POST['link']), (int)$_POST['sort']]);
            flash('اسلاید اضافه شد.');
        }
        elseif ($a === 'slide_save') {
            foreach ((array)$_POST['sl'] as $sid => $s) q('UPDATE slides SET title=?, link=?, sort=?, is_active=? WHERE id=?', [trim($s['title']), trim($s['link']), (int)$s['sort'], isset($s['active']) ? 1 : 0, (int)$sid]);
            flash('اسلایدها ذخیره شد.');
        }
        elseif ($a === 'slide_del') {
            delete_upload(q_val('SELECT image FROM slides WHERE id = ?', [(int)$_POST['id']]));
            q('DELETE FROM slides WHERE id = ?', [(int)$_POST['id']]);
            flash('اسلاید حذف شد.');
        }
        elseif ($a === 'password') {
            $u = q_one('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin_id']]);
            if (!password_verify((string)$_POST['old'], $u['password_hash'])) throw new RuntimeException('رمز فعلی درست نیست.');
            if (mb_strlen((string)$_POST['new']) < 4) throw new RuntimeException('رمز جدید حداقل ۴ کاراکتر باشد.');
            q('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $u['id']]);
            flash('رمز عبور عوض شد.');
        }
        elseif ($a === 'sms_test') {
            $key = (string)$_POST['pattern'];
            $mobile = en_digits(trim((string)$_POST['mobile']));
            $sample = ['paid' => ['نمونه', '123456', '1,000,000 تومان'], 'processing' => ['نمونه', '123456'], 'admin' => ['123456'], 'cancelled' => ['123456']];
            if ($key === 'shipped') $tokens = (function () { $v = ['name' => 'نمونه', 'code' => '123456', 'method' => 'پست', 'amount' => '1,000,000 تومان', '' => '']; $t = []; foreach ((array)cfg('limo.shipped_tokens', []) as $k) $t[] = $v[$k] ?? ''; return $t; })();
            else $tokens = $sample[$key] ?? [];
            $ok = limo_send($key, $tokens, $mobile, null);
            flash($ok ? 'پیامک آزمایشی ارسال شد.' : 'ارسال ناموفق بود. جزئیات در جدول sms_log (و لاگ سرور) ثبت شد.', $ok ? 'ok' : 'err');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
    redirect(admin_url('settings', ['tab' => $tab]));
}

admin_header('تنظیمات', 'settings');
echo '<h1>تنظیمات</h1><div class="tabs">';
foreach ($tabs as $k => $v) echo '<a class="' . ($tab === $k ? 'on' : '') . '" href="' . e(admin_url('settings', ['tab' => $k])) . '">' . $v . '</a>';
echo '</div>';
$post = function ($action) { return '<form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '">'; };
$del = function ($action, $id, $msg = 'حذف شود؟') { return '<form method="post" style="display:inline" onsubmit="return confirm(\'' . $msg . '\')">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . e($id) . '"><button class="btn red sm">حذف</button></form>'; };

if ($tab === 'general'): $logo = setting('logo'); ?>
<div class="card"><?= $post('general') ?>
  <div class="grid">
    <div class="field"><label>نام فروشگاه</label><input type="text" name="store_name" value="<?= e(setting('store_name')) ?>"></div>
    <div class="field"><label>شعار کوتاه</label><input type="text" name="store_tagline" value="<?= e(setting('store_tagline')) ?>"></div>
    <div class="field"><label>اندازه لوگو در هدر (ارتفاع، پیکسل)</label><input type="number" min="16" max="200" name="logo_height" value="<?= e(setting('logo_height', '48')) ?>"></div>
    <div class="field"><label>درصد مالیات بر ارزش افزوده</label><input type="number" min="0" max="100" name="vat_percent" value="<?= e(setting('vat_percent', '10')) ?>"></div>
  </div>
  <div class="field" style="margin-top:12px"><label>لوگو (PNG/JPG/WebP)</label>
    <?php if ($logo) echo '<img src="' . e($logo) . '" alt="" style="height:56px;display:block;margin-bottom:6px"><label><input type="checkbox" name="remove_logo" value="1"> حذف لوگوی فعلی</label><br>'; ?>
    <input type="file" name="logo" accept="image/*"></div>
  <div class="field" style="margin-top:12px"><label>آیکون کوچک سایت (favicon؛ نمایش در تب مرورگر و نتایج گوگل، مربع ۱۲۸×۱۲۸ یا بزرگ‌تر)</label>
    <?php if (setting('favicon')) echo '<img src="' . e(setting('favicon')) . '" alt="" style="height:32px;display:block;margin-bottom:6px"><label><input type="checkbox" name="remove_favicon" value="1"> حذف آیکون فعلی</label><br>'; ?>
    <input type="file" name="favicon" accept="image/png,image/jpeg,image/webp"></div>
  <p class="muted">وقتی لوگو بگذارید، نام فروشگاه کنار لوگوی هدر نشان داده نمی‌شود.</p>
  <div class="field" style="margin-top:12px"><label>توضیح فروشگاه در فوتر</label><textarea name="footer_text"><?= e(setting('footer_text')) ?></textarea></div>
  <div class="field" style="margin-top:12px"><label>متن کپی‌رایت</label><input type="text" name="copyright" value="<?= e(setting('copyright')) ?>" style="width:100%"></div>
  <h2>سئو</h2>
  <div class="field"><label>عنوان صفحه اصلی (Title)</label><input type="text" name="seo_title" value="<?= e(setting('seo_title')) ?>" style="width:100%"></div>
  <div class="field" style="margin-top:10px"><label>توضیح متا (حدود ۱۵۰ کاراکتر)</label><textarea name="seo_description"><?= e(setting('seo_description')) ?></textarea></div>
  <p><button class="btn">ذخیره</button></p></form></div>

<?php elseif ($tab === 'gateways'): $defs = gateway_defs(); ?>
<p class="muted">پرداخت آنلاین (زیبال) پیش‌فرض است. اطلاعات اتصال ترب‌پی و دیجی‌پی (کد پذیرنده، کلید، نام کاربری و رمز عبور) در فایل <code>inc/config.php</code> نوشته می‌شود؛ تا کامل نباشند، درگاه در سایت نمایش داده نمی‌شود.</p>
<div class="card"><?= $post('gateways') ?>
<?php foreach ($defs as $gid => $d): $conf = gateway_configured($gid); ?>
  <div class="card" style="background:#fafbff"><div class="row">
    <b style="min-width:170px"><?= e($d['name']) ?></b>
    <label><input type="checkbox" name="en_<?= $gid ?>" <?= gateway_enabled($gid) ? 'checked' : '' ?>> فعال</label>
    <?php if ($d['installment']): ?><label>درصد کارمزد <input type="number" step="0.1" min="0" max="50" name="pc_<?= $gid ?>" value="<?= e(setting('gw_' . $gid . '_percent', '9')) ?>" style="width:80px"></label><span class="tag">خرید ۴ قسطه</span><?php endif; ?>
    <span class="tag <?= $conf ? 'shipped' : 'off' ?>"><?= $conf ? 'اطلاعات اتصال کامل است' : 'اطلاعات اتصال در config کامل نیست' ?></span>
  </div></div>
<?php endforeach; ?>
  <button class="btn">ذخیره</button></form></div>
<div class="card"><h2 style="margin-top:0">تست اتصال</h2>
  <div class="row"><?= $post('gw_test') ?><input type="hidden" name="gw" value="digipay"><button class="btn gray">تست ورود دیجی‌پی</button></form>
  <?= $post('gw_test') ?><input type="hidden" name="gw" value="torob"><button class="btn gray">تست ورود ترب‌پی</button></form></div></div>
<div class="card"><h2 style="margin-top:0">آخرین خطاهای درگاه‌ها</h2>
<?php $logs = q_all('SELECT * FROM gw_log ORDER BY id DESC LIMIT 20'); if (!$logs) echo '<p class="muted">خطایی ثبت نشده است.</p>'; ?>
<?php foreach ($logs as $l): ?><div style="border-bottom:1px solid #edf0f8;padding:6px 0"><b><?= e($l['gateway']) ?></b> — <?= e($l['action']) ?> — HTTP <?= (int)$l['http'] ?> <span class="muted"><?= e(jdate($l['created_at'])) ?></span><div style="direction:ltr;text-align:left;font-size:12px;word-break:break-all"><?= e($l['response']) ?></div></div><?php endforeach; ?>
<?php if ($logs): ?><?= $post('gw_log_clear') ?><button class="btn red sm" style="margin-top:8px">پاک کردن</button></form><?php endif; ?></div>

<?php elseif ($tab === 'contact'): ?>
<div class="card"><?= $post('contact') ?>
  <div class="grid">
    <div class="field"><label>تلفن</label><input type="text" name="phone" value="<?= e(setting('phone')) ?>"></div>
    <div class="field"><label>ایمیل</label><input type="text" name="email" value="<?= e(setting('email')) ?>"></div>
    <div class="field"><label>ساعت پاسخگویی</label><input type="text" name="work_hours" value="<?= e(setting('work_hours')) ?>" placeholder="هر روز ۹ تا ۲۱"></div>
  </div>
  <div class="field" style="margin-top:12px"><label>نشانی</label><textarea name="address"><?= e(setting('address')) ?></textarea></div>
  <div class="field" style="margin-top:12px"><label>متن صفحه «تماس با ما»</label><textarea name="contact_text"><?= e(setting('contact_text')) ?></textarea></div>
  <p><button class="btn">ذخیره</button></p></form></div>

<?php elseif ($tab === 'categories'): $cats = q_all('SELECT * FROM categories ORDER BY sort, name'); ?>
<p class="muted">دسته‌بندی‌ها همان منوی بالای سایت هستند.</p>
<div class="card"><?= $post('cat_save') ?>
  <?php foreach ($cats as $c): ?><div class="row"><span class="muted" style="width:90px"><?= e($c['id']) ?></span>
    <input type="text" name="c[<?= e($c['id']) ?>][name]" value="<?= e($c['name']) ?>">
    <select name="c[<?= e($c['id']) ?>][icon]"><?php foreach ($icons as $k => $v) echo '<option value="' . $k . '"' . ($c['icon'] === $k ? ' selected' : '') . '>' . $v . '</option>'; ?></select>
    <input type="number" name="c[<?= e($c['id']) ?>][hue]" value="<?= (int)$c['hue'] ?>" style="width:80px" title="رنگ (۰ تا ۳۶۰)">
    <input type="number" name="c[<?= e($c['id']) ?>][sort]" value="<?= (int)$c['sort'] ?>" style="width:70px" title="ترتیب">
    <?= '' ?></div><?php endforeach; ?>
  <button class="btn">ذخیره دسته‌ها</button></form>
  <div style="margin-top:10px"><?php foreach ($cats as $c) echo $del('cat_del', $c['id'], 'حذف دسته ' . e($c['name']) . '؟') . ' '; ?></div></div>
<div class="card"><h2>دسته جدید</h2><?= $post('cat_add') ?><div class="row">
  <input type="text" name="id" placeholder="شناسه انگلیسی مثل mobile" required><input type="text" name="name" placeholder="نام فارسی" required>
  <select name="icon"><?php foreach ($icons as $k => $v) echo '<option value="' . $k . '">' . $v . '</option>'; ?></select>
  <input type="number" name="hue" value="220" style="width:80px"><input type="number" name="sort" value="99" style="width:70px"><button class="btn">افزودن</button></div></form></div>

<?php elseif ($tab === 'brands'): $brands = q_all('SELECT * FROM brands ORDER BY name'); ?>
<div class="card"><?= $post('brand_save') ?>
  <?php foreach ($brands as $b): ?><div class="row"><input type="text" name="b[<?= (int)$b['id'] ?>]" value="<?= e($b['name']) ?>"></div><?php endforeach; ?>
  <?php if ($brands) echo '<button class="btn">ذخیره نام‌ها</button>'; else echo '<p class="muted">برندی ثبت نشده.</p>'; ?></form>
  <div style="margin-top:10px"><?php foreach ($brands as $b) echo '<span style="display:inline-block;margin:2px">' . e($b['name']) . ' ' . $del('brand_del', $b['id'], 'حذف برند؟') . '</span> '; ?></div></div>
<div class="card"><h2>برند جدید</h2><?= $post('brand_add') ?><div class="row"><input type="text" name="name" placeholder="نام برند" required><button class="btn">افزودن</button></div></form></div>

<?php elseif ($tab === 'shipping'): $ms = q_all('SELECT * FROM shipping_methods ORDER BY sort, id'); ?>
<p class="muted">هزینه هر روش یا یک مبلغ ثابت است یا «پس‌کرایه» (در مبلغ سفارش حساب نمی‌شود). روش غیرفعال در صفحه ثبت سفارش خاکستری و بدون امکان انتخاب نشان داده می‌شود.</p>
<div class="card"><?= $post('ship_save') ?>
  <?php foreach ($ms as $m): $cod = $m['cost'] === null; ?><div class="card" style="background:#fafbff"><div class="row">
    <input type="text" name="s[<?= (int)$m['id'] ?>][name]" value="<?= e($m['name']) ?>" placeholder="نام روش">
    <select name="s[<?= (int)$m['id'] ?>][type]"><option value="fixed"<?= $cod ? '' : ' selected' ?>>مبلغ ثابت</option><option value="cod"<?= $cod ? ' selected' : '' ?>>پس‌کرایه</option></select>
    <input type="number" min="0" name="s[<?= (int)$m['id'] ?>][cost]" value="<?= $cod ? '' : (int)$m['cost'] ?>" placeholder="هزینه (تومان)" style="width:140px">
    <input type="number" name="s[<?= (int)$m['id'] ?>][sort]" value="<?= (int)$m['sort'] ?>" style="width:70px" title="ترتیب">
    <label><input type="checkbox" name="s[<?= (int)$m['id'] ?>][active]" <?= $m['is_active'] ? 'checked' : '' ?>> فعال</label></div>
    <input type="text" name="s[<?= (int)$m['id'] ?>][note]" value="<?= e($m['note']) ?>" placeholder="توضیح، مثلاً: مدت ارسال ۲ روز" style="width:100%"></div><?php endforeach; ?>
  <?php if ($ms) echo '<button class="btn">ذخیره روش‌ها</button>'; ?></form>
  <div style="margin-top:10px"><?php foreach ($ms as $m) echo '<span style="margin:2px;display:inline-block">' . e($m['name']) . ' ' . $del('ship_del', $m['id']) . '</span> '; ?></div></div>
<div class="card"><h2>روش ارسال جدید</h2><?= $post('ship_add') ?><div class="row">
  <input type="text" name="s[name]" placeholder="نام روش" required>
  <select name="s[type]"><option value="fixed">مبلغ ثابت</option><option value="cod">پس‌کرایه</option></select>
  <input type="number" min="0" name="s[cost]" placeholder="هزینه (تومان)" style="width:140px"><label><input type="checkbox" name="s[active]" checked> فعال</label></div>
  <input type="text" name="s[note]" placeholder="توضیح، مثلاً: مدت ارسال ۲ روز" style="width:100%"><br><br><button class="btn">افزودن</button></form></div>

<?php elseif ($tab === 'slider'): $sl = q_all('SELECT * FROM slides ORDER BY sort, id'); ?>
<div class="card"><?= $post('slide_save') ?>
  <?php foreach ($sl as $s): ?><div class="row"><img class="thumb" style="width:120px;height:46px" src="<?= e($s['image']) ?>" alt="">
    <input type="text" name="sl[<?= (int)$s['id'] ?>][title]" value="<?= e($s['title']) ?>" placeholder="عنوان (اختیاری)">
    <input type="text" name="sl[<?= (int)$s['id'] ?>][link]" value="<?= e($s['link']) ?>" placeholder="لینک، مثلاً /products?cat=mobile">
    <input type="number" name="sl[<?= (int)$s['id'] ?>][sort]" value="<?= (int)$s['sort'] ?>" style="width:70px">
    <label><input type="checkbox" name="sl[<?= (int)$s['id'] ?>][active]" <?= $s['is_active'] ? 'checked' : '' ?>> فعال</label></div><?php endforeach; ?>
  <?php if ($sl) echo '<button class="btn">ذخیره</button>'; else echo '<p class="muted">اسلایدی ثبت نشده؛ تا آن موقع اسلایدر در سایت نمایش داده نمی‌شود.</p>'; ?></form>
  <div style="margin-top:10px"><?php foreach ($sl as $s) echo '<span style="margin:2px;display:inline-block">اسلاید ' . (int)$s['id'] . ' ' . $del('slide_del', $s['id']) . '</span> '; ?></div></div>
<div class="card"><h2>اسلاید جدید</h2><p class="muted">اندازه پیشنهادی ۱۶۰۰×۶۰۰ پیکسل.</p><?= $post('slide_add') ?><div class="row">
  <input type="file" name="image" accept="image/*" required><input type="text" name="title" placeholder="عنوان (اختیاری)"><input type="text" name="link" placeholder="لینک (اختیاری)"><input type="number" name="sort" value="1" style="width:70px"><button class="btn">افزودن</button></div></form></div>

<?php else: ?>
<div class="card"><h2>تغییر رمز عبور</h2><?= $post('password') ?><div class="row">
  <input type="password" name="old" placeholder="رمز فعلی" required><input type="password" name="new" placeholder="رمز جدید" required><button class="btn">تغییر</button></div></form></div>
<div class="card"><h2>تست پیامک</h2><p class="muted">شماره ادمین‌ها و کد الگوها در فایل inc/config.php تنظیم می‌شود.</p><?= $post('sms_test') ?><div class="row">
  <select name="pattern"><?php foreach (['paid' => 'تأیید سفارش', 'processing' => 'آماده‌سازی', 'shipped' => 'ارسال شده', 'admin' => 'اطلاع به ادمین', 'cancelled' => 'لغو شده'] as $k => $v) echo '<option value="' . $k . '">' . $v . ' (' . (int)cfg('limo.patterns.' . $k) . ')</option>'; ?></select>
  <input type="tel" name="mobile" placeholder="09123456789" required><button class="btn">ارسال آزمایشی</button></div></form></div>
<?php endif; admin_footer();
