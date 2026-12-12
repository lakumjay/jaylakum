<?php
declare(strict_types=1);

/**
 * Order: banavo, yaadi, vigat, sthiti badlo, sudhaaro.
 *
 * Stock nu kaam fakt create_order() ane set_order_status() kare chhe,
 * ahi stock ne seedho advaama aavto nathi. Etle delivered order rad
 * thaay to stock barabar ek j vaar paachho fare chhe.
 */

function pa_ord_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_ord_valid_time(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
}

function pa_ord_water_name(string $slug): string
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

function pa_ord_status_label(string $s): string
{
    return [
        'new' => 'નવો', 'confirmed' => 'કન્ફર્મ', 'ready' => 'તૈયાર',
        'out' => 'ડિલિવરી માટે નીકળ્યો', 'delivered' => 'ડિલિવર થઈ ગયો',
        'cancelled' => 'રદ', 'pending' => 'બાકી', 'assigned' => 'સોંપાયેલ',
        'failed' => 'ન થઈ શકી', 'rescheduled' => 'તારીખ બદલી',
    ][$s] ?? $s;
}

function pa_ord_badge(string $s): string
{
    $cls = ['delivered' => 'badge-ok', 'cancelled' => 'badge-bad', 'failed' => 'badge-bad',
        'out' => 'badge-warn', 'ready' => 'badge-warn'][$s] ?? 'badge-info';
    return '<span class="badge ' . $cls . '">' . e(pa_ord_status_label($s)) . '</span>';
}

function pa_ord_slot_label(string $s): string
{
    return ['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'][$s]
        ?? ($s !== '' ? $s : 'સમય નક્કી નથી');
}

function pa_ord_slot_options(string $selected = 'morning'): string
{
    $h = '';
    foreach (['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'] as $k => $lbl) {
        $h .= '<option value="' . $k . '"' . ($selected === $k ? ' selected' : '') . '>' . e($lbl) . '</option>';
    }
    return $h;
}

function pa_ord_field(string $label, string $input, string $hint = ''): string
{
    return '<div class="field"><label>' . e($label) . '</label>' . $input
        . ($hint !== '' ? '<div class="muted">' . e($hint) . '</div>' : '') . '</div>';
}

function pa_ord_drivers(): array
{
    return rows(
        "SELECT id, name FROM people WHERE deleted_at IS NULL AND active = 1
          AND kind IN ('driver','staff','partner') ORDER BY FIELD(kind,'driver','staff','partner'), name"
    );
}

function pa_ord_vehicles(): array
{
    return rows('SELECT id, number FROM vehicles WHERE deleted_at IS NULL AND active = 1 ORDER BY number');
}

function pa_ord_get(int $id): ?array
{
    return row(
        'SELECT o.*, c.name AS customer_name, c.mobile, c.area, c.address, c.map_url,
                p.name AS driver_name, v.number AS vehicle_number, u.name AS created_name,
                b.id AS bill_id, b.bill_no
           FROM orders o
           JOIN customers c ON c.id = o.customer_id
           LEFT JOIN people p ON p.id = o.driver_id
           LEFT JOIN vehicles v ON v.id = o.vehicle_id
           LEFT JOIN users u ON u.id = o.created_by
           LEFT JOIN bills b ON b.order_id = o.id AND b.deleted_at IS NULL
          WHERE o.id = ? AND o.deleted_at IS NULL',
        [$id]
    );
}

function pa_ord_items(int $orderId): array
{
    return rows(
        'SELECT oi.*, wt.slug AS water_slug FROM order_items oi
           LEFT JOIN water_types wt ON wt.id = oi.water_type_id
          WHERE oi.order_id = ? ORDER BY oi.item_type, wt.sort, oi.id',
        [$orderId]
    );
}

function pa_ord_items_summary(int $orderId): string
{
    $parts = [];
    foreach (pa_ord_items($orderId) as $it) {
        $parts[] = $it['item_type'] === 'capsule'
            ? num($it['qty']) . ' કેપ્સ્યુલ'
            : num($it['qty']) . ' જાર (' . pa_ord_water_name((string)($it['water_slug'] ?? '')) . ')';
    }
    return $parts === [] ? '-' : implode(', ', $parts);
}

function pa_ord_optional_id(string $table, string $key): ?int
{
    $id = (int)post($key);
    if ($id <= 0) {
        return null;
    }
    return row('SELECT id FROM ' . $table . ' WHERE id = ? AND deleted_at IS NULL', [$id]) !== null ? $id : null;
}

