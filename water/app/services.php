<?php
declare(strict_types=1);

/**
 * Business services. Signatures are fixed by CONTRACT.md.
 *
 * Accounting, in one place:
 *  - A sale is recognised on delivery for orders, on the sale date for retail.
 *  - The bill is created with the order so an advance can be taken, but an
 *    undelivered or cancelled bill is never in sales or receivables.
 *  - Customer balance is customer level, so an excess payment stays as
 *    advance and adjusts itself against the next bill.
 *  - Discount reduces the bill total. It is never an expense.
 *  - Profit is net sales minus approved expenses, reversals netted.
 *  - Delivery stock moves exactly once, guarded by orders.stock_applied.
 *  - Retail money is counted once: a retail sale that already has a payment
 *    row against its bill is counted through payments, otherwise through
 *    retail_sales.received.
 */

// ---------------------------------------------------------------- stock

function stock_balance(string $item, ?int $waterTypeId = null, ?int $customerId = null): float
{
    $sql = 'SELECT COALESCE(SUM(qty), 0) FROM stock_movements WHERE item = ?';
    $params = [$item];
    if ($waterTypeId !== null) {
        $sql .= ' AND water_type_id = ?';
        $params[] = $waterTypeId;
    }
    if ($customerId !== null) {
        $sql .= ' AND customer_id = ?';
        $params[] = $customerId;
    }
    return (float)(val($sql, $params) ?? 0);
}

function stock_move(string $item, float $qty, string $reason, array $o = []): void
{
    if ($qty == 0.0) {
        return;
    }
    $user = current_user();
    insert('stock_movements', [
        'item' => $item,
        'water_type_id' => null_int($o['water_type_id'] ?? null),
        'customer_id' => null_int($o['customer_id'] ?? null),
        'qty' => $qty,
        'reason' => $reason,
        'ref_type' => null_str($o['ref_type'] ?? null),
        'ref_id' => null_int($o['ref_id'] ?? null),
        'movement_date' => null_str($o['date'] ?? null) ?? today(),
        'note' => null_str($o['note'] ?? null),
        'created_by' => $user['id'] ?? null,
    ]);
}

function jar_stock_summary(): array
{
    $types = rows('SELECT id, slug, name_gu FROM water_types WHERE active = 1 ORDER BY sort, id');
    $filledByType = [];
    $waterByType = [];
    foreach ($types as $t) {
        $id = (int)$t['id'];
        $filled = stock_balance('jar_filled', $id);
        $litres = stock_balance('water_litre', $id);
        $base = [
            'id' => $id,
            'water_type_id' => $id,
            'slug' => (string)$t['slug'],
            'name_gu' => (string)$t['name_gu'],
            'name' => (string)$t['name_gu'],
        ];
        $filledByType[] = $base + ['qty' => $filled, 'balance' => $filled, 'filled' => $filled];
        $waterByType[] = $base + ['qty' => $litres, 'balance' => $litres, 'litres' => $litres];
    }
    $filledTotal = stock_balance('jar_filled');
    $empty = stock_balance('jar_empty');
    $damaged = stock_balance('jar_damaged');
    $withCustomers = stock_balance('jar_customer');
    $capsules = stock_balance('capsule');
    $waterTotal = stock_balance('water_litre');
    return [
        'filled_by_type' => $filledByType,
        'filled_total' => $filledTotal,
        'filled' => $filledTotal,
        'empty' => $empty,
        'damaged' => $damaged,
        'with_customers' => $withCustomers,
        'customer' => $withCustomers,
        'total' => $filledTotal + $empty + $damaged + $withCustomers,
        'total_jars' => $filledTotal + $empty + $damaged + $withCustomers,
        'capsules' => $capsules,
        'capsule' => $capsules,
        'water_by_type' => $waterByType,
        'water_litres_by_type' => $waterByType,
        'water_litres' => $waterTotal,
        'water_total' => $waterTotal,
    ];
}

// ---------------------------------------------------------------- numbers

/**
 * Next order or bill number. The counters row is locked, so two partners
 * saving at the same second can never get the same number. Safe to call
 * inside a transaction, which is how create_order uses it.
 */
function next_number(string $kind): string
{
    $kind = $kind === 'bill' ? 'bill' : 'order';
    return with_transaction(static function () use ($kind): string {
        q('INSERT IGNORE INTO counters (name, next_no) VALUES (?, 1)', [$kind]);
        $next = (int)(val('SELECT next_no FROM counters WHERE name = ? FOR UPDATE', [$kind]) ?? 1);
        q('UPDATE counters SET next_no = ? WHERE name = ?', [$next + 1, $kind]);
        $prefix = trim(setting($kind . '_prefix', $kind === 'bill' ? 'BILL' : 'ORD'));
        if ($prefix === '') {
            $prefix = $kind === 'bill' ? 'BILL' : 'ORD';
        }
        return $prefix . '-' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    });
}

// ---------------------------------------------------------------- balances

/** Delivered order bills for one customer, net of discount. */
function _delivered_billed(?int $customerId = null): float
{
    $sql = "SELECT COALESCE(SUM(b.total), 0) FROM bills b
              JOIN orders o ON o.id = b.order_id
             WHERE o.status = 'delivered' AND o.deleted_at IS NULL AND b.deleted_at IS NULL";
    $params = [];
    if ($customerId !== null) {
        $sql .= ' AND b.customer_id = ?';
        $params[] = $customerId;
    }
    return (float)(val($sql, $params) ?? 0);
}

