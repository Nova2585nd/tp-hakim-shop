<?php
/* حسابداری، فروش و سود، نمودارها، خروجی اکسل */

const PLATFORMS = ['website' => 'وبسایت', 'digikala' => 'دیجی‌کالا', 'basalam' => 'باسلام', 'in_person' => 'خرید حضوری'];
const PAY_METHODS = ['online' => 'پرداخت آنلاین', 'snapppay' => 'اسنپ‌پی', 'digipay' => 'دیجی‌پی', 'torobpay' => 'ترب‌پی', 'cash' => 'نقدی', 'pos' => 'کارتخوان', 'card_transfer' => 'کارت به کارت', 'platform' => 'تسویه پلتفرم', 'other' => 'سایر'];
const GATEWAY_LABELS = ['zibal' => 'پرداخت آنلاین', 'torob' => 'ترب‌پی', 'digipay' => 'دیجی‌پی'];
const JMONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

function j2g($jy, $jm, $jd) {
    $jy += 1595;
    $days = -355668 + (365 * $jy) + ((int)($jy / 33)) * 8 + (int)((($jy % 33) + 3) / 4) + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
    $gy = 400 * (int)($days / 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * (int)(--$days / 36524);
        $days %= 36524;
        if ($days >= 365) $days++;
    }
    $gy += 4 * (int)($days / 1461);
    $days %= 1461;
    if ($days > 365) { $gy += (int)(($days - 1) / 365); $days = ($days - 1) % 365; }
    $gd = $days + 1;
    $sa = [0, 31, (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 13; $gm++) { if ($gd <= $sa[$gm]) break; $gd -= $sa[$gm]; }
    return [$gy, $gm, $gd];
}
function jalali_now() { return g2j((int)date('Y'), (int)date('n'), (int)date('j')); }
function ymd_add($ymd, $n) { return date('Y-m-d', strtotime($ymd . ' ' . ($n >= 0 ? '+' : '') . $n . ' day')); }
function week_start($ymd) { $dow = (int)date('w', strtotime($ymd)); return ymd_add($ymd, -(($dow + 1) % 7)); }   // شنبه
function jyear_start($jy) { list($y, $m, $d) = j2g($jy, 1, 1); return sprintf('%04d-%02d-%02d', $y, $m, $d); }
function jmonth_start($jy, $jm) { if ($jm > 12) { $jy++; $jm = 1; } list($y, $m, $d) = j2g($jy, $jm, 1); return sprintf('%04d-%02d-%02d', $y, $m, $d); }

/* ورودی تاریخ شمسی «۱۴۰۵/۰۹/۰۵ ۱۴:۳۰» یا میلادی → 'Y-m-d H:i:s' (اگر نامعتبر بود: الان) */
function jparse($str) {
    $str = trim(en_digits((string)$str));
    if (!preg_match_all('/\d+/', $str, $m) || count($m[0]) < 3) return now();
    $n = array_map('intval', $m[0]);
    list($y, $mo, $d) = $n;
    if ($y < 1700) list($y, $mo, $d) = j2g($y, $mo, $d);
    if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) return now();
    return sprintf('%04d-%02d-%02d %02d:%02d:00', $y, $mo, $d, min(23, (int)($n[3] ?? 0)), min(59, (int)($n[4] ?? 0)));
}
function jdate_only($datetime) {
    $ts = strtotime($datetime);
    list($y, $m, $d) = g2j((int)date('Y', $ts), (int)date('n', $ts), (int)date('j', $ts));
    return fa_digits(sprintf('%04d/%02d/%02d', $y, $m, $d));
}

