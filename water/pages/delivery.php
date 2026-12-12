<?php
declare(strict_types=1);

/**
 * Delivery: divas ni yaadi, savaar/bapor/saanj na gaala.
 *
 * Nikalyo ane pahonchyo set_order_status() thi jaay chhe, etle stock
 * barabar ek j vaar baad thaay. "Na thai" ane "taarikh badli" fakt
 * delivery ni sthiti chhe, order no stock ene adto nathi.
 */

function pa_del_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_del_water_name(string $slug): string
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

function pa_del_label(string $s): string
{
    return [
        'new' => 'નવો', 'confirmed' => 'કન્ફર્મ', 'ready' => 'તૈયાર',
        'out' => 'ડિલિવરી માટે નીકળ્યો', 'delivered' => 'ડિલિવર થઈ ગયો',
        'cancelled' => 'રદ', 'pending' => 'બાકી', 'assigned' => 'સોંપાયેલ',
        'failed' => 'ન થઈ શકી', 'rescheduled' => 'તારીખ બદલી',
    ][$s] ?? $s;
}

function pa_del_badge(string $s): string
{
    $cls = ['delivered' => 'badge-ok', 'cancelled' => 'badge-bad', 'failed' => 'badge-bad',
        'out' => 'badge-warn', 'ready' => 'badge-warn', 'rescheduled' => 'badge-warn'][$s] ?? 'badge-info';
    return '<span class="badge ' . $cls . '">' . e(pa_del_label($s)) . '</span>';
}

function pa_del_slot_label(string $s): string
{
    return ['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'][$s] ?? 'સમય નક્કી નથી';
}

function pa_del_items(int $orderId): array
{
    return rows(
        'SELECT oi.*, wt.slug AS water_slug FROM order_items oi
           LEFT JOIN water_types wt ON wt.id = oi.water_type_id
          WHERE oi.order_id = ? ORDER BY oi.item_type, wt.sort, oi.id',
        [$orderId]
    );
}

function pa_del_items_summary(array $items): string
{
    $parts = [];
    foreach ($items as $it) {
        $parts[] = $it['item_type'] === 'capsule'
            ? num($it['qty']) . ' કેપ્સ્યુલ'
            : num($it['qty']) . ' જાર (' . pa_del_water_name((string)($it['water_slug'] ?? '')) . ')';
    }
    return $parts === [] ? '-' : implode(', ', $parts);
}

function pa_del_duration(?string $out, ?string $done): ?string
{
    if ($out === null || $out === '' || $done === null || $done === '') {
        return null;
    }
    $a = strtotime($out);
    $b = strtotime($done);
    if ($a === false || $b === false || $b < $a) {
        return null;
    }
    $mins = (int)round(($b - $a) / 60);
    if ($mins < 60) {
        return num($mins) . ' મિનિટ';
    }
    return num(intdiv($mins, 60)) . ' કલાક ' . num($mins % 60) . ' મિનિટ';
}

function pa_del_stamp(?string $s): string
{
    return $s === null || $s === '' ? '-' : in_date(substr($s, 0, 10)) . ' ' . substr($s, 11, 5);
}

