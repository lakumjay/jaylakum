<?php
// Shared date filters + filtered exports (Expenses, Fees, Receipts, Salary).
// Exports are built only from the rows a page already fetched for the logged-in
// user's own tenant after its permission check, so an export can never widen
// access. Excel is a real .xlsx and PDF a real PDF, both written in plain PHP
// so no library or server extension is needed.

function validDateParam(string $key): string {
    $v = trim((string)($_GET[$key] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return '';
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : '';
}
function dateRangeParams(): array {
    $from = validDateParam('from'); $to = validDateParam('to');
    if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
    return [$from, $to];
}
function dateRangeLabel(string $from, string $to): string {
    if ($from && $to) return ddmmyyyy($from) . ' to ' . ddmmyyyy($to);
    if ($from) return 'From ' . ddmmyyyy($from);
    if ($to) return 'Up to ' . ddmmyyyy($to);
    return 'All dates';
}
function cleanParams(array $params): array {
    return array_filter($params, fn($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0');
}
function pageUrl(string $page, array $params = []): string {
    return '?' . http_build_query(array_merge(['page' => $page], cleanParams($params)));
}
// Today / This Month / Last Month / All chips. $keep holds the other filters
// (search, category, status...) so a chip never silently drops them.
function datePresetChips(string $page, array $keep, string $from, string $to): string {
    $today = date('Y-m-d');
    $presets = [
        'Today' => [$today, $today],
        'This Month' => [date('Y-m-01'), date('Y-m-t')],
        'Last Month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last month'))],
        'All' => ['', ''],
    ];
    $h = '<div class="preset-row no-print">';
    foreach ($presets as $label => [$f, $t]) {
        $active = ($f === $from && $t === $to) ? ' chip-active' : '';
        $h .= '<a class="chip' . $active . '" href="' . e(pageUrl($page, array_merge($keep, ['from' => $f, 'to' => $t]))) . '">' . e($label) . '</a>';
    }
    return $h . '</div>';
}
function exportButtons(string $page, array $params): string {
    $h = '<div class="export-row no-print"><span class="muted small">Export filtered list:</span>';
    foreach ([['xlsx', 'Excel Sheet'], ['pdf', 'PDF'], ['print', 'Print List']] as [$kind, $label]) {
        $h .= '<a class="btn btn-sm" target="_blank" rel="noopener" href="'
            . e(pageUrl($page, array_merge($params, ['export' => $kind]))) . '">' . e($label) . '</a>';
    }
    return $h . '</div>';
}
function summaryStrip(array $items): string {
    $h = '<div class="summary-strip">';
    foreach ($items as $label => $value) $h .= '<div><span>' . e($label) . '</span><strong>' . e((string)$value) . '</strong></div>';
    return $h . '</div>';
}
function exportClassName(): string {
    $u = currentUser();
    return (string)($u['tenant_name'] ?? APP_NAME);
}

// $rows: list of cell lists (floats stay numbers in Excel). $totalRow: same
// shape or null. Call before echoing the page; exits when ?export= is set.
function handleListExport(string $title, string $subtitle, array $headers, array $rows, ?array $totalRow, string $fileBase): void {
    $kind = (string)($_GET['export'] ?? '');
    if (!in_array($kind, ['xlsx', 'pdf', 'print'], true)) return;
    while (ob_get_level() > 0) ob_end_clean();
    $class = exportClassName();
    $stamp = date('Ymd-His');
    if ($kind === 'xlsx') {
        $data = buildXlsx($class, $title, $subtitle, $headers, $rows, $totalRow);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileBase . '-' . $stamp . '.xlsx"');
        header('Content-Length: ' . strlen($data));
        echo $data; exit;
    }
    if ($kind === 'pdf') {
        $data = buildPdf($class, $title, $subtitle, $headers, $rows, $totalRow);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileBase . '-' . $stamp . '.pdf"');
        header('Content-Length: ' . strlen($data));
        echo $data; exit;
    }
    // Clean print page: only the filtered list, no sidebar or buttons.
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($title) . ' | ' . e($class) . '</title><style>
        body{font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#16324F;margin:24px}
        h1{font-size:20px;margin:0}h2{font-size:15px;margin:4px 0 2px}.sub{color:#555;font-size:12.5px;margin:0 0 14px}
        table{width:100%;border-collapse:collapse;font-size:12.5px}th,td{border:1px solid #D8DCE2;padding:6px 8px;text-align:left}
        th{background:#16324F;color:#fff}tfoot td{font-weight:700;background:#EEF3F6}
        .num{text-align:right;white-space:nowrap}button{min-height:40px;padding:8px 18px;border:0;border-radius:10px;background:#087F83;color:#fff;font-weight:700;margin-bottom:14px}
        @media print{button{display:none}body{margin:8px}}</style></head><body>'
        . '<button onclick="window.print()">Print</button>'
        . '<h1>' . e($class) . '</h1><h2>' . e($title) . '</h2><p class="sub">' . e($subtitle) . '</p><table><thead><tr>';
    foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    if (!$rows) echo '<tr><td colspan="' . count($headers) . '">No records for this filter.</td></tr>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($r as $c) echo '<td' . (is_float($c) || is_int($c) ? ' class="num"' : '') . '>' . e(exportCellText($c)) . '</td>';
        echo '</tr>';
    }
    echo '</tbody>';
    if ($totalRow) {
        echo '<tfoot><tr>';
        foreach ($totalRow as $c) echo '<td' . (is_float($c) || is_int($c) ? ' class="num"' : '') . '>' . e(exportCellText($c)) . '</td>';
        echo '</tr></tfoot>';
    }
    echo '</table><script>window.addEventListener("load",function(){setTimeout(function(){window.print()},250)})</script></body></html>';
    exit;
}
function exportCellText($c): string {
    if ($c === null) return '';
    if (is_float($c)) return number_format($c, 2);
    return (string)$c;
}

// ---- Real .xlsx (stored zip, inline strings, numbers stay numbers) ----
function buildXlsx(string $class, string $title, string $subtitle, array $headers, array $rows, ?array $totalRow): string {
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $colName = function (int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); } return $s; };
    $cell = function (int $c, int $r, $v, int $style = 0) use ($esc, $colName): string {
        $ref = $colName($c) . $r;
        if (is_float($v) || is_int($v)) {
            $s = is_float($v) ? ($style === 1 ? 4 : 3) : $style;
            return '<c r="' . $ref . '" s="' . $s . '"><v>' . $v . '</v></c>';
        }
        if ((string)$v === '') return '';
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
    };
    $widths = [];
    foreach ($headers as $i => $h) {
        $w = mb_strlen($h);
        foreach ($rows as $r) $w = max($w, min(42, mb_strlen(exportCellText($r[$i] ?? ''))));
        $widths[] = max(11, min(44, $w + 3));
    }
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><cols>';
    foreach ($widths as $i => $w) $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    $xml .= '</cols><sheetData>';
    $xml .= '<row r="1">' . $cell(0, 1, $class, 1) . '</row>';
    $xml .= '<row r="2">' . $cell(0, 2, $title, 1) . '</row>';
    $xml .= '<row r="3">' . $cell(0, 3, $subtitle) . '</row>';
    $r = 5;
    $xml .= '<row r="' . $r . '">';
    foreach ($headers as $i => $h) $xml .= $cell($i, $r, $h, 2);
    $xml .= '</row>';
    foreach ($rows as $row) {
        $r++; $xml .= '<row r="' . $r . '">';
        foreach (array_values($row) as $i => $v) $xml .= $cell($i, $r, $v);
        $xml .= '</row>';
    }
    if (!$rows) { $r++; $xml .= '<row r="' . $r . '">' . $cell(0, $r, 'No records for this filter.') . '</row>'; }
    if ($totalRow) {
        $r++; $xml .= '<row r="' . $r . '">';
        foreach (array_values($totalRow) as $i => $v) $xml .= $cell($i, $r, $v, 1);
        $xml .= '</row>';
    }
    $xml .= '</sheetData><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF16324F"/><bgColor rgb="FF16324F"/></patternFill></fill></fills>'
        . '<borders count="1"><border/></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
        . '</cellXfs></styleSheet>';
    $sheetTitle = $esc(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title), 0, 31));
    return zipStored([
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $sheetTitle . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $styles,
        'xl/worksheets/sheet1.xml' => $xml,
    ]);
}
function zipStored(array $files): string {
    $out = ''; $central = '';
    foreach ($files as $name => $data) {
        $crc = crc32($data); $len = strlen($data); $off = strlen($out);
        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0) . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $off) . $name;
    }
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($out), 0);
}

