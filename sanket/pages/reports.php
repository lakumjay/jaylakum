<?php
// Reports: date / branch / std / stream / class filters, summary, CSV export + print.
function pageReports(): void {
    $tid = tenantId();
    requirePerm('reports.view');
    $type = $_GET['type'] ?? 'fees';
    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? date('Y-m-d');
    $std = (int)($_GET['std'] ?? 0);
    $batch = (int)($_GET['batch'] ?? 0);
    $branch = (int)($_GET['branch'] ?? 0);
    $stream = (int)($_GET['stream'] ?? 0);
    $rows = []; $headers = []; $summary = '';
    if ($type === 'fees') {
        $where = 'p.tenant_id=? AND p.pay_date BETWEEN ? AND ? AND p.status="paid" AND p.deleted_at IS NULL'; $params = [$tid, $from, $to];
        if ($batch) { $where .= ' AND s.batch_id=?'; $params[] = $batch; }
        if ($std) { $where .= ' AND s.standard_id=?'; $params[] = $std; }
        $rows = q('SELECT p.pay_date, p.receipt_no, s.full_name, s.admission_no, p.mode, p.amount FROM payments p JOIN students s ON s.id=p.student_id WHERE ' . $where . ' ORDER BY p.pay_date DESC', $params);
        $headers = ['Date', 'Receipt', 'Student', 'Admission No', 'Mode', 'Amount'];
        $total = array_sum(array_column($rows, 'amount'));
        $summary = 'Total collection: ' . money($total) . ' · ' . count($rows) . ' payments';
    } elseif ($type === 'attendance') {
        $where = 'a.tenant_id=? AND a.att_date BETWEEN ? AND ? AND a.deleted_at IS NULL'; $params = [$tid, $from, $to];
        if ($batch) { $where .= ' AND a.batch_id=?'; $params[] = $batch; }
        if ($std) { $where .= ' AND s.standard_id=?'; $params[] = $std; }
        $rows = q('SELECT a.att_date, s.full_name, s.admission_no, a.session, a.status FROM student_attendance a JOIN students s ON s.id=a.student_id WHERE ' . $where . ' ORDER BY a.att_date DESC', $params);
        $headers = ['Date', 'Student', 'Admission No', 'Session', 'Status'];
        $present = count(array_filter($rows, fn($r) => $r['status'] === 'present'));
        $summary = count($rows) . ' records · ' . $present . ' present (' . (count($rows) ? round($present / count($rows) * 100) : 0) . '%)';
    } elseif ($type === 'pending_fees') {
        $where = 'sf.tenant_id=? AND sf.status IN ("pending","partial") AND sf.deleted_at IS NULL'; $params = [$tid];
        if ($batch) { $where .= ' AND s.batch_id=?'; $params[] = $batch; }
        if ($std) { $where .= ' AND s.standard_id=?'; $params[] = $std; }
        $rows = q('SELECT s.full_name, s.admission_no, sf.installment_no, sf.amount, sf.paid_amount, sf.discount, sf.late_fee, sf.due_date FROM student_fees sf JOIN students s ON s.id=sf.student_id WHERE ' . $where . ' ORDER BY sf.due_date', $params);
        $headers = ['Student', 'Admission No', 'Installment', 'Amount', 'Paid', 'Discount', 'Late Fee', 'Due Date'];
        $total = 0; foreach ($rows as $r) $total += (float)$r['amount'] - (float)$r['paid_amount'] - (float)$r['discount'] + (float)$r['late_fee'];
        $summary = 'Total pending: ' . money($total) . ' · ' . count($rows) . ' installments';
    } else { // students
        $where = 's.tenant_id=? AND s.deleted_at IS NULL'; $params = [$tid];
        if ($batch) { $where .= ' AND s.batch_id=?'; $params[] = $batch; }
        if ($std) { $where .= ' AND s.standard_id=?'; $params[] = $std; }
        if ($branch) { $where .= ' AND s.branch_id=?'; $params[] = $branch; }
        if ($stream) { $where .= ' AND s.stream_id=?'; $params[] = $stream; }
        $rows = q('SELECT s.admission_no, s.full_name, s.gender, s.parent_name, s.parent_mobile, s.joining_date, s.status FROM students s WHERE ' . $where . ' ORDER BY s.full_name', $params);
        $headers = ['Admission No', 'Name', 'Gender', 'Parent', 'Parent Mobile', 'Joining Date', 'Status'];
        $summary = count($rows) . ' students';
    }
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="report-' . $type . '-' . $from . '-to-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers);
        foreach ($rows as $r) fputcsv($out, array_values($r));
        fclose($out);
        while (ob_get_level() > 0) ob_end_flush(); // flush router buffer before exit
        exit;
    }
    renderLayout('Reports', 'reports', function () use ($type, $from, $to, $std, $batch, $branch, $stream, $rows, $headers, $summary) {
        echo '<div class="pagehead"><div><h1>Reports</h1><p class="muted">' . e($summary) . '</p></div>
        <div><a class="btn" href="?page=reports&type=' . e($type) . '&from=' . e($from) . '&to=' . e($to) . '&std=' . $std . '&batch=' . $batch . '&branch=' . $branch . '&stream=' . $stream . '&export=csv">Export CSV</a> <button class="btn" onclick="window.print()">Print / PDF</button></div></div>';
        echo '<div class="card"><form method="get" class="formgrid"><input type="hidden" name="page" value="reports">
            <div class="field"><label>Report</label><select name="type">' . selectOptions([['id' => 'fees', 'label' => 'Fee Collection'], ['id' => 'attendance', 'label' => 'Student Attendance'], ['id' => 'pending_fees', 'label' => 'Pending Fees'], ['id' => 'students', 'label' => 'Students']], $type) . '</select></div>
            <div class="field"><label>From</label><input type="date" name="from" value="' . e($from) . '"></div>
            <div class="field"><label>To</label><input type="date" name="to" value="' . e($to) . '"></div>
            <div class="field"><label>Standard</label><select name="std"><option value="">All</option>' . selectOptions(options('standards'), $std) . '</select></div>
            <div class="field"><label>Batch / Class</label><select name="batch"><option value="">All</option>' . selectOptions(options('batches'), $batch) . '</select></div>
            <div class="field"><label>Branch</label><select name="branch"><option value="">All</option>' . selectOptions(options('branches'), $branch) . '</select></div>
            <div class="field"><label>Stream</label><select name="stream"><option value="">All</option>' . selectOptions(options('streams'), $stream) . '</select></div>
            <div class="field full"><button class="btn btn-primary">Run report</button></div></form></div>';
        if (!$rows) { echo emptyState('No records match these filters.'); return; }
        echo '<div class="tablewrap" style="margin-top:16px"><table><thead><tr>';
        foreach ($headers as $h) echo '<th>' . e($h) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $r) { echo '<tr>'; foreach ($r as $v) echo '<td>' . e((string)$v) . '</td>'; echo '</tr>'; }
        echo '</tbody></table></div>';
    });
}
