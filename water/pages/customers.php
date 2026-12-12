<?php
declare(strict_types=1);

/**
 * Graahako: yaadi, umero/sudhaaro, ane aakhu ledger.
 * Balance hammesha customer_balance() mathi, haathe lakhelo aankdo kyaarey nahi.
 */

function pa_cust_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function pa_cust_day_label(mixed $v): string
{
    if ($v === null || $v === '') {
        return '-';
    }
    return [
        0 => 'રવિવાર', 1 => 'સોમવાર', 2 => 'મંગળવાર', 3 => 'બુધવાર',
        4 => 'ગુરુવાર', 5 => 'શુક્રવાર', 6 => 'શનિવાર', 7 => 'રોજ',
    ][(int)$v] ?? (string)$v;
}

function pa_cust_status_label(string $s): string
{
    return [
        'new' => 'નવો', 'confirmed' => 'કન્ફર્મ', 'ready' => 'તૈયાર',
        'out' => 'ડિલિવરી માટે નીકળ્યો', 'delivered' => 'ડિલિવર થઈ ગયો',
        'cancelled' => 'રદ', 'pending' => 'બાકી', 'assigned' => 'સોંપાયેલ',
        'failed' => 'ન થઈ શકી', 'rescheduled' => 'તારીખ બદલી',
    ][$s] ?? $s;
}

function pa_cust_water_name(string $slug): string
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

function pa_cust_reason_label(string $r): string
{
    return [
        'delivery' => 'ડિલિવરી', 'delivered' => 'ડિલિવરી', 'order' => 'ઓર્ડર',
        'return' => 'જાર પરત', 'jar_return' => 'જાર પરત', 'purchase' => 'ખરીદી',
        'production' => 'પાણી બનાવ્યું', 'fill' => 'જાર ભર્યા', 'damage' => 'તૂટેલા',
        'adjustment' => 'હાથે સુધારો', 'cancellation' => 'રદ કર્યું', 'cancel' => 'રદ કર્યું',
        'reversal' => 'ઉલટાવ્યું', 'retail' => 'રિટેલ વેચાણ', 'stock' => 'સ્ટોક',
    ][$r] ?? $r;
}

/**
 * WhatsApp link fakt kharekhar vapri shakay eva mobile par j.
 * 10 aankda, athva 91 saathe 12, athva aagad 0 saathe 11. Biju badhu null.
 */
function pa_cust_whatsapp(string $mobile, string $message): ?string
{
    $d = preg_replace('/\D+/', '', $mobile) ?? '';
    if (strlen($d) === 11 && str_starts_with($d, '0')) {
        $d = substr($d, 1);
    }
    if (strlen($d) === 10) {
        $d = '91' . $d;
    }
    if (!preg_match('/^91[6-9]\d{9}$/', $d)) {
        return null;
    }
    return 'https://wa.me/' . $d . '?text=' . rawurlencode($message);
}

function pa_cust_reminder_link(array $c, float $due): ?string
{
    if ($due <= 0.009) {
        return null;
    }
    $biz = setting('business_name');
    $msg = 'નમસ્તે ' . (string)$c['name'] . ', તમારું પાણીનું ' . money($due)
        . ' બાકી છે. અનુકૂળ હોય ત્યારે ચુકવણી કરી આપવા વિનંતી.'
        . ($biz !== '' ? ' આભાર, ' . $biz : ' આભાર.');
    return pa_cust_whatsapp((string)($c['mobile'] ?? ''), $msg);
}

function pa_cust_items_summary(int $orderId): string
{
    $parts = [];
    foreach (rows(
        'SELECT oi.item_type, oi.qty, wt.slug FROM order_items oi
           LEFT JOIN water_types wt ON wt.id = oi.water_type_id
          WHERE oi.order_id = ? ORDER BY oi.item_type, wt.sort',
        [$orderId]
    ) as $it) {
        $parts[] = $it['item_type'] === 'capsule'
            ? num($it['qty']) . ' કેપ્સ્યુલ'
            : num($it['qty']) . ' જાર (' . pa_cust_water_name((string)($it['slug'] ?? '')) . ')';
    }
    return $parts === [] ? '-' : implode(', ', $parts);
}

function pa_cust_field(string $label, string $input, string $hint = ''): string
{
    return '<div class="field"><label>' . e($label) . '</label>' . $input
        . ($hint !== '' ? '<div class="muted">' . e($hint) . '</div>' : '') . '</div>';
}

