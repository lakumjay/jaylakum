<?php
declare(strict_types=1);

/**
 * Bills (list, view/print invoice, discount, due and promise dates,
 * payment against a bill) and payments (list, add, split entries,
 * reversal). Payments are never hard deleted; a correction is a
 * reversal entry made by the service layer.
 */

function bl_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

/** Empty string becomes null; an invalid date sets $ok to false. */
function bl_date_or_null(string $d, bool &$ok): ?string
{
    $d = trim($d);
    if ($d === '') {
        return null;
    }
    if (!bl_valid_date($d)) {
        $ok = false;
        return null;
    }
    return $d;
}

function bl_paid_expr(): string
{
    return 'COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.bill_id = b.id), 0)';
}

/**
 * Collector from a form: an existing people row, or a brand new name
 * typed in the "new person" field (created once, then it appears in
 * every dropdown).
 */
function bl_person_from_post(string $field = 'collected_by', string $newField = 'new_person'): ?int
{
    $new = trim(post($newField));
    if ($new !== '') {
        $existing = row(
            'SELECT id FROM people WHERE name = ? AND deleted_at IS NULL LIMIT 1',
            [$new]
        );
        if ($existing !== null) {
            q('UPDATE people SET active = 1 WHERE id = ?', [(int)$existing['id']]);
            return (int)$existing['id'];
        }
        $id = insert('people', ['name' => $new, 'kind' => 'collector', 'active' => 1]);
        audit('staff', 'person_add', 'person:' . $id, null, ['name' => $new, 'kind' => 'collector']);
        return $id;
    }
    $id = (int)post($field);
    if ($id <= 0) {
        return null;
    }
    $p = row('SELECT id FROM people WHERE id = ? AND deleted_at IS NULL', [$id]);
    return $p === null ? null : $id;
}

/** @return array{0:string,1:string,2:string} key, Gujarati label, badge class */
function bl_bill_status(array $b): array
{
    $paid = (float)($b['paid'] ?? 0);
    $total = (float)($b['total'] ?? 0);
    $orderStatus = (string)($b['order_status'] ?? '');
    $recognised = !empty($b['retail_sale_id']) || $orderStatus === 'delivered';
    $overdue = !empty($b['due_date']) && (string)$b['due_date'] < today() && $paid < $total;

    if ($orderStatus === 'cancelled') {
        return ['cancelled', 'રદ', 'badge-bad'];
    }
    if ($paid > $total + 0.001) {
        return ['advance', 'એડવાન્સ વધારે', 'badge-info'];
    }
    if (!$recognised) {
        return $paid > 0
            ? ['advance', 'એડવાન્સ મળી', 'badge-info']
            : ['pending', 'ડિલિવરી બાકી', 'badge-warn'];
    }
    if ($paid >= $total - 0.001) {
        return ['paid', 'ચૂકવેલ', 'badge-ok'];
    }
    if ($paid > 0) {
        return $overdue
            ? ['due', 'મુદત વીતી, અડધી ચુકવણી', 'badge-bad']
            : ['partial', 'અડધી ચુકવણી', 'badge-warn'];
    }
    return $overdue
        ? ['due', 'મુદત વીતી', 'badge-bad']
        : ['credit', 'ઉધાર', 'badge-warn'];
}

function bl_fetch_bill(int $id): ?array
{
    return row(
        'SELECT b.*, ' . bl_paid_expr() . ' AS paid,
                c.name AS customer_name, c.mobile AS customer_mobile,
                c.address AS customer_address, c.area AS customer_area,
                o.order_no, o.status AS order_status, o.order_date,
                o.delivery_date, o.delivered_at,
                du.name AS discount_by_name
           FROM bills b
           LEFT JOIN customers c ON c.id = b.customer_id
           LEFT JOIN orders o ON o.id = b.order_id
           LEFT JOIN users du ON du.id = b.discount_by
          WHERE b.id = ? AND b.deleted_at IS NULL',
        [$id]
    );
}

/**
 * Shared add-payment handling for the bill page and the payments page.
 * Always redirects (PRG).
 */
