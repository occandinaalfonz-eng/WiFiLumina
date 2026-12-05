<?php
require_once __DIR__ . '/_auth.php';
$user = require_login();
$pdo  = db();

switch ($_SERVER['REQUEST_METHOD']) {
  case 'GET':
    $sql = "SELECT pay.*, s.full_name FROM payments pay
            JOIN subscribers s ON s.id = pay.subscriber_id";
    if ($user['role'] === 'billing_staff') {
      json_out($pdo->query($sql . " ORDER BY pay.payment_date DESC")->fetchAll(), 200);
    }
    $mine = my_subscriber_id($pdo, $user);
    if (!$mine) json_out([], 200);
    $st = $pdo->prepare($sql . " WHERE pay.subscriber_id = ? ORDER BY pay.payment_date DESC");
    $st->execute([$mine]);
    json_out($st->fetchAll(), 200);

  case 'POST':                                   // record a payment (staff only)
    require_role('billing_staff');
    $b      = body();
    $amount = $b['amount_paid'] ?? null;
    $method = $b['payment_method'] ?? '';
    $ref    = trim($b['reference_number'] ?? '') ?: null;

    if (!is_numeric($amount) || $amount <= 0) json_out(['error' => 'amount_paid must be positive'], 422);
    if (!in_array($method, ['cash', 'gcash', 'bank_transfer'], true)) json_out(['error' => 'Invalid payment_method'], 422);

    $st = $pdo->prepare("SELECT id, subscriber_id, total_amount, payment_status FROM bills WHERE id = ?");
    $st->execute([(int)($b['bill_id'] ?? 0)]);
    $bill = $st->fetch();
    if (!$bill) json_out(['error' => 'Bill not found'], 404);
    if ($bill['payment_status'] === 'paid') json_out(['error' => 'Bill is already paid'], 409);

    $st = $pdo->prepare("SELECT COALESCE(SUM(amount_paid),0) FROM payments WHERE bill_id = ?");
    $st->execute([$bill['id']]);
    $balance = round((float)$bill['total_amount'] - (float)$st->fetchColumn(), 2);
    if ($amount > $balance) json_out(['error' => "Amount exceeds the balance of $balance"], 409);

    $newStatus = ($amount >= $balance) ? 'paid' : 'partially_paid';

    try {
      $pdo->beginTransaction();
      $pdo->prepare("INSERT INTO payments (bill_id, subscriber_id, amount_paid, payment_date, payment_method, reference_number)
                     VALUES (?,?,?,CURDATE(),?,?)")
          ->execute([$bill['id'], $bill['subscriber_id'], $amount, $method, $ref]);
      $pdo->prepare("UPDATE bills SET payment_status=? WHERE id=?")->execute([$newStatus, $bill['id']]);
      $pdo->commit();
    } catch (PDOException $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      if ($e->getCode() === '23000') json_out(['error' => 'Reference number already used'], 409);
      throw $e;
    }
    json_out(['bill_status' => $newStatus, 'balance_left' => round($balance - $amount, 2)], 201);

  default:
    json_out(['error' => 'Method not allowed'], 405);   // payments are never edited
}
