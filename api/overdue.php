<?php
require_once __DIR__ . '/_auth.php';
require_role('billing_staff');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_out(['error' => 'Method not allowed'], 405);

$sql = "SELECT s.id AS subscriber_id, s.full_name, s.account_status,
               b.id AS bill_id, b.total_amount, b.due_date,
               DATEDIFF(CURDATE(), b.due_date) AS days_overdue
        FROM bills b JOIN subscribers s ON s.id = b.subscriber_id
        WHERE b.payment_status <> 'paid'
          AND b.due_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ORDER BY days_overdue DESC";
json_out($pdo->query($sql)->fetchAll(), 200);
