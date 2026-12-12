<?php
declare(strict_types=1);

/**
 * Udhar: pending and overdue amounts by customer and by bill, promise
 * dates, ageing, and a wa.me WhatsApp reminder link with prefilled
 * Gujarati text (no paid gateway). Balances always come from the ledger
 * services, so a partial payment updates this page by itself.
 */

/** Normalise an Indian mobile to wa.me form (91 + 10 digits), or ''. */
function ud_whatsapp_number(string $mobile): string
{
    $d = preg_replace('/\D+/', '', $mobile) ?? '';
    if (strlen($d) === 11 && str_starts_with($d, '0')) {
        $d = substr($d, 1);
    }
    if (strlen($d) === 12 && str_starts_with($d, '91')) {
        return $d;
    }
    if (strlen($d) === 10) {
        return '91' . $d;
    }
    return strlen($d) >= 11 ? $d : '';
}

function ud_whatsapp_link(string $mobile, string $text): string
{
    $n = ud_whatsapp_number($mobile);
    return $n === '' ? '' : 'https://wa.me/' . $n . '?text=' . rawurlencode($text);
}

function ud_reminder_text(string $name, float $due, ?string $promise = null, string $billNo = ''): string
{
    $business = setting('business_name', '');
    $text = 'નમસ્તે ' . $name . ', ';
    $text .= ($business !== '' ? $business . ' તરફથી ' : '') . 'યાદ અપાવીએ છીએ કે ';
    $text .= $billNo !== ''
        ? 'તમારા બિલ ' . $billNo . ' ની ' . money($due) . ' રકમ બાકી છે.'
        : 'તમારા ખાતામાં ' . money($due) . ' રકમ બાકી છે.';
    if ($promise !== null && $promise !== '') {
        $text .= ' તમે ' . in_date($promise) . ' તારીખે આપવાનું કહ્યું હતું.';
    }
    $text .= ' અનુકૂળતાએ ચુકવણી કરી આપશો તો આભાર થશે.';
    return $text;
}

function ud_ageing_label(int $days): array
{
    if ($days <= 7) {
        return [$days . ' દિવસ', 'badge-ok'];
    }
    if ($days <= 30) {
        return [$days . ' દિવસ', 'badge-warn'];
    }
    if ($days <= 60) {
        return [$days . ' દિવસ', 'badge-warn'];
    }
    return [$days . ' દિવસ', 'badge-bad'];
}