/* ---------- دفتر فروش: سفارش‌های وبسایت + فروش‌های دستی، هر کدام یک سطر ---------- */
function ledger_rows(array $f = []) {
    $rows = [];
    $from = $f['from'] ?? null; $to = $f['to'] ?? null; $platform = $f['platform'] ?? '';

    $orders = q_all("SELECT * FROM orders WHERE paid_at IS NOT NULL AND status != 'cancelled' AND acc_hidden = 0");
    $items = [];
    if ($orders) {
        $ids = implode(',', array_map(function ($o) { return (int)$o['id']; }, $orders));
        foreach (q_all("SELECT * FROM order_items WHERE order_id IN ($ids) ORDER BY id") as $it) $items[$it['order_id']][] = $it;
    }
    foreach ($orders as $o) {
        $its = []; $cost = 0;
        foreach ($items[$o['id']] ?? [] as $it) { $its[] = ['title' => $it['title'], 'qty' => (int)$it['qty'], 'unit_price' => (int)$it['unit_price'], 'cost_price' => (int)$it['cost_price']]; $cost += (int)$it['cost_price'] * (int)$it['qty']; }
        $rows[] = ['key' => 'o' . $o['id'], 'kind' => 'web', 'id' => (int)$o['id'], 'sold_at' => $o['paid_at'], 'platform' => 'website', 'platform_label' => 'وبسایت',
            'pay_label' => GATEWAY_LABELS[$o['gateway']] ?? $o['gateway'], 'code' => $o['code'], 'name' => $o['name'], 'phone' => $o['phone'],
            'address' => $o['province'] . '، ' . $o['city'] . '، ' . $o['address'], 'items' => $its,
            'goods' => (int)$o['goods_total'], 'vat' => (int)$o['vat_amount'], 'ship_name' => $o['shipping_name'], 'ship_cost' => (int)$o['shipping_cost'], 'ship_cod' => (int)$o['shipping_cod'],
            'commission' => (int)$o['commission_amount'], 'commission_by' => 'customer', 'final' => (int)$o['payable'], 'cost' => $cost,
            'profit' => (int)$o['goods_total'] - $cost, 'status' => ORDER_STATUSES[$o['status']] ?? $o['status'], 'note' => $o['note']];
    }
    $sales = q_all('SELECT * FROM manual_sales');
    $mitems = [];
    foreach (q_all('SELECT * FROM manual_sale_items ORDER BY id') as $it) $mitems[$it['sale_id']][] = $it;
    foreach ($sales as $s) {
        $its = [];
        foreach ($mitems[$s['id']] ?? [] as $it) $its[] = ['title' => $it['title'], 'qty' => (int)$it['qty'], 'unit_price' => (int)$it['unit_price'], 'cost_price' => (int)$it['cost_price']];
        $bySeller = $s['commission_by'] === 'seller';
        $rows[] = ['key' => 'm' . $s['id'], 'kind' => 'manual', 'id' => (int)$s['id'], 'sold_at' => $s['sold_at'], 'platform' => $s['platform'], 'platform_label' => PLATFORMS[$s['platform']] ?? $s['platform'],
            'pay_label' => PAY_METHODS[$s['pay_method']] ?? $s['pay_method'], 'code' => $s['ref_code'], 'name' => $s['buyer_name'], 'phone' => $s['phone'], 'address' => $s['address'], 'items' => $its,
            'goods' => (int)$s['goods_total'], 'vat' => (int)$s['vat_amount'], 'ship_name' => $s['shipping_name'], 'ship_cost' => (int)$s['shipping_cost'], 'ship_cod' => 0,
            'commission' => (int)$s['commission_amount'], 'commission_by' => $s['commission_by'], 'final' => (int)$s['final_amount'], 'cost' => (int)$s['cost_total'],
            'profit' => (int)$s['goods_total'] - (int)$s['cost_total'] - ($bySeller ? (int)$s['commission_amount'] : 0), 'status' => 'ثبت دستی', 'note' => $s['note']];
    }
    $rows = array_values(array_filter($rows, function ($r) use ($from, $to, $platform) {
        if ($from && $r['sold_at'] < $from) return false;
        if ($to && $r['sold_at'] >= $to) return false;
        if ($platform && $r['platform'] !== $platform) return false;
        return true;
    }));
    usort($rows, function ($a, $b) { return strcmp($b['sold_at'], $a['sold_at']); });
    return $rows;
}

function ledger_totals(array $rows) {
    $t = ['count' => count($rows), 'goods' => 0, 'vat' => 0, 'ship' => 0, 'commission' => 0, 'final' => 0, 'cost' => 0, 'profit' => 0];
    foreach ($rows as $r) {
        $t['goods'] += $r['goods']; $t['vat'] += $r['vat']; $t['ship'] += $r['ship_cost']; $t['commission'] += $r['commission'];
        $t['final'] += $r['final']; $t['cost'] += $r['cost']; $t['profit'] += $r['profit'];
    }
    return $t;
}

function items_text(array $items) {
    $p = [];
    foreach ($items as $it) $p[] = $it['title'] . ' × ' . $it['qty'] . ' @ ' . number_format($it['unit_price']);
    return implode(' | ', $p);
}

