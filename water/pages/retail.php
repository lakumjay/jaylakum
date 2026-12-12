<?php
declare(strict_types=1);

/**
 * Retail bottle vechaan.
 *
 * Ek nondh ma tran vastu bane chhe: retail_sales, bill, ane paisa malya
 * hoy to payment, upraant paani no stock baad thaay chhe. Rad karvaathi
 * sale ane bill bane hisaab maathi bahaar jaay chhe, stock paachho aave
 * chhe ane maleli chukavni ulataaveli nondh thi sarbhar thaay chhe.
 * Juni nondh bhunsaati nathi.
 */

function pa_ret_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_ret_water_name(string $slug): string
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

function pa_ret_qty(mixed $v): string
{
    $f = (float)$v;
    return num($f, abs($f - round($f)) < 0.001 ? 0 : 2);
}

function pa_ret_field(string $label, string $input, string $hint = ''): string
{
    return '<div class="field"><label>' . e($label) . '</label>' . $input
        . ($hint !== '' ? '<div class="muted">' . e($hint) . '</div>' : '') . '</div>';
}

function pa_ret_tx(callable $fn): mixed
{
    $db = db();
    if ($db->inTransaction()) {
        return $fn();
    }
    $db->beginTransaction();
    try {
        $r = $fn();
        $db->commit();
        return $r;
    } catch (Throwable $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $ex;
    }
}

