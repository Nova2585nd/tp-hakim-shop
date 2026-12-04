<?php
/* سئو: متای هر صفحه، داده ساختاریافته، محتوای قابل خواندن برای ربات‌ها */

function seo_abs($path) {
    if ($path === '' || $path === null) return '';
    return preg_match('#^https?://#', $path) ? $path : site_url() . $path;
}
function seo_short($text, $len = 155) {
    $t = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$text)));
    return mb_strlen($t) > $len ? mb_substr($t, 0, $len - 1) . '…' : $t;
}
function product_path($p) { return '/product/' . (int)$p['id'] . '/' . rawurlencode(slugify($p['title'])); }

function seo_for_path($path, array $boot) {
    $store = setting('store_name', 'تجهیزات پزشکی حکیم');
    $tagline = setting('store_tagline');
    $base = site_url();
    $m = [
        'status' => 200, 'robots' => 'index,follow', 'canonical' => $base . ($path === '' ? '/' : $path),
        'title' => $store, 'description' => seo_short(setting('seo_description') ?: setting('footer_text')),
        'image' => seo_abs(setting('logo')), 'type' => 'website', 'jsonld' => [], 'content' => '',
    ];
    $products = $boot['products'];
    $cats = [];
    foreach ($boot['categories'] as $c) $cats[$c['id']] = $c;

    $links = function (array $list, $limit = 60) {
        $h = '<ul>';
        foreach (array_slice($list, 0, $limit) as $p) $h .= '<li><a href="' . e(product_path($p)) . '">' . e($p['title']) . '</a> — ' . e(money($p['price'])) . ' تومان</li>';
        return $h . '</ul>';
    };

    if ($path === '' || $path === '/') {
        $m['title'] = setting('seo_title') ?: ($tagline ? "$store | $tagline" : $store);
        $m['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $store, 'url' => $base . '/',
            'logo' => seo_abs(setting('logo')) ?: null, 'contactPoint' => setting('phone') ? ['@type' => 'ContactPoint', 'telephone' => setting('phone'), 'contactType' => 'customer service', 'availableLanguage' => 'fa'] : null];
        $m['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $store, 'url' => $base . '/',
            'potentialAction' => ['@type' => 'SearchAction', 'target' => $base . '/products?q={search_term_string}', 'query-input' => 'required name=search_term_string']];
        $h = '<h1>' . e($store) . '</h1><p>' . e($m['description']) . '</p><h2>دسته‌بندی‌ها</h2><ul>';
        foreach ($cats as $c) $h .= '<li><a href="/products?cat=' . e($c['id']) . '">' . e($c['name']) . '</a></li>';
        $m['content'] = $h . '</ul><h2>پرفروش‌ترین‌ها</h2>' . $links($products, 24);
    }
    elseif ($path === '/products') {
        $cat = $_GET['cat'] ?? '';
        if ($cat !== '' && isset($cats[$cat])) {
            $list = array_values(array_filter($products, function ($p) use ($cat) { return $p['cat'] === $cat; }));
            $m['title'] = 'خرید ' . $cats[$cat]['name'] . ' | قیمت و خرید اینترنتی | ' . $store;
            $m['description'] = 'خرید اینترنتی ' . $cats[$cat]['name'] . ' از ' . $store . ' با قیمت مناسب و ارسال به سراسر ایران. ' . fa_digits(count($list)) . ' کالا موجود است.';
            $m['canonical'] = $base . '/products?cat=' . rawurlencode($cat);
            $m['content'] = '<h1>' . e($cats[$cat]['name']) . '</h1>' . $links($list);
            $items = []; foreach (array_slice($list, 0, 30) as $i => $p) $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => $base . product_path($p)];
            $m['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => $items];
        } else {
            $m['title'] = 'همه کالاها | ' . $store;
            $m['description'] = 'فهرست کامل کالاهای ' . $store . ' با قیمت و موجودی به‌روز.';
            $m['canonical'] = $base . '/products';
            $m['content'] = '<h1>همه کالاها</h1>' . $links($products);
            if (!empty($_GET['q']) || !empty($_GET['sort']) || !empty($_GET['page']) || ($cat !== '' && !isset($cats[$cat]))) $m['robots'] = 'noindex,follow';
        }
    }
    elseif (preg_match('#^/product/(\d+)(?:/.*)?$#u', $path, $mm)) {
        $found = null;
        foreach ($products as $p) if ($p['id'] === (int)$mm[1]) { $found = $p; break; }
        if (!$found) { $m['status'] = 404; $m['robots'] = 'noindex'; $m['title'] = 'کالا پیدا نشد | ' . $store; $m['content'] = '<h1>کالا پیدا نشد</h1>'; return $m; }
        $p = $found;
        $m['canonical'] = $base . product_path($p);
        $m['type'] = 'product';
        $m['title'] = $p['title'] . ($p['brand'] ? ' | ' . $p['brand'] : '') . ' | خرید از ' . $store;
        $m['description'] = seo_short($p['desc'] ?: ($p['title'] . ' با قیمت ' . money($p['price']) . ' تومان در ' . $store));
        if ($p['image']) $m['image'] = seo_abs($p['image']);
        $offer = ['@type' => 'Offer', 'url' => $m['canonical'], 'priceCurrency' => 'IRR', 'price' => (string)($p['price'] * 10),
                  'availability' => $p['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'itemCondition' => 'https://schema.org/NewCondition'];
        $ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['title'], 'description' => seo_short($p['desc'], 300),
               'sku' => $p['sku'] ?: (string)$p['id'], 'image' => array_map('seo_abs', $p['images']), 'offers' => $offer];
        if ($p['brand']) $ld['brand'] = ['@type' => 'Brand', 'name' => $p['brand']];
        $m['jsonld'][] = $ld;
        $crumbs = [['خانه', $base . '/']];
        if (isset($cats[$p['cat']])) $crumbs[] = [$cats[$p['cat']]['name'], $base . '/products?cat=' . rawurlencode($p['cat'])];
        $crumbs[] = [$p['title'], $m['canonical']];
        $bl = []; foreach ($crumbs as $i => $c) $bl[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]];
        $m['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $bl];
        $h = '<h1>' . e($p['title']) . '</h1>';
        if ($p['image']) $h .= '<img src="' . e($p['image']) . '" alt="' . e($p['title']) . '" width="400">';
        $h .= '<p>قیمت: ' . e(money($p['price'])) . ' تومان</p><p>' . e($p['desc']) . '</p>';
        if ((array)$p['specs']) { $h .= '<h2>مشخصات</h2><table>'; foreach ((array)$p['specs'] as $k => $v) $h .= '<tr><th>' . e($k) . '</th><td>' . e($v) . '</td></tr>'; $h .= '</table>'; }
        $m['content'] = $h;
    }
    elseif ($path === '/contact') {
        $m['title'] = 'تماس با ما | ' . $store;
        $m['description'] = 'راه‌های ارتباط با ' . $store . ': تلفن، ایمیل و نشانی.';
        $h = '<h1>تماس با ما</h1>';
        if (setting('phone')) $h .= '<p>تلفن: ' . e(setting('phone')) . '</p>';
        if (setting('email')) $h .= '<p>ایمیل: ' . e(setting('email')) . '</p>';
        if (setting('address')) $h .= '<p>نشانی: ' . e(setting('address')) . '</p>';
        $m['content'] = $h;
    }
    elseif (in_array($path, ['/checkout', '/success', '/failed'], true)) {
        $m['robots'] = 'noindex,nofollow';
        $m['title'] = ['/checkout' => 'تکمیل سفارش', '/success' => 'پرداخت موفق', '/failed' => 'پرداخت ناموفق'][$path] . ' | ' . $store;
    }
    else {
        $m['status'] = 404; $m['robots'] = 'noindex'; $m['title'] = 'صفحه پیدا نشد | ' . $store;
        $m['content'] = '<h1>صفحه پیدا نشد</h1><p><a href="/">بازگشت به صفحه اصلی</a></p>';
    }
    return $m;
}

function seo_head(array $m) {
    $store = setting('store_name', 'تجهیزات پزشکی حکیم');
    $h  = '<title>' . e($m['title']) . '</title>' . "\n";
    $h .= '<meta name="description" content="' . e($m['description']) . '">' . "\n";
    $h .= '<meta name="robots" content="' . e($m['robots']) . '">' . "\n";
    if (setting('favicon')) $h .= '<link rel="icon" href="' . e(setting('favicon')) . '">' . "\n";
    $h .= '<link rel="canonical" href="' . e($m['canonical']) . '">' . "\n";
    $h .= '<meta property="og:locale" content="fa_IR"><meta property="og:site_name" content="' . e($store) . '">' . "\n";
    $h .= '<meta property="og:type" content="' . e($m['type']) . '"><meta property="og:title" content="' . e($m['title']) . '">' . "\n";
    $h .= '<meta property="og:description" content="' . e($m['description']) . '"><meta property="og:url" content="' . e($m['canonical']) . '">' . "\n";
    if ($m['image']) $h .= '<meta property="og:image" content="' . e($m['image']) . '">' . "\n";
    $h .= '<meta name="twitter:card" content="' . ($m['image'] ? 'summary_large_image' : 'summary') . '">' . "\n";
    foreach ($m['jsonld'] as $ld) {
        $ld = array_filter($ld, function ($v) { return $v !== null; });
        $h .= '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' . "\n";
    }
    return $h;
}
