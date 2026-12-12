<?php
declare(strict_types=1);

/**
 * Income, profit and loss.
 *
 * Accounting, as fixed in the contract: a sale counts on delivery (or the
 * retail sale date), net of discount; udhar is in sales but not in money
 * received; profit is net sales minus approved expenses with reversals
 * netted; discount is never an expense; cash in hand is cash payments
 * minus cash expenses and the online balance is the same for non cash
 * modes. All period figures come from profit_summary so this page, the
 * dashboard and the reports can never disagree.
 */

function pf_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $t = strtotime($d);
    return $t !== false && date('Y-m-d', $t) === $d;
}

/**
 * @return array{0:string,1:string,2:string} from, to, Gujarati label
 */
function pf_range(string $period, string $anchor, string $customFrom, string $customTo): array
{
    $t = (int)strtotime($anchor);
    switch ($period) {
        case 'daily':
            return [$anchor, $anchor, in_date($anchor)];
        case 'weekly':
            // Monday to Sunday.
            $monday = strtotime('monday this week', $t);
            $from = date('Y-m-d', (int)$monday);
            $to = date('Y-m-d', (int)$monday + 6 * 86400);
            return [$from, $to, in_date($from) . ' થી ' . in_date($to)];
        case 'yearly':
            $startMonth = max(1, min(12, (int)setting('financial_year_start_month', '4')));
            $year = (int)date('Y', $t);
            if ((int)date('n', $t) < $startMonth) {
                $year--;
            }
            $from = sprintf('%04d-%02d-01', $year, $startMonth);
            $to = date('Y-m-d', (int)strtotime($from . ' +1 year -1 day'));
            return [$from, $to, 'નાણાકીય વર્ષ ' . in_date($from) . ' થી ' . in_date($to)];
        case 'custom':
            $from = pf_valid_date($customFrom) ? $customFrom : date('Y-m-01', $t);
            $to = pf_valid_date($customTo) ? $customTo : $anchor;
            if ($to < $from) {
                [$from, $to] = [$to, $from];
            }
            return [$from, $to, in_date($from) . ' થી ' . in_date($to)];
        default: // monthly
            $from = date('Y-m-01', $t);
            $to = date('Y-m-t', $t);
            return [$from, $to, in_date($from) . ' થી ' . in_date($to)];
    }
}

/** Cash (or online) balance up to and including a date. */
function pf_balance_until(string $date, bool $cash): float
{
    $flag = $cash ? 1 : 0;
    $in = (float)val(
        'SELECT COALESCE(SUM(p.amount),0) FROM payments p
           JOIN payment_modes pm ON pm.id = p.mode_id
          WHERE pm.is_cash = ? AND p.payment_date <= ?',
        [$flag, $date]
    );
    // Same rule as core cash_in_hand: an expense with no mode is cash.
    $out = (float)val(
        "SELECT COALESCE(SUM(x.amount),0) FROM expenses x
           LEFT JOIN payment_modes pm ON pm.id = x.mode_id
          WHERE " . ($cash ? '(pm.is_cash = 1 OR x.mode_id IS NULL)' : 'pm.is_cash = 0')
            . " AND x.status = 'approved' AND x.expense_date <= ?",
        [$date]
    );
    return round($in - $out, 2);
}

