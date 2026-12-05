<?php
require_once __DIR__ . '/_auth.php';
$user = require_login();
$pdo  = db();

switch ($_SERVER['REQUEST_METHOD']) {
  case 'GET':
    $sql = "SELECT s.*, p.plan_name, p.monthly_fee
            FROM subscribers s JOIN plans p ON p.id = s.plan_id";
    if ($user['role'] === 'billing_staff') {
      json_out($pdo->query($sql . " ORDER BY s.full_name")->fetchAll(), 200);
    }
    // Subscriber: only their own row, whatever id they ask for
    $st = $pdo->prepare($sql . " WHERE s.user_id = ?");
    $st->execute([$user['id']]);
    json_out($st->fetchAll(), 200);

  case 'POST':
    require_role('billing_staff');
    $b = body();
    foreach (['user_id', 'full_name', 'email', 'phone', 'address', 'plan_id'] as $f)
      if (empty($b[$f])) json_out(['error' => "$f is required"], 422);
    if (!filter_var($b['email'], FILTER_VALIDATE_EMAIL)) json_out(['error' => 'Invalid email'], 422);

    $st = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $st->execute([$b['user_id']]);
    if ($st->fetchColumn() !== 'subscriber') json_out(['error' => 'user_id must be a subscriber login'], 422);

    $st = $pdo->prepare("SELECT status FROM plans WHERE id = ?");
    $st->execute([$b['plan_id']]);
    $ps = $st->fetchColumn();
    if ($ps === false) json_out(['error' => 'Plan not found'], 404);
    if ($ps !== 'active') json_out(['error' => 'Plan is inactive'], 409);

    try {
      $pdo->prepare("INSERT INTO subscribers (user_id, full_name, email, phone, address, plan_id)
                     VALUES (?,?,?,?,?,?)")
          ->execute([$b['user_id'], $b['full_name'], $b['email'], $b['phone'], $b['address'], $b['plan_id']]);
    } catch (PDOException $e) {
      if ($e->getCode() === '23000') json_out(['error' => 'This user already has a subscriber account'], 409);
      throw $e;
    }
    json_out(['id' => (int)$pdo->lastInsertId()], 201);

  case 'PUT':
    require_role('billing_staff');
    $id = (int)($_GET['id'] ?? 0);
    $b  = body();

    $st = $pdo->prepare("SELECT s.*, p.monthly_fee AS old_fee
                         FROM subscribers s JOIN plans p ON p.id = s.plan_id WHERE s.id = ?");
    $st->execute([$id]);
    $sub = $st->fetch();
    if (!$sub) json_out(['error' => 'Subscriber not found'], 404);

    // ---- Validate everything first ----
    $newAccountStatus = $b['account_status'] ?? null;
    if ($newAccountStatus !== null && !in_array($newAccountStatus, ['active', 'disconnected'], true))
      json_out(['error' => 'Invalid account_status'], 422);

    $change = null;
    if (isset($b['plan_id']) && (int)$b['plan_id'] !== (int)$sub['plan_id']) {
      $st = $pdo->prepare("SELECT id, monthly_fee, status FROM plans WHERE id = ?");
      $st->execute([$b['plan_id']]);
      $new = $st->fetch();
      if (!$new) json_out(['error' => 'Plan not found'], 404);
      if ($new['status'] !== 'active') json_out(['error' => 'Cannot switch to an inactive plan'], 409);

      $period = date('Y-m-01');
      $charge = prorate((float)$sub['old_fee'], (float)$new['monthly_fee'], date('Y-m-d'));

      $st = $pdo->prepare("SELECT id, payment_status FROM bills WHERE subscriber_id=? AND billing_period=?");
      $st->execute([$id, $period]);
      $bill = $st->fetch();
      if ($bill && $bill['payment_status'] !== 'unpaid')
        json_out(['error' => "This month's bill already has payments; cannot recalculate"], 409);

      $change = ['plan' => $new, 'charge' => $charge, 'period' => $period, 'bill' => $bill];
    }

    // ---- Then apply together ----
    $result = ['ok' => true];
    $pdo->beginTransaction();
    if ($newAccountStatus !== null) {
      $pdo->prepare("UPDATE subscribers SET account_status=? WHERE id=?")->execute([$newAccountStatus, $id]);
    }
    if ($change) {
      $pdo->prepare("UPDATE subscribers SET plan_id=? WHERE id=?")->execute([$change['plan']['id'], $id]);
      if ($change['bill']) {
        $pdo->prepare("UPDATE bills SET plan_id=?, prorated_charge=?, total_amount=? WHERE id=?")
            ->execute([$change['plan']['id'], $change['charge'], $change['charge'], $change['bill']['id']]);
      } else {
        $due = (new DateTime($change['period']))->modify('+15 days')->format('Y-m-d');
        $pdo->prepare("INSERT INTO bills (subscriber_id, plan_id, billing_period, prorated_charge, total_amount, due_date)
                       VALUES (?,?,?,?,?,?)")
            ->execute([$id, $change['plan']['id'], $change['period'], $change['charge'], $change['charge'], $due]);
      }
      $result['prorated_charge'] = $change['charge'];
    }
    $pdo->commit();
    json_out($result, 200);

  default:
    json_out(['error' => 'Method not allowed'], 405);
}
