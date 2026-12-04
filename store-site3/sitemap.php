<?php
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/seo.php';
$base = site_url();
$urls = [$base . '/', $base . '/products', $base . '/contact'];
foreach (q_all('SELECT id FROM categories ORDER BY sort') as $c) $urls[] = $base . '/products?cat=' . rawurlencode($c['id']);
foreach (load_products(true) as $p) $urls[] = $base . product_path($p);
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1) . '</loc></url>' . "\n";
echo '</urlset>';
