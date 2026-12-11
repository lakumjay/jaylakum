<?php
// Fees: heads -> plans -> student assign -> installment due -> payment -> receipt -> reminder.
// Receipt numbers are auto and unique; a receipt is never deleted, only cancelled with a reason.
function pageFeePlans(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'installments' && ($pid = (int)($_GET['id'] ?? 0))) {
        requirePerm('fees.view');
        $plan = q1('SELECT * FROM fee_plans WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$pid, $tid]);
        if (!$plan) { flash('error', 'This fee plan was not found.'); header('Location: ?page=fee_plans'); exit; }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf(); requirePerm('fees.edit');
            $amounts = $_POST['amount'] ?? []; $dates = $_POST['due_date'] ?? [];
            $total = 0; foreach ($amounts as $a) $total += (float)$a;
            if (abs($total - (float)$plan['total_amount']) > 0.01) flash('error', 'Installment total (' . money($total) . ') must equal plan amount (' . money((float)$plan['total_amount']) . ').');
            else {
                execSql('DELETE FROM fee_plan_installments WHERE fee_plan_id=? AND tenant_id=?', [$pid, $tid]);
                $n = 0;
                foreach ($amounts as $i => $a) {
                    if ((float)$a <= 0 || empty($dates[$i])) continue;
                    execSql('INSERT INTO fee_plan_installments (tenant_id, fee_plan_id, installment_no, amount, due_date, created_by) VALUES (?,?,?,?,?,?)', [$tid, $pid, ++$n, (float)$a, $dates[$i], currentUser()['id']]);
                }
                flash('success', 'Installments saved.');
            }
            header('Location: ?page=fee_plans&action=installments&id=' . $pid); exit;
        }
        $insts = q('SELECT * FROM fee_plan_installments WHERE fee_plan_id=? AND tenant_id=? AND deleted_at IS NULL ORDER BY installment_no', [$pid, $tid]);
        renderLayout('Plan Installments', 'fee_plans', function () use ($plan, $insts) {
            echo backLink('fee_plans');
            echo '<div class="card"><h2>' . e($plan['name']) . ' — ' . money((float)$plan['total_amount']) . '</h2>
            <p class="muted">Installment amounts must add up to the plan total.</p>
            <form method="post">' . csrfField();
            $count = max((int)$plan['installments_count'], count($insts), 1);
            for ($i = 0; $i < $count; $i++) {
                $ins = $insts[$i] ?? null;
                echo '<div class="formgrid"><div class="field"><label>Installment ' . ($i + 1) . ' amount *</label><input type="number" step="0.01" name="amount[]" value="' . e((string)($ins['amount'] ?? '')) . '" required></div>
                <div class="field"><label>Due date *</label><input type="date" name="due_date[]" value="' . e((string)($ins['due_date'] ?? '')) . '" required></div></div>';
            }
            echo '<button class="btn btn-primary">Save installments</button></form></div>';
        });
        return;
    }
    crudPage([
        'table' => 'fee_plans', 'title' => 'Fee Plan', 'perm' => 'fees', 'search_cols' => ['name'], 'list_cols' => ['name', 'fee_head_id', 'total_amount', 'installments_count'],
        'fields' => [
            ['name' => 'name', 'label' => 'Plan name', 'required' => true],
            ['name' => 'fee_head_id', 'label' => 'Fee head', 'type' => 'select', 'options' => options('fee_heads')],
            ['name' => 'standard_id', 'label' => 'Standard', 'type' => 'select', 'options' => options('standards')],
            ['name' => 'total_amount', 'label' => 'Total amount (Rs)', 'type' => 'number', 'required' => true, 'validate' => fn($v) => ((float)$v <= 0) ? 'Total amount must be more than 0.' : null],
            ['name' => 'installments_count', 'label' => 'Installments count', 'type' => 'number', 'required' => true, 'default' => '1'],
        ],
        'format' => ['fee_head_id' => fn($v) => e(q1('SELECT name FROM fee_heads WHERE id=?', [$v])['name'] ?? '-')],
        'row_link' => ['label' => 'Installments', 'url' => '?page=fee_plans&action=installments&id='],
    ]);
    echo '<p class="muted">After saving a plan, set its installments with the Installments button on the plan row. Installment amounts must add up to the plan total.</p>';
}

