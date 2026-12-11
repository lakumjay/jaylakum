<?php
// Activities, tours (parent consent + seats), bench seating (auto/manual assign, one student one seat, print chart).
function pageActivities(): void {
    crudPage([
        'table' => 'activities', 'title' => 'Activity', 'perm' => 'activities', 'search_cols' => ['name'], 'list_cols' => ['name', 'category', 'activity_date', 'venue'],
        'fields' => [
            ['name' => 'name', 'label' => 'Activity name', 'required' => true],
            ['name' => 'category', 'label' => 'Category (sports, cultural, academic...)'],
            ['name' => 'activity_date', 'label' => 'Date', 'type' => 'date', 'required' => true],
            ['name' => 'venue', 'label' => 'Venue', 'required' => true],
            ['name' => 'result_text', 'label' => 'Result / winner / remark', 'type' => 'textarea', 'full' => true],
        ],
    ]);
}

function pageTours(): void {
    $action = $_GET['action'] ?? 'list';
    $tid = tenantId();
    if ($action === 'members' && ($tourId = (int)($_GET['id'] ?? 0))) {
        requirePerm('activities.view');
        $tour = q1('SELECT * FROM tours WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$tourId, $tid]);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf(); requirePerm('activities.edit');
            $sid = (int)($_POST['student_id'] ?? 0);
            $consent = !empty($_POST['parent_consent']) ? 1 : 0;
            if (!$sid) flash('error', 'Please choose a student first.');
            elseif (!$consent) flash('error', 'Parent consent is required before adding a student to a tour.');
            else {
                $count = (int)(q1('SELECT COUNT(*) c FROM tour_members WHERE tour_id=? AND tenant_id=? AND deleted_at IS NULL', [$tourId, $tid])['c'] ?? 0);
                if ($count >= (int)$tour['seats']) flash('error', 'Tour seats are full (' . $tour['seats'] . '). Cannot add more members.');
                else {
                    execSql('INSERT INTO tour_members (tenant_id, tour_id, student_id, parent_consent, fee_paid, created_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE parent_consent=VALUES(parent_consent), fee_paid=VALUES(fee_paid)',
                        [$tid, $tourId, $sid, $consent, (float)($_POST['fee_paid'] ?? 0), currentUser()['id']]);
                    flash('success', 'Member added with parent consent.');
                }
            }
            header('Location: ?page=tours&action=members&id=' . $tourId); exit;
        }
        $members = q('SELECT tm.*, s.full_name FROM tour_members tm JOIN students s ON s.id=tm.student_id WHERE tm.tour_id=? AND tm.tenant_id=? AND tm.deleted_at IS NULL', [$tourId, $tid]);
        renderLayout('Tour Members', 'tours', function () use ($tour, $members, $tourId, $tid) {
            echo backLink('tours');
            echo '<div class="card"><h2>' . e($tour['title']) . ' — ' . e($tour['place']) . '</h2><p>' . ddmmyyyy($tour['from_date']) . ' to ' . ddmmyyyy($tour['to_date']) . ' · Fee ' . money((float)$tour['fee_per_student']) . ' · Seats ' . count($members) . ' / ' . (int)$tour['seats'] . '</p>
            <form method="post" class="formgrid">' . csrfField() . '
            <div class="field"><label>Student *</label><select name="student_id">' . selectOptions(q('SELECT id, full_name AS label FROM students WHERE tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY full_name', [$tid])) . '</select></div>
            <div class="field"><label>Fee paid (Rs)</label><input type="number" step="0.01" name="fee_paid" value="0"></div>
            <div class="field full"><label><input type="checkbox" name="parent_consent" value="1" required> Parent consent confirmed *</label></div>
            <div class="field full"><button class="btn btn-primary">Add member</button></div></form></div>';
            echo '<div class="tablewrap" style="margin-top:16px"><table><thead><tr><th>Student</th><th>Consent</th><th>Fee paid</th><th>Attended</th></tr></thead><tbody>';
            foreach ($members as $m) echo '<tr><td>' . e($m['full_name']) . '</td><td>' . ($m['parent_consent'] ? 'Yes' : 'No') . '</td><td>' . money((float)$m['fee_paid']) . '</td><td>' . ($m['attended'] ? 'Yes' : 'No') . '</td></tr>';
            echo '</tbody></table></div>';
        });
        return;
    }
    crudPage([
        'table' => 'tours', 'title' => 'Tour', 'perm' => 'activities', 'search_cols' => ['title', 'place'], 'list_cols' => ['title', 'place', 'from_date', 'to_date', 'fee_per_student', 'seats'],
        'fields' => [
            ['name' => 'title', 'label' => 'Title', 'required' => true],
            ['name' => 'place', 'label' => 'Place', 'required' => true],
            ['name' => 'from_date', 'label' => 'From date', 'type' => 'date', 'required' => true],
            ['name' => 'to_date', 'label' => 'To date', 'type' => 'date', 'required' => true, 'validate' => fn($v, $d) => ($d['from_date'] ?? '') && $v < $d['from_date'] ? 'To date must be on or after from date.' : null],
            ['name' => 'fee_per_student', 'label' => 'Fee per student (Rs)', 'type' => 'number', 'default' => '0'],
            ['name' => 'seats', 'label' => 'Seats', 'type' => 'number', 'required' => true, 'default' => '30', 'validate' => fn($v) => ((int)$v < 1) ? 'Seats must be at least 1.' : null],
            ['name' => 'vehicle', 'label' => 'Vehicle / transport', 'type' => 'textarea', 'full' => true],
            ['name' => 'expense_total', 'label' => 'Expense total (Rs)', 'type' => 'number', 'default' => '0'],
        ],
        'row_link' => ['label' => 'Members', 'url' => '?page=tours&action=members&id='],
    ]);
}

