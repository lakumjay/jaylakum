<?php
declare(strict_types=1);

/**
 * Niyamit order: roj, athvadiya na nakki divaso, ke khaas gaalo.
 *
 * Order banavva nu kaam generate_recurring() kare chhe, je ek j taarikh
 * no order be vaar banavtu nathi. Ahi fakt gothvan, bandh/chaalu ane
 * ek taarikh chhodva nu kaam chhe.
 */

function pa_rec_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_rec_water_name(string $slug): string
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

function pa_rec_days(): array
{
    return [0 => 'રવિવાર', 1 => 'સોમવાર', 2 => 'મંગળવાર', 3 => 'બુધવાર',
        4 => 'ગુરુવાર', 5 => 'શુક્રવાર', 6 => 'શનિવાર'];
}

function pa_rec_slot_label(string $s): string
{
    return ['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'][$s]
        ?? ($s !== '' ? $s : 'સમય નક્કી નથી');
}

function pa_rec_field(string $label, string $input, string $hint = ''): string
{
    return '<div class="field"><label>' . e($label) . '</label>' . $input
        . ($hint !== '' ? '<div class="muted">' . e($hint) . '</div>' : '') . '</div>';
}

function pa_rec_tx(callable $fn): mixed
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

function pa_rec_frequency_text(array $r): string
{
    if ($r['frequency'] === 'daily') {
        return 'રોજ';
    }
    if ($r['frequency'] === 'custom') {
        return 'દર ' . num(max(1, (int)$r['interval_days'])) . ' દિવસે';
    }
    $days = pa_rec_days();
    $picked = [];
    foreach (explode(',', (string)$r['weekdays']) as $d) {
        if ($d !== '' && isset($days[(int)$d])) {
            $picked[] = $days[(int)$d];
        }
    }
    return $picked === [] ? 'અઠવાડિક' : implode(', ', $picked);
}

function pa_rec_items(int $id): array
{
    return rows(
        'SELECT ri.*, wt.slug AS water_slug FROM recurring_items ri
           LEFT JOIN water_types wt ON wt.id = ri.water_type_id
          WHERE ri.recurring_id = ? ORDER BY ri.item_type, wt.sort, ri.id',
        [$id]
    );
}

function pa_rec_items_summary(int $id): string
{
    $parts = [];
    foreach (pa_rec_items($id) as $it) {
        $parts[] = $it['item_type'] === 'capsule'
            ? num($it['qty']) . ' કેપ્સ્યુલ'
            : num($it['qty']) . ' જાર (' . pa_rec_water_name((string)($it['water_slug'] ?? '')) . ')';
    }
    return $parts === [] ? '-' : implode(', ', $parts);
}

function pa_rec_get(int $id): ?array
{
    return row(
        'SELECT r.*, c.name AS customer_name, c.mobile, p.name AS driver_name, v.number AS vehicle_number
           FROM recurring_orders r
           JOIN customers c ON c.id = r.customer_id
           LEFT JOIN people p ON p.id = r.driver_id
           LEFT JOIN vehicles v ON v.id = r.vehicle_id
          WHERE r.id = ? AND r.deleted_at IS NULL',
        [$id]
    );
}

/**
 * Aagli delivery no andaaj. Kharekhar order generate_recurring() banaave
 * chhe, etle aane andaaj j kahevaay chhe, vachan nahi.
 */
function pa_rec_next_date(array $r): ?string
{
    $start = max(today(), (string)$r['start_date']);
    if ($r['status'] === 'paused') {
        if (empty($r['paused_until'])) {
            return null;
        }
        $after = (new DateTimeImmutable((string)$r['paused_until']))->modify('+1 day')->format('Y-m-d');
        $start = max($start, $after);
    }
    $skips = [];
    foreach (rows('SELECT skip_date FROM recurring_skips WHERE recurring_id = ?', [(int)$r['id']]) as $s) {
        $skips[(string)$s['skip_date']] = true;
    }
    $weekdays = [];
    foreach (explode(',', (string)$r['weekdays']) as $d) {
        if ($d !== '') {
            $weekdays[] = (int)$d;
        }
    }
    $sundayClosed = setting('sunday_closed', '0') === '1';
    $begin = new DateTimeImmutable((string)$r['start_date']);
    $cursor = new DateTimeImmutable($start);

    for ($i = 0; $i < 366; $i++) {
        $d = $cursor->modify('+' . $i . ' days');
        $ymd = $d->format('Y-m-d');
        if (!empty($r['end_date']) && $ymd > (string)$r['end_date']) {
            return null;
        }
        if (isset($skips[$ymd])) {
            continue;
        }
        $weekday = (int)$d->format('w');
        if ($sundayClosed && $weekday === 0) {
            continue;
        }
        $match = match ((string)$r['frequency']) {
            'daily' => true,
            'weekly' => in_array($weekday, $weekdays, true),
            'custom' => ((int)$begin->diff($d)->format('%a')) % max(1, (int)$r['interval_days']) === 0,
            default => false,
        };
        if ($match) {
            return $ymd;
        }
    }
    return null;
}