function pa_cust_get(int $id): ?array
{
    return row(
        'SELECT c.*, t.name_gu AS type_name FROM customers c
           LEFT JOIN customer_types t ON t.id = c.type_id
          WHERE c.id = ? AND c.deleted_at IS NULL',
        [$id]
    );
}

function page_customers(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $uid = current_user()['id'] ?? null;

        if ($action === 'save') {
            $id = (int)post('id');
            require_can($id > 0 ? 'customers.edit' : 'customers.add');
            $old = $id > 0 ? pa_cust_get($id) : null;
            if ($id > 0 && $old === null) {
                flash('આ ગ્રાહક મળ્યો નથી.', 'error');
                redirect('customers');
            }
            $back = $id > 0 ? ['edit' => $id] : ['new' => 1];

            $name = trim(post('name'));
            $mobile = trim(post('mobile'));
            if ($name === '' || $mobile === '') {
                flash('નામ અને મોબાઇલ નંબર બંને જરૂરી છે.', 'error');
                redirect('customers', $back);
            }
            $map = trim(post('map_url'));
            if ($map !== '' && !preg_match('#^https?://#i', $map)) {
                flash('ગૂગલ મેપની લિંક http કે https થી શરૂ થતી હોવી જોઈએ.', 'error');
                redirect('customers', $back);
            }
            $joined = trim(post('joined_on'));
            if ($joined !== '' && !pa_cust_valid_date($joined)) {
                flash('જોડાયાની તારીખ સાચી નથી.', 'error');
                redirect('customers', $back);
            }
            $typeId = (int)post('type_id');
            if ($typeId > 0 && row('SELECT id FROM customer_types WHERE id = ?', [$typeId]) === null) {
                flash('પસંદ કરેલો ગ્રાહક પ્રકાર મળ્યો નથી.', 'error');
                redirect('customers', $back);
            }
            $day = post('regular_day');
            $data = [
                'name' => $name,
                'mobile' => $mobile,
                'mobile2' => trim(post('mobile2')) ?: null,
                'address' => trim(post('address')) ?: null,
                'area' => trim(post('area')) ?: null,
                'map_url' => $map ?: null,
                'type_id' => $typeId > 0 ? $typeId : null,
                'joined_on' => $joined !== '' ? $joined : null,
                'regular_day' => $day === '' ? null : max(0, min(7, (int)$day)),
                'usual_jars' => max(0, (int)post('usual_jars')),
                'special_discount' => max(0.0, (float)post('special_discount')),
                'note' => trim(post('note')) ?: null,
                'active' => post('active', '1') === '0' ? 0 : 1,
                'updated_by' => $uid,
            ];
            if ($id > 0) {
                update_row('customers', $id, $data);
                audit('customers', 'update', (string)$id, $old, $data);
                flash('ગ્રાહકની માહિતી સુધરી ગઈ.');
            } else {
                $data['created_by'] = $uid;
                $id = insert('customers', $data);
                audit('customers', 'create', (string)$id, null, $data);
                flash('નવો ગ્રાહક ઉમેરાઈ ગયો.');
            }
            redirect('customers', ['id' => $id]);
        }

        if ($action === 'delete') {
            require_can('customers.delete');
            $id = (int)post('id');
            $c = pa_cust_get($id);
            if ($c === null) {
                flash('આ ગ્રાહક મળ્યો નથી.', 'error');
                redirect('customers');
            }
            $bal = customer_balance($id);
            if ($bal['due'] > 0.009 || $bal['advance'] > 0.009 || $bal['jars_held'] > 0.009) {
                flash('આ ગ્રાહકનું હિસાબ બાકી છે, ઉધાર ' . money($bal['due'])
                    . ', એડવાન્સ ' . money($bal['advance']) . ', જાર ' . num($bal['jars_held'])
                    . '. પહેલા હિસાબ પૂરો કરો, નહીં તો બાકી રકમ કુલ ઉધારમાંથી ગાયબ થઈ જશે.', 'error');
                redirect('customers', ['id' => $id]);
            }
            soft_delete('customers', $id);
            audit('customers', 'delete', (string)$id, $c, null);
            flash('ગ્રાહક કાઢી નાખ્યો. તેના જૂના બિલ અને હિસાબ રેકોર્ડમાં રહેશે.');
            redirect('customers');
        }

        if ($action === 'add_type') {
            require_can('customers.add');
            $name = trim(post('type_name'));
            $cid = (int)post('customer_id');
            $back = $cid > 0 ? ['edit' => $cid] : ['new' => 1];
            if ($name === '') {
                flash('નવા પ્રકારનું નામ લખો.', 'error');
                redirect('customers', $back);
            }
            if (row('SELECT id FROM customer_types WHERE name_gu = ?', [$name]) !== null) {
                flash('આ પ્રકાર પહેલેથી છે.', 'error');
                redirect('customers', $back);
            }
            $tid = insert('customer_types', [
                'slug' => 'type_' . date('ymdHis') . '_' . bin2hex(random_bytes(3)), // slug is NOT NULL
                'name_gu' => $name,
                'active' => 1,
                'sort' => (int)val('SELECT COALESCE(MAX(sort),0) + 1 FROM customer_types'),
            ]);
            audit('customers', 'add_type', (string)$tid, null, ['name_gu' => $name]);
            flash('નવો ગ્રાહક પ્રકાર ઉમેરાઈ ગયો, હવે તે બધા ફોર્મમાં દેખાશે.');
            redirect('customers', $back);
        }

        flash('આ કામ ઓળખાયું નથી.', 'error');
        redirect('customers');
    }

    $id = (int)getp('id');
    if ($id > 0) {
        pa_cust_view($id);
        return;
    }
    if (getp('new') !== '' || getp('edit') !== '') {
        pa_cust_form((int)getp('edit'));
        return;
    }
    pa_cust_list();
}

