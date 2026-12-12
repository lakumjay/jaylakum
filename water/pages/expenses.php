<?php
declare(strict_types=1);

/**
 * Expenses: dynamic categories and payment modes, the person who spent
 * the money on every entry, receipt photo, pending approval when the
 * creator cannot approve, approval, and correction by reversal only.
 */

function ex_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

function ex_person_from_post(): ?int
{
    $new = trim(post('new_person'));
    if ($new !== '') {
        $existing = row('SELECT id FROM people WHERE name = ? AND deleted_at IS NULL LIMIT 1', [$new]);
        if ($existing !== null) {
            q('UPDATE people SET active = 1 WHERE id = ?', [(int)$existing['id']]);
            return (int)$existing['id'];
        }
        $id = insert('people', ['name' => $new, 'kind' => 'staff', 'active' => 1]);
        audit('staff', 'person_add', 'person:' . $id, null, ['name' => $new, 'kind' => 'staff']);
        return $id;
    }
    $id = (int)post('spent_by');
    if ($id <= 0) {
        return null;
    }
    return row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$id]) === null ? null : $id;
}

function page_expenses(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');

        if ($action === 'add_expense') {
            require_can('expenses.add');
            $date = trim(post('expense_date', today()));
            $categoryId = (int)post('category_id');
            $amount = round((float)post('amount'), 2);
            $modeId = (int)post('mode_id') > 0 ? (int)post('mode_id') : null;
            $vehicleId = (int)post('vehicle_id') > 0 ? (int)post('vehicle_id') : null;

            if (!ex_valid_date($date)) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('expenses');
            }
            if ($categoryId <= 0
                || row('SELECT id FROM expense_categories WHERE id = ?', [$categoryId]) === null) {
                flash('ખર્ચનો પ્રકાર પસંદ કરો. નવો પ્રકાર સેટિંગમાં ઉમેરી શકાય.', 'error');
                redirect('expenses');
            }
            if ($amount <= 0) {
                flash('રકમ શૂન્યથી વધારે હોવી જોઈએ.', 'error');
                redirect('expenses');
            }
            if ($modeId === null || row('SELECT id FROM payment_modes WHERE id = ?', [$modeId]) === null) {
                flash('ચુકવણીની રીત પસંદ કરો, રોકડ કે ઓનલાઇન, નહીં તો રોકડનો હિસાબ મળશે નહીં.', 'error');
                redirect('expenses');
            }
            if ($vehicleId !== null
                && row('SELECT id FROM vehicles WHERE id = ? AND deleted_at IS NULL', [$vehicleId]) === null) {
                flash('વાહન મળ્યું નથી.', 'error');
                redirect('expenses');
            }
            $spentBy = ex_person_from_post();
            if ($spentBy === null) {
                flash('ખર્ચ કોણે કર્યો એ પસંદ કરો અથવા નવું નામ લખો.', 'error');
                redirect('expenses');
            }
            $receipt = null;
            try {
                $receipt = upload_file('receipt', 'expenses');
            } catch (Throwable $ex) {
                flash('બિલનો ફોટો ચડ્યો નહીં: ' . $ex->getMessage(), 'error');
                redirect('expenses');
            }
            // Contract rule: approved at once only when the creator may
            // approve, otherwise the entry waits as pending. The service
            // applies the same rule; the status is passed explicitly so
            // the page and the ledger can never disagree.
            $status = can('expenses.approve') ? 'approved' : 'pending';
            try {
                $id = record_expense([
                    'expense_date' => $date,
                    'category_id' => $categoryId,
                    'amount' => $amount,
                    'mode_id' => $modeId,
                    'spent_by' => $spentBy,
                    'paid_to' => trim(post('paid_to')) !== '' ? trim(post('paid_to')) : null,
                    'vehicle_id' => $vehicleId,
                    'description' => trim(post('description')) !== '' ? trim(post('description')) : null,
                    'receipt_path' => $receipt,
                    'status' => $status,
                ]);
            } catch (Throwable $ex) {
                flash('ખર્ચ નોંધાયો નહીં: ' . $ex->getMessage(), 'error');
                redirect('expenses');
            }
            // record_expense already wrote the activity entry.
            flash($status === 'approved'
                ? 'ખર્ચ ' . money($amount) . ' નોંધાઈ ગયો.'
                : 'ખર્ચ ' . money($amount) . ' નોંધાયો છે અને મંજૂરીની રાહમાં છે. મંજૂરી મળે પછી જ નફામાં ગણાશે.');
            redirect('expenses');
        }

        if ($action === 'approve_expense') {
            require_can('expenses.approve');
            $id = (int)post('id');
            $x = row('SELECT * FROM expenses WHERE id = ?', [$id]);
            if ($x === null) {
                flash('ખર્ચ મળ્યો નથી.', 'error');
                redirect('expenses');
            }
            if ((string)$x['status'] === 'approved') {
                flash('આ ખર્ચ પહેલેથી મંજૂર છે.', 'error');
                redirect('expenses');
            }
            $me = current_user();
            update_row('expenses', $id, [
                'status' => 'approved',
                'approved_by' => $me === null ? null : (int)$me['id'],
            ]);
            audit('expenses', 'approve', 'expense:' . $id,
                ['status' => (string)$x['status']], ['status' => 'approved', 'amount' => (float)$x['amount']]);
            flash('ખર્ચ મંજૂર કર્યો. હવે નફામાં ગણાશે.');
            redirect('expenses', ['status' => 'pending']);
        }

        if ($action === 'reverse_expense') {
            if (!can('expenses.approve') && !can('expenses.delete')) {
                require_can('expenses.delete');
            }
            $id = (int)post('id');
            $reason = trim(post('reason'));
            $x = row('SELECT * FROM expenses WHERE id = ?', [$id]);
            if ($x === null) {
                flash('ખર્ચ મળ્યો નથી.', 'error');
                redirect('expenses');
            }
            if ($reason === '') {
                flash('ઉલટાવવાનું કારણ લખવું જરૂરી છે.', 'error');
                redirect('expenses');
            }
            if (!empty($x['reversal_of']) || (float)$x['amount'] <= 0) {
                flash('ઉલટાવેલી એન્ટ્રીને ફરી ઉલટાવી શકાય નહીં.', 'error');
                redirect('expenses');
            }
            if (row('SELECT id FROM expenses WHERE reversal_of = ?', [$id]) !== null) {
                flash('આ ખર્ચ પહેલેથી ઉલટાવેલો છે.', 'error');
                redirect('expenses');
            }
            try {
                $newId = reverse_expense($id, $reason);
            } catch (Throwable $ex) {
                flash('ખર્ચ ઉલટાયો નહીં: ' . $ex->getMessage(), 'error');
                redirect('expenses');
            }
            // reverse_expense already wrote the activity entry.
            flash('ખર્ચ ઉલટાવી દીધો. મૂળ એન્ટ્રી ઇતિહાસમાં રહેશે.');
            redirect('expenses');
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('expenses');
    }

    $from = ex_valid_date(getp('from')) ? getp('from') : '';
    $to = ex_valid_date(getp('to')) ? getp('to') : '';
    $categoryId = (int)getp('category_id');
    $spentBy = (int)getp('spent_by');
    $vehicleId = (int)getp('vehicle_id');
    $modeId = (int)getp('mode_id');
    $status = in_array(getp('status'), ['approved', 'pending'], true) ? getp('status') : '';

    $where = ['1 = 1'];
    $params = [];
    foreach ([
        ['x.expense_date >= ?', $from !== '' ? $from : null],
        ['x.expense_date <= ?', $to !== '' ? $to : null],
        ['x.category_id = ?', $categoryId > 0 ? $categoryId : null],
        ['x.spent_by = ?', $spentBy > 0 ? $spentBy : null],
        ['x.vehicle_id = ?', $vehicleId > 0 ? $vehicleId : null],
        ['x.mode_id = ?', $modeId > 0 ? $modeId : null],
        ['x.status = ?', $status !== '' ? $status : null],
    ] as [$clause, $value]) {
        if ($value !== null) {
            $where[] = $clause;
            $params[] = $value;
        }
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM expenses x WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $expenses = rows(
        "SELECT x.*, ec.name_gu AS category_name, pm.name_gu AS mode_name,
                pe.name AS spent_name, v.number AS vehicle_number,
                u.name AS entered_name, au.name AS approved_name,
                (SELECT COUNT(*) FROM expenses r WHERE r.reversal_of = x.id) AS reversed
           FROM expenses x
           JOIN expense_categories ec ON ec.id = x.category_id
           LEFT JOIN payment_modes pm ON pm.id = x.mode_id
           LEFT JOIN people pe ON pe.id = x.spent_by
           LEFT JOIN vehicles v ON v.id = x.vehicle_id
           LEFT JOIN users u ON u.id = x.entered_by
           LEFT JOIN users au ON au.id = x.approved_by
          WHERE $whereSql
          ORDER BY x.expense_date DESC, x.id DESC
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );
    $approvedTotal = (float)val(
        "SELECT COALESCE(SUM(x.amount),0) FROM expenses x WHERE $whereSql AND x.status = 'approved'",
        $params
    );
    $pendingTotal = (float)val(
        "SELECT COALESCE(SUM(x.amount),0) FROM expenses x WHERE $whereSql AND x.status = 'pending'",
        $params
    );
    $byCategory = rows(
        "SELECT ec.name_gu, COALESCE(SUM(x.amount),0) AS amt, COUNT(*) AS n
           FROM expenses x JOIN expense_categories ec ON ec.id = x.category_id
          WHERE $whereSql AND x.status = 'approved'
          GROUP BY ec.id, ec.name_gu ORDER BY amt DESC",
        $params
    );
    $maxCategory = 1.0;
    foreach ($byCategory as $r) {
        $maxCategory = max($maxCategory, abs((float)$r['amt']));
    }

    $categories = rows('SELECT id, name_gu FROM expense_categories WHERE active = 1 ORDER BY sort, id');
    $allCategories = rows('SELECT id, name_gu FROM expense_categories ORDER BY sort, id');
    $modes = rows('SELECT id, name_gu FROM payment_modes WHERE active = 1 ORDER BY sort, id');
    $people = rows('SELECT id, name FROM people WHERE active = 1 AND deleted_at IS NULL ORDER BY name');
    $vehicles = rows('SELECT id, number FROM vehicles WHERE deleted_at IS NULL ORDER BY number');
    ?>
<div class="page-head">
  <h1>ખર્ચ</h1>
  <a class="btn btn-ghost" href="<?= e(url('profit')) ?>">નફો અને નુકસાન</a>
</div>

<?php if (can('expenses.add')): ?>
<div class="card mb">
  <h2>નવો ખર્ચ</h2>
  <?php if ($categories === []): ?>
    <div class="empty">ખર્ચનો એક પણ પ્રકાર ચાલુ નથી. સેટિંગમાં પ્રકાર ઉમેરો.</div>
  <?php else: ?>
  <form class="form" method="post" action="<?= e(url('expenses')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_expense">
    <div class="row">
      <div class="field"><label for="ex-date">તારીખ</label>
        <input class="input" id="ex-date" name="expense_date" type="date" value="<?= e(today()) ?>" required></div>
      <div class="field"><label for="ex-category">ખર્ચનો પ્રકાર</label>
        <select id="ex-category" name="category_id" required>
          <option value="">પસંદ કરો</option><?= options($categories, 'id', 'name_gu') ?>
        </select></div>
      <div class="field"><label for="ex-amount">રકમ ₹</label>
        <input class="input" id="ex-amount" name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" required></div>
      <div class="field"><label for="ex-mode">કઈ રીતે આપ્યા</label>
        <select id="ex-mode" name="mode_id">
          <option value="">પસંદ કરો</option><?= options($modes, 'id', 'name_gu') ?>
        </select></div>
    </div>
    <div class="row">
      <div class="field"><label for="ex-by">ખર્ચ કોણે કર્યો</label>
        <select id="ex-by" name="spent_by">
          <option value="">પસંદ કરો</option><?= options($people, 'id', 'name') ?>
        </select></div>
      <div class="field"><label for="ex-new">નવું નામ હોય તો અહીં લખો</label>
        <input class="input" id="ex-new" name="new_person" type="text"></div>
      <div class="field"><label for="ex-paidto">કોણે લીધા / કોને આપ્યા</label>
        <input class="input" id="ex-paidto" name="paid_to" type="text"></div>
      <div class="field"><label for="ex-vehicle">વાહન (હોય તો)</label>
        <select id="ex-vehicle" name="vehicle_id">
          <option value="">વાહન વગર</option><?= options($vehicles, 'id', 'number') ?>
        </select></div>
    </div>
    <div class="row">
      <div class="field"><label for="ex-desc">વિગત</label>
        <input class="input" id="ex-desc" name="description" type="text"></div>
      <div class="field"><label for="ex-receipt">બિલ કે રસીદનો ફોટો</label>
        <input class="input" id="ex-receipt" name="receipt" type="file" accept="image/*,application/pdf"></div>
    </div>
    <?php if (!can('expenses.approve')): ?>
      <p class="muted">તમારી એન્ટ્રી મંજૂરીની રાહમાં જશે. મંજૂરી મળે પછી જ નફામાં ગણાશે.</p>
    <?php endif; ?>
    <button class="btn btn-primary" type="submit">ખર્ચ સાચવો</button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="expenses">
  <div class="field"><label for="xf-from">તારીખથી</label>
    <input class="input" id="xf-from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="xf-to">તારીખ સુધી</label>
    <input class="input" id="xf-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <div class="field"><label for="xf-category">પ્રકાર</label>
    <select id="xf-category" name="category_id"><option value="">બધા</option>
      <?= options($allCategories, 'id', 'name_gu', $categoryId > 0 ? $categoryId : null) ?></select></div>
  <div class="field"><label for="xf-by">કોણે કર્યો</label>
    <select id="xf-by" name="spent_by"><option value="">બધા</option>
      <?= options($people, 'id', 'name', $spentBy > 0 ? $spentBy : null) ?></select></div>
  <div class="field"><label for="xf-vehicle">વાહન</label>
    <select id="xf-vehicle" name="vehicle_id"><option value="">બધાં</option>
      <?= options($vehicles, 'id', 'number', $vehicleId > 0 ? $vehicleId : null) ?></select></div>
  <div class="field"><label for="xf-mode">રીત</label>
    <select id="xf-mode" name="mode_id"><option value="">બધી</option>
      <?= options($modes, 'id', 'name_gu', $modeId > 0 ? $modeId : null) ?></select></div>
  <div class="field"><label for="xf-status">સ્થિતિ</label>
    <select id="xf-status" name="status">
      <option value="">બધી</option>
      <option value="approved"<?= $status === 'approved' ? ' selected' : '' ?>>મંજૂર</option>
      <option value="pending"<?= $status === 'pending' ? ' selected' : '' ?>>મંજૂરી બાકી</option>
    </select></div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('expenses')) ?>">સાફ કરો</a>