function bl_handle_add_payment(string $backPage, array $backParams, ?int $fixedBillId = null): never
{
    require_can('payments.add');

    $billId = $fixedBillId ?? ((int)post('bill_id') > 0 ? (int)post('bill_id') : null);
    $customerId = (int)post('customer_id') > 0 ? (int)post('customer_id') : null;
    $amount = (float)post('amount');
    $date = trim(post('payment_date', today()));
    $modeId = (int)post('mode_id');
    $kind = post('kind', 'normal') === 'advance' ? 'advance' : 'normal';

    $bill = null;
    if ($billId !== null) {
        $bill = bl_fetch_bill($billId);
        if ($bill === null) {
            flash('બિલ મળ્યું નથી.', 'error');
            redirect($backPage, $backParams);
        }
        if ((string)($bill['order_status'] ?? '') === 'cancelled') {
            flash('રદ થયેલા બિલ સામે ચુકવણી લઈ શકાય નહીં.', 'error');
            redirect($backPage, $backParams);
        }
        $billCustomer = !empty($bill['customer_id']) ? (int)$bill['customer_id'] : null;
        if ($customerId !== null && $billCustomer !== null && $customerId !== $billCustomer) {
            flash('પસંદ કરેલું બિલ આ ગ્રાહકનું નથી. ગ્રાહક ફરી પસંદ કરીને બિલ પસંદ કરો.', 'error');
            redirect($backPage, $backParams);
        }
        $customerId = $billCustomer ?? $customerId;
    }
    if ($customerId === null && $bill === null) {
        flash('ગ્રાહક પસંદ કરો.', 'error');
        redirect($backPage, $backParams);
    }
    if ($customerId !== null
        && row('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) === null) {
        flash('ગ્રાહક મળ્યો નથી.', 'error');
        redirect($backPage, $backParams);
    }
    if ($amount <= 0) {
        flash('રકમ શૂન્યથી વધારે હોવી જોઈએ.', 'error');
        redirect($backPage, $backParams);
    }
    if (!bl_valid_date($date)) {
        flash('તારીખ સાચી લખો.', 'error');
        redirect($backPage, $backParams);
    }
    if ($modeId <= 0 || row('SELECT id FROM payment_modes WHERE id = ?', [$modeId]) === null) {
        flash('ચુકવણીનો પ્રકાર પસંદ કરો.', 'error');
        redirect($backPage, $backParams);
    }

    $proof = null;
    try {
        $proof = upload_file('proof', 'payments');
    } catch (Throwable $ex) {
        flash('પુરાવાનો ફોટો ચડ્યો નહીં: ' . $ex->getMessage(), 'error');
        redirect($backPage, $backParams);
    }

    try {
        $id = record_payment([
            'customer_id' => $customerId,
            'bill_id' => $billId,
            'payment_date' => $date,
            'amount' => round($amount, 2),
            'mode_id' => $modeId,
            'txn_id' => trim(post('txn_id')) !== '' ? trim(post('txn_id')) : null,
            'collected_by' => bl_person_from_post(),
            'remark' => trim(post('remark')) !== '' ? trim(post('remark')) : null,
            'proof_path' => $proof,
            'kind' => $kind,
        ]);
    } catch (Throwable $ex) {
        flash('ચુકવણી નોંધાઈ નહીં: ' . $ex->getMessage(), 'error');
        redirect($backPage, $backParams);
    }

    // record_payment already wrote the activity entry.
    flash('ચુકવણી ' . money($amount) . ' નોંધાઈ ગઈ.');
    redirect($backPage, $backParams);
}

/** Mode, collector and the rest of the payment fields, shared by both forms. */
function bl_payment_fields_html(string $prefix): void
{
    $modes = rows('SELECT id, name_gu FROM payment_modes WHERE active = 1 ORDER BY sort, id');
    $people = rows('SELECT id, name FROM people WHERE active = 1 AND deleted_at IS NULL ORDER BY name');
    ?>
      <div class="row">
        <div class="field">
          <label for="<?= e($prefix) ?>-date">તારીખ</label>
          <input class="input" id="<?= e($prefix) ?>-date" name="payment_date" type="date"
                 value="<?= e(today()) ?>" required>
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-amount">રકમ ₹</label>
          <input class="input" id="<?= e($prefix) ?>-amount" name="amount" type="number"
                 step="0.01" min="0.01" inputmode="decimal" required>
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-mode">ચુકવણીનો પ્રકાર</label>
          <select id="<?= e($prefix) ?>-mode" name="mode_id" required>
            <option value="">પસંદ કરો</option>
            <?= options($modes, 'id', 'name_gu') ?>
          </select>
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-kind">પ્રકાર</label>
          <select id="<?= e($prefix) ?>-kind" name="kind">
            <option value="normal">સામાન્ય ચુકવણી</option>
            <option value="advance">એડવાન્સ</option>
          </select>
        </div>
      </div>
      <div class="row">
        <div class="field">
          <label for="<?= e($prefix) ?>-txn">ટ્રાન્ઝેક્શન નંબર (હોય તો)</label>
          <input class="input" id="<?= e($prefix) ?>-txn" name="txn_id" type="text">
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-by">પૈસા કોણે લીધા</label>
          <select id="<?= e($prefix) ?>-by" name="collected_by">
            <option value="">પસંદ કરો</option>
            <?= options($people, 'id', 'name') ?>
          </select>
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-new">નવું નામ હોય તો અહીં લખો</label>
          <input class="input" id="<?= e($prefix) ?>-new" name="new_person" type="text"
                 placeholder="નવા ઉઘરાણી કરનારનું નામ">
        </div>
      </div>
      <div class="row">
        <div class="field">
          <label for="<?= e($prefix) ?>-remark">નોંધ</label>
          <input class="input" id="<?= e($prefix) ?>-remark" name="remark" type="text">
        </div>
        <div class="field">
          <label for="<?= e($prefix) ?>-proof">પુરાવાનો ફોટો કે સ્ક્રીનશોટ</label>
          <input class="input" id="<?= e($prefix) ?>-proof" name="proof" type="file"
                 accept="image/*,application/pdf">
        </div>
      </div>
    <?php
}

function page_bills(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $id = (int)post('id');

        if ($action === 'add_payment') {
            bl_handle_add_payment('bills', ['id' => $id], $id > 0 ? $id : null);
        }

        if ($action === 'edit_discount') {
            require_can('discount.give');
            $bill = bl_fetch_bill($id);
            if ($bill === null) {
                flash('બિલ મળ્યું નથી.', 'error');
                redirect('bills');
            }
            if ((string)($bill['order_status'] ?? '') === 'cancelled') {
                flash('રદ થયેલા બિલમાં વળતર બદલી શકાય નહીં.', 'error');
                redirect('bills', ['id' => $id]);
            }
            $discount = round((float)post('discount_amount'), 2);
            $reason = trim(post('discount_reason'));
            $subtotal = (float)$bill['subtotal'];
            $paid = (float)(bill_totals($id)['paid'] ?? $bill['paid']);
            if ($reason === '') {
                flash('વળતરનું કારણ લખવું જરૂરી છે.', 'error');
                redirect('bills', ['id' => $id]);
            }
            if ($discount < 0 || $discount > $subtotal + 0.001) {
                flash('વળતર બિલની મૂળ રકમ ' . money($subtotal) . ' કરતાં વધારે ન હોઈ શકે.', 'error');
                redirect('bills', ['id' => $id]);
            }
            $newTotal = round($subtotal - $discount, 2);
            if ($newTotal < $paid - 0.001) {
                flash('આ બિલ સામે ' . money($paid) . ' મળી ચૂક્યા છે, એટલે નવી કુલ રકમ '
                    . money($newTotal) . ' રાખી શકાય નહીં. પહેલા વધારાની ચુકવણી ઉલટાવો.', 'error');
                redirect('bills', ['id' => $id]);
            }
            $me = current_user();
            $old = [
                'discount_amount' => (float)$bill['discount_amount'],
                'discount_reason' => $bill['discount_reason'],
                'total' => (float)$bill['total'],
            ];
            update_row('bills', $id, [
                'discount_amount' => $discount,
                'discount_reason' => $reason,
                'discount_by' => $me === null ? null : (int)$me['id'],
                'total' => $newTotal,
                'updated_by' => $me === null ? null : (int)$me['id'],
            ]);
            if (!empty($bill['order_id'])) {
                update_row('orders', (int)$bill['order_id'], [
                    'discount_amount' => $discount,
                    'discount_reason' => $reason,
                    'discount_by' => $me === null ? null : (int)$me['id'],
                    'updated_by' => $me === null ? null : (int)$me['id'],
                ]);
            }
            if (!empty($bill['retail_sale_id'])) {
                // Core sales read retail_sales.total, reports read the bill:
                // keep the two the same number.
                update_row('retail_sales', (int)$bill['retail_sale_id'], ['total' => $newTotal]);
            }
            audit('bills', 'discount', 'bill:' . $id . ' ' . (string)$bill['bill_no'], $old, [
                'discount_amount' => $discount, 'discount_reason' => $reason, 'total' => $newTotal,
            ]);
            flash('વળતર સાચવ્યું. નવી કુલ રકમ ' . money($newTotal) . '.');
            redirect('bills', ['id' => $id]);
        }

        if ($action === 'edit_dates') {
            require_can('bills.edit');
            $bill = bl_fetch_bill($id);
            if ($bill === null) {
                flash('બિલ મળ્યું નથી.', 'error');
                redirect('bills');
            }
            $ok = true;
            $due = bl_date_or_null(post('due_date'), $ok);
            $promise = bl_date_or_null(post('promise_date'), $ok);
            if (!$ok) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('bills', ['id' => $id]);
            }
            $me = current_user();
            update_row('bills', $id, [
                'due_date' => $due, 'promise_date' => $promise,
                'updated_by' => $me === null ? null : (int)$me['id'],
            ]);
            if (!empty($bill['order_id'])) {
                update_row('orders', (int)$bill['order_id'], [
                    'due_date' => $due, 'promise_date' => $promise,
                    'updated_by' => $me === null ? null : (int)$me['id'],
                ]);
            }
            audit('bills', 'dates', 'bill:' . $id . ' ' . (string)$bill['bill_no'],
                ['due_date' => $bill['due_date'], 'promise_date' => $bill['promise_date']],
                ['due_date' => $due, 'promise_date' => $promise]);
            flash('મુદત અને વચનની તારીખ સાચવી.');
            redirect('bills', ['id' => $id]);
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('bills');
    }

    $viewId = (int)getp('id');
    if ($viewId > 0) {
        bl_bill_view($viewId);
        return;
    }
    bl_bill_list();
}