function pa_cust_list(): void
{
    $q = trim(getp('q'));
    $typeId = (int)getp('type_id');
    $area = trim(getp('area'));
    $show = getp('show', 'active');
    if (!in_array($show, ['active', 'inactive', 'all'], true)) {
        $show = 'active';
    }

    $where = ['c.deleted_at IS NULL'];
    $p = [];
    if ($show === 'active') {
        $where[] = 'c.active = 1';
    } elseif ($show === 'inactive') {
        $where[] = 'c.active = 0';
    }
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $where[] = '(c.name LIKE ? OR c.mobile LIKE ? OR c.mobile2 LIKE ? OR c.address LIKE ?)';
        array_push($p, $like, $like, $like, $like);
    }
    if ($typeId > 0) {
        $where[] = 'c.type_id = ?';
        $p[] = $typeId;
    }
    if ($area !== '') {
        $where[] = 'c.area = ?';
        $p[] = $area;
    }
    $w = implode(' AND ', $where);
    $total = (int)val('SELECT COUNT(*) FROM customers c WHERE ' . $w, $p);
    $pg = paginate($total, 25);
    $list = rows(
        "SELECT c.*, t.name_gu AS type_name,
                (SELECT MAX(o.delivery_date) FROM orders o
                  WHERE o.customer_id = c.id AND o.deleted_at IS NULL AND o.status <> 'cancelled') AS last_order
           FROM customers c LEFT JOIN customer_types t ON t.id = c.type_id
          WHERE $w ORDER BY c.name LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $p
    );

    echo '<div class="page-head"><h1>ગ્રાહકો</h1>';
    if (can('customers.add')) {
        echo '<a class="btn btn-primary" href="' . e(url('customers', ['new' => 1])) . '">નવો ગ્રાહક</a>';
    }
    echo '</div>';

    $types = rows('SELECT id, name_gu FROM customer_types WHERE active = 1 ORDER BY sort, id');
    $areas = rows("SELECT DISTINCT area FROM customers WHERE deleted_at IS NULL AND area IS NOT NULL AND area <> '' ORDER BY area");
    echo '<form class="filters" method="get" action="index.php">'
        . '<input type="hidden" name="page" value="customers">'
        . '<input class="input" type="search" name="q" value="' . e($q) . '" placeholder="નામ, મોબાઇલ કે સરનામું">'
        . '<select name="type_id"><option value="">બધા પ્રકાર</option>' . options($types, 'id', 'name_gu', $typeId ?: null) . '</select>'
        . '<select name="area"><option value="">બધા વિસ્તાર</option>' . options($areas, 'area', 'area', $area !== '' ? $area : null) . '</select>'
        . '<select name="show">'
        . '<option value="active"' . ($show === 'active' ? ' selected' : '') . '>ચાલુ ગ્રાહકો</option>'
        . '<option value="inactive"' . ($show === 'inactive' ? ' selected' : '') . '>બંધ ગ્રાહકો</option>'
        . '<option value="all"' . ($show === 'all' ? ' selected' : '') . '>બધા</option></select>'
        . '<button class="btn btn-primary" type="submit">શોધો</button>'
        . '<a class="btn btn-ghost" href="' . e(url('customers')) . '">ફિલ્ટર કાઢો</a></form>';

    if ($list === []) {
        echo '<div class="empty mt">' . ($total === 0 && $q === '' && $typeId === 0 && $area === ''
            ? 'હજી કોઈ ગ્રાહક નથી. ઉપરના બટનથી પહેલો ગ્રાહક ઉમેરો.'
            : 'આ શોધમાં કોઈ ગ્રાહક મળ્યો નથી.') . '</div>';
        return;
    }

    echo '<div class="card mt"><div class="table-wrap"><table><thead><tr>'
        . '<th>નામ</th><th>મોબાઇલ</th><th>વિસ્તાર</th><th>પ્રકાર</th><th>છેલ્લો ઓર્ડર</th>'
        . '<th class="right">જાર બાકી</th><th class="right">ઉધાર</th><th></th></tr></thead><tbody>';
    foreach ($list as $c) {
        $bal = customer_balance((int)$c['id']);
        $wa = pa_cust_reminder_link($c, (float)$bal['due']);
        echo '<tr><td><a href="' . e(url('customers', ['id' => $c['id']])) . '">' . e($c['name']) . '</a>'
            . ((int)$c['active'] === 0 ? ' <span class="badge badge-warn">બંધ</span>' : '')
            . ($c['address'] ? '<div class="muted">' . e($c['address']) . '</div>' : '') . '</td>'
            . '<td><a href="tel:' . e($c['mobile']) . '">' . e($c['mobile']) . '</a>'
            . ($c['mobile2'] ? '<div class="muted">' . e($c['mobile2']) . '</div>' : '') . '</td>'
            . '<td>' . e($c['area'] ?: '-') . '</td>'
            . '<td>' . e($c['type_name'] ?? '-') . '</td>'
            . '<td>' . e(in_date($c['last_order'] ?? null)) . '</td>'
            . '<td class="right">' . e(num($bal['jars_held'])) . '</td>'
            . '<td class="right">' . e(money($bal['due']))
            . ((float)$bal['advance'] > 0.009 ? '<div class="muted">એડવાન્સ ' . e(money($bal['advance'])) . '</div>' : '') . '</td>'
            . '<td><div class="flex gap">'
            . '<a class="btn btn-sm btn-ghost" href="' . e(url('customers', ['id' => $c['id']])) . '">લેજર</a>'
            . ($wa !== null ? '<a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="' . e($wa) . '">WhatsApp</a>' : '')
            . '</div></td></tr>';
    }
    echo '</tbody></table></div>';
    echo pager_html($pg, 'customers', array_filter([
        'q' => $q, 'type_id' => $typeId ?: '', 'area' => $area, 'show' => $show,
    ], static fn($v) => $v !== '' && $v !== null));
    echo '</div>';
}

