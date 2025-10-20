<?php
// core.php
declare(strict_types=1);

session_start();
date_default_timezone_set('Asia/Tbilisi');

function db(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;

  // 🔧 შეცვალე საჭიროებისამებრ
  $host = '127.0.0.1';
  $db   = 'hr_soft';
  $user = 'root';
  $pass = '';
  $dsn  = "mysql:host=$host;dbname=$db;charset=utf8mb4";

  $pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
  return $pdo;
}

function redirect(string $url): never {
  header("Location: $url");
  exit;
}

function is_post(): bool {
  return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function current_user(): ?array {
  return $_SESSION['user'] ?? null;
}

function login_required(): void {
  if (!current_user()) redirect('login.php');
}

function is_admin(): bool {
  $u = current_user();
  return $u && strcasecmp($u['role_name'] ?? '', 'Admin') === 0;
}

/** Load permissions for current user into session cache */
function refresh_permissions(): void {
  $u = current_user();
  if (!$u) { $_SESSION['perm_codes'] = []; return; }
  if (is_admin()) { // Admin sees all
    $_SESSION['perm_codes'] = ['*'];
    return;
  }
  $sql = "SELECT p.code
          FROM role_permissions rp
          JOIN permissions p ON p.id = rp.permission_id
          WHERE rp.role_id = ?";
  $st = db()->prepare($sql);
  $st->execute([$u['role_id']]);
  $_SESSION['perm_codes'] = array_map(fn($r) => $r['code'], $st->fetchAll());
}

/** Check permission by code */
function can(string $perm): bool {
  $perms = $_SESSION['perm_codes'] ?? null;
  if ($perms === null) { refresh_permissions(); $perms = $_SESSION['perm_codes'] ?? []; }
  if (in_array('*', $perms, true)) return true; // Admin shortcut
  return in_array($perm, $perms, true);
}

/* ================================
 * Phase 1 — Shift helpers
 * ================================ */

/**
 * Return the client's public IP (safe-by-default).
 * If later you add a trusted reverse proxy, extend this to read a header conditionally.
 */
function get_client_ip(): string {
  // Basic, safe default
  $ip = $_SERVER['REMOTE_ADDR'] ?? '';

  // If you later place the app behind a trusted reverse proxy (e.g., Nginx/Cloudflare),
  // you can safely enable the block below (and verify the proxy's source IPs).
  // if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
  //   $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
  //   $cand  = trim($parts[0]);
  //   if (filter_var($cand, FILTER_VALIDATE_IP)) {
  //     $ip = $cand;
  //   }
  // }

  return (string)$ip;
}

/**
 * Check if an IP is allowed to clock (exists & active in ip_whitelist).
 */
function is_allowed_ip(string $ip): bool {
  if ($ip === '') return false;
  $pdo = db();
  $st = $pdo->prepare("SELECT 1 FROM ip_whitelist WHERE public_ip = ? AND active = 1 LIMIT 1");
  $st->execute([$ip]);
  return (bool)$st->fetchColumn();
}

/**
 * Unified server time as 'Y-m-d H:i:s'.
 * Use this when writing shift_logs to keep consistency.
 */
function now_ts(): string {
  return date('Y-m-d H:i:s');
}