</form>

<div class="cards">
  <div class="stat"><span class="stat-label">મંજૂર ખર્ચ</span><span class="stat-value"><?= e(money($approvedTotal)) ?></span>
    <span class="stat-sub">ઉલટાવેલી એન્ટ્રી બાદ કરીને</span></div>
  <div class="stat"><span class="stat-label">મંજૂરી બાકી</span><span class="stat-value"><?= e(money($pendingTotal)) ?></span></div>
  <div class="stat"><span class="stat-label">એન્ટ્રી</span><span class="stat-value"><?= e(num($total)) ?></span></div>
</div>

<?php if ($byCategory !== []): ?>
<div class="card mb">
  <h2>પ્રકાર પ્રમાણે મંજૂર ખર્ચ</h2>
  <?php foreach ($byCategory as $r): ?>
    <div class="bar-row">
      <span><?= e($r['name_gu']) ?> <span class="muted">(<?= e(num($r['n'])) ?>)</span></span>
      <span class="bar"><span class="bar-fill" style="width:<?= e(number_format(abs((float)$r['amt']) / $maxCategory * 100, 1, '.', '')) ?>%"></span></span>
      <strong><?= e(money($r['amt'])) ?></strong>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($expenses === []): ?>
  <div class="empty">આ શરતોએ કોઈ ખર્ચ મળ્યો નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>તારીખ</th><th>પ્રકાર</th><th class="right">રકમ</th><th>રીત</th><th>કોણે કર્યો</th>
    <th>કોને આપ્યા</th><th>વાહન</th><th>વિગત</th><th>નોંધનાર</th><th>સ્થિતિ</th><th>રસીદ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($expenses as $x): ?>
    <tr>
      <td><?= e(in_date((string)$x['expense_date'])) ?></td>
      <td><?= e($x['category_name']) ?></td>
      <td class="right"><?= e(money($x['amount'])) ?></td>
      <td><?= e($x['mode_name'] ?? '-') ?></td>
      <td><?= e($x['spent_name'] ?? '-') ?></td>
      <td><?= e($x['paid_to'] ?? '-') ?></td>
      <td><?= e($x['vehicle_number'] ?? '-') ?></td>
      <td><?= e($x['description'] ?? '') ?></td>
      <td><?= e($x['entered_name'] ?? '-') ?></td>
      <td>
        <?php if (!empty($x['reversal_of'])): ?><span class="badge badge-bad">ઉલટાવેલી એન્ટ્રી</span>
        <?php elseif ((string)$x['status'] === 'pending'): ?><span class="badge badge-warn">મંજૂરી બાકી</span>
        <?php else: ?><span class="badge badge-ok">મંજૂર</span><?php endif; ?>
        <?php if ((int)$x['reversed'] > 0): ?><span class="badge badge-warn">ઉલટાવેલો છે</span><?php endif; ?>
        <?php if (!empty($x['approved_name'])): ?><br><span class="muted"><?= e($x['approved_name']) ?></span><?php endif; ?>
      </td>
      <td><?php if (!empty($x['receipt_path'])): ?><a href="<?= e($x['receipt_path']) ?>" target="_blank" rel="noopener">જુઓ</a><?php else: ?>-<?php endif; ?></td>
      <td class="right">
        <span class="flex gap">
        <?php if ((string)$x['status'] === 'pending' && can('expenses.approve')): ?>
          <form method="post" action="<?= e(url('expenses')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="approve_expense">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <button class="btn btn-sm btn-primary" type="submit">મંજૂર કરો</button>
          </form>
        <?php endif; ?>
        <?php if ((can('expenses.approve') || can('expenses.delete'))
                  && empty($x['reversal_of']) && (float)$x['amount'] > 0 && (int)$x['reversed'] === 0): ?>
          <details>
            <summary class="btn btn-sm btn-ghost">ઉલટાવો</summary>
            <form class="form mt" method="post" action="<?= e(url('expenses')) ?>"
                  data-confirm="આ ખર્ચ ઉલટાવવો છે? મૂળ એન્ટ્રી ભૂંસાશે નહીં.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reverse_expense">
              <input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
              <div class="field"><label>કારણ</label><input class="input" name="reason" type="text" required></div>
              <button class="btn btn-sm btn-danger" type="submit">ઉલટાવો</button>
            </form>
          </details>
        <?php endif; ?>
        </span>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'expenses', array_filter([
    'from' => $from, 'to' => $to,
    'category_id' => $categoryId > 0 ? $categoryId : '',
    'spent_by' => $spentBy > 0 ? $spentBy : '',
    'vehicle_id' => $vehicleId > 0 ? $vehicleId : '',
    'mode_id' => $modeId > 0 ? $modeId : '',
    'status' => $status,
], static fn ($v) => $v !== '' && $v !== null)) ?>
<?php endif; ?>
    <?php
}
