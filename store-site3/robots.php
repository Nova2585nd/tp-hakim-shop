<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /api/\nDisallow: /payment/\nDisallow: /checkout\nDisallow: /success\nDisallow: /failed\n\nSitemap: " . site_url() . "/sitemap.xml\n";