/* ---------- بازه‌های زمانی (تقویم شمسی، هفته از شنبه) ---------- */
function period_bounds($name) {
    $today = date('Y-m-d');
    list($jy, $jm) = jalali_now();
    if ($name === 'today') return [$today . ' 00:00:00', ymd_add($today, 1) . ' 00:00:00'];
    if ($name === 'week') { $s = week_start($today); return [$s . ' 00:00:00', ymd_add($s, 7) . ' 00:00:00']; }
    if ($name === 'month') return [jmonth_start($jy, $jm) . ' 00:00:00', jmonth_start($jy, $jm + 1) . ' 00:00:00'];
    if ($name === 'year') return [jyear_start($jy) . ' 00:00:00', jyear_start($jy + 1) . ' 00:00:00'];
    return [null, null];
}

function sales_summary() {
    $rows = ledger_rows();
    $periods = ['today' => 'امروز', 'week' => 'این هفته', 'month' => 'این ماه', 'year' => 'امسال'];
    $sum = [];
    foreach ($periods as $k => $label) {
        list($a, $b) = period_bounds($k);
        $part = array_values(array_filter($rows, function ($r) use ($a, $b) { return $r['sold_at'] >= $a && $r['sold_at'] < $b; }));
        $t = ledger_totals($part); $t['label'] = $label; $sum[$k] = $t;
    }
    // سری‌های نمودار
    $today = date('Y-m-d'); list($jy, $jm) = jalali_now();
    $series = ['day' => [], 'week' => [], 'month' => [], 'year' => []];
    for ($i = 13; $i >= 0; $i--) { $d = ymd_add($today, -$i); $series['day'][$d] = ['label' => mb_substr(jdate_only($d . ' 12:00:00'), 5), 'rev' => 0, 'profit' => 0]; }
    $ws = week_start($today);
    for ($i = 7; $i >= 0; $i--) { $d = ymd_add($ws, -7 * $i); $series['week'][$d] = ['label' => mb_substr(jdate_only($d . ' 12:00:00'), 5), 'rev' => 0, 'profit' => 0]; }
    for ($i = 11; $i >= 0; $i--) { $yy = $jy; $mm = $jm - $i; while ($mm < 1) { $mm += 12; $yy--; } $series['month'][$yy . '-' . $mm] = ['label' => JMONTHS[$mm - 1], 'rev' => 0, 'profit' => 0]; }
    for ($i = 4; $i >= 0; $i--) $series['year'][$jy - $i] = ['label' => fa_digits($jy - $i), 'rev' => 0, 'profit' => 0];
    foreach ($rows as $r) {
        $d = substr($r['sold_at'], 0, 10);
        list($y, $m) = g2j((int)substr($d, 0, 4), (int)substr($d, 5, 2), (int)substr($d, 8, 2));
        $keys = ['day' => $d, 'week' => week_start($d), 'month' => $y . '-' . $m, 'year' => $y];
        foreach ($keys as $k => $key) if (isset($series[$k][$key])) { $series[$k][$key]['rev'] += $r['goods']; $series[$k][$key]['profit'] += $r['profit']; }
    }
    // تراز کلی: همه درآمد (قیمت کالاها) منهای همه خریدها
    $all = ledger_totals($rows);
    $purchases = (int)q_val('SELECT COALESCE(SUM(total), 0) FROM purchases');
    $stockValue = (int)q_val('SELECT COALESCE(SUM(stock * buy_price), 0) FROM products');
    return ['periods' => $sum, 'series' => $series, 'all' => $all, 'purchases' => $purchases, 'balance' => $all['goods'] - $purchases, 'stock_value' => $stockValue];
}

