<?php
// Masters: academic year, branch, medium, standard, stream, subject, batch, room, fee head, grade.
// Order from the Flow PDF section 5: year -> branch -> medium -> standard -> stream -> subject -> batch -> room -> bench.
function pageMasters(): void {
    $tab = $_GET['tab'] ?? 'years';
    $tabs = [
        'years' => 'Academic Year', 'branches' => 'Branch', 'mediums' => 'Medium',
        'standards' => 'Standard', 'streams' => 'Stream', 'subjects' => 'Subject',
        'fee_heads' => 'Fee Head', 'grades' => 'Grade',
    ];
    echo '<div class="pagehead"><div><h1>Classes & Subjects</h1><p class="muted">Setup order: Academic Year, Branch, Medium, Standard, Stream, Subject, Batch, Room, Bench.</p></div></div>';
    echo '<p class="filters">';
    foreach ($tabs as $k => $v) echo '<a class="btn' . ($tab === $k ? ' btn-primary' : '') . '" href="?page=masters&tab=' . $k . '">' . e($v) . '</a>';
    echo '<a class="btn" href="?page=batches">Batch / Class →</a> <a class="btn" href="?page=rooms">Rooms & Benches →</a></p>';
    $stds = options('standards'); $streams = options('streams');
    $cfgs = [
        'years' => ['table' => 'academic_years', 'title' => 'Academic Year', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name', 'start_date', 'end_date', 'is_current'],
            'fields' => [['name' => 'name', 'label' => 'Year (e.g. 2026-27)', 'required' => true, 'unique' => true], ['name' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true], ['name' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => true, 'validate' => fn($v, $d) => ($d['start_date'] ?? '') && $v <= $d['start_date'] ? 'End date must be after start date.' : null], ['name' => 'is_current', 'label' => 'Current year (1 = yes)', 'type' => 'number']]],
        'branches' => ['table' => 'branches', 'title' => 'Branch', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name', 'address'],
            'fields' => [['name' => 'name', 'label' => 'Branch name', 'required' => true, 'unique' => true], ['name' => 'address', 'label' => 'Address', 'type' => 'textarea', 'full' => true]]],
        'mediums' => ['table' => 'mediums', 'title' => 'Medium', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name'],
            'fields' => [['name' => 'name', 'label' => 'Medium (e.g. Gujarati, English)', 'required' => true, 'unique' => true]]],
        'standards' => ['table' => 'standards', 'title' => 'Standard', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name', 'sort_order'],
            'fields' => [['name' => 'name', 'label' => 'Standard (e.g. Std 8)', 'required' => true, 'unique' => true], ['name' => 'sort_order', 'label' => 'Sort order', 'type' => 'number', 'default' => '0']]],
        'streams' => ['table' => 'streams', 'title' => 'Stream', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name', 'standard_id'],
            'fields' => [['name' => 'name', 'label' => 'Stream (Arts / Commerce / Science)', 'required' => true, 'unique' => true], ['name' => 'standard_id', 'label' => 'Standard (Std 11+ needs stream)', 'type' => 'select', 'options' => $stds]]],
        'subjects' => ['table' => 'subjects', 'title' => 'Subject', 'perm' => 'masters', 'search_cols' => ['name', 'code'], 'list_cols' => ['name', 'code', 'standard_id', 'stream_id'],
            'fields' => [['name' => 'name', 'label' => 'Subject name', 'required' => true], ['name' => 'code', 'label' => 'Subject code', 'required' => true, 'unique' => true], ['name' => 'standard_id', 'label' => 'Standard', 'type' => 'select', 'options' => $stds], ['name' => 'stream_id', 'label' => 'Stream', 'type' => 'select', 'options' => $streams]]],
        'fee_heads' => ['table' => 'fee_heads', 'title' => 'Fee Head', 'perm' => 'fees', 'search_cols' => ['name'], 'list_cols' => ['name'],
            'fields' => [['name' => 'name', 'label' => 'Fee head name', 'required' => true, 'unique' => true]]],
        'grades' => ['table' => 'grades', 'title' => 'Grade', 'perm' => 'exams', 'search_cols' => ['grade'], 'list_cols' => ['grade', 'min_marks', 'max_marks'],
            'fields' => [['name' => 'grade', 'label' => 'Grade (A+, A, B...)', 'required' => true], ['name' => 'min_marks', 'label' => 'Min %', 'type' => 'number', 'required' => true], ['name' => 'max_marks', 'label' => 'Max %', 'type' => 'number', 'required' => true]]],
    ];
    crudPage($cfgs[$tab] ?? $cfgs['years']);
}