/**
 * Retail money received that is not already a payments row. This is the
 * guard that keeps retail cash counted exactly once whichever way the
 * retail form recorded it.
 */
function _retail_received(?string $from = null, ?string $to = null, ?bool $cash = null, ?int $customerId = null): float
{
    $sql = 'SELECT COALESCE(SUM(rs.received), 0)
              FROM retail_sales rs
              LEFT JOIN payment_modes pm ON pm.id = rs.mode_id
             WHERE rs.deleted_at IS NULL
               AND NOT EXISTS (
                     SELECT 1 FROM bills b JOIN payments p ON p.bill_id = b.id
                      WHERE b.retail_sale_id = rs.id)';
    $params = [];
    if ($from !== null && $to !== null) {
        $sql .= ' AND rs.sale_date BETWEEN ? AND ?';
        $params[] = $from;
        $params[] = $to;
    }
    if ($cash === true) {
        $sql .= ' AND (pm.is_cash = 1 OR rs.mode_id IS NULL)';
    } elseif ($cash === false) {
        $sql .= ' AND pm.is_cash = 0';
    }
    if ($customerId !== null) {
        $sql .= ' AND rs.customer_id = ?';
        $params[] = $customerId;
    }
    return (float)(val($sql, $params) ?? 0);
}

/** @return array{billed:float,paid:float,due:float,advance:float,jars_held:float} */
function customer_balance(int $customerId): array
{
    $retail = (float)(val(
        'SELECT COALESCE(SUM(total), 0) FROM retail_sales WHERE customer_id = ? AND deleted_at IS NULL',
        [$customerId]
    ) ?? 0);
    $billed = _delivered_billed($customerId) + $retail;
    $paid = (float)(val('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE customer_id = ?', [$customerId]) ?? 0)
        + _retail_received(null, null, null, $customerId);
    return [
        'billed' => $billed,
        'paid' => $paid,
        'due' => max($billed - $paid, 0.0),
        'advance' => max($paid - $billed, 0.0),
        'jars_held' => stock_balance('jar_customer', null, $customerId),
    ];
}

/** @return array{subtotal:float,discount:float,total:float,paid:float,due:float,status:string,status_gu:string,advance:float} */
function bill_totals(int $billId): array
{
    $bill = row('SELECT * FROM bills WHERE id = ?', [$billId]);
    if ($bill === null) {
        return ['subtotal' => 0.0, 'discount' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'due' => 0.0,
                'status' => 'due', 'status_gu' => 'બાકી', 'advance' => 0.0];
    }
    $paid = (float)(val('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE bill_id = ?', [$billId]) ?? 0);
    // Retail received field only when no payment row exists at all, so a
    // reversed payment (net zero) never resurrects the original amount.
    if (!empty($bill['retail_sale_id'])
        && row('SELECT id FROM payments WHERE bill_id = ? LIMIT 1', [$billId]) === null) {
        $paid = (float)(val('SELECT received FROM retail_sales WHERE id = ?', [(int)$bill['retail_sale_id']]) ?? 0);
    }
    $total = (float)$bill['total'];
    $status = $total <= 0 || $paid >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'due');
    return [
        'subtotal' => (float)$bill['subtotal'],
        'discount' => (float)$bill['discount_amount'],
        'total' => $total,
        'paid' => $paid,
        'due' => max($total - $paid, 0.0),
        'status' => $status,
        'status_gu' => ['paid' => 'ચૂકવાઈ ગયું', 'partial' => 'અડધું મળ્યું', 'due' => 'બાકી'][$status],
        'advance' => max($paid - $total, 0.0),
    ];
}

// ---------------------------------------------------------------- orders

/** Aggregated delivery quantities, so the stock check sees the whole order. */
function _order_stock_needs(int $orderId): array
{
    $jars = [];    // water_type_id (0 when none) => qty
    $capsules = 0;
    foreach (rows('SELECT * FROM order_items WHERE order_id = ?', [$orderId]) as $item) {
        if ($item['item_type'] === 'capsule') {
            $capsules += (int)$item['qty'];
        } else {
            $key = (int)($item['water_type_id'] ?? 0);
            $jars[$key] = ($jars[$key] ?? 0) + (int)$item['qty'];
        }
    }
    return ['jars' => $jars, 'capsules' => $capsules];
}

function _check_stock_available(array $needs): void
{
    if (setting('allow_negative_stock', '0') === '1') {
        return;
    }
    foreach ($needs['jars'] as $typeId => $qty) {
        $have = stock_balance('jar_filled', $typeId > 0 ? $typeId : null);
        if ($have < $qty) {
            $name = $typeId > 0
                ? (string)(val('SELECT name_gu FROM water_types WHERE id = ?', [$typeId]) ?? '')
                : '';
            throw new RuntimeException(
                'સ્ટોક ઓછો છે: ' . ($name !== '' ? $name . ' ' : '') . 'ભરેલા જાર ફક્ત '
                . num($have) . ' છે અને ઓર્ડરમાં ' . num($qty) . ' જોઈએ છે. પહેલા જાર ભરો અથવા સેટિંગ્સમાં માઈનસ સ્ટોક ચાલુ કરો.'
            );
        }
    }
    if ($needs['capsules'] > 0) {
        $have = stock_balance('capsule');
        if ($have < $needs['capsules']) {
            throw new RuntimeException(
                'સ્ટોક ઓછો છે: કેપ્સ્યુલ ફક્ત ' . num($have) . ' છે અને ઓર્ડરમાં '
                . num($needs['capsules']) . ' જોઈએ છે.'
            );
        }
    }
}

