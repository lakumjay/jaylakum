<?php
declare(strict_types=1);

/**
 * Rickshaws and vehicles: CRUD, petrol / maintenance / service / repair /
 * insurance logs, cost and deliveries per vehicle, service and insurance
 * due dates.
 *
 * A log always creates one linked expense row, and profit reads expenses
 * only, so a petrol entry is counted exactly once. The log table itself
 * is never added into profit.
 */

function vh_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

function vh_date_or_null(string $d, bool &$ok): ?string
{
    $d = trim($d);
    if ($d === '') {
        return null;
    }
    if (!vh_valid_date($d)) {
        $ok = false;
        return null;
    }
    return $d;
}

/** @return array<string,string> */
function vh_log_kinds(): array
{
    return [
        'petrol' => 'પેટ્રોલ / ડીઝલ',
        'maintenance' => 'જાળવણી',
        'service' => 'સર્વિસ',
        'repair' => 'રિપેર',
        'insurance' => 'વીમો',
        'other' => 'બીજું',
    ];
}

/**
 * Expense category for a vehicle log kind, matched by slug. Categories
 * are editable in Settings, so the slug may have been renamed or removed:
 * fall back through the likely slugs and finally to the first category,
 * never to a made up id.
 */
function vh_category_for(string $kind): ?array
{
    $wanted = [
        'petrol' => ['petrol', 'fuel', 'diesel', 'vehicle_maintenance', 'other'],
        'maintenance' => ['vehicle_maintenance', 'maintenance', 'other'],
        'service' => ['vehicle_maintenance', 'service', 'maintenance', 'other'],
        'repair' => ['vehicle_maintenance', 'repair', 'maintenance', 'other'],
        'insurance' => ['insurance', 'vehicle_maintenance', 'other'],
        'other' => ['other', 'vehicle_maintenance'],
    ][$kind] ?? ['other'];
    foreach ($wanted as $slug) {
        $c = row('SELECT * FROM expense_categories WHERE slug = ? LIMIT 1', [$slug]);
        if ($c !== null) {
            return $c;
        }
    }
    return row('SELECT * FROM expense_categories WHERE active = 1 ORDER BY sort, id LIMIT 1')
        ?? row('SELECT * FROM expense_categories ORDER BY sort, id LIMIT 1');
}

function vh_driver_from_post(): ?int
{
    $new = trim(post('new_driver'));
    if ($new !== '') {
        $existing = row('SELECT id FROM people WHERE name = ? AND deleted_at IS NULL LIMIT 1', [$new]);
        if ($existing !== null) {
            q('UPDATE people SET active = 1 WHERE id = ?', [(int)$existing['id']]);
            return (int)$existing['id'];
        }
        $id = insert('people', [
            'name' => $new, 'kind' => 'driver',
            'phone' => trim(post('driver_mobile')) !== '' ? trim(post('driver_mobile')) : null,
            'active' => 1,
        ]);
        audit('staff', 'person_add', 'person:' . $id, null, ['name' => $new, 'kind' => 'driver']);
        return $id;
    }
    $id = (int)post('driver_id');
    if ($id <= 0) {
        return null;
    }
    return row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$id]) === null ? null : $id;
}

function vh_due_badge(?string $date): string
{
    if ($date === null || $date === '') {
        return '-';
    }
    $days = (int)floor((strtotime($date) - strtotime(today())) / 86400);
    $html = e(in_date($date));
    if ($days < 0) {
        $html .= ' <span class="badge badge-bad">વીતી ગઈ</span>';
    } elseif ($days <= 15) {
        $html .= ' <span class="badge badge-warn">' . e(num($days)) . ' દિવસમાં</span>';
    }
    return $html;
}