function page_orders(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');

        if ($action === 'create') {
            require_can('orders.add');
            $customerId = (int)post('customer_id');
            $back = ['new' => 1] + ($customerId > 0 ? ['customer_id' => $customerId] : []);
            $fail = static function (string $msg) use ($back): void {
                flash($msg, 'error');
                redirect('orders', $back);
            };

            $customer = $customerId > 0
                ? row('SELECT id, name FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) : null;
            if ($customer === null) {
                $fail('ગ્રાહક પસંદ કરો.');
            }
            $orderDate = trim(post('order_date')) ?: today();
            $deliveryDate = trim(post('delivery_date')) ?: today();
            if (!pa_ord_valid_date($orderDate) || !pa_ord_valid_date($deliveryDate)) {
                $fail('ઓર્ડરની અને ડિલિવરીની તારીખ સાચી નાખો.');
            }
            if ($deliveryDate < $orderDate) {
                $fail('ડિલિવરીની તારીખ ઓર્ડરની તારીખ પહેલાની ન હોઈ શકે.');
            }
            if (($orderDate < today() || $deliveryDate < today()) && !can('entries.old_edit')) {
                $fail('જૂની તારીખનો ઓર્ડર નાખવાની મંજૂરી તમારી પાસે નથી.');
            }
            $time = trim(post('delivery_time'));
            if ($time !== '' && !pa_ord_valid_time($time)) {
                $fail('ડિલિવરીનો સમય સાચો નથી.');
            }
            $slot = post('slot');
            if (!in_array($slot, ['morning', 'afternoon', 'evening'], true)) {
                $slot = 'morning';
            }
            $status = post('status', 'new');
            if (!in_array($status, ['new', 'confirmed', 'ready', 'out', 'delivered'], true)) {
                $status = 'new';
            }
            $due = trim(post('due_date'));
            $promise = trim(post('promise_date'));
            if (($due !== '' && !pa_ord_valid_date($due)) || ($promise !== '' && !pa_ord_valid_date($promise))) {
                $fail('ચુકવણીની મુદત કે વાયદાની તારીખ સાચી નથી.');
            }

            $jarQty = is_array($_POST['jar_qty'] ?? null) ? $_POST['jar_qty'] : [];
            $jarPrice = is_array($_POST['jar_price'] ?? null) ? $_POST['jar_price'] : [];
            $items = [];
            $subtotal = 0.0;
            foreach (rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id') as $ty) {
                $qty = max(0, (int)($jarQty[$ty['id']] ?? 0));
                if ($qty <= 0) {
                    continue;
                }
                $price = max(0.0, (float)($jarPrice[$ty['id']] ?? $ty['jar_price']));
                $items[] = ['item_type' => 'jar', 'water_type_id' => (int)$ty['id'],
                    'qty' => $qty, 'unit_price' => $price];
                $subtotal += $qty * $price;
            }
            $capQty = max(0, (int)post('capsule_qty'));
            if ($capQty > 0) {
                $capPrice = max(0.0, (float)post('capsule_price'));
                $items[] = ['item_type' => 'capsule', 'water_type_id' => null,
                    'qty' => $capQty, 'unit_price' => $capPrice];
                $subtotal += $capQty * $capPrice;
            }
            if ($items === []) {
                $fail('ઓછામાં ઓછા એક જાર કે કેપ્સ્યુલ નાખો.');
            }

            $discount = max(0.0, (float)post('discount_amount'));
            $discountReason = trim(post('discount_reason'));
            if ($discount > 0) {
                if (!can('discount.give')) {
                    $fail('ડિસ્કાઉન્ટ આપવાની મંજૂરી તમારી પાસે નથી.');
                }
                if ($discountReason === '') {
                    $fail('ડિસ્કાઉન્ટનું કારણ લખો.');
                }
                if ($discount > $subtotal + 0.001) {
                    $fail('ડિસ્કાઉન્ટ બિલ કરતા વધારે ન હોઈ શકે. બિલ ' . money($subtotal) . ' છે.');
                }
            }

            try {
                $id = create_order([
                    'customer_id' => $customerId,
                    'order_date' => $orderDate,
                    'delivery_date' => $deliveryDate,
                    'delivery_time' => $time !== '' ? $time : null,
                    'slot' => $slot,
                    'status' => $status,
                    // Sale belongs to the delivery date entered, not to
                    // the moment an old order was typed in.
                    'delivered_at' => $status === 'delivered'
                        ? $deliveryDate . ' ' . ($time !== '' ? substr($time . ':00', 0, 8) : '12:00:00')
                        : null,
                    'discount_amount' => $discount,
                    'discount_reason' => $discount > 0 ? $discountReason : null,
                    'due_date' => $due !== '' ? $due : null,
                    'promise_date' => $promise !== '' ? $promise : null,
                    'note' => trim(post('note')) ?: null,
                    'recurring_id' => null,
                    'driver_id' => pa_ord_optional_id('people', 'driver_id'),
                    'vehicle_id' => pa_ord_optional_id('vehicles', 'vehicle_id'),
                ], $items);
            } catch (RuntimeException $ex) {
                flash($ex->getMessage(), 'error');
                redirect('orders', $back);
            }
            $no = val('SELECT order_no FROM orders WHERE id = ?', [$id]);
            flash('ઓર્ડર ' . (string)$no . ' બની ગયો, બિલ પણ સાથે બન્યું છે.');
            redirect('orders', ['id' => $id]);
        }

        if ($action === 'status') {
            require_can('orders.edit');
            $id = (int)post('id');
            $status = post('status');
            $o = pa_ord_get($id);
            if ($o === null || !in_array($status, ['new', 'confirmed', 'ready', 'out', 'delivered', 'cancelled'], true)) {
                flash('ઓર્ડર કે સ્થિતિ મળી નથી.', 'error');
                redirect('orders');
            }
            if ($o['status'] === 'cancelled') {
                flash('રદ થયેલો ઓર્ડર ફરી ચાલુ થતો નથી. નવો ઓર્ડર બનાવો.', 'error');
                redirect('orders', ['id' => $id]);
            }
            if ($o['status'] === 'delivered' && $status !== 'delivered' && !can('entries.old_edit')) {
                flash('ડિલિવર થયેલો ઓર્ડર પાછો ફેરવવાની મંજૂરી તમારી પાસે નથી, કારણ કે એથી સ્ટોક અને વેચાણ બંને બદલાય છે.', 'error');
                redirect('orders', ['id' => $id]);
            }
            try {
                set_order_status($id, $status);
            } catch (RuntimeException $ex) {
                flash($ex->getMessage(), 'error');
                redirect('orders', ['id' => $id]);
            }
            flash('ઓર્ડર ' . $o['order_no'] . ' હવે "' . pa_ord_status_label($status) . '" છે.'
                . ($status === 'delivered' ? ' સ્ટોક બાદ થઈ ગયો અને જાર ગ્રાહકના નામે ચડ્યા.' : ''));
            redirect('orders', ['id' => $id]);
        }

        if ($action === 'update') {
            require_can('orders.edit');
            $id = (int)post('id');
            $o = pa_ord_get($id);
            if ($o === null) {
                flash('આ ઓર્ડર મળ્યો નથી.', 'error');
                redirect('orders');
            }
            if ($o['status'] === 'cancelled') {
                flash('રદ થયેલો ઓર્ડર સુધરાતો નથી.', 'error');
                redirect('orders', ['id' => $id]);
            }
            $due = trim(post('due_date'));
            $promise = trim(post('promise_date'));
            if (($due !== '' && !pa_ord_valid_date($due)) || ($promise !== '' && !pa_ord_valid_date($promise))) {
                flash('ચુકવણીની મુદત કે વાયદાની તારીખ સાચી નથી.', 'error');
                redirect('orders', ['edit' => $id]);
            }
            $data = ['note' => trim(post('note')) ?: null, 'updated_by' => current_user()['id'] ?? null];

            if ($o['status'] === 'delivered') {
                // Delivered order ma fakt nondh. Mudat badalvi hoy to juni nondh ni manjoori joiye.
                if (can('entries.old_edit')) {
                    $data['due_date'] = $due !== '' ? $due : null;
                    $data['promise_date'] = $promise !== '' ? $promise : null;
                }
            } else {
                $time = trim(post('delivery_time'));
                if ($time !== '' && !pa_ord_valid_time($time)) {
                    flash('ડિલિવરીનો સમય સાચો નથી.', 'error');
                    redirect('orders', ['edit' => $id]);
                }
                $slot = post('slot');
                $data += [
                    'slot' => in_array($slot, ['morning', 'afternoon', 'evening'], true) ? $slot : $o['slot'],
                    'delivery_time' => $time !== '' ? $time : null,
                    'driver_id' => pa_ord_optional_id('people', 'driver_id'),
                    'vehicle_id' => pa_ord_optional_id('vehicles', 'vehicle_id'),
                    'due_date' => $due !== '' ? $due : null,
                    'promise_date' => $promise !== '' ? $promise : null,
                ];
                $datesLocked = (string)$o['order_date'] < today() && !can('entries.old_edit');
                if (!$datesLocked) {
                    $orderDate = trim(post('order_date')) ?: (string)$o['order_date'];
                    $deliveryDate = trim(post('delivery_date')) ?: (string)$o['delivery_date'];
                    if (!pa_ord_valid_date($orderDate) || !pa_ord_valid_date($deliveryDate)
                        || $deliveryDate < $orderDate) {
                        flash('તારીખો સાચી નથી. ડિલિવરી ઓર્ડર પહેલા ન હોઈ શકે.', 'error');
                        redirect('orders', ['edit' => $id]);
                    }
                    if (($orderDate < today() || $deliveryDate < today()) && !can('entries.old_edit')) {
                        flash('જૂની તારીખ નાખવાની મંજૂરી તમારી પાસે નથી.', 'error');
                        redirect('orders', ['edit' => $id]);
                    }
                    if (!empty($o['recurring_id']) && $deliveryDate !== (string)$o['delivery_date']) {
                        $clash = row(
                            'SELECT id, order_no FROM orders WHERE recurring_id = ? AND delivery_date = ? AND id <> ?',
                            [$o['recurring_id'], $deliveryDate, $id]
                        );
                        if ($clash !== null) {
                            flash('આ નિયમિત ઓર્ડરનો ' . in_date($deliveryDate) . ' નો ઓર્ડર '
                                . $clash['order_no'] . ' પહેલેથી છે, એટલે તારીખ બદલી શકાય નહીં.', 'error');
                            redirect('orders', ['edit' => $id]);
                        }
                    }
                    $data['order_date'] = $orderDate;
                    $data['delivery_date'] = $deliveryDate;
                }
            }
            update_row('orders', $id, $data);
            if (!empty($o['bill_id']) && (array_key_exists('due_date', $data) || array_key_exists('promise_date', $data))) {
                update_row('bills', (int)$o['bill_id'], [
                    'due_date' => $data['due_date'] ?? $o['due_date'],
                    'promise_date' => $data['promise_date'] ?? $o['promise_date'],
                    'updated_by' => current_user()['id'] ?? null,
                ]);
            }
            audit('orders', 'update', (string)$id, $o, $data);
            flash('ઓર્ડર સુધરી ગયો.');
            redirect('orders', ['id' => $id]);
        }

        flash('આ કામ ઓળખાયું નથી.', 'error');
        redirect('orders');
    }

    $id = (int)getp('id');
    if ($id > 0) {
        pa_ord_view($id);
        return;
    }
    if (getp('new') !== '') {
        pa_ord_new();
        return;
    }
    if (getp('edit') !== '') {
        pa_ord_edit((int)getp('edit'));
        return;
    }
    pa_ord_list();
}

