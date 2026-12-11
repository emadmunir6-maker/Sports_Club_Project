<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function db(): PDO {
    static $p = null;
    if (!$p) {
        $p = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $p;
}
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function redirect(string $u): never { header("Location: $u"); exit; }
function csrf_field(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function check_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419); exit('Invalid or expired form token. Go back and retry.');
    }
}
function flash(?string $msg = null, string $type = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $s = db()->prepare('SELECT id,name,email,role FROM users WHERE id=? AND is_active=1');
            $s->execute([$_SESSION['uid']]);
            $u = $s->fetch() ?: null;
            if (!$u) { session_destroy(); }
        }
    }
    return $u;
}
function require_role(string ...$roles): array {   // FR-04, NFR-03
    $u = user();
    if (!$u) redirect('login.php');
    if ($roles && !in_array($u['role'], $roles, true)) { http_response_code(403); exit('Access denied.'); }
    return $u;
}
function valid_password(string $p): bool { return strlen($p) >= 8; }
function sync_memberships(): void {
    db()->exec("UPDATE memberships SET status='expired' WHERE status='active' AND end_date < CURDATE()");
}
function has_conflict(PDO $pdo, int $fac, string $date, string $st, string $en, int $exclude = 0): bool {
    $s = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE facility_id=? AND booking_date=? AND status='confirmed'
        AND start_time < ? AND end_time > ? AND id <> ?");
    $s->execute([$fac, $date, $en, $st, $exclude]);
    return (int)$s->fetchColumn() > 0;
}
function badge(string $s): string { return '<span class="badge b-' . e($s) . '">' . e(ucfirst($s)) . '</span>'; }

function page_header(string $title): void {
    $u = user(); $nav = [];
    if ($u) {
        $nav['index.php'] = 'Dashboard';
        switch ($u['role']) {
            case 'admin': $nav += ['users.php'=>'Users','members.php'=>'Members','facilities.php'=>'Facilities','bookings.php'=>'Bookings','reports.php'=>'Reports']; break;
            case 'staff': $nav['bookings.php'] = 'Booking requests'; break;
            case 'client': $nav['bookings.php'] = 'Book a facility'; break;
            case 'member': $nav['my_membership.php'] = 'My membership'; break;
        }
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>' . e($title) . ' - Sports Club</title><link rel="stylesheet" href="assets/style.css"></head><body>
<header><div class="wrap bar"><a class="brand" href="index.php">Sports Club</a><nav>';
    foreach ($nav as $href => $label) echo '<a href="' . $href . '">' . e($label) . '</a>';
    if ($u) echo '<span class="who">' . e($u['name']) . ' (' . e($u['role']) . ')</span><a href="logout.php">Logout</a>';
    echo '</nav></div></header><main class="wrap"><h1>' . e($title) . '</h1>';
    if ($f = flash()) echo '<div class="flash ' . ($f[1] === 'err' ? 'err' : 'ok') . '">' . e($f[0]) . '</div>';
}
function page_footer(): void { echo '</main></body></html>'; }