function pa_cust_form(int $id): void
{
    require_can($id > 0 ? 'customers.edit' : 'customers.add');
    $c = $id > 0 ? pa_cust_get($id) : null;
    if ($id > 0 && $c === null) {
        echo '<div class="page-head"><h1>ગ્રાહક</h1></div>'
            . '<div class="empty">આ ગ્રાહક મળ્યો નથી. <a href="' . e(url('customers')) . '">ગ્રાહકોની યાદી</a></div>';
        return;
    }
    $v = static fn(string $k, string $d = ''): string => e($c[$k] ?? $d);
    $types = rows('SELECT id, name_gu FROM customer_types WHERE active = 1 ORDER BY sort, id');

    echo '<div class="page-head"><h1>' . ($id > 0 ? 'ગ્રાહક સુધારો' : 'નવો ગ્રાહક') . '</h1>'
        . '<a class="btn btn-ghost" href="' . e(url('customers')) . '">યાદી પર પાછા</a></div>';

    $dayOpts = '<option value="">નક્કી નથી</option>';
    foreach ([7 => 'રોજ', 0 => 'રવિવાર', 1 => 'સોમવાર', 2 => 'મંગળવાર', 3 => 'બુધવાર', 4 => 'ગુરુવાર', 5 => 'શુક્રવાર', 6 => 'શનિવાર'] as $k => $lbl) {
        $sel = $c !== null && $c['regular_day'] !== null && (int)$c['regular_day'] === $k ? ' selected' : '';
        $dayOpts .= '<option value="' . $k . '"' . $sel . '>' . e($lbl) . '</option>';
    }

    echo '<form class="card form" method="post" action="' . e(url('customers')) . '">'
        . csrf_field()
        . '<input type="hidden" name="action" value="save">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<div class="grid-2">'
        . pa_cust_field('નામ', '<input class="input" name="name" required value="' . $v('name') . '">')
        . pa_cust_field('મોબાઇલ નંબર', '<input class="input" name="mobile" required inputmode="tel" value="' . $v('mobile') . '">')
        . pa_cust_field('બીજો મોબાઇલ નંબર', '<input class="input" name="mobile2" inputmode="tel" value="' . $v('mobile2') . '">')
        . pa_cust_field('ગ્રાહકનો પ્રકાર', '<select name="type_id"><option value="">પ્રકાર પસંદ કરો</option>'
            . options($types, 'id', 'name_gu', $c['type_id'] ?? null) . '</select>')
        . pa_cust_field('વિસ્તાર કે ગામ', '<input class="input" name="area" value="' . $v('area') . '">')
        . pa_cust_field('જોડાયાની તારીખ', '<input class="input" type="date" name="joined_on" value="'
            . ($c !== null ? $v('joined_on') : e(today())) . '">')
        . '</div>'
        . pa_cust_field('સરનામું', '<textarea name="address" rows="2">' . $v('address') . '</textarea>')
        . pa_cust_field('ગૂગલ મેપની લિંક', '<input class="input" type="url" name="map_url" placeholder="https://maps.google.com/..." value="' . $v('map_url') . '">',
            'ડિલિવરી વખતે ડ્રાઇવર આ લિંકથી રસ્તો જોઈ શકશે.')
        . '<div class="grid-3">'
        . pa_cust_field('નિયમિત ઓર્ડરનો દિવસ', '<select name="regular_day">' . $dayOpts . '</select>')
        . pa_cust_field('સામાન્ય રીતે કેટલા જાર', '<input class="input" type="number" min="0" step="1" name="usual_jars" value="' . $v('usual_jars', '0') . '">')
        . pa_cust_field('ખાસ ડિસ્કાઉન્ટ (₹)', '<input class="input" type="number" min="0" step="0.01" name="special_discount" value="' . $v('special_discount', '0') . '">',
            'ઓર્ડર વખતે યાદ રહે એ માટે. ડિસ્કાઉન્ટ ઓર્ડરમાં જાતે નાખવો પડશે.')
        . '</div>'
        . pa_cust_field('ચાલુ કે બંધ', '<select name="active">'
            . '<option value="1"' . ($c === null || (int)$c['active'] === 1 ? ' selected' : '') . '>ચાલુ</option>'
            . '<option value="0"' . ($c !== null && (int)$c['active'] === 0 ? ' selected' : '') . '>બંધ</option></select>')
        . pa_cust_field('નોંધ', '<textarea name="note" rows="2">' . $v('note') . '</textarea>')
        . '<div class="flex gap mt"><button class="btn btn-primary" type="submit">સાચવો</button>'
        . '<a class="btn btn-ghost" href="' . e($id > 0 ? url('customers', ['id' => $id]) : url('customers')) . '">રદ કરો</a></div>'
        . '</form>';

    if (can('customers.add')) {
        echo '<details class="card mt"><summary>નવો ગ્રાહક પ્રકાર ઉમેરો</summary>'
            . '<form class="form mt" method="post" action="' . e(url('customers')) . '">'
            . csrf_field()
            . '<input type="hidden" name="action" value="add_type">'
            . '<input type="hidden" name="customer_id" value="' . $id . '">'
            . pa_cust_field('પ્રકારનું નામ', '<input class="input" name="type_name" required placeholder="જેમ કે સ્કૂલ, ઓફિસ, કારખાનું">')
            . '<button class="btn" type="submit">પ્રકાર ઉમેરો</button></form></details>';
    }
}

