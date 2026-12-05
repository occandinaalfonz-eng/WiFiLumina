<?php
require_once __DIR__ . '/_auth.php';
$pdo = db();

switch ($_SERVER['REQUEST_METHOD']) {
  case 'GET':                                   // who am I?
    json_out(require_login(), 200);

  case 'POST':                                  // login
    $b = body();
    if (empty($b['username']) || empty($b['password']))
      json_out(['error' => 'username and password are required'], 422);

    $st = $pdo->prepare("SELECT id, username, password_hash, role FROM users WHERE username = ?");
    $st->execute([$b['username']]);
    $row = $st->fetch();

    if (!$row || !password_verify($b['password'], $row['password_hash']))
      json_out(['error' => 'Wrong username or password'], 401);

    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$row['id'], 'username' => $row['username'], 'role' => $row['role']];
    json_out($_SESSION['user'], 200);

  case 'DELETE':                                // logout
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true], 200);

  default:
    json_out(['error' => 'Method not allowed'], 405);
}