// ---- Real PDF, landscape A4, header repeats on every page ----
// Standard PDF fonts are Latin only, so non-Latin text is transliterated
// where possible. Excel and Print keep the exact Hindi/Gujarati text.
function buildPdf(string $class, string $title, string $subtitle, array $headers, array $rows, ?array $totalRow): string {
    $latin = function (string $s): string {
        $t = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $t === false ? preg_replace('/[^\x20-\x7E]/', '', $s) : $t;
    };
    $esc = fn($s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $latin((string)$s));
    $W = 842; $H = 595; $M = 28; $usable = $W - 2 * $M;
    $weights = [];
    foreach ($headers as $i => $h) {
        $w = strlen($h) + 2;
        foreach ($rows as $r) $w = max($w, min(30, strlen(exportCellText($r[$i] ?? '')) + 2));
        $weights[] = max(9, $w);
    }
    $widths = array_map(fn($w) => $usable * $w / array_sum($weights), $weights);
    $wrap = function (string $s, float $w, float $size) use ($latin): array {
        $max = max(4, (int)(($w - 8) / ($size * 0.52)));
        $lines = [];
        foreach (preg_split('/\s+/', trim($latin($s))) as $word) {
            while (strlen($word) > $max) { $lines[] = substr($word, 0, $max); $word = substr($word, $max); }
            if (!$lines || strlen(end($lines)) + 1 + strlen($word) > $max) $lines[] = $word;
            else $lines[count($lines) - 1] .= ' ' . $word;
        }
        return $lines ?: [''];
    };
    $text = fn(float $x, float $y, string $s, float $size = 9, bool $bold = false, string $rgb = '0.09 0.20 0.31') =>
        $rgb . ' rg BT /' . ($bold ? 'F2' : 'F1') . ' ' . $size . ' Tf ' . round($x, 1) . ' ' . round($y, 1) . ' Td (' . $esc($s) . ') Tj ET' . "\n";
    $pages = []; $ops = ''; $y = 0;
    $startPage = function () use (&$ops, &$y, $class, $title, $subtitle, $headers, $widths, $M, $H, $usable, $text, $wrap) {
        $ops = $text($M, $H - 36, $class, 16, true)
             . $text($M, $H - 54, $title, 12, true)
             . $text($M, $H - 68, $subtitle, 9, false, '0.35 0.38 0.42');
        $y = $H - 82;
        $ops .= '0.09 0.20 0.31 rg ' . $M . ' ' . ($y - 16) . ' ' . $usable . ' 20 re f' . "\n";
        $x = $M;
        foreach ($headers as $i => $h) { $ops .= $text($x + 4, $y - 9, $wrap($h, $widths[$i], 9)[0], 9, true, '1 1 1'); $x += $widths[$i]; }
        $y -= 16;
    };
    $drawRow = function (array $row, bool $bold = false) use (&$ops, &$y, &$pages, $widths, $M, $usable, $text, $wrap, $startPage) {
        $cells = [];
        foreach (array_values($row) as $i => $v) $cells[] = $wrap(exportCellText($v), $widths[$i] ?? 80, 9);
        $h = max(1, max(array_map('count', $cells))) * 11 + 7;
        if ($y - $h < 32) { $pages[] = $ops; $startPage(); }
        if ($bold) $ops .= '0.93 0.95 0.96 rg ' . $M . ' ' . round($y - $h, 1) . ' ' . $usable . ' ' . $h . ' re f' . "\n";
        $x = $M;
        foreach ($cells as $i => $lines) {
            foreach ($lines as $j => $line) $ops .= $text($x + 4, $y - 12 - $j * 11, $line, 9, $bold);
            $x += $widths[$i] ?? 80;
        }
        $y -= $h;
        $ops .= '0.85 0.87 0.89 RG 0.5 w ' . $M . ' ' . round($y, 1) . ' m ' . ($M + $usable) . ' ' . round($y, 1) . ' l S' . "\n";
    };
    $startPage();
    if (!$rows) $drawRow(array_merge(['No records for this filter.'], array_fill(0, max(0, count($headers) - 1), '')));
    foreach ($rows as $r) $drawRow($r);
    if ($totalRow) $drawRow($totalRow, true);
    $pages[] = $ops;

    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $kids = [];
    foreach ($pages as $i => $content) {
        $pageId = 5 + $i * 2; $streamId = $pageId + 1; $kids[] = $pageId . ' 0 R';
        $content .= $text($M, 16, 'Page ' . ($i + 1) . ' of ' . count($pages), 8, false, '0.45 0.47 0.50');
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $W . ' ' . $H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $streamId . ' 0 R >>';
        $objects[$streamId] = '<< /Length ' . strlen($content) . ' >>' . "\nstream\n" . $content . "\nendstream";
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pages) . ' >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n"; $offsets = [];
    foreach ($objects as $id => $body) { $offsets[$id] = strlen($pdf); $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n"; }
    $xref = strlen($pdf); $n = max(array_keys($objects)) + 1;
    $pdf .= "xref\n0 $n\n0000000000 65535 f \n";
    for ($i = 1; $i < $n; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    return $pdf . "trailer\n<< /Size $n /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
}

function filterField(string $label, string $control): string {
    return '<label class="filter-field"><span>' . e($label) . '</span>' . $control . '</label>';
}
function dateFilterFields(string $from, string $to, string $fromLabel = 'From date', string $toLabel = 'To date'): string {
    return filterField($fromLabel, '<input type="date" name="from" value="' . e($from) . '">')
         . filterField($toLabel, '<input type="date" name="to" value="' . e($to) . '">');
}
function selectFilter(string $name, string $label, array $options, string $selected): string {
    $h = '<select name="' . e($name) . '">';
    foreach ($options as $value => $text) $h .= '<option value="' . e((string)$value) . '"' . ((string)$value === $selected ? ' selected' : '') . '>' . e((string)$text) . '</option>';
    return filterField($label, $h . '</select>');
}

// ---- Pagination (20 a page). The React shell loads these GET links with
// fetch, so paging happens without a full page refresh. Callers compute
// totals and exports from the FULL filtered list before slicing a page. ----
function pageSlice(array $rows, int $per = 20): array {
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $per));
    $p = min($pages, max(1, (int)($_GET['p'] ?? 1)));
    return [array_slice($rows, ($p - 1) * $per, $per), $p, $pages, $total];
}
function paginationLinks(string $page, array $params, int $p, int $pages, int $total, int $per = 20): string {
    if ($total === 0) return '';
    $from = ($p - 1) * $per + 1; $to = min($total, $p * $per);
    $h = '<nav class="pager no-print" aria-label="Pages">';
    $h .= $p > 1
        ? '<a class="btn" href="' . e(pageUrl($page, array_merge($params, ['p' => $p - 1]))) . '">&larr; Previous</a>'
        : '<span class="btn pager-off" aria-disabled="true">&larr; Previous</span>';
    $h .= '<span class="pager-info">Page ' . $p . ' of ' . $pages . '<small>Showing ' . $from . ' to ' . $to . ' of ' . $total . '</small></span>';
    $h .= $p < $pages
        ? '<a class="btn" href="' . e(pageUrl($page, array_merge($params, ['p' => $p + 1]))) . '">Next &rarr;</a>'
        : '<span class="btn pager-off" aria-disabled="true">Next &rarr;</span>';
    return $h . '</nav>';
}
