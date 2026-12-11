<?php
require __DIR__ . '/bootstrap.php';
require_role('admin'); $pdo = db(); sync_memberships();
$from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-t');
if (!strtotime($from) || !strtotime($to)) { $from = date('Y-m-01'); $to = date('Y-m-t'); }
$q = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); };
$mem = $q('SELECT status, type, COUNT(*) n FROM memberships GROUP BY status, type ORDER BY status, type');
$bk = $q('SELECT status, COUNT(*) n FROM bookings WHERE booking_date BETWEEN ? AND ? GROUP BY status', [$from, $to]);
$fac = $q("SELECT f.name, COUNT(b.id) n FROM facilities f LEFT JOIN bookings b ON b.facility_id=f.id AND b.status='confirmed' AND b.booking_date BETWEEN ? AND ? GROUP BY f.id ORDER BY n DESC", [$from, $to]);
$pay = $q('SELECT status, COUNT(*) n, COALESCE(SUM(amount),0) total FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY status', [$from, $to]);
if (isset($_GET['csv'])) {                                              // payments export
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="payments.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['Member', 'Amount', 'Date', 'Status']);
    foreach ($q('SELECT u.name, p.amount, p.paid_at, p.status FROM payments p JOIN memberships ms ON ms.id=p.membership_id JOIN members m ON m.id=ms.member_id JOIN users u ON u.id=m.user_id WHERE p.paid_at BETWEEN ? AND ?', [$from, $to]) as $r) fputcsv($o, $r);
    exit;
}
$tbl = function (array $head, array $rows) { echo '<div class="scroll"><table><tr>'; foreach ($head as $h) echo '<th>' . e($h) . '</th>'; echo '</tr>';
    foreach ($rows as $r) { echo '<tr>'; foreach ($r as $v) echo '<td>' . e($v) . '</td>'; echo '</tr>'; } if (!$rows) echo '<tr><td class="muted" colspan="' . count($head) . '">No data.</td></tr>'; echo '</table></div>'; };
page_header('Reports'); ?>
<form class="card" method="get"><div class="row"><div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div><div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div></div><br>
<button>Apply</button> <button class="sec" name="csv" value="1">Export payments (CSV)</button></form>
<h2>Memberships (current)</h2><?php $tbl(['Status', 'Type', 'Count'], $mem); ?>
<h2>Bookings by status (<?= e("$from → $to") ?>)</h2><?php $tbl(['Status', 'Count'], $bk); ?>
<h2>Confirmed bookings per facility</h2><?php $tbl(['Facility', 'Confirmed'], $fac); ?>
<h2>Payments</h2><?php $tbl(['Status', 'Records', 'Total'], array_map(fn($r) => [$r['status'], $r['n'], number_format((float)$r['total'], 2)], $pay)); ?>
<?php page_footer();
