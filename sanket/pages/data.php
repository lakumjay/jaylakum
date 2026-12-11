<?php
// Phase 1: student/parent own-data portal, class backup + safe restore,
// deleted-record restore, and Excel student import. No password hash or OTP
// is ever exported; restore only adds missing rows and never changes a row
// that already exists, so it cannot wipe current data.

function restrictedRole(): bool {
    $u = currentUser();
    return $u && in_array($u['role_slug'] ?? '', ['student', 'parent'], true);
}
function isClassAdmin(): bool {
    $u = currentUser();
    if (!$u || empty($u['tenant_id']) || restrictedRole()) return false;
    if (in_array($u['role_slug'] ?? '', ['class-admin', 'admin'], true)) return true;
    // A renamed admin role still counts only with full settings, roles and
    // delete rights together. Teacher/accountant defaults never have these.
    return can('settings.edit') && can('roles.edit') && can('students.delete');
}
function requireClassAdmin(): void {
    if (!isClassAdmin()) { http_response_code(403); die('Access denied: this page is only for the class admin.'); }
}
function ownStudentIds(): array {
    $u = currentUser(); $tid = tenantId();
    if (!$u || !$tid) return [];
    if (($u['role_slug'] ?? '') === 'student') {
        return array_map('intval', array_column(q('SELECT id FROM students WHERE user_id=? AND tenant_id=? AND deleted_at IS NULL', [$u['id'], $tid]), 'id'));
    }
    if (($u['role_slug'] ?? '') === 'parent') {
        return array_map('intval', array_column(q('SELECT g.student_id AS id FROM guardians g JOIN students s ON s.id=g.student_id AND s.tenant_id=g.tenant_id WHERE g.user_id=? AND g.tenant_id=? AND g.deleted_at IS NULL AND s.deleted_at IS NULL', [$u['id'], $tid]), 'id'));
    }
    return [];
}