function pa_cust_view(int $id): void
{
    $c = pa_cust_get($id);
    if ($c === null) {
        echo '<div class="page-head"><h1>ગ્રાહક</h1></div>'
            . '<div class="empty">આ ગ્રાહક મળ્યો નથી. <a href="' . e(url('customers')) . '">ગ્રાહકોની યાદી</a></div>';
        return;
    }
    $bal = customer_balance($id);
    $wa = pa_cust_reminder_link($c, (float)$bal['due']);
    $lastOrder = val(
        "SELECT MAX(delivery_date) FROM orders WHERE customer_id = ? AND deleted_at IS NULL AND status <> 'cancelled'",
        [$id]
    );

    echo '<div class="page-head"><h1>' . e($c['name'])
        . ((int)$c['active'] === 0 ? ' <span class="badge badge-warn">બંધ</span>' : '') . '</h1>'
        . '<div class="flex gap">';
    if (can('orders.add')) {
        echo '<a class="btn btn-primary" href="' . e(url('orders', ['new' => 1, 'customer_id' => $id])) . '">નવો ઓર્ડર</a>';
    }
    if (can('payments.add')) {
        echo '<a class="btn" href="' . e(url('payments', ['customer_id' => $id])) . '">ચુકવણી લો</a>';
    }
    if ($wa !== null) {
        echo '<a class="btn btn-ghost" target="_blank" rel="noopener" href="' . e($wa) . '">WhatsApp રિમાઇન્ડર</a>';
    }
    if (can('customers.edit')) {
        echo '<a class="btn btn-ghost" href="' . e(url('customers', ['edit' => $id])) . '">સુધારો</a>';
    }
    echo '<a class="btn btn-ghost" href="' . e(url('customers')) . '">યાદી</a></div></div>';

    echo '<div class="cards">';
    foreach ([
        ['કુલ ખરીદી', money($bal['billed']), 'ડિલિવર થયેલા ઓર્ડર અને રિટેલ'],
        ['કુલ ચુકવણી', money($bal['paid']), ''],
        ['ઉધાર બાકી', money($bal['due']), ''],
        ['એડવાન્સ', money($bal['advance']), 'આગલા બિલમાં જાતે સરભર થશે'],
        ['ગ્રાહક પાસે જાર', num($bal['jars_held']), ''],
        ['છેલ્લો ઓર્ડર', in_date($lastOrder !== null ? (string)$lastOrder : null), ''],
    ] as [$lbl, $val2, $sub]) {
        echo '<div class="card stat"><div class="stat-label">' . e($lbl) . '</div>'
            . '<div class="stat-value">' . e($val2) . '</div>'
            . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</div>';
    }
    echo '</div>';

    echo '<div class="card mt"><h2>માહિતી</h2><div class="grid-3">';
    $info = [
        'મોબાઇલ' => (string)$c['mobile'],
        'બીજો મોબાઇલ' => (string)($c['mobile2'] ?: '-'),
        'પ્રકાર' => (string)($c['type_name'] ?? '-'),
        'વિસ્તાર કે ગામ' => (string)($c['area'] ?: '-'),
        'સરનામું' => (string)($c['address'] ?: '-'),
        'જોડાયાની તારીખ' => in_date($c['joined_on'] ?? null),
        'નિયમિત દિવસ' => pa_cust_day_label($c['regular_day']),
        'સામાન્ય જાર' => num($c['usual_jars']),
        'ખાસ ડિસ્કાઉન્ટ' => money($c['special_discount']),
    ];
    foreach ($info as $k => $v2) {
        echo '<div><div class="stat-label">' . e($k) . '</div><div>' . e($v2) . '</div></div>';
    }
    echo '</div>';
    if (!empty($c['map_url']) && preg_match('#^https?://#i', (string)$c['map_url'])) {
        echo '<p class="mt"><a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="' . e($c['map_url']) . '">ગૂગલ મેપ પર જુઓ</a></p>';
    }
    if (!empty($c['note'])) {
        echo '<p class="muted mt">' . e($c['note']) . '</p>';
    }
    echo '</div>';

    // ---- Order ----
    $orders = rows(
        'SELECT o.*, b.id AS bill_id, b.bill_no, b.total AS bill_total, b.discount_amount AS bill_discount
           FROM orders o LEFT JOIN bills b ON b.order_id = o.id AND b.deleted_at IS NULL
          WHERE o.customer_id = ? AND o.deleted_at IS NULL
          ORDER BY o.delivery_date DESC, o.id DESC LIMIT 100',
        [$id]
    );
    echo '<div class="card mt"><h2>ઓર્ડર</h2>';
    if ($orders === []) {
        echo '<div class="empty">આ ગ્રાહકનો હજી કોઈ ઓર્ડર નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>ઓર્ડર</th><th>ડિલિવરી</th><th>સામાન</th><th>સ્થિતિ</th><th class="right">ડિસ્કાઉન્ટ</th><th class="right">બિલ</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            echo '<tr><td><a href="' . e(url('orders', ['id' => $o['id']])) . '">' . e($o['order_no']) . '</a>'
                . ($o['bill_no'] ? '<div class="muted"><a href="' . e(url('bills', ['id' => $o['bill_id']])) . '">' . e($o['bill_no']) . '</a></div>' : '') . '</td>'
                . '<td>' . e(in_date((string)$o['delivery_date'])) . '</td>'
                . '<td>' . e(pa_cust_items_summary((int)$o['id'])) . '</td>'
                . '<td><span class="badge badge-info">' . e(pa_cust_status_label((string)$o['status'])) . '</span></td>'
                . '<td class="right">' . e(money($o['bill_discount'] ?? 0)) . '</td>'
                . '<td class="right">' . ($o['bill_total'] !== null ? e(money($o['bill_total'])) : '-') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    // ---- Bill ----
    $bills = rows(
        'SELECT b.*, o.status AS order_status, o.order_no FROM bills b
           LEFT JOIN orders o ON o.id = b.order_id
          WHERE b.customer_id = ? AND b.deleted_at IS NULL
          ORDER BY b.bill_date DESC, b.id DESC LIMIT 100',
        [$id]
    );
    echo '<div class="card mt"><h2>બિલ</h2>';
    if ($bills === []) {
        echo '<div class="empty">હજી કોઈ બિલ બન્યું નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>બિલ</th><th>તારીખ</th><th class="right">કુલ</th><th class="right">ડિસ્કાઉન્ટ</th><th class="right">આપવાના</th><th class="right">મળ્યા</th><th class="right">બાકી</th></tr></thead><tbody>';
        foreach ($bills as $b) {
            $bt = bill_totals((int)$b['id']);
            $counted = $b['retail_sale_id'] !== null || $b['order_status'] === 'delivered';
            echo '<tr><td><a href="' . e(url('bills', ['id' => $b['id']])) . '">' . e($b['bill_no']) . '</a>'
                . ($b['order_no'] ? '<div class="muted">' . e($b['order_no']) . '</div>' : '')
                . ($counted ? '' : '<div><span class="badge badge-warn">ડિલિવરી બાકી, હિસાબમાં નથી</span></div>') . '</td>'
                . '<td>' . e(in_date((string)$b['bill_date'])) . '</td>'
                . '<td class="right">' . e(money($bt['subtotal'])) . '</td>'
                . '<td class="right">' . e(money($bt['discount'])) . '</td>'
                . '<td class="right">' . e(money($bt['total'])) . '</td>'
                . '<td class="right">' . e(money($bt['paid'])) . '</td>'
                . '<td class="right">' . e(money($bt['due'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    echo '<div class="grid-2 mt">';

    // ---- Chukavni ----
    $payments = rows(
        'SELECT p.*, m.name_gu AS mode_name, pe.name AS collector_name, u.name AS entered_name, b.bill_no
           FROM payments p
           LEFT JOIN payment_modes m ON m.id = p.mode_id
           LEFT JOIN people pe ON pe.id = p.collected_by
           LEFT JOIN users u ON u.id = p.entered_by
           LEFT JOIN bills b ON b.id = p.bill_id
          WHERE p.customer_id = ? ORDER BY p.payment_date DESC, p.id DESC LIMIT 100',
        [$id]
    );
    echo '<div class="card"><h2>ચુકવણી</h2>';
    if ($payments === []) {
        echo '<div class="empty">હજી કોઈ ચુકવણી નોંધાઈ નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>રીત</th><th class="right">રકમ</th></tr></thead><tbody>';
        foreach ($payments as $p2) {
            $kind = ['normal' => '', 'advance' => 'એડવાન્સ', 'reversal' => 'ઉલટાવેલી'][(string)$p2['kind']] ?? (string)$p2['kind'];
            echo '<tr><td>' . e(in_date((string)$p2['payment_date']))
                . ($p2['bill_no'] ? '<div class="muted">' . e($p2['bill_no']) . '</div>' : '') . '</td>'
                . '<td>' . e($p2['mode_name'] ?? '-')
                . ($kind !== '' ? ' <span class="badge badge-warn">' . e($kind) . '</span>' : '')
                . ($p2['txn_id'] ? '<div class="muted">' . e($p2['txn_id']) . '</div>' : '')
                . ($p2['collector_name'] ? '<div class="muted">લીધા: ' . e($p2['collector_name']) . '</div>' : '')
                . ($p2['entered_name'] ? '<div class="muted">નોંધ્યા: ' . e($p2['entered_name']) . '</div>' : '')
                . ($p2['remark'] ? '<div class="muted">' . e($p2['remark']) . '</div>' : '') . '</td>'
                . '<td class="right">' . e(money($p2['amount'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    // ---- Discount ----
    $discounts = rows(
        'SELECT b.*, u.name AS given_by FROM bills b LEFT JOIN users u ON u.id = b.discount_by
          WHERE b.customer_id = ? AND b.deleted_at IS NULL AND b.discount_amount > 0
          ORDER BY b.bill_date DESC, b.id DESC LIMIT 100',
        [$id]
    );
    echo '<div class="card"><h2>ડિસ્કાઉન્ટ</h2>';
    if ($discounts === []) {
        echo '<div class="empty">આ ગ્રાહકને હજી કોઈ ડિસ્કાઉન્ટ આપ્યો નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>બિલ</th><th class="right">મૂળ</th><th class="right">ડિસ્કાઉન્ટ</th><th class="right">છેલ્લી રકમ</th></tr></thead><tbody>';
        foreach ($discounts as $b) {
            echo '<tr><td><a href="' . e(url('bills', ['id' => $b['id']])) . '">' . e($b['bill_no']) . '</a>'
                . '<div class="muted">' . e(in_date((string)$b['bill_date'])) . '</div>'
                . ($b['discount_reason'] ? '<div class="muted">' . e($b['discount_reason']) . '</div>' : '')
                . ($b['given_by'] ? '<div class="muted">આપનાર: ' . e($b['given_by']) . '</div>' : '') . '</td>'
                . '<td class="right">' . e(money($b['subtotal'])) . '</td>'
                . '<td class="right">' . e(money($b['discount_amount'])) . '</td>'
                . '<td class="right">' . e(money($b['total'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<p class="muted mt">ડિસ્કાઉન્ટ ખર્ચ નથી, તે વેચાણમાંથી સીધો બાદ થાય છે.</p>';
    }
    echo '</div>';
    echo '</div>';

    echo '<div class="grid-2 mt">';

    // ---- Jaar parat ----
    $returns = rows(
        'SELECT r.*, pe.name AS received_name FROM jar_returns r
           LEFT JOIN people pe ON pe.id = r.received_by
          WHERE r.customer_id = ? ORDER BY r.return_date DESC, r.id DESC LIMIT 100',
        [$id]
    );
    echo '<div class="card"><h2>પરત આવેલા જાર</h2>';
    if ($returns === []) {
        echo '<div class="empty">હજી કોઈ જાર પરત નોંધાયો નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th class="right">સારા</th><th class="right">તૂટેલા</th><th>લેનાર</th></tr></thead><tbody>';
        foreach ($returns as $r) {
            echo '<tr><td>' . e(in_date((string)$r['return_date']))
                . ($r['note'] ? '<div class="muted">' . e($r['note']) . '</div>' : '') . '</td>'
                . '<td class="right">' . e(num($r['qty'])) . '</td>'
                . '<td class="right">' . e(num($r['damaged_qty'])) . '</td>'
                . '<td>' . e($r['received_name'] ?? '-') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    if (can('stock.add')) {
        echo '<p class="mt"><a class="btn btn-sm" href="' . e(url('stock', ['customer_id' => $id])) . '">જાર પરત નોંધો</a></p>';
    }
    echo '</div>';

    // ---- Jaar no hisaab ----
    $moves = rows(
        "SELECT * FROM stock_movements WHERE customer_id = ? AND item = 'jar_customer'
          ORDER BY movement_date DESC, id DESC LIMIT 100",
        [$id]
    );
    echo '<div class="card"><h2>જારનો હિસાબ</h2>'
        . '<p class="muted">અત્યારે ગ્રાહક પાસે ' . e(num($bal['jars_held'])) . ' જાર છે.</p>';
    if ($moves === []) {
        echo '<div class="empty">જારની કોઈ નોંધ નથી.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>તારીખ</th><th>કારણ</th><th class="right">જાર</th></tr></thead><tbody>';
        foreach ($moves as $m) {
            $qty = (float)$m['qty'];
            echo '<tr><td>' . e(in_date((string)$m['movement_date'])) . '</td>'
                . '<td>' . e(pa_cust_reason_label((string)$m['reason']))
                . ($m['note'] ? '<div class="muted">' . e($m['note']) . '</div>' : '') . '</td>'
                . '<td class="right">' . ($qty > 0 ? '+' : '') . e(num($qty)) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
    echo '</div>';

    if (can('customers.delete')) {
        echo '<div class="card mt"><h2>ગ્રાહક કાઢો</h2>'
            . '<p class="muted">ગ્રાહક યાદીમાંથી જશે, પણ તેના જૂના બિલ, ચુકવણી અને જારનો રેકોર્ડ રહેશે.</p>'
            . '<form method="post" action="' . e(url('customers')) . '" data-confirm="આ ગ્રાહકને ખરેખર કાઢી નાખવો છે?">'
            . csrf_field()
            . '<input type="hidden" name="action" value="delete">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<button class="btn btn-danger" type="submit">ગ્રાહક કાઢો</button></form></div>';
    }
}