function pa_ord_list(): void
{
    $q = trim(getp('q'));
    $status = getp('status');
    $customerId = (int)getp('customer_id');
    $from = trim(getp('from'));
    $to = trim(getp('to'));
    $where = ['o.deleted_at IS NULL'];
    $p = [];
    if (pa_ord_valid_date($from)) {
        $where[] = 'o.delivery_date >= ?';
        $p[] = $from;
    } else {
        $from = '';
    }
    if (pa_ord_valid_date($to)) {
        $where[] = 'o.delivery_date <= ?';
        $p[] = $to;
    } else {
        $to = '';
    }
    if (in_array($status, ['new', 'confirmed', 'ready', 'out', 'delivered', 'cancelled'], true)) {
        $where[] = 'o.status = ?';
        $p[] = $status;
    } else {
        $status = '';
    }
    if ($customerId > 0) {
        $where[] = 'o.customer_id = ?';
        $p[] = $customerId;
    }
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where[] = '(o.order_no LIKE ? OR c.name LIKE ? OR c.mobile LIKE ?)';
        array_push($p, $like, $like, $like);
    }
    $w = implode(' AND ', $where);
    $total = (int)val('SELECT COUNT(*) FROM orders o JOIN customers c ON c.id = o.customer_id WHERE ' . $w, $p);
    $pg = paginate($total, 25);
    $list = rows(
        'SELECT o.*, c.name AS customer_name, c.mobile, c.area, pe.name AS driver_name,
                v.number AS vehicle_number, b.id AS bill_id, b.total AS bill_total
           FROM orders o
           JOIN customers c ON c.id = o.customer_id
           LEFT JOIN people pe ON pe.id = o.driver_id
           LEFT JOIN vehicles v ON v.id = o.vehicle_id
           LEFT JOIN bills b ON b.order_id = o.id AND b.deleted_at IS NULL
          WHERE ' . $w . ' ORDER BY o.delivery_date DESC, o.id DESC
          LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $p
    );

    echo '<div class="page-head"><h1>ઓર્ડર</h1><div class="flex gap">';
    if (can('orders.add')) {
        echo '<a class="btn btn-primary" href="' . e(url('orders', ['new' => 1])) . '">નવો ઓર્ડર</a>';
    }
    echo '<a class="btn btn-ghost" href="' . e(url('delivery')) . '">આજની ડિલિવરી</a></div></div>';

    $statusOpts = '<option value="">બધી સ્થિતિ</option>';
    foreach (['new', 'confirmed', 'ready', 'out', 'delivered', 'cancelled'] as $s) {
        $statusOpts .= '<option value="' . $s . '"' . ($status === $s ? ' selected' : '') . '>'
            . e(pa_ord_status_label($s)) . '</option>';
    }
    $customers = rows('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
    echo '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="orders">'
        . '<input class="input" type="search" name="q" value="' . e($q) . '" placeholder="ઓર્ડર નંબર, નામ કે મોબાઇલ">'
        . '<input class="input" type="date" name="from" value="' . e($from) . '">'
        . '<input class="input" type="date" name="to" value="' . e($to) . '">'
        . '<select name="status">' . $statusOpts . '</select>'
        . '<select name="customer_id"><option value="">બધા ગ્રાહક</option>'
        . options($customers, 'id', 'name', $customerId ?: null) . '</select>'
        . '<button class="btn btn-primary" type="submit">બતાવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('orders')) . '">ફિલ્ટર કાઢો</a></form>';

    if ($list === []) {
        echo '<div class="empty mt">આ ફિલ્ટરમાં કોઈ ઓર્ડર નથી.</div>';
        return;
    }

    echo '<div class="card mt"><div class="table-wrap"><table><thead><tr><th>ઓર્ડર</th><th>ગ્રાહક</th>'
        . '<th>ડિલિવરી</th><th>સામાન</th><th>સ્થિતિ</th><th class="right">બિલ</th><th></th></tr></thead><tbody>';
    foreach ($list as $o) {
        $due = $o['bill_id'] !== null ? (float)bill_totals((int)$o['bill_id'])['due'] : null;
        echo '<tr><td><a href="' . e(url('orders', ['id' => $o['id']])) . '">' . e($o['order_no']) . '</a>'
            . (!empty($o['recurring_id']) ? '<div class="muted">નિયમિત ઓર્ડર</div>' : '') . '</td>'
            . '<td>' . e($o['customer_name'])
            . '<div class="muted">' . e($o['mobile']) . ($o['area'] ? ' · ' . e($o['area']) : '') . '</div></td>'
            . '<td>' . e(in_date((string)$o['delivery_date']))
            . '<div class="muted">' . e(pa_ord_slot_label((string)$o['slot']))
            . ($o['delivery_time'] ? ' ' . e(substr((string)$o['delivery_time'], 0, 5)) : '') . '</div>'
            . ($o['driver_name'] ? '<div class="muted">' . e($o['driver_name'])
                . ($o['vehicle_number'] ? ' · ' . e($o['vehicle_number']) : '') . '</div>' : '') . '</td>'
            . '<td>' . e(pa_ord_items_summary((int)$o['id'])) . '</td>'
            . '<td>' . pa_ord_badge((string)$o['status']) . '</td>'
            . '<td class="right">' . ($o['bill_total'] !== null ? e(money($o['bill_total'])) : '-')
            . ($due !== null && $due > 0.009 ? '<div class="muted">બાકી ' . e(money($due)) . '</div>' : '') . '</td>'
            . '<td>';
        if (can('orders.edit') && !in_array($o['status'], ['delivered', 'cancelled'], true)) {
            $opts = '';
            foreach (['new', 'confirmed', 'ready', 'out', 'delivered', 'cancelled'] as $s) {
                $opts .= '<option value="' . $s . '"' . ($o['status'] === $s ? ' selected' : '') . '>'
                    . e(pa_ord_status_label($s)) . '</option>';
            }
            echo '<form class="flex gap" method="post" action="' . e(url('orders')) . '">' . csrf_field()
                . '<input type="hidden" name="action" value="status">'
                . '<input type="hidden" name="id" value="' . (int)$o['id'] . '">'
                . '<select name="status">' . $opts . '</select>'
                . '<button class="btn btn-sm" type="submit">બદલો</button></form>';
        } else {
            echo '<a class="btn btn-sm btn-ghost" href="' . e(url('orders', ['id' => $o['id']])) . '">વિગત</a>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo pager_html($pg, 'orders', array_filter([
        'q' => $q, 'status' => $status, 'customer_id' => $customerId ?: '', 'from' => $from, 'to' => $to,
    ], static fn($v) => $v !== '' && $v !== null));
    echo '</div>';
}

