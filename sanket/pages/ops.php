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
    $cfg = [
        'table' => 'expenses', 'title' => 'Expense', 'perm' => 'fees', 'search_cols' => ['title', 'category'], 'list_cols' => ['title', 'category', 'amount', 'expense_date'],
        'fields' => [
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'category', 'label' => 'Category (rent, electricity, printing...)'],
            ['name' => 'amount', 'label' => 'Amount (Rs)', 'type' => 'number', 'required' => true, 'validate' => fn($v) => ((float)$v <= 0) ? 'Amount must be more than 0.' : null],
            ['name' => 'expense_date', 'label' => 'Date', 'type' => 'date', 'required' => true],
            ['name' => 'note', 'label' => 'Note', 'type' => 'textarea', 'full' => true],
        ],
        'format' => ['amount' => fn($v) => money((float)$v)],
    ];
    // Add / edit / delete keep the tested CRUD engine, with its permission,
    // CSRF and tenant checks. Only the list is custom, for filters + exports.
    if (in_array($_GET['action'] ?? 'list', ['add', 'edit', 'delete'], true)) { crudPage($cfg); return; }

    requirePerm('fees.view');
    [$tw, $tp] = tenantWhere();
    [$from, $to] = dateRangeParams();
    $search = trim((string)($_GET['q'] ?? ''));
    $category = trim((string)($_GET['category'] ?? ''));
    $where = "deleted_at IS NULL AND $tw"; $params = $tp;
    if ($from) { $where .= ' AND expense_date >= ?'; $params[] = $from; }
    if ($to) { $where .= ' AND expense_date <= ?'; $params[] = $to; }
    if ($category !== '') { $where .= ' AND category = ?'; $params[] = $category; }
    if ($search !== '') { $where .= ' AND (title LIKE ? OR category LIKE ? OR note LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
    $rows = q("SELECT * FROM expenses WHERE $where ORDER BY expense_date DESC, id DESC", $params);
    $total = 0.0; foreach ($rows as $r) $total += (float)$r['amount'];
    $range = dateRangeLabel($from, $to);
    $subtitle = $range . ($category !== '' ? ' · Category: ' . $category : '') . ($search !== '' ? ' · Search: ' . $search : '')
        . ' · ' . count($rows) . ' expense' . (count($rows) === 1 ? '' : 's') . ' · Total ' . money($total);
    handleListExport('Expenses', $subtitle, ['Date', 'Title', 'Category', 'Amount (Rs)', 'Note'],
        array_map(fn($r) => [ddmmyyyy($r['expense_date']), $r['title'], $r['category'] ?: '-', (float)$r['amount'], $r['note'] ?: ''], $rows),
        ['', 'Total', '', $total, ''], 'sanket-expenses');

    $categories = ['' => 'All categories'];
    foreach (q("SELECT DISTINCT category FROM expenses WHERE deleted_at IS NULL AND $tw AND category IS NOT NULL AND category <> '' ORDER BY category", $tp) as $c) $categories[$c['category']] = $c['category'];
    $keep = ['q' => $search, 'category' => $category];
    echo '<div class="pagehead"><div><h1>Expenses</h1><p class="muted">Select dates to see kharch for any period, then export the same list.</p></div>';
    if (can('fees.create')) echo '<a class="btn btn-primary" href="?page=expenses&action=add">+ Add Expense</a>';
    echo '</div>';
    echo datePresetChips('expenses', $keep, $from, $to);
    echo '<form class="filters filter-bar" method="get"><input type="hidden" name="page" value="expenses">'
        . dateFilterFields($from, $to)
        . selectFilter('category', 'Category', $categories, $category)
        . filterField('Search', '<input name="q" placeholder="Rent, electricity..." value="' . e($search) . '">')
        . '<button class="btn btn-primary">Show</button><a class="btn" href="?page=expenses">Clear Filter</a></form>';
    echo summaryStrip(['Period' => $range, 'Expenses' => count($rows), 'Total Kharch' => money($total)]);
    echo exportButtons('expenses', array_merge($keep, ['from' => $from, 'to' => $to]));
    if (!$rows) { echo emptyState('No expenses for this filter. Change the dates or clear the filter.'); return; }
    [$pageRows, $p, $pages, $totalRows] = pageSlice($rows);
    echo '<div class="tablewrap"><table><thead><tr><th>Title</th><th>Category</th><th>Amount</th><th>Date</th><th>Actions</th></tr></thead><tbody>';
    foreach ($pageRows as $r) {
        echo '<tr><td>' . e($r['title']) . ($r['note'] ? '<br><span class="muted small">' . e($r['note']) . '</span>' : '') . '</td><td>' . e($r['category'] ?: '-') . '</td><td class="nowrap">' . money((float)$r['amount']) . '</td><td class="nowrap">' . ddmmyyyy($r['expense_date']) . '</td><td class="no-print">';
        if (can('fees.edit')) echo '<a class="btn btn-sm" href="?page=expenses&action=edit&id=' . (int)$r['id'] . '">Edit</a> ';
        if (can('fees.delete')) echo '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete this item?\')"><input type="hidden" name="csrf" value="' . csrf() . '"><input type="hidden" name="page" value="expenses"><button class="btn btn-sm btn-danger" formaction="?page=expenses&action=delete&id=' . (int)$r['id'] . '">Delete</button></form>';
        echo '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="2"><strong>Total</strong></td><td class="nowrap"><strong>' . money($total) . '</strong></td><td colspan="2"></td></tr></tfoot></table></div>';
    echo paginationLinks('expenses', array_merge($keep, ['from' => $from, 'to' => $to]), $p, $pages, $totalRows);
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
        $att = q1('SELECT COUNT(*) days, SUM(CASE WHEN status IN ("present","halfday") THEN hours ELSE 0 END) hrs, SUM(status="present") present, SUM(status="halfday") halfday, SUM(status="absent") absent FROM staff_attendance WHERE staff_id=? AND att_date BETWEEN ? AND ? AND tenant_id=? AND deleted_at IS NULL', [$sid, $start, $end, $tid]);
        $rate = (float)$staff['rate'];
        // Existing rules kept: monthly is fixed with no automatic absent cut
        // (use Deduction if needed); stored check in/out hours drive hourly.
        $gross = match ($staff['salary_type']) {
            'hourly' => $rate * (float)($att['hrs'] ?? 0),
            'daily' => $rate * (int)($att['present'] ?? 0) + ($rate / 2) * (int)($att['halfday'] ?? 0),
            'lecture' => $rate * (int)($att['present'] ?? 0),
            default => $rate,
        };
        $breakup = match ($staff['salary_type']) {
            'hourly' => number_format((float)($att['hrs'] ?? 0), 2) . ' hours x ' . money($rate) . ' per hour',
            'daily' => (int)($att['present'] ?? 0) . ' full days x ' . money($rate) . ' + ' . (int)($att['halfday'] ?? 0) . ' half days x ' . money($rate / 2),
            'lecture' => (int)($att['present'] ?? 0) . ' present days x ' . money($rate) . ' per lecture (old setting)',
            default => 'Fixed monthly salary. Absent days are not cut automatically; use Deduction below if needed.',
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
        renderLayout('Calculate Salary', 'salary', function () use ($staff, $month, $att, $gross, $existing, $breakup) {
            echo backLink('salary');
            echo '<div class="card"><h2>' . e($staff['name']) . ' — ' . e($month) . '</h2>
            <p>Salary type: <strong>' . e(salaryTypeLabel($staff['salary_type'])) . '</strong> · ' . e(salaryRateText($staff['salary_type'], (float)$staff['rate'])) . '</p>
            <p class="muted">' . e($breakup) . ' · Present: ' . (int)($att['present'] ?? 0) . ' · Half day: ' . (int)($att['halfday'] ?? 0) . ' · Absent: ' . (int)($att['absent'] ?? 0) . ' · Hours: ' . number_format((float)($att['hrs'] ?? 0), 2) . '</p>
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
        <p>Staff: <strong>' . e($pr['name']) . '</strong> (' . e($pr['staff_code']) . ') · ' . e(salaryTypeLabel($pr['salary_type'])) . '</p>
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
    $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
    $search = trim((string)($_GET['q'] ?? ''));
    $status = in_array($_GET['status'] ?? '', ['paid', 'unpaid', 'not_calculated'], true) ? $_GET['status'] : '';
    $staff = q('SELECT * FROM staff WHERE tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY name', [$tid]);
    $payrolls = [];
    foreach (q('SELECT * FROM payrolls WHERE tenant_id=? AND month=? AND deleted_at IS NULL', [$tid, $month]) as $p) $payrolls[$p['staff_id']] = $p;
    // One filtered list drives the screen, the totals and every export.
    $list = [];
    foreach ($staff as $s) {
        $p = $payrolls[$s['id']] ?? null;
        if ($search !== '' && stripos($s['name'] . ' ' . $s['staff_code'], $search) === false) continue;
        if ($status === 'paid' && (!$p || $p['status'] !== 'paid')) continue;
        if ($status === 'unpaid' && (!$p || $p['status'] === 'paid')) continue;
        if ($status === 'not_calculated' && $p) continue;
        $list[] = [$s, $p];
    }
    $grossTotal = 0.0; $netTotal = 0.0; $paidTotal = 0.0;
    foreach ($list as [$s, $p]) if ($p) { $grossTotal += (float)$p['gross']; $netTotal += (float)$p['net_pay']; if ($p['status'] === 'paid') $paidTotal += (float)$p['net_pay']; }
    $monthLabel = date('F Y', strtotime($month . '-01'));
    $subtitle = $monthLabel . ($status ? ' · ' . ucwords(str_replace('_', ' ', $status)) : '') . ($search !== '' ? ' · Search: ' . $search : '')
        . ' · ' . count($list) . ' staff · Net salary ' . money($netTotal) . ' · Paid ' . money($paidTotal);
    handleListExport('Staff Salary', $subtitle, ['Staff', 'Code', 'Salary Type', 'Rate (Rs)', 'Gross (Rs)', 'Bonus (Rs)', 'Deduction (Rs)', 'Advance (Rs)', 'Net Pay (Rs)', 'Status', 'Pay Date', 'Mode'],
        array_map(fn($x) => [$x[0]['name'], $x[0]['staff_code'], salaryTypeLabel($x[0]['salary_type']), (float)$x[0]['rate'],
            $x[1] ? (float)$x[1]['gross'] : '', $x[1] ? (float)$x[1]['bonus'] : '', $x[1] ? (float)$x[1]['deduction'] : '',
            $x[1] ? (float)$x[1]['advance'] : '', $x[1] ? (float)$x[1]['net_pay'] : '',
            $x[1] ? ucfirst($x[1]['status']) : 'Not calculated', $x[1] && $x[1]['pay_date'] ? ddmmyyyy($x[1]['pay_date']) : '', $x[1]['mode'] ?? ''], $list),
        ['Total', '', '', '', $grossTotal, '', '', '', $netTotal, '', '', ''], 'sanket-salary-' . $month);

    echo '<div class="pagehead"><div><h1>Staff Salary</h1><p class="muted">Select the month, calculate, pay, then export the same list.</p></div></div>';
    echo '<div class="preset-row no-print">';
    foreach (['This Month' => date('Y-m'), 'Last Month' => date('Y-m', strtotime('last month'))] as $label => $m) {
        echo '<a class="chip' . ($m === $month ? ' chip-active' : '') . '" href="' . e(pageUrl('salary', ['month' => $m, 'q' => $search, 'status' => $status])) . '">' . e($label) . '</a>';
    }
    echo '</div>';
    echo '<form class="filters filter-bar" method="get"><input type="hidden" name="page" value="salary">'
        . filterField('Month', '<input type="month" name="month" value="' . e($month) . '">')
        . selectFilter('status', 'Status', ['' => 'All status', 'paid' => 'Paid', 'unpaid' => 'Calculated, not paid', 'not_calculated' => 'Not calculated'], $status)
        . filterField('Search', '<input name="q" placeholder="Teacher or staff name" value="' . e($search) . '">')
        . '<button class="btn btn-primary">Show</button><a class="btn" href="?page=salary">Clear Filter</a></form>';
    echo summaryStrip(['Month' => $monthLabel, 'Staff' => count($list), 'Net Salary' => money($netTotal), 'Paid' => money($paidTotal)]);
    echo exportButtons('salary', ['month' => $month, 'q' => $search, 'status' => $status]);
    if (!$list) { echo emptyState('No staff for this filter. Change the month or clear the filter.'); return; }
    [$pageList, $pg, $pages, $totalRows] = pageSlice($list);
    echo '<div class="tablewrap"><table><thead><tr><th>Staff</th><th>Type / Rate</th><th>Gross</th><th>Net Pay</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach ($pageList as [$s, $p]) {
        echo '<tr><td>' . e($s['name']) . '<br><span class="muted small">' . e($s['staff_code']) . '</span></td><td>' . e(salaryTypeLabel($s['salary_type'])) . '<br><span class="muted small">' . e(salaryRateText($s['salary_type'], (float)$s['rate'])) . '</span>' . '</td><td class="nowrap">' . ($p ? money((float)$p['gross']) : '-') . '</td><td class="nowrap">' . ($p ? money((float)$p['net_pay']) : '-') . '</td><td>' . ($p ? statusBadge($p['status']) : badge('Not calculated', 'muted')) . '</td><td class="no-print">';
        if (can('salary.create')) echo '<a class="btn btn-sm" href="?page=salary&action=calc&id=' . (int)$s['id'] . '&month=' . e($month) . '">Calculate</a> ';
        if ($p) {
            if (can('salary.edit') && $p['status'] !== 'paid') echo '<a class="btn btn-sm btn-primary" href="?page=salary&action=pay&id=' . (int)$p['id'] . '">Pay</a> ';
            echo '<a class="btn btn-sm" href="?page=salary&action=slip&id=' . (int)$p['id'] . '">Slip</a>';
        }
        echo '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="2"><strong>Total</strong></td><td class="nowrap"><strong>' . money($grossTotal) . '</strong></td><td class="nowrap"><strong>' . money($netTotal) . '</strong></td><td colspan="2"></td></tr></tfoot></table></div><p class="muted small">Paid payrolls are locked: use Calculate again only for draft/approved records.</p>';
    echo paginationLinks('salary', ['month' => $month, 'q' => $search, 'status' => $status], $pg, $pages, $totalRows);
}