function pageMyStudent(): void {
    if (!restrictedRole()) { header('Location: ?page=students'); exit; }
    $tid = tenantId(); $ids = ownStudentIds();
    $id = (int)($_GET['id'] ?? 0);
    if ($id && !in_array($id, $ids, true)) { http_response_code(403); die('Access denied: you can only see your own student.'); }
    if (!$id) $id = $ids[0] ?? 0;
    renderLayout('My Student', 'my_student', function () use ($tid, $ids, $id) {
        if (!$id) { echo emptyState('Your login is not linked to a student yet. Please ask the class admin to link it.'); return; }
        if (count($ids) > 1) {
            echo '<div class="preset-row">';
            foreach ($ids as $sid) {
                $n = q1('SELECT full_name FROM students WHERE id=? AND tenant_id=?', [$sid, $tid]);
                echo '<a class="chip' . ($sid === $id ? ' chip-active' : '') . '" href="?page=my_student&id=' . $sid . '">' . e($n['full_name'] ?? ('Student ' . $sid)) . '</a>';
            }
            echo '</div>';
        }
        $s = q1('SELECT s.*, st.name AS std_name, b.name AS batch_name FROM students s LEFT JOIN standards st ON st.id=s.standard_id LEFT JOIN batches b ON b.id=s.batch_id WHERE s.id=? AND s.tenant_id=? AND s.deleted_at IS NULL', [$id, $tid]);
        if (!$s) { echo emptyState('Student not found.'); return; }
        echo '<div class="card"><h1>' . e($s['full_name']) . '</h1><p class="muted">' . e($s['admission_no']) . ' · ' . e($s['std_name'] ?? '-') . ' · ' . e($s['batch_name'] ?? '-') . ' · Joined ' . ddmmyyyy($s['joining_date']) . '</p>'
            . '<p>Parent: ' . e($s['parent_name']) . ' · ' . e($s['parent_mobile']) . '</p></div>';

        $fees = q('SELECT sf.*, fp.name AS plan_name FROM student_fees sf LEFT JOIN fee_plans fp ON fp.id=sf.fee_plan_id WHERE sf.student_id=? AND sf.tenant_id=? AND sf.deleted_at IS NULL ORDER BY sf.due_date', [$id, $tid]);
        echo '<div class="card" style="margin-top:12px"><h2>Fees</h2>';
        if (!$fees) echo '<p class="muted">No fees assigned yet.</p>';
        else {
            echo '<div class="tablewrap"><table><thead><tr><th>Plan</th><th>Amount</th><th>Paid</th><th>Pending</th><th>Due</th><th>Status</th></tr></thead><tbody>';
            foreach ($fees as $f) {
                $pend = (float)$f['amount'] - (float)$f['paid_amount'] - (float)$f['discount'] + (float)$f['late_fee'];
                echo '<tr><td>' . e($f['plan_name'] ?? '-') . ' #' . (int)$f['installment_no'] . '</td><td class="nowrap">' . money((float)$f['amount']) . '</td><td class="nowrap">' . money((float)$f['paid_amount']) . '</td><td class="nowrap">' . money($pend) . '</td><td class="nowrap">' . ddmmyyyy($f['due_date']) . '</td><td>' . statusBadge($f['status']) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        $pays = q('SELECT receipt_no, amount, mode, pay_date FROM payments WHERE student_id=? AND tenant_id=? AND status="paid" AND deleted_at IS NULL ORDER BY pay_date DESC, id DESC', [$id, $tid]);
        if ($pays) {
            echo '<h3>Receipts</h3><div class="tablewrap"><table><thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th>Mode</th></tr></thead><tbody>';
            foreach ($pays as $r) echo '<tr><td>' . e($r['receipt_no']) . '</td><td class="nowrap">' . ddmmyyyy($r['pay_date']) . '</td><td class="nowrap">' . money((float)$r['amount']) . '</td><td>' . e(strtoupper($r['mode'])) . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</div>';

        $tot = q1('SELECT COUNT(*) c, SUM(status="present") p FROM student_attendance WHERE student_id=? AND tenant_id=? AND deleted_at IS NULL', [$id, $tid]);
        $att = q('SELECT att_date, session, status FROM student_attendance WHERE student_id=? AND tenant_id=? AND deleted_at IS NULL ORDER BY att_date DESC LIMIT 30', [$id, $tid]);
        $pct = ($tot['c'] ?? 0) ? round(($tot['p'] / $tot['c']) * 100) : 0;
        echo '<div class="card" style="margin-top:12px"><h2>Attendance: ' . $pct . '%</h2><p class="muted">' . (int)($tot['p'] ?? 0) . ' of ' . (int)($tot['c'] ?? 0) . ' days present. Last 30 days below.</p>';
        if ($att) {
            echo '<div class="tablewrap"><table><thead><tr><th>Date</th><th>Session</th><th>Status</th></tr></thead><tbody>';
            foreach ($att as $a) echo '<tr><td class="nowrap">' . ddmmyyyy($a['att_date']) . '</td><td>' . e(ucfirst($a['session'])) . '</td><td>' . statusBadge($a['status']) . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</div>';

        $marks = q('SELECT e.name, e.exam_date, em.obtained_marks, e.total_marks, em.grade, em.is_absent FROM exam_marks em JOIN exams e ON e.id=em.exam_id AND e.tenant_id=em.tenant_id WHERE em.student_id=? AND em.tenant_id=? AND e.is_published=1 AND em.deleted_at IS NULL ORDER BY e.exam_date DESC', [$id, $tid]);
        echo '<div class="card" style="margin-top:12px"><h2>Results</h2>';
        if (!$marks) echo '<p class="muted">No published result yet.</p>';
        else {
            echo '<div class="tablewrap"><table><thead><tr><th>Exam</th><th>Date</th><th>Marks</th><th>Grade</th></tr></thead><tbody>';
            foreach ($marks as $m) echo '<tr><td>' . e($m['name']) . '</td><td class="nowrap">' . ddmmyyyy($m['exam_date']) . '</td><td>' . ($m['is_absent'] ? 'Absent' : e((string)($m['obtained_marks'] ?? '-')) . ' / ' . e((string)$m['total_marks'])) . '</td><td>' . e($m['grade'] ?? '-') . '</td></tr>';
            echo '</tbody></table></div>';
        }
        echo '</div>';
    });
}

// ---------- Backup / restore / deleted records ----------
// Parent tables first, so a restore can insert in this order. Logins, roles,
// permissions, password resets and activity logs are deliberately NOT here.
function classDataTables(): array {
    return ['academic_years','branches','mediums','standards','streams','subjects','batches','rooms','benches',
        'fee_heads','fee_plans','fee_plan_installments','inquiries','students','guardians','enrollments',
        'staff','staff_subjects','student_fees','payments','salary_structures','payrolls','expenses',
        'student_attendance','staff_attendance','planners','homeworks','submissions','materials','notices',
        'grades','exams','exam_marks','activities','participants','tours','tour_members','seat_assignments',
        'maintenance_tickets','custom_fields','custom_field_values','notifications'];
}
function tableColumns(string $table): array {
    if (!in_array($table, classDataTables(), true)) return [];
    try {
        if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return array_column(q('PRAGMA table_info(' . $table . ')'), 'name');
        }
        return array_column(q('SHOW COLUMNS FROM ' . $table), 'Field');
    } catch (Throwable $ex) { return []; }
}
function classBackupData(int $tid): array {
    $tables = [];
    foreach (classDataTables() as $t) {
        $cols = array_values(array_diff(tableColumns($t), ['password_hash', 'password', 'otp']));
        if (!$cols || !in_array('tenant_id', $cols, true)) continue;
        $tables[$t] = q('SELECT ' . implode(',', $cols) . ' FROM ' . $t . ' WHERE tenant_id=? ORDER BY id', [$tid]);
    }
    return ['format' => 'sanket-class-backup', 'version' => 1, 'created_at' => date('c'),
        'class' => exportClassName(), 'note' => 'Class data only. No logins, password hashes or OTPs.',
        'tables' => $tables];
}
// Adds only rows whose id does not exist anywhere; existing rows are never
// updated or deleted. Tenant is always forced to the admin's own class.
function restoreClassBackup(array $data, int $tid): array {
    if (($data['format'] ?? '') !== 'sanket-class-backup' || (int)($data['version'] ?? 0) !== 1 || !is_array($data['tables'] ?? null)) {
        throw new Exception('This is not a Sanket class backup file.');
    }
    $added = 0; $skipped = 0; $failed = 0;
    db()->beginTransaction();
    try {
        foreach (classDataTables() as $t) {
            $rows = $data['tables'][$t] ?? [];
            if (!is_array($rows)) continue;
            if (count($rows) > 100000) throw new Exception('Backup is too large in table ' . $t . '.');
            $cols = array_values(array_diff(tableColumns($t), ['password_hash', 'password', 'otp']));
            if (!$cols) { $skipped += count($rows); continue; }
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['id']) || !is_numeric($row['id'])) { $skipped++; continue; }
                if (q1('SELECT id FROM ' . $t . ' WHERE id=?', [(int)$row['id']])) { $skipped++; continue; }
                $vals = [];
                foreach ($cols as $c) {
                    $v = $row[$c] ?? null;
                    if (is_array($v) || is_object($v) || is_bool($v)) $v = is_bool($v) ? (int)$v : null;
                    $vals[$c] = $v;
                }
                $vals['id'] = (int)$row['id'];
                if (in_array('tenant_id', $cols, true)) $vals['tenant_id'] = $tid;
                // A login link survives only if that login is in this class.
                if (!empty($vals['user_id']) && !q1('SELECT id FROM users WHERE id=? AND tenant_id=?', [(int)$vals['user_id'], $tid])) $vals['user_id'] = null;
                db()->exec('SAVEPOINT sanket_row');
                try {
                    $st = db()->prepare('INSERT INTO ' . $t . ' (' . implode(',', array_keys($vals)) . ') VALUES (' . implode(',', array_fill(0, count($vals), '?')) . ')');
                    $st->execute(array_values($vals));
                    db()->exec('RELEASE SAVEPOINT sanket_row');
                    $added++;
                } catch (Throwable $ex) {
                    db()->exec('ROLLBACK TO SAVEPOINT sanket_row');
                    db()->exec('RELEASE SAVEPOINT sanket_row');
                    $failed++;
                }
            }
        }
        db()->commit();
    } catch (Throwable $ex) {
        if (db()->inTransaction()) db()->rollBack();
        throw $ex;
    }
    return [$added, $skipped, $failed];
}