function page_profit(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        check_csrf();
        $action = post('action');

        if ($action === 'cash_closing') {
            $date = trim(post('closing_date', today()));
            if (!pf_valid_date($date)) {
                flash('તારીખ સાચી લખો.', 'error');
                redirect('profit');
            }
            if ($date > today()) {
                flash('આવનારી તારીખનું રોકડ મેળવણું થઈ શકે નહીં.', 'error');
                redirect('profit');
            }
            $countedRaw = trim(post('counted_cash'));
            if ($countedRaw === '' || !is_numeric($countedRaw) || (float)$countedRaw < 0) {
                flash('ગણેલી રોકડ સાચી લખો.', 'error');
                redirect('profit');
            }
            $counted = round((float)$countedRaw, 2);
            // Expected cash is recomputed here, never taken from the form.
            $expected = pf_balance_until($date, true);
            $difference = round($counted - $expected, 2);
            $existing = row('SELECT * FROM cash_closings WHERE closing_date = ?', [$date]);
            $me = current_user();
            $data = [
                'closing_date' => $date,
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'difference' => $difference,
                'closed_by' => $me === null ? null : (int)$me['id'],
                'note' => trim(post('note')) !== '' ? trim(post('note')) : null,
            ];
            if ($existing !== null) {
                require_can('profit.edit');
                update_row('cash_closings', (int)$existing['id'], $data);
                audit('profit', 'cash_closing_edit', 'closing:' . $date, $existing, $data);
                flash('આ તારીખનું રોકડ મેળવણું સુધાર્યું. તફાવત ' . money($difference) . '.');
            } else {
                require_can('profit.add');
                insert('cash_closings', $data);
                audit('profit', 'cash_closing', 'closing:' . $date, null, $data);
                flash($difference === 0.0
                    ? 'રોકડ બરાબર મળી. તફાવત શૂન્ય.'
                    : 'રોકડ મેળવણું નોંધ્યું. તફાવત ' . money($difference)
                        . ($difference < 0 ? ' ઓછા છે.' : ' વધારે છે.'));
            }
            redirect('profit', ['period' => 'daily', 'date' => $date]);
        }

        flash('અજાણી ક્રિયા.', 'error');
        redirect('profit');
    }

    $periods = [
        'daily' => 'રોજનો',
        'weekly' => 'અઠવાડિયાનો',
        'monthly' => 'મહિનાનો',
        'yearly' => 'વર્ષનો',
        'custom' => 'પસંદ કરેલી તારીખો',
    ];
    $period = isset($periods[getp('period')]) ? getp('period') : 'monthly';
    $anchor = pf_valid_date(getp('date')) ? getp('date') : today();
    [$from, $to, $rangeLabel] = pf_range($period, $anchor, getp('from'), getp('to'));

    $s = profit_summary($from, $to);
    $sales = (float)($s['sales'] ?? 0);
    $received = (float)($s['received'] ?? 0);
    $cashIn = (float)($s['cash'] ?? 0);
    $onlineIn = (float)($s['online'] ?? 0);
    $expenses = (float)($s['expenses'] ?? 0);
    $discounts = (float)($s['discounts'] ?? 0);
    $profit = (float)($s['profit'] ?? ($sales - $expenses));
    $receivables = (float)($s['receivables'] ?? 0);

    $cashInHand = pf_balance_until(today(), true);
    $onlineBalance = pf_balance_until(today(), false);
    $expectedToday = $cashInHand;
    $noModeExpenses = (float)val(
        "SELECT COALESCE(SUM(amount),0) FROM expenses
          WHERE status = 'approved' AND mode_id IS NULL AND expense_date <= ?",
        [today()]
    );

    $byCategory = rows(
        "SELECT ec.name_gu, COALESCE(SUM(x.amount),0) AS amt, COUNT(*) AS n
           FROM expenses x JOIN expense_categories ec ON ec.id = x.category_id
          WHERE x.status = 'approved' AND x.expense_date BETWEEN ? AND ?
          GROUP BY ec.id, ec.name_gu ORDER BY amt DESC",
        [$from, $to]
    );
    $maxCategory = 1.0;
    foreach ($byCategory as $r) {
        $maxCategory = max($maxCategory, abs((float)$r['amt']));
    }
    $pending = (float)val(
        "SELECT COALESCE(SUM(amount),0) FROM expenses
          WHERE status = 'pending' AND expense_date BETWEEN ? AND ?",
        [$from, $to]
    );

    // Collection per person: partners and collectors alike, cash and
    // online apart, plus entries where nobody was named.
    $collections = rows(
        'SELECT pe.id, pe.name, pe.kind,
                COALESCE(SUM(p.amount),0) AS total_amt,
                COALESCE(SUM(CASE WHEN pm.is_cash = 1 THEN p.amount ELSE 0 END),0) AS cash_amt,
                COALESCE(SUM(CASE WHEN pm.is_cash = 0 THEN p.amount ELSE 0 END),0) AS online_amt,
                COUNT(p.id) AS n
           FROM payments p
           JOIN payment_modes pm ON pm.id = p.mode_id
           LEFT JOIN people pe ON pe.id = p.collected_by
          WHERE p.payment_date BETWEEN ? AND ?
          GROUP BY pe.id, pe.name, pe.kind
          ORDER BY total_amt DESC',
        [$from, $to]
    );
    $kindLabels = [
        'partner' => 'ભાગીદાર', 'staff' => 'સ્ટાફ',
        'driver' => 'ડ્રાઇવર', 'collector' => 'ઉઘરાણી કરનાર',
    ];

    // Day by day inside the period, capped so a year view stays readable:
    // long periods are grouped by month instead.
    $days = (int)floor((strtotime($to) - strtotime($from)) / 86400) + 1;
    $series = [];
    if ($days <= 62) {
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', (int)strtotime($from) + $i * 86400);
            $series[] = ['label' => in_date($d), 'from' => $d, 'to' => $d];
        }
    } else {
        $cursor = date('Y-m-01', (int)strtotime($from));
        while ($cursor <= $to) {
            $end = date('Y-m-t', (int)strtotime($cursor));
            $series[] = [
                'label' => in_date(max($cursor, $from)) . ' થી ' . in_date(min($end, $to)),
                'from' => max($cursor, $from),
                'to' => min($end, $to),
            ];
            $cursor = date('Y-m-01', (int)strtotime($cursor . ' +1 month'));
        }
    }
    $seriesRows = [];
    $maxSeries = 1.0;
    foreach ($series as $chunk) {
        $chunkSales = sales_total($chunk['from'], $chunk['to']);
        $chunkExpenses = expense_total($chunk['from'], $chunk['to']);
        $chunkReceived = received_total($chunk['from'], $chunk['to']);
        if ($chunkSales == 0.0 && $chunkExpenses == 0.0 && $chunkReceived == 0.0 && $days > 1) {
            continue;
        }
        $maxSeries = max($maxSeries, abs($chunkSales), abs($chunkExpenses));
        $seriesRows[] = $chunk + [
            'sales' => $chunkSales, 'expenses' => $chunkExpenses,
            'received' => $chunkReceived, 'profit' => $chunkSales - $chunkExpenses,
        ];
    }

    $closings = rows(
        'SELECT cc.*, u.name AS closed_name FROM cash_closings cc
           LEFT JOIN users u ON u.id = cc.closed_by
          ORDER BY cc.closing_date DESC LIMIT 30'
    );
    $todayClosing = row('SELECT * FROM cash_closings WHERE closing_date = ?', [today()]);
    ?>