function page_delivery(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        require_can('delivery.edit');
        $action = post('action');
        $id = (int)post('id');
        $returnDate = trim(post('return_date'));
        if (!pa_del_valid_date($returnDate)) {
            $returnDate = today();
        }
        $o = $id > 0 ? row(
            'SELECT o.*, c.name AS customer_name FROM orders o
               JOIN customers c ON c.id = o.customer_id
              WHERE o.id = ? AND o.deleted_at IS NULL',
            [$id]
        ) : null;
        if ($o === null) {
            flash('આ ઓર્ડર મળ્યો નથી.', 'error');
            redirect('delivery', ['date' => $returnDate]);
        }
        if ($o['status'] === 'cancelled') {
            flash('રદ થયેલા ઓર્ડરની ડિલિવરી થતી નથી.', 'error');
            redirect('delivery', ['date' => $returnDate]);
        }
        $uid = current_user()['id'] ?? null;

        if ($action === 'assign') {
            $driverId = (int)post('driver_id');
            $vehicleId = (int)post('vehicle_id');
            if ($driverId > 0 && row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$driverId]) === null) {
                $driverId = 0;
            }
            if ($vehicleId > 0 && row('SELECT id FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$vehicleId]) === null) {
                $vehicleId = 0;
            }
            $data = [
                'driver_id' => $driverId > 0 ? $driverId : null,
                'vehicle_id' => $vehicleId > 0 ? $vehicleId : null,
                'updated_by' => $uid,
            ];
            if (!in_array($o['status'], ['delivered', 'out'], true)) {
                $data['delivery_status'] = ($driverId > 0 || $vehicleId > 0) ? 'assigned' : 'pending';
            }
            update_row('orders', $id, $data);
            audit('delivery', 'assign', (string)$id, $o, $data);
            flash($driverId > 0 || $vehicleId > 0
                ? $o['customer_name'] . ' ની ડિલિવરી સોંપાઈ ગઈ.'
                : $o['customer_name'] . ' ની ડિલિવરી પરથી ડ્રાઇવર અને વાહન કાઢ્યા.');
            redirect('delivery', ['date' => $returnDate]);
        }

        if ($action === 'out' || $action === 'delivered') {
            if ($o['status'] === 'delivered') {
                flash('આ ઓર્ડર પહેલેથી ડિલિવર થઈ ગયો છે.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            try {
                set_order_status($id, $action);
            } catch (RuntimeException $ex) {
                flash($ex->getMessage(), 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            // Delivery ni sthiti order saathe male chhe ke nahi e nakki karo.
            update_row('orders', $id, ['delivery_status' => $action, 'updated_by' => $uid]);
            flash($action === 'out'
                ? $o['customer_name'] . ' ની ડિલિવરી નીકળી ગઈ.'
                : $o['customer_name'] . ' ને ડિલિવરી થઈ ગઈ. સ્ટોક બાદ થયો અને જાર ગ્રાહકના નામે ચડ્યા.');
            redirect('delivery', ['date' => $returnDate]);
        }

        if ($action === 'failed') {
            if ($o['status'] === 'delivered') {
                flash('ડિલિવર થઈ ગયેલા ઓર્ડરને ન થઈ એમ નોંધી શકાય નહીં. ભૂલ હોય તો ઓર્ડર પેજ પરથી, જૂની નોંધની મંજૂરી સાથે, રદ કરો.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            $reason = trim(post('fail_reason'));
            if ($reason === '') {
                flash('ડિલિવરી કેમ ન થઈ તે લખો.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            $data = [
                'status' => 'ready',
                'delivery_status' => 'failed',
                'fail_reason' => $reason,
                'updated_by' => $uid,
            ];
            update_row('orders', $id, $data);
            audit('delivery', 'failed', (string)$id, $o, $data);
            flash($o['customer_name'] . ' ની ડિલિવરી ન થઈ એમ નોંધ્યું. ઓર્ડર તૈયાર છે, ફરી મોકલી શકાશે. સ્ટોક બદલાયો નથી.');
            redirect('delivery', ['date' => $returnDate]);
        }

        if ($action === 'reschedule') {
            if ($o['status'] === 'delivered') {
                flash('ડિલિવર થઈ ગયેલા ઓર્ડરની તારીખ બદલાતી નથી.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            $newDate = trim(post('new_date'));
            if (!pa_del_valid_date($newDate)) {
                flash('નવી તારીખ સાચી નાખો.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            if ($newDate < today() && !can('entries.old_edit')) {
                flash('જૂની તારીખ નાખવાની મંજૂરી તમારી પાસે નથી.', 'error');
                redirect('delivery', ['date' => $returnDate]);
            }
            if (!empty($o['recurring_id']) && $newDate !== (string)$o['delivery_date']) {
                $clash = row(
                    'SELECT order_no FROM orders WHERE recurring_id = ? AND delivery_date = ? AND id <> ?',
                    [$o['recurring_id'], $newDate, $id]
                );
                if ($clash !== null) {
                    flash('આ નિયમિત ઓર્ડરનો ' . in_date($newDate) . ' નો ઓર્ડર ' . $clash['order_no']
                        . ' પહેલેથી છે, એટલે તારીખ બદલી શકાય નહીં.', 'error');
                    redirect('delivery', ['date' => $returnDate]);
                }
            }
            $slot = post('slot');
            $data = [
                'delivery_date' => $newDate,
                'slot' => in_array($slot, ['morning', 'afternoon', 'evening'], true) ? $slot : $o['slot'],
                'status' => 'confirmed',
                'delivery_status' => 'rescheduled',
                'updated_by' => $uid,
            ];
            update_row('orders', $id, $data);
            audit('delivery', 'reschedule', (string)$id, $o, $data);
            flash($o['customer_name'] . ' ની ડિલિવરી ' . in_date($newDate) . ' પર મૂકી.');
            redirect('delivery', ['date' => $returnDate]);
        }

        flash('આ કામ ઓળખાયું નથી.', 'error');
        redirect('delivery', ['date' => $returnDate]);
    }

    $date = trim(getp('date'));
    if (!pa_del_valid_date($date)) {
        $date = today();
    }
    $day = new DateTimeImmutable($date);
    $orders = rows(
        "SELECT o.*, c.name AS customer_name, c.mobile, c.mobile2, c.area, c.address, c.map_url,
                p.name AS driver_name, v.number AS vehicle_number, b.id AS bill_id, b.total AS bill_total
           FROM orders o
           JOIN customers c ON c.id = o.customer_id
           LEFT JOIN people p ON p.id = o.driver_id
           LEFT JOIN vehicles v ON v.id = o.vehicle_id
           LEFT JOIN bills b ON b.order_id = o.id AND b.deleted_at IS NULL
          WHERE o.delivery_date = ? AND o.deleted_at IS NULL AND o.status <> 'cancelled'
          ORDER BY FIELD(o.slot,'morning','afternoon','evening'), o.delivery_time IS NULL, o.delivery_time, o.id",
        [$date]
    );
    $cancelled = (int)val(
        "SELECT COUNT(*) FROM orders WHERE delivery_date = ? AND deleted_at IS NULL AND status = 'cancelled'",
        [$date]
    );

    $groups = ['morning' => [], 'afternoon' => [], 'evening' => [], 'other' => []];
    $itemsByOrder = [];
    foreach ($orders as $o) {
        $itemsByOrder[(int)$o['id']] = pa_del_items((int)$o['id']);
        $groups[isset($groups[(string)$o['slot']]) ? (string)$o['slot'] : 'other'][] = $o;
    }
    $pending = 0;
    $delivered = 0;
    $failed = 0;
    $jarsTotal = 0.0;
    $capsTotal = 0.0;
    foreach ($orders as $o) {
        $o['status'] === 'delivered' ? $delivered++ : $pending++;
        if ($o['delivery_status'] === 'failed') {
            $failed++;
        }
        foreach ($itemsByOrder[(int)$o['id']] as $it) {
            $it['item_type'] === 'capsule' ? $capsTotal += (float)$it['qty'] : $jarsTotal += (float)$it['qty'];
        }
    }

    echo '<div class="page-head"><h1>ડિલિવરી</h1><div class="flex gap">'
        . '<a class="btn btn-ghost" href="' . e(url('delivery', ['date' => $day->modify('-1 day')->format('Y-m-d')])) . '">આગલો દિવસ</a>'
        . '<a class="btn btn-ghost" href="' . e(url('delivery', ['date' => today()])) . '">આજે</a>'
        . '<a class="btn btn-ghost" href="' . e(url('delivery', ['date' => $day->modify('+1 day')->format('Y-m-d')])) . '">પછીનો દિવસ</a>'
        . '</div></div>'
        . '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="delivery">'
        . '<input class="input" type="date" name="date" value="' . e($date) . '">'
        . '<button class="btn btn-primary" type="submit">આ દિવસ બતાવો</button>'
        . '<span class="muted">' . e(in_date($date)) . ($date === today() ? ' (આજે)' : '') . '</span></form>';

    echo '<div class="cards mt">';
    foreach ([
        ['કુલ ડિલિવરી', num(count($orders)), $cancelled > 0 ? num($cancelled) . ' રદ થયેલા અહીં નથી' : ''],
        ['બાકી', num($pending), ''],
        ['થઈ ગઈ', num($delivered), ''],
        ['ન થઈ શકી', num($failed), ''],
        ['જાર', num($jarsTotal), 'આખા દિવસના'],
        ['કેપ્સ્યુલ', num($capsTotal), 'આખા દિવસના'],
    ] as [$lbl, $v, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($v) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div>';

    if ($orders === []) {
        echo '<div class="empty mt">આ દિવસે કોઈ ડિલિવરી નથી. '
            . '<a href="' . e(url('orders', ['new' => 1])) . '">નવો ઓર્ડર</a> કે '
            . '<a href="' . e(url('recurring')) . '">નિયમિત ઓર્ડર બનાવો</a>.</div>';
        return;
    }

    $drivers = rows(
        "SELECT id, name FROM people WHERE deleted_at IS NULL AND active = 1
          AND kind IN ('driver','staff','partner') ORDER BY FIELD(kind,'driver','staff','partner'), name"
    );
    $vehicles = rows('SELECT id, number FROM vehicles WHERE deleted_at IS NULL AND active = 1 ORDER BY number');

    foreach ($groups as $slot => $slotOrders) {
        if ($slot === 'other' && $slotOrders === []) {
            continue;
        }
        $slotJars = [];
        $slotCaps = 0.0;
        $slotPending = 0;
        foreach ($slotOrders as $o) {
            if ($o['status'] !== 'delivered') {
                $slotPending++;
            }
            foreach ($itemsByOrder[(int)$o['id']] as $it) {
                if ($it['item_type'] === 'capsule') {
                    $slotCaps += (float)$it['qty'];
                } else {
                    $nm = pa_del_water_name((string)($it['water_slug'] ?? ''));
                    $slotJars[$nm] = ($slotJars[$nm] ?? 0) + (float)$it['qty'];
                }
            }
        }
        $summary = [];
        foreach ($slotJars as $nm => $qty) {
            $summary[] = $nm . ' ' . num($qty) . ' જાર';
        }
        if ($slotCaps > 0) {
            $summary[] = num($slotCaps) . ' કેપ્સ્યુલ';
        }

        echo '<div class="card mt"><h2>' . e(pa_del_slot_label($slot))
            . ' <span class="badge badge-info">' . e(num(count($slotOrders))) . ' ડિલિવરી, '
            . e(num($slotPending)) . ' બાકી</span></h2>'
            . ($summary !== [] ? '<p class="muted">રિક્ષામાં ભરવાનું: ' . e(implode(', ', $summary)) . '</p>' : '');

        if ($slotOrders === []) {
            echo '<div class="empty">આ ગાળામાં કોઈ ડિલિવરી નથી.</div></div>';
            continue;
        }

        foreach ($slotOrders as $o) {
            $id = (int)$o['id'];
            $due = $o['bill_id'] !== null ? (float)bill_totals((int)$o['bill_id'])['due'] : null;
            $duration = pa_del_duration($o['out_at'] ?? null, $o['delivered_at'] ?? null);
            $hidden = csrf_field()
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<input type="hidden" name="return_date" value="' . e($date) . '">';

            echo '<div class="card mt"><div class="flex gap">'
                . '<strong><a href="' . e(url('orders', ['id' => $id])) . '">' . e($o['customer_name']) . '</a></strong>'
                . pa_del_badge((string)$o['status'])
                . ($o['delivery_status'] !== $o['status'] ? pa_del_badge((string)$o['delivery_status']) : '')
                . '<span class="muted">' . e($o['order_no'])
                . ($o['delivery_time'] ? ' · ' . e(substr((string)$o['delivery_time'], 0, 5)) : '') . '</span></div>'
                . '<div class="grid-3 mt">'
                . '<div><div class="stat-label">સામાન</div><div>' . e(pa_del_items_summary($itemsByOrder[$id])) . '</div>'
                . ($o['bill_total'] !== null ? '<div class="muted">બિલ ' . e(money($o['bill_total']))
                    . ($due !== null && $due > 0.009 ? ', લેવાના ' . e(money($due)) : ', બાકી નથી') . '</div>' : '')
                . '<div class="muted">ગ્રાહક પાસે જાર: ' . e(num(stock_balance('jar_customer', null, (int)$o['customer_id']))) . '</div></div>'
                . '<div><div class="stat-label">સંપર્ક</div>'
                . '<div><a href="tel:' . e($o['mobile']) . '">' . e($o['mobile']) . '</a>'
                . ($o['mobile2'] ? ' · <a href="tel:' . e($o['mobile2']) . '">' . e($o['mobile2']) . '</a>' : '') . '</div>'
                . '<div class="muted">' . e(trim((string)($o['area'] ?? '') . ' ' . (string)($o['address'] ?? '')) ?: 'સરનામું નથી') . '</div>'
                . (!empty($o['map_url']) && preg_match('#^https?://#i', (string)$o['map_url'])
                    ? '<a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="' . e($o['map_url']) . '">ગૂગલ મેપ</a>' : '')
                . '</div>'
                . '<div><div class="stat-label">ડ્રાઇવર અને વાહન</div><div>'
                . e($o['driver_name'] ?? 'નક્કી નથી') . ($o['vehicle_number'] ? ' · ' . e($o['vehicle_number']) : '') . '</div>'
                . (!empty($o['out_at']) ? '<div class="muted">નીકળ્યો: ' . e(pa_del_stamp((string)$o['out_at'])) . '</div>' : '')
                . (!empty($o['delivered_at']) ? '<div class="muted">પહોંચ્યો: ' . e(pa_del_stamp((string)$o['delivered_at'])) . '</div>' : '')
                . ($duration !== null ? '<div class="muted">લાગેલો સમય: ' . e($duration) . '</div>' : '')
                . '</div></div>';

            if (!empty($o['fail_reason']) && $o['delivery_status'] === 'failed') {
                echo '<p class="mt"><span class="badge badge-bad">ન થઈ</span> ' . e($o['fail_reason']) . '</p>';
            }
            if (!empty($o['note'])) {
                echo '<p class="muted mt">' . e($o['note']) . '</p>';
            }

            if (can('delivery.edit')) {
                echo '<form class="flex gap mt" method="post" action="' . e(url('delivery')) . '">' . $hidden
                    . '<input type="hidden" name="action" value="assign">'
                    . '<select name="driver_id"><option value="">ડ્રાઇવર નક્કી નથી</option>'
                    . options($drivers, 'id', 'name', $o['driver_id'] ?? null) . '</select>'
                    . '<select name="vehicle_id"><option value="">વાહન નક્કી નથી</option>'
                    . options($vehicles, 'id', 'number', $o['vehicle_id'] ?? null) . '</select>'
                    . '<button class="btn btn-sm" type="submit">સોંપો</button></form>';

                if ($o['status'] !== 'delivered') {
                    echo '<div class="flex gap mt">';
                    if ($o['status'] !== 'out') {
                        echo '<form method="post" action="' . e(url('delivery')) . '">' . $hidden
                            . '<input type="hidden" name="action" value="out">'
                            . '<button class="btn btn-sm" type="submit">ડિલિવરી માટે નીકળ્યો</button></form>';
                    }
                    echo '<form method="post" action="' . e(url('delivery')) . '">' . $hidden
                        . '<input type="hidden" name="action" value="delivered">'
                        . '<button class="btn btn-sm btn-primary" type="submit">ડિલિવરી થઈ ગઈ</button></form>';
                    if (can('stock.add')) {
                        echo '<a class="btn btn-sm btn-ghost" href="'
                            . e(url('stock', ['customer_id' => $o['customer_id']])) . '">ખાલી જાર પરત</a>';
                    }
                    echo '</div>';

                    $slotOpts = '';
                    foreach (['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'] as $k => $lbl) {
                        $slotOpts .= '<option value="' . $k . '"' . ($o['slot'] === $k ? ' selected' : '') . '>' . e($lbl) . '</option>';
                    }
                    echo '<details class="mt"><summary>ન થઈ કે તારીખ બદલો</summary>'
                        . '<form class="flex gap mt" method="post" action="' . e(url('delivery')) . '">' . $hidden
                        . '<input type="hidden" name="action" value="failed">'
                        . '<input class="input" name="fail_reason" required placeholder="કેમ ન થઈ, જેમ કે ઘર બંધ હતું">'
                        . '<button class="btn btn-sm btn-danger" type="submit">ન થઈ એમ નોંધો</button></form>'
                        . '<form class="flex gap mt" method="post" action="' . e(url('delivery')) . '">' . $hidden
                        . '<input type="hidden" name="action" value="reschedule">'
                        . '<input class="input" type="date" name="new_date" required value="'
                        . e((new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')) . '">'
                        . '<select name="slot">' . $slotOpts . '</select>'
                        . '<button class="btn btn-sm" type="submit">આ તારીખે મૂકો</button></form></details>';
                }
            }
            echo '</div>';
        }
        echo '</div>';
    }
}
