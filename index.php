<?php
require __DIR__ . '/bootstrap.php';
$u = require_role(); $pdo = db(); sync_memberships();
$one = fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();
page_header('Dashboard');
echo '<p>Welcome, <b>' . e($u['name']) . '</b>.</p><div class="grid">';
$stat = fn($n, $l) => print '<div class="card stat"><b>' . e($n) . '</b><span>' . e($l) . '</span></div>';
if ($u['role'] === 'admin') {
    $stat($one("SELECT COUNT(*) FROM members"), 'Members');
    $stat($one("SELECT COUNT(*) FROM memberships WHERE status='active'"), 'Active memberships');
    $stat($one("SELECT COUNT(*) FROM bookings WHERE status='pending'"), 'Pending bookings');
    $stat($one("SELECT COUNT(*) FROM facilities WHERE is_active=1"), 'Active facilities');
    echo '</div><div class="card"><h2 style="margin-top:0">Quick actions</h2><div class="hero-actions"><a class="btn" href="bookings.php">Manage bookings</a><a class="btn sec" href="facilities.php">Manage facilities</a><a class="btn sec" href="members.php">Manage members</a></div></div>';
} elseif ($u['role'] === 'staff') {
    $stat($one("SELECT COUNT(*) FROM bookings WHERE status='pending'"), 'Pending requests');
    $stat($one("SELECT COUNT(*) FROM bookings WHERE status='confirmed' AND booking_date=CURDATE()"), 'Confirmed today');
    echo '</div><div class="card"><h2 style="margin-top:0">Quick actions</h2><div class="hero-actions"><a class="btn" href="bookings.php">Review booking requests</a></div></div>';
} elseif ($u['role'] === 'client') {
    $cid = $one('SELECT id FROM clients WHERE user_id=?', [$u['id']]);
    $stat($one("SELECT COUNT(*) FROM bookings WHERE client_id=?", [$cid]), 'My bookings');
    $stat($one("SELECT COUNT(*) FROM bookings WHERE client_id=? AND status='pending'", [$cid]), 'Awaiting review');
    $stat($one("SELECT COUNT(*) FROM bookings WHERE client_id=? AND status='confirmed'", [$cid]), 'Confirmed bookings');
    echo '</div>';
    echo '<div class="card"><h2 style="margin-top:0">Book a facility</h2><p class="muted">You can reserve a facility in a few simple steps: choose a facility, pick a date and time, then submit the request. Staff will confirm or reject it.</p><div class="hero-actions"><a class="btn" href="bookings.php">Book a facility now</a><a class="btn sec" href="bookings.php#book-form">Go to booking form</a></div></div>';
    $facs = $pdo->query('SELECT id,name,description,open_time,close_time FROM facilities WHERE is_active=1 ORDER BY name LIMIT 6')->fetchAll();
    if ($facs) {
        echo '<div class="card"><h2 style="margin-top:0">Available facilities</h2><div class="fac-grid">';
        foreach ($facs as $f) {
            echo '<div class="fac"><h3>'.e($f['name']).'</h3><p class="muted">'.e($f['description'] ?: 'Available for booking').'</p><p><small><b>Open:</b> '.e(substr($f['open_time'],0,5)).' - '.e(substr($f['close_time'],0,5)).'</small></p><a class="btn sm" href="bookings.php?facility_id='.$f['id'].'#book-form">Book this</a></div>';
        }
        echo '</div></div>';
    }
} else {
    $mid = $one('SELECT id FROM members WHERE user_id=?', [$u['id']]);
    $stat($one("SELECT status FROM memberships WHERE member_id=?", [$mid]) ?: 'None', 'Membership status');
    echo '</div><div class="card"><h2 style="margin-top:0">Quick actions</h2><div class="hero-actions"><a class="btn" href="my_membership.php">View my membership</a></div></div>';
}
page_footer();