function bl_bill_list(): void
{
    $from = bl_valid_date(getp('from')) ? getp('from') : '';
    $to = bl_valid_date(getp('to')) ? getp('to') : '';
    $customerId = (int)getp('customer_id');
    $status = getp('status');
    $search = trim(getp('q'));
    $paid = bl_paid_expr();

    $where = ['b.deleted_at IS NULL'];
    $params = [];
    if ($from !== '') {
        $where[] = 'b.bill_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'b.bill_date <= ?';
        $params[] = $to;
    }
    if ($customerId > 0) {
        $where[] = 'b.customer_id = ?';
        $params[] = $customerId;
    }
    if ($search !== '') {
        $where[] = '(b.bill_no LIKE ? OR c.name LIKE ? OR c.mobile LIKE ? OR o.order_no LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $live = "(o.status IS NULL OR o.status <> 'cancelled')";
    $recognised = "(b.retail_sale_id IS NOT NULL OR o.status = 'delivered')";
    switch ($status) {
        case 'paid':
            $where[] = "$live AND $recognised AND $paid >= b.total";
            break;
        case 'partial':
            $where[] = "$live AND $paid > 0 AND $paid < b.total";
            break;
        case 'due':
            $where[] = "$live AND $recognised AND $paid < b.total AND b.due_date IS NOT NULL AND b.due_date < ?";
            $params[] = today();
            break;
        case 'credit':
            $where[] = "$live AND $recognised AND $paid <= 0 AND b.total > 0";
            break;
        case 'advance':
            $where[] = "$live AND ($paid > b.total OR (NOT $recognised AND $paid > 0))";
            break;
        case 'pending':
            $where[] = "$live AND NOT $recognised";
            break;
        case 'cancelled':
            $where[] = "o.status = 'cancelled'";
            break;
        default:
            $status = '';
    }
    $whereSql = implode(' AND ', $where);
    $joins = 'FROM bills b
              LEFT JOIN customers c ON c.id = b.customer_id
              LEFT JOIN orders o ON o.id = b.order_id';

    $total = (int)val("SELECT COUNT(*) $joins WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $bills = rows(
        "SELECT b.*, $paid AS paid, c.name AS customer_name, c.mobile AS customer_mobile,
                o.order_no, o.status AS order_status
           $joins WHERE $whereSql
          ORDER BY b.bill_date DESC, b.id DESC
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );
    $sums = row(
        "SELECT COALESCE(SUM(b.total),0) AS total_amt,
                COALESCE(SUM($paid),0) AS paid_amt
           $joins WHERE $whereSql",
        $params
    ) ?? ['total_amt' => 0, 'paid_amt' => 0];
    $customers = rows('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
    $statuses = [
        '' => 'બધા', 'paid' => 'ચૂકવેલ', 'partial' => 'અડધી ચુકવણી',
        'due' => 'મુદત વીતી', 'credit' => 'ઉધાર', 'advance' => 'એડવાન્સ',
        'pending' => 'ડિલિવરી બાકી', 'cancelled' => 'રદ',
    ];
    ?>
<div class="page-head">
  <h1>બિલ</h1>
  <a class="btn btn-ghost" href="<?= e(url('payments')) ?>">ચુકવણીઓ</a>
</div>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="bills">
  <div class="field">
    <label for="bf-from">તારીખથી</label>
    <input class="input" id="bf-from" name="from" type="date" value="<?= e($from) ?>">
  </div>
  <div class="field">
    <label for="bf-to">તારીખ સુધી</label>
    <input class="input" id="bf-to" name="to" type="date" value="<?= e($to) ?>">
  </div>
  <div class="field">
    <label for="bf-customer">ગ્રાહક</label>
    <select id="bf-customer" name="customer_id">
      <option value="">બધા ગ્રાહક</option>
      <?= options($customers, 'id', 'name', $customerId > 0 ? $customerId : null) ?>
    </select>
  </div>
  <div class="field">
    <label for="bf-status">સ્થિતિ</label>
    <select id="bf-status" name="status">
      <?php foreach ($statuses as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="bf-q">શોધો</label>
    <input class="input" id="bf-q" name="q" type="search" value="<?= e($search) ?>"
           placeholder="બિલ નંબર, નામ કે મોબાઇલ">
  </div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('bills')) ?>">સાફ કરો</a>
</form>

<div class="cards">
  <div class="stat"><span class="stat-label">બિલ</span><span class="stat-value"><?= e(num($total)) ?></span></div>
  <div class="stat"><span class="stat-label">કુલ રકમ</span><span class="stat-value"><?= e(money($sums['total_amt'])) ?></span></div>
  <div class="stat"><span class="stat-label">મળેલી રકમ</span><span class="stat-value"><?= e(money($sums['paid_amt'])) ?></span></div>
  <div class="stat"><span class="stat-label">તફાવત</span><span class="stat-value"><?= e(money((float)$sums['total_amt'] - (float)$sums['paid_amt'])) ?></span>
    <span class="stat-sub">પસંદ કરેલા બિલ પૂરતો</span></div>
</div>

<?php if ($bills === []): ?>
  <div class="empty">આ શરતોએ કોઈ બિલ મળ્યું નથી. ઓર્ડર કે છૂટક વેચાણ થાય એટલે બિલ અહીં દેખાશે.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr>
    <th>બિલ નંબર</th><th>તારીખ</th><th>ગ્રાહક</th><th>ઓર્ડર</th>
    <th class="right">મૂળ રકમ</th><th class="right">વળતર</th><th class="right">કુલ</th>
    <th class="right">મળ્યા</th><th class="right">બાકી</th><th>મુદત</th><th>સ્થિતિ</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($bills as $b): [$key, $label, $badge] = bl_bill_status($b); ?>
    <tr>
      <td><a href="<?= e(url('bills', ['id' => (int)$b['id']])) ?>"><?= e($b['bill_no']) ?></a></td>
      <td><?= e(in_date((string)$b['bill_date'])) ?></td>
      <td><?= e($b['customer_name'] ?? 'છૂટક ગ્રાહક') ?>
        <?php if (!empty($b['customer_mobile'])): ?><br><span class="muted"><?= e($b['customer_mobile']) ?></span><?php endif; ?></td>
      <td><?= e($b['order_no'] ?? (!empty($b['retail_sale_id']) ? 'છૂટક બોટલ' : '-')) ?></td>
      <td class="right"><?= e(money($b['subtotal'])) ?></td>
      <td class="right"><?= e(money($b['discount_amount'])) ?></td>
      <td class="right"><?= e(money($b['total'])) ?></td>
      <td class="right"><?= e(money($b['paid'])) ?></td>
      <td class="right"><?= e(money(max((float)$b['total'] - (float)$b['paid'], 0))) ?></td>
      <td><?= e(in_date($b['due_date'] ?? null)) ?></td>
      <td><span class="badge <?= e($badge) ?>"><?= e($label) ?></span></td>
      <td class="right"><a class="btn btn-sm btn-ghost" href="<?= e(url('bills', ['id' => (int)$b['id']])) ?>">જુઓ</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'bills', array_filter([
    'from' => $from, 'to' => $to,
    'customer_id' => $customerId > 0 ? $customerId : '',
    'status' => $status, 'q' => $search,
], static fn ($v) => $v !== '' && $v !== null)) ?>
<?php endif; ?>
    <?php
}

function bl_bill_view(int $id): void
{
    $bill = bl_fetch_bill($id);
    if ($bill === null) {
        echo '<div class="empty">બિલ મળ્યું નથી. <a href="' . e(url('bills')) . '">બિલની યાદી</a></div>';
        return;
    }
    [$key, $label, $badge] = bl_bill_status($bill);
    $totals = bill_totals($id);
    $paid = (float)($totals['paid'] ?? $bill['paid']);
    $due = max((float)$bill['total'] - $paid, 0);
    $business = setting('business_name', '');
    $logo = setting('logo_path', '');
    $footer = setting('invoice_footer', '');

    $items = [];
    if (!empty($bill['order_id'])) {
        $items = rows(
            'SELECT oi.*, wt.name_gu AS water_name FROM order_items oi
               LEFT JOIN water_types wt ON wt.id = oi.water_type_id
              WHERE oi.order_id = ? ORDER BY oi.id',
            [(int)$bill['order_id']]
        );
    }
    $retail = !empty($bill['retail_sale_id'])
        ? row('SELECT rs.*, wt.name_gu AS water_name FROM retail_sales rs
                 LEFT JOIN water_types wt ON wt.id = rs.water_type_id WHERE rs.id = ?',
              [(int)$bill['retail_sale_id']])
        : null;
    $payments = rows(
        'SELECT p.*, pm.name_gu AS mode_name, pe.name AS collected_name, u.name AS entered_name
           FROM payments p
           JOIN payment_modes pm ON pm.id = p.mode_id
           LEFT JOIN people pe ON pe.id = p.collected_by
           LEFT JOIN users u ON u.id = p.entered_by
          WHERE p.bill_id = ? ORDER BY p.payment_date, p.id',
        [$id]
    );
    $balance = !empty($bill['customer_id']) ? customer_balance((int)$bill['customer_id']) : null;
    $kindLabels = ['normal' => 'સામાન્ય', 'advance' => 'એડવાન્સ', 'reversal' => 'ઉલટાવેલી'];
    ?>
<div class="page-head no-print">
  <h1>બિલ <?= e($bill['bill_no']) ?></h1>
  <span class="badge <?= e($badge) ?>"><?= e($label) ?></span>
  <span class="flex gap">
    <button class="btn btn-primary" type="button" onclick="window.print()">છાપો / PDF</button>
    <a class="btn btn-ghost" href="<?= e(url('bills')) ?>">બિલની યાદી</a>
  </span>
</div>

<div class="card invoice">
  <div class="flex gap">
    <?php if ($logo !== ''): ?><img src="<?= e($logo) ?>" alt="" style="max-height:64px"><?php endif; ?>
    <div>
      <h2><?= e($business !== '' ? $business : 'પાણીનો ધંધો') ?></h2>
      <p class="muted">પાણી જાર અને ફિલ્ટર પાણી</p>
    </div>
  </div>
  <div class="grid-2 mt">
    <div>
      <p><strong>ગ્રાહક:</strong>
        <?php if (!empty($bill['customer_id'])): ?>
          <a href="<?= e(url('customers', ['id' => (int)$bill['customer_id']])) ?>"><?= e($bill['customer_name'] ?? '-') ?></a>
        <?php else: ?>
          <?= e($retail['customer_name'] ?? 'છૂટક ગ્રાહક') ?>
        <?php endif; ?>
      </p>
      <?php if (!empty($bill['customer_mobile'])): ?><p><strong>મોબાઇલ:</strong> <?= e($bill['customer_mobile']) ?></p><?php endif; ?>
      <?php if (!empty($bill['customer_address']) || !empty($bill['customer_area'])): ?>
        <p><strong>સરનામું:</strong> <?= e(trim((string)($bill['customer_address'] ?? '') . ' ' . (string)($bill['customer_area'] ?? ''))) ?></p>
      <?php endif; ?>
    </div>
    <div>
      <p><strong>બિલ નંબર:</strong> <?= e($bill['bill_no']) ?></p>
      <p><strong>તારીખ:</strong> <?= e(in_date((string)$bill['bill_date'])) ?></p>
      <?php if (!empty($bill['order_no'])): ?><p><strong>ઓર્ડર નંબર:</strong> <?= e($bill['order_no']) ?></p><?php endif; ?>
      <?php if (!empty($bill['due_date'])): ?><p><strong>ચુકવણીની મુદત:</strong> <?= e(in_date((string)$bill['due_date'])) ?></p><?php endif; ?>
      <?php if (!empty($bill['promise_date'])): ?><p><strong>ગ્રાહકે કહેલી તારીખ:</strong> <?= e(in_date((string)$bill['promise_date'])) ?></p><?php endif; ?>
    </div>
  </div>

  <div class="table-wrap mt">
  <table>
    <thead><tr><th>વસ્તુ</th><th class="right">જથ્થો</th><th class="right">ભાવ</th><th class="right">રકમ</th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr>
        <td><?= e($it['item_type'] === 'capsule'
            ? 'કેપ્સ્યુલ'
            : 'પાણી જાર' . (!empty($it['water_name']) ? ' (' . $it['water_name'] . ')' : '')) ?></td>
        <td class="right"><?= e(num($it['qty'])) ?></td>
        <td class="right"><?= e(money($it['unit_price'])) ?></td>
        <td class="right"><?= e(money($it['amount'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if ($retail !== null): ?>
      <tr>
        <td>છૂટક બોટલ <?= e(num($retail['bottle_litres'], 2)) ?> લિટર
          <?= !empty($retail['water_name']) ? '(' . e($retail['water_name']) . ')' : '' ?></td>
        <td class="right"><?= e(num($retail['bottle_qty'])) ?> બોટલ</td>
        <td class="right"><?= e(money($retail['price_per_litre'])) ?> / લિટર</td>
        <td class="right"><?= e(money($retail['total'])) ?></td>
      </tr>
    <?php endif; ?>
    <?php if ($items === [] && $retail === null): ?>
      <tr><td colspan="4" class="muted">આ બિલ સાથે વસ્તુની વિગત જોડાયેલી નથી.</td></tr>
    <?php endif; ?>
    </tbody>
    <tfoot>
      <tr><td colspan="3" class="right">મૂળ રકમ</td><td class="right"><?= e(money($bill['subtotal'])) ?></td></tr>
      <?php if ((float)$bill['discount_amount'] > 0): ?>
      <tr><td colspan="3" class="right">વળતર<?= !empty($bill['discount_reason']) ? ' (' . e($bill['discount_reason']) . ')' : '' ?></td>
          <td class="right">- <?= e(money($bill['discount_amount'])) ?></td></tr>
      <?php endif; ?>
      <tr><td colspan="3" class="right"><strong>કુલ બિલ</strong></td><td class="right"><strong><?= e(money($bill['total'])) ?></strong></td></tr>
      <tr><td colspan="3" class="right">મળેલી રકમ</td><td class="right"><?= e(money($paid)) ?></td></tr>
      <tr><td colspan="3" class="right"><strong>આ બિલની બાકી</strong></td><td class="right"><strong><?= e(money($due)) ?></strong></td></tr>
      <?php if ($paid > (float)$bill['total']): ?>
      <tr><td colspan="3" class="right">વધારાની એડવાન્સ</td><td class="right"><?= e(money($paid - (float)$bill['total'])) ?></td></tr>
      <?php endif; ?>
    </tfoot>
  </table>
  </div>

  <?php if ($balance !== null): ?>
    <p class="mt"><strong>ગ્રાહકનું કુલ ખાતું:</strong>
      કુલ ખરીદી <?= e(money($balance['billed'] ?? 0)) ?>,
      કુલ મળ્યા <?= e(money($balance['paid'] ?? 0)) ?>,
      બાકી <?= e(money($balance['due'] ?? 0)) ?><?php if ((float)($balance['advance'] ?? 0) > 0): ?>,
      એડવાન્સ <?= e(money($balance['advance'])) ?><?php endif; ?>,
      ગ્રાહક પાસે જાર <?= e(num($balance['jars_held'] ?? 0)) ?>
    </p>
  <?php endif; ?>
  <?php if (!empty($bill['note'])): ?><p class="muted"><?= e($bill['note']) ?></p><?php endif; ?>
  <?php if ($footer !== ''): ?><p class="muted mt"><?= nl2br(e($footer)) ?></p><?php endif; ?>
</div>

<div class="card mt">
  <h2>આ બિલ સામે મળેલી ચુકવણીઓ</h2>
  <?php if ($payments === []): ?>
    <div class="empty">હજુ એક પણ ચુકવણી મળી નથી.</div>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>તારીખ</th><th class="right">રકમ</th><th>પ્રકાર</th><th>રીત</th>
      <th>ટ્રાન્ઝેક્શન</th><th>કોણે લીધા</th><th>કોણે નોંધ્યા</th><th>નોંધ</th><th>પુરાવો</th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr>
        <td><?= e(in_date((string)$p['payment_date'])) ?></td>
        <td class="right"><?= e(money($p['amount'])) ?></td>
        <td><?= e($kindLabels[(string)$p['kind']] ?? (string)$p['kind']) ?></td>
        <td><?= e($p['mode_name']) ?></td>
        <td><?= e($p['txn_id'] ?? '-') ?></td>
        <td><?= e($p['collected_name'] ?? '-') ?></td>
        <td><?= e($p['entered_name'] ?? '-') ?></td>
        <td><?= e($p['remark'] ?? '') ?></td>
        <td><?php if (!empty($p['proof_path'])): ?><a href="<?= e($p['proof_path']) ?>" target="_blank" rel="noopener">જુઓ</a><?php else: ?>-<?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>

<?php if ($key !== 'cancelled'): ?>
<div class="grid-2 mt no-print">
  <?php if (can('payments.add')): ?>
  <div class="card">
    <h2>ચુકવણી નોંધો</h2>
    <p class="muted">એક બિલ સામે જેટલી જોઈએ તેટલી અલગ એન્ટ્રી થઈ શકે. દાખલા તરીકે ₹1,000 ઓનલાઇન અને ₹1,000 રોકડા બે અલગ એન્ટ્રીમાં નોંધો.</p>
    <form class="form" method="post" action="<?= e(url('bills')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_payment">
      <input type="hidden" name="id" value="<?= $id ?>">
      <?php bl_payment_fields_html('bp'); ?>
      <button class="btn btn-primary" type="submit">ચુકવણી સાચવો</button>
    </form>
  </div>
  <?php endif; ?>

  <div>
  <?php if (can('discount.give')): ?>
  <div class="card mb">
    <h2>સંબંધનું વળતર</h2>
    <p class="muted">વળતર ખર્ચ ગણાતું નથી. બિલની કુલ રકમ ઘટે છે અને વળતરનો અલગ અહેવાલ મળે છે.
      <?php if (!empty($bill['discount_by_name'])): ?>હાલનું વળતર <?= e($bill['discount_by_name']) ?> એ આપ્યું હતું.<?php endif; ?></p>
    <form class="form" method="post" action="<?= e(url('bills')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_discount">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="field">
        <label for="bd-amount">વળતર ₹ (મૂળ રકમ <?= e(money($bill['subtotal'])) ?>)</label>
        <input class="input" id="bd-amount" name="discount_amount" type="number" step="0.01" min="0"
               value="<?= e(number_format((float)$bill['discount_amount'], 2, '.', '')) ?>" required>
      </div>
      <div class="field">
        <label for="bd-reason">કારણ</label>
        <input class="input" id="bd-reason" name="discount_reason" type="text"
               value="<?= e($bill['discount_reason'] ?? '') ?>" required>
      </div>
      <button class="btn btn-primary" type="submit">વળતર સાચવો</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if (can('bills.edit')): ?>
  <div class="card">
    <h2>મુદત અને વચનની તારીખ</h2>
    <form class="form" method="post" action="<?= e(url('bills')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_dates">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="row">
        <div class="field">
          <label for="bdt-due">ચુકવણીની મુદત</label>
          <input class="input" id="bdt-due" name="due_date" type="date" value="<?= e($bill['due_date'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="bdt-promise">ગ્રાહકે કહેલી તારીખ</label>
          <input class="input" id="bdt-promise" name="promise_date" type="date" value="<?= e($bill['promise_date'] ?? '') ?>">
        </div>
      </div>
      <button class="btn btn-primary" type="submit">તારીખ સાચવો</button>
    </form>
  </div>
  <?php endif; ?>
  </div>
</div>
<?php endif; ?>
    <?php
}

function page_payments(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');

        if ($action === 'add_payment') {
            $cid = (int)post('customer_id');
            bl_handle_add_payment('payments', $cid > 0 ? ['add_customer' => $cid] : []);
        }

        if ($action === 'reverse_payment') {
            require_can('payments.reverse');
            $id = (int)post('id');
            $reason = trim(post('reason'));
            $p = row('SELECT * FROM payments WHERE id = ?', [$id]);
            if ($p === null) {
                flash('ચુકવણી મળી નથી.', 'error');
                redirect('payments');
            }
            if ($reason === '') {
                flash('ઉલટાવવાનું કારણ લખવું જરૂરી છે.', 'error');
                redirect('payments');
            }
            if ((string)$p['kind'] === 'reversal' || (float)$p['amount'] <= 0) {
                flash('ઉલટાવેલી એન્ટ્રીને ફરી ઉલટાવી શકાય નહીં.', 'error');
                redirect('payments');
            }
            if (row('SELECT id FROM payments WHERE reversal_of = ?', [$id]) !== null) {
                flash('આ ચુકવણી પહેલેથી ઉલટાવેલી છે.', 'error');
                redirect('payments');
            }
            try {
                $newId = reverse_payment($id, $reason);
            } catch (Throwable $ex) {
                flash('ચુકવણી ઉલટાઈ નહીં: ' . $ex->getMessage(), 'error');
                redirect('payments');
            }
            // reverse_payment already wrote the activity entry.
            flash('ચુકવણી ઉલટાવી દીધી. મૂળ એન્ટ્રી ઇતિહાસમાં રહેશે, ભૂંસાશે નહીં.');
            redirect('payments');
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('payments');
    }

    $from = bl_valid_date(getp('from')) ? getp('from') : '';
    $to = bl_valid_date(getp('to')) ? getp('to') : '';
    $customerId = (int)getp('customer_id');
    $modeId = (int)getp('mode_id');
    $collectedBy = (int)getp('collected_by');
    $kind = in_array(getp('kind'), ['normal', 'advance', 'reversal'], true) ? getp('kind') : '';

    $where = ['1 = 1'];
    $params = [];
    if ($from !== '') {
        $where[] = 'p.payment_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'p.payment_date <= ?';
        $params[] = $to;
    }
    if ($customerId > 0) {
        $where[] = 'p.customer_id = ?';
        $params[] = $customerId;
    }
    if ($modeId > 0) {
        $where[] = 'p.mode_id = ?';
        $params[] = $modeId;
    }
    if ($collectedBy > 0) {
        $where[] = 'p.collected_by = ?';
        $params[] = $collectedBy;
    }
    if ($kind !== '') {
        $where[] = 'p.kind = ?';
        $params[] = $kind;
    }
    $whereSql = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM payments p WHERE $whereSql", $params);
    $net = (float)val("SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE $whereSql", $params);
    $pg = paginate($total, 25);
    $payments = rows(
        "SELECT p.*, c.name AS customer_name, b.bill_no, pm.name_gu AS mode_name,
                pe.name AS collected_name, u.name AS entered_name,
                (SELECT COUNT(*) FROM payments r WHERE r.reversal_of = p.id) AS reversed
           FROM payments p
           LEFT JOIN customers c ON c.id = p.customer_id
           LEFT JOIN bills b ON b.id = p.bill_id
           JOIN payment_modes pm ON pm.id = p.mode_id
           LEFT JOIN people pe ON pe.id = p.collected_by
           LEFT JOIN users u ON u.id = p.entered_by
          WHERE $whereSql
          ORDER BY p.payment_date DESC, p.id DESC
          LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'],
        $params
    );

    $customers = rows('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name');
    $modes = rows('SELECT id, name_gu FROM payment_modes ORDER BY sort, id');
    $people = rows('SELECT id, name FROM people WHERE deleted_at IS NULL ORDER BY name');
    $kindLabels = ['normal' => 'સામાન્ય', 'advance' => 'એડવાન્સ', 'reversal' => 'ઉલટાવેલી'];

    // Quick links from orders, customers and dashboard pass customer_id
    // (and bill_id); the picker on this page passes add_customer.
    $addCustomer = (int)getp('add_customer') ?: (int)getp('customer_id');
    $addBill = (int)getp('bill_id');
    $addCustomerRow = $addCustomer > 0
        ? row('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$addCustomer])
        : null;
    $openBills = [];
    if ($addCustomerRow !== null) {
        $paid = bl_paid_expr();
        foreach (rows(
            "SELECT b.id, b.bill_no, b.bill_date, b.total, $paid AS paid
               FROM bills b LEFT JOIN orders o ON o.id = b.order_id
              WHERE b.deleted_at IS NULL AND b.customer_id = ?
                AND (o.status IS NULL OR o.status <> 'cancelled')
              ORDER BY b.bill_date DESC, b.id DESC",
            [$addCustomer]
        ) as $b) {
            $due = (float)$b['total'] - (float)$b['paid'];
            if ($due > 0.001) {
                $openBills[] = [
                    'id' => (int)$b['id'],
                    'label' => $b['bill_no'] . ' - ' . in_date((string)$b['bill_date'])
                        . ' - બાકી ' . money($due),
                ];
            }
        }
    }
    ?>
<div class="page-head">
  <h1>ચુકવણીઓ</h1>
  <a class="btn btn-ghost" href="<?= e(url('udhar')) ?>">ઉધાર</a>
</div>

<?php if (can('payments.add')): ?>
<div class="card mb">
  <h2>નવી ચુકવણી</h2>
  <?php if ($addCustomerRow === null): ?>
    <p class="muted">પહેલા ગ્રાહક પસંદ કરો, પછી એનાં ખુલ્લાં બિલ જ દેખાશે. બિલ વગર એડવાન્સ પણ નોંધી શકાય.</p>
    <form class="form" method="get" action="index.php">
      <input type="hidden" name="page" value="payments">
      <div class="row">
        <div class="field">
          <label for="pa-customer">ગ્રાહક</label>
          <select id="pa-customer" name="add_customer" required>
            <option value="">પસંદ કરો</option>
            <?= options($customers, 'id', 'name') ?>
          </select>
        </div>
      </div>
      <button class="btn btn-primary" type="submit">આગળ વધો</button>
    </form>
  <?php else: $bal = customer_balance($addCustomer); ?>
    <p>
      <strong><?= e($addCustomerRow['name']) ?></strong>
      <?php if (!empty($addCustomerRow['mobile'])): ?>(<?= e($addCustomerRow['mobile']) ?>)<?php endif; ?>
      - કુલ બાકી <?= e(money($bal['due'] ?? 0)) ?><?php if ((float)($bal['advance'] ?? 0) > 0): ?>,
      એડવાન્સ <?= e(money($bal['advance'])) ?><?php endif; ?>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('payments')) ?>">ગ્રાહક બદલો</a>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('customers', ['id' => $addCustomer])) ?>">ખાતું જુઓ</a>
    </p>
    <p class="muted">રકમ બે રીતે મળી હોય તો બે અલગ એન્ટ્રી કરો. દાખલા તરીકે ₹8,000 ના બિલ સામે ₹1,000 ઓનલાઇન અને ₹1,000 રોકડા, એટલે ₹2,000 મળ્યા અને ₹6,000 બાકી.</p>
    <form class="form" method="post" action="<?= e(url('payments')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_payment">
      <input type="hidden" name="customer_id" value="<?= $addCustomer ?>">
      <div class="field">
        <label for="pa-bill">બિલ (એડવાન્સ હોય તો ખાલી રાખી શકાય)</label>
        <select id="pa-bill" name="bill_id">
          <option value="">બિલ વગર, ગ્રાહકના ખાતામાં</option>
          <?= options($openBills, 'id', 'label', $addBill > 0 ? $addBill : null) ?>
        </select>
        <?php if ($openBills === []): ?><span class="muted">આ ગ્રાહકનું કોઈ બિલ બાકી નથી, એટલે આ એડવાન્સ ગણાશે.</span><?php endif; ?>
      </div>
      <?php bl_payment_fields_html('pa'); ?>
      <button class="btn btn-primary" type="submit">ચુકવણી સાચવો</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="payments">
  <div class="field"><label for="pf2-from">તારીખથી</label>
    <input class="input" id="pf2-from" name="from" type="date" value="<?= e($from) ?>"></div>
  <div class="field"><label for="pf2-to">તારીખ સુધી</label>
    <input class="input" id="pf2-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <div class="field"><label for="pf2-customer">ગ્રાહક</label>
    <select id="pf2-customer" name="customer_id"><option value="">બધા</option>
      <?= options($customers, 'id', 'name', $customerId > 0 ? $customerId : null) ?></select></div>
  <div class="field"><label for="pf2-mode">રીત</label>
    <select id="pf2-mode" name="mode_id"><option value="">બધી</option>
      <?= options($modes, 'id', 'name_gu', $modeId > 0 ? $modeId : null) ?></select></div>
  <div class="field"><label for="pf2-by">કોણે લીધા</label>
    <select id="pf2-by" name="collected_by"><option value="">બધા</option>
      <?= options($people, 'id', 'name', $collectedBy > 0 ? $collectedBy : null) ?></select></div>
  <div class="field"><label for="pf2-kind">પ્રકાર</label>
    <select id="pf2-kind" name="kind">
      <option value="">બધા</option>
      <?php foreach ($kindLabels as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $kind === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select></div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('payments')) ?>">સાફ કરો</a>
</form>

<div class="cards">
  <div class="stat"><span class="stat-label">એન્ટ્રી</span><span class="stat-value"><?= e(num($total)) ?></span></div>
  <div class="stat"><span class="stat-label">ચોખ્ખી મળેલી રકમ</span><span class="stat-value"><?= e(money($net)) ?></span>
    <span class="stat-sub">ઉલટાવેલી એન્ટ્રી બાદ કરીને</span></div>
</div>

<?php if ($payments === []): ?>
  <div class="empty">આ શરતોએ કોઈ ચુકવણી મળી નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>તારીખ</th><th>ગ્રાહક</th><th>બિલ</th><th class="right">રકમ</th><th>રીત</th>
    <th>પ્રકાર</th><th>ટ્રાન્ઝેક્શન</th><th>કોણે લીધા</th><th>કોણે નોંધ્યા</th><th>નોંધ</th><th>પુરાવો</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($payments as $p): ?>
    <tr>
      <td><?= e(in_date((string)$p['payment_date'])) ?></td>
      <td><?php if (!empty($p['customer_id'])): ?>
            <a href="<?= e(url('customers', ['id' => (int)$p['customer_id']])) ?>"><?= e($p['customer_name'] ?? '-') ?></a>
          <?php else: ?>છૂટક<?php endif; ?></td>
      <td><?php if (!empty($p['bill_id'])): ?>
            <a href="<?= e(url('bills', ['id' => (int)$p['bill_id']])) ?>"><?= e($p['bill_no'] ?? '-') ?></a>
          <?php else: ?>ખાતામાં<?php endif; ?></td>
      <td class="right"><?= e(money($p['amount'])) ?></td>
      <td><?= e($p['mode_name']) ?></td>
      <td><span class="badge <?= (string)$p['kind'] === 'reversal' ? 'badge-bad' : ((string)$p['kind'] === 'advance' ? 'badge-info' : 'badge-ok') ?>">
            <?= e($kindLabels[(string)$p['kind']] ?? (string)$p['kind']) ?></span>
          <?php if ((int)$p['reversed'] > 0): ?><span class="badge badge-warn">ઉલટાવેલી છે</span><?php endif; ?></td>
      <td><?= e($p['txn_id'] ?? '-') ?></td>
      <td><?= e($p['collected_name'] ?? '-') ?></td>
      <td><?= e($p['entered_name'] ?? '-') ?></td>
      <td><?= e($p['remark'] ?? '') ?></td>
      <td><?php if (!empty($p['proof_path'])): ?><a href="<?= e($p['proof_path']) ?>" target="_blank" rel="noopener">જુઓ</a><?php else: ?>-<?php endif; ?></td>
      <td class="right">
        <?php if (can('payments.reverse') && (string)$p['kind'] !== 'reversal'
                  && (float)$p['amount'] > 0 && (int)$p['reversed'] === 0): ?>
        <details>
          <summary class="btn btn-sm btn-ghost">ઉલટાવો</summary>
          <form class="form mt" method="post" action="<?= e(url('payments')) ?>"
                data-confirm="આ ચુકવણી ઉલટાવવી છે? મૂળ એન્ટ્રી ભૂંસાશે નહીં, સામે ઓછી રકમની એન્ટ્રી થશે.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reverse_payment">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <div class="field">
              <label>કારણ</label>
              <input class="input" name="reason" type="text" required>
            </div>
            <button class="btn btn-sm btn-danger" type="submit">ઉલટાવો</button>
          </form>
        </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= pager_html($pg, 'payments', array_filter([
    'from' => $from, 'to' => $to,
    'customer_id' => $customerId > 0 ? $customerId : '',
    'mode_id' => $modeId > 0 ? $modeId : '',
    'collected_by' => $collectedBy > 0 ? $collectedBy : '',
    'kind' => $kind,
], static fn ($v) => $v !== '' && $v !== null)) ?>
<?php endif; ?>
    <?php
}