function pa_rec_optional_id(string $table, string $key): ?int
{
    $id = (int)post($key);
    if ($id <= 0) {
        return null;
    }
    return row('SELECT id FROM ' . $table . ' WHERE id = ? AND deleted_at IS NULL', [$id]) !== null ? $id : null;
}

function page_recurring(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $uid = current_user()['id'] ?? null;

        if ($action === 'generate') {
            require_can('recurring.add');
            $upto = trim(post('upto')) ?: today();
            if (!pa_rec_valid_date($upto)) {
                flash('તારીખ સાચી નથી.', 'error');
                redirect('recurring');
            }
            $limit = (new DateTimeImmutable(today()))->modify('+31 days')->format('Y-m-d');
            if ($upto > $limit) {
                flash('એક મહિનાથી આગળના ઓર્ડર અત્યારથી બનાવતા નથી, નહીં તો યાદી ભરાઈ જાય.', 'error');
                redirect('recurring');
            }
            try {
                $count = generate_recurring($upto);
            } catch (RuntimeException $ex) {
                flash($ex->getMessage(), 'error');
                redirect('recurring');
            }
            flash($count > 0
                ? num($count) . ' નિયમિત ઓર્ડર બની ગયા, ' . in_date($upto) . ' સુધીના.'
                : 'નવો ઓર્ડર બન્યો નથી. ' . in_date($upto) . ' સુધીના ઓર્ડર પહેલેથી છે, કે કોઈ નિયમિત ઓર્ડર ચાલુ નથી.');
            redirect('recurring');
        }

        if ($action === 'save') {
            $id = (int)post('id');
            require_can($id > 0 ? 'recurring.edit' : 'recurring.add');
            $old = $id > 0 ? pa_rec_get($id) : null;
            if ($id > 0 && $old === null) {
                flash('આ નિયમિત ઓર્ડર મળ્યો નથી.', 'error');
                redirect('recurring');
            }
            $back = $id > 0 ? ['edit' => $id] : ['new' => 1];
            $fail = static function (string $msg) use ($back): void {
                flash($msg, 'error');
                redirect('recurring', $back);
            };

            $customerId = (int)post('customer_id');
            if (row('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) === null) {
                $fail('ગ્રાહક પસંદ કરો.');
            }
            $frequency = post('frequency');
            if (!in_array($frequency, ['daily', 'weekly', 'custom'], true)) {
                $fail('કેટલા દિવસે ડિલિવરી કરવાની છે તે પસંદ કરો.');
            }
            $weekdays = [];
            foreach (is_array($_POST['weekdays'] ?? null) ? $_POST['weekdays'] : [] as $d) {
                $d = (int)$d;
                if ($d >= 0 && $d <= 6) {
                    $weekdays[$d] = $d;
                }
            }
            $weekdays = array_values($weekdays);
            sort($weekdays);
            if ($frequency === 'weekly' && $weekdays === []) {
                $fail('અઠવાડિક ઓર્ડર માટે ઓછામાં ઓછો એક દિવસ પસંદ કરો.');
            }
            $interval = (int)post('interval_days');
            if ($frequency === 'custom' && ($interval < 1 || $interval > 365)) {
                $fail('દર કેટલા દિવસે ડિલિવરી કરવાની છે તે નાખો.');
            }
            $start = trim(post('start_date')) ?: today();
            $end = trim(post('end_date'));
            if (!pa_rec_valid_date($start) || ($end !== '' && !pa_rec_valid_date($end))) {
                $fail('શરૂઆત કે અંતની તારીખ સાચી નથી.');
            }
            if ($end !== '' && $end < $start) {
                $fail('અંતની તારીખ શરૂઆત પહેલાની ન હોઈ શકે.');
            }
            $time = trim(post('delivery_time'));
            if ($time !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
                $fail('ડિલિવરીનો સમય સાચો નથી.');
            }
            $slot = post('slot');
            if (!in_array($slot, ['morning', 'afternoon', 'evening'], true)) {
                $slot = 'morning';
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
                $fail('દરેક ડિલિવરીમાં ઓછામાં ઓછા એક જાર કે કેપ્સ્યુલ નાખો.');
            }
            $discount = max(0.0, (float)post('discount_amount'));
            if ($discount > 0 && !can('discount.give')) {
                $fail('ડિસ્કાઉન્ટ આપવાની મંજૂરી તમારી પાસે નથી.');
            }
            if ($discount > $subtotal + 0.001) {
                $fail('ડિસ્કાઉન્ટ એક ડિલિવરીના બિલ કરતા વધારે ન હોઈ શકે. બિલ ' . money($subtotal) . ' છે.');
            }

            $data = [
                'customer_id' => $customerId,
                'frequency' => $frequency,
                'weekdays' => $frequency === 'weekly' ? implode(',', $weekdays) : '',
                'interval_days' => $frequency === 'custom' ? $interval : 1,
                'start_date' => $start,
                'end_date' => $end !== '' ? $end : null,
                'delivery_time' => $time !== '' ? $time : null,
                'slot' => $slot,
                'discount_amount' => $discount,
                'driver_id' => pa_rec_optional_id('people', 'driver_id'),
                'vehicle_id' => pa_rec_optional_id('vehicles', 'vehicle_id'),
                'note' => trim(post('note')) ?: null,
                'updated_by' => $uid,
            ];
            $savedId = pa_rec_tx(static function () use ($id, $data, $items, $uid, $old): int {
                if ($id > 0) {
                    update_row('recurring_orders', $id, $data);
                    q('DELETE FROM recurring_items WHERE recurring_id = ?', [$id]);
                    $rid = $id;
                } else {
                    $rid = insert('recurring_orders', $data + [
                        'status' => 'active', 'paused_until' => null, 'created_by' => $uid,
                    ]);
                }
                foreach ($items as $it) {
                    insert('recurring_items', $it + ['recurring_id' => $rid]);
                }
                audit('recurring', $id > 0 ? 'update' : 'create', (string)$rid, $old,
                    $data + ['items' => $items]);
                return $rid;
            });
            flash($id > 0
                ? 'નિયમિત ઓર્ડર સુધરી ગયો. પહેલેથી બનેલા ઓર્ડર એમ જ રહેશે.'
                : 'નિયમિત ઓર્ડર બની ગયો. ઓર્ડર બનાવવા "અત્યારે ઓર્ડર બનાવો" વાપરો.');
            redirect('recurring', ['edit' => $savedId]);
        }

        if ($action === 'pause' || $action === 'resume') {
            require_can('recurring.edit');
            $id = (int)post('id');
            $r = pa_rec_get($id);
            if ($r === null) {
                flash('આ નિયમિત ઓર્ડર મળ્યો નથી.', 'error');
                redirect('recurring');
            }
            if ($action === 'pause') {
                $until = trim(post('paused_until'));
                if ($until !== '' && (!pa_rec_valid_date($until) || $until < today())) {
                    flash('ક્યાં સુધી બંધ રાખવું છે તે તારીખ આજની કે પછીની હોવી જોઈએ.', 'error');
                    redirect('recurring');
                }
                // Catch history up to yesterday first: paused_until then
                // acts as a barrier and must not swallow real past orders.
                try { generate_recurring(date('Y-m-d', strtotime('-1 day'))); } catch (Throwable) {
                }
                $data = ['status' => 'paused', 'paused_until' => $until !== '' ? $until : null, 'updated_by' => $uid];
                update_row('recurring_orders', $id, $data);
                audit('recurring', 'pause', (string)$id, $r, $data);
                flash($r['customer_name'] . ' નો નિયમિત ઓર્ડર બંધ કર્યો'
                    . ($until !== '' ? ', ' . in_date($until) . ' સુધી.' : '.')
                    . ' પહેલેથી બનેલા ઓર્ડર રદ થયા નથી.');
            } else {
                // Resume from today: yesterday as the barrier keeps the
                // paused days from backfilling.
                $data = ['status' => 'active',
                    'paused_until' => date('Y-m-d', strtotime('-1 day')), 'updated_by' => $uid];
                update_row('recurring_orders', $id, $data);
                audit('recurring', 'resume', (string)$id, $r, $data);
                flash($r['customer_name'] . ' નો નિયમિત ઓર્ડર ફરી ચાલુ થયો.');
            }
            redirect('recurring');
        }

        if ($action === 'skip') {
            require_can('recurring.edit');
            $id = (int)post('id');
            $date = trim(post('skip_date'));
            $r = pa_rec_get($id);
            if ($r === null || !pa_rec_valid_date($date)) {
                flash('નિયમિત ઓર્ડર અને છોડવાની તારીખ બંને સાચા નાખો.', 'error');
                redirect('recurring');
            }
            $existing = row('SELECT id, order_no, status FROM orders WHERE recurring_id = ? AND delivery_date = ?', [$id, $date]);
            if (row('SELECT id FROM recurring_skips WHERE recurring_id = ? AND skip_date = ?', [$id, $date]) === null) {
                insert('recurring_skips', ['recurring_id' => $id, 'skip_date' => $date]);
                audit('recurring', 'skip', (string)$id, null, ['skip_date' => $date]);
            }
            flash(in_date($date) . ' ની ડિલિવરી છોડી દીધી.'
                . ($existing !== null
                    ? ' ધ્યાન આપો: એ તારીખનો ઓર્ડર ' . $existing['order_no']
                      . ' પહેલેથી બનેલો છે, તે જાતે રદ થયો નથી. જરૂર હોય તો ઓર્ડર પેજ પરથી રદ કરો.'
                    : ''));
            redirect('recurring', ['edit' => $id]);
        }

        if ($action === 'unskip') {
            require_can('recurring.edit');
            $id = (int)post('id');
            $skipId = (int)post('skip_id');
            $skip = row('SELECT * FROM recurring_skips WHERE id = ? AND recurring_id = ?', [$skipId, $id]);
            if ($skip !== null) {
                q('DELETE FROM recurring_skips WHERE id = ?', [$skipId]);
                audit('recurring', 'unskip', (string)$id, $skip, null);
                flash(in_date((string)$skip['skip_date']) . ' ની ડિલિવરી ફરી ચાલુ કરી.');
            }
            redirect('recurring', ['edit' => $id]);
        }

        if ($action === 'delete') {
            require_can('recurring.delete');
            $id = (int)post('id');
            $r = pa_rec_get($id);
            if ($r === null) {
                flash('આ નિયમિત ઓર્ડર મળ્યો નથી.', 'error');
                redirect('recurring');
            }
            soft_delete('recurring_orders', $id);
            audit('recurring', 'delete', (string)$id, $r, null);
            flash('નિયમિત ઓર્ડર કાઢી નાખ્યો. પહેલેથી બનેલા ઓર્ડર અને બિલ એમ જ રહેશે.');
            redirect('recurring');
        }

        flash('આ કામ ઓળખાયું નથી.', 'error');
        redirect('recurring');
    }

    if (getp('new') !== '' || getp('edit') !== '') {
        pa_rec_form((int)getp('edit'));
        return;
    }
    pa_rec_list();
}