function page_vehicles(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $id = (int)post('id');

        if ($action === 'save_vehicle') {
            $isEdit = $id > 0;
            require_can($isEdit ? 'vehicles.edit' : 'vehicles.add');
            $number = trim(post('number'));
            if ($number === '') {
                flash('વાહનનો નંબર લખવો જરૂરી છે.', 'error');
                redirect('vehicles', $isEdit ? ['edit' => $id] : []);
            }
            $clash = row(
                'SELECT id FROM vehicles WHERE number = ? AND deleted_at IS NULL AND id <> ?',
                [$number, $id]
            );
            if ($clash !== null) {
                flash('આ નંબરનું વાહન પહેલેથી છે.', 'error');
                redirect('vehicles', $isEdit ? ['edit' => $id] : []);
            }
            $ok = true;
            $addedOn = vh_date_or_null(post('added_on'), $ok) ?? today();
            $insurance = vh_date_or_null(post('insurance_due'), $ok);
            $service = vh_date_or_null(post('service_due'), $ok);
            if (!$ok) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('vehicles', $isEdit ? ['edit' => $id] : []);
            }
            $data = [
                'number' => $number,
                'driver_id' => vh_driver_from_post(),
                'driver_mobile' => trim(post('driver_mobile')) !== '' ? trim(post('driver_mobile')) : null,
                'added_on' => $addedOn,
                'insurance_due' => $insurance,
                'service_due' => $service,
                'note' => trim(post('note')) !== '' ? trim(post('note')) : null,
                'active' => post('active', '1') === '1' ? 1 : 0,
            ];
            if ($isEdit) {
                $old = row('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$id]);
                if ($old === null) {
                    flash('વાહન મળ્યું નથી.', 'error');
                    redirect('vehicles');
                }
                update_row('vehicles', $id, $data);
                audit('vehicles', 'edit', 'vehicle:' . $id . ' ' . $number, $old, $data);
                flash('વાહનની માહિતી સાચવી.');
                redirect('vehicles', ['id' => $id]);
            }
            $newId = insert('vehicles', $data);
            audit('vehicles', 'add', 'vehicle:' . $newId . ' ' . $number, null, $data);
            flash('વાહન ઉમેરાયું.');
            redirect('vehicles', ['id' => $newId]);
        }

        if ($action === 'toggle_vehicle') {
            require_can('vehicles.edit');
            $v = row('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($v === null) {
                flash('વાહન મળ્યું નથી.', 'error');
                redirect('vehicles');
            }
            $active = (int)$v['active'] === 1 ? 0 : 1;
            update_row('vehicles', $id, ['active' => $active]);
            audit('vehicles', $active === 1 ? 'activate' : 'deactivate',
                'vehicle:' . $id . ' ' . (string)$v['number'],
                ['active' => (int)$v['active']], ['active' => $active]);
            flash($active === 1 ? 'વાહન ફરી ચાલુ કર્યું.' : 'વાહન બંધ કર્યું. જૂનો હિસાબ એમ જ રહેશે.');
            redirect('vehicles');
        }

        if ($action === 'delete_vehicle') {
            require_can('vehicles.delete');
            $v = row('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($v === null) {
                flash('વાહન મળ્યું નથી.', 'error');
                redirect('vehicles');
            }
            soft_delete('vehicles', $id);
            audit('vehicles', 'delete', 'vehicle:' . $id . ' ' . (string)$v['number'], $v, null);
            flash('વાહન યાદીમાંથી કાઢ્યું. જૂના ખર્ચ અને ડિલિવરીનો હિસાબ ભૂંસાયો નથી.');
            redirect('vehicles');
        }

        if ($action === 'add_log') {
            require_can('vehicles.add');
            $vehicleId = (int)post('vehicle_id');
            $v = row('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$vehicleId]);
            if ($v === null) {
                flash('વાહન મળ્યું નથી.', 'error');
                redirect('vehicles');
            }
            $kind = post('kind');
            $kinds = vh_log_kinds();
            $date = trim(post('log_date', today()));
            $amount = round((float)post('amount'), 2);
            $note = trim(post('note'));
            if (!isset($kinds[$kind])) {
                flash('નોંધનો પ્રકાર પસંદ કરો.', 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            if (!vh_valid_date($date)) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            if ($amount <= 0) {
                flash('રકમ શૂન્યથી વધારે હોવી જોઈએ.', 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            $category = vh_category_for($kind);
            if ($category === null) {
                flash('ખર્ચનો એક પણ પ્રકાર નથી. સેટિંગમાં પહેલા ખર્ચનો પ્રકાર ઉમેરો, પછી આ નોંધ થશે.', 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            $modeId = (int)post('mode_id') > 0 ? (int)post('mode_id') : null;
            if ($modeId === null || row('SELECT id FROM payment_modes WHERE id = ?', [$modeId]) === null) {
                flash('ચુકવણીની રીત પસંદ કરો, રોકડ કે ઓનલાઇન, નહીં તો રોકડનો હિસાબ મળશે નહીં.', 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            $spentBy = (int)post('spent_by') > 0 ? (int)post('spent_by') : null;
            if ($spentBy !== null
                && row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$spentBy]) === null) {
                $spentBy = null;
            }
            $spentBy = $spentBy ?? (!empty($v['driver_id']) ? (int)$v['driver_id'] : null);
            $status = can('expenses.approve') ? 'approved' : 'pending';
            $me = current_user();
            $ok = true;
            $nextDue = vh_date_or_null(post('next_due'), $ok);
            $paidTo = trim(post('paid_to')) !== '' ? trim(post('paid_to')) : null;
            try {
                // Expense, vehicle log, next due date and audit in one
                // transaction: either all of it lands or none of it does.
                // One linked expense is the only row profit reads.
                with_transaction(static function () use (
                    $date, $category, $amount, $modeId, $spentBy, $paidTo, $vehicleId,
                    $kinds, $kind, $v, $note, $status, $me, $ok, $nextDue
                ): void {
                    $expenseId = record_expense([
                        'expense_date' => $date,
                        'category_id' => (int)$category['id'],
                        'amount' => $amount,
                        'mode_id' => $modeId,
                        'spent_by' => $spentBy,
                        'paid_to' => $paidTo,
                        'vehicle_id' => $vehicleId,
                        'description' => $kinds[$kind] . ' - ' . (string)$v['number']
                            . ($note !== '' ? ' - ' . $note : ''),
                        'receipt_path' => null,
                        'status' => $status,
                    ]);
                    $logId = insert('vehicle_logs', [
                        'vehicle_id' => $vehicleId,
                        'log_date' => $date,
                        'kind' => $kind,
                        'amount' => $amount,
                        'expense_id' => $expenseId,
                        'note' => $note !== '' ? $note : null,
                        'created_by' => $me === null ? null : (int)$me['id'],
                    ]);
                    if ($ok && $nextDue !== null && ($kind === 'service' || $kind === 'insurance')) {
                        update_row('vehicles', $vehicleId, [
                            $kind === 'service' ? 'service_due' : 'insurance_due' => $nextDue,
                        ]);
                    }
                    audit('vehicles', 'log_add', 'vehicle:' . $vehicleId . ' ' . (string)$v['number'], null, [
                        'log_id' => $logId, 'kind' => $kind, 'amount' => $amount,
                        'expense_id' => $expenseId, 'category' => (string)$category['name_gu'],
                        'expense_status' => $status,
                    ]);
                });
            } catch (Throwable $ex) {
                flash('ખર્ચ નોંધાયો નહીં એટલે વાહનની નોંધ પણ થઈ નથી: ' . $ex->getMessage(), 'error');
                redirect('vehicles', ['id' => $vehicleId]);
            }
            flash($kinds[$kind] . ' ' . money($amount) . ' નોંધાયું અને ખર્ચમાં એક જ વાર ગણાશે'
                . ($status === 'pending' ? ' (મંજૂરી બાકી છે).' : '.'));
            redirect('vehicles', ['id' => $vehicleId]);
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('vehicles');
    }

    $viewId = (int)getp('id');
    if ($viewId > 0) {
        vh_vehicle_view($viewId);
        return;
    }
    vh_vehicle_list((int)getp('edit'));
}

function vh_vehicle_form(?array $v): void
{
    $people = rows('SELECT id, name FROM people WHERE active = 1 AND deleted_at IS NULL ORDER BY name');
    $id = $v === null ? 0 : (int)$v['id'];
    ?>
  <form class="form" method="post" action="<?= e(url('vehicles')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_vehicle">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="row">
      <div class="field"><label for="vh-number">વાહન નંબર</label>
        <input class="input" id="vh-number" name="number" type="text" value="<?= e($v['number'] ?? '') ?>" required></div>
      <div class="field"><label for="vh-driver">ડ્રાઇવર</label>
        <select id="vh-driver" name="driver_id"><option value="">પસંદ કરો</option>
          <?= options($people, 'id', 'name', !empty($v['driver_id']) ? (int)$v['driver_id'] : null) ?></select></div>
      <div class="field"><label for="vh-newdriver">નવો ડ્રાઇવર હોય તો નામ</label>
        <input class="input" id="vh-newdriver" name="new_driver" type="text"></div>
      <div class="field"><label for="vh-mobile">ડ્રાઇવરનો મોબાઇલ</label>
        <input class="input" id="vh-mobile" name="driver_mobile" type="tel" value="<?= e($v['driver_mobile'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div class="field"><label for="vh-added">ઉમેર્યાની તારીખ</label>
        <input class="input" id="vh-added" name="added_on" type="date" value="<?= e($v['added_on'] ?? today()) ?>"></div>
      <div class="field"><label for="vh-service">આગલી સર્વિસની તારીખ</label>
        <input class="input" id="vh-service" name="service_due" type="date" value="<?= e($v['service_due'] ?? '') ?>"></div>
      <div class="field"><label for="vh-insurance">વીમો પૂરો થવાની તારીખ</label>
        <input class="input" id="vh-insurance" name="insurance_due" type="date" value="<?= e($v['insurance_due'] ?? '') ?>"></div>
      <div class="field"><label for="vh-active">સ્થિતિ</label>
        <select id="vh-active" name="active">
          <option value="1"<?= (int)($v['active'] ?? 1) === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)($v['active'] ?? 1) === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <div class="field"><label for="vh-note">નોંધ</label>
      <input class="input" id="vh-note" name="note" type="text" value="<?= e($v['note'] ?? '') ?>"></div>
    <button class="btn btn-primary" type="submit"><?= $id > 0 ? 'સાચવો' : 'વાહન ઉમેરો' ?></button>
    <?php if ($id > 0): ?><a class="btn btn-ghost" href="<?= e(url('vehicles')) ?>">રદ કરો</a><?php endif; ?>
  </form>
    <?php
}

function vh_vehicle_list(int $editId): void
{
    $vehicles = rows(
        "SELECT v.*, pe.name AS driver_name,
                (SELECT COALESCE(SUM(x.amount),0) FROM expenses x
                  WHERE x.vehicle_id = v.id AND x.status = 'approved') AS cost,
                (SELECT COALESCE(SUM(x.amount),0) FROM expenses x
                  WHERE x.vehicle_id = v.id AND x.status = 'pending') AS pending_cost,
                (SELECT COUNT(*) FROM orders o
                  WHERE o.vehicle_id = v.id AND o.status = 'delivered' AND o.deleted_at IS NULL) AS deliveries,
                (SELECT COUNT(*) FROM orders o
                  WHERE o.vehicle_id = v.id AND o.delivery_date = ? AND o.deleted_at IS NULL
                    AND o.status <> 'cancelled') AS today_orders,
                (SELECT MAX(l.log_date) FROM vehicle_logs l
                  WHERE l.vehicle_id = v.id AND l.kind = 'service') AS last_service
           FROM vehicles v
           LEFT JOIN people pe ON pe.id = v.driver_id
          WHERE v.deleted_at IS NULL
          ORDER BY v.active DESC, v.number",
        [today()]
    );
    $editing = $editId > 0
        ? row('SELECT * FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$editId])
        : null;
    ?>
<div class="page-head"><h1>રિક્ષા અને વાહન</h1></div>

<?php if ($editing !== null && can('vehicles.edit')): ?>
  <div class="card mb"><h2>વાહન સુધારો: <?= e($editing['number']) ?></h2><?php vh_vehicle_form($editing); ?></div>
<?php elseif (can('vehicles.add')): ?>
  <div class="card mb"><h2>નવું વાહન</h2><?php vh_vehicle_form(null); ?></div>
<?php endif; ?>

<?php if ($vehicles === []): ?>
  <div class="empty">હજુ એક પણ વાહન ઉમેર્યું નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>નંબર</th><th>ડ્રાઇવર</th><th>મોબાઇલ</th><th>ઉમેર્યું</th><th>આજના ઓર્ડર</th>
    <th>કુલ ડિલિવરી</th><th class="right">કુલ ખર્ચ</th><th>છેલ્લી સર્વિસ</th>
    <th>આગલી સર્વિસ</th><th>વીમો</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($vehicles as $v): ?>
    <tr>
      <td><a href="<?= e(url('vehicles', ['id' => (int)$v['id']])) ?>"><?= e($v['number']) ?></a></td>
      <td><?= e($v['driver_name'] ?? '-') ?></td>
      <td><?= e($v['driver_mobile'] ?? '-') ?></td>
      <td><?= e(in_date($v['added_on'] ?? null)) ?></td>
      <td><?= e(num($v['today_orders'])) ?></td>
      <td><?= e(num($v['deliveries'])) ?></td>
      <td class="right"><?= e(money($v['cost'])) ?>
        <?php if ((float)$v['pending_cost'] > 0): ?><br><span class="muted">મંજૂરી બાકી <?= e(money($v['pending_cost'])) ?></span><?php endif; ?></td>
      <td><?= e(in_date($v['last_service'] ?? null)) ?></td>
      <td><?= vh_due_badge($v['service_due'] ?? null) ?></td>
      <td><?= vh_due_badge($v['insurance_due'] ?? null) ?></td>
      <td><span class="badge <?= (int)$v['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
        <?= (int)$v['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span></td>
      <td class="right">
        <span class="flex gap">
        <a class="btn btn-sm btn-ghost" href="<?= e(url('vehicles', ['id' => (int)$v['id']])) ?>">નોંધ અને ખર્ચ</a>
        <?php if (can('vehicles.edit')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('vehicles', ['edit' => (int)$v['id']])) ?>">સુધારો</a>
          <form method="post" action="<?= e(url('vehicles')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_vehicle">
            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$v['active'] === 1 ? 'બંધ કરો' : 'ચાલુ કરો' ?></button>
          </form>
        <?php endif; ?>
        <?php if (can('vehicles.delete')): ?>
          <form method="post" action="<?= e(url('vehicles')) ?>"
                data-confirm="આ વાહન યાદીમાંથી કાઢવું છે? જૂનો હિસાબ રહેશે.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_vehicle">
            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
          </form>
        <?php endif; ?>
        </span>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="muted mt">કુલ ખર્ચ મંજૂર ખર્ચની એન્ટ્રીમાંથી આવે છે, એટલે પેટ્રોલ નફામાં એક જ વાર ગણાય છે.</p>
<?php endif; ?>
    <?php
}

function vh_vehicle_view(int $id): void
{
    $v = row(
        'SELECT v.*, pe.name AS driver_name FROM vehicles v
           LEFT JOIN people pe ON pe.id = v.driver_id
          WHERE v.id = ? AND v.deleted_at IS NULL',
        [$id]
    );
    if ($v === null) {
        echo '<div class="empty">વાહન મળ્યું નથી. <a href="' . e(url('vehicles')) . '">વાહનની યાદી</a></div>';
        return;
    }
    $kinds = vh_log_kinds();
    $kind = isset($kinds[getp('kind')]) ? getp('kind') : '';
    $from = vh_valid_date(getp('from')) ? getp('from') : '';
    $to = vh_valid_date(getp('to')) ? getp('to') : '';

    $where = ['l.vehicle_id = ?'];
    $params = [$id];
    if ($kind !== '') {
        $where[] = 'l.kind = ?';
        $params[] = $kind;
    }
    if ($from !== '') {
        $where[] = 'l.log_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'l.log_date <= ?';
        $params[] = $to;
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM vehicle_logs l WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $logs = rows(
        "SELECT l.*, x.status AS expense_status, x.amount AS expense_amount,
                ec.name_gu AS category_name, pm.name_gu AS mode_name,
                pe.name AS spent_name, u.name AS created_name,
                (SELECT COUNT(*) FROM expenses r WHERE r.reversal_of = x.id) AS reversed
           FROM vehicle_logs l
           LEFT JOIN expenses x ON x.id = l.expense_id
           LEFT JOIN expense_categories ec ON ec.id = x.category_id
           LEFT JOIN payment_modes pm ON pm.id = x.mode_id
           LEFT JOIN people pe ON pe.id = x.spent_by
           LEFT JOIN users u ON u.id = l.created_by
          WHERE $whereSql
          ORDER BY l.log_date DESC, l.id DESC
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );
    $cost = (float)val(
        "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE vehicle_id = ? AND status = 'approved'",
        [$id]
    );
    $deliveries = (int)val(
        "SELECT COUNT(*) FROM orders WHERE vehicle_id = ? AND status = 'delivered' AND deleted_at IS NULL",
        [$id]
    );
    $byKind = [];
    foreach (rows(
        "SELECT l.kind, COALESCE(SUM(x.amount),0) AS amt
           FROM vehicle_logs l JOIN expenses x ON x.id = l.expense_id
          WHERE l.vehicle_id = ? AND x.status = 'approved' GROUP BY l.kind",
        [$id]
    ) as $r) {
        $byKind[(string)$r['kind']] = (float)$r['amt'];
    }
    $modes = rows('SELECT id, name_gu FROM payment_modes WHERE active = 1 ORDER BY sort, id');
    $people = rows('SELECT id, name FROM people WHERE active = 1 AND deleted_at IS NULL ORDER BY name');
    ?>
<div class="page-head">
  <h1><?= e($v['number']) ?></h1>
  <span class="badge <?= (int)$v['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
    <?= (int)$v['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span>
  <a class="btn btn-ghost" href="<?= e(url('vehicles')) ?>">બધાં વાહન</a>
</div>

<div class="cards">
  <div class="stat"><span class="stat-label">કુલ મંજૂર ખર્ચ</span><span class="stat-value"><?= e(money($cost)) ?></span></div>
  <div class="stat"><span class="stat-label">કુલ ડિલિવરી</span><span class="stat-value"><?= e(num($deliveries)) ?></span></div>
  <div class="stat"><span class="stat-label">ડિલિવરી દીઠ ખર્ચ</span>
    <span class="stat-value"><?= $deliveries > 0 ? e(money($cost / $deliveries)) : '-' ?></span></div>
  <div class="stat"><span class="stat-label">ડ્રાઇવર</span>
    <span class="stat-value"><?= e($v['driver_name'] ?? '-') ?></span>
    <span class="stat-sub"><?= e($v['driver_mobile'] ?? '') ?></span></div>
</div>

<div class="card mb">
  <p><strong>ઉમેર્યું:</strong> <?= e(in_date($v['added_on'] ?? null)) ?>
     &nbsp; <strong>આગલી સર્વિસ:</strong> <?= vh_due_badge($v['service_due'] ?? null) ?>
     &nbsp; <strong>વીમો:</strong> <?= vh_due_badge($v['insurance_due'] ?? null) ?></p>
  <?php if (!empty($v['note'])): ?><p class="muted"><?= e($v['note']) ?></p><?php endif; ?>
  <?php if ($byKind !== []): ?>
    <div class="table-wrap mt"><table>
      <thead><tr><th>પ્રકાર</th><th class="right">મંજૂર ખર્ચ</th></tr></thead>
      <tbody>
      <?php foreach ($kinds as $k => $label): if (!isset($byKind[$k])) { continue; } ?>
        <tr><td><?= e($label) ?></td><td class="right"><?= e(money($byKind[$k])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>

<?php if (can('vehicles.add')): ?>
<div class="card mb">
  <h2>પેટ્રોલ, સર્વિસ કે રિપેર નોંધો</h2>
  <p class="muted">આ નોંધ સાથે ખર્ચની એક એન્ટ્રી આપોઆપ થાય છે, એટલે નફામાં રકમ એક જ વાર ગણાય છે. ખર્ચના પાના પર ફરી નોંધશો નહીં.</p>
  <form class="form" method="post" action="<?= e(url('vehicles')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_log">
    <input type="hidden" name="vehicle_id" value="<?= $id ?>">
    <div class="row">
      <div class="field"><label for="vl-date">તારીખ</label>
        <input class="input" id="vl-date" name="log_date" type="date" value="<?= e(today()) ?>" required></div>
      <div class="field"><label for="vl-kind">પ્રકાર</label>
        <select id="vl-kind" name="kind" required>
          <?php foreach ($kinds as $k => $label): ?>
            <option value="<?= e($k) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label for="vl-amount">રકમ ₹</label>
        <input class="input" id="vl-amount" name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" required></div>
      <div class="field"><label for="vl-mode">કઈ રીતે આપ્યા</label>
        <select id="vl-mode" name="mode_id"><option value="">પસંદ કરો</option>
          <?= options($modes, 'id', 'name_gu') ?></select></div>
    </div>
    <div class="row">
      <div class="field"><label for="vl-by">ખર્ચ કોણે કર્યો</label>
        <select id="vl-by" name="spent_by"><option value="">ડ્રાઇવર</option>
          <?= options($people, 'id', 'name') ?></select></div>
      <div class="field"><label for="vl-paidto">કોને આપ્યા</label>
        <input class="input" id="vl-paidto" name="paid_to" type="text" placeholder="પેટ્રોલ પંપ કે ગેરેજ"></div>
      <div class="field"><label for="vl-next">આગલી તારીખ (સર્વિસ કે વીમા માટે)</label>
        <input class="input" id="vl-next" name="next_due" type="date"></div>
      <div class="field"><label for="vl-note">નોંધ</label>
        <input class="input" id="vl-note" name="note" type="text"></div>
    </div>
    <button class="btn btn-primary" type="submit">નોંધ સાચવો</button>
  </form>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="vehicles">
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="field"><label for="vf-from">તારીખથી</label>
    <input class="input" id="vf-from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="vf-to">તારીખ સુધી</label>
    <input class="input" id="vf-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <div class="field"><label for="vf-kind">પ્રકાર</label>
    <select id="vf-kind" name="kind"><option value="">બધા</option>
      <?php foreach ($kinds as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('vehicles', ['id' => $id])) ?>">સાફ કરો</a>
</form>

<?php if ($logs === []): ?>
  <div class="empty">આ વાહનની કોઈ નોંધ નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>તારીખ</th><th>પ્રકાર</th><th class="right">રકમ</th><th>ખર્ચનો પ્રકાર</th><th>રીત</th>
    <th>કોણે કર્યો</th><th>નોંધ</th><th>નોંધનાર</th><th>ખર્ચની સ્થિતિ</th></tr></thead>
  <tbody>
  <?php foreach ($logs as $l): ?>
    <tr>
      <td><?= e(in_date((string)$l['log_date'])) ?></td>
      <td><?= e($kinds[(string)$l['kind']] ?? (string)$l['kind']) ?></td>
      <td class="right"><?= e(money($l['amount'])) ?></td>
      <td><?= e($l['category_name'] ?? '-') ?></td>
      <td><?= e($l['mode_name'] ?? '-') ?></td>
      <td><?= e($l['spent_name'] ?? '-') ?></td>
      <td><?= e($l['note'] ?? '') ?></td>
      <td><?= e($l['created_name'] ?? '-') ?></td>
      <td>
        <?php if ((int)($l['reversed'] ?? 0) > 0): ?><span class="badge badge-bad">ખર્ચ ઉલટાવેલો</span>
        <?php elseif ((string)($l['expense_status'] ?? '') === 'pending'): ?><span class="badge badge-warn">મંજૂરી બાકી</span>
        <?php elseif ((string)($l['expense_status'] ?? '') === 'approved'): ?><span class="badge badge-ok">મંજૂર</span>
        <?php else: ?>-<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'vehicles', array_filter(
    ['id' => $id, 'kind' => $kind, 'from' => $from, 'to' => $to],
    static fn ($x) => $x !== '' && $x !== null
)) ?>
<p class="muted mt">ખોટી નોંધ સુધારવી હોય તો ખર્ચના પાના પર એ ખર્ચ ઉલટાવો, પછી સાચી નોંધ અહીં ફરી કરો.</p>
<?php endif; ?>
    <?php
}
