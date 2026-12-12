<?php
declare(strict_types=1);

/**
 * Dashboard ane global search.
 *
 * Badha aankda core services mathi aave chhe, etle dashboard no hisaab
 * bills, payments ane profit page saathe hammesha male chhe.
 */

function pa_dash_status_label(string $s): string
{
    return [
        'new' => 'નવો',
        'confirmed' => 'કન્ફર્મ',
        'ready' => 'તૈયાર',
        'out' => 'ડિલિવરી માટે નીકળ્યો',
        'delivered' => 'ડિલિવર થઈ ગયો',
        'cancelled' => 'રદ',
        'pending' => 'બાકી',
        'assigned' => 'સોંપાયેલ',
        'failed' => 'ન થઈ શકી',
        'rescheduled' => 'તારીખ બદલી',
    ][$s] ?? $s;
}

function pa_dash_slot_label(string $s): string
{
    return [
        'morning' => 'સવાર',
        'afternoon' => 'બપોર',
        'evening' => 'સાંજ',
    ][$s] ?? ($s !== '' ? $s : 'સમય નક્કી નથી');
}

function pa_dash_stat(string $label, string $value, string $sub = '', string $href = ''): string
{
    $h = '<div class="card stat"><div class="stat-label">' . e($label) . '</div>'
        . '<div class="stat-value">' . e($value) . '</div>';
    if ($sub !== '') {
        $h .= '<div class="stat-sub">' . e($sub) . '</div>';
    }
    if ($href !== '') {
        $h .= '<div class="stat-sub"><a href="' . e($href) . '">વિગત જુઓ</a></div>';
    }
    return $h . '</div>';
}

/**
 * CSS bar chart. $data: list of [label, value, display].
 * Badha value 0 hoy to khali haalat no sandesh.
 */
function pa_dash_bars(array $data, string $emptyMsg): string
{
    $max = 0.0;
    foreach ($data as $d) {
        $max = max($max, abs((float)$d[1]));
    }
    if ($data === [] || $max <= 0) {
        return '<div class="empty">' . e($emptyMsg) . '</div>';
    }
    $h = '<div class="chart">';
    foreach ($data as $d) {
        $pct = (int)round(abs((float)$d[1]) / $max * 100);
        $cls = (float)$d[1] < 0 ? 'bar-fill bar-neg' : 'bar-fill';
        $h .= '<div class="bar-row"><span>' . e((string)$d[0]) . '</span>'
            . '<div class="bar"><div class="' . $cls . '" style="width:' . $pct . '%"></div></div>'
            . '<span>' . e((string)$d[2]) . '</span></div>';
    }
    return $h . '</div>';
}

function pa_dash_month_label(string $ym): string
{
    $months = [1 => 'જાન્યુ', 2 => 'ફેબ્રુ', 3 => 'માર્ચ', 4 => 'એપ્રિલ', 5 => 'મે', 6 => 'જૂન',
        7 => 'જુલાઈ', 8 => 'ઓગસ્ટ', 9 => 'સપ્ટે', 10 => 'ઓક્ટો', 11 => 'નવે', 12 => 'ડિસે'];
    $m = (int)substr($ym, 5, 2);
    return ($months[$m] ?? $ym) . ' ' . substr($ym, 2, 2);
}

/** Chhella $n mahina: list of [label, from, to], juno pehlo. */
function pa_dash_months(int $n): array
{
    $out = [];
    $base = new DateTimeImmutable(today());
    for ($i = $n - 1; $i >= 0; $i--) {
        $d = $base->modify('first day of this month')->modify('-' . $i . ' months');
        $out[] = [pa_dash_month_label($d->format('Y-m')), $d->format('Y-m-01'), $d->format('Y-m-t')];
    }
    return $out;
}

