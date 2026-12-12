<?php
declare(strict_types=1);

/**
 * Reports: every report in the SRS with date filters, an HTML table,
 * CSV, an Excel compatible .xls (it is an HTML table, and the page says
 * so), and a print view for PDF.
 *
 * Downloads are handled at the very top of the page function: output
 * buffers are cleaned, headers are sent and the script exits, because
 * index.php may already have started the layout.
 */

/** @return array<string,string> */
function rp_reports(): array
{
    return [
        'sales' => 'વેચાણ',
        'orders' => 'ઓર્ડર',
        'delivery' => 'ડિલિવરી',
        'customer_ledger' => 'ગ્રાહકનું ખાતું',
        'customer_due' => 'ગ્રાહકની બાકી',
        'payment_collection' => 'ચુકવણી ઉઘરાણી',
        'cash' => 'રોકડ',
        'online' => 'ઓનલાઇન ચુકવણી',
        'expense' => 'ખર્ચ',
        'petrol' => 'પેટ્રોલ',
        'vehicle_maintenance' => 'વાહન જાળવણી',
        'jar_stock' => 'જાર સ્ટોક',
        'capsule_stock' => 'કેપ્સ્યુલ સ્ટોક',
        'discount' => 'વળતર',
        'profit_loss' => 'નફો અને નુકસાન',
        'partner_activity' => 'ભાગીદારની કામગીરી',
    ];
}

function rp_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

/** Plain number for a table cell, so CSV and Excel can add it up. */
function rp_amt(mixed $n): string
{
    return number_format((float)$n, 2, '.', '');
}

function rp_qty(mixed $n): string
{
    $f = (float)$n;
    return $f == floor($f) ? (string)(int)$f : number_format($f, 2, '.', '');
}

/** Date a bill counts as a sale: delivery day, or the retail bill day. */
function rp_sale_date_expr(): string
{
    return "CASE WHEN b.retail_sale_id IS NOT NULL THEN b.bill_date ELSE COALESCE(DATE(o.delivered_at), o.delivery_date) END";
}

function rp_recognised_expr(): string
{
    return "(b.retail_sale_id IS NOT NULL OR (o.status = 'delivered' AND o.deleted_at IS NULL))";
}

/**
 * Billed and paid for one customer, split into before the period and
 * inside it. Two queries, so an opening balance is always honest.
 *
 * @return array{opening:float,billed:float,paid:float,closing:float}
 */
function rp_customer_period(int $customerId, string $from, string $to): array
{
    $d = rp_sale_date_expr();
    $b = row(
        "SELECT COALESCE(SUM(CASE WHEN $d < ? THEN b.total ELSE 0 END),0) AS before_amt,
                COALESCE(SUM(CASE WHEN $d BETWEEN ? AND ? THEN b.total ELSE 0 END),0) AS in_amt
           FROM bills b LEFT JOIN orders o ON o.id = b.order_id
          WHERE b.deleted_at IS NULL AND b.customer_id = ? AND " . rp_recognised_expr(),
        [$from, $from, $to, $customerId]
    ) ?? ['before_amt' => 0, 'in_amt' => 0];
    $p = row(
        'SELECT COALESCE(SUM(CASE WHEN payment_date < ? THEN amount ELSE 0 END),0) AS before_amt,
                COALESCE(SUM(CASE WHEN payment_date BETWEEN ? AND ? THEN amount ELSE 0 END),0) AS in_amt
           FROM payments WHERE customer_id = ?',
        [$from, $from, $to, $customerId]
    ) ?? ['before_amt' => 0, 'in_amt' => 0];
    $opening = (float)$b['before_amt'] - (float)$p['before_amt'];
    return [
        'opening' => round($opening, 2),
        'billed' => round((float)$b['in_amt'], 2),
        'paid' => round((float)$p['in_amt'], 2),
        'closing' => round($opening + (float)$b['in_amt'] - (float)$p['in_amt'], 2),
    ];
}

/**
 * @return array{title:string,headers:list<string>,rows:list<list<string>>,note:string}
 */
