<?php
declare(strict_types=1);

/**
 * Reminders: the live in-app notifications from notifications_list()
 * (deliveries, dues, low stock, service, daily closing) plus custom
 * reminders the partners add themselves, with a repeat that creates the
 * next one when the current one is marked done.
 */

/** @return array<string,string> */
function rm_kinds(): array
{
    return [
        'filter_maintenance' => 'ફિલ્ટર જાળવણી',
        'light_bill' => 'લાઇટ બિલ',
        'service' => 'રિક્ષા સર્વિસ',
        'daily_closing' => 'રોજનું હિસાબ બંધ',
        'other' => 'બીજું',
    ];
}

function rm_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

/** Next due date for a repeating reminder, always in the future. */
function rm_next_due(string $due, int $repeatDays): string
{
    $next = strtotime($due . ' +' . $repeatDays . ' days');
    $guard = 0;
    while (date('Y-m-d', (int)$next) <= today() && $guard < 1000) {
        $next = strtotime(date('Y-m-d', (int)$next) . ' +' . $repeatDays . ' days');
        $guard++;
    }
    return date('Y-m-d', (int)$next);
}

function page_reminders(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $id = (int)post('id');

        if ($action === 'save_reminder') {
            require_can($id > 0 ? 'reminders.edit' : 'reminders.add');
            $title = trim(post('title'));
            $kind = post('kind');
            $due = trim(post('due_date', today()));
            $repeat = (int)post('repeat_days');
            $vehicleId = (int)post('vehicle_id') > 0 ? (int)post('vehicle_id') : null;
            $customerId = (int)post('customer_id') > 0 ? (int)post('customer_id') : null;
            if ($title === '' || !isset(rm_kinds()[$kind])) {
                flash('શીર્ષક અને પ્રકાર જરૂરી છે.', 'error');
                redirect('reminders');
            }
            if (!rm_valid_date($due)) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('reminders');
            }
            if ($repeat < 0 || $repeat > 3650) {
                flash('ફરી યાદના દિવસ સાચા લખો.', 'error');
                redirect('reminders');
            }
            if ($vehicleId !== null
                && row('SELECT id FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$vehicleId]) === null) {
                $vehicleId = null;
            }
            if ($customerId !== null
                && row('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) === null) {
                $customerId = null;
            }
            $data = [
                'title' => $title,
                'kind' => $kind,
                'due_date' => $due,
                'repeat_days' => $repeat,
                'vehicle_id' => $vehicleId,
                'customer_id' => $customerId,
                'note' => trim(post('note')) !== '' ? trim(post('note')) : null,
            ];
            if ($id > 0) {
                $old = row('SELECT * FROM reminders WHERE id = ?', [$id]);
                if ($old === null) {
                    flash('યાદ મળી નથી.', 'error');
                    redirect('reminders');
                }
                if (post('reopen') === '1') {
                    $data['done_at'] = null;
                }
                update_row('reminders', $id, $data);
                audit('reminders', 'edit', 'reminder:' . $id, $old, $data);
                flash('યાદ સાચવી.');
            } else {
                $me = current_user();
                $data['created_by'] = $me === null ? null : (int)$me['id'];
                $newId = insert('reminders', $data);
                audit('reminders', 'add', 'reminder:' . $newId, null, $data);
                flash('યાદ ઉમેરાઈ.');
            }
            redirect('reminders');
        }

        if ($action === 'done_reminder') {
            require_can('reminders.edit');
            $r = row('SELECT * FROM reminders WHERE id = ?', [$id]);
            if ($r === null) {
                flash('યાદ મળી નથી.', 'error');
                redirect('reminders');
            }
            if (!empty($r['done_at'])) {
                flash('આ યાદ પહેલેથી પૂરી થયેલી છે.', 'error');
                redirect('reminders');
            }
            update_row('reminders', $id, ['done_at' => date('Y-m-d H:i:s')]);
            $message = 'કામ પૂરું નોંધ્યું.';
            $repeat = (int)($r['repeat_days'] ?? 0);
            if ($repeat > 0) {
                $next = rm_next_due((string)$r['due_date'], $repeat);
                $me = current_user();
                $newId = insert('reminders', [
                    'title' => (string)$r['title'],
                    'kind' => (string)$r['kind'],
                    'due_date' => $next,
                    'repeat_days' => $repeat,
                    'vehicle_id' => $r['vehicle_id'],
                    'customer_id' => $r['customer_id'],
                    'note' => $r['note'],
                    'created_by' => $me === null ? null : (int)$me['id'],
                ]);
                audit('reminders', 'repeat', 'reminder:' . $newId, null,
                    ['from' => $id, 'due_date' => $next, 'repeat_days' => $repeat]);
                $message .= ' આગલી યાદ ' . in_date($next) . ' ની બની ગઈ.';
            }
            audit('reminders', 'done', 'reminder:' . $id, ['done_at' => null],
                ['done_at' => date('Y-m-d H:i:s')]);
            flash($message);
            redirect('reminders');
        }

        if ($action === 'reopen_reminder') {
            require_can('reminders.edit');
            $r = row('SELECT * FROM reminders WHERE id = ?', [$id]);
            if ($r === null) {
                flash('યાદ મળી નથી.', 'error');
                redirect('reminders');
            }
            update_row('reminders', $id, ['done_at' => null]);
            audit('reminders', 'reopen', 'reminder:' . $id,
                ['done_at' => $r['done_at']], ['done_at' => null]);
            flash('યાદ ફરી ખુલ્લી કરી.');
            redirect('reminders');
        }

        if ($action === 'delete_reminder') {
            require_can('reminders.delete');
            $r = row('SELECT * FROM reminders WHERE id = ?', [$id]);
            if ($r === null) {
                flash('યાદ મળી નથી.', 'error');
                redirect('reminders');
            }
            q('DELETE FROM reminders WHERE id = ?', [$id]);
            audit('reminders', 'delete', 'reminder:' . $id, $r, null);
            flash('યાદ કાઢી.');
            redirect('reminders');
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('reminders');
    }

    $kinds = rm_kinds();
    $notifications = notifications_list();
    $status = in_array(getp('status'), ['open', 'done', 'all'], true) ? getp('status') : 'open';
    $kind = isset($kinds[getp('kind')]) ? getp('kind') : '';

    $where = ['1 = 1'];
    $params = [];
    if ($status === 'open') {
        $where[] = 'r.done_at IS NULL';
    } elseif ($status === 'done') {
        $where[] = 'r.done_at IS NOT NULL';
    }
    if ($kind !== '') {
        $where[] = 'r.kind = ?';
        $params[] = $kind;
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM reminders r WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $reminders = rows(
        "SELECT r.*, v.number AS vehicle_number, c.name AS customer_name, u.name AS created_name
           FROM reminders r
           LEFT JOIN vehicles v ON v.id = r.vehicle_id
           LEFT JOIN customers c ON c.id = r.customer_id
           LEFT JOIN users u ON u.id = r.created_by
          WHERE $whereSql
          ORDER BY r.done_at IS NOT NULL, r.due_date, r.id
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );
    $editId = (int)getp('edit');
    $editing = $editId > 0 ? row('SELECT * FROM reminders WHERE id = ?', [$editId]) : null;
    $vehicles = rows('SELECT id, number FROM vehicles WHERE deleted_at IS NULL ORDER BY number');
    $customers = rows('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
    $levels = [
        'bad' => 'badge-bad', 'danger' => 'badge-bad', 'error' => 'badge-bad',
        'high' => 'badge-bad', 'warn' => 'badge-warn', 'warning' => 'badge-warn',
        'medium' => 'badge-warn', 'info' => 'badge-info', 'low' => 'badge-info',
        'ok' => 'badge-ok',
    ];
    ?>
<div class="page-head"><h1>યાદ અપાવનાર</h1></div>

<div class="card mb">
  <h2>અત્યારે ધ્યાન આપવાનું</h2>
  <?php if ($notifications === []): ?>
    <div class="empty">અત્યારે કોઈ યાદ નથી. ડિલિવરી, બાકી, ઓછો સ્ટોક કે સર્વિસ આવશે એટલે અહીં દેખાશે.</div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>તારીખ</th><th>યાદ</th><th>વિગત</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($notifications as $n): ?>
      <tr>
        <td><?= e(!empty($n['date']) ? in_date(substr((string)$n['date'], 0, 10)) : '-') ?></td>
        <td><span class="badge <?= e($levels[(string)($n['level'] ?? 'info')] ?? 'badge-info') ?>">
              <?= e($n['title'] ?? '') ?></span></td>
        <td><?= e($n['detail'] ?? '') ?></td>
        <td class="right">
          <?php if (!empty($n['url'])): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e($n['url']) ?>">જુઓ</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted mt">આ યાદ હિસાબમાંથી આપોઆપ બને છે. કામ થઈ જાય એટલે યાદ જાતે જતી રહે છે.</p>
  <?php endif; ?>
</div>

<?php if (can('reminders.add') || can('reminders.edit')): ?>
<div class="card mb">
  <h2><?= $editing === null ? 'નવી યાદ' : 'યાદ સુધારો' ?></h2>
  <form class="form" method="post" action="<?= e(url('reminders')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_reminder">
    <input type="hidden" name="id" value="<?= $editing === null ? 0 : (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label for="rm-title">શું યાદ અપાવવાનું છે</label>
        <input class="input" id="rm-title" name="title" type="text" value="<?= e($editing['title'] ?? '') ?>"
               placeholder="ફિલ્ટર બદલવું, લાઇટ બિલ ભરવું" required></div>
      <div class="field"><label for="rm-kind">પ્રકાર</label>
        <select id="rm-kind" name="kind" required>
          <?php foreach ($kinds as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= (string)($editing['kind'] ?? 'other') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label for="rm-due">તારીખ</label>
        <input class="input" id="rm-due" name="due_date" type="date"
               value="<?= e($editing['due_date'] ?? today()) ?>" required></div>
      <div class="field"><label for="rm-repeat">કેટલા દિવસે ફરી (ખાલી એટલે એક જ વાર)</label>
        <input class="input" id="rm-repeat" name="repeat_days" type="number" step="1" min="0"
               value="<?= e($editing['repeat_days'] ?? '') ?>" placeholder="30"></div>
    </div>
    <div class="row">
      <div class="field"><label for="rm-vehicle">વાહન (હોય તો)</label>
        <select id="rm-vehicle" name="vehicle_id"><option value="">વાહન વગર</option>
          <?= options($vehicles, 'id', 'number', !empty($editing['vehicle_id']) ? (int)$editing['vehicle_id'] : null) ?></select></div>
      <div class="field"><label for="rm-customer">ગ્રાહક (હોય તો)</label>
        <select id="rm-customer" name="customer_id"><option value="">ગ્રાહક વગર</option>
          <?= options($customers, 'id', 'name', !empty($editing['customer_id']) ? (int)$editing['customer_id'] : null) ?></select></div>
      <div class="field"><label for="rm-note">નોંધ</label>
        <input class="input" id="rm-note" name="note" type="text" value="<?= e($editing['note'] ?? '') ?>"></div>
    </div>
    <?php if ($editing !== null && !empty($editing['done_at'])): ?>
      <div class="field"><label><input type="checkbox" name="reopen" value="1"> ફરી ખુલ્લી કરો</label></div>
    <?php endif; ?>
    <button class="btn btn-primary" type="submit">સાચવો</button>
    <?php if ($editing !== null): ?><a class="btn btn-ghost" href="<?= e(url('reminders')) ?>">રદ કરો</a><?php endif; ?>
  </form>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="reminders">
  <div class="field"><label for="rf-status">સ્થિતિ</label>
    <select id="rf-status" name="status">
      <option value="open"<?= $status === 'open' ? ' selected' : '' ?>>બાકી</option>
      <option value="done"<?= $status === 'done' ? ' selected' : '' ?>>પૂરી થયેલી</option>
      <option value="all"<?= $status === 'all' ? ' selected' : '' ?>>બધી</option>
    </select></div>
  <div class="field"><label for="rf-kind">પ્રકાર</label>
    <select id="rf-kind" name="kind"><option value="">બધા</option>
      <?php foreach ($kinds as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
</form>

<?php if ($reminders === []): ?>
  <div class="empty">આ શરતોએ કોઈ યાદ નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>તારીખ</th><th>યાદ</th><th>પ્રકાર</th><th>ફરી</th><th>વાહન</th><th>ગ્રાહક</th>
    <th>નોંધ</th><th>કોણે મૂકી</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($reminders as $r):
      $overdue = empty($r['done_at']) && (string)$r['due_date'] < today();
      $dueToday = empty($r['done_at']) && (string)$r['due_date'] === today();
  ?>
    <tr>
      <td><?= e(in_date((string)$r['due_date'])) ?></td>
      <td><?= e($r['title']) ?></td>
      <td><?= e($kinds[(string)$r['kind']] ?? (string)$r['kind']) ?></td>
      <td><?= !empty($r['repeat_days']) ? e(num($r['repeat_days'])) . ' દિવસે' : '-' ?></td>
      <td><?= e($r['vehicle_number'] ?? '-') ?></td>
      <td><?php if (!empty($r['customer_id'])): ?>
            <a href="<?= e(url('customers', ['id' => (int)$r['customer_id']])) ?>"><?= e($r['customer_name'] ?? '-') ?></a>
          <?php else: ?>-<?php endif; ?></td>
      <td><?= e($r['note'] ?? '') ?></td>
      <td><?= e($r['created_name'] ?? '-') ?></td>
      <td>
        <?php if (!empty($r['done_at'])): ?>
          <span class="badge badge-ok">પૂરી</span>
          <br><span class="muted"><?= e(in_date(substr((string)$r['done_at'], 0, 10))) ?></span>
        <?php elseif ($overdue): ?><span class="badge badge-bad">મુદત વીતી</span>
        <?php elseif ($dueToday): ?><span class="badge badge-warn">આજે</span>
        <?php else: ?><span class="badge badge-info">બાકી</span><?php endif; ?>
      </td>
      <td class="right"><span class="flex gap">
        <?php if (can('reminders.edit') && empty($r['done_at'])): ?>
          <form method="post" action="<?= e(url('reminders')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="done_reminder">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-primary" type="submit">પૂરું થયું</button>
          </form>
        <?php elseif (can('reminders.edit')): ?>
          <form method="post" action="<?= e(url('reminders')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="reopen_reminder">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-ghost" type="submit">ફરી ખોલો</button>
          </form>
        <?php endif; ?>
        <?php if (can('reminders.edit')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('reminders', ['edit' => (int)$r['id']])) ?>">સુધારો</a>
        <?php endif; ?>
        <?php if (can('reminders.delete')): ?>
          <form method="post" action="<?= e(url('reminders')) ?>" data-confirm="આ યાદ કાઢવી છે?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_reminder">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
          </form>
        <?php endif; ?>
      </span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'reminders', array_filter(
    ['status' => $status, 'kind' => $kind],
    static fn ($v) => $v !== '' && $v !== null
)) ?>
<?php endif; ?>
    <?php
}