function page_udhar(): void
{
    $view = in_array(getp('view'), ['customers', 'bills', 'overdue'], true) ? getp('view') : 'customers';
    $search = trim(getp('q'));
    $today = today();
    $paid = 'COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.bill_id = b.id), 0)';

    // Every recognised bill that still has money open on it. Undelivered
    // and cancelled orders are not udhar.
    $openBills = rows(
        "SELECT b.*, $paid AS paid, c.name AS customer_name, c.mobile AS customer_mobile,
                c.area AS customer_area, o.order_no
           FROM bills b
           LEFT JOIN customers c ON c.id = b.customer_id
           LEFT JOIN orders o ON o.id = b.order_id
          WHERE b.deleted_at IS NULL
            AND (b.retail_sale_id IS NOT NULL OR o.status = 'delivered')
            AND $paid < b.total
          ORDER BY COALESCE(b.promise_date, b.due_date, b.bill_date), b.bill_date"
    );

    // Customer level truth comes from customer_balance, because an
    // unallocated advance can cover an open bill.
    $customers = [];
    foreach (rows('SELECT * FROM customers WHERE deleted_at IS NULL ORDER BY name') as $c) {
        $bal = customer_balance((int)$c['id']);
        $due = (float)($bal['due'] ?? 0);
        if ($due <= 0.001) {
            continue;
        }
        $mine = array_values(array_filter(
            $openBills,
            static fn (array $b): bool => (int)($b['customer_id'] ?? 0) === (int)$c['id']
        ));
        $oldest = null;
        $promise = null;
        $nextDue = null;
        $overdueAmt = 0.0;
        foreach ($mine as $b) {
            $oldest = $oldest === null || (string)$b['bill_date'] < $oldest ? (string)$b['bill_date'] : $oldest;
            if (!empty($b['promise_date'])
                && ($promise === null || (string)$b['promise_date'] < $promise)) {
                $promise = (string)$b['promise_date'];
            }
            if (!empty($b['due_date'])
                && ($nextDue === null || (string)$b['due_date'] < $nextDue)) {
                $nextDue = (string)$b['due_date'];
            }
            if (!empty($b['due_date']) && (string)$b['due_date'] < $today) {
                $overdueAmt += (float)$b['total'] - (float)$b['paid'];
            }
        }
        $customers[] = [
            'customer' => $c,
            'balance' => $bal,
            'due' => $due,
            'bills' => count($mine),
            'oldest' => $oldest,
            'promise' => $promise,
            'next_due' => $nextDue,
            'overdue' => min($overdueAmt, $due),
            'days' => $oldest === null ? 0
                : max(0, (int)floor((strtotime($today) - strtotime($oldest)) / 86400)),
        ];
    }
    usort($customers, static fn (array $a, array $b): int => $b['days'] <=> $a['days']
        ?: $b['due'] <=> $a['due']);

    if ($search !== '') {
        $needle = mb_strtolower($search);
        $customers = array_values(array_filter($customers, static function (array $r) use ($needle): bool {
            $c = $r['customer'];
            return str_contains(mb_strtolower((string)$c['name']), $needle)
                || str_contains((string)($c['mobile'] ?? ''), $needle)
                || str_contains(mb_strtolower((string)($c['area'] ?? '')), $needle);
        }));
        $openBills = array_values(array_filter($openBills, static function (array $b) use ($needle): bool {
            return str_contains(mb_strtolower((string)($b['customer_name'] ?? '')), $needle)
                || str_contains(mb_strtolower((string)$b['bill_no']), $needle)
                || str_contains((string)($b['customer_mobile'] ?? ''), $needle);
        }));
    }

    $overdueBills = array_values(array_filter($openBills, static fn (array $b): bool =>
        (!empty($b['due_date']) && (string)$b['due_date'] < $today)
        || (!empty($b['promise_date']) && (string)$b['promise_date'] < $today)));
    $totalDue = array_sum(array_column($customers, 'due'));
    $totalOverdue = array_sum(array_map(
        static fn (array $b): float => (float)$b['total'] - (float)$b['paid'],
        $overdueBills
    ));
    $buckets = ['0 થી 7 દિવસ' => 0.0, '8 થી 30 દિવસ' => 0.0, '31 થી 60 દિવસ' => 0.0, '60 દિવસથી વધારે' => 0.0];
    foreach ($customers as $r) {
        $k = $r['days'] <= 7 ? '0 થી 7 દિવસ'
            : ($r['days'] <= 30 ? '8 થી 30 દિવસ'
            : ($r['days'] <= 60 ? '31 થી 60 દિવસ' : '60 દિવસથી વધારે'));
        $buckets[$k] += (float)$r['due'];
    }
    $maxBucket = max(1.0, max($buckets));
    $tabs = [
        'customers' => 'ગ્રાહક પ્રમાણે બાકી',
        'bills' => 'બિલ પ્રમાણે બાકી',
        'overdue' => 'મુદત વીતેલી',
    ];
    ?>
<div class="page-head">
  <h1>ઉધાર</h1>
  <a class="btn btn-ghost" href="<?= e(url('payments')) ?>">ચુકવણી નોંધો</a>
</div>

<div class="cards">
  <div class="stat"><span class="stat-label">કુલ બાકી</span><span class="stat-value"><?= e(money($totalDue)) ?></span>
    <span class="stat-sub"><?= e(num(count($customers))) ?> ગ્રાહક</span></div>
  <div class="stat"><span class="stat-label">મુદત વીતેલી રકમ</span><span class="stat-value"><?= e(money($totalOverdue)) ?></span>
    <span class="stat-sub"><?= e(num(count($overdueBills))) ?> બિલ</span></div>
  <div class="stat"><span class="stat-label">ખુલ્લાં બિલ</span><span class="stat-value"><?= e(num(count($openBills))) ?></span></div>
</div>

<div class="card mb">
  <h2>બાકી કેટલી જૂની છે</h2>
  <?php foreach ($buckets as $label => $amt): ?>
    <div class="bar-row">
      <span><?= e($label) ?></span>
      <span class="bar"><span class="bar-fill" style="width:<?= e(number_format($amt / $maxBucket * 100, 1, '.', '')) ?>%"></span></span>
      <strong><?= e(money($amt)) ?></strong>
    </div>
  <?php endforeach; ?>
  <p class="muted">ગ્રાહકનું સૌથી જૂનું ખુલ્લું બિલ ગણીને. એડવાન્સ ખાતામાં પડી હોય તો બાકી એટલી ઓછી દેખાય છે.</p>
</div>

<div class="tabs">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="tab<?= $view === $k ? ' active' : '' ?>"
       href="<?= e(url('udhar', array_filter(['view' => $k, 'q' => $search]))) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<form class="filters" method="get" action="index.php">
  <input type="hidden" name="page" value="udhar">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div class="field">
    <label for="ud-q">શોધો</label>
    <input class="input" id="ud-q" name="q" type="search" value="<?= e($search) ?>"
           placeholder="નામ, મોબાઇલ, વિસ્તાર કે બિલ નંબર">
  </div>
  <button class="btn btn-primary" type="submit">જુઓ</button>
  <a class="btn btn-ghost" href="<?= e(url('udhar', ['view' => $view])) ?>">સાફ કરો</a>
</form>

<?php if ($view === 'customers'): ?>
  <?php if ($customers === []): ?>
    <div class="empty">કોઈ ગ્રાહકની બાકી નથી. બધું ખાતું ચોખ્ખું છે.</div>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>ગ્રાહક</th><th>મોબાઇલ</th><th class="right">કુલ ખરીદી</th><th class="right">મળ્યા</th>
      <th class="right">બાકી</th><th class="right">મુદત વીતેલી</th><th>ખુલ્લાં બિલ</th>
      <th>સૌથી જૂનું બિલ</th><th>ઉંમર</th><th>મુદત</th><th>વચનની તારીખ</th><th>જાર</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($customers as $r):
        $c = $r['customer'];
        [$ageLabel, $ageBadge] = ud_ageing_label((int)$r['days']);
        $wa = ud_whatsapp_link((string)($c['mobile'] ?? ''),
            ud_reminder_text((string)$c['name'], (float)$r['due'], $r['promise']));
    ?>
      <tr>
        <td><a href="<?= e(url('customers', ['id' => (int)$c['id']])) ?>"><?= e($c['name']) ?></a>
          <?php if (!empty($c['area'])): ?><br><span class="muted"><?= e($c['area']) ?></span><?php endif; ?></td>
        <td><?= e($c['mobile'] ?? '-') ?></td>
        <td class="right"><?= e(money($r['balance']['billed'] ?? 0)) ?></td>
        <td class="right"><?= e(money($r['balance']['paid'] ?? 0)) ?></td>
        <td class="right"><strong><?= e(money($r['due'])) ?></strong></td>
        <td class="right"><?= (float)$r['overdue'] > 0 ? e(money($r['overdue'])) : '-' ?></td>
        <td><?= e(num($r['bills'])) ?></td>
        <td><?= e(in_date($r['oldest'])) ?></td>
        <td><span class="badge <?= e($ageBadge) ?>"><?= e($ageLabel) ?></span></td>
        <td><?= e(in_date($r['next_due'])) ?></td>
        <td><?= e(in_date($r['promise'])) ?>
          <?php if ($r['promise'] !== null && $r['promise'] < $today): ?><span class="badge badge-bad">વીતી ગઈ</span><?php endif; ?></td>
        <td><?= e(num($r['balance']['jars_held'] ?? 0)) ?></td>
        <td class="right">
          <span class="flex gap">
          <?php if ($wa !== ''): ?>
            <a class="btn btn-sm btn-primary" href="<?= e($wa) ?>" target="_blank" rel="noopener">વોટ્સએપ યાદ</a>
          <?php else: ?>
            <span class="muted">મોબાઇલ નથી</span>
          <?php endif; ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('customers', ['id' => (int)$c['id']])) ?>">ઇતિહાસ</a>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('payments', ['add_customer' => (int)$c['id']])) ?>">ચુકવણી</a>
          </span>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
