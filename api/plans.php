<?php
require_once __DIR__ . '/_auth.php';
$user = require_login();
$pdo  = db();

switch ($_SERVER['REQUEST_METHOD']) {
  case 'GET':
    json_out($pdo->query("SELECT * FROM plans ORDER BY monthly_fee")->fetchAll(), 200);

  case 'POST':
    require_role('billing_staff');
    $b = body();
    if (empty($b['plan_name']) || empty($b['speed']) || !is_numeric($b['monthly_fee'] ?? null) || $b['monthly_fee'] <= 0)
      json_out(['error' => 'plan_name, speed and a positive monthly_fee are required'], 422);
    try {
      $st = $pdo->prepare("INSERT INTO plans (plan_name, speed, monthly_fee) VALUES (?,?,?)");
      $st->execute([$b['plan_name'], $b['speed'], $b['monthly_fee']]);
    } catch (PDOException $e) {
      if ($e->getCode() === '23000') json_out(['error' => 'Plan name already exists'], 409);
      throw $e;
    }
    json_out(['id' => (int)$pdo->lastInsertId()], 201);

  case 'PUT':
    require_role('billing_staff');
    $id = (int)($_GET['id'] ?? 0);
    $b  = body();
    $st = $pdo->prepare("SELECT * FROM plans WHERE id = ?");
    $st->execute([$id]);
    $plan = $st->fetch();
    if (!$plan) json_out(['error' => 'Plan not found'], 404);

    $name   = $b['plan_name']   ?? $plan['plan_name'];
    $speed  = $b['speed']       ?? $plan['speed'];
    $fee    = $b['monthly_fee'] ?? $plan['monthly_fee'];
    $status = $b['status']      ?? $plan['status'];
    if (!is_numeric($fee) || $fee <= 0) json_out(['error' => 'monthly_fee must be positive'], 422);
    if (!in_array($status, ['active', 'inactive'], true)) json_out(['error' => 'Invalid status'], 422);

    $pdo->prepare("UPDATE plans SET plan_name=?, speed=?, monthly_fee=?, status=? WHERE id=?")
        ->execute([$name, $speed, $fee, $status, $id]);
    json_out(['ok' => true], 200);

  default:
    json_out(['error' => 'Method not allowed'], 405);
}