function pageBackup(): void {
    requireClassAdmin();
    $tid = (int)tenantId(); $msg = ''; $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'download') {
        checkCsrf();
        $json = json_encode(classBackupData($tid), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        logActivity('backup', 'backup', null, 'Class data backup downloaded');
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="sanket-class-backup-' . date('Ymd-His') . '.json"');
        header('Content-Length: ' . strlen($json));
        echo $json; exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'restore') {
        checkCsrf();
        $f = $_FILES['backup'] ?? null;
        if (($_POST['confirm'] ?? '') !== '1') $err = 'Please tick the confirmation box first.';
        elseif (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $err = 'Please choose the backup file.';
        elseif ((int)$f['size'] > 10 * 1024 * 1024) $err = 'Backup file is larger than 10 MB.';
        elseif (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'json') $err = 'Only the .json backup file from this page is accepted.';
        else {
            $data = json_decode((string)file_get_contents($f['tmp_name']), true);
            if (!is_array($data)) $err = 'This file is not valid backup JSON.';
            else {
                try {
                    [$added, $skipped, $failed] = restoreClassBackup($data, $tid);
                    logActivity('restore', 'backup', null, "Restore: $added added, $skipped already present, $failed failed");
                    $msg = "Restore finished safely: $added missing records added, $skipped already present or skipped, $failed could not be added. Nothing already in the class was changed or deleted.";
                } catch (Throwable $ex) { $err = $ex->getMessage(); }
            }
        }
    }
    renderLayout('Backup and Restore', 'backup', function () use ($msg, $err) {
        echo '<div class="pagehead"><div><h1>Backup and Restore</h1><p class="muted">Only the class admin can open this page.</p></div></div>';
        if ($msg) echo '<div class="alert alert-success">' . e($msg) . '</div>';
        if ($err) echo '<div class="alert alert-error">' . e($err) . '</div>';
        echo '<div class="grid cards"><div class="card"><h2>Download backup</h2>'
            . '<p>One JSON file with this class only: students, fees, receipts, attendance, marks, staff, salary, expenses and the rest.</p>'
            . '<p class="muted">Logins, passwords and OTPs are never included. Keep the file private, it has parent mobile numbers.</p>'
            . '<form method="post">' . csrfField() . '<input type="hidden" name="do" value="download"><button class="btn btn-primary">Download class backup</button></form></div>';
        echo '<div class="card"><h2>Restore missing records</h2>'
            . '<p>This is a safe restore, not a full database replace: it adds only records that are missing now. Records already here are never changed or deleted, and another class can never be touched.</p>'
            . '<p class="muted">A deleted record that still exists stays deleted. Bring it back from Deleted Records instead. Logins are not restored.</p>'
            . '<form method="post" enctype="multipart/form-data" onsubmit="return confirm(\'Add the missing records from this backup to this class?\')">' . csrfField()
            . '<input type="hidden" name="do" value="restore">'
            . '<div class="field"><label>Backup file (.json, max 10 MB) *</label><input type="file" name="backup" accept=".json,application/json" required></div>'
            . '<label style="display:flex;gap:8px;align-items:flex-start;margin:10px 0"><input type="checkbox" name="confirm" value="1" required> <span>I checked this is my class backup and I want the missing records added.</span></label>'
            . '<button class="btn btn-primary">Restore missing records</button></form></div></div>';
    });
}

function pageDeleted(): void {
    requireClassAdmin();
    $tid = (int)tenantId();
    // Receipts are excluded on purpose: a receipt is cancelled with a reason,
    // never deleted and brought back from here.
    $labels = ['students' => ['Students', 'full_name'], 'staff' => ['Staff', 'name'], 'inquiries' => ['Inquiries', 'student_name'],
        'expenses' => ['Expenses', 'title'], 'batches' => ['Batches', 'name'], 'standards' => ['Standards', 'name'],
        'subjects' => ['Subjects', 'name'], 'fee_plans' => ['Fee Plans', 'name'], 'exams' => ['Exams', 'name'],
        'homeworks' => ['Homework', 'title'], 'notices' => ['Notices', 'title'], 'activities' => ['Activities', 'name'],
        'tours' => ['Tours', 'title'], 'rooms' => ['Rooms', 'name'], 'maintenance_tickets' => ['Maintenance', 'item'],
        'materials' => ['Study Material', 'title'], 'planners' => ['Planner', 'topic']];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $t = (string)($_POST['table'] ?? ''); $id = (int)($_POST['id'] ?? 0);
        if (!isset($labels[$t]) || !$id) { http_response_code(400); die('Invalid record.'); }
        $n = execSql('UPDATE ' . $t . ' SET deleted_at=NULL WHERE id=? AND tenant_id=? AND deleted_at IS NOT NULL', [$id, $tid]);
        if ($n) logActivity('restore_deleted', $t, $id);
        flash($n ? 'success' : 'error', $n ? 'Record restored.' : 'That record was not found in deleted records.');
        header('Location: ?page=deleted'); exit;
    }
    $rows = [];
    foreach ($labels as $t => [$label, $col]) {
        $cols = tableColumns($t);
        if (!in_array($col, $cols, true) || !in_array('deleted_at', $cols, true)) continue;
        foreach (q('SELECT id, ' . $col . ' AS name, deleted_at FROM ' . $t . ' WHERE tenant_id=? AND deleted_at IS NOT NULL ORDER BY deleted_at DESC', [$tid]) as $r) {
            $rows[] = ['table' => $t, 'label' => $label, 'id' => (int)$r['id'], 'name' => $r['name'], 'deleted_at' => $r['deleted_at']];
        }
    }
    usort($rows, fn($a, $b) => strcmp((string)$b['deleted_at'], (string)$a['deleted_at']));
    renderLayout('Deleted Records', 'deleted', function () use ($rows) {
        echo '<div class="pagehead"><div><h1>Deleted Records</h1><p class="muted">Deleted items of this class. Restore brings one back exactly as it was.</p></div></div>';
        if (!$rows) { echo emptyState('Nothing is deleted. Good.'); return; }
        [$pageRows, $p, $pages, $total] = pageSlice($rows);
        echo '<div class="tablewrap"><table><thead><tr><th>Record</th><th>Type</th><th>Deleted on</th><th>Action</th></tr></thead><tbody>';
        foreach ($pageRows as $r) {
            echo '<tr><td>' . e((string)($r['name'] ?: ('#' . $r['id']))) . '</td><td>' . e($r['label']) . '</td><td class="nowrap">' . e(date('d-m-Y H:i', strtotime($r['deleted_at']))) . '</td>'
                . '<td class="no-print"><form method="post" style="display:inline">' . csrfField() . '<input type="hidden" name="table" value="' . e($r['table']) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><button class="btn btn-sm btn-primary">Restore</button></form></td></tr>';
        }
        echo '</tbody></table></div>' . paginationLinks('deleted', [], $p, $pages, $total);
    });
}