<div class="page-head">
  <h1>નફો અને નુકસાન</h1>
  <a class="btn btn-ghost" href="<?= e(url('reports', ['report' => 'profit_loss', 'from' => $from, 'to' => $to])) ?>">અહેવાલ</a>
</div>

<div class="tabs">
  <?php foreach ($periods as $k => $label): ?>
    <a class="tab<?= $period === $k ? ' active' : '' ?>"
       href="<?= e(url('profit', ['period' => $k, 'date' => $anchor])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="profit">
  <input type="hidden" name="period" value="<?= e($period) ?>">
  <?php if ($period === 'custom'): ?>
    <div class="field"><label for="pf-from">તારીખથી</label>
      <input class="input" id="pf-from" name="from" type="date" value="<?= e($from) ?>"></div>
    <div class="field"><label for="pf-to">તારીખ સુધી</label>
      <input class="input" id="pf-to" name="to" type="date" value="<?= e($to) ?>"></div>
  <?php else: ?>
    <div class="field"><label for="pf-date">તારીખ</label>
      <input class="input" id="pf-date" name="date" type="date" value="<?= e($anchor) ?>"></div>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <span class="muted"><?= e($rangeLabel) ?></span>
</form>

<div class="cards">
  <div class="stat"><span class="stat-label">વેચાણ</span><span class="stat-value"><?= e(money($sales)) ?></span>
    <span class="stat-sub">ડિલિવરી થયેલું અને છૂટક, વળતર બાદ</span></div>
  <div class="stat"><span class="stat-label">મળેલા પૈસા</span><span class="stat-value"><?= e(money($received)) ?></span>
    <span class="stat-sub">રોકડા <?= e(money($cashIn)) ?>, ઓનલાઇન <?= e(money($onlineIn)) ?></span></div>
  <div class="stat"><span class="stat-label">ખર્ચ</span><span class="stat-value"><?= e(money($expenses)) ?></span>
    <span class="stat-sub">મંજૂર ખર્ચ જ<?= $pending > 0 ? ', મંજૂરી બાકી ' . e(money($pending)) : '' ?></span></div>
  <div class="stat"><span class="stat-label"><?= $profit < 0 ? 'નુકસાન' : 'ચોખ્ખો નફો' ?></span>
    <span class="stat-value"><?= e(money($profit)) ?></span>
    <span class="stat-sub">વેચાણ ઓછા ખર્ચ</span></div>
  <div class="stat"><span class="stat-label">આપેલું વળતર</span><span class="stat-value"><?= e(money($discounts)) ?></span>
    <span class="stat-sub">ખર્ચમાં ગણાતું નથી</span></div>
  <div class="stat"><span class="stat-label">લેવાના બાકી</span><span class="stat-value"><?= e(money($receivables)) ?></span>
    <span class="stat-sub">આજ સુધીનું કુલ ઉધાર</span></div>
  <div class="stat"><span class="stat-label">હાથમાં રોકડ</span><span class="stat-value"><?= e(money($cashInHand)) ?></span>
    <span class="stat-sub">શરૂઆતથી આજ સુધી</span></div>
  <div class="stat"><span class="stat-label">ઓનલાઇન / બેંક</span><span class="stat-value"><?= e(money($onlineBalance)) ?></span>
    <span class="stat-sub">શરૂઆતથી આજ સુધી</span></div>
