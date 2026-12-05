<?php
// Helper (never called directly): login and role checks, done on the server.
require_once __DIR__ . '/_db.php';
require_once __DIR__ . '/_rules.php';

if (session_status() === PHP_SESSION_NONE) session_start();

function require_login(): array {
  if (empty($_SESSION['user'])) json_out(['error' => 'Login required'], 401);
  return $_SESSION['user'];
}

function require_role(string $role): array {
  $u = require_login();
  if ($u['role'] !== $role) json_out(['error' => 'Not allowed for your role'], 403);
  return $u;
}

// The subscriber row of the logged-in user (never trust an id from the client)
function my_subscriber_id(PDO $pdo, array $user): ?int {
  $st = $pdo->prepare("SELECT id FROM subscribers WHERE user_id = ?");
  $st->execute([$user['id']]);
  $id = $st->fetchColumn();
  return $id === false ? null : (int)$id;
}