// ---------- Excel student import (pure PHP .xlsx reader, no library) ----------
// Reads the zip central directory itself (stored or deflated entries), then
// shared strings, inline strings and numbers from the first worksheet.
function xlsxEntries(string $bin): array {
    $end = strrpos($bin, "PK\x05\x06");
    if ($end === false) throw new Exception('This is not a valid .xlsx file.');
    $meta = unpack('vdisk/vcdDisk/vcountDisk/vcount/VcdSize/VcdOff/vcomment', substr($bin, $end + 4, 18));
    if (!$meta || $meta['count'] > 200) throw new Exception('This .xlsx file looks wrong.');
    $out = []; $pos = $meta['cdOff'];
    for ($i = 0; $i < $meta['count']; $i++) {
        if (substr($bin, $pos, 4) !== "PK\x01\x02") break;
        $h = unpack('vverMade/vverNeed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOff', substr($bin, $pos + 4, 42));
        $name = substr($bin, $pos + 46, $h['nameLen']);
        $pos += 46 + $h['nameLen'] + $h['extraLen'] + $h['commentLen'];
        if ($h['usize'] > 20 * 1024 * 1024) throw new Exception('A sheet inside the file is too large.');
        if (!preg_match('#^(xl/worksheets/[^/]+\.xml|xl/sharedStrings\.xml)$#', $name)) continue;
        $lo = $h['localOff'];
        if (substr($bin, $lo, 4) !== "PK\x03\x04") continue;
        $lh = unpack('vnameLen/vextraLen', substr($bin, $lo + 26, 4));
        $raw = substr($bin, $lo + 30 + $lh['nameLen'] + $lh['extraLen'], $h['csize']);
        if ($h['method'] === 0) $out[$name] = $raw;
        elseif ($h['method'] === 8) {
            $data = @gzinflate($raw);
            if ($data === false) throw new Exception('Could not read the Excel file. Please save it again as .xlsx.');
            $out[$name] = $data;
        }
    }
    return $out;
}
function xmlText(string $xml): string {
    preg_match_all('#<t(?:\s[^>]*)?>(.*?)</t>#s', $xml, $m);
    return html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
}
function readXlsxRows(string $path): array {
    $bin = (string)file_get_contents($path);
    if (strlen($bin) < 100) throw new Exception('This .xlsx file is empty.');
    $files = xlsxEntries($bin);
    $shared = [];
    if (isset($files['xl/sharedStrings.xml'])) {
        preg_match_all('#<si>(.*?)</si>#s', $files['xl/sharedStrings.xml'], $m);
        foreach ($m[1] as $si) $shared[] = xmlText($si);
    }
    $sheet = $files['xl/worksheets/sheet1.xml'] ?? null;
    if ($sheet === null) foreach ($files as $n => $x) if (str_starts_with($n, 'xl/worksheets/')) { $sheet = $x; break; }
    if ($sheet === null) throw new Exception('No worksheet was found in this file.');
    $rows = [];
    preg_match_all('#<row\b([^>]*)>(.*?)</row>#s', $sheet, $rm, PREG_SET_ORDER);
    foreach ($rm as $rowMatch) {
        $rowNo = preg_match('/\br="(\d+)"/', $rowMatch[1], $x) ? (int)$x[1] : count($rows) + 1;
        $cells = [];
        preg_match_all('#<c\b([^>]*?)(?:/>|>(.*?)</c>)#s', $rowMatch[2], $cm, PREG_SET_ORDER);
        foreach ($cm as $c) {
            $attrs = $c[1]; $inner = $c[2] ?? '';
            $col = count($cells);
            if (preg_match('/\br="([A-Z]+)\d+"/', $attrs, $x)) {
                $col = 0; foreach (str_split($x[1]) as $ch) $col = $col * 26 + (ord($ch) - 64);
                $col--;
            }
            $type = preg_match('/\bt="([^"]+)"/', $attrs, $x) ? $x[1] : '';
            if ($type === 'inlineStr') $v = xmlText($inner);
            elseif (preg_match('#<v>(.*?)</v>#s', $inner, $x)) {
                $v = html_entity_decode($x[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($type === 's') $v = $shared[(int)$v] ?? '';
            } else $v = '';
            $cells[$col] = trim((string)$v);
        }
        if ($cells) { ksort($cells); $rows[$rowNo] = $cells; }
    }
    ksort($rows);
    return $rows;
}
function importDate(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    if (is_numeric($v) && (float)$v > 20000 && (float)$v < 80000) { // Excel date serial
        return date('Y-m-d', (int)round(((float)$v - 25569) * 86400));
    }
    foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'Y/m/d'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $v);
        if ($d && $d->format($fmt) === $v) return $d->format('Y-m-d');
    }
    return '';
}
function studentImportHeaders(): array {
    return ['Full Name', 'Gender', 'Date of Birth', 'Joining Date', 'Standard', 'Batch', 'Parent Name', 'Parent Mobile', 'Address', 'Admission No'];
}
function importStudentsFromRows(array $rows, int $tid): array {
    $headRow = null; $map = [];
    foreach ($rows as $no => $cells) {
        $lower = array_map(fn($v) => strtolower(trim((string)$v)), $cells);
        if (in_array('full name', $lower, true)) {
            $headRow = $no;
            foreach (studentImportHeaders() as $h) {
                $i = array_search(strtolower($h), $lower, true);
                if ($i !== false) $map[$h] = $i;
            }
            break;
        }
    }
    if ($headRow === null) throw new Exception('Header row not found. Please use the template from this page (first column: Full Name).');
    foreach (['Full Name','Gender','Date of Birth','Standard','Batch','Parent Name','Parent Mobile','Address'] as $need) {
        if (!isset($map[$need])) throw new Exception('Column "' . $need . '" is missing. Please use the template from this page.');
    }
    $standards = []; foreach (q('SELECT id, name FROM standards WHERE tenant_id=? AND deleted_at IS NULL', [$tid]) as $r) $standards[strtolower(trim($r['name']))] = (int)$r['id'];
    $batches = []; foreach (q('SELECT id, name, capacity FROM batches WHERE tenant_id=? AND deleted_at IS NULL', [$tid]) as $r) $batches[strtolower(trim($r['name']))] = $r;
    $added = []; $skipped = []; $errors = []; $seen = [];
    foreach ($rows as $no => $cells) {
        if ($no <= $headRow) continue;
        $get = fn($h) => isset($map[$h]) ? trim((string)($cells[$map[$h]] ?? '')) : '';
        if (implode('', $cells) === '') continue;
        $name = $get('Full Name');
        if (strtolower($name) === 'example student') { $skipped[] = "Row $no: example row skipped."; continue; }
        $gender = ucfirst(strtolower($get('Gender')));
        if ($gender === 'M') $gender = 'Male'; if ($gender === 'F') $gender = 'Female';
        $dob = importDate($get('Date of Birth'));
        $join = $get('Joining Date') === '' ? date('Y-m-d') : importDate($get('Joining Date'));
        $mobile = preg_replace('/\D/', '', preg_replace('/\.0+$/', '', $get('Parent Mobile')));
        if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) $mobile = substr($mobile, 2);
        $adm = $get('Admission No');
        $std = $standards[strtolower($get('Standard'))] ?? 0;
        $batch = $batches[strtolower($get('Batch'))] ?? null;
        $bad = [];
        if ($name === '' || mb_strlen($name) > 100) $bad[] = 'Full Name is missing or too long';
        if (!in_array($gender, ['Male','Female','Other'], true)) $bad[] = 'Gender must be Male, Female or Other';
        if (!$dob || $dob >= date('Y-m-d')) $bad[] = 'Date of Birth is wrong (use DD-MM-YYYY)';
        if (!$join) $bad[] = 'Joining Date is wrong';
        if (!$std) $bad[] = 'Standard "' . $get('Standard') . '" is not in this class';
        if (!$batch) $bad[] = 'Batch "' . $get('Batch') . '" is not in this class';
        if ($get('Parent Name') === '') $bad[] = 'Parent Name is missing';
        if (!preg_match('/^[0-9]{10}$/', $mobile)) $bad[] = 'Parent Mobile must be 10 digits';
        if ($get('Address') === '') $bad[] = 'Address is missing';
        if ($bad) { $errors[] = "Row $no" . ($name ? " ($name)" : '') . ': ' . implode('; ', $bad) . '.'; continue; }
        $key = strtolower($name) . '|' . $mobile;
        $dup = isset($seen[$key])
            || q1('SELECT id FROM students WHERE tenant_id=? AND LOWER(full_name)=? AND parent_mobile=? AND deleted_at IS NULL', [$tid, strtolower($name), $mobile])
            || ($adm !== '' && q1('SELECT id FROM students WHERE tenant_id=? AND admission_no=?', [$tid, $adm]));
        if ($dup) { $skipped[] = "Row $no ($name): already exists (same name + mobile, or same admission no)."; continue; }
        $count = (int)(q1('SELECT COUNT(*) c FROM students WHERE batch_id=? AND tenant_id=? AND status="active" AND deleted_at IS NULL', [$batch['id'], $tid])['c'] ?? 0);
        if (!empty($batch['capacity']) && $count >= (int)$batch['capacity']) { $errors[] = "Row $no ($name): batch \"" . $batch['name'] . '" is full.'; continue; }
        if ($adm === '') {
            $adm = nextAdmissionNo($tid); $try = 0;
            while (q1('SELECT id FROM students WHERE tenant_id=? AND admission_no=?', [$tid, $adm])) $adm .= '-' . (++$try);
        }
        try {
            db()->beginTransaction();
            $st = db()->prepare('INSERT INTO students (tenant_id, admission_no, full_name, gender, dob, standard_id, batch_id, parent_name, parent_mobile, address, joining_date, status, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$tid, $adm, $name, $gender, $dob, $std, (int)$batch['id'], $get('Parent Name'), $mobile, $get('Address'), $join, 'active', currentUser()['id'] ?? null]);
            $sid = (int)db()->lastInsertId();
            execSql('INSERT INTO enrollments (tenant_id, student_id, batch_id, created_by) VALUES (?,?,?,?)', [$tid, $sid, (int)$batch['id'], currentUser()['id'] ?? null]);
            db()->commit();
            $seen[$key] = true; $added[] = "$name ($adm)";
        } catch (Throwable $ex) {
            if (db()->inTransaction()) db()->rollBack();
            $errors[] = "Row $no ($name): could not be saved.";
        }
    }
    return [$added, $skipped, $errors];
}

