<?php
declare(strict_types=1);

/**
 * Paani, jaar ane capsule no stock.
 *
 * Stock kyaarey haathe lakhelo aankdo nathi: darek ferfaar stock_movements
 * ma nondhaay chhe, ane balance e nondho no sarvaalo chhe.
 * Kharidi ni kimmat fakt record maate chhe, kharch ma aapoaap nathi jati,
 * nahi to e j kharch be vaar ganai jaay.
 */

function pa_stk_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_stk_water_name(string $slug): string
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

function pa_stk_item_label(string $i): string
{
    return [
        'water_litre' => 'પાણી (લિટર)', 'jar_filled' => 'ભરેલા જાર',
        'jar_empty' => 'ખાલી જાર', 'jar_damaged' => 'તૂટેલા જાર',
        'jar_customer' => 'ગ્રાહકો પાસે જાર', 'capsule' => 'કેપ્સ્યુલ',
    ][$i] ?? $i;
}

function pa_stk_reason_label(string $r): string
{
    return [
        'delivery' => 'ડિલિવરી', 'delivered' => 'ડિલિવરી', 'order' => 'ઓર્ડર',
        'return' => 'જાર પરત', 'jar_return' => 'જાર પરત', 'purchase' => 'ખરીદી',
        'production' => 'પાણી બનાવ્યું', 'fill' => 'જાર ભર્યા', 'damage' => 'તૂટેલા',
        'adjustment' => 'હાથે સુધારો', 'cancellation' => 'રદ કર્યું', 'cancel' => 'રદ કર્યું',
        'reversal' => 'ઉલટાવ્યું', 'retail' => 'રિટેલ વેચાણ', 'retail_cancel' => 'રિટેલ રદ',
    ][$r] ?? $r;
}

function pa_stk_qty(mixed $v): string
{
    $f = (float)$v;
    return num($f, abs($f - round($f)) < 0.001 ? 0 : 2);
}

function pa_stk_types(): array
{
    return rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id');
}

function pa_stk_type_options(mixed $selected = null): string
{
    $out = [];
    foreach (pa_stk_types() as $t) {
        $out[] = ['id' => $t['id'], 'label' => pa_stk_water_name((string)$t['slug'])];
    }
    return options($out, 'id', 'label', $selected);
}

function pa_stk_allow_negative(): bool
{
    return setting('allow_negative_stock', '0') === '1';
}

function pa_stk_tx(callable $fn): mixed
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

function pa_stk_field(string $label, string $input, string $hint = ''): string
{
    return '<div class="field"><label>' . e($label) . '</label>' . $input
        . ($hint !== '' ? '<div class="muted">' . e($hint) . '</div>' : '') . '</div>';
}

