<?php
// Class maintenance tickets + expenses.
function pageMaintenance(): void {
    crudPage([
        'table' => 'maintenance_tickets', 'title' => 'Maintenance Ticket', 'perm' => 'maintenance', 'search_cols' => ['item', 'issue'], 'list_cols' => ['item', 'room_id', 'priority', 'assigned_to', 'cost', 'status'],
        'fields' => [
            ['name' => 'room_id', 'label' => 'Room', 'type' => 'select', 'options' => options('rooms')],
            ['name' => 'item', 'label' => 'Item', 'required' => true],
            ['name' => 'issue', 'label' => 'Issue', 'type' => 'textarea', 'required' => true, 'full' => true],
            ['name' => 'priority', 'label' => 'Priority', 'type' => 'select', 'options' => [['id' => 'low', 'label' => 'Low'], ['id' => 'medium', 'label' => 'Medium'], ['id' => 'high', 'label' => 'High']]],
            ['name' => 'assigned_to', 'label' => 'Assigned to (staff)', 'type' => 'select', 'options' => q('SELECT id, name AS label FROM staff WHERE tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY name', [tenantId()])],
            ['name' => 'cost', 'label' => 'Cost (Rs)', 'type' => 'number', 'default' => '0', 'validate' => fn($v) => ((float)$v < 0) ? 'Cost cannot be negative.' : null],
            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => [['id' => 'open', 'label' => 'Open'], ['id' => 'inprogress', 'label' => 'In progress'], ['id' => 'closed', 'label' => 'Closed']]],
        ],
        'format' => [
            'room_id' => fn($v) => e(q1('SELECT name FROM rooms WHERE id=?', [$v])['name'] ?? '-'),
            'assigned_to' => fn($v) => e(q1('SELECT name FROM staff WHERE id=?', [$v])['name'] ?? '-'),
            'cost' => fn($v) => money((float)$v),
            'status' => fn($v) => statusBadge($v),
        ],
    ]);
}

function pageExpenses(): void {
    crudPage([
        'table' => 'expenses', 'title' => 'Expense', 'perm' => 'fees', 'search_cols' => ['title', 'category'], 'list_cols' => ['title', 'category', 'amount', 'expense_date'],
        'fields' => [
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'category', 'label' => 'Category (rent, electricity, printing...)'],
            ['name' => 'amount', 'label' => 'Amount (Rs)', 'type' => 'number', 'required' => true, 'validate' => fn($v) => ((float)$v <= 0) ? 'Amount must be more than 0.' : null],
            ['name' => 'expense_date', 'label' => 'Date', 'type' => 'date', 'required' => true],
            ['name' => 'note', 'label' => 'Note', 'type' => 'textarea', 'full' => true],
        ],
        'format' => ['amount' => fn($v) => money((float)$v)],
    ]);
}