function pageFees(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'collect' && ($fid = (int)($_GET['id'] ?? 0))) {
        requirePerm('fees.create');
        $fee = q1('SELECT sf.*, s.full_name, s.admission_no FROM student_fees sf JOIN students s ON s.id=sf.student_id WHERE sf.id=? AND sf.tenant_id=? AND sf.deleted_at IS NULL', [$fid, $tid]);
        if (!$fee) { flash('error', 'This student fee was not found. Please choose it from the list.'); header('Location: ?page=fees'); exit; }
        $pending = (float)$fee['amount'] - (float)$fee['paid_amount'] - (float)$fee['discount'] + (float)$fee['late_fee'];
        $formErrors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $amount = (float)($_POST['amount'] ?? 0);
            $mode = $_POST['mode'] ?? 'cash';
            $ref = trim((string)($_POST['reference_no'] ?? ''));
            $discount = (float)($_POST['discount'] ?? 0);
            $reason = trim((string)($_POST['discount_reason'] ?? ''));
            $errors = [];
            if ($amount <= 0) $errors[] = 'Paid amount must be more than 0.';
            if ($amount > $pending + 0.001) $errors[] = 'Paid amount cannot be more than pending amount (' . money($pending) . ').';
            if ($mode !== 'cash' && $ref === '') $errors[] = 'Reference number is required for non-cash payments.';
            if ($discount < 0 || $discount > (float)$fee['amount']) $errors[] = 'Discount must be 0 to total amount.';
            if ($discount > 0 && $reason === '') $errors[] = 'Discount reason is required.';
            if ($errors) { $formErrors = $errors; }
            else {
                $u = currentUser();
                db()->beginTransaction();
                try {
                    $receipt = nextReceiptNo($tid);
                    execSql('INSERT INTO payments (tenant_id, student_fee_id, student_id, receipt_no, amount, mode, reference_no, pay_date, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                        [$tid, $fid, $fee['student_id'], $receipt, $amount, $mode, $ref ?: null, $_POST['pay_date'] ?? date('Y-m-d'), $u['id']]);
                    $pid = (int)db()->lastInsertId();
                    $newPaid = (float)$fee['paid_amount'] + $amount;
                    $newDiscount = (float)$fee['discount'] + $discount;
                    $status = ($newPaid + $newDiscount >= (float)$fee['amount'] + (float)$fee['late_fee'] - 0.001) ? 'paid' : 'partial';
                    execSql('UPDATE student_fees SET paid_amount=?, discount=?, discount_reason=?, status=? WHERE id=?', [$newPaid, $newDiscount, $reason ?: $fee['discount_reason'], $status, $fid]);
                    db()->commit();
                    notify($tid, null, (int)$fee['student_id'], 'Fee payment received', 'Dear parent, Rs ' . number_format($amount, 2) . ' received for ' . $fee['full_name'] . ' (' . $fee['admission_no'] . '). Receipt No: ' . $receipt . '.', 'fee_payment');
                    logActivity('pay', 'fees', $fid, 'Receipt ' . $receipt . ' Rs ' . $amount);
                    flash('success', 'Payment recorded. Receipt No: ' . $receipt);
                    header('Location: ?page=payments&action=receipt&id=' . $pid); exit;
                } catch (Throwable $ex) { db()->rollBack(); flash('error', 'Payment failed: ' . $ex->getMessage()); }
            }
        }
        renderLayout('Collect Fee', 'fees', function () use ($fee, $pending, $formErrors) {
            echo backLink('fees');
            foreach ($formErrors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>';
            echo '<div class="card"><h2>Collect fee — ' . e($fee['full_name']) . ' (' . e($fee['admission_no']) . ')</h2>
            <p>Installment ' . (int)$fee['installment_no'] . ' · Total ' . money((float)$fee['amount']) . ' · Paid ' . money((float)$fee['paid_amount']) . ' · Discount ' . money((float)$fee['discount']) . ' · Late fee ' . money((float)$fee['late_fee']) . ' · <strong>Pending: ' . money($pending) . '</strong></p>
            <form method="post" class="formgrid">' . csrfField() . '
            <div class="field"><label>Amount (Rs) *</label><input type="number" step="0.01" name="amount" max="' . $pending . '" required></div>
            <div class="field"><label>Mode *</label><select name="mode"><option value="cash">Cash</option><option value="upi">UPI</option><option value="bank">Bank</option><option value="cheque">Cheque</option></select></div>
            <div class="field"><label>Reference no (required unless Cash)</label><input name="reference_no"></div>
            <div class="field"><label>Pay date *</label><input type="date" name="pay_date" value="' . date('Y-m-d') . '" required></div>
            <div class="field"><label>Discount (Rs)</label><input type="number" step="0.01" name="discount" value="0"></div>
            <div class="field"><label>Discount reason (required if discount &gt; 0)</label><input name="discount_reason"></div>
            <div class="field full"><button class="btn btn-primary">Confirm payment & generate receipt</button></div></form></div>';
        });
        return;
    }
    if ($action === 'reminders') {
        requirePerm('fees.view');
        $rows = q('SELECT sf.*, s.full_name, s.admission_no, s.parent_name, s.parent_mobile FROM student_fees sf JOIN students s ON s.id=sf.student_id WHERE sf.tenant_id=? AND sf.status IN ("pending","partial") AND sf.due_date < CURDATE() AND sf.deleted_at IS NULL ORDER BY sf.due_date', [$tid]);
        renderLayout('Fee Reminders', 'fees', function () use ($rows) {
            echo backLink('fees');
            echo '<div class="card"><h2>Overdue fee reminders (auto list)</h2><p class="muted">Installments past due date and still pending. A WhatsApp-style reminder text is logged for each parent (no real SMS sent yet).</p>';
            if (!$rows) echo emptyState('No overdue fees. Good job!');
            else {
                echo '<div class="tablewrap"><table><thead><tr><th>Student</th><th>Parent</th><th>Due date</th><th>Pending</th><th>Reminder text</th></tr></thead><tbody>';
                foreach ($rows as $r) {
                    $pend = (float)$r['amount'] - (float)$r['paid_amount'] - (float)$r['discount'] + (float)$r['late_fee'];
                    echo '<tr><td>' . e($r['full_name']) . ' (' . e($r['admission_no']) . ')</td><td>' . e($r['parent_name']) . ' · ' . e($r['parent_mobile']) . '</td><td>' . ddmmyyyy($r['due_date']) . '</td><td>' . money($pend) . '</td><td class="small">Dear ' . e($r['parent_name']) . ', fee of ' . money($pend) . ' for ' . e($r['full_name']) . ' was due on ' . ddmmyyyy($r['due_date']) . '. Please pay at the class office.</td></tr>';
                }
                echo '</tbody></table></div>';
            }
            echo '</div>';
        });
        return;
    }
    requirePerm('fees.view');
    [$from, $to] = dateRangeParams();
    $search = trim((string)($_GET['q'] ?? ''));
    // Old ?filter=overdue links keep working.
    $status = (string)($_GET['status'] ?? (($_GET['filter'] ?? '') === 'overdue' ? 'overdue' : ''));
    if (!in_array($status, ['pending', 'partial', 'paid', 'overdue'], true)) $status = '';
    $sid = (int)($_GET['student_id'] ?? 0);
    $where = 'sf.deleted_at IS NULL AND sf.tenant_id=?'; $params = [$tid];
    if ($from) { $where .= ' AND sf.due_date >= ?'; $params[] = $from; }
    if ($to) { $where .= ' AND sf.due_date <= ?'; $params[] = $to; }
    if ($status === 'overdue') { $where .= ' AND sf.status IN ("pending","partial") AND sf.due_date < ?'; $params[] = date('Y-m-d'); }
    elseif ($status) { $where .= ' AND sf.status = ?'; $params[] = $status; }
    if ($sid) { $where .= ' AND sf.student_id=?'; $params[] = $sid; }
    if ($search !== '') { $where .= ' AND (s.full_name LIKE ? OR s.admission_no LIKE ? OR fp.name LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
    $rows = q('SELECT sf.*, s.full_name, s.admission_no, fp.name AS plan_name FROM student_fees sf JOIN students s ON s.id=sf.student_id AND s.tenant_id=sf.tenant_id LEFT JOIN fee_plans fp ON fp.id=sf.fee_plan_id WHERE ' . $where . ' ORDER BY sf.due_date DESC, sf.id DESC', $params);
    $amountTotal = 0.0; $paidTotal = 0.0; $pendingTotal = 0.0;
    $exportRows = [];
    foreach ($rows as $r) {
        $pend = (float)$r['amount'] - (float)$r['paid_amount'] - (float)$r['discount'] + (float)$r['late_fee'];
        $amountTotal += (float)$r['amount']; $paidTotal += (float)$r['paid_amount']; $pendingTotal += $pend;
        $exportRows[] = [$r['full_name'], $r['admission_no'], $r['plan_name'] ?: '-', (int)$r['installment_no'], (float)$r['amount'],
            (float)$r['discount'], (float)$r['late_fee'], (float)$r['paid_amount'], $pend, ddmmyyyy($r['due_date']),
            $r['status'] === 'partial' ? 'Partially Paid' : ucfirst($r['status'])];
    }
    $range = dateRangeLabel($from, $to);
    $subtitle = 'Due dates: ' . $range . ($status ? ' · ' . ucfirst($status) : '') . ($search !== '' ? ' · Search: ' . $search : '')
        . ' · ' . count($rows) . ' instalments · Paid ' . money($paidTotal) . ' · Pending ' . money($pendingTotal);
    handleListExport('Fees', $subtitle, ['Student', 'Admission No', 'Plan', 'Instalment', 'Amount (Rs)', 'Discount (Rs)', 'Late Fee (Rs)', 'Paid (Rs)', 'Pending (Rs)', 'Due Date', 'Status'],
        $exportRows, ['Total', '', '', '', $amountTotal, '', '', $paidTotal, $pendingTotal, '', ''], 'sanket-fees');

    $keep = ['q' => $search, 'status' => $status, 'student_id' => $sid ?: ''];
    echo '<div class="pagehead"><div><h1>Fees</h1><p class="muted">Installments, due dates, collection and receipts.</p></div><div><a class="btn" href="?page=fees&action=reminders">Fee Reminders</a> <a class="btn" href="?page=fee_plans">Fee Plans</a> <a class="btn" href="?page=payments">Payments</a></div></div>';
    echo datePresetChips('fees', $keep, $from, $to);
    echo '<form class="filters filter-bar" method="get"><input type="hidden" name="page" value="fees">'
        . ($sid ? '<input type="hidden" name="student_id" value="' . $sid . '">' : '')
        . dateFilterFields($from, $to, 'Due from', 'Due to')
        . selectFilter('status', 'Status', ['' => 'All status', 'pending' => 'Pending', 'partial' => 'Partially Paid', 'paid' => 'Paid', 'overdue' => 'Overdue'], $status)
        . filterField('Search', '<input name="q" placeholder="Student, admission no or plan" value="' . e($search) . '">')
        . '<button class="btn btn-primary">Show</button><a class="btn" href="?page=fees">Clear Filter</a></form>';
    echo summaryStrip(['Due Dates' => $range, 'Instalments' => count($rows), 'Paid' => money($paidTotal), 'Pending' => money($pendingTotal)]);
    echo exportButtons('fees', array_merge($keep, ['from' => $from, 'to' => $to]));
    if (!$rows) { echo emptyState('No fees for this filter. Change the dates or clear the filter.'); return; }
    [$pageRows, $p, $pages, $totalRows] = pageSlice($rows);
    echo '<div class="tablewrap"><table><thead><tr><th>Student</th><th>Plan</th><th>Inst.</th><th>Amount</th><th>Paid</th><th>Pending</th><th>Due</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($pageRows as $r) {
        $pend = (float)$r['amount'] - (float)$r['paid_amount'] - (float)$r['discount'] + (float)$r['late_fee'];
        echo '<tr><td>' . e($r['full_name']) . '<br><span class="muted small">' . e($r['admission_no']) . '</span></td><td>' . e($r['plan_name'] ?? '-') . '</td><td>' . (int)$r['installment_no'] . '</td><td class="nowrap">' . money((float)$r['amount']) . '</td><td class="nowrap">' . money((float)$r['paid_amount']) . '</td><td class="nowrap">' . money($pend) . '</td><td class="nowrap">' . ddmmyyyy($r['due_date']) . '</td><td>' . statusBadge($r['status']) . '</td><td class="no-print">';
        if (can('fees.create') && $r['status'] !== 'paid') echo '<a class="btn btn-sm btn-primary" href="?page=fees&action=collect&id=' . (int)$r['id'] . '">Collect</a>';
        echo '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="3"><strong>Total</strong></td><td class="nowrap"><strong>' . money($amountTotal) . '</strong></td><td class="nowrap"><strong>' . money($paidTotal) . '</strong></td><td class="nowrap"><strong>' . money($pendingTotal) . '</strong></td><td colspan="3"></td></tr></tfoot></table></div>';
    echo paginationLinks('fees', array_merge($keep, ['from' => $from, 'to' => $to]), $p, $pages, $totalRows);
}


function pagePayments(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'receipt' && ($pid = (int)($_GET['id'] ?? 0))) {
        requirePerm('fees.view');
        $p = q1('SELECT p.*, s.full_name, s.admission_no, t.name AS tenant_name FROM payments p JOIN students s ON s.id=p.student_id JOIN tenants t ON t.id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.deleted_at IS NULL', [$pid, $tid]);
        if (!$p) { flash('error', 'Rasid nahi mili.'); header('Location: ?page=payments'); exit; }
        renderHead('Receipt ' . $p['receipt_no']);
        echo '<div style="max-width:560px;margin:30px auto;font-family:Inter,sans-serif">
        <div style="text-align:center;border-bottom:2px solid #172554;padding-bottom:10px"><h1 style="margin:0">' . e($p['tenant_name']) . '</h1><p class="muted">Fee Receipt</p></div>
        <table style="width:100%;margin-top:16px"><tr><td>Receipt No:</td><td><strong>' . e($p['receipt_no']) . '</strong></td><td>Date:</td><td>' . ddmmyyyy($p['pay_date']) . '</td></tr>
        <tr><td>Student:</td><td>' . e($p['full_name']) . ' (' . e($p['admission_no']) . ')</td><td>Mode:</td><td>' . e(strtoupper($p['mode'])) . '</td></tr>
        <tr><td>Reference:</td><td>' . e($p['reference_no'] ?? '-') . '</td><td>Status:</td><td>' . statusBadge($p['status']) . '</td></tr></table>
        <h2 style="text-align:right;margin-top:20px">Amount: ' . money((float)$p['amount']) . '</h2>
        <p class="muted small">This receipt cannot be deleted. Cancellation needs a reason and is recorded in the activity log.</p>
        <button class="btn btn-primary no-print" onclick="window.print()">Print receipt</button> <a class="btn no-print" href="?page=payments">Back to payments</a></div></body></html>';
        return;
    }
    if ($action === 'cancel' && ($pid = (int)($_GET['id'] ?? 0))) {
        requirePerm('fees.edit');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $reason = trim((string)($_POST['reason'] ?? ''));
            if ($reason === '') flash('error', 'Enter the cancellation reason.');
            else {
                $p = q1('SELECT * FROM payments WHERE id=? AND tenant_id=? AND status="paid"', [$pid, $tid]);
                if ($p) {
                    $fee = q1('SELECT * FROM student_fees WHERE id=?', [$p['student_fee_id']]);
                    $newPaid = max(0, (float)$fee['paid_amount'] - (float)$p['amount']);
                    $status = $newPaid <= 0 ? 'pending' : ($newPaid + (float)$fee['discount'] >= (float)$fee['amount'] + (float)$fee['late_fee'] - 0.001 ? 'paid' : 'partial');
                    db()->beginTransaction();
                    execSql('UPDATE payments SET status="cancelled", cancel_reason=? WHERE id=?', [$reason, $pid]);
                    execSql('UPDATE student_fees SET paid_amount=?, status=? WHERE id=?', [$newPaid, $status, $p['student_fee_id']]);
                    db()->commit();
                    logActivity('cancel', 'payments', $pid, 'Receipt ' . $p['receipt_no'] . ' cancelled: ' . $reason);
                    flash('success', 'Receipt cancelled with reason recorded.');
                }
            }
            header('Location: ?page=payments'); exit;
        }
        renderLayout('Cancel Receipt', 'payments', function () use ($pid) {
            echo '<div class="card"><h2>Cancel receipt</h2><p class="muted">Receipts are never deleted. Cancellation needs a reason.</p>
            <form method="post">' . csrfField() . '<div class="field"><label>Reason *</label><textarea name="reason" required></textarea></div>
            <button class="btn btn-danger">Cancel receipt</button></form></div>';
        });
        return;
    }
    requirePerm('fees.view');
    [$from, $to] = dateRangeParams();
    $search = trim((string)($_GET['q'] ?? ''));
    $mode = in_array($_GET['mode'] ?? '', ['cash', 'upi', 'bank', 'cheque'], true) ? $_GET['mode'] : '';
    $status = in_array($_GET['status'] ?? '', ['paid', 'cancelled'], true) ? $_GET['status'] : '';
    $where = 'p.tenant_id=? AND p.deleted_at IS NULL'; $params = [$tid];
    if ($from) { $where .= ' AND p.pay_date >= ?'; $params[] = $from; }
    if ($to) { $where .= ' AND p.pay_date <= ?'; $params[] = $to; }
    if ($mode) { $where .= ' AND p.mode = ?'; $params[] = $mode; }
    if ($status) { $where .= ' AND p.status = ?'; $params[] = $status; }
    if ($search !== '') { $where .= ' AND (s.full_name LIKE ? OR s.admission_no LIKE ? OR p.receipt_no LIKE ? OR p.reference_no LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%", "%$search%"); }
    $rows = q('SELECT p.*, s.full_name, s.admission_no FROM payments p JOIN students s ON s.id=p.student_id AND s.tenant_id=p.tenant_id WHERE ' . $where . ' ORDER BY p.pay_date DESC, p.id DESC', $params);
    // Cancelled receipts stay visible for audit, but never count in collection.
    $received = 0.0; foreach ($rows as $r) if ($r['status'] === 'paid') $received += (float)$r['amount'];
    $range = dateRangeLabel($from, $to);
    $subtitle = $range . ($mode ? ' · ' . strtoupper($mode) : '') . ($status ? ' · ' . ucfirst($status) : '') . ($search !== '' ? ' · Search: ' . $search : '')
        . ' · ' . count($rows) . ' receipts · Received ' . money($received) . ' (cancelled not counted)';
    handleListExport('Receipts', $subtitle, ['Date', 'Receipt No', 'Student', 'Admission No', 'Amount (Rs)', 'Mode', 'Reference No', 'Status'],
        array_map(fn($r) => [ddmmyyyy($r['pay_date']), $r['receipt_no'], $r['full_name'], $r['admission_no'], (float)$r['amount'], strtoupper($r['mode']), $r['reference_no'] ?: '', ucfirst($r['status'])], $rows),
        ['', '', 'Total received', '', $received, '', '', ''], 'sanket-receipts');

    $keep = ['q' => $search, 'mode' => $mode, 'status' => $status];
    echo '<div class="pagehead"><div><h1>Payments & Receipts</h1><p class="muted">Select dates to see collection for any period, then export the same list.</p></div></div>';
    echo datePresetChips('payments', $keep, $from, $to);
    echo '<form class="filters filter-bar" method="get"><input type="hidden" name="page" value="payments">'
        . dateFilterFields($from, $to)
        . selectFilter('mode', 'Mode', ['' => 'All modes', 'cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank', 'cheque' => 'Cheque'], $mode)
        . selectFilter('status', 'Status', ['' => 'All status', 'paid' => 'Paid', 'cancelled' => 'Cancelled'], $status)
        . filterField('Search', '<input name="q" placeholder="Student or receipt no" value="' . e($search) . '">')
        . '<button class="btn btn-primary">Show</button><a class="btn" href="?page=payments">Clear Filter</a></form>';
    echo summaryStrip(['Period' => $range, 'Receipts' => count($rows), 'Total Received' => money($received)]);
    echo exportButtons('payments', array_merge($keep, ['from' => $from, 'to' => $to]));
    if (!$rows) { echo emptyState('No receipts for this filter. Change the dates or clear the filter.'); return; }
    [$pageRows, $p, $pages, $totalRows] = pageSlice($rows);
    echo '<div class="tablewrap"><table><thead><tr><th>Receipt</th><th>Student</th><th>Amount</th><th>Mode</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($pageRows as $r) {
        echo '<tr><td class="nowrap">' . e($r['receipt_no']) . '</td><td>' . e($r['full_name']) . '</td><td class="nowrap">' . money((float)$r['amount']) . '</td><td>' . e(strtoupper($r['mode'])) . '</td><td class="nowrap">' . ddmmyyyy($r['pay_date']) . '</td><td>' . statusBadge($r['status']) . '</td><td class="no-print"><a class="btn btn-sm" href="?page=payments&action=receipt&id=' . (int)$r['id'] . '">Receipt</a> ';
        if (can('fees.edit') && $r['status'] === 'paid') echo '<a class="btn btn-sm btn-danger" href="?page=payments&action=cancel&id=' . (int)$r['id'] . '">Cancel</a>';
        echo '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="2"><strong>Total received</strong></td><td class="nowrap"><strong>' . money($received) . '</strong></td><td colspan="4"><span class="muted small">Cancelled receipts are not counted.</span></td></tr></tfoot></table></div>';
    echo paginationLinks('payments', array_merge($keep, ['from' => $from, 'to' => $to]), $p, $pages, $totalRows);
}