/** sign +1 applies a delivery, -1 reverses it. Caller owns stock_applied. */
function _move_delivery_stock(array $order, int $sign, string $date): void
{
    $needs = _order_stock_needs((int)$order['id']);
    if ($sign > 0) {
        _check_stock_available($needs);
    }
    $reason = $sign > 0 ? 'delivery' : 'delivery_reversal';
    $base = ['ref_type' => 'order', 'ref_id' => (int)$order['id'], 'date' => $date];
    foreach ($needs['jars'] as $typeId => $qty) {
        stock_move('jar_filled', -$sign * $qty, $reason, $base + ['water_type_id' => $typeId > 0 ? $typeId : null]);
        stock_move('jar_customer', $sign * $qty, $reason, $base + ['customer_id' => (int)$order['customer_id']]);
    }
    if ($needs['capsules'] > 0) {
        stock_move('capsule', -$sign * $needs['capsules'], $reason, $base);
    }
}

function create_order(array $data, array $items): int
{
    $items = array_values(array_filter($items, static fn($i) => (int)($i['qty'] ?? 0) > 0));
    if ($items === []) {
        throw new RuntimeException('ઓર્ડરમાં ઓછામાં ઓછો એક જાર અથવા કેપ્સ્યુલ હોવો જોઈએ.');
    }
    $customerId = (int)($data['customer_id'] ?? 0);
    if ($customerId <= 0 || row('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) === null) {
        throw new RuntimeException('ગ્રાહક પસંદ કરો.');
    }
    $subtotal = 0.0;
    foreach ($items as $item) {
        $subtotal += (int)$item['qty'] * (float)($item['unit_price'] ?? 0);
    }
    $discount = round((float)($data['discount_amount'] ?? 0), 2);
    if ($discount < 0 || $discount > $subtotal) {
        throw new RuntimeException('વટાવ બિલની રકમ કરતા વધારે ન હોઈ શકે.');
    }

    return with_transaction(static function () use ($data, $items, $customerId, $subtotal, $discount): int {
        $user = current_user();
        $status = null_str($data['status'] ?? null) ?? 'new';
        $orderDate = null_str($data['order_date'] ?? null) ?? today();
        $deliveryDate = null_str($data['delivery_date'] ?? null) ?? $orderDate;
        $driverId = null_int($data['driver_id'] ?? null);
        $deliveryStatus = match ($status) {
            'delivered' => 'delivered',
            'out' => 'out',
            default => $driverId !== null ? 'assigned' : 'pending',
        };
        $orderNo = next_number('order');
        $orderId = insert('orders', [
            'order_no' => $orderNo,
            'customer_id' => $customerId,
            'recurring_id' => null_int($data['recurring_id'] ?? null),
            'order_date' => $orderDate,
            'delivery_date' => $deliveryDate,
            'delivery_time' => null_str($data['delivery_time'] ?? null),
            'slot' => null_str($data['slot'] ?? null) ?? 'morning',
            'status' => $status,
            'delivery_status' => null_str($data['delivery_status'] ?? null) ?? $deliveryStatus,
            'driver_id' => $driverId,
            'vehicle_id' => null_int($data['vehicle_id'] ?? null),
            'out_at' => $status === 'out' ? date('Y-m-d H:i:s') : null,
            'delivered_at' => null,
            'discount_amount' => $discount,
            'discount_reason' => null_str($data['discount_reason'] ?? null),
            'discount_by' => $discount > 0 ? ($user['id'] ?? null) : null,
            'due_date' => null_str($data['due_date'] ?? null),
            'promise_date' => null_str($data['promise_date'] ?? null),
            'note' => null_str($data['note'] ?? null),
            'stock_applied' => 0,
            'created_by' => $user['id'] ?? null,
            'updated_by' => $user['id'] ?? null,
        ]);
        foreach ($items as $item) {
            $qty = (int)$item['qty'];
            $price = round((float)($item['unit_price'] ?? 0), 2);
            insert('order_items', [
                'order_id' => $orderId,
                'item_type' => ($item['item_type'] ?? 'jar') === 'capsule' ? 'capsule' : 'jar',
                'water_type_id' => null_int($item['water_type_id'] ?? null),
                'qty' => $qty,
                'unit_price' => $price,
                'amount' => round($qty * $price, 2),
            ]);
        }
        $billNo = next_number('bill');
        insert('bills', [
            'bill_no' => $billNo,
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'bill_date' => $orderDate,
            'subtotal' => round($subtotal, 2),
            'discount_amount' => $discount,
            'discount_reason' => null_str($data['discount_reason'] ?? null),
            'discount_by' => $discount > 0 ? ($user['id'] ?? null) : null,
            'total' => round($subtotal - $discount, 2),
            'due_date' => null_str($data['due_date'] ?? null),
            'promise_date' => null_str($data['promise_date'] ?? null),
            'note' => null_str($data['note'] ?? null),
            'created_by' => $user['id'] ?? null,
            'updated_by' => $user['id'] ?? null,
        ]);
        if ($status === 'delivered') {
            $order = row('SELECT * FROM orders WHERE id = ?', [$orderId]);
            $when = null_str($data['delivered_at'] ?? null) ?? date('Y-m-d H:i:s');
            _move_delivery_stock($order, 1, substr($when, 0, 10));
            update_row('orders', $orderId, ['stock_applied' => 1, 'delivered_at' => $when]);
        }
        audit('orders', 'create', $orderNo, null, [
            'order_id' => $orderId, 'bill_no' => $billNo, 'customer_id' => $customerId,
            'total' => round($subtotal - $discount, 2), 'status' => $status,
            'delivery_date' => $deliveryDate,
        ]);
        return $orderId;
    });
}

function set_order_status(int $orderId, string $status, array $o = []): void
{
    with_transaction(static function () use ($orderId, $status, $o): void {
        $order = row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if ($order === null) {
            throw new RuntimeException('ઓર્ડર મળ્યો નથી.');
        }
        $user = current_user();
        $update = ['updated_by' => $user['id'] ?? null];
        foreach (['driver_id', 'vehicle_id'] as $key) {
            if (array_key_exists($key, $o)) {
                $update[$key] = null_int($o[$key]);
            }
        }
        foreach (['delivery_date', 'delivery_time', 'slot', 'fail_reason', 'due_date', 'promise_date', 'note'] as $key) {
            if (array_key_exists($key, $o)) {
                $update[$key] = null_str($o[$key]);
            }
        }

        // Delivery only states never touch the order status or the stock.
        if (in_array($status, ['pending', 'assigned', 'failed', 'rescheduled'], true)) {
            $update['delivery_status'] = $status;
            update_row('orders', $orderId, $update);
            audit('delivery', 'status', (string)$order['order_no'],
                ['delivery_status' => $order['delivery_status']], ['delivery_status' => $status] + $update);
            return;
        }

        $old = (string)$order['status'];
        $applied = (int)$order['stock_applied'] === 1;
        $now = date('Y-m-d H:i:s');

        if ($status === 'delivered' && !$applied) {
            $when = null_str($o['delivered_at'] ?? null) ?? $now;
            _move_delivery_stock($order, 1, substr($when, 0, 10));
            $update['stock_applied'] = 1;
            $update['delivered_at'] = $when;
        } elseif ($status === 'delivered') {
            $update['delivered_at'] = null_str($o['delivered_at'] ?? null) ?? $order['delivered_at'] ?? $now;
        } elseif ($applied) {
            // Leaving delivered, including cancelling a delivered order.
            _move_delivery_stock($order, -1, today());
            $update['stock_applied'] = 0;
            $update['delivered_at'] = null;
        }

        $update['status'] = $status;
        $update['delivery_status'] = null_str($o['delivery_status'] ?? null) ?? match ($status) {
            'delivered' => 'delivered',
            'out' => 'out',
            'cancelled' => 'pending',
            default => !empty($update['driver_id'] ?? $order['driver_id']) ? 'assigned' : 'pending',
        };
        if ($status === 'out') {
            $update['out_at'] = null_str($o['out_at'] ?? null) ?? $now;
        }
        update_row('orders', $orderId, $update);
        audit('orders', 'status', (string)$order['order_no'],
            ['status' => $old, 'delivery_status' => $order['delivery_status'], 'stock_applied' => (int)$order['stock_applied']],
            $update);
    });
}

// ---------------------------------------------------------------- money entries

function record_payment(array $d): int
{
    $amount = round((float)($d['amount'] ?? 0), 2);
    if ($amount <= 0) {
        throw new RuntimeException('ચુકવણીની રકમ શૂન્ય કરતા વધારે હોવી જોઈએ.');
    }
    if (null_int($d['mode_id'] ?? null) === null) {
        throw new RuntimeException('ચુકવણીની રીત પસંદ કરો, રોકડ કે ઓનલાઇન.');
    }
    return with_transaction(static function () use ($d, $amount): int {
        $user = current_user();
        $billId = null_int($d['bill_id'] ?? null);
        $customerId = null_int($d['customer_id'] ?? null);
        if ($customerId === null && $billId !== null) {
            $customerId = null_int(val('SELECT customer_id FROM bills WHERE id = ?', [$billId]));
        }
        $id = insert('payments', [
            'customer_id' => $customerId,
            'bill_id' => $billId,
            'payment_date' => null_str($d['payment_date'] ?? null) ?? today(),
            'amount' => $amount,
            'mode_id' => (int)$d['mode_id'],
            'txn_id' => null_str($d['txn_id'] ?? null),
            'collected_by' => null_int($d['collected_by'] ?? null),
            'entered_by' => null_int($d['entered_by'] ?? null) ?? ($user['id'] ?? null),
            'kind' => null_str($d['kind'] ?? null) ?? 'normal',
            'reversal_of' => null_int($d['reversal_of'] ?? null),
            'remark' => null_str($d['remark'] ?? null),
            'proof_path' => null_str($d['proof_path'] ?? null),
        ]);
        audit('payments', 'create', (string)$id, null, [
            'customer_id' => $customerId, 'bill_id' => $billId, 'amount' => $amount,
        ]);
        return $id;
    });
}

function reverse_payment(int $id, string $reason): int
{
    return with_transaction(static function () use ($id, $reason): int {
        $orig = row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$id]);
        if ($orig === null) {
            throw new RuntimeException('ચુકવણી મળી નથી.');
        }
        if ((float)$orig['amount'] < 0) {
            throw new RuntimeException('આ એન્ટ્રી પોતે જ ઊલટી એન્ટ્રી છે.');
        }
        if (row('SELECT id FROM payments WHERE reversal_of = ?', [$id]) !== null) {
            throw new RuntimeException('આ ચુકવણી પહેલેથી ઊલટાવી દીધી છે.');
        }
        $user = current_user();
        $newId = insert('payments', [
            'customer_id' => $orig['customer_id'],
            'bill_id' => $orig['bill_id'],
            'payment_date' => today(),
            'amount' => -(float)$orig['amount'],
            'mode_id' => (int)$orig['mode_id'],
            'txn_id' => $orig['txn_id'],
            'collected_by' => $orig['collected_by'],
            'entered_by' => $user['id'] ?? null,
            'kind' => 'reversal',
            'reversal_of' => $id,
            'remark' => $reason,
            'proof_path' => null,
        ]);
        audit('payments', 'reverse', (string)$id, $orig, ['reversal_id' => $newId, 'reason' => $reason]);
        return $newId;
    });
}