/** Pasand karel supplier, ke form ma lakhelo navo supplier. */
function pa_stk_supplier_id(): ?int
{
    $new = trim(post('new_supplier_name'));
    if ($new !== '') {
        $found = row('SELECT id FROM suppliers WHERE name = ? AND deleted_at IS NULL', [$new]);
        if ($found !== null) {
            return (int)$found['id'];
        }
        return insert('suppliers', [
            'name' => $new,
            'phone' => trim(post('new_supplier_phone')) ?: null,
            'address' => null,
            'active' => 1,
        ]);
    }
    $id = (int)post('supplier_id');
    if ($id > 0 && row('SELECT id FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$id]) !== null) {
        return $id;
    }
    return null;
}

function pa_stk_supplier_fields(): string
{
    $suppliers = rows('SELECT id, name FROM suppliers WHERE deleted_at IS NULL AND active = 1 ORDER BY name');
    return '<div class="grid-3">'
        . pa_stk_field('સપ્લાયર', '<select name="supplier_id"><option value="">સપ્લાયર નક્કી નથી</option>'
            . options($suppliers, 'id', 'name') . '</select>')
        . pa_stk_field('નવો સપ્લાયર હોય તો નામ', '<input class="input" name="new_supplier_name">',
            'અહીં નામ લખશો તો નવો સપ્લાયર બની જશે.')
        . pa_stk_field('નવા સપ્લાયરનો મોબાઇલ', '<input class="input" name="new_supplier_phone" inputmode="tel">')
        . '</div>';
}

function pa_stk_handle_purchase(string $page, ?string $forceItem = null): void
{
    require_can('stock.add');
    $item = $forceItem ?? post('item');
    if (!in_array($item, ['jar', 'capsule'], true)) {
        flash('શું ખરીદ્યું તે પસંદ કરો.', 'error');
        redirect($page);
    }
    $date = trim(post('purchase_date')) ?: today();
    $qty = (int)post('qty');
    $cost = max(0.0, (float)post('cost'));
    if (!pa_stk_valid_date($date) || $qty <= 0) {
        flash('તારીખ અને જથ્થો બંને સાચા નાખો.', 'error');
        redirect($page);
    }
    $uid = current_user()['id'] ?? null;
    pa_stk_tx(static function () use ($item, $date, $qty, $cost, $uid): void {
        $supplierId = pa_stk_supplier_id();
        $pid = insert('inventory_purchases', [
            'purchase_date' => $date,
            'item' => $item,
            'supplier_id' => $supplierId,
            'qty' => $qty,
            'cost' => $cost,
            'note' => trim(post('note')) ?: null,
            'created_by' => $uid,
        ]);
        stock_move($item === 'jar' ? 'jar_empty' : 'capsule', (float)$qty, 'purchase', [
            'ref_type' => 'inventory_purchase', 'ref_id' => $pid, 'date' => $date,
            'note' => trim(post('note')) ?: null,
        ]);
        audit('stock', 'purchase', (string)$pid, null, [
            'item' => $item, 'qty' => $qty, 'cost' => $cost, 'supplier_id' => $supplierId,
        ]);
    });
    flash($item === 'jar'
        ? num($qty) . ' નવા જાર ખાલી જારમાં ઉમેરાઈ ગયા.'
        : num($qty) . ' કેપ્સ્યુલ સ્ટોકમાં ઉમેરાઈ ગયા.');
    redirect($page);
}

function pa_stk_post(string $page): void
{
    $action = post('action');
    $uid = current_user()['id'] ?? null;

    if ($action === 'purchase') {
        pa_stk_handle_purchase($page, $page === 'capsules' ? 'capsule' : null);
    }

    if ($action === 'production') {
        require_can('stock.add');
        $date = trim(post('production_date')) ?: today();
        $typeId = (int)post('water_type_id');
        $litres = max(0.0, (float)post('litres'));
        $jars = max(0, (int)post('jars_filled'));
        $type = $typeId > 0 ? row('SELECT * FROM water_types WHERE id = ?', [$typeId]) : null;
        if (!pa_stk_valid_date($date) || $type === null || ($litres <= 0 && $jars <= 0)) {
            flash('તારીખ, પાણીનો પ્રકાર અને બનાવેલું પાણી કે ભરેલા જાર નાખો.', 'error');
            redirect('stock');
        }
        $perJar = (float)setting('jar_litres', '20');
        if ($perJar <= 0) {
            $perJar = 20.0;
        }
        $needed = $jars * $perJar;
        if ($jars > 0 && !pa_stk_allow_negative()) {
            $available = stock_balance('water_litre', $typeId) + $litres;
            if ($available + 0.001 < $needed) {
                flash('આટલું પાણી નથી. ' . num($jars) . ' જાર માટે ' . pa_stk_qty($needed)
                    . ' લિટર જોઈએ, ' . pa_stk_water_name((string)$type['slug'])
                    . ' પાણી ' . pa_stk_qty($available) . ' લિટર છે.', 'error');
                redirect('stock');
            }
            $empty = stock_balance('jar_empty');
            if ($empty + 0.001 < $jars) {
                flash('ખાલી જાર ઓછા છે. ' . num($jars) . ' જાર ભરવા છે, ખાલી જાર '
                    . pa_stk_qty($empty) . ' છે.', 'error');
                redirect('stock');
            }
        }
        pa_stk_tx(static function () use ($date, $typeId, $litres, $jars, $needed, $uid): void {
            $note = trim(post('note')) ?: null;
            $pid = insert('water_production', [
                'production_date' => $date,
                'water_type_id' => $typeId,
                'litres' => $litres,
                'jars_filled' => $jars,
                'note' => $note,
                'created_by' => $uid,
            ]);
            $ref = ['ref_type' => 'water_production', 'ref_id' => $pid, 'date' => $date, 'note' => $note];
            if ($litres > 0) {
                stock_move('water_litre', $litres, 'production', $ref + ['water_type_id' => $typeId]);
            }
            if ($jars > 0) {
                stock_move('water_litre', -$needed, 'fill', $ref + ['water_type_id' => $typeId]);
                stock_move('jar_empty', -(float)$jars, 'fill', $ref);
                stock_move('jar_filled', (float)$jars, 'fill', $ref + ['water_type_id' => $typeId]);
            }
            audit('stock', 'production', (string)$pid, null, [
                'water_type_id' => $typeId, 'litres' => $litres, 'jars_filled' => $jars,
            ]);
        });
        flash('પાણીની નોંધ થઈ ગઈ. ' . pa_stk_qty($litres) . ' લિટર બનાવ્યું, ' . num($jars) . ' જાર ભર્યા.');
        redirect('stock');
    }

    if ($action === 'jar_return') {
        require_can('stock.add');
        $date = trim(post('return_date')) ?: today();
        $customerId = (int)post('customer_id');
        $qty = max(0, (int)post('qty'));
        $damagedQty = max(0, (int)post('damaged_qty'));
        $customer = $customerId > 0
            ? row('SELECT id, name FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) : null;
        if (!pa_stk_valid_date($date) || $customer === null || ($qty + $damagedQty) <= 0) {
            flash('તારીખ, ગ્રાહક અને પરત આવેલા જાર નાખો.', 'error');
            redirect('stock', $customerId > 0 ? ['customer_id' => $customerId] : []);
        }
        $held = stock_balance('jar_customer', null, $customerId);
        if (!pa_stk_allow_negative() && $held + 0.001 < $qty + $damagedQty) {
            flash($customer['name'] . ' પાસે ' . pa_stk_qty($held) . ' જાર બાકી છે, એટલે '
                . num($qty + $damagedQty) . ' જાર પરત નોંધી શકાય નહીં. જારનો હિસાબ તપાસો.', 'error');
            redirect('stock', ['customer_id' => $customerId]);
        }
        $orderId = (int)post('order_id');
        if ($orderId > 0) {
            $o = row('SELECT id FROM orders WHERE id = ? AND customer_id = ? AND deleted_at IS NULL', [$orderId, $customerId]);
            if ($o === null) {
                $orderId = 0;
            }
        }
        $receivedBy = (int)post('received_by');
        if ($receivedBy > 0 && row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$receivedBy]) === null) {
            $receivedBy = 0;
        }
        pa_stk_tx(static function () use ($date, $customerId, $qty, $damagedQty, $orderId, $receivedBy, $uid): void {
            $note = trim(post('note')) ?: null;
            $rid = insert('jar_returns', [
                'return_date' => $date,
                'customer_id' => $customerId,
                'order_id' => $orderId > 0 ? $orderId : null,
                'qty' => $qty,
                'damaged_qty' => $damagedQty,
                'received_by' => $receivedBy > 0 ? $receivedBy : null,
                'note' => $note,
                'created_by' => $uid,
            ]);
            $ref = ['ref_type' => 'jar_return', 'ref_id' => $rid, 'date' => $date, 'note' => $note];
            stock_move('jar_customer', -(float)($qty + $damagedQty), 'jar_return', $ref + ['customer_id' => $customerId]);
            if ($qty > 0) {
                stock_move('jar_empty', (float)$qty, 'jar_return', $ref + ['customer_id' => $customerId]);
            }
            if ($damagedQty > 0) {
                stock_move('jar_damaged', (float)$damagedQty, 'jar_return', $ref + ['customer_id' => $customerId]);
            }
            audit('stock', 'jar_return', (string)$rid, null, [
                'customer_id' => $customerId, 'qty' => $qty, 'damaged_qty' => $damagedQty,
            ]);
        });
        flash($customer['name'] . ' ના ' . num($qty) . ' સારા અને ' . num($damagedQty) . ' તૂટેલા જાર પરત નોંધાયા.');
        redirect('stock', ['customer_id' => $customerId]);
    }

    if ($action === 'damage') {
        require_can('stock.add');
        $date = trim(post('damage_date')) ?: today();
        $source = post('source');
        $qty = max(0, (int)post('qty'));
        $typeId = (int)post('water_type_id');
        if (!pa_stk_valid_date($date) || !in_array($source, ['jar_empty', 'jar_filled'], true) || $qty <= 0) {
            flash('તારીખ, કયા જાર તૂટ્યા અને કેટલા તે નાખો.', 'error');
            redirect('stock');
        }
        if ($source === 'jar_filled' && row('SELECT id FROM water_types WHERE id = ?', [$typeId]) === null) {
            flash('ભરેલા જાર તૂટ્યા હોય તો પાણીનો પ્રકાર પસંદ કરો.', 'error');
            redirect('stock');
        }
        $balance = stock_balance($source, $source === 'jar_filled' ? $typeId : null);
        if (!pa_stk_allow_negative() && $balance + 0.001 < $qty) {
            flash(pa_stk_item_label($source) . ' ' . pa_stk_qty($balance) . ' જ છે, એટલે '
                . num($qty) . ' તૂટેલા નોંધી શકાય નહીં.', 'error');
            redirect('stock');
        }
        pa_stk_tx(static function () use ($date, $source, $qty, $typeId): void {
            $note = trim(post('note')) ?: null;
            $o = ['date' => $date, 'note' => $note, 'ref_type' => 'manual'];
            if ($source === 'jar_filled') {
                $o['water_type_id'] = $typeId;
            }
            stock_move($source, -(float)$qty, 'damage', $o);
            stock_move('jar_damaged', (float)$qty, 'damage', ['date' => $date, 'note' => $note, 'ref_type' => 'manual']);
            audit('stock', 'damage', $source, null, ['qty' => $qty, 'water_type_id' => $typeId ?: null, 'note' => $note]);
        });
        flash(num($qty) . ' જાર તૂટેલા નોંધાયા.');
        redirect('stock');
    }

    if ($action === 'adjustment') {
        if (!can('settings.edit') && !can('stock.edit')) {
            require_can('stock.edit');
        }
        $date = trim(post('adjust_date')) ?: today();
        $item = post('item');
        $qty = abs((float)post('qty'));
        $direction = post('direction') === 'subtract' ? -1 : 1;
        $why = trim(post('reason_text'));
        $items = ['water_litre', 'jar_filled', 'jar_empty', 'jar_damaged', 'jar_customer', 'capsule'];
        if (!pa_stk_valid_date($date) || !in_array($item, $items, true) || $qty <= 0 || $why === '') {
            flash('તારીખ, વસ્તુ, જથ્થો અને સુધારાનું કારણ બધું જરૂરી છે.', 'error');
            redirect('stock');
        }
        $typeId = (int)post('water_type_id');
        $customerId = (int)post('customer_id');
        if (in_array($item, ['water_litre', 'jar_filled'], true)
            && row('SELECT id FROM water_types WHERE id = ?', [$typeId]) === null) {
            flash('આ વસ્તુ માટે પાણીનો પ્રકાર પસંદ કરો.', 'error');
            redirect('stock');
        }
        if ($item === 'jar_customer'
            && row('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) === null) {
            flash('ગ્રાહક પાસેના જાર સુધારવા ગ્રાહક પસંદ કરો.', 'error');
            redirect('stock');
        }
        $useType = in_array($item, ['water_litre', 'jar_filled'], true) ? $typeId : null;
        $useCustomer = $item === 'jar_customer' ? $customerId : null;
        $before = stock_balance($item, $useType, $useCustomer);
        if ($direction < 0 && !pa_stk_allow_negative() && $before + 0.001 < $qty) {
            flash(pa_stk_item_label($item) . ' ' . pa_stk_qty($before) . ' જ છે, એમાંથી '
                . pa_stk_qty($qty) . ' બાદ થઈ શકે નહીં.', 'error');
            redirect('stock');
        }
        pa_stk_tx(static function () use ($date, $item, $qty, $direction, $why, $useType, $useCustomer, $before): void {
            $o = ['date' => $date, 'note' => $why, 'ref_type' => 'manual'];
            if ($useType !== null) {
                $o['water_type_id'] = $useType;
            }
            if ($useCustomer !== null) {
                $o['customer_id'] = $useCustomer;
            }
            stock_move($item, $direction * $qty, 'adjustment', $o);
            audit('stock', 'adjustment', $item,
                ['balance' => $before],
                ['balance' => $before + $direction * $qty, 'reason' => $why,
                 'water_type_id' => $useType, 'customer_id' => $useCustomer]);
        });
        flash('સ્ટોકનો સુધારો નોંધાઈ ગયો અને પ્રવૃત્તિ નોંધમાં રહેશે.');
        redirect('stock');
    }

    if ($action === 'add_supplier') {
        require_can('stock.add');
        $name = trim(post('name'));
        if ($name === '') {
            flash('સપ્લાયરનું નામ લખો.', 'error');
            redirect($page);
        }
        if (row('SELECT id FROM suppliers WHERE name = ? AND deleted_at IS NULL', [$name]) !== null) {
            flash('આ સપ્લાયર પહેલેથી છે.', 'error');
            redirect($page);
        }
        $sid = insert('suppliers', [
            'name' => $name,
            'phone' => trim(post('phone')) ?: null,
            'address' => trim(post('address')) ?: null,
            'active' => 1,
        ]);
        audit('stock', 'add_supplier', (string)$sid, null, ['name' => $name]);
        flash('સપ્લાયર ઉમેરાઈ ગયો.');
        redirect($page);
    }

    flash('આ કામ ઓળખાયું નથી.', 'error');
    redirect($page);
}

function pa_stk_movements_html(array $list): string
{
    if ($list === []) {
        return '<div class="empty">આ ગાળામાં સ્ટોકની કોઈ નોંધ નથી.</div>';
    }
    $h = '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>વસ્તુ</th><th>કારણ</th>'
        . '<th>ગ્રાહક</th><th>નોંધનાર</th><th class="right">ફેરફાર</th></tr></thead><tbody>';
    foreach ($list as $m) {
        $qty = (float)$m['qty'];
        $h .= '<tr><td>' . e(in_date((string)$m['movement_date'])) . '</td>'
            . '<td>' . e(pa_stk_item_label((string)$m['item']))
            . (!empty($m['water_slug']) ? '<div class="muted">' . e(pa_stk_water_name((string)$m['water_slug'])) . '</div>' : '') . '</td>'
            . '<td>' . e(pa_stk_reason_label((string)$m['reason']))
            . ($m['note'] ? '<div class="muted">' . e($m['note']) . '</div>' : '') . '</td>'
            . '<td>' . e($m['customer_name'] ?? '-') . '</td>'
            . '<td>' . e($m['entered_name'] ?? '-') . '</td>'
            . '<td class="right">' . ($qty > 0 ? '+' : '') . e(pa_stk_qty($qty)) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}

function pa_stk_movements_query(array $where, array $p, array $pg): array
{
    return rows(
        'SELECT m.*, wt.slug AS water_slug, c.name AS customer_name, u.name AS entered_name
           FROM stock_movements m
           LEFT JOIN water_types wt ON wt.id = m.water_type_id
           LEFT JOIN customers c ON c.id = m.customer_id
           LEFT JOIN users u ON u.id = m.created_by
          WHERE ' . implode(' AND ', $where)
          . ' ORDER BY m.movement_date DESC, m.id DESC LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $p
    );
}

function page_stock(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        try {
            pa_stk_post('stock');
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'error');
            redirect('stock');
        }
        return;
    }

    $t = today();
    $types = pa_stk_types();
    $filled = 0.0;
    $water = 0.0;
    foreach ($types as $ty) {
        $filled += stock_balance('jar_filled', (int)$ty['id']);
        $water += stock_balance('water_litre', (int)$ty['id']);
    }
    $empty = stock_balance('jar_empty');
    $damaged = stock_balance('jar_damaged');
    $withCustomers = stock_balance('jar_customer');
    $capsules = stock_balance('capsule');
    $lowJar = (float)setting('low_jar_stock', '10');
    $lowCap = (float)setting('low_capsule_stock', '20');

    echo '<div class="page-head"><h1>પાણી અને જાર સ્ટોક</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('capsules')) . '">કેપ્સ્યુલ સ્ટોક</a></div>';

    if ($filled <= $lowJar || $capsules <= $lowCap) {
        echo '<div class="card mb"><h2>ચેતવણી</h2>';
        if ($filled <= $lowJar) {
            echo '<p><span class="badge badge-warn">ઓછો સ્ટોક</span> ભરેલા જાર ' . e(pa_stk_qty($filled))
                . ' છે, ચેતવણીની હદ ' . e(pa_stk_qty($lowJar)) . ' છે.</p>';
        }
        if ($capsules <= $lowCap) {
            echo '<p><span class="badge badge-warn">ઓછો સ્ટોક</span> કેપ્સ્યુલ ' . e(pa_stk_qty($capsules))
                . ' છે, ચેતવણીની હદ ' . e(pa_stk_qty($lowCap)) . ' છે.</p>';
        }
        echo '</div>';
    }

    echo '<div class="cards">';
    foreach ([
        ['ભરેલા જાર', pa_stk_qty($filled), ''],
        ['ખાલી જાર', pa_stk_qty($empty), ''],
        ['ગ્રાહકો પાસે', pa_stk_qty($withCustomers), 'પરત લેવાના'],
        ['તૂટેલા જાર', pa_stk_qty($damaged), ''],
        ['કુલ જાર', pa_stk_qty($filled + $empty + $damaged + $withCustomers), ''],
        ['તૈયાર પાણી', pa_stk_qty($water) . ' લિટર', 'જારમાં ભર્યા વગરનું'],
        ['કેપ્સ્યુલ', pa_stk_qty($capsules), ''],
        ['એક જાર', pa_stk_qty((float)setting('jar_litres', '20')) . ' લિટર', 'સેટિંગમાંથી'],
    ] as [$lbl, $v, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($v) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div>';

    echo '<div class="card mt"><h2>પ્રકાર પ્રમાણે પાણી</h2>';
    if ($types === []) {
        echo '<div class="empty">પાણીનો કોઈ પ્રકાર ચાલુ નથી. સેટિંગમાં પ્રકાર ચાલુ કરો.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>પ્રકાર</th><th class="right">આજે બનાવ્યું</th>'
            . '<th class="right">આજે ભરેલા જાર</th><th class="right">આજે વેચાયેલા જાર</th>'
            . '<th class="right">આજે રિટેલ લિટર</th><th class="right">બાકી પાણી</th>'
            . '<th class="right">ભરેલા જાર</th><th class="right">જારની કિંમત</th></tr></thead><tbody>';
        foreach ($types as $ty) {
            $tid = (int)$ty['id'];
            $prod = row(
                'SELECT COALESCE(SUM(litres),0) AS litres, COALESCE(SUM(jars_filled),0) AS jars
                   FROM water_production WHERE water_type_id = ? AND production_date = ?',
                [$tid, $t]
            ) ?? ['litres' => 0, 'jars' => 0];
            $soldJars = (float)val(
                "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE oi.item_type = 'jar' AND oi.water_type_id = ? AND o.status = 'delivered'
                    AND o.deleted_at IS NULL AND COALESCE(DATE(o.delivered_at), o.delivery_date) = ?",
                [$tid, $t]
            );
            $retail = (float)val(
                'SELECT COALESCE(SUM(bottle_litres * bottle_qty),0) FROM retail_sales
                  WHERE water_type_id = ? AND sale_date = ? AND deleted_at IS NULL',
                [$tid, $t]
            );
            echo '<tr><td>' . e(pa_stk_water_name((string)$ty['slug'])) . '</td>'
                . '<td class="right">' . e(pa_stk_qty($prod['litres'])) . ' લિટર</td>'
                . '<td class="right">' . e(pa_stk_qty($prod['jars'])) . '</td>'
                . '<td class="right">' . e(pa_stk_qty($soldJars)) . '</td>'
                . '<td class="right">' . e(pa_stk_qty($retail)) . '</td>'
                . '<td class="right">' . e(pa_stk_qty(stock_balance('water_litre', $tid))) . ' લિટર</td>'
                . '<td class="right">' . e(pa_stk_qty(stock_balance('jar_filled', $tid))) . '</td>'
                . '<td class="right">' . e(money($ty['jar_price'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    $preselect = (int)getp('customer_id');
    $customers = [];
    foreach (rows('SELECT id, name, mobile FROM customers WHERE deleted_at IS NULL AND active = 1 ORDER BY name') as $c) {
        $customers[] = ['id' => $c['id'], 'label' => $c['name'] . ' (' . $c['mobile']
            . ', જાર બાકી ' . pa_stk_qty(stock_balance('jar_customer', null, (int)$c['id'])) . ')'];
    }
    $people = rows('SELECT id, name FROM people WHERE deleted_at IS NULL AND active = 1 ORDER BY name');

    if (can('stock.add')) {
        echo '<details class="card mt"' . ($preselect > 0 ? '' : ' open') . '><summary>પાણી બનાવ્યું અને જાર ભર્યા</summary>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="production"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="production_date" required value="' . e($t) . '">')
            . pa_stk_field('પાણીનો પ્રકાર', '<select name="water_type_id" required>' . pa_stk_type_options() . '</select>')
            . pa_stk_field('બનાવેલું પાણી (લિટર)', '<input class="input" type="number" min="0" step="0.01" name="litres" value="0">')
            . pa_stk_field('ભરેલા જાર', '<input class="input" type="number" min="0" step="1" name="jars_filled" value="0">',
                'એક જાર ' . pa_stk_qty((float)setting('jar_litres', '20')) . ' લિટર. પાણી અને ખાલી જાર જાતે બાદ થશે.')
            . '</div>'
            . pa_stk_field('નોંધ', '<input class="input" name="note">')
            . '<button class="btn btn-primary" type="submit">નોંધો</button></form></details>';

        $orderField = '';
        if ($preselect > 0) {
            $custOrders = rows(
                "SELECT id, order_no FROM orders WHERE customer_id = ? AND status = 'delivered' AND deleted_at IS NULL
                  ORDER BY delivery_date DESC LIMIT 30",
                [$preselect]
            );
            if ($custOrders !== []) {
                $orderField = pa_stk_field('કયા ઓર્ડરના જાર (હોય તો)',
                    '<select name="order_id"><option value="">ઓર્ડર નક્કી નથી</option>'
                    . options($custOrders, 'id', 'order_no') . '</select>');
            }
        }
        echo '<details class="card mt"' . ($preselect > 0 ? ' open' : '') . '><summary>ગ્રાહક પાસેથી જાર પરત</summary>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="jar_return"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="return_date" required value="' . e($t) . '">')
            . pa_stk_field('ગ્રાહક', '<select name="customer_id" required><option value="">ગ્રાહક પસંદ કરો</option>'
                . options($customers, 'id', 'label', $preselect ?: null) . '</select>')
            . $orderField
            . pa_stk_field('સારા જાર', '<input class="input" type="number" min="0" step="1" name="qty" value="0">')
            . pa_stk_field('તૂટેલા જાર', '<input class="input" type="number" min="0" step="1" name="damaged_qty" value="0">')
            . pa_stk_field('લેનાર', '<select name="received_by"><option value="">નક્કી નથી</option>'
                . options($people, 'id', 'name') . '</select>')
            . '</div>'
            . pa_stk_field('નોંધ', '<input class="input" name="note">')
            . '<button class="btn btn-primary" type="submit">પરત નોંધો</button></form></details>';

        echo '<details class="card mt"><summary>જાર કે કેપ્સ્યુલ ખરીદી</summary>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="purchase"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="purchase_date" required value="' . e($t) . '">')
            . pa_stk_field('શું ખરીદ્યું', '<select name="item"><option value="jar">જાર</option>'
                . '<option value="capsule">કેપ્સ્યુલ</option></select>')
            . pa_stk_field('જથ્થો', '<input class="input" type="number" min="1" step="1" name="qty" required>')
            . pa_stk_field('કુલ કિંમત (₹)', '<input class="input" type="number" min="0" step="0.01" name="cost" value="0">',
                'આ કિંમત રેકોર્ડ માટે છે. ખર્ચમાં ગણવી હોય તો ખર્ચ પેજ પર અલગ નોંધો, નહીં તો બે વાર ગણાશે.')
            . '</div>' . pa_stk_supplier_fields()
            . pa_stk_field('નોંધ', '<input class="input" name="note">')
            . '<button class="btn btn-primary" type="submit">ખરીદી નોંધો</button></form></details>';

        echo '<details class="card mt"><summary>તૂટેલા જાર</summary>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="damage"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="damage_date" required value="' . e($t) . '">')
            . pa_stk_field('કયા જાર તૂટ્યા', '<select name="source"><option value="jar_empty">ખાલી જાર</option>'
                . '<option value="jar_filled">ભરેલા જાર</option></select>')
            . pa_stk_field('પાણીનો પ્રકાર (ભરેલા હોય તો)', '<select name="water_type_id">' . pa_stk_type_options() . '</select>')
            . pa_stk_field('કેટલા જાર', '<input class="input" type="number" min="1" step="1" name="qty" required>')
            . '</div>'
            . pa_stk_field('નોંધ', '<input class="input" name="note" placeholder="જેમ કે રિક્ષામાંથી પડી ગયા">')
            . '<button class="btn" type="submit">તૂટેલા નોંધો</button></form></details>';

        echo '<details class="card mt"><summary>નવો સપ્લાયર</summary>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="add_supplier"><div class="grid-3">'
            . pa_stk_field('નામ', '<input class="input" name="name" required>')
            . pa_stk_field('મોબાઇલ', '<input class="input" name="phone" inputmode="tel">')
            . pa_stk_field('સરનામું', '<input class="input" name="address">')
            . '</div><button class="btn" type="submit">સપ્લાયર ઉમેરો</button></form></details>';
    }

    if (can('settings.edit') || can('stock.edit')) {
        $itemOpts = '';
        foreach (['water_litre', 'jar_filled', 'jar_empty', 'jar_damaged', 'jar_customer', 'capsule'] as $i) {
            $itemOpts .= '<option value="' . $i . '">' . e(pa_stk_item_label($i)) . '</option>';
        }
        echo '<details class="card mt"><summary>હાથે સ્ટોક સુધારો</summary>'
            . '<p class="muted mt">ગણતરીમાં ફેર આવે ત્યારે જ વાપરો. કારણ ફરજિયાત છે અને સુધારો પ્રવૃત્તિ નોંધમાં રહેશે.</p>'
            . '<form class="form mt" method="post" action="' . e(url('stock')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="adjustment"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="adjust_date" required value="' . e($t) . '">')
            . pa_stk_field('વસ્તુ', '<select name="item">' . $itemOpts . '</select>')
            . pa_stk_field('પાણીનો પ્રકાર (જરૂર હોય તો)', '<select name="water_type_id">' . pa_stk_type_options() . '</select>')
            . pa_stk_field('ગ્રાહક (ગ્રાહક પાસેના જાર માટે)', '<select name="customer_id"><option value="">ગ્રાહક પસંદ કરો</option>'
                . options($customers, 'id', 'label') . '</select>')
            . pa_stk_field('વધારો કે ઘટાડો', '<select name="direction"><option value="add">વધારો</option>'
                . '<option value="subtract">ઘટાડો</option></select>')
            . pa_stk_field('જથ્થો', '<input class="input" type="number" min="0.01" step="0.01" name="qty" required>')
            . '</div>'
            . pa_stk_field('કારણ', '<input class="input" name="reason_text" required placeholder="જેમ કે સાંજની ગણતરીમાં ૩ જાર ઓછા નીકળ્યા">')
            . '<button class="btn" type="submit">સુધારો નોંધો</button></form></details>';
    }

    // ---- Stock ni nondho ----
    $item = getp('item');
    $from = trim(getp('from'));
    $to = trim(getp('to'));
    $reason = trim(getp('reason'));
    $where = ['1 = 1'];
    $p = [];
    if (in_array($item, ['water_litre', 'jar_filled', 'jar_empty', 'jar_damaged', 'jar_customer', 'capsule'], true)) {
        $where[] = 'm.item = ?';
        $p[] = $item;
    } else {
        $item = '';
    }
    if (pa_stk_valid_date($from)) {
        $where[] = 'm.movement_date >= ?';
        $p[] = $from;
    } else {
        $from = '';
    }
    if (pa_stk_valid_date($to)) {
        $where[] = 'm.movement_date <= ?';
        $p[] = $to;
    } else {
        $to = '';
    }
    if ($reason !== '') {
        $where[] = 'm.reason = ?';
        $p[] = $reason;
    }
    $total = (int)val('SELECT COUNT(*) FROM stock_movements m WHERE ' . implode(' AND ', $where), $p);
    $pg = paginate($total, 25);

    $itemOpts = '<option value="">બધી વસ્તુ</option>';
    foreach (['water_litre', 'jar_filled', 'jar_empty', 'jar_damaged', 'jar_customer', 'capsule'] as $i) {
        $itemOpts .= '<option value="' . $i . '"' . ($item === $i ? ' selected' : '') . '>' . e(pa_stk_item_label($i)) . '</option>';
    }
    $reasonOpts = '<option value="">બધા કારણ</option>';
    foreach (rows('SELECT DISTINCT reason FROM stock_movements ORDER BY reason') as $r) {
        $reasonOpts .= '<option value="' . e($r['reason']) . '"' . ($reason === $r['reason'] ? ' selected' : '')
            . '>' . e(pa_stk_reason_label((string)$r['reason'])) . '</option>';
    }

    echo '<div class="card mt"><h2>સ્ટોકની નોંધો</h2>'
        . '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="stock">'
        . '<select name="item">' . $itemOpts . '</select>'
        . '<select name="reason">' . $reasonOpts . '</select>'
        . '<input class="input" type="date" name="from" value="' . e($from) . '">'
        . '<input class="input" type="date" name="to" value="' . e($to) . '">'
        . '<button class="btn btn-primary" type="submit">બતાવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('stock')) . '">ફિલ્ટર કાઢો</a></form>';
    echo pa_stk_movements_html(pa_stk_movements_query($where, $p, $pg));
    echo pager_html($pg, 'stock', array_filter(
        ['item' => $item, 'reason' => $reason, 'from' => $from, 'to' => $to],
        static fn($v) => $v !== ''
    ));
    echo '</div>';

    $purchases = rows(
        'SELECT p.*, s.name AS supplier_name FROM inventory_purchases p
           LEFT JOIN suppliers s ON s.id = p.supplier_id
          ORDER BY p.purchase_date DESC, p.id DESC LIMIT 15'
    );
    echo '<div class="card mt"><h2>છેલ્લી ખરીદી</h2>';
    if ($purchases === []) {
        echo '<div class="empty">હજી કોઈ ખરીદી નોંધાઈ નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>વસ્તુ</th><th>સપ્લાયર</th>'
            . '<th class="right">જથ્થો</th><th class="right">કિંમત</th></tr></thead><tbody>';
        foreach ($purchases as $pr) {
            echo '<tr><td>' . e(in_date((string)$pr['purchase_date'])) . '</td>'
                . '<td>' . e($pr['item'] === 'jar' ? 'જાર' : 'કેપ્સ્યુલ')
                . ($pr['note'] ? '<div class="muted">' . e($pr['note']) . '</div>' : '') . '</td>'
                . '<td>' . e($pr['supplier_name'] ?? '-') . '</td>'
                . '<td class="right">' . e(pa_stk_qty($pr['qty'])) . '</td>'
                . '<td class="right">' . e(money($pr['cost'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
}

function pa_stk_capsule_usage(string $from, string $to): float
{
    return (float)val(
        "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
          WHERE oi.item_type = 'capsule' AND o.status = 'delivered' AND o.deleted_at IS NULL
            AND COALESCE(DATE(o.delivered_at), o.delivery_date) BETWEEN ? AND ?",
        [$from, $to]
    );
}

function pa_stk_capsule_bought(string $from, string $to): float
{
    return (float)val(
        "SELECT COALESCE(SUM(qty),0) FROM inventory_purchases
          WHERE item = 'capsule' AND purchase_date BETWEEN ? AND ?",
        [$from, $to]
    );
}

function page_capsules(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        try {
            pa_stk_post('capsules');
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'error');
            redirect('capsules');
        }
        return;
    }

    $t = today();
    $from = trim(getp('from'));
    $to = trim(getp('to'));
    if (!pa_stk_valid_date($from)) {
        $from = date('Y-m-01', strtotime($t));
    }
    if (!pa_stk_valid_date($to)) {
        $to = $t;
    }
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    $balance = stock_balance('capsule');
    $low = (float)setting('low_capsule_stock', '20');
    $base = new DateTimeImmutable($t);
    $monday = $base->modify('-' . (((int)$base->format('N')) - 1) . ' days')->format('Y-m-d');
    $monthStart = date('Y-m-01', strtotime($t));

    echo '<div class="page-head"><h1>કેપ્સ્યુલ સ્ટોક</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('stock')) . '">પાણી અને જાર સ્ટોક</a></div>';

    if ($balance <= $low) {
        echo '<div class="card mb"><p><span class="badge badge-warn">ઓછો સ્ટોક</span> કેપ્સ્યુલ '
            . e(pa_stk_qty($balance)) . ' છે, ચેતવણીની હદ ' . e(pa_stk_qty($low)) . ' છે.</p></div>';
    }

    echo '<div class="cards">';
    foreach ([
        ['કેપ્સ્યુલ બાકી', pa_stk_qty($balance), ''],
        ['કેપ્સ્યુલની કિંમત', money((float)setting('capsule_price', '0')), 'સેટિંગમાંથી'],
        ['એક કેપ્સ્યુલ પર જાર', pa_stk_qty((float)setting('jars_per_capsule', '1')), 'સેટિંગમાંથી'],
        ['પસંદ કરેલા ગાળામાં વપરાયા', pa_stk_qty(pa_stk_capsule_usage($from, $to)), in_date($from) . ' થી ' . in_date($to)],
        ['પસંદ કરેલા ગાળામાં ખરીદ્યા', pa_stk_qty(pa_stk_capsule_bought($from, $to)), ''],
    ] as [$lbl, $v, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($v) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div>';

    echo '<form class="filters mt" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="capsules">'
        . '<input class="input" type="date" name="from" value="' . e($from) . '">'
        . '<input class="input" type="date" name="to" value="' . e($to) . '">'
        . '<button class="btn btn-primary" type="submit">આ ગાળો બતાવો</button></form>';

    echo '<div class="card mt"><h2>વપરાશ</h2>'
        . '<div class="table-wrap"><table><thead><tr><th>ગાળો</th><th class="right">વપરાયેલા કેપ્સ્યુલ</th>'
        . '<th class="right">ખરીદેલા કેપ્સ્યુલ</th></tr></thead><tbody>';
    foreach ([
        ['આજે', $t, $t],
        ['આ અઠવાડિયું (સોમવારથી)', $monday, $t],
        ['આ મહિનો', $monthStart, $t],
        ['પસંદ કરેલો ગાળો', $from, $to],
    ] as [$lbl, $f, $u]) {
        echo '<tr><td>' . e($lbl) . '<div class="muted">' . e(in_date($f)) . ' થી ' . e(in_date($u)) . '</div></td>'
            . '<td class="right">' . e(pa_stk_qty(pa_stk_capsule_usage($f, $u))) . '</td>'
            . '<td class="right">' . e(pa_stk_qty(pa_stk_capsule_bought($f, $u))) . '</td></tr>';
    }
    echo '</tbody></table></div>'
        . '<p class="muted mt">વપરાશ ડિલિવર થયેલા ઓર્ડરના કેપ્સ્યુલ પરથી ગણાય છે, એટલે રદ થયેલો ઓર્ડર એમાં આવતો નથી.</p></div>';

    $daily = rows(
        "SELECT COALESCE(DATE(o.delivered_at), o.delivery_date) AS d, SUM(oi.qty) AS qty
           FROM order_items oi JOIN orders o ON o.id = oi.order_id
          WHERE oi.item_type = 'capsule' AND o.status = 'delivered' AND o.deleted_at IS NULL
            AND COALESCE(DATE(o.delivered_at), o.delivery_date) BETWEEN ? AND ?
          GROUP BY d ORDER BY d DESC LIMIT 60",
        [$from, $to]
    );
    echo '<div class="card mt"><h2>રોજનો વપરાશ</h2>';
    if ($daily === []) {
        echo '<div class="empty">આ ગાળામાં કોઈ કેપ્સ્યુલ વપરાયો નથી.</div>';
    } else {
        $max = max(array_map(static fn($r) => (float)$r['qty'], $daily));
        echo '<div class="chart">';
        foreach ($daily as $r) {
            $pct = $max > 0 ? (int)round((float)$r['qty'] / $max * 100) : 0;
            echo '<div class="bar-row"><span>' . e(in_date((string)$r['d'])) . '</span>'
                . '<div class="bar"><div class="bar-fill" style="width:' . $pct . '%"></div></div>'
                . '<span>' . e(pa_stk_qty($r['qty'])) . '</span></div>';
        }
        echo '</div>';
    }
    echo '</div>';

    if (can('stock.add')) {
        echo '<details class="card mt"><summary>કેપ્સ્યુલ ખરીદી</summary>'
            . '<form class="form mt" method="post" action="' . e(url('capsules')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="purchase"><div class="grid-3">'
            . pa_stk_field('તારીખ', '<input class="input" type="date" name="purchase_date" required value="' . e($t) . '">')
            . pa_stk_field('કેટલા કેપ્સ્યુલ', '<input class="input" type="number" min="1" step="1" name="qty" required>')
            . pa_stk_field('કુલ કિંમત (₹)', '<input class="input" type="number" min="0" step="0.01" name="cost" value="0">',
                'ખર્ચમાં ગણવી હોય તો ખર્ચ પેજ પર અલગ નોંધો, નહીં તો બે વાર ગણાશે.')
            . '</div>' . pa_stk_supplier_fields()
            . pa_stk_field('નોંધ', '<input class="input" name="note">')
            . '<button class="btn btn-primary" type="submit">ખરીદી નોંધો</button></form></details>';
    }

    $purchases = rows(
        "SELECT p.*, s.name AS supplier_name FROM inventory_purchases p
           LEFT JOIN suppliers s ON s.id = p.supplier_id
          WHERE p.item = 'capsule' ORDER BY p.purchase_date DESC, p.id DESC LIMIT 30"
    );
    echo '<div class="card mt"><h2>ખરીદી</h2>';
    if ($purchases === []) {
        echo '<div class="empty">હજી કેપ્સ્યુલની ખરીદી નોંધાઈ નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>સપ્લાયર</th>'
            . '<th class="right">કેપ્સ્યુલ</th><th class="right">કિંમત</th></tr></thead><tbody>';
        foreach ($purchases as $pr) {
            echo '<tr><td>' . e(in_date((string)$pr['purchase_date'])) . '</td>'
                . '<td>' . e($pr['supplier_name'] ?? '-')
                . ($pr['note'] ? '<div class="muted">' . e($pr['note']) . '</div>' : '') . '</td>'
                . '<td class="right">' . e(pa_stk_qty($pr['qty'])) . '</td>'
                . '<td class="right">' . e(money($pr['cost'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    $where = ["m.item = 'capsule'", 'm.movement_date BETWEEN ? AND ?'];
    $p = [$from, $to];
    $total = (int)val('SELECT COUNT(*) FROM stock_movements m WHERE ' . implode(' AND ', $where), $p);
    $pg = paginate($total, 25);
    echo '<div class="card mt"><h2>કેપ્સ્યુલની નોંધો</h2>';
    echo pa_stk_movements_html(pa_stk_movements_query($where, $p, $pg));
    echo pager_html($pg, 'capsules', ['from' => $from, 'to' => $to]);
    echo '</div>';
}
