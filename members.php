<?php
require __DIR__ . '/bootstrap.php';
require_role('admin'); $pdo = db(); sync_memberships();
$id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = $_POST['action'] ?? ''; $mid = (int)($_POST['member_id'] ?? 0);
    try {
        if ($a === 'membership') {                                // FR-07, FR-08, FR-10
            $type = $_POST['type'] ?? ''; $st = $_POST['start_date'] ?? ''; $en = $_POST['end_date'] ?? ''; $status = $_POST['status'] ?? '';
            if (!in_array($type, ['basic','standard','premium'], true) || !in_array($status, ['active','expired','suspended'], true)
                || !strtotime($st) || !strtotime($en) || $en < $st) throw new RuntimeException('Invalid membership data (end date must not be before start date).');
            $pdo->prepare('INSERT INTO memberships (member_id,type,start_date,end_date,status) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE type=VALUES(type),start_date=VALUES(start_date),end_date=VALUES(end_date),status=VALUES(status)')
                ->execute([$mid, $type, $st, $en, $status]);
            flash('Membership saved.');
        } elseif ($a === 'payment') {                             // FR-24, FR-25, FR-27
            $amt = (float)($_POST['amount'] ?? 0); $date = $_POST['paid_at'] ?? ''; $ps = $_POST['status'] ?? '';
            $m = $pdo->prepare('SELECT id FROM memberships WHERE member_id=?'); $m->execute([$mid]); $msid = $m->fetchColumn();
            if (!$msid) throw new RuntimeException('Create a membership first.');
            if ($amt <= 0 || !strtotime($date) || !in_array($ps, ['paid','pending','failed','refunded'], true)) throw new RuntimeException('Invalid payment data.');
            $pdo->prepare('INSERT INTO payments (membership_id,amount,paid_at,status,notes) VALUES (?,?,?,?,?)')
                ->execute([$msid, $amt, $date, $ps, substr(trim($_POST['notes'] ?? ''), 0, 255) ?: null]);
            flash('Payment record stored.');
        } elseif ($a === 'paystatus') {
            if (in_array($_POST['status'] ?? '', ['paid','pending','failed','refunded'], true))
                $pdo->prepare('UPDATE payments SET status=? WHERE id=?')->execute([$_POST['status'], (int)$_POST['pid']]);
            flash('Payment updated.');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
    redirect('members.php?id=' . $mid);
}
if ($id) {
    $s = $pdo->prepare('SELECT m.id, u.name, u.email, u.phone FROM members m JOIN users u ON u.id=m.user_id WHERE m.id=?'); $s->execute([$id]);
    $m = $s->fetch(); if (!$m) { http_response_code(404); exit('Member not found'); }
    $s = $pdo->prepare('SELECT * FROM memberships WHERE member_id=?'); $s->execute([$id]); $ms = $s->fetch() ?: [];
    $pays = [];
    if ($ms) { $s = $pdo->prepare('SELECT * FROM payments WHERE membership_id=? ORDER BY paid_at DESC,id DESC'); $s->execute([$ms['id']]); $pays = $s->fetchAll(); }
    page_header('Member: ' . $m['name']);
    echo '<p><a href="members.php">← All members</a> · ' . e($m['email']) . ' · ' . e($m['phone']) . '</p>'; ?>
<h2>Membership</h2><div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="membership"><input type="hidden" name="member_id" value="<?= $id ?>">
<div class="row"><div><label>Type</label><select name="type"><?php foreach (['basic','standard','premium'] as $t) echo '<option ' . (($ms['type'] ?? '') === $t ? 'selected' : '') . '>' . $t . '</option>'; ?></select></div>
<div><label>Start date</label><input type="date" name="start_date" required value="<?= e($ms['start_date'] ?? date('Y-m-d')) ?>"></div>
<div><label>End date</label><input type="date" name="end_date" required value="<?= e($ms['end_date'] ?? date('Y-m-d', strtotime('+1 year'))) ?>"></div>
<div><label>Status</label><select name="status"><?php foreach (['active','expired','suspended'] as $t) echo '<option ' . (($ms['status'] ?? 'active') === $t ? 'selected' : '') . '>' . $t . '</option>'; ?></select></div></div>
<br><button>Save membership</button></form></div>
<h2>Payments</h2>
<?php if ($ms): ?><div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="payment"><input type="hidden" name="member_id" value="<?= $id ?>">
<div class="row"><div><label>Amount</label><input type="number" step="0.01" min="0.01" name="amount" required></div>
<div><label>Date</label><input type="date" name="paid_at" value="<?= date('Y-m-d') ?>" required></div>
<div><label>Status</label><select name="status"><option>paid</option><option>pending</option><option>failed</option><option>refunded</option></select></div>
<div><label>Notes</label><input name="notes" maxlength="255"></div></div><br><button>Add payment record</button></form></div>
<div class="scroll"><table><tr><th>Date</th><th>Amount</th><th>Status</th><th>Notes</th><th>Change status</th></tr>
<?php foreach ($pays as $p): ?><tr><td><?= e($p['paid_at']) ?></td><td><?= number_format((float)$p['amount'], 2) ?></td><td><?= badge($p['status']) ?></td><td><?= e($p['notes']) ?></td>
<td><form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="paystatus"><input type="hidden" name="member_id" value="<?= $id ?>"><input type="hidden" name="pid" value="<?= $p['id'] ?>">
<select name="status" style="width:110px"><?php foreach (['paid','pending','failed','refunded'] as $t) echo '<option ' . ($p['status'] === $t ? 'selected' : '') . '>' . $t . '</option>'; ?></select><button class="sm">Save</button></form></td></tr><?php endforeach; ?></table></div>
<?php else: echo '<p class="muted">Save a membership first to record payments.</p>'; endif;
    page_footer(); exit;
}
$rows = $pdo->query('SELECT m.id, u.name, u.email, u.is_active, ms.type, ms.end_date, ms.status FROM members m JOIN users u ON u.id=m.user_id LEFT JOIN memberships ms ON ms.member_id=m.id ORDER BY u.name')->fetchAll();
page_header('Members'); ?>
<p class="muted">New members register themselves or are created in <a href="users.php">Users</a> (role Member). Open a member to manage the membership and payments.</p>
<div class="scroll"><table><tr><th>Name</th><th>Email</th><th>Type</th><th>Ends</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['type'] ?? '—') ?></td><td><?= e($r['end_date'] ?? '—') ?></td>
<td><?= $r['status'] ? badge($r['status']) : '—' ?></td><td><a class="btn" href="members.php?id=<?= $r['id'] ?>">Manage</a></td></tr><?php endforeach; ?></table></div>
<?php page_footer();