function pa_dash_items_summary(int $orderId): string
{
    $items = rows(
        'SELECT oi.item_type, oi.qty, wt.slug, wt.id AS wt_id
           FROM order_items oi LEFT JOIN water_types wt ON wt.id = oi.water_type_id
          WHERE oi.order_id = ? ORDER BY oi.item_type, wt.sort',
        [$orderId]
    );
    $names = [];
    foreach (rows('SELECT id, slug FROM water_types') as $t) {
        $names[(int)$t['id']] = pa_dash_water_name((string)$t['slug']);
    }
    $parts = [];
    foreach ($items as $it) {
        if ($it['item_type'] === 'capsule') {
            $parts[] = num($it['qty']) . ' કેપ્સ્યુલ';
        } else {
            $nm = $names[(int)($it['wt_id'] ?? 0)] ?? 'પાણી';
            $parts[] = num($it['qty']) . ' જાર (' . $nm . ')';
        }
    }
    return $parts === [] ? '-' : implode(', ', $parts);
}

function pa_dash_water_name(string $slug): string
{
    // name_gu from Settings is the label, so an edited name shows everywhere.
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (rows('SELECT slug, name_gu FROM water_types') as $t) {
            $names[(string)$t['slug']] = (string)$t['name_gu'];
        }
    }
    return $names[$slug] ?? $slug;
}

/** Notification ni link salaamat rite: khali ke ajani hoy to dashboard. */
function pa_dash_safe_url(string $u): string
{
    $u = trim($u);
    if ($u === '') {
        return url('dashboard');
    }
    if (str_starts_with($u, '?page=') || str_starts_with($u, 'index.php?page=')
        || str_starts_with($u, 'https://') || str_starts_with($u, 'http://')) {
        return $u;
    }
    // Service kadach fakt slug aape.
    if (preg_match('/^[a-z_]+$/', $u)) {
        return url($u);
    }
    return url('dashboard');
}

