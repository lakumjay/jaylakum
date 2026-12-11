<?php
// Generic tenant-scoped CRUD engine used by masters and simple modules.
// $cfg: table, title, perm (e.g. 'masters'), fields [{name,label,type,required,options,unique}],
// list_cols, search_cols, order, extra_where, after_save callback.
function crudPage(array $cfg): void {
    $table = $cfg['table']; $perm = $cfg['perm']; $title = $cfg['title'];
    $action = $_GET['action'] ?? 'list';
    [$tw, $tp] = tenantWhere();
    $id = (int)($_GET['id'] ?? 0);

    if ($action === 'delete' && $id) {
        requirePerm($perm . '.delete');
        checkCsrf();
        execSql("UPDATE $table SET deleted_at = NOW() WHERE id = ? AND $tw", array_merge([$id], $tp));
        logActivity('delete', $table, $id);
        flash('success', $title . ' hata diya.');
        header('Location: ?page=' . $_GET['page']); exit;
    }

    if (in_array($action, ['add', 'edit'], true)) {
        requirePerm($action === 'add' ? $perm . '.create' : $perm . '.edit');
        $row = $action === 'edit' && $id ? q1("SELECT * FROM $table WHERE id = ? AND $tw AND deleted_at IS NULL", array_merge([$id], $tp)) : null;
        if ($action === 'edit' && !$row) { flash('error', 'Ye jaankari nahi mili. Wapas list se chuno.'); header('Location: ?page=' . $_GET['page']); exit; }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $data = []; $errors = [];
            foreach ($cfg['fields'] as $f) {
                $v = trim((string)($_POST[$f['name']] ?? ''));
                if (($f['required'] ?? false) && $v === '') $errors[] = $f['label'] . ' bharna zaroori hai.';
                if (($f['type'] ?? '') === 'number' && $v !== '' && !is_numeric($v)) $errors[] = $f['label'] . ' me sirf number likho.';
                if (($f['type'] ?? '') === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $errors[] = $f['label'] . ' sahi likho. Example: naam@example.com';
                if (($f['unique'] ?? false) && $v !== '') {
                    $dup = q1("SELECT id FROM $table WHERE {$f['name']} = ? AND id <> ? AND $tw AND deleted_at IS NULL", array_merge([$v, $id], $tp));
                    if ($dup) $errors[] = $f['label'] . ' pehle se hai. Dusra likho.';
                }
                if (($f['validate'] ?? null) && is_callable($f['validate'])) {
                    $err = $f['validate']($v, $data); if ($err) $errors[] = $err;
                }
                $data[$f['name']] = $v === '' ? null : $v;
            }
            if ($errors) {
                foreach ($errors as $er) echo '<div class="alert alert-error">' . e($er) . '</div>';
                $row = array_merge($row ?? [], $data);
            } else {
                $u = currentUser();
                if ($action === 'add') {
                    $cols = array_keys($data);
                    $sql = "INSERT INTO $table (" . implode(',', $cols) . ", tenant_id, created_by) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ", ?, ?)";
                    $st = db()->prepare($sql); $st->execute(array_merge(array_values($data), [tenantId(), $u['id']]));
                    $newId = (int)db()->lastInsertId();
                    if (!empty($cfg['after_save'])) $cfg['after_save']($newId, $data);
                    logActivity('create', $table, $newId);
                    flash('success', $title . ' jud gaya.');
                } else {
                    $sets = implode(' = ?, ', array_keys($data)) . ' = ?';
                    $st = db()->prepare("UPDATE $table SET $sets WHERE id = ? AND $tw");
                    $st->execute(array_merge(array_values($data), [$id], $tp));
                    if (!empty($cfg['after_save'])) $cfg['after_save']($id, $data);
                    logActivity('update', $table, $id);
                    flash('success', $title . ' badal gaya.');
                }
                header('Location: ?page=' . $_GET['page']); exit;
            }
        }
        echo backLink($_GET['page']);
        echo '<div class="card"><h2>' . ($action === 'add' ? 'Naya jodo: ' : 'Badlo: ') . e($title) . '</h2><form method="post" class="formgrid" style="margin-top:14px">' . csrfField();
        foreach ($cfg['fields'] as $f) {
            $v = $row[$f['name']] ?? $f['default'] ?? '';
            echo '<div class="field' . (($f['full'] ?? false) ? ' full' : '') . '"><label>' . e($f['label']) . (($f['required'] ?? false) ? ' <span class="req">*</span>' : '') . '</label>';
            $req = ($f['required'] ?? false) ? ' required' : '';
            $type = $f['type'] ?? 'text';
            if ($type === 'select') {
                echo '<select name="' . e($f['name']) . '"' . $req . '>' . selectOptions($f['options'] ?? [], $v) . '</select>';
            } elseif ($type === 'textarea') {
                echo '<textarea name="' . e($f['name']) . '"' . $req . '>' . e((string)$v) . '</textarea>';
            } elseif ($type === 'date') {
                echo '<input type="date" name="' . e($f['name']) . '" value="' . e((string)$v) . '"' . $req . '>';
            } elseif ($type === 'time') {
                echo '<input type="time" name="' . e($f['name']) . '" value="' . e((string)$v) . '"' . $req . '>';
            } elseif ($type === 'number') {
                echo '<input type="number" step="any" name="' . e($f['name']) . '" value="' . e((string)$v) . '"' . $req . '>';
            } else {
                echo '<input type="' . e($type) . '" name="' . e($f['name']) . '" value="' . e((string)$v) . '"' . $req . '>';
            }
            echo '</div>';
        }
        echo '<div class="field full"><button class="btn btn-primary">' . ($action === 'add' ? 'Jod do' : 'Badlav save karo') . '</button> <a class="btn" href="?page=' . e($_GET['page']) . '">Wapas jao</a></div></form></div>';
        return;
    }

    // LIST
    requirePerm($perm . '.view');
    $search = trim((string)($_GET['q'] ?? ''));
    $where = "deleted_at IS NULL AND $tw";
    $params = $tp;
    if ($search && !empty($cfg['search_cols'])) {
        $where .= ' AND (' . implode(' LIKE ? OR ', $cfg['search_cols']) . ' LIKE ?)';
        foreach ($cfg['search_cols'] as $c) $params[] = '%' . $search . '%';
    }
    if (!empty($cfg['extra_where'])) { $where .= ' AND ' . $cfg['extra_where'][0]; $params = array_merge($params, $cfg['extra_where'][1]); }
    $pageNo = max(1, (int)($_GET['p'] ?? 1)); $per = 20; $off = ($pageNo - 1) * $per;
    $total = (int)(q1("SELECT COUNT(*) c FROM $table WHERE $where", $params)['c'] ?? 0);
    $rows = q("SELECT * FROM $table WHERE $where ORDER BY " . ($cfg['order'] ?? 'id DESC') . " LIMIT $per OFFSET $off", $params);
    $canAdd = can($perm . '.create');
    echo '<div class="pagehead"><div><h1>' . e($title) . 's</h1><p class="muted">' . e($cfg['subtitle'] ?? '') . '</p></div>';
    if ($canAdd) echo '<a class="btn btn-primary" href="?page=' . e($_GET['page']) . '&action=add">+ Naya jodo: ' . e($title) . '</a>';
    echo '</div>';
    echo '<form class="filters" method="get"><input type="hidden" name="page" value="' . e($_GET['page']) . '">
        <input name="q" placeholder="Naam likh kar dhundho" value="' . e($search) . '"><button class="btn">Dhundho</button>
        <button class="btn" type="button" onclick="window.print()">List print karo</button></form>';
    if (false) {
        header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="' . $table . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $cfg['list_cols']);
        foreach ($rows as $r) fputcsv($out, array_map(fn($c) => $r[$c] ?? '', $cfg['list_cols']));
        fclose($out); exit;
    }
    if (!$rows) { echo emptyState('Abhi yahan kuch nahi hai. Upar wale button se pehla jodo.'); return; }
    echo '<div class="tablewrap"><table><thead><tr>';
    foreach ($cfg['list_cols'] as $c) echo '<th>' . e(ucwords(str_replace('_', ' ', $c))) . '</th>';
    echo '<th>Kya karna hai</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($cfg['list_cols'] as $c) {
            $v = $r[$c] ?? '';
            if (isset($cfg['format'][$c])) $v = $cfg['format'][$c]($v, $r);
            echo '<td>' . (is_string($v) && str_starts_with($v, '<') ? $v : e((string)$v)) . '</td>';
        }
        echo '<td class="no-print">';
        if (!empty($cfg['row_link'])) echo '<a class="btn btn-sm" href="' . e($cfg['row_link']['url']) . (int)$r['id'] . '">' . e($cfg['row_link']['label']) . '</a> ';
        if (can($perm . '.edit')) echo '<a class="btn btn-sm" href="?page=' . e($_GET['page']) . '&action=edit&id=' . (int)$r['id'] . '">Badlo</a> ';
        if (can($perm . '.delete')) echo '<form method="post" style="display:inline" onsubmit="return confirm(\'Kya sach me ye hata du?\')"><input type="hidden" name="csrf" value="' . csrf() . '"><input type="hidden" name="page" value="' . e($_GET['page']) . '"><button class="btn btn-sm btn-danger" formaction="?page=' . e($_GET['page']) . '&action=delete&id=' . (int)$r['id'] . '">Hata do</button></form>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
    $pages = (int)ceil($total / $per);
    if ($pages > 1) {
        echo '<p class="muted small">Page ' . $pageNo . ' of ' . $pages . ' · ' . $total . ' cheezein</p>';
        for ($i = 1; $i <= $pages; $i++) echo '<a class="btn btn-sm" href="?page=' . e($_GET['page']) . '&p=' . $i . ($search ? '&q=' . urlencode($search) : '') . '">' . $i . '</a> ';
    }
}
