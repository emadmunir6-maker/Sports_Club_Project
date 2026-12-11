<?php
require __DIR__ . '/bootstrap.php';
$u = require_role('member'); $pdo = db(); sync_memberships();
$s = $pdo->prepare('SELECT ms.* FROM memberships ms JOIN members m ON m.id=ms.member_id WHERE m.user_id=?'); $s->execute([$u['id']]); $ms = $s->fetch();   // FR-09
page_header('My membership');
if (!$ms) { echo '<div class="card">No membership has been created for you yet. Please contact the club office.</div>'; page_footer(); exit; }
echo '<div class="card"><p><b>Type:</b> ' . e(ucfirst($ms['type'])) . '</p><p><b>Period:</b> ' . e($ms['start_date']) . ' → ' . e($ms['end_date']) . '</p><p><b>Status:</b> ' . badge($ms['status']) . '</p></div><h2>My payments</h2>';
$s = $pdo->prepare('SELECT * FROM payments WHERE membership_id=? ORDER BY paid_at DESC'); $s->execute([$ms['id']]); ?>
<div class="scroll"><table><tr><th>Date</th><th>Amount</th><th>Status</th><th>Notes</th></tr>
<?php foreach ($s as $p): ?><tr><td><?= e($p['paid_at']) ?></td><td><?= number_format((float)$p['amount'], 2) ?></td><td><?= badge($p['status']) ?></td><td><?= e($p['notes']) ?></td></tr><?php endforeach; ?></table></div>
<?php page_footer();