// Salary / payroll: month -> attendance -> calculate -> bonus/deduction -> approve -> pay -> slip.
function pageSalary(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'calc' && ($sid = (int)($_GET['id'] ?? 0))) {
        requirePerm('salary.create');
        $month = $_GET['month'] ?? date('Y-m');
        $staff = q1('SELECT * FROM staff WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$sid, $tid]);
        $start = $month . '-01'; $end = date('Y-m-t', strtotime($start));
        $att = q1('SELECT COUNT(*) days, SUM(hours) hrs, SUM(status="present") present FROM staff_attendance WHERE staff_id=? AND att_date BETWEEN ? AND ? AND tenant_id=? AND deleted_at IS NULL', [$sid, $start, $end, $tid]);
        $rate = (float)$staff['rate'];
        $gross = match ($staff['salary_type']) {
            'monthly' => $rate,
            'hourly' => $rate * (float)($att['hrs'] ?? 0),
            'daily' => $rate * (int)($att['present'] ?? 0),
            'lecture' => $rate * (int)($att['present'] ?? 0),
            default => $rate,
        };
        $existing = q1('SELECT * FROM payrolls WHERE staff_id=? AND month=? AND tenant_id=? AND deleted_at IS NULL', [$sid, $month, $tid]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $bonus = (float)($_POST['bonus'] ?? 0); $ded = (float)($_POST['deduction'] ?? 0); $adv = (float)($_POST['advance'] ?? 0);
            $net = $gross + $bonus - $ded - $adv;
            if ($net < 0) flash('error', 'Salary cannot be less than zero. Please check the amount.');
            else {
                if ($existing) execSql('UPDATE payrolls SET gross=?, bonus=?, deduction=?, advance=?, net_pay=? WHERE id=?', [$gross, $bonus, $ded, $adv, $net, $existing['id']]);
                else execSql('INSERT INTO payrolls (tenant_id, staff_id, month, gross, bonus, deduction, advance, net_pay, created_by) VALUES (?,?,?,?,?,?,?,?,?)', [$tid, $sid, $month, $gross, $bonus, $ded, $adv, $net, currentUser()['id']]);
                logActivity('calculate', 'payrolls', $existing['id'] ?? (int)db()->lastInsertId(), 'Payroll ' . $month . ' for ' . $staff['name']);
                flash('success', 'Payroll calculated. Net pay: ' . money($net));
                header('Location: ?page=salary'); exit;
            }
        }
        renderLayout('Calculate Salary', 'salary', function () use ($staff, $month, $att, $gross, $existing) {
            echo backLink('salary');
            echo '<div class="card"><h2>' . e($staff['name']) . ' — ' . e($month) . '</h2>
            <p>Salary type: ' . e($staff['salary_type']) . ' · Rate ' . money((float)$staff['rate']) . ' · Present days: ' . (int)($att['present'] ?? 0) . ' · Hours: ' . e((string)($att['hrs'] ?? 0)) . '</p>
            <p><strong>Gross: ' . money($gross) . '</strong></p>
            <form method="post" class="formgrid">' . csrfField() . '
            <div class="field"><label>Bonus (Rs)</label><input type="number" step="0.01" name="bonus" value="' . e((string)($existing['bonus'] ?? 0)) . '"></div>
            <div class="field"><label>Deduction (Rs)</label><input type="number" step="0.01" name="deduction" value="' . e((string)($existing['deduction'] ?? 0)) . '"></div>
            <div class="field"><label>Advance (Rs)</label><input type="number" step="0.01" name="advance" value="' . e((string)($existing['advance'] ?? 0)) . '"></div>
            <div class="field full"><button class="btn btn-primary">Save payroll</button></div></form></div>';
        });
        return;
    }
    if ($action === 'pay' && ($pid = (int)($_GET['id'] ?? 0))) {
        requirePerm('salary.edit');
        $pr = q1('SELECT * FROM payrolls WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$pid, $tid]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $mode = $_POST['mode'] ?? 'bank';
            execSql('UPDATE payrolls SET status="paid", pay_date=?, mode=? WHERE id=?', [$_POST['pay_date'] ?? date('Y-m-d'), $mode, $pid]);
            logActivity('pay', 'payrolls', $pid, 'Salary paid: ' . money((float)$pr['net_pay']));
            flash('success', 'Salary marked as paid.');
            header('Location: ?page=salary'); exit;
        }
        renderLayout('Pay Salary', 'salary', function () use ($pr) {
            echo '<div class="card"><h2>Pay salary — ' . money((float)$pr['net_pay']) . ' (' . e($pr['month']) . ')</h2>
            <form method="post" class="formgrid">' . csrfField() . '
            <div class="field"><label>Pay date *</label><input type="date" name="pay_date" value="' . date('Y-m-d') . '" required></div>
            <div class="field"><label>Mode *</label><select name="mode"><option value="bank">Bank</option><option value="cash">Cash</option><option value="upi">UPI</option><option value="cheque">Cheque</option></select></div>
            <div class="field full"><button class="btn btn-primary">Mark as paid</button></div></form></div>';
        });
        return;
    }
    if ($action === 'slip' && ($pid = (int)($_GET['id'] ?? 0))) {
        requirePerm('salary.view');
        $pr = q1('SELECT p.*, s.name, s.staff_code, s.salary_type FROM payrolls p JOIN staff s ON s.id=p.staff_id WHERE p.id=? AND p.tenant_id=? AND p.deleted_at IS NULL', [$pid, $tid]);
        $t = q1('SELECT name FROM tenants WHERE id=?', [$tid]);
        renderHead('Salary Slip - ' . $pr['name']);
        echo '<div style="max-width:560px;margin:30px auto;font-family:Inter,sans-serif">
        <div style="text-align:center;border-bottom:2px solid #172554;padding-bottom:10px"><h1>' . e($t['name'] ?? APP_NAME) . '</h1><p>Salary Slip — ' . e($pr['month']) . '</p></div>
        <p>Staff: <strong>' . e($pr['name']) . '</strong> (' . e($pr['staff_code']) . ') · ' . e($pr['salary_type']) . '</p>
        <table style="width:100%;border-collapse:collapse"><tr><td style="padding:6px 0">Gross</td><td style="text-align:right">' . money((float)$pr['gross']) . '</td></tr>
        <tr><td style="padding:6px 0">Bonus</td><td style="text-align:right">+ ' . money((float)$pr['bonus']) . '</td></tr>
        <tr><td style="padding:6px 0">Deduction</td><td style="text-align:right">- ' . money((float)$pr['deduction']) . '</td></tr>
        <tr><td style="padding:6px 0">Advance</td><td style="text-align:right">- ' . money((float)$pr['advance']) . '</td></tr>
        <tr><td style="padding:6px 0;border-top:2px solid #172554"><strong>Net Pay</strong></td><td style="text-align:right;border-top:2px solid #172554"><strong>' . money((float)$pr['net_pay']) . '</strong></td></tr></table>
        <p>Status: ' . statusBadge($pr['status']) . ' · Pay date: ' . ddmmyyyy($pr['pay_date']) . ' · Mode: ' . e($pr['mode'] ?? '-') . '</p>
        <button class="btn btn-primary no-print" onclick="window.print()">Print slip</button></div></body></html>';
        return;
    }
    requirePerm('salary.view');
    $month = $_GET['month'] ?? date('Y-m');
    $staff = q('SELECT * FROM staff WHERE tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY name', [$tid]);
    $payrolls = [];
    foreach (q('SELECT * FROM payrolls WHERE tenant_id=? AND month=? AND deleted_at IS NULL', [$tid, $month]) as $p) $payrolls[$p['staff_id']] = $p;
    echo '<div class="pagehead"><div><h1>Staff Salary</h1><p class="muted">Month select, attendance-based calculation, bonus/deduction, approve, pay, slip.</p></div></div>';
    echo '<form class="filters" method="get"><input type="hidden" name="page" value="salary"><input type="month" name="month" value="' . e($month) . '"><button class="btn">Load month</button></form>';
    echo '<div class="tablewrap"><table><thead><tr><th>Staff</th><th>Type / Rate</th><th>Gross</th><th>Net Pay</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($staff as $s) {
        $p = $payrolls[$s['id']] ?? null;
        echo '<tr><td>' . e($s['name']) . '<br><span class="muted small">' . e($s['staff_code']) . '</span></td><td>' . e($s['salary_type']) . ' · ' . money((float)$s['rate']) . '</td><td>' . ($p ? money((float)$p['gross']) : '-') . '</td><td>' . ($p ? money((float)$p['net_pay']) : '-') . '</td><td>' . ($p ? statusBadge($p['status']) : badge('Not calculated', 'muted')) . '</td><td class="no-print">';
        if (can('salary.create')) echo '<a class="btn btn-sm" href="?page=salary&action=calc&id=' . (int)$s['id'] . '&month=' . e($month) . '">Calculate</a> ';
        if ($p) {
            if (can('salary.edit') && $p['status'] !== 'paid') echo '<a class="btn btn-sm btn-primary" href="?page=salary&action=pay&id=' . (int)$p['id'] . '">Pay</a> ';
            echo '<a class="btn btn-sm" href="?page=salary&action=slip&id=' . (int)$p['id'] . '">Slip</a>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div><p class="muted small">Paid payrolls are locked: use Calculate again only for draft/approved records.</p>';
}