</div>

<div class="card mb">
  <h2>વેચાણ અને મળેલા પૈસા જુદા કેમ છે</h2>
  <p>ઉધાર વેચાણમાં ગણાય છે, મળેલા પૈસામાં નહીં. એડવાન્સ મળેલા પૈસામાં ગણાય છે અને ગ્રાહકના ખાતામાં
     જૂની બાકી કે નવા બિલ સામે આપોઆપ મજરે મળે છે. એટલે નફો વેચાણ પરથી નીકળે છે, અને હાથમાં કેટલા
     પૈસા છે એ રોકડ અને ઓનલાઇનના આંકડા કહે છે.</p>
  <?php $barMax = max(1.0, abs($sales), abs($received), abs($expenses)); ?>
  <?php foreach (['વેચાણ' => $sales, 'મળેલા પૈસા' => $received, 'ખર્ચ' => $expenses] as $label => $amt): ?>
    <div class="bar-row">
      <span><?= e($label) ?></span>
      <span class="bar"><span class="bar-fill" style="width:<?= e(number_format(abs($amt) / $barMax * 100, 1, '.', '')) ?>%"></span></span>
      <strong><?= e(money($amt)) ?></strong>
    </div>
  <?php endforeach; ?>
  <?php if ($noModeExpenses != 0.0): ?>
    <p class="muted">રીત લખ્યા વગરના મંજૂર ખર્ચ <?= e(money($noModeExpenses)) ?> છે. એ નફામાં ગણાય છે,
       પણ રોકડ કે ઓનલાઇન બેમાંથી એકેયમાં નથી, એટલે રોકડ મેળવણું એટલું ખસી શકે.</p>
  <?php endif; ?>
</div>