function record_expense(array $d): int
{
    $amount = round((float)($d['amount'] ?? 0), 2);
    if ($amount <= 0) {
        throw new RuntimeException('ખર્ચની રકમ શૂન્ય કરતા વધારે હોવી જોઈએ.');
    }
    if (null_int($d['category_id'] ?? null) === null) {
        throw new RuntimeException('ખર્ચનો પ્રકાર પસંદ કરો.');
    }
    return with_transaction(static function () use ($d, $amount): int {
        $user = current_user();
        $status = null_str($d['status'] ?? null) ?? (can('expenses.approve') ? 'approved' : 'pending');
        $id = insert('expenses', [
            'expense_date' => null_str($d['expense_date'] ?? null) ?? today(),
            'category_id' => (int)$d['category_id'],
            'amount' => $amount,
            'mode_id' => null_int($d['mode_id'] ?? null),
            'spent_by' => null_int($d['spent_by'] ?? null),
            'paid_to' => null_str($d['paid_to'] ?? null),
            'vehicle_id' => null_int($d['vehicle_id'] ?? null),
            'description' => null_str($d['description'] ?? null),
            'receipt_path' => null_str($d['receipt_path'] ?? null),
            'status' => $status,
            'approved_by' => $status === 'approved' ? ($user['id'] ?? null) : null,
            'reversal_of' => null_int($d['reversal_of'] ?? null),
            'entered_by' => null_int($d['entered_by'] ?? null) ?? ($user['id'] ?? null),
        ]);
        audit('expenses', 'create', (string)$id, null, [
            'category_id' => (int)$d['category_id'], 'amount' => $amount, 'status' => $status,
        ]);
        return $id;
    });
}