function pa_rec_list(): void
{
    $q = trim(getp('q'));
    $status = getp('status');
    $where = ['r.deleted_at IS NULL'];
    $p = [];
    if (in_array($status, ['active', 'paused'], true)) {
        $where[] = 'r.status = ?';
        $p[] = $status;
    } else {
        $status = '';
    }
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where[] = '(c.name LIKE ? OR c.mobile LIKE ?)';
        array_push($p, $like, $like);
    }
    $w = implode(' AND ', $where);
    $total = (int)val('SELECT COUNT(*) FROM recurring_orders r JOIN customers c ON c.id = r.customer_id WHERE ' . $w, $p);
    $pg = paginate($total, 25);
    $list = rows(
        'SELECT r.*, c.name AS customer_name, c.mobile, c.area, pe.name AS driver_name, v.number AS vehicle_number
           FROM recurring_orders r
           JOIN customers c ON c.id = r.customer_id
           LEFT JOIN people pe ON pe.id = r.driver_id
           LEFT JOIN vehicles v ON v.id = r.vehicle_id
          WHERE ' . $w . ' ORDER BY r.status, c.name LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $p
    );

    echo '<div class="page-head"><h1>નિયમિત ઓર્ડર</h1>';
    if (can('recurring.add')) {
        echo '<a class="btn btn-primary" href="' . e(url('recurring', ['new' => 1])) . '">નવો નિયમિત ઓર્ડર</a>';
    }
    echo '</div>';

    if (can('recurring.add')) {
        echo '<div class="card mb"><h2>ઓર્ડર બનાવો</h2>'
            . '<p class="muted">ચાલુ નિયમિત ઓર્ડર પરથી ખરા ઓર્ડર બનશે. એક તારીખનો ઓર્ડર બે વાર બનતો નથી, '
            . 'અને બંધ કે છોડેલી તારીખ આવતી નથી'
            . (setting('sunday_closed', '0') === '1' ? '. રવિવાર બંધ છે એવું સેટિંગમાં છે' : '') . '.</p>'
            . '<form class="flex gap" method="post" action="' . e(url('recurring')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="generate">'
            . '<input class="input" type="date" name="upto" value="' . e(today()) . '">'
            . '<button class="btn btn-primary" type="submit">આ તારીખ સુધીના ઓર્ડર બનાવો</button>'
            . '</form></div>';
    }

    echo '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="recurring">'
        . '<input class="input" type="search" name="q" value="' . e($q) . '" placeholder="ગ્રાહકનું નામ કે મોબાઇલ">'
        . '<select name="status"><option value="">બધા</option>'
        . '<option value="active"' . ($status === 'active' ? ' selected' : '') . '>ચાલુ</option>'
        . '<option value="paused"' . ($status === 'paused' ? ' selected' : '') . '>બંધ</option></select>'
        . '<button class="btn btn-primary" type="submit">શોધો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('recurring')) . '">ફિલ્ટર કાઢો</a></form>';

    if ($list === []) {
        echo '<div class="empty mt">હજી કોઈ નિયમિત ઓર્ડર નથી, કે આ શોધમાં કંઈ મળ્યું નથી.</div>';
        return;
    }

    foreach ($list as $r) {
        $id = (int)$r['id'];
        $next = pa_rec_next_date($r);
        echo '<div class="card mt"><div class="flex gap"><h2>' . e($r['customer_name']) . '</h2>'
            . ($r['status'] === 'paused'
                ? '<span class="badge badge-warn">બંધ' . ($r['paused_until'] ? ', ' . e(in_date((string)$r['paused_until'])) . ' સુધી' : '') . '</span>'
                : '<span class="badge badge-ok">ચાલુ</span>')
            . '</div>'
            . '<div class="grid-3">'
            . '<div><div class="stat-label">ક્યારે</div><div>' . e(pa_rec_frequency_text($r)) . '</div>'
            . '<div class="muted">' . e(pa_rec_slot_label((string)$r['slot']))
            . ($r['delivery_time'] ? ', ' . e(substr((string)$r['delivery_time'], 0, 5)) : '') . '</div></div>'
            . '<div><div class="stat-label">દરેક ડિલિવરીમાં</div><div>' . e(pa_rec_items_summary($id)) . '</div>'
            . ((float)$r['discount_amount'] > 0 ? '<div class="muted">ડિસ્કાઉન્ટ ' . e(money($r['discount_amount'])) . '</div>' : '') . '</div>'
            . '<div><div class="stat-label">આગલી ડિલિવરીનો અંદાજ</div><div>'
            . ($next !== null ? e(in_date($next)) : 'નક્કી નથી') . '</div>'
            . '<div class="muted">' . e(in_date((string)$r['start_date'])) . ' થી'
            . ($r['end_date'] ? ' ' . e(in_date((string)$r['end_date'])) . ' સુધી' : '') . '</div></div>'
            . '</div>'
            . '<p class="muted mt">' . e($r['mobile']) . ($r['area'] ? ' · ' . e($r['area']) : '')
            . ($r['driver_name'] ? ' · ' . e($r['driver_name']) : '')
            . ($r['vehicle_number'] ? ' · ' . e($r['vehicle_number']) : '')
            . ($r['note'] ? ' · ' . e($r['note']) : '') . '</p>';

        echo '<div class="flex gap mt">';
        if (can('recurring.edit')) {
            echo '<a class="btn btn-sm" href="' . e(url('recurring', ['edit' => $id])) . '">સુધારો અને તારીખ છોડો</a>';
            if ($r['status'] === 'paused') {
                echo '<form method="post" action="' . e(url('recurring')) . '">' . csrf_field()
                    . '<input type="hidden" name="action" value="resume">'
                    . '<input type="hidden" name="id" value="' . $id . '">'
                    . '<button class="btn btn-sm btn-primary" type="submit">ફરી ચાલુ કરો</button></form>';
            }
        }
        echo '<a class="btn btn-sm btn-ghost" href="' . e(url('orders', ['customer_id' => $r['customer_id']])) . '">આ ગ્રાહકના ઓર્ડર</a>';
        echo '</div>';

        if (can('recurring.edit') && $r['status'] !== 'paused') {
            echo '<details class="mt"><summary>થોડા દિવસ બંધ રાખો</summary>'
                . '<form class="flex gap mt" method="post" action="' . e(url('recurring')) . '">' . csrf_field()
                . '<input type="hidden" name="action" value="pause">'
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<input class="input" type="date" name="paused_until">'
                . '<button class="btn btn-sm" type="submit">બંધ કરો</button>'
                . '<span class="muted">તારીખ ખાલી રાખશો તો ફરી ચાલુ કરો ત્યાં સુધી બંધ રહેશે.</span>'
                . '</form></details>';
        }
        echo '</div>';
    }
    echo pager_html($pg, 'recurring', array_filter(
        ['q' => $q, 'status' => $status],
        static fn($v) => $v !== ''
    ));
}