function rp_build(string $report, string $from, string $to, int $customerId, int $userId): array
{
    $title = rp_reports()[$report] ?? 'અહેવાલ';
    $note = '';
    $headers = [];
    $out = [];
    $custSql = $customerId > 0 ? ' AND b.customer_id = ' . $customerId : '';

    switch ($report) {
        case 'sales':
            $headers = ['તારીખ', 'બિલ નંબર', 'ગ્રાહક', 'પ્રકાર', 'મૂળ રકમ ₹', 'વળતર ₹', 'કુલ ₹'];
            $d = rp_sale_date_expr();
            $list = rows(
                "SELECT $d AS d, b.bill_no, COALESCE(c.name, rs.customer_name, 'છૂટક ગ્રાહક') AS name,
                        CASE WHEN b.retail_sale_id IS NOT NULL THEN 'છૂટક બોટલ' ELSE 'જાર ઓર્ડર' END AS kind,
                        b.subtotal, b.discount_amount, b.total
                   FROM bills b
                   LEFT JOIN orders o ON o.id = b.order_id
                   LEFT JOIN customers c ON c.id = b.customer_id
                   LEFT JOIN retail_sales rs ON rs.id = b.retail_sale_id
                  WHERE b.deleted_at IS NULL AND " . rp_recognised_expr() . "
                    AND $d BETWEEN ? AND ? $custSql
                  ORDER BY d, b.id",
                [$from, $to]
            );
            $tSub = $tDis = $tTot = 0.0;
            foreach ($list as $r) {
                $tSub += (float)$r['subtotal'];
                $tDis += (float)$r['discount_amount'];
                $tTot += (float)$r['total'];
                $out[] = [in_date((string)$r['d']), (string)$r['bill_no'], (string)$r['name'],
                    (string)$r['kind'], rp_amt($r['subtotal']), rp_amt($r['discount_amount']),
                    rp_amt($r['total'])];
            }
            $out[] = ['', '', 'કુલ', '', rp_amt($tSub), rp_amt($tDis), rp_amt($tTot)];
            $note = 'વેચાણ ડિલિવરીના દિવસે ગણાય છે. ઉધાર પણ આમાં છે, મળેલા પૈસા અલગ અહેવાલમાં છે.';
            break;

        case 'orders':
            $headers = ['ઓર્ડર નંબર', 'ઓર્ડર તારીખ', 'ડિલિવરી તારીખ', 'ગ્રાહક', 'મોબાઇલ', 'જાર',
                'કેપ્સ્યુલ', 'વળતર ₹', 'બિલ ₹', 'સ્થિતિ', 'કોણે નોંધ્યો'];
            $statuses = ['new' => 'નવો', 'confirmed' => 'નક્કી', 'ready' => 'તૈયાર',
                'out' => 'ડિલિવરી માટે નીકળ્યો', 'delivered' => 'ડિલિવરી થઈ', 'cancelled' => 'રદ'];
            $list = rows(
                "SELECT o.*, c.name AS customer_name, c.mobile, b.total AS bill_total,
                        u.name AS created_name,
                        (SELECT COALESCE(SUM(qty),0) FROM order_items
                          WHERE order_id = o.id AND item_type = 'jar') AS jars,
                        (SELECT COALESCE(SUM(qty),0) FROM order_items
                          WHERE order_id = o.id AND item_type = 'capsule') AS capsules
                   FROM orders o
                   JOIN customers c ON c.id = o.customer_id
                   LEFT JOIN bills b ON b.order_id = o.id AND b.deleted_at IS NULL
                   LEFT JOIN users u ON u.id = o.created_by
                  WHERE o.deleted_at IS NULL AND o.order_date BETWEEN ? AND ?"
                    . ($customerId > 0 ? ' AND o.customer_id = ' . $customerId : '')
                    . ' ORDER BY o.order_date, o.id',
                [$from, $to]
            );
            foreach ($list as $r) {
                $out[] = [(string)$r['order_no'], in_date((string)$r['order_date']),
                    in_date($r['delivery_date'] ?? null), (string)$r['customer_name'],
                    (string)($r['mobile'] ?? ''), rp_qty($r['jars']), rp_qty($r['capsules']),
                    rp_amt($r['discount_amount']), rp_amt($r['bill_total'] ?? 0),
                    $statuses[(string)$r['status']] ?? (string)$r['status'],
                    (string)($r['created_name'] ?? '')];
            }
            break;

        case 'delivery':
            $headers = ['ડિલિવરી તારીખ', 'સમય', 'ગાળો', 'ઓર્ડર નંબર', 'ગ્રાહક', 'વિસ્તાર', 'જાર',
                'કેપ્સ્યુલ', 'ડ્રાઇવર', 'વાહન', 'સ્થિતિ', 'નીકળ્યા', 'પહોંચ્યા', 'કલાક'];
            $slots = ['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'];
            $states = ['pending' => 'બાકી', 'assigned' => 'સોંપી', 'out' => 'નીકળી',
                'delivered' => 'થઈ ગઈ', 'failed' => 'ન થઈ', 'rescheduled' => 'ફરી ગોઠવી'];
            $list = rows(
                "SELECT o.*, c.name AS customer_name, c.area, pe.name AS driver_name,
                        v.number AS vehicle_number,
                        (SELECT COALESCE(SUM(qty),0) FROM order_items
                          WHERE order_id = o.id AND item_type = 'jar') AS jars,
                        (SELECT COALESCE(SUM(qty),0) FROM order_items
                          WHERE order_id = o.id AND item_type = 'capsule') AS capsules
                   FROM orders o
                   JOIN customers c ON c.id = o.customer_id
                   LEFT JOIN people pe ON pe.id = o.driver_id
                   LEFT JOIN vehicles v ON v.id = o.vehicle_id
                  WHERE o.deleted_at IS NULL AND o.status <> 'cancelled'
                    AND o.delivery_date BETWEEN ? AND ?"
                    . ($customerId > 0 ? ' AND o.customer_id = ' . $customerId : '')
                    . ' ORDER BY o.delivery_date, o.slot, o.delivery_time, o.id',
                [$from, $to]
            );
            foreach ($list as $r) {
                $hours = '';
                if (!empty($r['out_at']) && !empty($r['delivered_at'])) {
                    $hours = number_format(
                        max(0, strtotime((string)$r['delivered_at']) - strtotime((string)$r['out_at'])) / 3600,
                        2, '.', ''
                    );
                }
                $out[] = [in_date($r['delivery_date'] ?? null),
                    !empty($r['delivery_time']) ? substr((string)$r['delivery_time'], 0, 5) : '',
                    $slots[(string)($r['slot'] ?? '')] ?? (string)($r['slot'] ?? ''),
                    (string)$r['order_no'], (string)$r['customer_name'], (string)($r['area'] ?? ''),
                    rp_qty($r['jars']), rp_qty($r['capsules']),
                    (string)($r['driver_name'] ?? ''), (string)($r['vehicle_number'] ?? ''),
                    $states[(string)($r['delivery_status'] ?? '')] ?? (string)($r['delivery_status'] ?? ''),
                    (string)($r['out_at'] ?? ''), (string)($r['delivered_at'] ?? ''), $hours];
            }
            break;

        case 'customer_ledger':
            if ($customerId <= 0) {
                $headers = ['ગ્રાહક', 'મોબાઇલ', 'શરૂઆતની બાકી ₹', 'આ ગાળાની ખરીદી ₹',
                    'આ ગાળામાં મળ્યા ₹', 'છેલ્લી બાકી ₹', 'એડવાન્સ ₹'];
                foreach (rows('SELECT * FROM customers WHERE deleted_at IS NULL ORDER BY name') as $c) {
                    $p = rp_customer_period((int)$c['id'], $from, $to);
                    if ($p['opening'] == 0.0 && $p['billed'] == 0.0 && $p['paid'] == 0.0) {
                        continue;
                    }
                    $out[] = [(string)$c['name'], (string)($c['mobile'] ?? ''),
                        rp_amt(max($p['opening'], 0)), rp_amt($p['billed']), rp_amt($p['paid']),
                        rp_amt(max($p['closing'], 0)), rp_amt(max(-$p['closing'], 0))];
                }
                $note = 'એક ગ્રાહક પસંદ કરશો તો એની દરેક એન્ટ્રી સાથેનું આખું ખાતું મળશે.';
                break;
            }
            $customer = row('SELECT * FROM customers WHERE id = ?', [$customerId]);
            $title .= ' - ' . (string)($customer['name'] ?? '');
            $headers = ['તારીખ', 'વિગત', 'ઉધાર ₹', 'જમા ₹', 'બાકી ₹'];
            $period = rp_customer_period($customerId, $from, $to);
            $balance = $period['opening'];
            $out[] = [in_date($from), 'શરૂઆતની બાકી', '', '', rp_amt($balance)];
            $d = rp_sale_date_expr();
            $events = [];
            foreach (rows(
                "SELECT $d AS d, b.bill_no, b.total, b.discount_amount, b.discount_reason
                   FROM bills b LEFT JOIN orders o ON o.id = b.order_id
                  WHERE b.deleted_at IS NULL AND b.customer_id = ? AND " . rp_recognised_expr() . "
                    AND $d BETWEEN ? AND ?",
                [$customerId, $from, $to]
            ) as $r) {
                $text = 'બિલ ' . (string)$r['bill_no'];
                if ((float)$r['discount_amount'] > 0) {
                    $text .= ' (વળતર ' . money($r['discount_amount'])
                        . (!empty($r['discount_reason']) ? ', ' . (string)$r['discount_reason'] : '') . ')';
                }
                $events[] = ['d' => (string)$r['d'], 'sort' => 0, 'text' => $text,
                    'debit' => (float)$r['total'], 'credit' => 0.0];
            }
            $kinds = ['normal' => 'ચુકવણી', 'advance' => 'એડવાન્સ', 'reversal' => 'ઉલટાવેલી ચુકવણી'];
            foreach (rows(
                'SELECT p.*, pm.name_gu AS mode_name, b.bill_no, pe.name AS collected_name
                   FROM payments p
                   JOIN payment_modes pm ON pm.id = p.mode_id
                   LEFT JOIN bills b ON b.id = p.bill_id
                   LEFT JOIN people pe ON pe.id = p.collected_by
                  WHERE p.customer_id = ? AND p.payment_date BETWEEN ? AND ?',
                [$customerId, $from, $to]
            ) as $r) {
                $text = ($kinds[(string)$r['kind']] ?? 'ચુકવણી') . ' - ' . (string)$r['mode_name'];
                if (!empty($r['bill_no'])) {
                    $text .= ' - બિલ ' . (string)$r['bill_no'];
                }
                if (!empty($r['collected_name'])) {
                    $text .= ' - ' . (string)$r['collected_name'];
                }
                if (!empty($r['remark'])) {
                    $text .= ' - ' . (string)$r['remark'];
                }
                $events[] = ['d' => (string)$r['payment_date'], 'sort' => 1, 'text' => $text,
                    'debit' => 0.0, 'credit' => (float)$r['amount']];
            }
            usort($events, static fn (array $a, array $b): int =>
                [$a['d'], $a['sort']] <=> [$b['d'], $b['sort']]);
            foreach ($events as $ev) {
                $balance = round($balance + $ev['debit'] - $ev['credit'], 2);
                $out[] = [in_date($ev['d']), $ev['text'],
                    $ev['debit'] != 0.0 ? rp_amt($ev['debit']) : '',
                    $ev['credit'] != 0.0 ? rp_amt($ev['credit']) : '',
                    rp_amt($balance)];
            }
            $bal = customer_balance($customerId);
            $note = 'આજની સ્થિતિ: બાકી ' . money($bal['due'] ?? 0)
                . ', એડવાન્સ ' . money($bal['advance'] ?? 0)
                . ', ગ્રાહક પાસે જાર ' . num($bal['jars_held'] ?? 0) . '.';
            break;

        case 'customer_due':
            $headers = ['ગ્રાહક', 'મોબાઇલ', 'વિસ્તાર', 'બાકી ₹', 'છેલ્લું બિલ', 'ગ્રાહક પાસે જાર'];
            $totalDue = 0.0;
            $d = rp_sale_date_expr();
            foreach (rows('SELECT * FROM customers WHERE deleted_at IS NULL ORDER BY name') as $c) {
                if ($customerId > 0 && (int)$c['id'] !== $customerId) {
                    continue;
                }
                $p = rp_customer_period((int)$c['id'], '1000-01-01', $to);
                $due = max($p['closing'], 0);
                if ($due <= 0.001) {
                    continue;
                }
                $last = val(
                    "SELECT MAX($d) FROM bills b LEFT JOIN orders o ON o.id = b.order_id
                      WHERE b.deleted_at IS NULL AND b.customer_id = ? AND " . rp_recognised_expr(),
                    [(int)$c['id']]
                );
                $totalDue += $due;
                $out[] = [(string)$c['name'], (string)($c['mobile'] ?? ''), (string)($c['area'] ?? ''),
                    rp_amt($due), in_date($last === null ? null : (string)$last),
                    rp_qty(customer_balance((int)$c['id'])['jars_held'] ?? 0)];
            }
            $out[] = ['કુલ', '', '', rp_amt($totalDue), '', ''];
            $note = in_date($to) . ' સુધીની બાકી. શરૂઆતની તારીખ આ અહેવાલમાં ગણાતી નથી, કારણ કે બાકી આખા ખાતાની હોય છે.';
            break;

        case 'payment_collection':
            $headers = ['તારીખ', 'ગ્રાહક', 'બિલ', 'રકમ ₹', 'રીત', 'પ્રકાર', 'ટ્રાન્ઝેક્શન',
                'કોણે લીધા', 'કોણે નોંધ્યા', 'નોંધ'];
            $kinds = ['normal' => 'સામાન્ય', 'advance' => 'એડવાન્સ', 'reversal' => 'ઉલટાવેલી'];
            $list = rows(
                'SELECT p.*, c.name AS customer_name, b.bill_no, pm.name_gu AS mode_name,
                        pe.name AS collected_name, u.name AS entered_name
                   FROM payments p
                   LEFT JOIN customers c ON c.id = p.customer_id
                   LEFT JOIN bills b ON b.id = p.bill_id
                   JOIN payment_modes pm ON pm.id = p.mode_id
                   LEFT JOIN people pe ON pe.id = p.collected_by
                   LEFT JOIN users u ON u.id = p.entered_by
                  WHERE p.payment_date BETWEEN ? AND ?'
                    . ($customerId > 0 ? ' AND p.customer_id = ' . $customerId : '')
                    . ' ORDER BY p.payment_date, p.id',
                [$from, $to]
            );
            $total = 0.0;
            foreach ($list as $r) {
                $total += (float)$r['amount'];
                $out[] = [in_date((string)$r['payment_date']),
                    (string)($r['customer_name'] ?? 'છૂટક'), (string)($r['bill_no'] ?? 'ખાતામાં'),
                    rp_amt($r['amount']), (string)$r['mode_name'],
                    $kinds[(string)$r['kind']] ?? (string)$r['kind'],
                    (string)($r['txn_id'] ?? ''), (string)($r['collected_name'] ?? ''),
                    (string)($r['entered_name'] ?? ''), (string)($r['remark'] ?? '')];
            }
            $out[] = ['', 'કુલ', '', rp_amt($total), '', '', '', '', '', ''];
            $note = 'ઉલટાવેલી એન્ટ્રી ઓછી રકમ તરીકે આવે છે, એટલે કુલ ચોખ્ખો છે.';
            break;

        case 'cash':
        case 'online':
            $isCash = $report === 'cash' ? 1 : 0;
            $headers = ['તારીખ', 'વિગત', 'રીત', 'આવક ₹', 'જાવક ₹', 'બાકી ₹'];
            $opening = (float)val(
                'SELECT COALESCE(SUM(p.amount),0) FROM payments p
                   JOIN payment_modes pm ON pm.id = p.mode_id
                  WHERE pm.is_cash = ? AND p.payment_date < ?',
                [$isCash, $from]
            ) - (float)val(
                "SELECT COALESCE(SUM(x.amount),0) FROM expenses x
                   JOIN payment_modes pm ON pm.id = x.mode_id
                  WHERE pm.is_cash = ? AND x.status = 'approved' AND x.expense_date < ?",
                [$isCash, $from]
            );
            $balance = round($opening, 2);
            $out[] = [in_date($from), 'શરૂઆતની બાકી', '', '', '', rp_amt($balance)];
            $events = [];
            foreach (rows(
                'SELECT p.payment_date AS d, p.amount, pm.name_gu AS mode_name,
                        c.name AS customer_name, b.bill_no
                   FROM payments p
                   JOIN payment_modes pm ON pm.id = p.mode_id
                   LEFT JOIN customers c ON c.id = p.customer_id
                   LEFT JOIN bills b ON b.id = p.bill_id
                  WHERE pm.is_cash = ? AND p.payment_date BETWEEN ? AND ?',
                [$isCash, $from, $to]
            ) as $r) {
                $events[] = ['d' => (string)$r['d'], 'sort' => 0,
                    'text' => 'ચુકવણી - ' . (string)($r['customer_name'] ?? 'છૂટક')
                        . (!empty($r['bill_no']) ? ' - ' . (string)$r['bill_no'] : ''),
                    'mode' => (string)$r['mode_name'], 'in' => (float)$r['amount'], 'out' => 0.0];
            }
            foreach (rows(
                "SELECT x.expense_date AS d, x.amount, x.description, pm.name_gu AS mode_name,
                        ec.name_gu AS category_name
                   FROM expenses x
                   JOIN payment_modes pm ON pm.id = x.mode_id
                   JOIN expense_categories ec ON ec.id = x.category_id
                  WHERE pm.is_cash = ? AND x.status = 'approved' AND x.expense_date BETWEEN ? AND ?",
                [$isCash, $from, $to]
            ) as $r) {
                $events[] = ['d' => (string)$r['d'], 'sort' => 1,
                    'text' => 'ખર્ચ - ' . (string)$r['category_name']
                        . (!empty($r['description']) ? ' - ' . (string)$r['description'] : ''),
                    'mode' => (string)$r['mode_name'], 'in' => 0.0, 'out' => (float)$r['amount']];
            }
            usort($events, static fn (array $a, array $b): int =>
                [$a['d'], $a['sort']] <=> [$b['d'], $b['sort']]);
            foreach ($events as $ev) {
                $balance = round($balance + $ev['in'] - $ev['out'], 2);
                $out[] = [in_date($ev['d']), $ev['text'], $ev['mode'],
                    $ev['in'] != 0.0 ? rp_amt($ev['in']) : '',
                    $ev['out'] != 0.0 ? rp_amt($ev['out']) : '',
                    rp_amt($balance)];
            }
            $note = 'રીત લખ્યા વગરનો ખર્ચ આમાં આવતો નથી. સેટિંગમાં દરેક રીત રોકડ છે કે નહીં એ નક્કી થાય છે.';
            break;

        case 'expense':
            $headers = ['તારીખ', 'પ્રકાર', 'રકમ ₹', 'રીત', 'કોણે કર્યો', 'કોને આપ્યા', 'વાહન',
                'વિગત', 'નોંધનાર', 'સ્થિતિ'];
            $list = rows(
                'SELECT x.*, ec.name_gu AS category_name, pm.name_gu AS mode_name,
                        pe.name AS spent_name, v.number AS vehicle_number, u.name AS entered_name
                   FROM expenses x
                   JOIN expense_categories ec ON ec.id = x.category_id
                   LEFT JOIN payment_modes pm ON pm.id = x.mode_id
                   LEFT JOIN people pe ON pe.id = x.spent_by
                   LEFT JOIN vehicles v ON v.id = x.vehicle_id
                   LEFT JOIN users u ON u.id = x.entered_by
                  WHERE x.expense_date BETWEEN ? AND ? ORDER BY x.expense_date, x.id',
                [$from, $to]
            );
            $approved = 0.0;
            foreach ($list as $r) {
                if ((string)$r['status'] === 'approved') {
                    $approved += (float)$r['amount'];
                }
                $out[] = [in_date((string)$r['expense_date']), (string)$r['category_name'],
                    rp_amt($r['amount']), (string)($r['mode_name'] ?? ''),
                    (string)($r['spent_name'] ?? ''), (string)($r['paid_to'] ?? ''),
                    (string)($r['vehicle_number'] ?? ''), (string)($r['description'] ?? ''),
                    (string)($r['entered_name'] ?? ''),
                    !empty($r['reversal_of']) ? 'ઉલટાવેલી'
                        : ((string)$r['status'] === 'pending' ? 'મંજૂરી બાકી' : 'મંજૂર')];
            }
            $out[] = ['', 'મંજૂર કુલ', rp_amt($approved), '', '', '', '', '', '', ''];
            break;

        case 'petrol':
        case 'vehicle_maintenance':
            $headers = ['તારીખ', 'વાહન', 'પ્રકાર', 'રકમ ₹', 'ખર્ચનો પ્રકાર', 'કોણે કર્યો', 'નોંધ', 'સ્થિતિ'];
            $kinds = ['petrol' => 'પેટ્રોલ / ડીઝલ', 'maintenance' => 'જાળવણી', 'service' => 'સર્વિસ',
                'repair' => 'રિપેર', 'insurance' => 'વીમો', 'other' => 'બીજું'];
            $kindSql = $report === 'petrol'
                ? "l.kind = 'petrol'"
                : "l.kind IN ('maintenance','service','repair','insurance','other')";
            $list = rows(
                "SELECT l.*, v.number, x.status AS expense_status, ec.name_gu AS category_name,
                        pe.name AS spent_name
                   FROM vehicle_logs l
                   JOIN vehicles v ON v.id = l.vehicle_id
                   LEFT JOIN expenses x ON x.id = l.expense_id
                   LEFT JOIN expense_categories ec ON ec.id = x.category_id
                   LEFT JOIN people pe ON pe.id = x.spent_by
                  WHERE $kindSql AND l.log_date BETWEEN ? AND ?
                  ORDER BY l.log_date, v.number, l.id",
                [$from, $to]
            );
            $total = 0.0;
            foreach ($list as $r) {
                if ((string)($r['expense_status'] ?? '') === 'approved') {
                    $total += (float)$r['amount'];
                }
                $out[] = [in_date((string)$r['log_date']), (string)$r['number'],
                    $kinds[(string)$r['kind']] ?? (string)$r['kind'], rp_amt($r['amount']),
                    (string)($r['category_name'] ?? ''), (string)($r['spent_name'] ?? ''),
                    (string)($r['note'] ?? ''),
                    (string)($r['expense_status'] ?? '') === 'pending' ? 'મંજૂરી બાકી' : 'મંજૂર'];
            }
            $out[] = ['', 'મંજૂર કુલ', '', rp_amt($total), '', '', '', ''];
            $note = 'વાહનની નોંધ સાથે ખર્ચની એક જ એન્ટ્રી થાય છે, એટલે નફામાં બે વાર ગણાતું નથી.';
            break;

        case 'jar_stock':
        case 'capsule_stock':
            $headers = ['તારીખ', 'વસ્તુ', 'પાણીનો પ્રકાર', 'ગ્રાહક', 'જથ્થો', 'કારણ', 'સંદર્ભ', 'નોંધ'];
            $items = ['water_litre' => 'પાણી લિટર', 'jar_filled' => 'ભરેલા જાર',
                'jar_empty' => 'ખાલી જાર', 'jar_damaged' => 'તૂટેલા જાર',
                'jar_customer' => 'ગ્રાહક પાસે જાર', 'capsule' => 'કેપ્સ્યુલ'];
            $itemSql = $report === 'capsule_stock'
                ? "m.item = 'capsule'"
                : "m.item IN ('jar_filled','jar_empty','jar_damaged','jar_customer')";
            $list = rows(
                "SELECT m.*, wt.name_gu AS water_name, c.name AS customer_name
                   FROM stock_movements m
                   LEFT JOIN water_types wt ON wt.id = m.water_type_id
                   LEFT JOIN customers c ON c.id = m.customer_id
                  WHERE $itemSql AND m.movement_date BETWEEN ? AND ?"
                    . ($customerId > 0 ? ' AND m.customer_id = ' . $customerId : '')
                    . ' ORDER BY m.movement_date, m.id',
                [$from, $to]
            );
            foreach ($list as $r) {
                $out[] = [in_date((string)$r['movement_date']),
                    $items[(string)$r['item']] ?? (string)$r['item'],
                    (string)($r['water_name'] ?? ''), (string)($r['customer_name'] ?? ''),
                    rp_qty($r['qty']), (string)($r['reason'] ?? ''),
                    trim((string)($r['ref_type'] ?? '') . ' ' . (string)($r['ref_id'] ?? '')),
                    (string)($r['note'] ?? '')];
            }
            $note = $report === 'capsule_stock'
                ? 'આજનો કેપ્સ્યુલ સ્ટોક ' . num(stock_balance('capsule')) . '.'
                : 'આજનો સ્ટોક: ભરેલા ' . num(stock_balance('jar_filled'))
                    . ', ખાલી ' . num(stock_balance('jar_empty'))
                    . ', તૂટેલા ' . num(stock_balance('jar_damaged'))
                    . ', ગ્રાહકો પાસે ' . num(stock_balance('jar_customer')) . '.';
            break;

        case 'discount':
            $headers = ['તારીખ', 'બિલ', 'ગ્રાહક', 'મૂળ બિલ ₹', 'વળતર ₹', 'છેલ્લી રકમ ₹', 'કારણ', 'કોણે આપ્યું'];
            $list = rows(
                "SELECT b.*, c.name AS customer_name, u.name AS by_name
                   FROM bills b
                   LEFT JOIN orders o ON o.id = b.order_id
                   LEFT JOIN customers c ON c.id = b.customer_id
                   LEFT JOIN users u ON u.id = b.discount_by
                  WHERE b.deleted_at IS NULL AND b.discount_amount > 0
                    AND (o.status IS NULL OR o.status <> 'cancelled')
                    AND b.bill_date BETWEEN ? AND ? $custSql
                  ORDER BY b.bill_date, b.id",
                [$from, $to]
            );
            $total = 0.0;
            foreach ($list as $r) {
                $total += (float)$r['discount_amount'];
                $out[] = [in_date((string)$r['bill_date']), (string)$r['bill_no'],
                    (string)($r['customer_name'] ?? 'છૂટક'), rp_amt($r['subtotal']),
                    rp_amt($r['discount_amount']), rp_amt($r['total']),
                    (string)($r['discount_reason'] ?? ''), (string)($r['by_name'] ?? '')];
            }
            $out[] = ['', '', 'કુલ વળતર', '', rp_amt($total), '', '', ''];
            $note = 'વળતર ખર્ચ નથી. બિલની કુલ રકમ ઘટે છે.';
            break;

        case 'profit_loss':
            $headers = ['વિગત', 'રકમ ₹'];
            $s = profit_summary($from, $to);
            $out[] = ['વેચાણ (વળતર બાદ)', rp_amt($s['sales'] ?? 0)];
            $out[] = ['મળેલા પૈસા', rp_amt($s['received'] ?? 0)];
            $out[] = ['એમાં રોકડા', rp_amt($s['cash'] ?? 0)];
            $out[] = ['એમાં ઓનલાઇન', rp_amt($s['online'] ?? 0)];
            $out[] = ['આપેલું વળતર', rp_amt($s['discounts'] ?? 0)];
            foreach (rows(
                "SELECT ec.name_gu, COALESCE(SUM(x.amount),0) AS amt
                   FROM expenses x JOIN expense_categories ec ON ec.id = x.category_id
                  WHERE x.status = 'approved' AND x.expense_date BETWEEN ? AND ?
                  GROUP BY ec.id, ec.name_gu ORDER BY amt DESC",
                [$from, $to]
            ) as $r) {
                $out[] = ['ખર્ચ - ' . (string)$r['name_gu'], rp_amt($r['amt'])];
            }
            $out[] = ['કુલ મંજૂર ખર્ચ', rp_amt($s['expenses'] ?? 0)];
            $out[] = [(float)($s['profit'] ?? 0) < 0 ? 'નુકસાન' : 'ચોખ્ખો નફો', rp_amt($s['profit'] ?? 0)];
            $out[] = ['લેવાના બાકી (આજ સુધી)', rp_amt($s['receivables'] ?? 0)];
            foreach ([1 => 'હાથમાં રોકડ (આજ સુધી)', 0 => 'ઓનલાઇન / બેંક (આજ સુધી)'] as $flag => $label) {
                $in = (float)val(
                    'SELECT COALESCE(SUM(p.amount),0) FROM payments p
                       JOIN payment_modes pm ON pm.id = p.mode_id
                      WHERE pm.is_cash = ? AND p.payment_date <= ?',
                    [$flag, today()]
                );
                $spent = (float)val(
                    "SELECT COALESCE(SUM(x.amount),0) FROM expenses x
                       JOIN payment_modes pm ON pm.id = x.mode_id
                      WHERE pm.is_cash = ? AND x.status = 'approved' AND x.expense_date <= ?",
                    [$flag, today()]
                );
                $out[] = [$label, rp_amt($in - $spent)];
            }
            $note = 'ચોખ્ખો નફો એટલે વેચાણ ઓછા મંજૂર ખર્ચ. ઉધાર વેચાણમાં છે, મળેલા પૈસામાં નથી.';
            break;

        case 'partner_activity':
            $headers = ['તારીખ અને સમય', 'કોણે', 'વિભાગ', 'કામ', 'સંદર્ભ', 'જૂની માહિતી', 'નવી માહિતી'];
            $list = rows(
                'SELECT a.*, u.name AS user_name FROM activity_log a
                   LEFT JOIN users u ON u.id = a.user_id
                  WHERE DATE(a.created_at) BETWEEN ? AND ?'
                    . ($userId > 0 ? ' AND a.user_id = ' . $userId : '')
                    . ' ORDER BY a.created_at DESC, a.id DESC LIMIT 5000',
                [$from, $to]
            );
            foreach ($list as $r) {
                $out[] = [(string)$r['created_at'], (string)($r['user_name'] ?? 'સિસ્ટમ'),
                    (string)$r['module'], (string)$r['action'], (string)($r['ref'] ?? ''),
                    (string)($r['old_json'] ?? ''), (string)($r['new_json'] ?? '')];
            }
            $note = count($list) >= 5000
                ? 'છેલ્લી 5,000 એન્ટ્રી જ દેખાય છે. તારીખનો ગાળો નાનો કરો.'
                : 'દરેક ફેરફાર કોણે, ક્યારે કર્યો અને જૂનું શું હતું એ સાથે.';
            break;

        default:
            $headers = ['વિગત'];
            $note = 'અહેવાલ પસંદ કરો.';
    }

    return ['title' => $title, 'headers' => $headers, 'rows' => $out, 'note' => $note];
}