function reverse_expense(int $id, string $reason): int
{
    return with_transaction(static function () use ($id, $reason): int {
        $orig = row('SELECT * FROM expenses WHERE id = ? FOR UPDATE', [$id]);
        if ($orig === null) {
            throw new RuntimeException('ખર્ચ મળ્યો નથી.');
        }
        if ((float)$orig['amount'] < 0) {
            throw new RuntimeException('આ એન્ટ્રી પોતે જ ઊલટી એન્ટ્રી છે.');
        }
        if (row('SELECT id FROM expenses WHERE reversal_of = ?', [$id]) !== null) {
            throw new RuntimeException('આ ખર્ચ પહેલેથી ઊલટાવી દીધો છે.');
        }
        $user = current_user();
        $newId = insert('expenses', [
            'expense_date' => today(),
            'category_id' => (int)$orig['category_id'],
            'amount' => -(float)$orig['amount'],
            'mode_id' => $orig['mode_id'],
            'spent_by' => $orig['spent_by'],
            'paid_to' => $orig['paid_to'],
            'vehicle_id' => $orig['vehicle_id'],
            'description' => $reason,
            'receipt_path' => null,
            // Same status as the original, so a pending expense reversed
            // never subtracts from approved profit.
            'status' => (string)$orig['status'],
            'approved_by' => $orig['status'] === 'approved' ? ($user['id'] ?? null) : null,
            'reversal_of' => $id,
            'entered_by' => $user['id'] ?? null,
        ]);
        audit('expenses', 'reverse', (string)$id, $orig, ['reversal_id' => $newId, 'reason' => $reason]);
        return $newId;
    });
}

// ---------------------------------------------------------------- totals

/** Delivered order bills by delivered date, plus retail, net of discount. */
function sales_total(string $from, string $to): float
{
    $orders = (float)(val(
        "SELECT COALESCE(SUM(b.total), 0) FROM bills b
           JOIN orders o ON o.id = b.order_id
          WHERE o.status = 'delivered' AND o.deleted_at IS NULL AND b.deleted_at IS NULL
            AND COALESCE(DATE(o.delivered_at), o.delivery_date) BETWEEN ? AND ?",
        [$from, $to]
    ) ?? 0);
    $retail = (float)(val(
        'SELECT COALESCE(SUM(total), 0) FROM retail_sales WHERE deleted_at IS NULL AND sale_date BETWEEN ? AND ?',
        [$from, $to]
    ) ?? 0);
    return $orders + $retail;
}

function received_total(string $from, string $to, ?bool $cash = null): float
{
    $sql = 'SELECT COALESCE(SUM(p.amount), 0) FROM payments p
              JOIN payment_modes pm ON pm.id = p.mode_id
             WHERE p.payment_date BETWEEN ? AND ?';
    if ($cash === true) {
        $sql .= ' AND pm.is_cash = 1';
    } elseif ($cash === false) {
        $sql .= ' AND pm.is_cash = 0';
    }
    return (float)(val($sql, [$from, $to]) ?? 0) + _retail_received($from, $to, $cash);
}

function expense_total(string $from, string $to): float
{
    return (float)(val(
        "SELECT COALESCE(SUM(amount), 0) FROM expenses
          WHERE status = 'approved' AND expense_date BETWEEN ? AND ?",
        [$from, $to]
    ) ?? 0);
}