<?php else: $list = $view === 'overdue' ? $overdueBills : $openBills; ?>
  <?php if ($list === []): ?>
    <div class="empty"><?= $view === 'overdue'
        ? 'મુદત કે વચનની તારીખ વીતી ગઈ હોય એવું એક પણ બિલ નથી.'
        : 'કોઈ બિલ બાકી નથી.' ?></div>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>બિલ</th><th>તારીખ</th><th>ગ્રાહક</th><th class="right">કુલ</th><th class="right">મળ્યા</th>
      <th class="right">બાકી</th><th>મુદત</th><th>વચનની તારીખ</th><th>ઉંમર</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $b):
        $due = (float)$b['total'] - (float)$b['paid'];
        $days = max(0, (int)floor((strtotime($today) - strtotime((string)$b['bill_date'])) / 86400));
        [$ageLabel, $ageBadge] = ud_ageing_label($days);
        $wa = ud_whatsapp_link((string)($b['customer_mobile'] ?? ''),
            ud_reminder_text((string)($b['customer_name'] ?? 'ગ્રાહક'), $due,
                !empty($b['promise_date']) ? (string)$b['promise_date'] : null, (string)$b['bill_no']));
    ?>
      <tr>
        <td><a href="<?= e(url('bills', ['id' => (int)$b['id']])) ?>"><?= e($b['bill_no']) ?></a>
          <?php if (!empty($b['order_no'])): ?><br><span class="muted"><?= e($b['order_no']) ?></span><?php endif; ?></td>
        <td><?= e(in_date((string)$b['bill_date'])) ?></td>
        <td><?php if (!empty($b['customer_id'])): ?>
              <a href="<?= e(url('customers', ['id' => (int)$b['customer_id']])) ?>"><?= e($b['customer_name'] ?? '-') ?></a>
            <?php else: ?>છૂટક ગ્રાહક<?php endif; ?>
          <?php if (!empty($b['customer_mobile'])): ?><br><span class="muted"><?= e($b['customer_mobile']) ?></span><?php endif; ?></td>
        <td class="right"><?= e(money($b['total'])) ?></td>
        <td class="right"><?= e(money($b['paid'])) ?></td>
        <td class="right"><strong><?= e(money($due)) ?></strong></td>
        <td><?= e(in_date($b['due_date'] ?? null)) ?>
          <?php if (!empty($b['due_date']) && (string)$b['due_date'] < $today): ?><span class="badge badge-bad">વીતી</span><?php endif; ?></td>
        <td><?= e(in_date($b['promise_date'] ?? null)) ?>
          <?php if (!empty($b['promise_date']) && (string)$b['promise_date'] < $today): ?><span class="badge badge-bad">વીતી</span><?php endif; ?></td>
        <td><span class="badge <?= e($ageBadge) ?>"><?= e($ageLabel) ?></span></td>
        <td class="right">
          <span class="flex gap">
          <?php if ($wa !== ''): ?>
            <a class="btn btn-sm btn-primary" href="<?= e($wa) ?>" target="_blank" rel="noopener">વોટ્સએપ યાદ</a>
          <?php endif; ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('bills', ['id' => (int)$b['id']])) ?>">બિલ અને ચુકવણી</a>
          <?php if (!empty($b['customer_id'])): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('customers', ['id' => (int)$b['customer_id']])) ?>">ઇતિહાસ</a>
          <?php endif; ?>
          </span>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="muted mt">વોટ્સએપ બટન લખેલો સંદેશ ખોલે છે, મોકલવાનું તમારા હાથે થાય છે. કોઈ પેઇડ સેવા વપરાતી નથી.</p>
  <?php endif; ?>
<?php endif; ?>
    <?php
}
