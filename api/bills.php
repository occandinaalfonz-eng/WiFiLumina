<?php
require_once __DIR__ . '/_auth.php';
$user = require_login();
$pdo  = db();

switch ($_SERVER['REQUEST_METHOD']) {
  case 'GET':
    $sql = "SELECT b.*, s.full_name, p.plan_name
            FROM bills b
            JOIN subscribers s ON s.id = b.subscriber_id
            JOIN plans p ON p.id = b.plan_id";
    if ($user['role'] === 'billing_staff') {
      json_out($pdo->query($sql . " ORDER BY b.billing_period DESC")->fetchAll(), 200);
    }
    $mine = my_subscriber_id($pdo, $user);
    if (!$mine) json_out([], 200);
    $st = $pdo->prepare($sql . " WHERE b.subscriber_id = ? ORDER BY b.billing_period DESC");
    $st->execute([$mine]);
    json_out($st->fetchAll(), 200);

  case 'POST':                                   // generate a bill (staff only)
    require_role('billing_staff');
    $b     = body();
    $sid   = (int)($b['subscriber_id'] ?? 0);
    $month = $b['billing_period'] ?? date('Y-m');
    if (!valid_month($month)) json_out(['error' => 'billing_period must be YYYY-MM'], 422);
    $period = $month . '-01';

    $st = $pdo->prepare("SELECT s.plan_id, s.account_status, p.monthly_fee
                         FROM subscribers s JOIN plans p ON p.id = s.plan_id WHERE s.id = ?");
    $st->execute([$sid]);
    $sub = $st->fetch();
    if (!$sub) json_out(['error' => 'Subscriber not found'], 404);

    $st = $pdo->prepare("SELECT id FROM bills WHERE subscriber_id=? AND billing_period=?");
    $st->execute([$sid, $period]);
    if ($st->fetch()) json_out(['error' => 'A bill for this month already exists'], 409);

    $due = (new DateTime($period))->modify('+15 days')->format('Y-m-d');
    $pdo->prepare("INSERT INTO bills (subscriber_id, plan_id, billing_period, prorated_charge, total_amount, due_date)
                   VALUES (?,?,?,0,?,?)")
        ->execute([$sid, $sub['plan_id'], $period, $sub['monthly_fee'], $due]);
    json_out(['id' => (int)$pdo->lastInsertId(), 'total_amount' => (float)$sub['monthly_fee'], 'due_date' => $due], 201);

  case 'PUT':                                    // staff can move the due date of an unpaid bill
    require_role('billing_staff');
    $id = (int)($_GET['id'] ?? 0);
    $b  = body();
    $st = $pdo->prepare("SELECT payment_status FROM bills WHERE id = ?");
    $st->execute([$id]);
    $status = $st->fetchColumn();
    if ($status === false) json_out(['error' => 'Bill not found'], 404);
    if ($status === 'paid') json_out(['error' => 'Paid bills cannot be changed'], 409);
    $d = DateTime::createFromFormat('Y-m-d', $b['due_date'] ?? '');
    if (!$d) json_out(['error' => 'due_date must be YYYY-MM-DD'], 422);
    $pdo->prepare("UPDATE bills SET due_date=? WHERE id=?")->execute([$d->format('Y-m-d'), $id]);
    json_out(['ok' => true], 200);

  default:
    json_out(['error' => 'Method not allowed'], 405);
}
