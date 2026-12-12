<?php
declare(strict_types=1);

/**
 * Gujarati settings: business and logo, jar and capsule settings, water
 * types and prices, customer types, payment modes with cash flag and
 * account, expense categories, number prefixes, stock thresholds, Sunday
 * closing, negative stock, financial year, invoice footer, suppliers,
 * backup and restore.
 *
 * Dropdowns are dynamic because every form in the app queries these
 * tables: a new payment mode or expense category appears everywhere at
 * once, with no code change.
 */

/** @return array<string,array{table:string,label:string,singular:string,refs:list<array{0:string,1:string}>}> */
function se_lists(): array
{
    return [
        'payment_modes' => [
            'table' => 'payment_modes', 'label' => 'ચુકવણીની રીત અને ખાતાં',
            'singular' => 'રીત',
            'refs' => [['payments', 'mode_id'], ['expenses', 'mode_id'], ['retail_sales', 'mode_id']],
        ],
        'expense_categories' => [
            'table' => 'expense_categories', 'label' => 'ખર્ચના પ્રકાર',
            'singular' => 'ખર્ચનો પ્રકાર',
            'refs' => [['expenses', 'category_id']],
        ],
        'customer_types' => [
            'table' => 'customer_types', 'label' => 'ગ્રાહકના પ્રકાર',
            'singular' => 'ગ્રાહકનો પ્રકાર',
            'refs' => [['customers', 'type_id']],
        ],
    ];
}

function se_reference_count(array $refs, int $id): int
{
    $n = 0;
    foreach ($refs as [$table, $column]) {
        // Table and column names come from se_lists above, never from input.
        $n += (int)val("SELECT COUNT(*) FROM $table WHERE $column = ?", [$id]);
    }
    return $n;
}

function se_make_slug(string $table, string $given, string $prefix): ?string
{
    $slug = strtolower(trim($given));
    if ($slug === '') {
        $slug = $prefix . '_' . date('ymdHis');
    }
    if (!preg_match('/^[a-z0-9_]{2,40}$/', $slug)) {
        return null;
    }
    $base = $slug;
    $i = 2;
    while (row("SELECT id FROM $table WHERE slug = ?", [$slug]) !== null) {
        $slug = $base . '_' . $i;
        $i++;
    }
    return $slug;
}

/**
 * Split a SQL dump into statements, respecting quotes, backticks and
 * comments. Good enough for the backup this app itself writes and for a
 * plain mysqldump of these tables.
 *
 * @return list<string>
 */
function se_sql_statements(string $sql): array
{
    $statements = [];
    $current = '';
    $len = strlen($sql);
    $quote = null;
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($quote !== null) {
            $current .= $ch;
            if ($ch === '\\' && $quote !== '`' && $next !== '') {
                $current .= $next;
                $i++;
                continue;
            }
            if ($ch === $quote) {
                if ($next === $quote) { // doubled quote inside a string
                    $current .= $next;
                    $i++;
                    continue;
                }
                $quote = null;
            }
            continue;
        }

        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $quote = $ch;
            $current .= $ch;
            continue;
        }
        if (($ch === '-' && $next === '-') || $ch === '#') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }
        if ($ch === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) {
                break;
            }
            // Keep MySQL conditional comments, they carry real settings.
            if (($sql[$i + 2] ?? '') === '!') {
                $current .= substr($sql, $i, $end - $i + 2);
            }
            $i = $end + 1;
            continue;
        }
        if ($ch === ';') {
            $stmt = trim($current);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $current = '';
            continue;
        }
        $current .= $ch;
    }
    $stmt = trim($current);
    if ($stmt !== '') {
        $statements[] = $stmt;
    }
    return $statements;
}