function pa_rec_form(int $id): void
{
    require_can($id > 0 ? 'recurring.edit' : 'recurring.add');
    $r = $id > 0 ? pa_rec_get($id) : null;
    if ($id > 0 && $r === null) {
        echo '<div class="page-head"><h1>નિયમિત ઓર્ડર</h1></div>'
            . '<div class="empty">આ નિયમિત ઓર્ડર મળ્યો નથી. <a href="' . e(url('recurring')) . '">યાદી</a></div>';
        return;
    }
    $customers = rows('SELECT id, name, mobile FROM customers WHERE deleted_at IS NULL AND active = 1 ORDER BY name');
    if ($r !== null && !in_array((int)$r['customer_id'], array_map(static fn($c) => (int)$c['id'], $customers), true)) {
        $customers[] = ['id' => $r['customer_id'], 'name' => $r['customer_name'], 'mobile' => $r['mobile']];
    }
    $types = rows('SELECT * FROM water_types WHERE active = 1 ORDER BY sort, id');
    $existing = [];
    $capsule = null;
    if ($r !== null) {
        foreach (pa_rec_items($id) as $it) {
            if ($it['item_type'] === 'capsule') {
                $capsule = $it;
            } else {
                $existing[(int)$it['water_type_id']] = $it;
            }
        }
    }
    $pickedDays = $r !== null && (string)$r['weekdays'] !== ''
        ? array_map('intval', explode(',', (string)$r['weekdays'])) : [];

    echo '<div class="page-head"><h1>' . ($id > 0 ? 'નિયમિત ઓર્ડર સુધારો' : 'નવો નિયમિત ઓર્ડર') . '</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('recurring')) . '">યાદી પર પાછા</a></div>';

    if ($customers === [] || $types === []) {
        echo '<div class="empty">' . ($customers === []
            ? 'પહેલા ગ્રાહક ઉમેરો. <a href="' . e(url('customers', ['new' => 1])) . '">નવો ગ્રાહક</a>'
            : 'પાણીનો કોઈ પ્રકાર ચાલુ નથી. સેટિંગમાં પ્રકાર અને કિંમત નાખો.') . '</div>';
        return;
    }

    $custOpts = [];
    foreach ($customers as $c) {
        $custOpts[] = ['id' => $c['id'], 'label' => $c['name'] . ' (' . $c['mobile'] . ')'];
    }
    $freq = (string)($r['frequency'] ?? 'daily');
    $freqOpts = '';
    foreach (['daily' => 'રોજ', 'weekly' => 'અઠવાડિયાના નક્કી દિવસો', 'custom' => 'દર થોડા દિવસે'] as $k => $lbl) {
        $freqOpts .= '<option value="' . $k . '"' . ($freq === $k ? ' selected' : '') . '>' . e($lbl) . '</option>';
    }
    $slotOpts = '';
    foreach (['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'] as $k => $lbl) {
        $slotOpts .= '<option value="' . $k . '"' . (($r['slot'] ?? 'morning') === $k ? ' selected' : '') . '>' . e($lbl) . '</option>';
    }
    $dayBoxes = '<div class="flex gap">';
    foreach (pa_rec_days() as $k => $lbl) {
        $dayBoxes .= '<label><input type="checkbox" name="weekdays[]" value="' . $k . '"'
            . (in_array($k, $pickedDays, true) ? ' checked' : '') . '> ' . e($lbl) . '</label>';
    }
    $dayBoxes .= '</div>';

    echo '<form class="card form" method="post" action="' . e(url('recurring')) . '">' . csrf_field()
        . '<input type="hidden" name="action" value="save">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . pa_rec_field('ગ્રાહક', '<select name="customer_id" required><option value="">ગ્રાહક પસંદ કરો</option>'
            . options($custOpts, 'id', 'label', $r['customer_id'] ?? ((int)getp('customer_id') ?: null)) . '</select>')
        . '<div class="grid-3">'
        . pa_rec_field('ક્યારે ડિલિવરી', '<select name="frequency">' . $freqOpts . '</select>')
        . pa_rec_field('દર કેટલા દિવસે', '<input class="input" type="number" min="1" max="365" name="interval_days" value="'
            . e($r !== null && $freq === 'custom' ? (string)$r['interval_days'] : '2') . '">',
            'ફક્ત "દર થોડા દિવસે" પસંદ કરો ત્યારે.')
        . pa_rec_field('સમયનો ગાળો', '<select name="slot">' . $slotOpts . '</select>')
        . '</div>'
        . pa_rec_field('અઠવાડિયાના દિવસો', $dayBoxes,
            'ફક્ત અઠવાડિક ઓર્ડર માટે.'
            . (setting('sunday_closed', '0') === '1' ? ' સેટિંગમાં રવિવાર બંધ છે, એટલે રવિવારનો ઓર્ડર બનશે નહીં.' : ''))
        . '<div class="grid-3">'
        . pa_rec_field('શરૂઆતની તારીખ', '<input class="input" type="date" name="start_date" required value="'
            . e($r['start_date'] ?? today()) . '">')
        . pa_rec_field('અંતની તારીખ (હોય તો)', '<input class="input" type="date" name="end_date" value="'
            . e($r['end_date'] ?? '') . '">', 'ખાલી રાખશો તો ચાલુ જ રહેશે.')
        . pa_rec_field('નક્કી સમય (હોય તો)', '<input class="input" type="time" name="delivery_time" value="'
            . e(!empty($r['delivery_time']) ? substr((string)$r['delivery_time'], 0, 5) : '') . '">')
        . '</div>';

    echo '<h2 class="mt">દરેક ડિલિવરીમાં</h2><div class="table-wrap"><table><thead><tr><th>વસ્તુ</th>'
        . '<th>જથ્થો</th><th>એકની કિંમત (₹)</th></tr></thead><tbody>';
    foreach ($types as $ty) {
        $it = $existing[(int)$ty['id']] ?? null;
        echo '<tr><td>' . e(pa_rec_water_name((string)$ty['slug'])) . ' પાણીના જાર</td>'
            . '<td><input class="input" type="number" min="0" step="1" name="jar_qty[' . (int)$ty['id'] . ']" value="'
            . e($it !== null ? (string)(int)$it['qty'] : '0') . '"></td>'
            . '<td><input class="input" type="number" min="0" step="0.01" name="jar_price[' . (int)$ty['id'] . ']" value="'
            . e(number_format((float)($it['unit_price'] ?? $ty['jar_price']), 2, '.', '')) . '"></td></tr>';
    }
    echo '<tr><td>કેપ્સ્યુલ</td>'
        . '<td><input class="input" type="number" min="0" step="1" name="capsule_qty" value="'
        . e($capsule !== null ? (string)(int)$capsule['qty'] : '0') . '"></td>'
        . '<td><input class="input" type="number" min="0" step="0.01" name="capsule_price" value="'
        . e(number_format((float)($capsule['unit_price'] ?? setting('capsule_price', '0')), 2, '.', '')) . '"></td></tr>';
    echo '</tbody></table></div>';

    echo '<div class="grid-3 mt">';
    if (can('discount.give')) {
        echo pa_rec_field('દરેક ઓર્ડર પર ડિસ્કાઉન્ટ (₹)',
            '<input class="input" type="number" min="0" step="0.01" name="discount_amount" value="'
            . e(number_format((float)($r['discount_amount'] ?? 0), 2, '.', '')) . '">',
            'આ ખર્ચ નથી, વેચાણમાંથી બાદ થાય છે.');
    }
    echo pa_rec_field('ડ્રાઇવર (હોય તો)', '<select name="driver_id"><option value="">નક્કી નથી</option>'
            . options(rows(
                "SELECT id, name FROM people WHERE deleted_at IS NULL AND active = 1
                  AND kind IN ('driver','staff','partner') ORDER BY FIELD(kind,'driver','staff','partner'), name"
            ), 'id', 'name', $r['driver_id'] ?? null) . '</select>')
        . pa_rec_field('રિક્ષા કે વાહન (હોય તો)', '<select name="vehicle_id"><option value="">નક્કી નથી</option>'
            . options(rows('SELECT id, number FROM vehicles WHERE deleted_at IS NULL AND active = 1 ORDER BY number'),
                'id', 'number', $r['vehicle_id'] ?? null) . '</select>')
        . '</div>'
        . pa_rec_field('નોંધ', '<textarea name="note" rows="2">' . e($r['note'] ?? '') . '</textarea>')
        . '<div class="flex gap mt"><button class="btn btn-primary" type="submit">સાચવો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('recurring')) . '">રદ કરો</a></div>'
        . '</form>';

    if ($r === null) {
        return;
    }

    $next = pa_rec_next_date($r);
    echo '<div class="card mt"><h2>આગલી ડિલિવરી</h2><p>'
        . ($next !== null
            ? 'અંદાજે ' . e(in_date($next)) . ', ' . e(pa_rec_frequency_text($r)) . '.'
            : ($r['status'] === 'paused' ? 'આ ઓર્ડર બંધ છે.' : 'આગલી તારીખ નક્કી થતી નથી, અંતની તારીખ તપાસો.'))
        . '</p></div>';

    if (can('recurring.edit')) {
        echo '<div class="card mt"><h2>એક તારીખ છોડો</h2>'
            . '<p class="muted">ગ્રાહક બહાર ગયો હોય કે રજા હોય ત્યારે. એ તારીખનો ઓર્ડર પહેલેથી બનેલો હશે તો તે જાતે રદ નહીં થાય, તમને કહેવામાં આવશે.</p>'
            . '<form class="flex gap" method="post" action="' . e(url('recurring')) . '">' . csrf_field()
            . '<input type="hidden" name="action" value="skip">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<input class="input" type="date" name="skip_date" required>'
            . '<button class="btn" type="submit">આ તારીખ છોડો</button></form>';

        $skips = rows('SELECT * FROM recurring_skips WHERE recurring_id = ? ORDER BY skip_date DESC LIMIT 30', [$id]);
        if ($skips === []) {
            echo '<div class="empty mt">કોઈ તારીખ છોડેલી નથી.</div>';
        } else {
            echo '<div class="table-wrap mt"><table><thead><tr><th>છોડેલી તારીખ</th><th></th></tr></thead><tbody>';
            foreach ($skips as $s) {
                echo '<tr><td>' . e(in_date((string)$s['skip_date'])) . '</td><td>'
                    . '<form method="post" action="' . e(url('recurring')) . '">' . csrf_field()
                    . '<input type="hidden" name="action" value="unskip">'
                    . '<input type="hidden" name="id" value="' . $id . '">'
                    . '<input type="hidden" name="skip_id" value="' . (int)$s['id'] . '">'
                    . '<button class="btn btn-sm btn-ghost" type="submit">ફરી ચાલુ કરો</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';
    }

    $made = rows(
        'SELECT id, order_no, delivery_date, status FROM orders
          WHERE recurring_id = ? AND deleted_at IS NULL ORDER BY delivery_date DESC LIMIT 15',
        [$id]
    );
    echo '<div class="card mt"><h2>આમાંથી બનેલા છેલ્લા ઓર્ડર</h2>';
    if ($made === []) {
        echo '<div class="empty">હજી એક પણ ઓર્ડર બન્યો નથી.</div>';
    } else {
        $labels = ['new' => 'નવો', 'confirmed' => 'કન્ફર્મ', 'ready' => 'તૈયાર', 'out' => 'નીકળ્યો',
            'delivered' => 'ડિલિવર થઈ ગયો', 'cancelled' => 'રદ'];
        echo '<div class="table-wrap"><table><thead><tr><th>ઓર્ડર</th><th>ડિલિવરી</th><th>સ્થિતિ</th></tr></thead><tbody>';
        foreach ($made as $o) {
            echo '<tr><td><a href="' . e(url('orders', ['id' => $o['id']])) . '">' . e($o['order_no']) . '</a></td>'
                . '<td>' . e(in_date((string)$o['delivery_date'])) . '</td>'
                . '<td>' . e($labels[(string)$o['status']] ?? $o['status']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    if (can('recurring.delete')) {
        echo '<div class="card mt"><h2>નિયમિત ઓર્ડર કાઢો</h2>'
            . '<p class="muted">નવા ઓર્ડર બનતા બંધ થશે. પહેલેથી બનેલા ઓર્ડર અને બિલ એમ જ રહેશે.</p>'
            . '<form method="post" action="' . e(url('recurring')) . '" data-confirm="આ નિયમિત ઓર્ડર ખરેખર કાઢી નાખવો છે?">'
            . csrf_field()
            . '<input type="hidden" name="action" value="delete">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn btn-danger" type="submit">કાઢી નાખો</button></form></div>';
    }
}