function pageStudentImport(): void {
    requirePerm('students.create');
    $tid = (int)tenantId(); $result = null; $err = '';
    if (($_GET['action'] ?? '') === 'template') {
        $data = buildXlsx(exportClassName(), 'Student Import', 'Fill one student per row below the headings. Delete or keep the example row, it is skipped. Dates DD-MM-YYYY. Standard and Batch names must match this class exactly. Admission No can stay blank.',
            studentImportHeaders(),
            [['Example Student', 'Male', '15-06-2014', date('d-m-Y'), 'Std 8', 'Std 8 Morning', 'Example Parent', '9876543210', 'Example address', '']], null);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="sanket-student-import-template.xlsx"');
        header('Content-Length: ' . strlen($data));
        echo $data; exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $f = $_FILES['sheet'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $err = 'Please choose the filled Excel file.';
        elseif ((int)$f['size'] > 2 * 1024 * 1024) $err = 'Excel file is larger than 2 MB.';
        elseif (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx') $err = 'Only .xlsx is accepted. In Excel use Save As, Excel Workbook.';
        else {
            try {
                $result = importStudentsFromRows(readXlsxRows($f['tmp_name']), $tid);
                logActivity('import', 'students', null, count($result[0]) . ' students imported from Excel');
            } catch (Throwable $ex) { $err = $ex->getMessage(); }
        }
    }
    renderLayout('Import Students', 'student_import', function () use ($result, $err) {
        echo '<div class="pagehead"><div><h1>Import Students from Excel</h1><p class="muted">Many admissions in one file, with a clear report for every row.</p></div></div>';
        if ($err) echo '<div class="alert alert-error">' . e($err) . '</div>';
        if ($result !== null) {
            [$added, $skipped, $errors] = $result;
            echo '<div class="card"><h2>Import report</h2><p><strong>' . count($added) . ' added · ' . count($skipped) . ' skipped · ' . count($errors) . ' rows with mistakes</strong></p>';
            if ($added) echo '<h3>Added</h3><p>' . e(implode(', ', $added)) . '</p>';
            if ($skipped) { echo '<h3>Skipped</h3>'; foreach ($skipped as $x) echo '<p class="muted">' . e($x) . '</p>'; }
            if ($errors) { echo '<h3>Fix these rows and upload again</h3>'; foreach ($errors as $x) echo '<p>' . e($x) . '</p>'; }
            echo '<p><a class="btn btn-primary" href="?page=students">Open Students</a></p></div>';
        }
        echo '<div class="grid cards" style="margin-top:12px"><div class="card"><h2>1. Get the template</h2>'
            . '<p>Columns: ' . e(implode(', ', studentImportHeaders())) . '.</p>'
            . '<p class="muted">Standard and Batch names must match this class. Dates DD-MM-YYYY. Admission No can stay blank, it is made automatically. A student already here (same name + parent mobile, or same admission no) is skipped, never doubled.</p>'
            . '<p><a class="btn" download href="?page=student_import&action=template">Download Excel template</a></p></div>';
        echo '<div class="card"><h2>2. Upload the filled file</h2>'
            . '<p class="muted">For safety, import does not create student or parent logins and no demo password is made. Logins stay an admin step.</p>'
            . '<form method="post" enctype="multipart/form-data">' . csrfField()
            . '<div class="field"><label>Excel file (.xlsx, max 2 MB) *</label><input type="file" name="sheet" accept=".xlsx" required></div>'
            . '<button class="btn btn-primary">Import students</button></form></div></div>';
    });
}