function page_settings(): void
{
    // Backup download leaves before any layout HTML.
    if (getp('export') === 'backup') {
        require_can('backup.manage');
        audit('settings', 'backup_download', 'backup');
        $sql = backup_sql();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="water_backup_'
            . date('Ymd_His') . '.sql"');
        header('Content-Length: ' . strlen($sql));
        echo $sql;
        exit;
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');
        $id = (int)post('id');

        if ($action === 'save_general') {
            require_can('settings.edit');
            $business = trim(post('business_name'));
            if ($business === '') {
                flash('ધંધાનું નામ લખવું જરૂરી છે.', 'error');
                redirect('settings');
            }
            $numbers = [
                'jar_litres' => ['જારના લિટર', 0.1, 1000.0],
                'jars_per_capsule' => ['એક કેપ્સ્યુલમાં જાર', 0.0, 10000.0],
                'capsule_price' => ['કેપ્સ્યુલનો ભાવ', 0.0, 1000000.0],
                'low_jar_stock' => ['જાર ઓછા થવાની હદ', 0.0, 1000000.0],
                'low_capsule_stock' => ['કેપ્સ્યુલ ઓછી થવાની હદ', 0.0, 1000000.0],
            ];
            $values = ['business_name' => $business];
            foreach ($numbers as $key => [$label, $min, $max]) {
                $raw = trim(post($key));
                if (!is_numeric($raw) || (float)$raw < $min || (float)$raw > $max) {
                    flash($label . ' સાચા લખો.', 'error');
                    redirect('settings');
                }
                $values[$key] = (string)(0 + $raw);
            }
            foreach (['order_prefix' => 'ઓર્ડર નંબરની શરૂઆત', 'bill_prefix' => 'બિલ નંબરની શરૂઆત'] as $key => $label) {
                $prefix = trim(post($key));
                if (!preg_match('/^[A-Za-z0-9\-_]{1,12}$/', $prefix)) {
                    flash($label . ' અંગ્રેજી અક્ષર કે આંકડામાં 12 અક્ષર સુધી રાખો.', 'error');
                    redirect('settings');
                }
                $values[$key] = $prefix;
            }
            $fy = (int)post('financial_year_start_month', '4');
            if ($fy < 1 || $fy > 12) {
                flash('નાણાકીય વર્ષનો મહિનો પસંદ કરો.', 'error');
                redirect('settings');
            }
            $values['financial_year_start_month'] = (string)$fy;
            $values['sunday_closed'] = post('sunday_closed') === '1' ? '1' : '0';
            $values['allow_negative_stock'] = post('allow_negative_stock') === '1' ? '1' : '0';
            $values['invoice_footer'] = trim(post('invoice_footer'));

            if (post('remove_logo') === '1') {
                $values['logo_path'] = '';
            } else {
                try {
                    $logo = upload_file('logo', 'settings');
                } catch (Throwable $ex) {
                    flash('લોગો ચડ્યો નહીં: ' . $ex->getMessage(), 'error');
                    redirect('settings');
                }
                if ($logo !== null) {
                    $values['logo_path'] = $logo;
                }
            }
            $old = [];
            foreach ($values as $key => $value) {
                $old[$key] = setting($key, '');
                set_setting($key, $value);
            }
            audit('settings', 'general', 'settings', $old, $values);
            flash('સેટિંગ સાચવ્યું.');
            redirect('settings');
        }

        if ($action === 'save_water_type') {
            require_can('settings.edit');
            $name = trim(post('name_gu'));
            $jarPrice = trim(post('jar_price', '0'));
            $litrePrice = trim(post('litre_price', '0'));
            if ($name === '' || !is_numeric($jarPrice) || !is_numeric($litrePrice)
                || (float)$jarPrice < 0 || (float)$litrePrice < 0) {
                flash('નામ અને ભાવ સાચા લખો.', 'error');
                redirect('settings', ['tab' => 'water']);
            }
            $data = [
                'name_gu' => $name,
                'jar_price' => round((float)$jarPrice, 2),
                'litre_price' => round((float)$litrePrice, 2),
                'active' => post('active', '1') === '1' ? 1 : 0,
                'sort' => (int)post('sort'),
            ];
            if ($id > 0) {
                $old = row('SELECT * FROM water_types WHERE id = ?', [$id]);
                if ($old === null) {
                    flash('પાણીનો પ્રકાર મળ્યો નથી.', 'error');
                    redirect('settings', ['tab' => 'water']);
                }
                update_row('water_types', $id, $data);
                audit('settings', 'water_type_edit', 'water_type:' . $id, $old, $data);
                flash('પાણીનો પ્રકાર સાચવ્યો. જૂના બિલના ભાવ બદલાશે નહીં.');
            } else {
                $slug = se_make_slug('water_types', post('slug'), 'water');
                if ($slug === null) {
                    flash('કોડ નાના અંગ્રેજી અક્ષર, આંકડા કે અન્ડરસ્કોરમાં રાખો.', 'error');
                    redirect('settings', ['tab' => 'water']);
                }
                $newId = insert('water_types', $data + ['slug' => $slug]);
                audit('settings', 'water_type_add', 'water_type:' . $newId, null, $data + ['slug' => $slug]);
                flash('પાણીનો પ્રકાર ઉમેરાયો.');
            }
            redirect('settings', ['tab' => 'water']);
        }

        if ($action === 'delete_water_type') {
            require_can('settings.edit');
            $type = row('SELECT * FROM water_types WHERE id = ?', [$id]);
            if ($type === null) {
                flash('પાણીનો પ્રકાર મળ્યો નથી.', 'error');
                redirect('settings', ['tab' => 'water']);
            }
            $refs = se_reference_count([
                ['order_items', 'water_type_id'], ['stock_movements', 'water_type_id'],
                ['water_production', 'water_type_id'], ['retail_sales', 'water_type_id'],
                ['recurring_items', 'water_type_id'],
            ], $id);
            if ($refs > 0) {
                update_row('water_types', $id, ['active' => 0]);
                audit('settings', 'water_type_deactivate', 'water_type:' . $id, $type, ['active' => 0]);
                flash('આ પ્રકાર ' . num($refs) . ' એન્ટ્રીમાં વપરાયો છે, એટલે કાઢવાને બદલે બંધ કર્યો.');
            } else {
                q('DELETE FROM water_types WHERE id = ?', [$id]);
                audit('settings', 'water_type_delete', 'water_type:' . $id, $type, null);
                flash('પાણીનો પ્રકાર કાઢ્યો.');
            }
            redirect('settings', ['tab' => 'water']);
        }

        if ($action === 'save_list' || $action === 'delete_list') {
            require_can('settings.edit');
            $key = post('list');
            $lists = se_lists();
            if (!isset($lists[$key])) {
                flash('અજાણી યાદી.', 'error');
                redirect('settings', ['tab' => 'lists']);
            }
            $cfg = $lists[$key];
            $table = $cfg['table'];

            if ($action === 'delete_list') {
                $item = row("SELECT * FROM $table WHERE id = ?", [$id]);
                if ($item === null) {
                    flash('એન્ટ્રી મળી નથી.', 'error');
                    redirect('settings', ['tab' => 'lists']);
                }
                $refs = se_reference_count($cfg['refs'], $id);
                if ($refs > 0) {
                    update_row($table, $id, ['active' => 0]);
                    audit('settings', $key . '_deactivate', $key . ':' . $id, $item, ['active' => 0]);
                    flash('આ ' . num($refs) . ' એન્ટ્રીમાં વપરાયું છે, એટલે કાઢવાને બદલે બંધ કર્યું.');
                } else {
                    q("DELETE FROM $table WHERE id = ?", [$id]);
                    audit('settings', $key . '_delete', $key . ':' . $id, $item, null);
                    flash('કાઢી નાખ્યું.');
                }
                redirect('settings', ['tab' => 'lists']);
            }

            $name = trim(post('name_gu'));
            if ($name === '') {
                flash('નામ લખો.', 'error');
                redirect('settings', ['tab' => 'lists']);
            }
            $data = [
                'name_gu' => $name,
                'active' => post('active', '1') === '1' ? 1 : 0,
                'sort' => (int)post('sort'),
            ];
            if ($key === 'payment_modes') {
                $data['is_cash'] = post('is_cash') === '1' ? 1 : 0;
                $data['account_name'] = trim(post('account_name')) !== ''
                    ? trim(post('account_name')) : null;
            }
            if ($id > 0) {
                $old = row("SELECT * FROM $table WHERE id = ?", [$id]);
                if ($old === null) {
                    flash('એન્ટ્રી મળી નથી.', 'error');
                    redirect('settings', ['tab' => 'lists']);
                }
                update_row($table, $id, $data);
                audit('settings', $key . '_edit', $key . ':' . $id, $old, $data);
                flash('સાચવ્યું.');
            } else {
                $slug = se_make_slug($table, post('slug'), $key);
                if ($slug === null) {
                    flash('કોડ નાના અંગ્રેજી અક્ષર, આંકડા કે અન્ડરસ્કોરમાં રાખો.', 'error');
                    redirect('settings', ['tab' => 'lists']);
                }
                $newId = insert($table, $data + ['slug' => $slug]);
                audit('settings', $key . '_add', $key . ':' . $newId, null, $data + ['slug' => $slug]);
                flash('ઉમેરાયું. હવે એ સંબંધિત દરેક ફોર્મમાં તરત દેખાશે.');
            }
            redirect('settings', ['tab' => 'lists']);
        }

        if ($action === 'save_supplier' || $action === 'delete_supplier') {
            require_can('settings.edit');
            if ($action === 'delete_supplier') {
                $supplier = row('SELECT * FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$id]);
                if ($supplier === null) {
                    flash('સપ્લાયર મળ્યો નથી.', 'error');
                    redirect('settings', ['tab' => 'suppliers']);
                }
                soft_delete('suppliers', $id);
                audit('settings', 'supplier_delete', 'supplier:' . $id, $supplier, null);
                flash('સપ્લાયર યાદીમાંથી કાઢ્યો. જૂની ખરીદી રહેશે.');
                redirect('settings', ['tab' => 'suppliers']);
            }
            $name = trim(post('name'));
            if ($name === '') {
                flash('સપ્લાયરનું નામ લખો.', 'error');
                redirect('settings', ['tab' => 'suppliers']);
            }
            $data = [
                'name' => $name,
                'phone' => trim(post('phone')) !== '' ? trim(post('phone')) : null,
                'address' => trim(post('address')) !== '' ? trim(post('address')) : null,
                'active' => post('active', '1') === '1' ? 1 : 0,
            ];
            if ($id > 0) {
                $old = row('SELECT * FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$id]);
                if ($old === null) {
                    flash('સપ્લાયર મળ્યો નથી.', 'error');
                    redirect('settings', ['tab' => 'suppliers']);
                }
                update_row('suppliers', $id, $data);
                audit('settings', 'supplier_edit', 'supplier:' . $id, $old, $data);
                flash('સપ્લાયર સાચવ્યો.');
            } else {
                $newId = insert('suppliers', $data);
                audit('settings', 'supplier_add', 'supplier:' . $newId, null, $data);
                flash('સપ્લાયર ઉમેરાયો.');
            }
            redirect('settings', ['tab' => 'suppliers']);
        }

        if ($action === 'restore') {
            require_can('backup.manage');
            if (post('confirm_text') !== 'RESTORE' || post('confirm_check') !== '1') {
                flash('રિસ્ટોર કરવા RESTORE લખો અને ખાતરીનું ખાનું પણ ટિક કરો.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            $file = $_FILES['sql_file'] ?? null;
            if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || empty($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
                flash('ફાઇલ ચડી નથી. ફરી પસંદ કરો.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            if (strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'sql') {
                flash('ફક્ત .sql બેકઅપ ફાઇલ ચાલશે.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            $size = (int)($file['size'] ?? 0);
            if ($size <= 0 || $size > 20 * 1024 * 1024) {
                flash('ફાઇલ ખાલી છે અથવા 20 MB કરતાં મોટી છે.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            $sql = (string)file_get_contents((string)$file['tmp_name']);
            $statements = se_sql_statements($sql);
            if ($statements === []) {
                flash('ફાઇલમાં એક પણ SQL એન્ટ્રી નથી.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            // Allowlist, checked for the whole file before one statement
            // runs: only this app's own tables, only the statement shapes
            // our backup (or a plain mysqldump of these tables) writes.
            $known = ['settings','counters','roles','role_permissions','users','people',
                'payment_modes','expense_categories','customer_types','water_types','suppliers',
                'customers','vehicles','stock_movements','water_production','inventory_purchases',
                'jar_returns','recurring_orders','recurring_items','recurring_skips','orders',
                'order_items','retail_sales','bills','payments','expenses','vehicle_logs',
                'cash_closings','reminders','activity_log'];
            $tableRe = '`?(?:' . implode('|', $known) . ')`?';
            $allowed = [
                '/^SET\s+(NAMES|FOREIGN_KEY_CHECKS|TIME_ZONE)\b/i',
                '/^\/\*!\d+\s+SET\b.*\*\/$/s',
                '/^DROP\s+TABLE\s+IF\s+EXISTS\s+' . $tableRe . '$/i',
                '/^CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?' . $tableRe . '\s*\(/i',
                '/^INSERT\s+INTO\s+' . $tableRe . '\s*(\(|VALUES\b)/i',
                '/^LOCK\s+TABLES\s+' . $tableRe . '\s+WRITE$/i',
                '/^UNLOCK\s+TABLES$/i',
                '/^ALTER\s+TABLE\s+' . $tableRe . '\s+(DISABLE|ENABLE)\s+KEYS$/i',
                '/^\/\*!\d+\s+ALTER\s+TABLE\s+' . $tableRe . '\s+(DISABLE|ENABLE)\s+KEYS\s+\*\/$/i',
            ];
            foreach ($statements as $stmt) {
                $okStmt = false;
                foreach ($allowed as $re) {
                    if (preg_match($re, trim($stmt))) { $okStmt = true; break; }
                }
                if (!$okStmt) {
                    flash('આ ફાઇલ આ સિસ્ટમનું બેકઅપ નથી, એટલે કંઈ પણ ચલાવ્યું નથી. '
                        . 'આ જ સિસ્ટમમાંથી ઉતારેલું બેકઅપ ચડાવો.', 'error');
                    redirect('settings', ['tab' => 'backup']);
                }
            }
            $pdo = db();
            $done = 0;
            $skipped = 0;
            $failure = '';
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach ($statements as $stmt) {
                    $pdo->exec($stmt);
                    $done++;
                }
            } catch (Throwable $ex) {
                $failure = $ex->getMessage();
            } finally {
                try {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                } catch (Throwable) {
                    // The connection is already unusable; the message below says so.
                }
            }
            try {
                audit('settings', 'restore', 'backup', null, [
                    'statements' => $done, 'skipped' => $skipped,
                    'file' => (string)($file['name'] ?? ''), 'error' => $failure,
                ]);
            } catch (Throwable) {
                // activity_log may not exist if the restore stopped early.
            }
            if ($failure !== '') {
                flash('રિસ્ટોર અધવચ્ચે અટક્યું. ' . num($done) . ' એન્ટ્રી ચાલી, પછી ભૂલ: ' . $failure
                    . ' રિસ્ટોર પહેલાનું બેકઅપ ફરી ચડાવો.', 'error');
                redirect('settings', ['tab' => 'backup']);
            }
            flash('રિસ્ટોર થઈ ગયું. ' . num($done) . ' એન્ટ્રી ચાલી'
                . ($skipped > 0 ? ', ' . num($skipped) . ' ડેટાબેઝ સ્તરની એન્ટ્રી છોડી દીધી' : '')
                . '. લોગિન બેકઅપ વખતનું થઈ ગયું હોઈ શકે, જરૂર પડે તો ફરી લોગિન કરો.');
            redirect('settings', ['tab' => 'backup']);
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('settings');
    }

    $tabs = [
        'general' => 'ધંધો અને નિયમો',
        'water' => 'પાણીના પ્રકાર અને ભાવ',
        'lists' => 'યાદીઓ',
        'suppliers' => 'સપ્લાયર',
        'backup' => 'બેકઅપ અને રિસ્ટોર',
    ];
    $tab = isset($tabs[getp('tab')]) ? getp('tab') : 'general';
    ?>
<div class="page-head"><h1>સેટિંગ</h1></div>
<div class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="tab<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('settings', ['tab' => $k])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>
    <?php
    match ($tab) {
        'water' => se_water_tab(),
        'lists' => se_lists_tab(),
        'suppliers' => se_suppliers_tab(),
        'backup' => se_backup_tab(),
        default => se_general_tab(),
    };
}

function se_general_tab(): void
{
    $months = [1 => 'જાન્યુઆરી', 2 => 'ફેબ્રુઆરી', 3 => 'માર્ચ', 4 => 'એપ્રિલ', 5 => 'મે',
        6 => 'જૂન', 7 => 'જુલાઈ', 8 => 'ઓગસ્ટ', 9 => 'સપ્ટેમ્બર', 10 => 'ઓક્ટોબર',
        11 => 'નવેમ્બર', 12 => 'ડિસેમ્બર'];
    $logo = setting('logo_path', '');
    $editable = can('settings.edit');
    ?>
<div class="card">
  <h2>ધંધો અને નિયમો</h2>
  <?php if (!$editable): ?><p class="muted">તમને સેટિંગ જોવાની પરવાનગી છે, બદલવાની નથી.</p><?php endif; ?>
  <form class="form" method="post" action="<?= e(url('settings')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_general">
    <div class="row">
      <div class="field"><label for="sg-name">ધંધાનું નામ</label>
        <input class="input" id="sg-name" name="business_name" type="text"
               value="<?= e(setting('business_name', '')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-logo">લોગો</label>
        <input class="input" id="sg-logo" name="logo" type="file" accept="image/*"<?= $editable ? '' : ' disabled' ?>>
        <?php if ($logo !== ''): ?>
          <span class="flex gap"><img src="<?= e($logo) ?>" alt="" style="max-height:48px">
          <label><input type="checkbox" name="remove_logo" value="1"> લોગો કાઢો</label></span>
        <?php endif; ?>
      </div>
    </div>
    <div class="row">
      <div class="field"><label for="sg-litres">એક જારમાં લિટર</label>
        <input class="input" id="sg-litres" name="jar_litres" type="number" step="0.01" min="0.1"
               value="<?= e(setting('jar_litres', '20')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-jpc">એક કેપ્સ્યુલમાં જાર</label>
        <input class="input" id="sg-jpc" name="jars_per_capsule" type="number" step="0.01" min="0"
               value="<?= e(setting('jars_per_capsule', '1')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-caprice">કેપ્સ્યુલનો ભાવ ₹</label>
        <input class="input" id="sg-caprice" name="capsule_price" type="number" step="0.01" min="0"
               value="<?= e(setting('capsule_price', '0')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
    </div>
    <div class="row">
      <div class="field"><label for="sg-order">ઓર્ડર નંબરની શરૂઆત</label>
        <input class="input" id="sg-order" name="order_prefix" type="text"
               value="<?= e(setting('order_prefix', 'ORD')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-bill">બિલ નંબરની શરૂઆત</label>
        <input class="input" id="sg-bill" name="bill_prefix" type="text"
               value="<?= e(setting('bill_prefix', 'BILL')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-fy">નાણાકીય વર્ષ કયા મહિનાથી</label>
        <select id="sg-fy" name="financial_year_start_month"<?= $editable ? '' : ' disabled' ?>>
          <?php foreach ($months as $n => $label): ?>
            <option value="<?= $n ?>"<?= (int)setting('financial_year_start_month', '4') === $n ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></div>
    </div>
    <div class="row">
      <div class="field"><label for="sg-lowjar">જાર આટલાથી ઓછા થાય તો યાદ</label>
        <input class="input" id="sg-lowjar" name="low_jar_stock" type="number" step="1" min="0"
               value="<?= e(setting('low_jar_stock', '10')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
      <div class="field"><label for="sg-lowcap">કેપ્સ્યુલ આટલાથી ઓછી થાય તો યાદ</label>
        <input class="input" id="sg-lowcap" name="low_capsule_stock" type="number" step="1" min="0"
               value="<?= e(setting('low_capsule_stock', '20')) ?>" required<?= $editable ? '' : ' disabled' ?>></div>
    </div>
    <div class="row">
      <div class="field">
        <label><input type="checkbox" name="sunday_closed" value="1"
          <?= setting('sunday_closed', '0') === '1' ? ' checked' : '' ?><?= $editable ? '' : ' disabled' ?>>
          રવિવારે બંધ (રોજના ઓર્ડર રવિવારે ન બને)</label>
      </div>
      <div class="field">
        <label><input type="checkbox" name="allow_negative_stock" value="1"
          <?= setting('allow_negative_stock', '0') === '1' ? ' checked' : '' ?><?= $editable ? '' : ' disabled' ?>>
          સ્ટોક ઓછો હોય તોય ડિલિવરી થવા દો</label>
        <span class="muted">બંધ હોય તો સ્ટોક ન હોય એવી ડિલિવરી અટકશે અને કારણ દેખાશે.</span>
      </div>
    </div>
    <div class="field"><label for="sg-footer">બિલની નીચે લખવાનું</label>
      <textarea id="sg-footer" name="invoice_footer" rows="3"<?= $editable ? '' : ' disabled' ?>><?= e(setting('invoice_footer', '')) ?></textarea></div>
    <?php if ($editable): ?><button class="btn btn-primary" type="submit">સેટિંગ સાચવો</button><?php endif; ?>
  </form>
  <p class="muted mt">ભાવ બદલવાથી જૂના બિલ બદલાતા નથી. દરેક બિલમાં એ વખતનો ભાવ સચવાયેલો રહે છે.
     સ્ટાફ, ડ્રાઇવર, રિક્ષાના નંબર અને પરવાનગીઓ એમના પોતાના પાના પર છે.</p>
  <p class="flex gap">
    <a class="btn btn-sm btn-ghost" href="<?= e(url('staff', ['tab' => 'people'])) ?>">સ્ટાફ અને ડ્રાઇવર</a>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('staff', ['tab' => 'roles'])) ?>">ભૂમિકા અને પરવાનગી</a>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('vehicles')) ?>">રિક્ષાના નંબર</a>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('reminders')) ?>">યાદ અપાવનાર</a>
  </p>
</div>
    <?php
}

function se_water_tab(): void
{
    $types = rows('SELECT * FROM water_types ORDER BY sort, id');
    $editId = (int)getp('edit');
    $editing = $editId > 0 ? row('SELECT * FROM water_types WHERE id = ?', [$editId]) : null;
    ?>
<?php if (can('settings.edit')): ?>
<div class="card mb">
  <h2><?= $editing === null ? 'નવો પાણીનો પ્રકાર' : 'પ્રકાર સુધારો' ?></h2>
  <form class="form" method="post" action="<?= e(url('settings')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_water_type">
    <input type="hidden" name="id" value="<?= $editing === null ? 0 : (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label for="sw-name">નામ</label>
        <input class="input" id="sw-name" name="name_gu" type="text" value="<?= e($editing['name_gu'] ?? '') ?>"
               placeholder="સામાન્ય, ઠંડું, ગરમ" required></div>
      <?php if ($editing === null): ?>
      <div class="field"><label for="sw-slug">કોડ (ખાલી રાખશો તો આપોઆપ)</label>
        <input class="input" id="sw-slug" name="slug" type="text" placeholder="cold"></div>
      <?php endif; ?>
      <div class="field"><label for="sw-jar">જારનો ભાવ ₹</label>
        <input class="input" id="sw-jar" name="jar_price" type="number" step="0.01" min="0"
               value="<?= e($editing['jar_price'] ?? '0') ?>" required></div>
      <div class="field"><label for="sw-litre">લિટરનો ભાવ ₹</label>
        <input class="input" id="sw-litre" name="litre_price" type="number" step="0.01" min="0"
               value="<?= e($editing['litre_price'] ?? '0') ?>" required></div>
      <div class="field"><label for="sw-sort">ક્રમ</label>
        <input class="input" id="sw-sort" name="sort" type="number" step="1" value="<?= e($editing['sort'] ?? '0') ?>"></div>
      <div class="field"><label for="sw-active">સ્થિતિ</label>
        <select id="sw-active" name="active">
          <option value="1"<?= (int)($editing['active'] ?? 1) === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)($editing['active'] ?? 1) === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <button class="btn btn-primary" type="submit">સાચવો</button>
    <?php if ($editing !== null): ?>
      <a class="btn btn-ghost" href="<?= e(url('settings', ['tab' => 'water'])) ?>">રદ કરો</a>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php if ($types === []): ?>
  <div class="empty">પાણીનો એક પણ પ્રકાર નથી.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>નામ</th><th>કોડ</th><th class="right">જારનો ભાવ</th><th class="right">લિટરનો ભાવ</th>
    <th>ક્રમ</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($types as $t): ?>
    <tr>
      <td><?= e($t['name_gu']) ?></td><td><?= e($t['slug']) ?></td>
      <td class="right"><?= e(money($t['jar_price'])) ?></td>
      <td class="right"><?= e(money($t['litre_price'])) ?></td>
      <td><?= e(num($t['sort'])) ?></td>
      <td><span class="badge <?= (int)$t['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
        <?= (int)$t['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span></td>
      <td class="right"><span class="flex gap">
        <?php if (can('settings.edit')): ?>
          <a class="btn btn-sm btn-ghost"
             href="<?= e(url('settings', ['tab' => 'water', 'edit' => (int)$t['id']])) ?>">સુધારો</a>
          <form method="post" action="<?= e(url('settings')) ?>"
                data-confirm="આ પ્રકાર કાઢવો છે? વપરાયેલો હશે તો ફક્ત બંધ થશે.">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_water_type">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
          </form>
        <?php endif; ?>
      </span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
    <?php
}

function se_lists_tab(): void
{
    $editList = getp('list');
    $editId = (int)getp('edit');
    foreach (se_lists() as $key => $cfg) {
        $items = rows("SELECT * FROM {$cfg['table']} ORDER BY sort, id");
        $editing = ($editList === $key && $editId > 0)
            ? row("SELECT * FROM {$cfg['table']} WHERE id = ?", [$editId])
            : null;
        ?>
<div class="card mb">
  <h2><?= e($cfg['label']) ?></h2>
  <?php if ($key === 'payment_modes'): ?>
    <p class="muted">રોકડ ખાનું ટિક હોય એ રીત હાથમાં રોકડમાં ગણાય છે, બાકીની ઓનલાઇન કે બેંકમાં.</p>
  <?php endif; ?>
  <?php if (can('settings.edit')): ?>
  <form class="form mb" method="post" action="<?= e(url('settings')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_list">
    <input type="hidden" name="list" value="<?= e($key) ?>">
    <input type="hidden" name="id" value="<?= $editing === null ? 0 : (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label>નામ</label>
        <input class="input" name="name_gu" type="text" value="<?= e($editing['name_gu'] ?? '') ?>" required></div>
      <?php if ($editing === null): ?>
      <div class="field"><label>કોડ (ખાલી રાખશો તો આપોઆપ)</label>
        <input class="input" name="slug" type="text"></div>
      <?php endif; ?>
      <?php if ($key === 'payment_modes'): ?>
      <div class="field"><label>ખાતાનું નામ</label>
        <input class="input" name="account_name" type="text" value="<?= e($editing['account_name'] ?? '') ?>"
               placeholder="બેંક કે UPI નું નામ"></div>
      <div class="field"><label><input type="checkbox" name="is_cash" value="1"
        <?= (int)($editing['is_cash'] ?? 0) === 1 ? ' checked' : '' ?>> રોકડ છે</label></div>
      <?php endif; ?>
      <div class="field"><label>ક્રમ</label>
        <input class="input" name="sort" type="number" step="1" value="<?= e($editing['sort'] ?? '0') ?>"></div>
      <div class="field"><label>સ્થિતિ</label>
        <select name="active">
          <option value="1"<?= (int)($editing['active'] ?? 1) === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)($editing['active'] ?? 1) === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing === null ? 'ઉમેરો' : 'સાચવો' ?></button>
    <?php if ($editing !== null): ?>
      <a class="btn btn-ghost" href="<?= e(url('settings', ['tab' => 'lists'])) ?>">રદ કરો</a>
    <?php endif; ?>
  </form>
  <?php endif; ?>

  <?php if ($items === []): ?>
    <div class="empty">આ યાદી ખાલી છે.</div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>નામ</th><th>કોડ</th>
      <?php if ($key === 'payment_modes'): ?><th>રોકડ</th><th>ખાતું</th><?php endif; ?>
      <th>ક્રમ</th><th>સ્થિતિ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?= e($item['name_gu']) ?></td>
        <td><?= e($item['slug'] ?? '-') ?></td>
        <?php if ($key === 'payment_modes'): ?>
          <td><?= (int)($item['is_cash'] ?? 0) === 1 ? 'હા' : 'ના' ?></td>
          <td><?= e($item['account_name'] ?? '-') ?></td>
        <?php endif; ?>
        <td><?= e(num($item['sort'])) ?></td>
        <td><span class="badge <?= (int)$item['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
          <?= (int)$item['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span></td>
        <td class="right"><span class="flex gap">
          <?php if (can('settings.edit')): ?>
            <a class="btn btn-sm btn-ghost"
               href="<?= e(url('settings', ['tab' => 'lists', 'list' => $key, 'edit' => (int)$item['id']])) ?>">સુધારો</a>
            <form method="post" action="<?= e(url('settings')) ?>"
                  data-confirm="આ કાઢવું છે? વપરાયેલું હશે તો ફક્ત બંધ થશે.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_list">
              <input type="hidden" name="list" value="<?= e($key) ?>">
              <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
              <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
            </form>
          <?php endif; ?>
        </span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
        <?php
    }
}

function se_suppliers_tab(): void
{
    $suppliers = rows('SELECT * FROM suppliers WHERE deleted_at IS NULL ORDER BY active DESC, name');
    $editId = (int)getp('edit');
    $editing = $editId > 0
        ? row('SELECT * FROM suppliers WHERE id = ? AND deleted_at IS NULL', [$editId])
        : null;
    ?>
<?php if (can('settings.edit')): ?>
<div class="card mb">
  <h2><?= $editing === null ? 'નવો સપ્લાયર' : 'સપ્લાયર સુધારો' ?></h2>
  <form class="form" method="post" action="<?= e(url('settings')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_supplier">
    <input type="hidden" name="id" value="<?= $editing === null ? 0 : (int)$editing['id'] ?>">
    <div class="row">
      <div class="field"><label for="ss-name">નામ</label>
        <input class="input" id="ss-name" name="name" type="text" value="<?= e($editing['name'] ?? '') ?>" required></div>
      <div class="field"><label for="ss-phone">મોબાઇલ</label>
        <input class="input" id="ss-phone" name="phone" type="tel" value="<?= e($editing['phone'] ?? '') ?>"></div>
      <div class="field"><label for="ss-active">સ્થિતિ</label>
        <select id="ss-active" name="active">
          <option value="1"<?= (int)($editing['active'] ?? 1) === 1 ? ' selected' : '' ?>>ચાલુ</option>
          <option value="0"<?= (int)($editing['active'] ?? 1) === 0 ? ' selected' : '' ?>>બંધ</option>
        </select></div>
    </div>
    <div class="field"><label for="ss-address">સરનામું</label>
      <input class="input" id="ss-address" name="address" type="text" value="<?= e($editing['address'] ?? '') ?>"></div>
    <button class="btn btn-primary" type="submit">સાચવો</button>
    <?php if ($editing !== null): ?>
      <a class="btn btn-ghost" href="<?= e(url('settings', ['tab' => 'suppliers'])) ?>">રદ કરો</a>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php if ($suppliers === []): ?>
  <div class="empty">હજુ કોઈ સપ્લાયર નથી. જાર અને કેપ્સ્યુલની ખરીદીમાં નામ અહીંથી આવશે.</div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>નામ</th><th>મોબાઇલ</th><th>સરનામું</th><th>સ્થિતિ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($suppliers as $s): ?>
    <tr>
      <td><?= e($s['name']) ?></td><td><?= e($s['phone'] ?? '-') ?></td>
      <td><?= e($s['address'] ?? '-') ?></td>
      <td><span class="badge <?= (int)$s['active'] === 1 ? 'badge-ok' : 'badge-bad' ?>">
        <?= (int)$s['active'] === 1 ? 'ચાલુ' : 'બંધ' ?></span></td>
      <td class="right"><span class="flex gap">
        <?php if (can('settings.edit')): ?>
          <a class="btn btn-sm btn-ghost"
             href="<?= e(url('settings', ['tab' => 'suppliers', 'edit' => (int)$s['id']])) ?>">સુધારો</a>
          <form method="post" action="<?= e(url('settings')) ?>" data-confirm="આ સપ્લાયર કાઢવો છે?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_supplier">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">કાઢો</button>
          </form>
        <?php endif; ?>
      </span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
    <?php
}

function se_backup_tab(): void
{
    if (!can('backup.manage')) {
        echo '<div class="empty">બેકઅપ અને રિસ્ટોરની પરવાનગી તમારી પાસે નથી.</div>';
        return;
    }
    ?>
<div class="grid-2">
  <div class="card">
    <h2>બેકઅપ લો</h2>
    <p>આખો હિસાબ એક .sql ફાઇલમાં ઉતરશે. ફાઇલ તમારા ફોન કે કોમ્પ્યુટરમાં સાચવી રાખો.
       એમાં ગ્રાહકોના નામ, મોબાઇલ અને હિસાબ છે, એટલે કોઈને મોકલશો નહીં.</p>
    <a class="btn btn-primary" href="<?= e(url('settings', ['tab' => 'backup', 'export' => 'backup'])) ?>">
      બેકઅપ ઉતારો</a>
  </div>

  <div class="card">
    <h2>બેકઅપ પાછું મૂકો</h2>
    <p><strong>ધ્યાન આપો:</strong> રિસ્ટોર કરવાથી હાલનો હિસાબ બેકઅપ વખતના હિસાબથી બદલાઈ જશે.
       બેકઅપ પછી થયેલી એન્ટ્રી જતી રહેશે. પહેલા ઉપરથી હાલનું બેકઅપ લઈ લો, પછી જ આ કરો.</p>
    <form class="form" method="post" action="<?= e(url('settings')) ?>" enctype="multipart/form-data"
          data-confirm="ખરેખર રિસ્ટોર કરવું છે? હાલનો હિસાબ બદલાઈ જશે.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="restore">
      <div class="field"><label for="sb-file">.sql બેકઅપ ફાઇલ (વધુમાં વધુ 20 MB)</label>
        <input class="input" id="sb-file" name="sql_file" type="file" accept=".sql" required></div>
      <div class="field"><label for="sb-text">ખાતરી માટે RESTORE લખો</label>
        <input class="input" id="sb-text" name="confirm_text" type="text" autocomplete="off" required></div>
      <div class="field">
        <label><input type="checkbox" name="confirm_check" value="1" required>
          મેં હાલનું બેકઅપ લઈ લીધું છે અને હિસાબ બદલાશે એ સમજું છું.</label>
      </div>
      <button class="btn btn-danger" type="submit">રિસ્ટોર કરો</button>
    </form>
  </div>
</div>
    <?php
}