/* ---------- نمودار SVG ---------- */
function money_short($v) {
    $a = abs($v); $sign = $v < 0 ? '-' : '';
    if ($a >= 1e9) $t = round($a / 1e9, 1) . ' میلیارد';
    elseif ($a >= 1e6) $t = round($a / 1e6, 1) . ' میلیون';
    elseif ($a >= 1e3) $t = round($a / 1e3, 1) . ' هزار';
    else $t = (string)$a;
    return $sign . str_replace('.', '٫', fa_digits($t));
}
function svg_bars(array $labels, array $s1, array $s2, array $names, $money = true) {
    $n = count($labels); if (!$n) return '';
    $w = 760; $h = 280; $pl = 64; $pr = 10; $pt = 16; $pb = 46;
    $max = max(1, max($s1), max($s2)); $min = min(0, min($s1), min($s2));
    $rng = $max - $min;
    $y = function ($v) use ($pt, $h, $pb, $min, $rng) { return round($pt + ($h - $pt - $pb) * (1 - ($v - $min) / $rng), 1); };
    $gw = ($w - $pl - $pr) / $n; $bw = max(3, min(26, $gw * 0.34));
    $fmt = function ($v) use ($money) { return $money ? money_short($v) : fa_digits((string)$v); };
    $o = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" xmlns="http://www.w3.org/2000/svg" style="width:100%;height:auto;direction:ltr" role="img">';
    for ($i = 0; $i <= 4; $i++) {
        $v = $min + $rng * $i / 4; $yy = $y($v);
        $o .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $yy . '" y2="' . $yy . '" stroke="#e3e7f3"/><text x="' . ($pl - 6) . '" y="' . ($yy + 4) . '" font-size="10" text-anchor="end" fill="#6b7597">' . e($fmt($v)) . '</text>';
    }
    $z = $y(0);
    $o .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $z . '" y2="' . $z . '" stroke="#9aa5c8"/>';
    foreach ($labels as $i => $lab) {
        $x0 = $pl + ($n - 1 - $i) * $gw;            // قدیمی‌ترین سمت چپ، جدیدترین سمت راست
        $cx = $x0 + $gw / 2;
        foreach ([[$s1[$i], '#1c3a8a', -$bw], [$s2[$i], $s2[$i] < 0 ? '#c0392b' : '#1f9d55', 0]] as $b) {
            $top = $y(max(0, $b[0])); $bot = $y(min(0, $b[0]));
            $o .= '<rect x="' . round($cx + $b[2] + 1, 1) . '" y="' . $top . '" width="' . $bw . '" height="' . max(1, $bot - $top) . '" fill="' . $b[1] . '" rx="2"' . ($i === $n - 1 ? '' : ' opacity=".78"') . '><title>' . e($lab . ': ' . $fmt($b[0])) . '</title></rect>';
        }
        $o .= '<text x="' . round($cx, 1) . '" y="' . ($h - $pb + 16) . '" font-size="10" text-anchor="middle" fill="' . ($i === $n - 1 ? '#1b2340' : '#6b7597') . '"' . ($i === $n - 1 ? ' font-weight="bold"' : '') . '>' . e($lab) . '</text>';
    }
    $o .= '</svg><div class="muted" style="text-align:center;margin-top:4px"><span style="color:#1c3a8a">■</span> ' . e($names[0]) . ' &nbsp; <span style="color:#1f9d55">■</span> ' . e($names[1]) . '</div>';
    return $o;
}

/* ---------- اکسل (xlsx) ---------- */
function xlsx_col($i) { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }

function xlsx_output($filename, array $headers, array $rows, array $totals) {
    $cell = function ($ci, $ri, $v, $style = 0) {
        $ref = xlsx_col($ci) . $ri;
        if (is_int($v) || is_float($v)) return '<c r="' . $ref . '" s="' . ($style ?: 2) . '"><v>' . $v . '</v></c>';
        return '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
    };
    $xml = '';
    $all = array_merge([$headers], $rows, [$totals]);
    foreach ($all as $ri => $row) {
        $isH = $ri === 0; $isT = $ri === count($all) - 1;
        $xml .= '<row r="' . ($ri + 1) . '">';
        foreach ($row as $ci => $v) $xml .= $cell($ci, $ri + 1, $v, $isH ? 1 : ($isT ? (is_numeric($v) && $v !== '' ? 3 : 1) : 0));
        $xml .= '</row>';
    }
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $nCols = count($headers);
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="' . $nCols . '" width="20" customWidth="1"/></cols><sheetData>' . $xml . '</sheetData></worksheet>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="' . $ns . '"><fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><name val="Tahoma"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs></styleSheet>';
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="' . $ns . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="حسابداری" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/worksheets/sheet1.xml' => $sheet,
        'xl/styles.xml' => $styles,
    ];
    if (class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) $zip->addFromString($name, $content);
        $zip->close();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp); @unlink($tmp);
        exit;
    }
    // اگر افزونه zip نبود: CSV با BOM (اکسل باز می‌کند)
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    foreach ($all as $row) fputcsv($out, $row);
    exit;
}