function _expenses_by_cash(bool $cash): float
{
    return (float)(val(
        "SELECT COALESCE(SUM(x.amount), 0) FROM expenses x
           LEFT JOIN payment_modes pm ON pm.id = x.mode_id
          WHERE x.status = 'approved' AND " . ($cash ? '(pm.is_cash = 1 OR x.mode_id IS NULL)' : 'pm.is_cash = 0')
    ) ?? 0);
}

/** Current money still to collect, customer by customer, plus walk in retail. */
function receivables_total(): float
{
    $due = 0.0;
    foreach (rows('SELECT id FROM customers WHERE deleted_at IS NULL') as $c) {
        $due += customer_balance((int)$c['id'])['due'];
    }
    // Walk in retail: payments against the bill when they exist (a later
    // part payment counts), otherwise the received field. Never both.
    $walkIn = (float)(val(
        'SELECT COALESCE(SUM(GREATEST(rs.total - COALESCE(
                    (SELECT SUM(p.amount) FROM bills b JOIN payments p ON p.bill_id = b.id
                      WHERE b.retail_sale_id = rs.id), rs.received), 0)), 0)
           FROM retail_sales rs
          WHERE rs.deleted_at IS NULL AND rs.customer_id IS NULL'
    ) ?? 0);
    return $due + $walkIn;
}

function profit_summary(string $from, string $to): array
{
    $sales = sales_total($from, $to);
    $expenses = expense_total($from, $to);
    $discounts = (float)(val(
        "SELECT COALESCE(SUM(b.discount_amount), 0) FROM bills b
           JOIN orders o ON o.id = b.order_id
          WHERE o.status = 'delivered' AND o.deleted_at IS NULL AND b.deleted_at IS NULL
            AND COALESCE(DATE(o.delivered_at), o.delivery_date) BETWEEN ? AND ?",
        [$from, $to]
    ) ?? 0);
    // Cash in hand and bank balance are all time figures, not period ones.
    $epoch = '2000-01-01';
    $far = '2999-12-31';
    return [
        'sales' => $sales,
        'received' => received_total($from, $to),
        'cash' => received_total($from, $to, true),
        'online' => received_total($from, $to, false),
        'expenses' => $expenses,
        'discounts' => $discounts,
        'profit' => $sales - $expenses,
        'receivables' => receivables_total(),
        'cash_in_hand' => received_total($epoch, $far, true) - _expenses_by_cash(true),
        'bank_balance' => received_total($epoch, $far, false) - _expenses_by_cash(false),
        'online_balance' => received_total($epoch, $far, false) - _expenses_by_cash(false),
    ];
}

// ---------------------------------------------------------------- recurring

/**
 * Creates the orders every recurring plan owes up to $upto, status new.
 *
 * Rules, decided here and documented in the README:
 *  - From the plan start date to min(upto, end_date). No hidden catch up
 *    window, so a plan entered late still produces its real history and the
 *    unique recurring plus date key keeps every rerun idempotent.
 *  - daily: every day. weekly: the csv weekdays, 0 Sunday to 6, falling
 *    back to the start date weekday. custom: every interval_days from start.
 *  - sunday_closed = 1 closes Sunday for every frequency. A closed shop
 *    delivers nothing, even on an explicit weekly Sunday.
 *  - recurring_skips dates never generate. A paused plan generates nothing,
 *    except that dates after paused_until generate again and the plan is
 *    set back to active once upto passes paused_until. paused_until is
 *    kept as a barrier, so paused days never backfill on a rerun.
 *  - An order that already exists for that plan and date, even cancelled or
 *    soft deleted, is never recreated.
 */