function pageSeating(): void {
    $tid = tenantId();
    requirePerm('bench.view');
    $roomId = (int)($_GET['room_id'] ?? 0);
    $batchId = (int)($_GET['batch_id'] ?? 0);
    $date = $_GET['date'] ?? date('Y-m-d');
    $session = $_GET['session'] ?? 'full';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf(); requirePerm('bench.create');
        $roomId = (int)($_POST['room_id'] ?? 0);
        $batchId = (int)($_POST['batch_id'] ?? 0);
        $date = $_POST['date'] ?? date('Y-m-d');
        $session = $_POST['session'] ?? 'full';
        $rule = $_POST['rule'] ?? 'roll';
        $benches = q('SELECT * FROM benches WHERE room_id=? AND tenant_id=? AND is_active=1 AND deleted_at IS NULL ORDER BY row_no, col_no', [$roomId, $tid]);
        $students = q('SELECT * FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL ORDER BY full_name', [$batchId, $tid]);
        $seats = 0; foreach ($benches as $b) $seats += (int)$b['seats'];
        // One student = one seat: each bench has `seats` numbered seat slots.
        // Slots are [bench_id, seat_no] pairs so two students on one bench
        // never collide on the (bench, seat_no, date, session) unique key.
        $slots = [];
        foreach ($benches as $b) for ($i = 1; $i <= (int)$b['seats']; $i++) $slots[] = [$b['id'], $i];
        if (count($students) > count($slots)) {
            flash('error', 'Students (' . count($students) . ') are more than seats (' . count($slots) . '). Add benches or split the batch before saving.');
        } else {
            if ($rule === 'random') shuffle($students);
            elseif ($rule === 'girlboy') { usort($students, fn($a, $b) => strcmp($a['gender'], $b['gender'])); }
            db()->beginTransaction();
            try {
                execSql('DELETE FROM seat_assignments WHERE tenant_id=? AND batch_id=? AND assign_date=? AND session=?', [$tid, $batchId, $date, $session]);
                foreach ($students as $i => $s) {
                    execSql('INSERT INTO seat_assignments (tenant_id, bench_id, seat_no, student_id, batch_id, assign_date, session, created_by) VALUES (?,?,?,?,?,?,?,?)',
                        [$tid, $slots[$i][0], $slots[$i][1], $s['id'], $batchId, $date, $session, currentUser()['id']]);
                }
                db()->commit();
            } catch (Throwable $ex) { db()->rollBack(); flash('error', 'Seating failed: ' . $ex->getMessage()); header('Location: ?page=seating&room_id=' . $roomId . '&batch_id=' . $batchId . '&date=' . $date . '&session=' . $session); exit; }
            logActivity('assign', 'seat_assignments', null, 'Auto seating: batch ' . $batchId . ', ' . count($students) . ' students, rule ' . $rule);
            flash('success', 'Seating assigned: ' . count($students) . ' students on ' . count($slots) . ' seats.');
        }
        header('Location: ?page=seating&room_id=' . $roomId . '&batch_id=' . $batchId . '&date=' . $date . '&session=' . $session); exit;
    }
    renderLayout('Seating / Bench Plan', 'seating', function () use ($tid, $roomId, $batchId, $date, $session) {
        echo '<div class="card"><form method="get" class="formgrid"><input type="hidden" name="page" value="seating">
            <div class="field"><label>Room *</label><select name="room_id" required>' . selectOptions(options('rooms'), $roomId) . '</select></div>
            <div class="field"><label>Batch / Class *</label><select name="batch_id" required>' . selectOptions(options('batches'), $batchId) . '</select></div>
            <div class="field"><label>Date *</label><input type="date" name="date" value="' . e($date) . '" required></div>
            <div class="field"><label>Session</label><select name="session">' . selectOptions([['id' => 'morning', 'label' => 'Morning'], ['id' => 'afternoon', 'label' => 'Afternoon'], ['id' => 'evening', 'label' => 'Evening'], ['id' => 'full', 'label' => 'Full day']], $session) . '</select></div>
            <div class="field full"><button class="btn btn-primary">Load seating chart</button></div></form></div>';
        if (!$roomId || !$batchId) return;
        $room = q1('SELECT * FROM rooms WHERE id=? AND tenant_id=?', [$roomId, $tid]);
        $assign = q('SELECT sa.*, b.bench_no, s.full_name FROM seat_assignments sa JOIN benches b ON b.id=sa.bench_id JOIN students s ON s.id=sa.student_id WHERE sa.batch_id=? AND sa.assign_date=? AND sa.session=? AND sa.tenant_id=? AND sa.deleted_at IS NULL ORDER BY b.row_no, b.col_no', [$batchId, $date, $session, $tid]);
        echo '<div class="card" style="margin-top:16px"><h2>Seating chart — ' . e($room['name'] ?? '') . ' · ' . ddmmyyyy($date) . '</h2>';
        if (!$assign) echo '<p class="muted">No seats assigned yet for this date/session.</p>';
        else {
            echo '<div class="tablewrap"><table><thead><tr><th>Bench</th><th>Seat</th><th>Student</th></tr></thead><tbody>';
            foreach ($assign as $a) echo '<tr><td>' . e($a['bench_no']) . '</td><td>' . (int)($a['seat_no'] ?? 1) . '</td><td>' . e($a['full_name']) . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '<form method="post" style="margin-top:12px">' . csrfField() . '
            <input type="hidden" name="room_id" value="' . $roomId . '"><input type="hidden" name="batch_id" value="' . $batchId . '">
            <input type="hidden" name="date" value="' . e($date) . '"><input type="hidden" name="session" value="' . e($session) . '">
            <div class="field"><label>Assign rule</label><select name="rule"><option value="roll">Roll no / name order</option><option value="random">Random</option><option value="girlboy">Boy / girl separate</option></select></div>
            <button class="btn btn-primary">Auto-assign seats</button> <button class="btn" type="button" onclick="window.print()">Print chart</button></form></div>';
    });
}
