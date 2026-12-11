<?php
// Role-aware dashboards. Every number below comes from the live database.
function dashStat(string $icon, string $label, string $value, string $sub, string $href): string {
    return '<a class="kpi dash-stat" href="' . e($href) . '"><span class="dash-icon">' . $icon . '</span><span class="kpi-label">' . e($label) . '</span><strong>' . e($value) . '</strong><small>' . e($sub) . '</small><span class="dash-open">Open ›</span></a>';
}
function dashQuickActions(): void {
    $actions = [
        ['✅','Mark Attendance','Present or absent, batch wise','?page=attendance','attendance.view'],
        ['💰','Take Fees','Receipt banti hai apne aap','?page=fees&action=collect','fees.view'],
        ['🎓','Add Student','New student ki details','?page=students&action=add','students.view'],
        ['📝','New Admission','Enquiry likh lo, bhoolna nahi','?page=inquiries','students.view'],
        ['📢','Add Notice','Students aur parents ke liye','?page=notices&action=add','notices.view'],
        ['📊','Reports','Fees, attendance, results','?page=reports','reports.view'],
    ];
    $out = '';
    foreach ($actions as [$icon,$label,$sub,$href,$perm]) {
        if (!can($perm)) continue;
        $out .= '<a class="quick-tile" href="' . e($href) . '"><span class="quick-icon">' . $icon . '</span><span><strong>' . e($label) . '</strong><small>' . e($sub) . '</small></span></a>';
    }
    if ($out) echo '<section class="dash-section"><h2>Roz ka kaam, ek tap me</h2><div class="quick-grid">' . $out . '</div></section>';
}
function pageDashboard(): void {
    $u = currentUser(); $tid = tenantId();
    if (isSuperAdmin()) {
        renderLayout('Platform Dashboard', 'dashboard', function () {
            $tenants = (int)(q1('SELECT COUNT(*) c FROM tenants WHERE deleted_at IS NULL')['c'] ?? 0);
            $active = (int)(q1("SELECT COUNT(*) c FROM tenants WHERE status='active' AND deleted_at IS NULL")['c'] ?? 0);
            $expiring = q('SELECT name, code, expiry_date FROM tenants WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND deleted_at IS NULL ORDER BY expiry_date');
            $rev = (float)(q1("SELECT COALESCE(SUM(amount),0) s FROM subscriptions WHERE status='active' AND deleted_at IS NULL")['s'] ?? 0);
            echo '<div class="grid kpis">' . kpi('Tuition Classes', (string)$tenants, $active . ' active') . kpi('Subscription Revenue', money($rev), 'active plans') . kpi('Expiring in 30 days', (string)count($expiring), 'renewal needed') . '</div>';
            echo '<div class="grid cards"><div class="card"><h2>Classes expiring soon</h2>';
            if (!$expiring) echo emptyState('No class expires in the next 30 days.');
            else { echo '<div class="tablewrap"><table><thead><tr><th>Class</th><th>Code</th><th>Expiry</th></tr></thead><tbody>';
                foreach ($expiring as $t) echo '<tr><td>' . e($t['name']) . '</td><td>' . e($t['code']) . '</td><td>' . ddmmyyyy($t['expiry_date']) . '</td></tr>';
                echo '</tbody></table></div>'; }
            echo '</div><div class="card"><h2>Quick actions</h2><p><a class="btn btn-primary" href="?page=tenants&action=add">+ Register new class</a> <a class="btn" href="?page=plans&action=add">+ New plan</a> <a class="btn" href="?page=logs">Activity logs</a></p><p class="muted small">Platform login uses class code <strong>platform</strong>.</p></div></div>';
        });
        return;
    }
    $role = $u['role_slug'];
    renderLayout('Dashboard', 'dashboard', function () use ($tid, $role, $u) {
        $today = date('Y-m-d');
        $students = (int)(q1('SELECT COUNT(*) c FROM students WHERE tenant_id=? AND status="active" AND deleted_at IS NULL', [$tid])['c'] ?? 0);
        $att = q1('SELECT COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE tenant_id=? AND att_date=? AND deleted_at IS NULL', [$tid, $today]);
        $collToday = (float)(q1('SELECT COALESCE(SUM(amount),0) s FROM payments WHERE tenant_id=? AND pay_date=? AND status="paid" AND deleted_at IS NULL', [$tid, $today])['s'] ?? 0);
        $pending = (float)(q1('SELECT COALESCE(SUM(amount - paid_amount - discount + late_fee),0) s FROM student_fees WHERE tenant_id=? AND status IN ("pending","partial") AND deleted_at IS NULL', [$tid])['s'] ?? 0);
        $overdue = (int)(q1('SELECT COUNT(*) c FROM student_fees WHERE tenant_id=? AND status IN ("pending","partial") AND due_date < CURDATE() AND deleted_at IS NULL', [$tid])['c'] ?? 0);
        $notices = q('SELECT title, publish_date FROM notices WHERE tenant_id=? AND deleted_at IS NULL ORDER BY publish_date DESC LIMIT 5', [$tid]);
        $attMarked = (int)($att['c'] ?? 0); $attPresent = (int)($att['p'] ?? 0);
        $attTodayPct = $attMarked ? (int)round($attPresent / $attMarked * 100) : 0;
        echo '<section class="dash-hero"><div><span class="dash-date">' . e(date('l, d F Y')) . '</span><h1>Namaste, ' . e($u['name'] ?? '') . '</h1><p>Aaj <strong>' . $attPresent . ' students present</strong> hain, <strong>' . money($collToday) . '</strong> fees aayi hai, aur <strong>' . $overdue . ' fee installments</strong> late hain. Sab number aapke asal data se hain.</p></div><div class="dash-ring" style="--pct:' . $attTodayPct . '"><strong>' . $attTodayPct . '%</strong><span>aaj attendance</span></div></section>';
        if (!in_array($role, ['student','parent'], true)) dashQuickActions();
        if ($role === 'teacher') {
            echo '<div class="grid kpis">' . kpi('My Students', (string)$students) . kpi("Today's Attendance", ($att['p'] ?? 0) . ' / ' . ($att['c'] ?? 0) . ' present') . kpi('Notices', (string)count($notices)) . '</div>';
        } elseif ($role === 'accountant') {
            echo '<div class="grid kpis">' . kpi("Today's Collection", money($collToday)) . kpi('Pending Fees', money($pending), $overdue . ' overdue installments') . kpi('Total Students', (string)$students) . '</div>';
        } elseif (in_array($role, ['student', 'parent'], true)) {
            $sid = null;
            if ($role === 'student') $sid = (int)(q1('SELECT id FROM students WHERE user_id=? AND tenant_id=?', [$u['id'], $tid])['id'] ?? 0);
            else $sid = (int)(q1('SELECT student_id FROM guardians WHERE user_id=? AND tenant_id=?', [$u['id'], $tid])['student_id'] ?? 0);
            $due = $sid ? (float)(q1('SELECT COALESCE(SUM(amount - paid_amount - discount + late_fee),0) s FROM student_fees WHERE tenant_id=? AND student_id=? AND status IN ("pending","partial") AND deleted_at IS NULL', [$tid, $sid])['s'] ?? 0) : 0;
            $attPct = $sid ? q1('SELECT COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE tenant_id=? AND student_id=? AND deleted_at IS NULL', [$tid, $sid]) : ['c' => 0, 'p' => 0];
            $pct = ($attPct['c'] ?? 0) ? round(($attPct['p'] / $attPct['c']) * 100) : 0;
            echo '<div class="grid kpis">' . kpi('My Attendance', $pct . '%', ($attPct['p'] ?? 0) . ' of ' . ($attPct['c'] ?? 0) . ' days present') . kpi('Fees Due', money($due)) . kpi('Notices', (string)count($notices)) . '</div>';
        } else {
            $newInquiries = (int)(q1('SELECT COUNT(*) c FROM inquiries WHERE tenant_id=? AND status IN ("new","followup") AND deleted_at IS NULL', [$tid])['c'] ?? 0);
            $batches = (int)(q1('SELECT COUNT(*) c FROM batches WHERE tenant_id=? AND deleted_at IS NULL', [$tid])['c'] ?? 0);
            $dueToday = (int)(q1('SELECT COUNT(*) c FROM student_fees WHERE tenant_id=? AND status IN ("pending","partial") AND due_date=CURDATE() AND deleted_at IS NULL', [$tid])['c'] ?? 0);
            $homeworkDue = (int)(q1('SELECT COUNT(*) c FROM homeworks WHERE tenant_id=? AND due_date=CURDATE() AND deleted_at IS NULL', [$tid])['c'] ?? 0);
            echo '<div class="grid kpis dash-kpis">'
                . dashStat('🎓','Students',(string)$students,$batches . ' batches me padh rahe hain','?page=students')
                . dashStat('✅','Aaj Attendance',$attPresent . ' / ' . $attMarked,$attMarked ? $attTodayPct . '% present hain' : 'Abhi attendance nahi bhari','?page=attendance')
                . dashStat('💰','Aaj Fees Aayi',money($collToday),'Aaj ki asal receipts se','?page=payments')
                . dashStat('⏳','Fees Pending',money($pending),$overdue . ' installments late hain','?page=fees&filter=overdue')
                . '</div>';
            echo '<section class="card today-card"><h2>Aaj ka kaam</h2><div class="today-list">';
            $todayItems = [
                [$attMarked >= $students && $students > 0, 'Attendance', $attMarked . ' of ' . $students . ' students ki attendance bhari hai', '?page=attendance'],
                [$overdue === 0, 'Late fees', $overdue ? $overdue . ' installments ka follow up karna hai' : 'Koi fee late nahi hai', '?page=fees&filter=overdue'],
                [$dueToday === 0, 'Aaj due fees', $dueToday ? $dueToday . ' installments aaj due hain' : 'Aaj koi fee due nahi hai', '?page=fees'],
                [$newInquiries === 0, 'New admissions', $newInquiries ? $newInquiries . ' enquiries par baat karni hai' : 'Koi enquiry pending nahi hai', '?page=inquiries'],
                [$homeworkDue === 0, 'Homework', $homeworkDue ? $homeworkDue . ' homework aaj due hain' : 'Aaj koi homework due nahi hai', '?page=homework'],
            ];
            foreach ($todayItems as [$done,$label,$sub,$href]) {
                echo '<a class="today-item" href="' . e($href) . '"><span class="today-check' . ($done ? ' done' : '') . '">' . ($done ? '✓' : '!') . '</span><span><strong>' . e($label) . '</strong><small>' . e($sub) . '</small></span><span class="dash-open">›</span></a>';
            }
            echo '</div></section>';
            // Monthly collection bar chart (plain CSS, last 6 months)
            $months = q('SELECT DATE_FORMAT(pay_date, "%b %Y") m, DATE_FORMAT(pay_date, "%Y-%m") k, SUM(amount) s FROM payments WHERE tenant_id=? AND status="paid" AND pay_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) AND deleted_at IS NULL GROUP BY k ORDER BY k', [$tid]);
            $max = 1; foreach ($months as $m) $max = max($max, (float)$m['s']);
            echo '<div class="grid cards dash-charts"><div class="card"><h2>Fees collection, last 6 months</h2><p class="muted small">Har month asal receipts ka total.</p><div class="bars" style="margin-top:12px">';
            if (!$months) echo '<p class="muted">No collections in the last 6 months yet.</p>';
            foreach ($months as $m) {
                $w = round(((float)$m['s'] / $max) * 100);
                echo '<div class="bar-row"><span>' . e($m['m']) . '</span><div class="bar-track"><div class="bar-fill" style="width:' . $w . '%"></div></div><span>' . money((float)$m['s']) . '</span></div>';
            }
            echo '</div></div>';
            // Attendance last 7 days
            $days = q('SELECT att_date d, COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE tenant_id=? AND att_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND deleted_at IS NULL GROUP BY att_date ORDER BY att_date', [$tid]);
            echo '<div class="card"><h2>Attendance, last 7 days</h2><p class="muted small">Jis din attendance bhari, us din kitne present the.</p><div class="bars" style="margin-top:12px">';
            if (!$days) echo '<p class="muted">No attendance marked in the last 7 days.</p>';
            foreach ($days as $d) {
                $w = $d['c'] ? round(($d['p'] / $d['c']) * 100) : 0;
                echo '<div class="bar-row"><span>' . e(date('d M', strtotime($d['d']))) . '</span><div class="bar-track"><div class="bar-fill" style="width:' . $w . '%"></div></div><span>' . $w . '%</span></div>';
            }
            echo '</div></div></div>';
            $recentPayments = q('SELECT p.amount,p.pay_date,p.receipt_no,s.full_name FROM payments p JOIN students s ON s.id=p.student_id WHERE p.tenant_id=? AND p.status="paid" AND p.deleted_at IS NULL ORDER BY p.pay_date DESC,p.id DESC LIMIT 5', [$tid]);
            $dueList = q('SELECT s.full_name,(f.amount-f.paid_amount-f.discount+f.late_fee) due,f.due_date FROM student_fees f JOIN students s ON s.id=f.student_id WHERE f.tenant_id=? AND f.status IN ("pending","partial") AND f.deleted_at IS NULL ORDER BY f.due_date ASC LIMIT 5', [$tid]);
            $activity = q('SELECT action,module,details,created_at FROM activity_logs WHERE tenant_id=? AND deleted_at IS NULL ORDER BY id DESC LIMIT 6', [$tid]);
            echo '<div class="grid cards dash-lists"><div class="card"><h2>Haal ki fees receipts</h2>';
            if (!$recentPayments) echo emptyState('Abhi koi receipt nahi bani hai.');
            foreach ($recentPayments as $r) echo '<div class="mini-row"><span><strong>' . e($r['full_name']) . '</strong><small>' . e($r['receipt_no']) . ' · ' . ddmmyyyy($r['pay_date']) . '</small></span><b>' . money((float)$r['amount']) . '</b></div>';
            echo '</div><div class="card"><h2>Sabse pehle due fees</h2>';
            if (!$dueList) echo emptyState('Koi fee pending nahi hai.');
            foreach ($dueList as $r) echo '<div class="mini-row"><span><strong>' . e($r['full_name']) . '</strong><small>Due ' . ddmmyyyy($r['due_date']) . '</small></span><b class="due-amount">' . money((float)$r['due']) . '</b></div>';
            echo '</div><div class="card"><h2>Recent activity</h2>';
            if (!$activity) echo emptyState('Abhi koi activity nahi hai.');
            foreach ($activity as $r) {
                $what = trim((string)($r['details'] ?? '')) ?: ucfirst(str_replace('_',' ',(string)$r['action'])) . ($r['module'] ? ' · ' . ucfirst(str_replace('_',' ',(string)$r['module'])) : '');
                echo '<div class="mini-row"><span><strong>' . e($what) . '</strong><small>' . e($r['created_at'] ? date('d M, h:i A', strtotime($r['created_at'])) : '') . '</small></span></div>';
            }
            echo '</div></div>';
        }
        echo '<div class="grid cards"><div class="card"><h2>Latest notices</h2>';
        if (!$notices) echo emptyState('No notices yet.');
        else foreach ($notices as $n) echo '<p>📢 <strong>' . e($n['title']) . '</strong> <span class="muted small">' . ddmmyyyy($n['publish_date']) . '</span></p>';
        echo '</div><div class="card"><h2>Pending tasks</h2><ul>';
        if ($overdue) echo '<li><a href="?page=fees&filter=overdue">' . $overdue . ' overdue fee installments</a> need follow-up.</li>';
        echo '<li><a href="?page=attendance">Mark today\'s attendance</a> (' . ($att['c'] ?? 0) . ' marked so far).</li>';
        echo '<li><a href="?page=reports">View reports</a> for this month.</li></ul></div></div>';
    });
}