function page_dashboard(): void
{
    $t = today();
    // Money figures only for roles that may see profit. A driver gets
    // deliveries and stock, never sales, profit or udhar totals.
    $canMoney = can('profit.view');
    $sum = $canMoney ? profit_summary($t, $t) : [];

    $todayOrders = (int)val(
        "SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND status <> 'cancelled' AND deleted_at IS NULL",
        [$t]
    );
    $pending = rows(
        "SELECT o.*, c.name AS customer_name, c.mobile, c.area, p.name AS driver_name, v.number AS vehicle_number
           FROM orders o
           JOIN customers c ON c.id = o.customer_id
           LEFT JOIN people p ON p.id = o.driver_id
           LEFT JOIN vehicles v ON v.id = o.vehicle_id
          WHERE o.delivery_date = ? AND o.deleted_at IS NULL
            AND o.status NOT IN ('delivered','cancelled')
          ORDER BY FIELD(o.slot,'morning','afternoon','evening'), o.delivery_time IS NULL, o.delivery_time, o.id",
        [$t]
    );
    $totalCustomers = (int)val('SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL AND active = 1');

    $types = rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id');
    $filled = 0.0;
    $filledParts = [];
    foreach ($types as $ty) {
        $b = stock_balance('jar_filled', (int)$ty['id']);
        $filled += $b;
        $filledParts[] = pa_dash_water_name((string)$ty['slug']) . ' ' . num($b);
    }
    $empty = stock_balance('jar_empty');
    $damaged = stock_balance('jar_damaged');
    $withCustomers = stock_balance('jar_customer');
    $capsules = stock_balance('capsule');
    $totalJars = $filled + $empty + $damaged + $withCustomers;

    // Aavta payment reminder: fakt delivered order ke retail na bill,
    // jema kharekhar paisa baaki hoy. Mudat viti gayela pehla.
    $soon = (new DateTimeImmutable($t))->modify('+7 days')->format('Y-m-d');
    $billRows = rows(
        "SELECT b.*, c.name AS customer_name, c.mobile
           FROM bills b
           LEFT JOIN customers c ON c.id = b.customer_id
           LEFT JOIN orders o ON o.id = b.order_id
          WHERE b.deleted_at IS NULL
            AND (b.retail_sale_id IS NOT NULL OR o.status = 'delivered')
            AND COALESCE(b.promise_date, b.due_date) IS NOT NULL
            AND COALESCE(b.promise_date, b.due_date) <= ?
          ORDER BY COALESCE(b.promise_date, b.due_date), b.id
          LIMIT 60",
        [$soon]
    );
    $reminders = [];
    foreach ($billRows as $b) {
        $due = (float)bill_totals((int)$b['id'])['due'];
        if ($due > 0.009) {
            $b['due_amount'] = $due;
            $reminders[] = $b;
        }
    }
    $reminders = array_slice($reminders, 0, 10);

    $notifications = array_slice(notifications_list(), 0, 6);

    echo '<div class="page-head"><h1>ડેશબોર્ડ</h1>'
        . '<div class="flex gap">'
        . '<a class="btn btn-primary" href="' . e(url('orders', ['new' => 1])) . '">નવો ઓર્ડર</a>'
        . '<a class="btn btn-ghost" href="' . e(url('retail')) . '">રિટેલ વેચાણ</a>'
        . '<a class="btn btn-ghost" href="' . e(url('delivery')) . '">આજની ડિલિવરી</a>'
        . '</div></div>';
    echo '<p class="muted mb">આજે, ' . e(in_date($t)) . '</p>';

    // ---- Cards ----
    echo '<div class="cards">';
    echo pa_dash_stat('આજના ઓર્ડર', num($todayOrders), 'આજે ડિલિવરીના, રદ સિવાય', url('orders', ['from' => $t, 'to' => $t]));
    if ($canMoney) {
    echo pa_dash_stat('આજનું વેચાણ', money($sum['sales']), 'ડિલિવર થયેલા ઓર્ડર અને રિટેલ', url('profit'));
    echo pa_dash_stat('આજે મળેલી ચુકવણી', money($sum['received']), 'રોકડ ' . money($sum['cash']) . ', ઓનલાઇન ' . money($sum['online']), url('payments'));
    echo pa_dash_stat('હજી લેવાના બાકી', money($sum['receivables']), 'બધા ગ્રાહકોનું કુલ ઉધાર', url('udhar'));
    echo pa_dash_stat('આજનો ખર્ચ', money($sum['expenses']), 'મંજૂર થયેલા ખર્ચ', url('expenses'));
    echo pa_dash_stat('આજનો નફો', money($sum['profit']), 'ચોખ્ખું વેચાણ બાદ ખર્ચ', url('profit'));
    }
    echo pa_dash_stat('કુલ ગ્રાહકો', num($totalCustomers), '', url('customers'));
    echo pa_dash_stat('કુલ જાર', num($totalJars), 'ગ્રાહકો પાસે ' . num($withCustomers) . ', તૂટેલા ' . num($damaged), url('stock'));
    echo pa_dash_stat('ભરેલા જાર', num($filled), implode(', ', $filledParts), url('stock'));
    echo pa_dash_stat('ખાલી જાર', num($empty), '', url('stock'));
    echo pa_dash_stat('કેપ્સ્યુલ સ્ટોક', num($capsules), '', url('capsules'));
    echo pa_dash_stat('આજે બાકી ડિલિવરી', num(count($pending)), '', url('delivery', ['date' => $t]));
    if (can('bills.view')) {
        echo pa_dash_stat('ચુકવણી રિમાઇન્ડર', num(count($reminders)), 'મુદત વીતી ગયેલા અને આગામી ૭ દિવસ', url('udhar'));
    }
    echo '</div>';

    // Ocha stock ni chetvani
    $lowJar = (float)setting('low_jar_stock', '10');
    $lowCap = (float)setting('low_capsule_stock', '20');
    if ($filled <= $lowJar || $capsules <= $lowCap) {
        echo '<div class="card mt"><h2>સ્ટોકની ચેતવણી</h2>';
        if ($filled <= $lowJar) {
            echo '<p><span class="badge badge-warn">ઓછો સ્ટોક</span> ભરેલા જાર ફક્ત ' . e(num($filled))
                . ' છે. <a href="' . e(url('stock')) . '">પાણી અને જાર સ્ટોક</a></p>';
        }
        if ($capsules <= $lowCap) {
            echo '<p><span class="badge badge-warn">ઓછો સ્ટોક</span> કેપ્સ્યુલ ફક્ત ' . e(num($capsules))
                . ' છે. <a href="' . e(url('capsules')) . '">કેપ્સ્યુલ સ્ટોક</a></p>';
        }
        echo '</div>';
    }

    echo '<div class="grid-2 mt">';

    // ---- Aajni baaki delivery ----
    echo '<div class="card"><h2>આજે બાકી ડિલિવરી</h2>';
    if ($pending === []) {
        echo '<div class="empty">આજે કોઈ ડિલિવરી બાકી નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>ગ્રાહક</th><th>સમય</th><th>સામાન</th><th>સ્થિતિ</th></tr></thead><tbody>';
        foreach ($pending as $o) {
            echo '<tr><td><a href="' . e(url('orders', ['id' => $o['id']])) . '">' . e($o['customer_name']) . '</a>'
                . '<div class="muted">' . e($o['order_no']) . ($o['area'] ? ' · ' . e($o['area']) : '') . '</div>'
                . ($o['mobile'] ? '<div class="muted"><a href="tel:' . e($o['mobile']) . '">' . e($o['mobile']) . '</a></div>' : '')
                . '</td>'
                . '<td>' . e(pa_dash_slot_label((string)$o['slot']))
                . ($o['delivery_time'] ? '<div class="muted">' . e(substr((string)$o['delivery_time'], 0, 5)) . '</div>' : '') . '</td>'
                . '<td>' . e(pa_dash_items_summary((int)$o['id']))
                . ($o['driver_name'] ? '<div class="muted">' . e($o['driver_name']) . ($o['vehicle_number'] ? ' · ' . e($o['vehicle_number']) : '') . '</div>' : '')
                . '</td>'
                . '<td><span class="badge badge-info">' . e(pa_dash_status_label((string)$o['status'])) . '</span></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<p class="mt"><a class="btn btn-sm" href="' . e(url('delivery', ['date' => $t])) . '">ડિલિવરી પેજ ખોલો</a></p>';
    }
    echo '</div>';

    // ---- Payment reminder ane notification ----
    echo '<div>';
    if (can('bills.view')) {
    echo '<div class="card"><h2>ચુકવણી રિમાઇન્ડર</h2>';
    if ($reminders === []) {
        echo '<div class="empty">આગામી ૭ દિવસમાં કોઈ ચુકવણીની મુદત નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>ગ્રાહક</th><th>મુદત</th><th class="right">બાકી</th><th></th></tr></thead><tbody>';
        foreach ($reminders as $b) {
            $when = (string)($b['promise_date'] ?: $b['due_date']);
            $late = $when < $t;
            echo '<tr><td>' . e($b['customer_name'] ?? 'રિટેલ ગ્રાહક')
                . '<div class="muted">' . e($b['bill_no']) . '</div></td>'
                . '<td>' . e(in_date($when))
                . ($late ? ' <span class="badge badge-bad">મુદત વીતી</span>' : '')
                . ($b['promise_date'] ? '<div class="muted">આપવાનું કહ્યું છે</div>' : '') . '</td>'
                . '<td class="right">' . e(money($b['due_amount'])) . '</td>'
                . '<td><a class="btn btn-sm btn-ghost" href="' . e(url('bills', ['id' => $b['id']])) . '">બિલ</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    }
    echo '<div class="card mt"><h2>સૂચનાઓ</h2>';
    if ($notifications === []) {
        echo '<div class="empty">અત્યારે કોઈ સૂચના નથી.</div>';
    } else {
        foreach ($notifications as $n) {
            $level = (string)($n['level'] ?? 'info');
            $badge = ['bad' => 'badge-bad', 'danger' => 'badge-bad', 'warn' => 'badge-warn',
                'warning' => 'badge-warn', 'ok' => 'badge-ok'][$level] ?? 'badge-info';
            echo '<p><span class="badge ' . $badge . '">' . e(in_date(!empty($n['date']) ? (string)$n['date'] : null)) . '</span> '
                . '<a href="' . e(pa_dash_safe_url((string)($n['url'] ?? ''))) . '">' . e($n['title'] ?? '') . '</a>'
                . (!empty($n['detail']) ? '<div class="muted">' . e($n['detail']) . '</div>' : '')
                . '</p>';
        }
        echo '<p class="mt"><a class="btn btn-sm btn-ghost" href="' . e(url('reminders')) . '">બધા રિમાઇન્ડર</a></p>';
    }
    echo '</div>';
    echo '</div>'; // jamni column
    echo '</div>'; // grid-2

    if ($canMoney) {
    // ---- Vachaan no graph, range toggle saathe ----
    $range = getp('range', 'daily');
    if (!in_array($range, ['daily', 'weekly', 'monthly'], true)) {
        $range = 'daily';
    }
    echo '<div class="card mt"><h2>વેચાણ</h2><div class="tabs mb">';
    foreach (['daily' => 'રોજનું (૧૪ દિવસ)', 'weekly' => 'અઠવાડિક (૮ અઠવાડિયા)', 'monthly' => 'માસિક (૬ મહિના)'] as $k => $lbl) {
        echo '<a class="tab' . ($range === $k ? ' active' : '') . '" href="' . e(url('dashboard', ['range' => $k])) . '">' . e($lbl) . '</a>';
    }
    echo '</div>';

    $salesData = [];
    if ($range === 'daily') {
        $base = new DateTimeImmutable($t);
        for ($i = 13; $i >= 0; $i--) {
            $d = $base->modify('-' . $i . ' days')->format('Y-m-d');
            $v = sales_total($d, $d);
            $salesData[] = [in_date($d), $v, money($v)];
        }
    } elseif ($range === 'weekly') {
        // Athvadiyu somvaar thi ravivaar.
        $base = new DateTimeImmutable($t);
        $monday = $base->modify('-' . (((int)$base->format('N')) - 1) . ' days');
        for ($i = 7; $i >= 0; $i--) {
            $from = $monday->modify('-' . ($i * 7) . ' days');
            $to = $from->modify('+6 days');
            $v = sales_total($from->format('Y-m-d'), $to->format('Y-m-d'));
            $salesData[] = [in_date($from->format('Y-m-d')), $v, money($v)];
        }
    } else {
        foreach (pa_dash_months(6) as [$lbl, $from, $to]) {
            $v = sales_total($from, $to);
            $salesData[] = [$lbl, $v, money($v)];
        }
    }
    echo pa_dash_bars($salesData, 'આ ગાળામાં હજી કોઈ વેચાણ નોંધાયું નથી.');
    echo '</div>';

    // ---- Bija graph ----
    $months = pa_dash_months(6);
    $monthSums = [];
    foreach ($months as [$lbl, $from, $to]) {
        $monthSums[] = [$lbl, profit_summary($from, $to)];
    }

    echo '<div class="grid-2 mt">';

    echo '<div class="card"><h2>આવક અને ખર્ચ (૬ મહિના)</h2>';
    $ie = [];
    foreach ($monthSums as [$lbl, $s]) {
        $ie[] = [$lbl . ' વેચાણ', (float)$s['sales'], money($s['sales'])];
        $ie[] = [$lbl . ' ખર્ચ', (float)$s['expenses'], money($s['expenses'])];
    }
    echo pa_dash_bars($ie, 'છેલ્લા ૬ મહિનામાં વેચાણ કે ખર્ચ નોંધાયો નથી.');
    echo '</div>';

    echo '<div class="card"><h2>નફો અને નુકસાન (૬ મહિના)</h2>';
    $pl = [];
    foreach ($monthSums as [$lbl, $s]) {
        $pl[] = [$lbl, (float)$s['profit'], money($s['profit'])];
    }
    echo pa_dash_bars($pl, 'છેલ્લા ૬ મહિનામાં નફો કે નુકસાન નોંધાયો નથી.');
    echo '<p class="muted mt">નફો એટલે ડિસ્કાઉન્ટ પછીનું વેચાણ બાદ મંજૂર ખર્ચ. ઉધાર વેચાણમાં ગણાય છે, મળેલી રોકડમાં નહીં.</p>';
    echo '</div>';

    $mFrom = date('Y-m-01', strtotime($t));
    $cash = received_total($mFrom, $t, true);
    $online = received_total($mFrom, $t, false);
    echo '<div class="card"><h2>આ મહિને રોકડ અને ઓનલાઇન</h2>';
    echo pa_dash_bars([
        ['રોકડ', $cash, money($cash)],
        ['ઓનલાઇન', $online, money($online)],
    ], 'આ મહિને હજી કોઈ ચુકવણી મળી નથી.');
    echo '</div>';

    echo '</div>'; // finance grid
    }
    echo '<div class="grid-2 mt">';
    echo '<div class="card"><h2>જાર સ્ટોક</h2>';
    $jarData = [];
    foreach ($types as $ty) {
        $b = stock_balance('jar_filled', (int)$ty['id']);
        $jarData[] = ['ભરેલા, ' . pa_dash_water_name((string)$ty['slug']), $b, num($b)];
    }
    $jarData[] = ['ખાલી', $empty, num($empty)];
    $jarData[] = ['ગ્રાહકો પાસે', $withCustomers, num($withCustomers)];
    $jarData[] = ['તૂટેલા', $damaged, num($damaged)];
    echo pa_dash_bars($jarData, 'હજી કોઈ જાર સ્ટોકમાં નથી. સ્ટોક પેજ પર જાર ખરીદી નોંધો.');
    echo '</div>';

    echo '</div>';

    if (!can('udhar.view')) {
        return;
    }
    // ---- Sauthi vadhu udhar ----
    $owing = [];
    foreach (rows('SELECT id, name, mobile, area FROM customers WHERE deleted_at IS NULL ORDER BY name') as $c) {
        $bal = customer_balance((int)$c['id']);
        if ((float)$bal['due'] > 0.009) {
            $c['due'] = (float)$bal['due'];
            $c['jars_held'] = (float)$bal['jars_held'];
            $owing[] = $c;
        }
    }
    usort($owing, static fn($a, $b) => $b['due'] <=> $a['due']);
    $top = array_slice($owing, 0, 8);

    echo '<div class="card mt"><h2>સૌથી વધુ ઉધાર વાળા ગ્રાહકો</h2>';
    if ($top === []) {
        echo '<div class="empty">કોઈ ગ્રાહકનું ઉધાર બાકી નથી.</div>';
    } else {
        $data = [];
        foreach ($top as $c) {
            $data[] = [(string)$c['name'], $c['due'], money($c['due'])];
        }
        echo pa_dash_bars($data, 'કોઈ ગ્રાહકનું ઉધાર બાકી નથી.');
        echo '<div class="table-wrap mt"><table><thead><tr><th>ગ્રાહક</th><th>મોબાઇલ</th><th class="right">જાર બાકી</th><th class="right">ઉધાર</th><th></th></tr></thead><tbody>';
        foreach ($top as $c) {
            echo '<tr><td><a href="' . e(url('customers', ['id' => $c['id']])) . '">' . e($c['name']) . '</a>'
                . ($c['area'] ? '<div class="muted">' . e($c['area']) . '</div>' : '') . '</td>'
                . '<td>' . ($c['mobile'] ? '<a href="tel:' . e($c['mobile']) . '">' . e($c['mobile']) . '</a>' : '-') . '</td>'
                . '<td class="right">' . e(num($c['jars_held'])) . '</td>'
                . '<td class="right">' . e(money($c['due'])) . '</td>'
                . '<td><a class="btn btn-sm btn-ghost" href="' . e(url('payments', ['customer_id' => $c['id']])) . '">ચુકવણી લો</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
}

function page_search(): void
{
    $q = trim(getp('q'));
    echo '<div class="page-head"><h1>શોધ</h1></div>';
    echo '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="search">'
        . '<input class="input" type="search" name="q" value="' . e($q) . '" placeholder="ગ્રાહકનું નામ, મોબાઇલ, ઓર્ડર નંબર કે બિલ નંબર">'
        . '<button class="btn btn-primary" type="submit">શોધો</button></form>';

    if ($q === '') {
        echo '<div class="empty mt">શોધવા માટે નામ, મોબાઇલ નંબર, ઓર્ડર નંબર કે બિલ નંબર લખો.</div>';
        return;
    }
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';

    $customers = !can('customers.view') ? [] : rows(
        'SELECT c.*, t.name_gu AS type_name FROM customers c
           LEFT JOIN customer_types t ON t.id = c.type_id
          WHERE c.deleted_at IS NULL
            AND (c.name LIKE ? OR c.mobile LIKE ? OR c.mobile2 LIKE ? OR c.area LIKE ? OR c.address LIKE ?)
          ORDER BY c.name LIMIT 25',
        [$like, $like, $like, $like, $like]
    );
    $orders = !can('orders.view') ? [] : rows(
        'SELECT o.*, c.name AS customer_name, c.mobile FROM orders o
           JOIN customers c ON c.id = o.customer_id
          WHERE o.deleted_at IS NULL
            AND (o.order_no LIKE ? OR c.name LIKE ? OR c.mobile LIKE ?)
          ORDER BY o.delivery_date DESC, o.id DESC LIMIT 25',
        [$like, $like, $like]
    );
    $bills = !can('bills.view') ? [] : rows(
        'SELECT b.*, c.name AS customer_name FROM bills b
           LEFT JOIN customers c ON c.id = b.customer_id
          WHERE b.deleted_at IS NULL
            AND (b.bill_no LIKE ? OR c.name LIKE ? OR c.mobile LIKE ?)
          ORDER BY b.bill_date DESC, b.id DESC LIMIT 25',
        [$like, $like, $like]
    );

    if ($customers === [] && $orders === [] && $bills === []) {
        echo '<div class="empty mt">"' . e($q) . '" માટે કંઈ મળ્યું નથી.</div>';
        return;
    }

    if ($customers !== []) {
        echo '<div class="card mt"><h2>ગ્રાહકો</h2><div class="table-wrap"><table>'
            . '<thead><tr><th>નામ</th><th>મોબાઇલ</th><th>વિસ્તાર</th><th>પ્રકાર</th><th class="right">ઉધાર</th></tr></thead><tbody>';
        foreach ($customers as $c) {
            $bal = customer_balance((int)$c['id']);
            echo '<tr><td><a href="' . e(url('customers', ['id' => $c['id']])) . '">' . e($c['name']) . '</a></td>'
                . '<td>' . e($c['mobile'] ?: '-') . '</td><td>' . e($c['area'] ?: '-') . '</td>'
                . '<td>' . e($c['type_name'] ?? '-') . '</td>'
                . '<td class="right">' . e(can('udhar.view') ? money($bal['due']) : '-') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    if ($orders !== []) {
        echo '<div class="card mt"><h2>ઓર્ડર</h2><div class="table-wrap"><table>'
            . '<thead><tr><th>ઓર્ડર નંબર</th><th>ગ્રાહક</th><th>ડિલિવરી તારીખ</th><th>સામાન</th><th>સ્થિતિ</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            echo '<tr><td><a href="' . e(url('orders', ['id' => $o['id']])) . '">' . e($o['order_no']) . '</a></td>'
                . '<td>' . e($o['customer_name']) . '<div class="muted">' . e($o['mobile']) . '</div></td>'
                . '<td>' . e(in_date((string)$o['delivery_date'])) . '</td>'
                . '<td>' . e(pa_dash_items_summary((int)$o['id'])) . '</td>'
                . '<td><span class="badge badge-info">' . e(pa_dash_status_label((string)$o['status'])) . '</span></td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    if ($bills !== []) {
        echo '<div class="card mt"><h2>બિલ</h2><div class="table-wrap"><table>'
            . '<thead><tr><th>બિલ નંબર</th><th>ગ્રાહક</th><th>તારીખ</th><th class="right">કુલ</th><th class="right">બાકી</th></tr></thead><tbody>';
        foreach ($bills as $b) {
            $bt = bill_totals((int)$b['id']);
            echo '<tr><td><a href="' . e(url('bills', ['id' => $b['id']])) . '">' . e($b['bill_no']) . '</a></td>'
                . '<td>' . e($b['customer_name'] ?? 'રિટેલ ગ્રાહક') . '</td>'
                . '<td>' . e(in_date((string)$b['bill_date'])) . '</td>'
                . '<td class="right">' . e(money($bt['total'])) . '</td>'
                . '<td class="right">' . e(money($bt['due'])) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
}