function pa_ord_new(): void
{
    require_can('orders.add');
    $preselect = (int)getp('customer_id');
    $customers = rows(
        'SELECT id, name, mobile, usual_jars, special_discount FROM customers
          WHERE deleted_at IS NULL AND active = 1 ORDER BY name'
    );
    $types = rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id');

    echo '<div class="page-head"><h1>નવો ઓર્ડર</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('orders')) . '">યાદી પર પાછા</a></div>';

    if ($customers === []) {
        echo '<div class="empty">પહેલા ગ્રાહક ઉમેરો, પછી ઓર્ડર બનશે. '
            . '<a href="' . e(url('customers', ['new' => 1])) . '">નવો ગ્રાહક</a></div>';
        return;
    }
    if ($types === []) {
        echo '<div class="empty">પાણીનો કોઈ પ્રકાર ચાલુ નથી. સેટિંગમાં પ્રકાર અને કિંમત નાખો.</div>';
        return;
    }

    $custOpts = '<option value="">ગ્રાહક પસંદ કરો</option>';
    $selectedDue = null;
    foreach ($customers as $c) {
        $bal = customer_balance((int)$c['id']);
        if ((int)$c['id'] === $preselect) {
            $selectedDue = $bal;
        }
        $custOpts .= '<option value="' . (int)$c['id'] . '"'
            . ((int)$c['id'] === $preselect ? ' selected' : '')
            . ' data-due="' . e(number_format((float)$bal['due'], 2, '.', '')) . '"'
            . ' data-advance="' . e(number_format((float)$bal['advance'], 2, '.', '')) . '"'
            . ' data-jars="' . e(num($bal['jars_held'])) . '"'
            . ' data-usual="' . (int)$c['usual_jars'] . '"'
            . ' data-discount="' . e(number_format((float)$c['special_discount'], 2, '.', '')) . '">'
            . e($c['name'] . ' (' . $c['mobile'] . ', બાકી ' . money($bal['due']) . ')') . '</option>';
    }

    echo '<form class="card form" id="order-form" method="post" action="' . e(url('orders')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="create">'
        . pa_ord_field('ગ્રાહક', '<select name="customer_id" id="order-customer" required>' . $custOpts . '</select>')
        . '<div class="card mb" id="order-prev">'
        . ($selectedDue !== null
            ? 'અગાઉનું બાકી: <strong>' . e(money($selectedDue['due'])) . '</strong>'
              . ((float)$selectedDue['advance'] > 0.009 ? ' · એડવાન્સ: <strong>' . e(money($selectedDue['advance'])) . '</strong>' : '')
              . ' · ગ્રાહક પાસે જાર: <strong>' . e(num($selectedDue['jars_held'])) . '</strong>'
            : '<span class="muted">ગ્રાહક પસંદ કરશો એટલે તેનું અગાઉનું બાકી અહીં દેખાશે.</span>')
        . '</div>';

    echo '<h2>સામાન</h2><div class="table-wrap"><table><thead><tr><th>વસ્તુ</th><th>સ્ટોકમાં</th>'
        . '<th>જથ્થો</th><th>એકની કિંમત (₹)</th><th class="right">રકમ</th></tr></thead><tbody>';
    foreach ($types as $ty) {
        echo '<tr data-line><td>' . e(pa_ord_water_name((string)$ty['slug'])) . ' પાણીના જાર</td>'
            . '<td>' . e(num(stock_balance('jar_filled', (int)$ty['id']))) . ' ભરેલા</td>'
            . '<td><input class="input" type="number" min="0" step="1" value="0" data-qty name="jar_qty[' . (int)$ty['id'] . ']"></td>'
            . '<td><input class="input" type="number" min="0" step="0.01" data-price name="jar_price[' . (int)$ty['id'] . ']" value="'
            . e(number_format((float)$ty['jar_price'], 2, '.', '')) . '"></td>'
            . '<td class="right" data-amount>' . e(money(0)) . '</td></tr>';
    }
    echo '<tr data-line><td>કેપ્સ્યુલ</td><td>' . e(num(stock_balance('capsule'))) . ' છે</td>'
        . '<td><input class="input" type="number" min="0" step="1" value="0" data-qty name="capsule_qty"></td>'
        . '<td><input class="input" type="number" min="0" step="0.01" data-price name="capsule_price" value="'
        . e(number_format((float)setting('capsule_price', '0'), 2, '.', '')) . '"></td>'
        . '<td class="right" data-amount>' . e(money(0)) . '</td></tr>';
    echo '</tbody></table></div>'
        . '<p class="muted">નોર્મલ, ઠંડું અને ગરમ એક જ ઓર્ડરમાં નાખી શકાય, સ્ટોક અલગ અલગ જ રહેશે. '
        . 'સ્ટોક ડિલિવરી થાય ત્યારે બાદ થાય છે, ઓર્ડર બનાવતી વખતે નહીં.</p>';

    if (can('discount.give')) {
        echo '<div class="grid-2 mt">'
            . pa_ord_field('ડિસ્કાઉન્ટ (₹)', '<input class="input" type="number" min="0" step="0.01" name="discount_amount" id="order-discount" value="0">',
                'સંબંધનો ડિસ્કાઉન્ટ. આ ખર્ચ નથી, વેચાણમાંથી બાદ થાય છે.')
            . pa_ord_field('ડિસ્કાઉન્ટનું કારણ', '<input class="input" name="discount_reason" placeholder="ડિસ્કાઉન્ટ આપો તો કારણ ફરજિયાત">')
            . '</div>';
    } else {
        echo '<p class="muted mt">ડિસ્કાઉન્ટ આપવાની મંજૂરી તમારી પાસે નથી.</p>';
    }

    echo '<div class="card mt"><div class="grid-3">'
        . '<div><div class="stat-label">બિલ</div><div class="stat-value" id="order-subtotal">' . e(money(0)) . '</div></div>'
        . '<div><div class="stat-label">ડિસ્કાઉન્ટ પછી</div><div class="stat-value" id="order-total">' . e(money(0)) . '</div></div>'
        . '<div><div class="stat-label">અગાઉના બાકી સાથે</div><div class="stat-value" id="order-grand">' . e(money(0)) . '</div></div>'
        . '</div></div>';

    $statusOpts = '';
    foreach (['new', 'confirmed', 'ready', 'out', 'delivered'] as $s) {
        $statusOpts .= '<option value="' . $s . '">' . e(pa_ord_status_label($s)) . '</option>';
    }
    echo '<div class="grid-3 mt">'
        . pa_ord_field('ઓર્ડરની તારીખ', '<input class="input" type="date" name="order_date" required value="' . e(today()) . '">')
        . pa_ord_field('ડિલિવરીની તારીખ', '<input class="input" type="date" name="delivery_date" required value="' . e(today()) . '">')
        . pa_ord_field('સમયનો ગાળો', '<select name="slot">' . pa_ord_slot_options() . '</select>')
        . pa_ord_field('ડિલિવરીનો સમય (હોય તો)', '<input class="input" type="time" name="delivery_time">')
        . pa_ord_field('સ્થિતિ', '<select name="status">' . $statusOpts . '</select>',
            'સીધો ડિલિવર પસંદ કરશો તો સ્ટોક અત્યારે જ બાદ થશે.')
        . pa_ord_field('ડ્રાઇવર (હોય તો)', '<select name="driver_id"><option value="">નક્કી નથી</option>'
            . options(pa_ord_drivers(), 'id', 'name') . '</select>')
        . pa_ord_field('રિક્ષા કે વાહન (હોય તો)', '<select name="vehicle_id"><option value="">નક્કી નથી</option>'
            . options(pa_ord_vehicles(), 'id', 'number') . '</select>')
        . pa_ord_field('ચુકવણીની મુદત', '<input class="input" type="date" name="due_date">')
        . pa_ord_field('ગ્રાહકે કહેલી તારીખ', '<input class="input" type="date" name="promise_date">')
        . '</div>'
        . pa_ord_field('નોંધ', '<textarea name="note" rows="2"></textarea>')
        . '<div class="flex gap mt"><button class="btn btn-primary" type="submit">ઓર્ડર બનાવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('orders')) . '">રદ કરો</a></div>'
        . '</form>';

    echo <<<'JS'
<script>
(function () {
  var form = document.getElementById('order-form');
  if (!form) { return; }
  var customer = document.getElementById('order-customer');
  var prev = document.getElementById('order-prev');
  var discount = document.getElementById('order-discount');
  function rupees(n) {
    return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function due() {
    var o = customer.options[customer.selectedIndex];
    return o && o.dataset.due ? parseFloat(o.dataset.due) : 0;
  }
  function recalc() {
    var subtotal = 0;
    form.querySelectorAll('[data-line]').forEach(function (row) {
      var q = parseFloat(row.querySelector('[data-qty]').value) || 0;
      var p = parseFloat(row.querySelector('[data-price]').value) || 0;
      row.querySelector('[data-amount]').textContent = rupees(q * p);
      subtotal += q * p;
    });
    var d = discount ? (parseFloat(discount.value) || 0) : 0;
    var total = Math.max(subtotal - d, 0);
    document.getElementById('order-subtotal').textContent = rupees(subtotal);
    document.getElementById('order-total').textContent = rupees(total);
    document.getElementById('order-grand').textContent = rupees(total + due());
  }
  customer.addEventListener('change', function () {
    var o = customer.options[customer.selectedIndex];
    if (!o || !o.value) {
      prev.textContent = 'ગ્રાહક પસંદ કરશો એટલે તેનું અગાઉનું બાકી અહીં દેખાશે.';
    } else {
      var text = 'અગાઉનું બાકી: ' + rupees(parseFloat(o.dataset.due) || 0);
      if (parseFloat(o.dataset.advance) > 0) { text += ' · એડવાન્સ: ' + rupees(parseFloat(o.dataset.advance)); }
      text += ' · ગ્રાહક પાસે જાર: ' + o.dataset.jars;
      if (parseInt(o.dataset.usual, 10) > 0) { text += ' · સામાન્ય રીતે ' + o.dataset.usual + ' જાર'; }
      if (parseFloat(o.dataset.discount) > 0) { text += ' · ખાસ ડિસ્કાઉન્ટ: ' + rupees(parseFloat(o.dataset.discount)); }
      prev.textContent = text;
    }
    recalc();
  });
  form.addEventListener('input', recalc);
  recalc();
})();
</script>
JS;
}

function pa_ord_view(int $id): void
{
    $o = pa_ord_get($id);
    if ($o === null) {
        echo '<div class="page-head"><h1>ઓર્ડર</h1></div>'
            . '<div class="empty">આ ઓર્ડર મળ્યો નથી. <a href="' . e(url('orders')) . '">ઓર્ડરની યાદી</a></div>';
        return;
    }
    $bal = customer_balance((int)$o['customer_id']);
    $bt = $o['bill_id'] !== null ? bill_totals((int)$o['bill_id']) : null;

    echo '<div class="page-head"><h1>ઓર્ડર ' . e($o['order_no']) . ' ' . pa_ord_badge((string)$o['status']) . '</h1>'
        . '<div class="flex gap">';
    if ($o['bill_id'] !== null) {
        echo '<a class="btn" href="' . e(url('bills', ['id' => $o['bill_id']])) . '">બિલ ' . e($o['bill_no']) . '</a>';
    }
    if (can('payments.add')) {
        echo '<a class="btn btn-primary" href="' . e(url('payments', array_filter([
            'customer_id' => $o['customer_id'], 'bill_id' => $o['bill_id'] ?: '',
        ], static fn($v) => $v !== '' && $v !== null))) . '">ચુકવણી લો</a>';
    }
    if (can('orders.edit') && $o['status'] !== 'cancelled') {
        echo '<a class="btn btn-ghost" href="' . e(url('orders', ['edit' => $id])) . '">સુધારો</a>';
    }
    echo '<a class="btn btn-ghost" href="' . e(url('customers', ['id' => $o['customer_id']])) . '">ગ્રાહકનું લેજર</a>'
        . '<a class="btn btn-ghost" href="' . e(url('orders')) . '">યાદી</a></div></div>';

    echo '<div class="cards">';
    foreach ([
        ['બિલ', $bt !== null ? money($bt['subtotal']) : '-', ''],
        ['ડિસ્કાઉન્ટ', $bt !== null ? money($bt['discount']) : '-', (string)($o['discount_reason'] ?? '')],
        ['આપવાના', $bt !== null ? money($bt['total']) : '-', ''],
        ['આ બિલમાં મળ્યા', $bt !== null ? money($bt['paid']) : '-', ''],
        ['આ બિલનું બાકી', $bt !== null ? money($bt['due']) : '-', ''],
        ['ગ્રાહકનું કુલ ઉધાર', money($bal['due']), (float)$bal['advance'] > 0.009 ? 'એડવાન્સ ' . money($bal['advance']) : ''],
        ['ગ્રાહક પાસે જાર', num($bal['jars_held']), ''],
    ] as [$lbl, $v, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($v) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div>';
    if ($o['status'] !== 'delivered' && $o['status'] !== 'cancelled') {
        echo '<p class="muted mt">આ ઓર્ડર હજી ડિલિવર થયો નથી, એટલે તેનું બિલ વેચાણ અને ઉધારમાં ગણાતું નથી. '
            . 'એડવાન્સ લેવો હોય તો ચુકવણી નોંધી શકાય.</p>';
    }

    echo '<div class="grid-2 mt"><div class="card"><h2>વિગત</h2><div class="grid-2">';
    $stamp = static fn(?string $s): string => $s === null || $s === ''
        ? '-' : in_date(substr($s, 0, 10)) . ' ' . substr($s, 11, 5);
    $info = [
        'ગ્રાહક' => (string)$o['customer_name'],
        'મોબાઇલ' => (string)$o['mobile'],
        'વિસ્તાર' => (string)($o['area'] ?: '-'),
        'સરનામું' => (string)($o['address'] ?: '-'),
        'ઓર્ડરની તારીખ' => in_date((string)$o['order_date']),
        'ડિલિવરીની તારીખ' => in_date((string)$o['delivery_date']),
        'સમય' => pa_ord_slot_label((string)$o['slot'])
            . ($o['delivery_time'] ? ', ' . substr((string)$o['delivery_time'], 0, 5) : ''),
        'ડિલિવરીની સ્થિતિ' => pa_ord_status_label((string)$o['delivery_status']),
        'ડ્રાઇવર' => (string)($o['driver_name'] ?? '-'),
        'વાહન' => (string)($o['vehicle_number'] ?? '-'),
        'નીકળ્યાનો સમય' => $stamp($o['out_at'] ?? null),
        'ડિલિવરીનો સમય' => $stamp($o['delivered_at'] ?? null),
        'ચુકવણીની મુદત' => in_date($o['due_date'] ?? null),
        'ગ્રાહકે કહેલી તારીખ' => in_date($o['promise_date'] ?? null),
        'બનાવનાર' => (string)($o['created_name'] ?? '-'),
        'નિયમિત ઓર્ડર' => !empty($o['recurring_id']) ? 'હા' : 'ના',
    ];
    foreach ($info as $k => $v) {
        echo '<div><div class="stat-label">' . e($k) . '</div><div>' . e($v) . '</div></div>';
    }
    echo '</div>';
    if (!empty($o['fail_reason'])) {
        echo '<p class="mt"><span class="badge badge-bad">ડિલિવરી ન થઈ</span> ' . e($o['fail_reason']) . '</p>';
    }
    if (!empty($o['note'])) {
        echo '<p class="muted mt">' . e($o['note']) . '</p>';
    }
    if (!empty($o['map_url']) && preg_match('#^https?://#i', (string)$o['map_url'])) {
        echo '<p class="mt"><a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="'
            . e($o['map_url']) . '">ગૂગલ મેપ</a></p>';
    }
    echo '</div>';

    echo '<div class="card"><h2>સામાન</h2>';
    $items = pa_ord_items($id);
    if ($items === []) {
        echo '<div class="empty">આ ઓર્ડરમાં કોઈ સામાન નોંધાયો નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>વસ્તુ</th><th class="right">જથ્થો</th>'
            . '<th class="right">કિંમત</th><th class="right">રકમ</th></tr></thead><tbody>';
        foreach ($items as $it) {
            echo '<tr><td>' . e($it['item_type'] === 'capsule'
                    ? 'કેપ્સ્યુલ'
                    : pa_ord_water_name((string)($it['water_slug'] ?? '')) . ' પાણીના જાર') . '</td>'
                . '<td class="right">' . e(num($it['qty'])) . '</td>'
                . '<td class="right">' . e(money($it['unit_price'])) . '</td>'
                . '<td class="right">' . e(money($it['amount'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if (can('stock.add')) {
        echo '<p class="mt"><a class="btn btn-sm btn-ghost" href="'
            . e(url('stock', ['customer_id' => $o['customer_id']])) . '">જાર પરત નોંધો</a></p>';
    }
    echo '</div></div>';

    // ---- Sthiti badlo ----
    $next = [
        'new' => ['confirmed', 'ready', 'out', 'delivered', 'cancelled'],
        'confirmed' => ['ready', 'out', 'delivered', 'cancelled'],
        'ready' => ['out', 'delivered', 'cancelled'],
        'out' => ['delivered', 'ready', 'cancelled'],
        'delivered' => can('entries.old_edit') ? ['cancelled'] : [],
        'cancelled' => [],
    ][(string)$o['status']] ?? [];
    if (can('orders.edit') && $next !== []) {
        echo '<div class="card mt"><h2>સ્થિતિ બદલો</h2><div class="flex gap">';
        foreach ($next as $s) {
            $confirm = $s === 'cancelled'
                ? ' data-confirm="' . e($o['status'] === 'delivered'
                    ? 'આ ઓર્ડર ડિલિવર થઈ ગયો છે. રદ કરશો તો સ્ટોક પાછો આવશે અને વેચાણમાંથી બાદ થશે. ખરેખર રદ કરવો છે?'
                    : 'આ ઓર્ડર ખરેખર રદ કરવો છે?') . '"'
                : '';
            echo '<form method="post" action="' . e(url('orders')) . '"' . $confirm . '>' . csrf_field()
                . '<input type="hidden" name="action" value="status">'
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<input type="hidden" name="status" value="' . $s . '">'
                . '<button class="btn' . ($s === 'delivered' ? ' btn-primary' : ($s === 'cancelled' ? ' btn-danger' : ''))
                . '" type="submit">' . e(pa_ord_status_label($s)) . '</button></form>';
        }
        echo '</div><p class="muted mt">ડિલિવર કરશો એટલે ભરેલા જાર અને કેપ્સ્યુલ સ્ટોકમાંથી બાદ થશે '
            . 'અને જાર ગ્રાહકના નામે ચડશે. સ્ટોક ઓછો હશે તો નોંધ નહીં થાય અને કારણ દેખાશે.</p></div>';
    }

    if ($o['bill_id'] !== null) {
        $payments = rows(
            'SELECT p.*, m.name_gu AS mode_name, pe.name AS collector_name FROM payments p
               LEFT JOIN payment_modes m ON m.id = p.mode_id
               LEFT JOIN people pe ON pe.id = p.collected_by
              WHERE p.bill_id = ? ORDER BY p.payment_date, p.id',
            [(int)$o['bill_id']]
        );
        echo '<div class="card mt"><h2>આ બિલની ચુકવણી</h2>';
        if ($payments === []) {
            echo '<div class="empty">આ બિલ સામે હજી કોઈ ચુકવણી નોંધાઈ નથી.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>રીત</th><th>લેનાર</th>'
                . '<th class="right">રકમ</th></tr></thead><tbody>';
            foreach ($payments as $pay) {
                echo '<tr><td>' . e(in_date((string)$pay['payment_date'])) . '</td>'
                    . '<td>' . e($pay['mode_name'] ?? '-')
                    . ($pay['kind'] === 'reversal' ? ' <span class="badge badge-warn">ઉલટાવેલી</span>' : '')
                    . ($pay['txn_id'] ? '<div class="muted">' . e($pay['txn_id']) . '</div>' : '') . '</td>'
                    . '<td>' . e($pay['collector_name'] ?? '-') . '</td>'
                    . '<td class="right">' . e(money($pay['amount'])) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';
    }
}

function pa_ord_edit(int $id): void
{
    require_can('orders.edit');
    $o = pa_ord_get($id);
    if ($o === null || $o['status'] === 'cancelled') {
        echo '<div class="page-head"><h1>ઓર્ડર સુધારો</h1></div>'
            . '<div class="empty">' . ($o === null ? 'આ ઓર્ડર મળ્યો નથી.' : 'રદ થયેલો ઓર્ડર સુધરાતો નથી.')
            . ' <a href="' . e(url('orders')) . '">ઓર્ડરની યાદી</a></div>';
        return;
    }
    $delivered = $o['status'] === 'delivered';
    $datesLocked = (string)$o['order_date'] < today() && !can('entries.old_edit');

    echo '<div class="page-head"><h1>ઓર્ડર ' . e($o['order_no']) . ' સુધારો</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('orders', ['id' => $id])) . '">પાછા</a></div>'
        . '<p class="muted mb">' . e($o['customer_name']) . ' · ' . e(pa_ord_items_summary($id))
        . '. સામાન અને કિંમત અહીં બદલાતા નથી, કારણ કે એથી બિલ અને સ્ટોક બંને બગડે. '
        . 'સામાન ખોટો હોય તો ઓર્ડર રદ કરીને નવો બનાવો.</p>';

    if ($delivered) {
        echo '<div class="card mb"><p><span class="badge badge-warn">ડિલિવર થઈ ગયો છે</span> '
            . 'ફક્ત નોંધ બદલાશે'
            . (can('entries.old_edit') ? ', અને તમને જૂની નોંધની મંજૂરી છે એટલે ચુકવણીની મુદત પણ.' : '.')
            . '</p></div>';
    } elseif ($datesLocked) {
        echo '<div class="card mb"><p><span class="badge badge-warn">જૂનો ઓર્ડર</span> '
            . 'તારીખો બદલવાની મંજૂરી તમારી પાસે નથી, બાકીનું સુધારી શકાશે.</p></div>';
    }

    echo '<form class="card form" method="post" action="' . e(url('orders')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="update">'
        . '<input type="hidden" name="id" value="' . $id . '">';

    if (!$delivered) {
        echo '<div class="grid-3">';
        if (!$datesLocked) {
            echo pa_ord_field('ઓર્ડરની તારીખ', '<input class="input" type="date" name="order_date" required value="' . e($o['order_date']) . '">')
                . pa_ord_field('ડિલિવરીની તારીખ', '<input class="input" type="date" name="delivery_date" required value="' . e($o['delivery_date']) . '">');
        }
        echo pa_ord_field('સમયનો ગાળો', '<select name="slot">' . pa_ord_slot_options((string)$o['slot']) . '</select>')
            . pa_ord_field('ડિલિવરીનો સમય', '<input class="input" type="time" name="delivery_time" value="'
                . e($o['delivery_time'] ? substr((string)$o['delivery_time'], 0, 5) : '') . '">')
            . pa_ord_field('ડ્રાઇવર', '<select name="driver_id"><option value="">નક્કી નથી</option>'
                . options(pa_ord_drivers(), 'id', 'name', $o['driver_id'] ?? null) . '</select>')
            . pa_ord_field('રિક્ષા કે વાહન', '<select name="vehicle_id"><option value="">નક્કી નથી</option>'
                . options(pa_ord_vehicles(), 'id', 'number', $o['vehicle_id'] ?? null) . '</select>')
            . '</div>';
    }
    if (!$delivered || can('entries.old_edit')) {
        echo '<div class="grid-2">'
            . pa_ord_field('ચુકવણીની મુદત', '<input class="input" type="date" name="due_date" value="' . e($o['due_date'] ?? '') . '">')
            . pa_ord_field('ગ્રાહકે કહેલી તારીખ', '<input class="input" type="date" name="promise_date" value="' . e($o['promise_date'] ?? '') . '">')
            . '</div>';
    }
    echo pa_ord_field('નોંધ', '<textarea name="note" rows="2">' . e($o['note'] ?? '') . '</textarea>')
        . '<div class="flex gap mt"><button class="btn btn-primary" type="submit">સાચવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('orders', ['id' => $id])) . '">રદ કરો</a></div>'
        . '</form>';
}
