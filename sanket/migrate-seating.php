<?php
// One-time migration: seating fix (2026-12-05).
// Adds seat_no to seat_assignments and fixes the bench unique key so a bench
// with 2 seats can hold 2 students. Safe to run twice. DELETE after running.
require __DIR__ . '/config.php';
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $cols = $pdo->query("SHOW COLUMNS FROM seat_assignments LIKE 'seat_no'")->fetchAll();
    if (!$cols) {
        $pdo->exec("ALTER TABLE seat_assignments ADD COLUMN seat_no INT NOT NULL DEFAULT 1 AFTER bench_id");
        echo "Added seat_no column.\n";
    } else echo "seat_no already exists.\n";
    $keys = $pdo->query("SHOW INDEX FROM seat_assignments WHERE Key_name='uq_seat_bench'")->fetchAll();
    $keyCols = array_column($keys, 'Column_name');
    if (!in_array('seat_no', $keyCols, true)) {
        $pdo->exec("ALTER TABLE seat_assignments DROP INDEX uq_seat_bench");
        $pdo->exec("ALTER TABLE seat_assignments ADD UNIQUE KEY uq_seat_bench (tenant_id, bench_id, seat_no, assign_date, session)");
        echo "Fixed uq_seat_bench unique key.\n";
    } else echo "uq_seat_bench already fixed.\n";
    // Clean any partial assignments left by the old failed auto-assign runs.
    $pdo->exec("DELETE FROM seat_assignments WHERE assign_date='2026-12-05'");
    echo "Migration done. Delete this file now.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Migration failed: ' . $e->getMessage();
}
