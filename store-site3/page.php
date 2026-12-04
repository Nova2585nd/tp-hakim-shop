<?php
/* همه‌ی آدرس‌های فروشگاه (/ ، /products ، /product/12 ...) از اینجا می‌گذرند:
   متای سئو و داده‌ی اولیه داخل قالب index.html تزریق می‌شود. */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/seo.php';
require __DIR__ . '/inc/visits.php';

$path = rtrim(rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/');
$boot = bootstrap_payload();
$meta = seo_for_path($path, $boot);

// آدرس محصول همیشه با اسلاگ درست: اگر فرق داشت ریدایرکت دائمی
if ($meta['status'] === 200 && $meta['type'] === 'product') {
    $want = rawurldecode(parse_url($meta['canonical'], PHP_URL_PATH));
    if ($want !== $path) { header('Location: ' . $meta['canonical'], true, 301); exit; }
}

if ($meta['status'] === 200) track_visit();

$tpl = file_get_contents(__DIR__ . '/index.html');
$tpl = preg_replace('#<title>.*?</title>#s', '', $tpl, 1);
$tpl = preg_replace('#<meta name="description"[^>]*>#', '', $tpl, 1);
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
$tpl = str_replace('<!--SEO_HEAD-->', seo_head($meta), $tpl);
$tpl = str_replace('<!--BOOT-->', '<script>window.__BOOT__=' . $bootJson . ';</script>', $tpl);
$tpl = str_replace('<!--SEO_CONTENT-->', '<div id="seo-content">' . $meta['content'] . '</div>', $tpl);

http_response_code($meta['status']);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
echo $tpl;
