<?php
// Role-aware dashboards with KPI cards and plain-CSS bar charts.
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
            echo '<div class="grid kpis">' . kpi('Total Students', (string)$students, 'active') . kpi("Today's Attendance", ($att['p'] ?? 0) . ' / ' . ($att['c'] ?? 0) . ' present') . kpi("Today's Collection", money($collToday)) . kpi('Pending Fees', money($pending), $overdue . ' overdue') . '</div>';
            // Monthly collection bar chart (plain CSS, last 6 months)
            $months = q('SELECT DATE_FORMAT(pay_date, "%b %Y") m, DATE_FORMAT(pay_date, "%Y-%m") k, SUM(amount) s FROM payments WHERE tenant_id=? AND status="paid" AND pay_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) AND deleted_at IS NULL GROUP BY k ORDER BY k', [$tid]);
            $max = 1; foreach ($months as $m) $max = max($max, (float)$m['s']);
            echo '<div class="card" style="margin-bottom:16px"><h2>Collection, last 6 months</h2><div class="bars" style="margin-top:12px">';
            if (!$months) echo '<p class="muted">No collections in the last 6 months yet.</p>';
            foreach ($months as $m) {
                $w = round(((float)$m['s'] / $max) * 100);
                echo '<div class="bar-row"><span>' . e($m['m']) . '</span><div class="bar-track"><div class="bar-fill" style="width:' . $w . '%"></div></div><span>' . money((float)$m['s']) . '</span></div>';
            }
            echo '</div></div>';
            // Attendance last 7 days
            $days = q('SELECT att_date d, COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE tenant_id=? AND att_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND deleted_at IS NULL GROUP BY att_date ORDER BY att_date', [$tid]);
            echo '<div class="card" style="margin-bottom:16px"><h2>Attendance, last 7 days</h2><div class="bars" style="margin-top:12px">';
            if (!$days) echo '<p class="muted">No attendance marked in the last 7 days.</p>';
            foreach ($days as $d) {
                $w = $d['c'] ? round(($d['p'] / $d['c']) * 100) : 0;
                echo '<div class="bar-row"><span>' . e(date('d M', strtotime($d['d']))) . '</span><div class="bar-track"><div class="bar-fill" style="width:' . $w . '%"></div></div><span>' . $w . '%</span></div>';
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