<div class="grid-2">
  <div class="card">
    <h2>પ્રકાર પ્રમાણે ખર્ચ</h2>
    <?php if ($byCategory === []): ?>
      <div class="empty">આ ગાળામાં મંજૂર ખર્ચ નથી.</div>
    <?php else: ?>
      <?php foreach ($byCategory as $r): ?>
        <div class="bar-row">
          <span><?= e($r['name_gu']) ?> <span class="muted">(<?= e(num($r['n'])) ?>)</span></span>
          <span class="bar"><span class="bar-fill" style="width:<?= e(number_format(abs((float)$r['amt']) / $maxCategory * 100, 1, '.', '')) ?>%"></span></span>
          <strong><?= e(money($r['amt'])) ?></strong>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>ભાગીદાર અને વ્યક્તિ પ્રમાણે ઉઘરાણી</h2>
    <?php if ($collections === []): ?>
      <div class="empty">આ ગાળામાં કોઈ ચુકવણી મળી નથી.</div>
    <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>નામ</th><th class="right">રોકડા</th><th class="right">ઓનલાઇન</th>
        <th class="right">કુલ</th><th>એન્ટ્રી</th></tr></thead>
      <tbody>
      <?php foreach ($collections as $r): ?>
        <tr>
          <td><?= e($r['name'] ?? 'નામ લખ્યું નથી') ?>
            <?php if (!empty($r['kind'])): ?><br><span class="muted"><?= e($kindLabels[(string)$r['kind']] ?? (string)$r['kind']) ?></span><?php endif; ?></td>
          <td class="right"><?= e(money($r['cash_amt'])) ?></td>
          <td class="right"><?= e(money($r['online_amt'])) ?></td>
          <td class="right"><strong><?= e(money($r['total_amt'])) ?></strong></td>
          <td><?= e(num($r['n'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt">
  <h2><?= $days <= 62 ? 'દિવસ પ્રમાણે' : 'મહિના પ્રમાણે' ?></h2>
  <?php if ($seriesRows === []): ?>
    <div class="empty">આ ગાળામાં વેચાણ, ચુકવણી કે ખર્ચ કંઈ નથી.</div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>ગાળો</th><th class="right">વેચાણ</th><th class="right">મળ્યા</th>
      <th class="right">ખર્ચ</th><th class="right">નફો</th><th>વેચાણ અને ખર્ચ</th></tr></thead>
    <tbody>
    <?php foreach ($seriesRows as $r): ?>
      <tr>
        <td><?= e($r['label']) ?></td>
        <td class="right"><?= e(money($r['sales'])) ?></td>
        <td class="right"><?= e(money($r['received'])) ?></td>
        <td class="right"><?= e(money($r['expenses'])) ?></td>
        <td class="right"><span class="badge <?= (float)$r['profit'] < 0 ? 'badge-bad' : 'badge-ok' ?>">
          <?= e(money($r['profit'])) ?></span></td>
        <td>
          <div class="bar-row"><span class="muted">વેચાણ</span>
            <span class="bar"><span class="bar-fill" style="width:<?= e(number_format(abs((float)$r['sales']) / $maxSeries * 100, 1, '.', '')) ?>%"></span></span></div>
          <div class="bar-row"><span class="muted">ખર્ચ</span>
            <span class="bar"><span class="bar-fill" style="width:<?= e(number_format(abs((float)$r['expenses']) / $maxSeries * 100, 1, '.', '')) ?>%"></span></span></div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="grid-2 mt">
  <?php if (can('profit.add') || can('profit.edit')): ?>
  <div class="card">
    <h2>દિવસનું રોકડ મેળવણું</h2>
    <p>આજે હિસાબ પ્રમાણે હાથમાં <strong><?= e(money($expectedToday)) ?></strong> રોકડા હોવા જોઈએ.
       ગણીને સાચી રકમ લખો, તફાવત આપોઆપ નીકળશે.</p>
    <?php if ($todayClosing !== null): ?>
      <p class="muted">આજનું મેળવણું થઈ ગયું છે: ગણેલા <?= e(money($todayClosing['counted_cash'])) ?>,
        તફાવત <?= e(money($todayClosing['difference'])) ?>. ફરી સાચવશો તો એ જ તારીખ સુધરશે.</p>
    <?php endif; ?>
    <form class="form" method="post" action="<?= e(url('profit')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="cash_closing">
      <div class="row">
        <div class="field"><label for="cc-date">તારીખ</label>
          <input class="input" id="cc-date" name="closing_date" type="date"
                 value="<?= e(today()) ?>" max="<?= e(today()) ?>" required></div>
        <div class="field"><label for="cc-counted">ગણેલી રોકડ ₹</label>
          <input class="input" id="cc-counted" name="counted_cash" type="number" step="0.01" min="0"
                 inputmode="decimal" required></div>
      </div>
      <div class="field"><label for="cc-note">નોંધ</label>
        <input class="input" id="cc-note" name="note" type="text"></div>
      <button class="btn btn-primary" type="submit">મેળવણું સાચવો</button>
    </form>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>રોકડ મેળવણાનો ઇતિહાસ</h2>
    <?php if ($closings === []): ?>
      <div class="empty">હજુ એક પણ દિવસનું મેળવણું થયું નથી.</div>
    <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>તારીખ</th><th class="right">હિસાબ પ્રમાણે</th><th class="right">ગણેલા</th>
        <th class="right">તફાવત</th><th>કોણે કર્યું</th><th>નોંધ</th></tr></thead>
      <tbody>
      <?php foreach ($closings as $c): ?>
        <tr>
          <td><?= e(in_date((string)$c['closing_date'])) ?></td>
          <td class="right"><?= e(money($c['expected_cash'])) ?></td>
          <td class="right"><?= e(money($c['counted_cash'])) ?></td>
          <td class="right"><span class="badge <?= (float)$c['difference'] == 0.0 ? 'badge-ok' : 'badge-warn' ?>">
            <?= e(money($c['difference'])) ?></span></td>
          <td><?= e($c['closed_name'] ?? '-') ?></td>
          <td><?= e($c['note'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>
    <?php
}