function page_retail(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $uid = current_user()['id'] ?? null;

        if ($action === 'create') {
            require_can('retail.add');
            $fail = static function (string $msg): void {
                flash($msg, 'error');
                redirect('retail');
            };

            $date = trim(post('sale_date')) ?: today();
            $time = trim(post('sale_time'));
            if (!pa_ret_valid_date($date)) {
                $fail('તારીખ સાચી નથી.');
            }
            if ($date < today() && !can('entries.old_edit')) {
                $fail('જૂની તારીખનું વેચાણ નાખવાની મંજૂરી તમારી પાસે નથી.');
            }
            if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
                $fail('સમય સાચો નથી.');
            }
            $customerId = (int)post('customer_id');
            $customer = $customerId > 0
                ? row('SELECT id, name FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) : null;
            if ($customerId > 0 && $customer === null) {
                $fail('પસંદ કરેલો ગ્રાહક મળ્યો નથી.');
            }
            $typeId = (int)post('water_type_id');
            $type = $typeId > 0 ? row('SELECT * FROM water_types WHERE id = ?', [$typeId]) : null;
            if ($type === null) {
                $fail('પાણીનો પ્રકાર પસંદ કરો.');
            }
            $bottleLitres = (float)post('bottle_litres');
            $qty = (int)post('bottle_qty');
            $price = max(0.0, (float)post('price_per_litre'));
            if ($bottleLitres <= 0 || $bottleLitres > 1000 || $qty <= 0) {
                $fail('બોટલના લિટર અને બોટલની સંખ્યા સાચા નાખો.');
            }
            $litres = round($bottleLitres * $qty, 2);
            $total = round($litres * $price, 2);
            $received = max(0.0, (float)post('received'));
            if ($received > $total + 0.001) {
                $fail('મળેલા પૈસા આ વેચાણ કરતા વધારે છે. આ વેચાણ ' . money($total)
                    . ' નું છે. જૂનું ઉધાર પણ મળ્યું હોય તો તે ચુકવણી પેજ પર અલગ નોંધો, નહીં તો હિસાબ ગૂંચવાશે.');
            }
            $modeId = (int)post('mode_id');
            if ($received > 0 && row('SELECT id FROM payment_modes WHERE id = ? AND active = 1', [$modeId]) === null) {
                $fail('પૈસા કઈ રીતે મળ્યા તે પસંદ કરો.');
            }
            $due = trim(post('due_date'));
            if ($due !== '' && !pa_ret_valid_date($due)) {
                $fail('ચુકવણીની મુદત સાચી નથી.');
            }
            if (setting('allow_negative_stock', '0') !== '1') {
                $available = stock_balance('water_litre', $typeId);
                if ($available + 0.001 < $litres) {
                    $fail(pa_ret_water_name((string)$type['slug']) . ' પાણી ' . pa_ret_qty($available)
                        . ' લિટર છે, આ વેચાણ માટે ' . pa_ret_qty($litres)
                        . ' લિટર જોઈએ. પહેલા સ્ટોક પેજ પર પાણી બનાવ્યાની નોંધ કરો.');
                }
            }
            $collectedBy = (int)post('collected_by');
            if ($collectedBy > 0 && row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$collectedBy]) === null) {
                $collectedBy = 0;
            }
            $name = $customer !== null ? (string)$customer['name'] : trim(post('customer_name'));
            $note = trim(post('note')) ?: null;
            $billNo = next_number('bill');

            try {
                $saleId = pa_ret_tx(static function () use (
                    $date, $time, $customer, $name, $bottleLitres, $qty, $typeId, $price,
                    $total, $received, $modeId, $litres, $due, $note, $billNo, $collectedBy, $uid
                ): int {
                    $saleId = insert('retail_sales', [
                        'sale_date' => $date,
                        'sale_time' => $time !== '' ? $time : null,
                        'customer_id' => $customer !== null ? (int)$customer['id'] : null,
                        'customer_name' => $name !== '' ? $name : null,
                        'bottle_litres' => $bottleLitres,
                        'bottle_qty' => $qty,
                        'water_type_id' => $typeId,
                        'price_per_litre' => $price,
                        'total' => $total,
                        'received' => $received,
                        'mode_id' => $received > 0 ? $modeId : null,
                        'created_by' => $uid,
                    ]);
                    $billId = insert('bills', [
                        'bill_no' => $billNo,
                        'customer_id' => $customer !== null ? (int)$customer['id'] : null,
                        'order_id' => null,
                        'retail_sale_id' => $saleId,
                        'bill_date' => $date,
                        'subtotal' => $total,
                        'discount_amount' => 0,
                        'discount_reason' => null,
                        'discount_by' => null,
                        'total' => $total,
                        'due_date' => $due !== '' ? $due : null,
                        'promise_date' => null,
                        'note' => $note,
                        'created_by' => $uid,
                        'updated_by' => $uid,
                    ]);
                    stock_move('water_litre', -$litres, 'retail', [
                        'water_type_id' => $typeId,
                        'customer_id' => $customer !== null ? (int)$customer['id'] : null,
                        'ref_type' => 'retail_sale', 'ref_id' => $saleId,
                        'date' => $date, 'note' => $note,
                    ]);
                    if ($received > 0) {
                        insert('payments', [
                            'customer_id' => $customer !== null ? (int)$customer['id'] : null,
                            'bill_id' => $billId,
                            'payment_date' => $date,
                            'amount' => $received,
                            'mode_id' => $modeId,
                            'txn_id' => trim(post('txn_id')) ?: null,
                            'collected_by' => $collectedBy > 0 ? $collectedBy : null,
                            'entered_by' => $uid,
                            'kind' => 'normal',
                            'reversal_of' => null,
                            'remark' => 'રિટેલ વેચાણ',
                            'proof_path' => null,
                        ]);
                    }
                    audit('retail', 'create', (string)$saleId, null, [
                        'bill_no' => $billNo, 'total' => $total, 'received' => $received,
                        'litres' => $litres, 'water_type_id' => $typeId,
                        'customer_id' => $customer !== null ? (int)$customer['id'] : null,
                    ]);
                    return $saleId;
                });
            } catch (RuntimeException $ex) {
                flash($ex->getMessage(), 'error');
                redirect('retail');
            }
            flash('રિટેલ વેચાણ નોંધાયું. બિલ ' . $billNo . ', ' . money($total)
                . ($received < $total ? ', બાકી ' . money($total - $received) . '.' : ', પૂરા પૈસા મળી ગયા.'));
            redirect('retail', ['from' => $date, 'to' => $date]);
        }

        if ($action === 'cancel') {
            require_can('retail.delete');
            $id = (int)post('id');
            $reason = trim(post('reason'));
            $sale = $id > 0 ? row('SELECT * FROM retail_sales WHERE id = ? AND deleted_at IS NULL', [$id]) : null;
            if ($sale === null) {
                flash('આ વેચાણ મળ્યું નથી, કે પહેલેથી રદ છે.', 'error');
                redirect('retail');
            }
            if ($reason === '') {
                flash('રદ કરવાનું કારણ લખો.', 'error');
                redirect('retail', ['from' => $sale['sale_date'], 'to' => $sale['sale_date']]);
            }
            $bill = row('SELECT * FROM bills WHERE retail_sale_id = ?', [$id]);
            $litres = round((float)$sale['bottle_litres'] * (int)$sale['bottle_qty'], 2);

            $reversed = pa_ret_tx(static function () use ($id, $sale, $bill, $litres, $reason, $uid): float {
                $reversed = 0.0;
                if ($bill !== null) {
                    foreach (rows(
                        "SELECT * FROM payments WHERE bill_id = ? AND kind <> 'reversal' AND amount > 0",
                        [(int)$bill['id']]
                    ) as $pay) {
                        if (row('SELECT id FROM payments WHERE reversal_of = ?', [(int)$pay['id']]) !== null) {
                            continue;
                        }
                        insert('payments', [
                            'customer_id' => $pay['customer_id'],
                            'bill_id' => (int)$bill['id'],
                            'payment_date' => today(),
                            'amount' => -(float)$pay['amount'],
                            'mode_id' => (int)$pay['mode_id'],
                            'txn_id' => null,
                            'collected_by' => $pay['collected_by'],
                            'entered_by' => $uid,
                            'kind' => 'reversal',
                            'reversal_of' => (int)$pay['id'],
                            'remark' => 'રિટેલ વેચાણ રદ: ' . $reason,
                            'proof_path' => null,
                        ]);
                        $reversed += (float)$pay['amount'];
                    }
                }
                stock_move('water_litre', $litres, 'retail_cancel', [
                    'water_type_id' => (int)$sale['water_type_id'],
                    'customer_id' => $sale['customer_id'] !== null ? (int)$sale['customer_id'] : null,
                    'ref_type' => 'retail_sale', 'ref_id' => $id,
                    'date' => today(), 'note' => $reason,
                ]);
                soft_delete('retail_sales', $id);
                if ($bill !== null && $bill['deleted_at'] === null) {
                    soft_delete('bills', (int)$bill['id']);
                }
                audit('retail', 'cancel', (string)$id, $sale, [
                    'reason' => $reason, 'litres_back' => $litres, 'payment_reversed' => $reversed,
                    'bill_id' => $bill !== null ? (int)$bill['id'] : null,
                ]);
                return $reversed;
            });
            flash('વેચાણ રદ થયું. ' . pa_ret_qty($litres) . ' લિટર પાણી સ્ટોકમાં પાછું આવ્યું'
                . ($reversed > 0 ? ' અને ' . money($reversed) . ' ની ચુકવણી ઉલટાવી.' : '.')
                . ' જૂની નોંધ રેકોર્ડમાં રહેશે.');
            redirect('retail', ['from' => $sale['sale_date'], 'to' => $sale['sale_date']]);
        }

        flash('આ કામ ઓળખાયું નથી.', 'error');
        redirect('retail');
    }

    $t = today();
    $from = trim(getp('from'));
    $to = trim(getp('to'));
    if (!pa_ret_valid_date($from)) {
        $from = date('Y-m-01', strtotime($t));
    }
    if (!pa_ret_valid_date($to)) {
        $to = $t;
    }
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    $typeFilter = (int)getp('water_type_id');
    $showCancelled = getp('cancelled') === '1';
    $types = rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id');

    echo '<div class="page-head"><h1>રિટેલ બોટલ વેચાણ</h1></div>';

    $todayRow = row(
        'SELECT COALESCE(SUM(total),0) AS sales, COALESCE(SUM(received),0) AS received,
                COALESCE(SUM(bottle_litres * bottle_qty),0) AS litres, COUNT(*) AS n
           FROM retail_sales WHERE sale_date = ? AND deleted_at IS NULL',
        [$t]
    ) ?? ['sales' => 0, 'received' => 0, 'litres' => 0, 'n' => 0];
    $period = row(
        'SELECT COALESCE(SUM(total),0) AS sales, COALESCE(SUM(received),0) AS received,
                COALESCE(SUM(bottle_litres * bottle_qty),0) AS litres, COUNT(*) AS n
           FROM retail_sales WHERE sale_date BETWEEN ? AND ? AND deleted_at IS NULL',
        [$from, $to]
    ) ?? ['sales' => 0, 'received' => 0, 'litres' => 0, 'n' => 0];

    echo '<div class="cards">';
    foreach ([
        ['આજનું રિટેલ વેચાણ', money($todayRow['sales']), num($todayRow['n']) . ' નોંધ'],
        ['આજે મળ્યા', money($todayRow['received']), ''],
        ['આજે વેચાયેલું પાણી', pa_ret_qty($todayRow['litres']) . ' લિટર', ''],
        ['પસંદ કરેલા ગાળાનું વેચાણ', money($period['sales']), in_date($from) . ' થી ' . in_date($to)],
        ['ગાળામાં બાકી', money(max(0, (float)$period['sales'] - (float)$period['received'])), 'નોંધ વખતે મળ્યા પ્રમાણે'],
    ] as [$lbl, $v, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($v) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div><p class="muted mt">રિટેલ વેચાણ રોજના વેચાણ અને નફામાં ગણાય છે.</p>';

    if (can('retail.add')) {
        if ($types === []) {
            echo '<div class="empty mt">પાણીનો કોઈ પ્રકાર ચાલુ નથી. સેટિંગમાં પ્રકાર અને લિટરની કિંમત નાખો.</div>';
        } else {
            $customers = [];
            foreach (rows('SELECT id, name, mobile FROM customers WHERE deleted_at IS NULL AND active = 1 ORDER BY name') as $c) {
                $customers[] = ['id' => $c['id'], 'label' => $c['name'] . ' (' . $c['mobile'] . ')'];
            }
            $typeOpts = '';
            foreach ($types as $ty) {
                $typeOpts .= '<option value="' . (int)$ty['id'] . '"'
                    . ' data-price="' . e(number_format((float)$ty['litre_price'], 2, '.', '')) . '">'
                    . e(pa_ret_water_name((string)$ty['slug']) . ' (સ્ટોક '
                        . pa_ret_qty(stock_balance('water_litre', (int)$ty['id'])) . ' લિટર)')
                    . '</option>';
            }
            $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('H:i');

            echo '<form class="card form mt" id="retail-form" method="post" action="' . e(url('retail')) . '">' . csrf_field()
                . '<input type="hidden" name="action" value="create"><h2>નવું વેચાણ</h2>'
                . '<div class="grid-3">'
                . pa_ret_field('ગ્રાહક (હોય તો)', '<select name="customer_id"><option value="">નોંધાયેલો ગ્રાહક નથી</option>'
                    . options($customers, 'id', 'label') . '</select>',
                    'ગ્રાહક પસંદ કરશો તો બાકી તેના લેજરમાં જશે.')
                . pa_ret_field('નામ (ગ્રાહક ન હોય તો)', '<input class="input" name="customer_name">')
                . pa_ret_field('પાણીનો પ્રકાર', '<select name="water_type_id" id="retail-type" required>' . $typeOpts . '</select>')
                . pa_ret_field('બોટલના લિટર', '<input class="input" type="number" min="0.1" step="0.1" name="bottle_litres" id="retail-litres" list="bottle-sizes" required value="1">'
                    . '<datalist id="bottle-sizes"><option value="1"></option><option value="2"></option>'
                    . '<option value="5"></option><option value="10"></option><option value="20"></option></datalist>',
                    '૧, ૨, ૫ લિટર કે બીજું કોઈ માપ.')
                . pa_ret_field('બોટલ કેટલી', '<input class="input" type="number" min="1" step="1" name="bottle_qty" id="retail-qty" required value="1">')
                . pa_ret_field('લિટરની કિંમત (₹)', '<input class="input" type="number" min="0" step="0.01" name="price_per_litre" id="retail-price" value="'
                    . e(number_format((float)$types[0]['litre_price'], 2, '.', '')) . '">')
                . '</div>'
                . '<div class="card mb"><div class="grid-3">'
                . '<div><div class="stat-label">કુલ પાણી</div><div class="stat-value" id="retail-total-litres">-</div></div>'
                . '<div><div class="stat-label">કુલ રકમ</div><div class="stat-value" id="retail-total">' . e(money(0)) . '</div></div>'
                . '<div><div class="stat-label">બાકી રહેશે</div><div class="stat-value" id="retail-due">' . e(money(0)) . '</div></div>'
                . '</div></div>'
                . '<div class="grid-3">'
                . pa_ret_field('મળેલા પૈસા (₹)', '<input class="input" type="number" min="0" step="0.01" name="received" id="retail-received" value="0">',
                    'પૂરા, અડધા કે શૂન્ય. જૂનું ઉધાર અહીં ભેગું ન કરો.')
                . pa_ret_field('કઈ રીતે મળ્યા', '<select name="mode_id"><option value="">પસંદ કરો</option>'
                    . options(rows('SELECT id, name_gu FROM payment_modes WHERE active = 1 ORDER BY sort, id'), 'id', 'name_gu') . '</select>')
                . pa_ret_field('પૈસા લેનાર', '<select name="collected_by"><option value="">નક્કી નથી</option>'
                    . options(rows('SELECT id, name FROM people WHERE deleted_at IS NULL AND active = 1 ORDER BY name'), 'id', 'name') . '</select>')
                . pa_ret_field('તારીખ', '<input class="input" type="date" name="sale_date" required value="' . e($t) . '">')
                . pa_ret_field('સમય', '<input class="input" type="time" name="sale_time" value="' . e($now) . '">')
                . pa_ret_field('બાકીની મુદત (હોય તો)', '<input class="input" type="date" name="due_date">')
                . pa_ret_field('ઓનલાઇન નંબર (હોય તો)', '<input class="input" name="txn_id">')
                . '</div>'
                . pa_ret_field('નોંધ', '<input class="input" name="note">')
                . '<button class="btn btn-primary" type="submit">વેચાણ નોંધો</button></form>';

            echo <<<'JS'
<script>
(function () {
  var form = document.getElementById('retail-form');
  if (!form) { return; }
  var type = document.getElementById('retail-type');
  var price = document.getElementById('retail-price');
  function rupees(n) {
    return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function recalc() {
    var litres = (parseFloat(document.getElementById('retail-litres').value) || 0)
      * (parseFloat(document.getElementById('retail-qty').value) || 0);
    var total = litres * (parseFloat(price.value) || 0);
    var got = parseFloat(document.getElementById('retail-received').value) || 0;
    document.getElementById('retail-total-litres').textContent = litres + ' લિટર';
    document.getElementById('retail-total').textContent = rupees(total);
    document.getElementById('retail-due').textContent = rupees(Math.max(total - got, 0));
  }
  type.addEventListener('change', function () {
    var o = type.options[type.selectedIndex];
    if (o && o.dataset.price) { price.value = o.dataset.price; }
    recalc();
  });
  form.addEventListener('input', recalc);
  recalc();
})();
</script>
JS;
        }
    }

    $where = ['r.sale_date BETWEEN ? AND ?'];
    $p = [$from, $to];
    if (!$showCancelled) {
        $where[] = 'r.deleted_at IS NULL';
    }
    if ($typeFilter > 0) {
        $where[] = 'r.water_type_id = ?';
        $p[] = $typeFilter;
    }
    $w = implode(' AND ', $where);
    $total = (int)val('SELECT COUNT(*) FROM retail_sales r WHERE ' . $w, $p);
    $pg = paginate($total, 25);
    $list = rows(
        'SELECT r.*, wt.slug AS water_slug, c.name AS reg_name, m.name_gu AS mode_name,
                b.id AS bill_id, b.bill_no, b.deleted_at AS bill_deleted, u.name AS entered_name
           FROM retail_sales r
           LEFT JOIN water_types wt ON wt.id = r.water_type_id
           LEFT JOIN customers c ON c.id = r.customer_id
           LEFT JOIN payment_modes m ON m.id = r.mode_id
           LEFT JOIN bills b ON b.retail_sale_id = r.id
           LEFT JOIN users u ON u.id = r.created_by
          WHERE ' . $w . ' ORDER BY r.sale_date DESC, r.sale_time DESC, r.id DESC
          LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $p
    );

    $typeOpts = '<option value="">બધા પ્રકાર</option>';
    foreach ($types as $ty) {
        $typeOpts .= '<option value="' . (int)$ty['id'] . '"' . ($typeFilter === (int)$ty['id'] ? ' selected' : '')
            . '>' . e(pa_ret_water_name((string)$ty['slug'])) . '</option>';
    }
    echo '<div class="card mt"><h2>વેચાણની યાદી</h2>'
        . '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="retail">'
        . '<input class="input" type="date" name="from" value="' . e($from) . '">'
        . '<input class="input" type="date" name="to" value="' . e($to) . '">'
        . '<select name="water_type_id">' . $typeOpts . '</select>'
        . '<label><input type="checkbox" name="cancelled" value="1"' . ($showCancelled ? ' checked' : '') . '> રદ થયેલા પણ બતાવો</label>'
        . '<button class="btn btn-primary" type="submit">બતાવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('retail', ['from' => $t, 'to' => $t])) . '">ફક્ત આજનું</a></form>';

    if ($list === []) {
        echo '<div class="empty">આ ગાળામાં કોઈ રિટેલ વેચાણ નથી.</div></div>';
        return;
    }

    echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>ગ્રાહક</th><th>પાણી</th>'
        . '<th class="right">કુલ</th><th class="right">મળ્યા</th><th class="right">બાકી</th><th></th></tr></thead><tbody>';
    foreach ($list as $r) {
        $cancelledRow = $r['deleted_at'] !== null;
        $bt = $r['bill_id'] !== null && !$cancelledRow ? bill_totals((int)$r['bill_id']) : null;
        $litres = (float)$r['bottle_litres'] * (int)$r['bottle_qty'];
        echo '<tr><td>' . e(in_date((string)$r['sale_date']))
            . ($r['sale_time'] ? '<div class="muted">' . e(substr((string)$r['sale_time'], 0, 5)) . '</div>' : '')
            . ($cancelledRow ? '<div><span class="badge badge-bad">રદ</span></div>' : '') . '</td>'
            . '<td>' . ($r['customer_id'] !== null
                ? '<a href="' . e(url('customers', ['id' => $r['customer_id']])) . '">' . e($r['reg_name'] ?? $r['customer_name']) . '</a>'
                : e($r['customer_name'] ?: 'નામ નથી'))
            . ($r['bill_no'] ? '<div class="muted">' . ($cancelledRow
                ? e($r['bill_no'])
                : '<a href="' . e(url('bills', ['id' => $r['bill_id']])) . '">' . e($r['bill_no']) . '</a>') . '</div>' : '')
            . ($r['entered_name'] ? '<div class="muted">નોંધનાર: ' . e($r['entered_name']) . '</div>' : '') . '</td>'
            . '<td>' . e(pa_ret_water_name((string)($r['water_slug'] ?? ''))) . ', '
            . e(pa_ret_qty($r['bottle_litres'])) . ' લિટરની ' . e(num($r['bottle_qty'])) . ' બોટલ'
            . '<div class="muted">' . e(pa_ret_qty($litres)) . ' લિટર, લિટરના ' . e(money($r['price_per_litre']))
            . ($r['mode_name'] ? ' · ' . e($r['mode_name']) : '') . '</div></td>'
            . '<td class="right">' . e(money($r['total'])) . '</td>'
            . '<td class="right">' . e(money($bt !== null ? $bt['paid'] : $r['received'])) . '</td>'
            . '<td class="right">' . ($cancelledRow ? '-' : e(money($bt !== null ? $bt['due'] : max(0, (float)$r['total'] - (float)$r['received'])))) . '</td>'
            . '<td>';
        if (!$cancelledRow && can('retail.delete')) {
            echo '<details><summary>રદ કરો</summary>'
                . '<form class="form mt" method="post" action="' . e(url('retail')) . '" '
                . 'data-confirm="આ વેચાણ રદ કરશો તો પાણી સ્ટોકમાં પાછું આવશે અને મળેલી ચુકવણી ઉલટાવાશે. ખરેખર રદ કરવું છે?">'
                . csrf_field()
                . '<input type="hidden" name="action" value="cancel">'
                . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                . '<input class="input" name="reason" required placeholder="રદ કરવાનું કારણ">'
                . '<button class="btn btn-sm btn-danger" type="submit">રદ કરો</button></form></details>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo pager_html($pg, 'retail', array_filter([
        'from' => $from, 'to' => $to,
        'water_type_id' => $typeFilter ?: '', 'cancelled' => $showCancelled ? '1' : '',
    ], static fn($v) => $v !== '' && $v !== null));
    echo '</div>';
}