function rp_clean_buffers(): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
}

function rp_table_html(array $built): string
{
    $html = '<table><thead><tr>';
    foreach ($built['headers'] as $h) {
        $html .= '<th>' . e($h) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($built['rows'] as $row) {
        $html .= '<tr>';
        foreach ($row as $cell) {
            $numeric = $cell !== '' && preg_match('/^-?\d+(\.\d+)?$/', $cell) === 1;
            $html .= '<td' . ($numeric ? ' class="right"' : '') . '>' . e($cell) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table>';
}

function page_reports(): void
{
    $reports = rp_reports();
    $report = isset($reports[getp('report')]) ? getp('report') : 'sales';
    $from = rp_valid_date(getp('from')) ? getp('from') : date('Y-m-01', (int)strtotime(today()));
    $to = rp_valid_date(getp('to')) ? getp('to') : today();
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    $customerId = (int)getp('customer_id');
    $userId = (int)getp('user_id');
    $export = getp('export');

    // reports.view alone must not open profit, cash or the activity log.
    $reportPerm = [
        'sales' => 'bills.view', 'orders' => 'orders.view', 'delivery' => 'delivery.view',
        'customer_ledger' => 'udhar.view', 'customer_due' => 'udhar.view',
        'payment_collection' => 'payments.view', 'cash' => 'profit.view',
        'online' => 'profit.view', 'expense' => 'expenses.view', 'petrol' => 'expenses.view',
        'vehicle_maintenance' => 'vehicles.view', 'jar_stock' => 'stock.view',
        'capsule_stock' => 'stock.view', 'discount' => 'bills.view',
        'profit_loss' => 'profit.view', 'partner_activity' => 'staff.view',
    ];
    require_can($reportPerm[$report] ?? 'reports.view');
    $reports = array_filter($reports, static fn(string $k): bool =>
        can($reportPerm[$k] ?? 'reports.view'), ARRAY_FILTER_USE_KEY);

    // Downloads and the print view leave before any layout HTML.
    if (in_array($export, ['csv', 'xls', 'print'], true)) {
        $built = rp_build($report, $from, $to, $customerId, $userId);
        $name = $report . '_' . $from . '_' . $to;
        rp_clean_buffers();

        if ($export === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $name . '.csv"');
            echo "\xEF\xBB\xBF"; // BOM, so Excel reads Gujarati correctly
            $fh = fopen('php://output', 'w');
            fputcsv($fh, [$built['title'], in_date($from) . ' થી ' . in_date($to)]);
            fputcsv($fh, $built['headers']);
            foreach ($built['rows'] as $row) {
                // A name starting with = or @ must stay text in Excel.
                fputcsv($fh, array_map(static fn(string $cell): string =>
                    preg_match('/^[=+@\t\r]/', $cell) ? "'" . $cell : $cell, $row));
            }
            if ($built['note'] !== '') {
                fputcsv($fh, [$built['note']]);
            }
            fclose($fh);
            exit;
        }

        if ($export === 'xls') {
            // Honest format: an HTML table with an .xls name. Excel and
            // LibreOffice open it; it is not a binary workbook.
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $name . '.xls"');
            echo "\xEF\xBB\xBF";
            echo '<!DOCTYPE html><html lang="gu"><head><meta charset="utf-8"><title>'
                . e($built['title']) . '</title></head><body>';
            echo '<h2>' . e($built['title']) . '</h2><p>'
                . e(in_date($from) . ' થી ' . in_date($to)) . '</p>';
            echo rp_table_html($built);
            if ($built['note'] !== '') {
                echo '<p>' . e($built['note']) . '</p>';
            }
            echo '</body></html>';
            exit;
        }

        $business = setting('business_name', '');
        echo '<!DOCTYPE html><html lang="gu"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($built['title']) . '</title>'
            . '<link rel="preconnect" href="https://fonts.googleapis.com">'
            . '<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Gujarati:wght@400;500;600;700&display=swap" rel="stylesheet">'
            . '<link rel="stylesheet" href="assets/style.css"></head><body><main class="print-page">';
        echo '<h1>' . e($business !== '' ? $business : 'પાણીનો ધંધો') . '</h1>';
        echo '<h2>' . e($built['title']) . '</h2>';
        echo '<p class="muted">' . e(in_date($from) . ' થી ' . in_date($to))
            . ' &nbsp; છાપ્યું: ' . e(in_date(today())) . '</p>';
        echo '<p class="no-print"><button class="btn btn-primary" type="button" onclick="window.print()">'
            . 'છાપો / PDF સાચવો</button></p>';
        echo $built['rows'] === []
            ? '<div class="empty">આ ગાળામાં કંઈ નથી.</div>'
            : '<div class="table-wrap">' . rp_table_html($built) . '</div>';
        if ($built['note'] !== '') {
            echo '<p class="muted mt">' . e($built['note']) . '</p>';
        }
        echo '</main></body></html>';
        exit;
    }

    $built = rp_build($report, $from, $to, $customerId, $userId);
    $customers = rows('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
    $users = rows('SELECT id, name FROM users WHERE deleted_at IS NULL ORDER BY name');
    $linkParams = array_filter([
        'report' => $report, 'from' => $from, 'to' => $to,
        'customer_id' => $customerId > 0 ? $customerId : '',
        'user_id' => $userId > 0 ? $userId : '',
    ], static fn ($v) => $v !== '' && $v !== null);
    ?>
<div class="page-head">
  <h1>અહેવાલ</h1>
  <span class="flex gap">
    <a class="btn btn-ghost" href="<?= e(url('reports', $linkParams + ['export' => 'csv'])) ?>">CSV</a>
    <a class="btn btn-ghost" href="<?= e(url('reports', $linkParams + ['export' => 'xls'])) ?>">Excel .xls</a>
    <a class="btn btn-primary" target="_blank" rel="noopener"
       href="<?= e(url('reports', $linkParams + ['export' => 'print'])) ?>">છાપો / PDF</a>
  </span>
</div>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="reports">
  <div class="field"><label for="rp-report">અહેવાલ</label>
    <select id="rp-report" name="report">
      <?php foreach ($reports as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $report === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div>
  <div class="field"><label for="rp-from">તારીખથી</label>
    <input class="input" id="rp-from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="rp-to">તારીખ સુધી</label>
    <input class="input" id="rp-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <div class="field"><label for="rp-customer">ગ્રાહક (લાગુ પડે ત્યાં)</label>
    <select id="rp-customer" name="customer_id"><option value="">બધા</option>
      <?= options($customers, 'id', 'name', $customerId > 0 ? $customerId : null) ?></select></div>
  <div class="field"><label for="rp-user">વપરાશકર્તા (કામગીરી માટે)</label>
    <select id="rp-user" name="user_id"><option value="">બધા</option>
      <?= options($users, 'id', 'name', $userId > 0 ? $userId : null) ?></select></div>
  <button class="btn btn-primary" type="submit">અહેવાલ જુઓ</button>
</form>

<div class="card">
  <h2><?= e($built['title']) ?></h2>
  <p class="muted"><?= e(in_date($from) . ' થી ' . in_date($to)) ?>
    &nbsp; <?= e(num(count($built['rows']))) ?> લીટી</p>
  <?php if ($built['rows'] === []): ?>
    <div class="empty">આ ગાળામાં કંઈ નથી. તારીખ બદલીને જુઓ.</div>
  <?php else: ?>
    <div class="table-wrap"><?= rp_table_html($built) ?></div>
  <?php endif; ?>
  <?php if ($built['note'] !== ''): ?><p class="muted mt"><?= e($built['note']) ?></p><?php endif; ?>
  <p class="muted">Excel .xls ફાઇલ HTML કોષ્ટક છે. Excel અને LibreOffice બંનેમાં ખૂલે છે, પણ એ અસલી
     બાઇનરી વર્કબુક નથી. PDF માટે છાપો બટન દબાવીને છાપવાના વિકલ્પમાં PDF પસંદ કરો.</p>
</div>
    <?php
}
