<?php
require __DIR__ . '/bootstrap.php';
$u = require_role('admin', 'staff', 'client'); $pdo = db();
$isClient = $u['role'] === 'client'; $clientId = 0;
if ($isClient) {
    $s = $pdo->prepare('SELECT id FROM clients WHERE user_id=?'); $s->execute([$u['id']]); $clientId = (int)$s->fetchColumn();
    if (!$clientId) { // safety: create missing client record
        $pdo->prepare('INSERT IGNORE INTO clients (user_id) VALUES (?)')->execute([$u['id']]);
        $s->execute([$u['id']]); $clientId = (int)$s->fetchColumn();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    try {
        if ($isClient && $a === 'create') {                          // FR-11, FR-12, FR-13
            $f = (int)($_POST['facility_id'] ?? 0); $d = $_POST['booking_date'] ?? ''; $st = substr($_POST['start_time'] ?? '', 0, 5); $en = substr($_POST['end_time'] ?? '', 0, 5);
            $s = $pdo->prepare('SELECT * FROM facilities WHERE id=? AND is_active=1'); $s->execute([$f]); $fac = $s->fetch();
            if (!$fac) throw new RuntimeException('Please choose an available facility.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d) || !preg_match('/^\d{2}:\d{2}$/', $st) || !preg_match('/^\d{2}:\d{2}$/', $en)) throw new RuntimeException('Please enter a valid date and time.');
            if ($en <= $st) throw new RuntimeException('End time must be after start time.');
            if (strtotime("$d $st") <= time()) throw new RuntimeException('Booking must be in the future.');
            if ($st < substr($fac['open_time'], 0, 5) || $en > substr($fac['close_time'], 0, 5)) throw new RuntimeException('Selected time is outside opening hours (' . substr($fac['open_time'], 0, 5) . ' - ' . substr($fac['close_time'], 0, 5) . ').');
            if (has_conflict($pdo, $f, $d, $st, $en)) throw new RuntimeException('This time slot is already confirmed for another booking. Please choose a different time.');
            $pdo->prepare('INSERT INTO bookings (client_id,facility_id,booking_date,start_time,end_time) VALUES (?,?,?,?,?)')->execute([$clientId, $f, $d, $st, $en]);
            flash('Booking request submitted successfully. Status: Pending (waiting for staff review).');
        } elseif ($isClient && $a === 'cancel') {                    // FR-18, BR-10
            $s = $pdo->prepare("SELECT * FROM bookings WHERE id=? AND client_id=? AND status IN ('pending','confirmed')"); $s->execute([$id, $clientId]); $b = $s->fetch();
            if (!$b) throw new RuntimeException('Booking cannot be cancelled.');
            if (strtotime($b['booking_date'] . ' ' . $b['start_time']) - time() < CANCEL_HOURS * 3600) throw new RuntimeException('Bookings can only be cancelled at least ' . CANCEL_HOURS . ' hours before the start time.');
            $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id=?")->execute([$id]); flash('Booking cancelled.');
        } elseif (!$isClient && $a === 'confirm') {                  // FR-16, FR-14, BR-06
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT * FROM bookings WHERE id=? AND status='pending' FOR UPDATE"); $s->execute([$id]); $b = $s->fetch();
            if (!$b) throw new RuntimeException('Only pending bookings can be confirmed.');
            $pdo->prepare('SELECT id FROM facilities WHERE id=? FOR UPDATE')->execute([$b['facility_id']]);
            if (has_conflict($pdo, (int)$b['facility_id'], $b['booking_date'], substr($b['start_time'], 0, 5), substr($b['end_time'], 0, 5), $id)) throw new RuntimeException('Conflict: another confirmed booking overlaps this slot.');
            $pdo->prepare("UPDATE bookings SET status='confirmed', handled_by=? WHERE id=?")->execute([$u['id'], $id]);
            $pdo->commit(); flash('Booking confirmed.');
        } elseif (!$isClient && $a === 'reject') {
            $n = $pdo->prepare("UPDATE bookings SET status='rejected', handled_by=?, note=? WHERE id=? AND status='pending'");
            $n->execute([$u['id'], substr(trim($_POST['note'] ?? ''), 0, 255) ?: null, $id]); flash('Booking rejected.');
        } elseif (!$isClient && $a === 'cancel') {
            $pdo->prepare("UPDATE bookings SET status='cancelled', handled_by=? WHERE id=? AND status IN ('pending','confirmed')")->execute([$u['id'], $id]); flash('Booking cancelled.');
        }
    } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash($ex->getMessage(), 'err'); }
    redirect('bookings.php' . ($isClient && isset($_POST['facility_id']) ? '?facility_id='.(int)$_POST['facility_id'] : ''));
}

$filter = $_GET['status'] ?? '';
$sql = 'SELECT b.*, f.name AS facility, u.name AS client_name FROM bookings b JOIN facilities f ON f.id=b.facility_id JOIN clients c ON c.id=b.client_id JOIN users u ON u.id=c.user_id';
$where = []; $par = [];
if ($isClient) { $where[] = 'b.client_id=?'; $par[] = $clientId; }
if (in_array($filter, ['pending','confirmed','rejected','cancelled'], true)) { $where[] = 'b.status=?'; $par[] = $filter; }
$s = $pdo->prepare($sql . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.booking_date DESC, b.start_time DESC LIMIT 300'); $s->execute($par); $rows = $s->fetchAll();
page_header($isClient ? 'Book a facility' : 'Booking requests');

if ($isClient):
    $facs = $pdo->query('SELECT id,name,description,open_time,close_time FROM facilities WHERE is_active=1 ORDER BY name')->fetchAll();
    $selected = (int)($_GET['facility_id'] ?? 0);
?>
<div class="card">
  <h2 style="margin-top:0">How booking works</h2>
  <ol class="steps muted">
    <li><b>Choose a facility</b> below (football pitch, tennis court, swimming pool, etc.).</li>
    <li><b>Select date and time</b> within the facility opening hours.</li>
    <li>Click <b>Submit booking request</b>. Your request will be <span class="badge b-pending">Pending</span>.</li>
    <li>Staff/Admin will confirm or reject it. You can see the status in the table below.</li>
  </ol>
  <p class="muted" style="margin:8px 0 0"><small>Note: you can cancel a booking at least <?= (int)CANCEL_HOURS ?> hours before the start time.</small></p>
</div>

<div class="card">
  <h2 style="margin-top:0">1) Choose a facility</h2>
  <?php if (!$facs): ?>
    <p class="muted">No facilities are available right now. Please contact the admin.</p>
  <?php else: ?>
    <div class="fac-grid">
      <?php foreach ($facs as $f): $isSel = ($selected === (int)$f['id']); ?>
        <div class="fac" style="<?= $isSel ? 'border-color:#0b6fa4;box-shadow:0 0 0 2px #d6ecf7;' : '' ?>">
          <h3><?= e($f['name']) ?></h3>
          <p class="muted"><?= e($f['description'] ?: 'Available for booking') ?></p>
          <p><small><b>Open:</b> <?= e(substr($f['open_time'],0,5)) ?> - <?= e(substr($f['close_time'],0,5)) ?></small></p>
          <a class="btn sm" href="bookings.php?facility_id=<?= $f['id'] ?>#book-form"><?= $isSel ? 'Selected' : 'Book this facility' ?></a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card" id="book-form">
  <h2 style="margin-top:0">2) Submit booking request</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="row">
      <div>
        <label>Facility *</label>
        <select name="facility_id" required>
          <option value="">-- Select a facility --</option>
          <?php foreach ($facs as $f): ?>
            <option value="<?= $f['id'] ?>" <?= $selected === (int)$f['id'] ? 'selected' : '' ?>><?= e($f['name'] . ' (' . substr($f['open_time'], 0, 5) . '-' . substr($f['close_time'], 0, 5) . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label>Date *</label><input type="date" name="booking_date" min="<?= date('Y-m-d') ?>" required></div>
      <div><label>Start time *</label><input type="time" name="start_time" required></div>
      <div><label>End time *</label><input type="time" name="end_time" required></div>
    </div>
    <br><button type="submit">Submit booking request</button>
    <span class="muted" style="margin-left:8px"><small>The request will be reviewed by staff.</small></span>
  </form>
</div>

<h2>My bookings</h2>
<p class="muted">Track your booking status here.</p>
<?php else: ?>
<p>Review and manage client booking requests.</p>
<p>Filter: <?php foreach (['' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $k => $v) echo '<a class="btn sm ' . ($filter === $k ? '' : 'sec') . '" href="bookings.php' . ($k ? "?status=$k" : '') . '">' . $v . '</a> '; ?></p>
<?php endif; ?>

<div class="scroll"><table><tr><th>#</th><?= $isClient ? '' : '<th>Client</th>' ?><th>Facility</th><th>Date</th><th>Time</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($rows as $r): $act = in_array($r['status'], ['pending', 'confirmed'], true); ?>
<tr><td><?= $r['id'] ?></td><?= $isClient ? '' : '<td>' . e($r['client_name']) . '</td>' ?><td><?= e($r['facility']) ?></td><td><?= e($r['booking_date']) ?></td>
<td><?= e(substr($r['start_time'], 0, 5) . ' - ' . substr($r['end_time'], 0, 5)) ?></td><td><?= badge($r['status']) ?><?= $r['note'] ? '<br><small>' . e($r['note']) . '</small>' : '' ?></td><td>
<?php if (!$isClient && $r['status'] === 'pending'): ?>
<form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="sm ok">Confirm</button></form>
<form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input name="note" placeholder="Reason (optional)"><button class="sm danger">Reject</button></form>
<?php endif; if ($act): ?><form class="inline" method="post" onsubmit="return confirm('Cancel this booking?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="sm sec">Cancel</button></form><?php endif; ?>
</td></tr><?php endforeach; if (!$rows) echo '<tr><td colspan="7" class="muted">No bookings yet.</td></tr>'; ?></table></div>
<?php page_footer();