function pageBatches(): void {
    $teachers = q('SELECT id, name AS label FROM staff WHERE tenant_id=? AND type="teacher" AND status="active" AND deleted_at IS NULL ORDER BY name', [tenantId()]);
    crudPage([
        'table' => 'batches', 'title' => 'Batch / Class', 'perm' => 'masters', 'search_cols' => ['name'], 'list_cols' => ['name', 'standard_id', 'start_time', 'end_time', 'capacity'],
        'fields' => [
            ['name' => 'name', 'label' => 'Batch name (e.g. Std 8-A Morning)', 'required' => true],
            ['name' => 'academic_year_id', 'label' => 'Academic year', 'type' => 'select', 'options' => options('academic_years')],
            ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => options('branches')],
            ['name' => 'medium_id', 'label' => 'Medium', 'type' => 'select', 'options' => options('mediums')],
            ['name' => 'standard_id', 'label' => 'Standard', 'type' => 'select', 'options' => options('standards'), 'required' => true],
            ['name' => 'stream_id', 'label' => 'Stream', 'type' => 'select', 'options' => options('streams')],
            ['name' => 'start_time', 'label' => 'Start time', 'type' => 'time', 'required' => true],
            ['name' => 'end_time', 'label' => 'End time', 'type' => 'time', 'required' => true, 'validate' => fn($v, $d) => ($d['start_time'] ?? '') && $v <= $d['start_time'] ? 'End time must be after start time.' : null],
            ['name' => 'capacity', 'label' => 'Capacity', 'type' => 'number', 'required' => true, 'default' => '30'],
            ['name' => 'class_teacher_id', 'label' => 'Class teacher', 'type' => 'select', 'options' => $teachers],
        ],
        'format' => [
            'standard_id' => fn($v) => e(q1('SELECT name FROM standards WHERE id=?', [$v])['name'] ?? '-'),
        ],
    ]);
}

function pageRooms(): void {
    $action = $_GET['action'] ?? 'list';
    if ($action === 'generate' && ($bid = (int)($_GET['id'] ?? 0))) {
        requirePerm('bench.create');
        $room = q1('SELECT * FROM rooms WHERE id=? AND tenant_id=? AND deleted_at IS NULL', [$bid, tenantId()]);
        if ($room) {
            execSql('DELETE FROM benches WHERE room_id=? AND tenant_id=?', [$bid, tenantId()]);
            for ($r = 1; $r <= (int)$room['rows_count']; $r++) {
                for ($c = 1; $c <= (int)$room['cols_count']; $c++) {
                    execSql('INSERT INTO benches (tenant_id, room_id, bench_no, row_no, col_no, seats) VALUES (?,?,?,?,?,?)',
                        [tenantId(), $bid, 'R' . $r . 'C' . $c, $r, $c, (int)$room['seats_per_bench']]);
                }
            }
            logActivity('generate', 'benches', $bid, 'Benches generated for room ' . $room['name']);
            flash('success', 'Benches generated: ' . ((int)$room['rows_count'] * (int)$room['cols_count']) . ' benches in ' . $room['name'] . '.');
        }
        header('Location: ?page=rooms'); exit;
    }
    crudPage([
        'table' => 'rooms', 'title' => 'Room', 'perm' => 'bench', 'search_cols' => ['name'], 'list_cols' => ['name', 'branch_id', 'rows_count', 'cols_count', 'seats_per_bench'],
        'fields' => [
            ['name' => 'name', 'label' => 'Room name', 'required' => true, 'unique' => true],
            ['name' => 'branch_id', 'label' => 'Branch', 'type' => 'select', 'options' => options('branches')],
            ['name' => 'rows_count', 'label' => 'Rows (1-30)', 'type' => 'number', 'required' => true, 'default' => '5', 'validate' => fn($v) => ($v < 1 || $v > 30) ? 'Rows must be 1 to 30.' : null],
            ['name' => 'cols_count', 'label' => 'Columns (1-30)', 'type' => 'number', 'required' => true, 'default' => '4', 'validate' => fn($v) => ($v < 1 || $v > 30) ? 'Columns must be 1 to 30.' : null],
            ['name' => 'seats_per_bench', 'label' => 'Seats per bench (1-4)', 'type' => 'number', 'required' => true, 'default' => '2', 'validate' => fn($v) => ($v < 1 || $v > 4) ? 'Seats per bench must be 1 to 4.' : null],
        ],
        'format' => ['branch_id' => fn($v) => e(q1('SELECT name FROM branches WHERE id=?', [$v])['name'] ?? '-')],
    ]);
    // Bench list per room + generate button
    if (($_GET['action'] ?? 'list') === 'list') {
        echo '<div class="card" style="margin-top:16px"><h2>Benches per room</h2>';
        $rooms = q('SELECT * FROM rooms WHERE tenant_id=? AND deleted_at IS NULL ORDER BY name', [tenantId()]);
        foreach ($rooms as $rm) {
            $n = (int)(q1('SELECT COUNT(*) c FROM benches WHERE room_id=? AND deleted_at IS NULL', [$rm['id']])['c'] ?? 0);
            echo '<p><strong>' . e($rm['name']) . '</strong> — ' . $n . ' benches · ' . (int)$rm['rows_count'] . ' rows x ' . (int)$rm['cols_count'] . ' cols · ' . (int)$rm['seats_per_bench'] . ' seats/bench
            <a class="btn btn-sm" href="?page=rooms&action=generate&id=' . (int)$rm['id'] . '" onclick="return confirm(\'Regenerate all benches for this room? Old benches will be replaced.\')">Generate benches</a></p>';
        }
        echo '</div>';
    }
}