function generate_recurring(?string $upto = null): int
{
    $upto = $upto ?? today();
    $uptoDate = new DateTimeImmutable($upto);
    $sundayClosed = setting('sunday_closed', '0') === '1';
    $created = 0;

    $plans = rows(
        'SELECT * FROM recurring_orders
          WHERE deleted_at IS NULL AND start_date <= ?
            AND (end_date IS NULL OR end_date >= start_date)
          ORDER BY id',
        [$upto]
    );
    foreach ($plans as $plan) {
        $items = rows('SELECT item_type, water_type_id, qty, unit_price FROM recurring_items WHERE recurring_id = ?', [(int)$plan['id']]);
        if ($items === []) {
            continue;
        }
        $skips = [];
        foreach (rows('SELECT skip_date FROM recurring_skips WHERE recurring_id = ?', [(int)$plan['id']]) as $s) {
            $skips[(string)$s['skip_date']] = true;
        }
        $existing = [];
        foreach (rows('SELECT delivery_date FROM orders WHERE recurring_id = ?', [(int)$plan['id']]) as $o) {
            $existing[(string)$o['delivery_date']] = true;
        }
        $start = new DateTimeImmutable((string)$plan['start_date']);
        $end = !empty($plan['end_date']) ? new DateTimeImmutable((string)$plan['end_date']) : $uptoDate;
        if ($end > $uptoDate) {
            $end = $uptoDate;
        }
        $pausedUntil = !empty($plan['paused_until']) ? new DateTimeImmutable((string)$plan['paused_until']) : null;
        if ($plan['status'] === 'paused' && $pausedUntil === null) {
            continue;
        }
        $weekdays = [];
        foreach (explode(',', (string)($plan['weekdays'] ?? '')) as $w) {
            if (trim($w) !== '' && is_numeric(trim($w))) {
                $weekdays[] = ((int)trim($w)) % 7;
            }
        }
        if ($weekdays === []) {
            $weekdays = [(int)$start->format('w')];
        }
        $interval = max(1, (int)$plan['interval_days']);

        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            if (isset($skips[$date]) || isset($existing[$date])) {
                continue;
            }
            // paused_until stays as a barrier after reactivation, so the
            // paused days are never backfilled on a later run.
            if ($pausedUntil !== null && $day <= $pausedUntil) {
                continue;
            }
            $weekday = (int)$day->format('w');
            if ($sundayClosed && $weekday === 0) {
                continue;
            }
            $due = match ((string)$plan['frequency']) {
                'weekly' => in_array($weekday, $weekdays, true),
                'custom' => ((int)$start->diff($day)->format('%a')) % $interval === 0,
                default => true,
            };
            if (!$due) {
                continue;
            }
            try {
                create_order([
                    'customer_id' => (int)$plan['customer_id'],
                    'recurring_id' => (int)$plan['id'],
                    'order_date' => $date,
                    'delivery_date' => $date,
                    'delivery_time' => $plan['delivery_time'],
                    'slot' => $plan['slot'],
                    'status' => 'new',
                    'discount_amount' => (float)$plan['discount_amount'],
                    'driver_id' => $plan['driver_id'],
                    'vehicle_id' => $plan['vehicle_id'],
                    'note' => $plan['note'],
                ], array_map(static fn(array $i): array => [
                    'item_type' => (string)$i['item_type'],
                    'water_type_id' => $i['water_type_id'] === null ? null : (int)$i['water_type_id'],
                    'qty' => (int)$i['qty'],
                    'unit_price' => (float)$i['unit_price'],
                ], $items));
                $created++;
            } catch (PDOException $e) {
                // Another partner generated the same date first. The unique
                // key did its job, keep going.
                if ((string)$e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }
        if ($plan['status'] === 'paused' && $pausedUntil !== null && $uptoDate > $pausedUntil) {
            update_row('recurring_orders', (int)$plan['id'], ['status' => 'active']); // keep paused_until barrier
        }
    }
    return $created;
}

// ---------------------------------------------------------------- notifications

/** Real derived items only. Nothing here is stored or invented. */
function notifications_list(): array
{
    $items = [];
    $today = today();
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $add = static function (string $type, string $title, string $detail, string $url, ?string $date, string $level) use (&$items): void {
        $items[] = [
            'type' => $type, 'title' => $title, 'detail' => $detail,
            'url' => $url, 'date' => $date, 'level' => $level,
        ];
    };

    foreach ([[$today, 'today_delivery', 'આજની ડિલિવરી', 'warn'], [$tomorrow, 'tomorrow_delivery', 'કાલની ડિલિવરી', 'info']] as [$date, $type, $label, $level]) {
        $orders = rows(
            "SELECT o.id, o.order_no, o.slot, o.delivery_time, c.name AS customer_name, c.area
               FROM orders o JOIN customers c ON c.id = o.customer_id
              WHERE o.deleted_at IS NULL AND o.delivery_date = ?
                AND o.status NOT IN ('delivered', 'cancelled')
              ORDER BY o.slot, o.delivery_time, o.id LIMIT 50",
            [$date]
        );
        foreach ($orders as $o) {
            $slotGu = ['morning' => 'સવાર', 'afternoon' => 'બપોર', 'evening' => 'સાંજ'][(string)$o['slot']] ?? (string)$o['slot'];
            $add($type, $label . ': ' . $o['customer_name'],
                trim($o['order_no'] . ' · ' . $slotGu . (!empty($o['area']) ? ' · ' . $o['area'] : '')),
                url('delivery', ['date' => $date]), $date, $level);
        }
    }

    // Delivered bills still owed, overdue first, then due in the next 3 days.
    $bills = rows(
        "SELECT b.id, b.bill_no, b.total, b.due_date, b.promise_date, c.name AS customer_name,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.bill_id = b.id), 0) AS paid
           FROM bills b
           JOIN orders o ON o.id = b.order_id AND o.status = 'delivered' AND o.deleted_at IS NULL
           LEFT JOIN customers c ON c.id = b.customer_id
          WHERE b.deleted_at IS NULL
            AND COALESCE(b.promise_date, b.due_date) IS NOT NULL
            AND COALESCE(b.promise_date, b.due_date) <= DATE_ADD(?, INTERVAL 3 DAY)
          ORDER BY COALESCE(b.promise_date, b.due_date) LIMIT 100",
        [$today]
    );
    foreach ($bills as $b) {
        $due = (float)$b['total'] - (float)$b['paid'];
        if ($due <= 0) {
            continue;
        }
        $when = (string)($b['promise_date'] ?: $b['due_date']);
        $overdue = $when < $today;
        $add($overdue ? 'payment_overdue' : 'payment_due',
            ($overdue ? 'જૂનું ઉધાર બાકી: ' : 'ચુકવણી બાકી: ') . ($b['customer_name'] ?? ''),
            $b['bill_no'] . ' · ' . money($due) . ' · તારીખ ' . in_date($when),
            url('udhar'), $when, $overdue ? 'bad' : 'warn');
    }

    $summary = jar_stock_summary();
    $lowJar = (float)setting('low_jar_stock', '10');
    if ($summary['filled_total'] <= $lowJar) {
        $add('low_jar_stock', 'ભરેલા જાર ઓછા છે',
            'ભરેલા જાર ' . num($summary['filled_total']) . ' છે, ચેતવણીની હદ ' . num($lowJar) . ' છે.',
            url('stock'), $today, 'bad');
    }
    $lowCapsule = (float)setting('low_capsule_stock', '20');
    if ($summary['capsules'] <= $lowCapsule) {
        $add('low_capsule_stock', 'કેપ્સ્યુલ ઓછા છે',
            'કેપ્સ્યુલ ' . num($summary['capsules']) . ' છે, ચેતવણીની હદ ' . num($lowCapsule) . ' છે.',
            url('capsules'), $today, 'bad');
    }

    foreach (rows(
        'SELECT * FROM reminders
          WHERE done_at IS NULL AND due_date <= DATE_ADD(?, INTERVAL 7 DAY)
          ORDER BY due_date, id LIMIT 50',
        [$today]
    ) as $r) {
        $kindGu = [
            'filter' => 'ફિલ્ટર સર્વિસ', 'filter_maintenance' => 'ફિલ્ટર જાળવણી',
            'light_bill' => 'લાઇટ બિલ', 'service' => 'રિક્ષા સર્વિસ',
            'payment' => 'ચુકવણી', 'expense' => 'ખર્ચ', 'closing' => 'હિસાબ બંધ',
            'daily_closing' => 'રોજનું હિસાબ બંધ', 'other' => 'રિમાઇન્ડર',
        ][(string)$r['kind']] ?? 'રિમાઇન્ડર';
        $add('reminder_' . (string)$r['kind'], $kindGu . ': ' . $r['title'],
            'તારીખ ' . in_date((string)$r['due_date']) . (!empty($r['note']) ? ' · ' . $r['note'] : ''),
            url('reminders'), (string)$r['due_date'], (string)$r['due_date'] < $today ? 'bad' : 'warn');
    }

    foreach (rows(
        'SELECT id, `number`, service_due, insurance_due FROM vehicles WHERE active = 1 AND deleted_at IS NULL'
    ) as $v) {
        foreach ([['service_due', 'vehicle_service', 'રિક્ષા સર્વિસ બાકી'], ['insurance_due', 'vehicle_insurance', 'વીમો બાકી']] as [$col, $type, $label]) {
            $when = $v[$col] ?? null;
            if ($when && (string)$when <= date('Y-m-d', strtotime('+14 days'))) {
                $add($type, $label . ': ' . $v['number'], 'તારીખ ' . in_date((string)$when),
                    url('vehicles'), (string)$when, (string)$when < $today ? 'bad' : 'warn');
            }
        }
    }

    // Yesterday had money movement but no cash closing was written.
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $closed = row('SELECT id FROM cash_closings WHERE closing_date = ?', [$yesterday]);
    if ($closed === null) {
        $activity = (int)(val(
            'SELECT (SELECT COUNT(*) FROM payments WHERE payment_date = ?)
                  + (SELECT COUNT(*) FROM expenses WHERE expense_date = ?)
                  + (SELECT COUNT(*) FROM retail_sales WHERE sale_date = ? AND deleted_at IS NULL)',
            [$yesterday, $yesterday, $yesterday]
        ) ?? 0);
        if ($activity > 0) {
            $add('daily_closing', 'ગઈ કાલનો હિસાબ બંધ કરવાનો બાકી છે',
                in_date($yesterday) . ' ની રોકડ ગણતરી લખી નથી.',
                url('profit'), $yesterday, 'warn');
        }
    }

    // A role only hears about modules it may open: no dues or closing
    // figures in a driver bell.
    $items = array_values(array_filter($items, static function (array $i): bool {
        $type = (string)$i['type'];
        return match (true) {
            str_ends_with($type, '_delivery') => can('delivery.view'),
            str_starts_with($type, 'payment_') => can('bills.view'),
            str_starts_with($type, 'low_') => can('stock.view'),
            str_starts_with($type, 'vehicle_') => can('vehicles.view'),
            $type === 'daily_closing' => can('profit.view'),
            default => can('reminders.view'),
        };
    }));

    $rank = ['bad' => 0, 'warn' => 1, 'info' => 2];
    usort($items, static fn(array $a, array $b): int =>
        [$rank[$a['level']] ?? 3, (string)$a['date']] <=> [$rank[$b['level']] ?? 3, (string)$b['date']]);
    return $items;
}

// ---------------------------------------------------------------- backup

/** Full SQL dump of every table, structure and data, values quoted by PDO. */
function backup_sql(): string
{
    $pdo = db();
    $out = "-- Water business backup " . date('Y-m-d H:i:s') . " Asia/Kolkata\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $table = (string)$table;
        $create = $pdo->query('SHOW CREATE TABLE ' . _ident($table))->fetch();
        $out .= 'DROP TABLE IF EXISTS ' . _ident($table) . ";\n"
            . ($create['Create Table'] ?? '') . ";\n\n";
        $stmt = $pdo->query('SELECT * FROM ' . _ident($table));
        $batch = [];
        $columns = null;
        $flush = static function () use (&$out, &$batch, &$columns, $table): void {
            if ($batch === [] || $columns === null) {
                return;
            }
            $out .= 'INSERT INTO ' . _ident($table) . ' (' . implode(', ', array_map('_ident', $columns)) . ") VALUES\n"
                . implode(",\n", $batch) . ";\n";
            $batch = [];
        };
        while (($r = $stmt->fetch()) !== false) {
            $columns ??= array_keys($r);
            $values = [];
            foreach ($r as $v) {
                $values[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
            }
            $batch[] = '(' . implode(', ', $values) . ')';
            if (count($batch) >= 200) {
                $flush();
            }
        }
        $flush();
        $out .= "\n";
    }
    return $out . "SET FOREIGN_KEY_CHECKS = 1;\n";
}
