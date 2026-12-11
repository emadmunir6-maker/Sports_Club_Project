<?php
require __DIR__ . '/bootstrap.php';
require_role('admin'); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    try {
        if ($a === 'save') {                                       // FR-20, FR-21
            $name = trim($_POST['name'] ?? ''); $o = $_POST['open_time'] ?? ''; $c = $_POST['close_time'] ?? '';
            if ($name === '' || !preg_match('/^\d{2}:\d{2}/', $o) || !preg_match('/^\d{2}:\d{2}/', $c) || $c <= $o) throw new RuntimeException('Enter a name and valid opening hours.');
            $desc = substr(trim($_POST['description'] ?? ''), 0, 255) ?: null;
            if ($id) $pdo->prepare('UPDATE facilities SET name=?,description=?,open_time=?,close_time=? WHERE id=?')->execute([$name, $desc, $o, $c, $id]);
            else $pdo->prepare('INSERT INTO facilities (name,description,open_time,close_time) VALUES (?,?,?,?)')->execute([$name, $desc, $o, $c]);
            flash('Facility saved.');
        } elseif ($a === 'toggle') {
            $pdo->prepare('UPDATE facilities SET is_active = 1 - is_active WHERE id=?')->execute([$id]); flash('Availability updated.');
        } elseif ($a === 'delete') {                               // FR-22: only when no bookings exist
            $s = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE facility_id=?'); $s->execute([$id]);
            if ($s->fetchColumn() > 0) throw new RuntimeException('Facility has bookings; deactivate it instead.');
            $pdo->prepare('DELETE FROM facilities WHERE id=?')->execute([$id]); flash('Facility deleted.');
        }
    } catch (PDOException $ex) { flash('Facility name already exists or data is invalid.', 'err'); }
      catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
    redirect('facilities.php');
}
$edit = null;
if (!empty($_GET['edit'])) { $s = $pdo->prepare('SELECT * FROM facilities WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: null; }
$rows = $pdo->query('SELECT * FROM facilities ORDER BY name')->fetchAll();
page_header('Facilities'); ?>
<div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
<div class="row"><div><label>Name</label><input name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
<div><label>Description</label><input name="description" value="<?= e($edit['description'] ?? '') ?>"></div>
<div><label>Opens</label><input type="time" name="open_time" required value="<?= e(substr($edit['open_time'] ?? '08:00', 0, 5)) ?>"></div>
<div><label>Closes</label><input type="time" name="close_time" required value="<?= e(substr($edit['close_time'] ?? '22:00', 0, 5)) ?>"></div></div>
<br><button><?= $edit ? 'Update facility' : 'Add facility' ?></button> <?php if ($edit) echo '<a href="facilities.php">Cancel</a>'; ?></form></div>
<div class="scroll"><table><tr><th>Name</th><th>Description</th><th>Hours</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['description']) ?></td><td><?= e(substr($r['open_time'], 0, 5) . '–' . substr($r['close_time'], 0, 5)) ?></td>
<td><?= badge($r['is_active'] ? 'active' : 'suspended') ?></td><td><a class="btn sm" href="facilities.php?edit=<?= $r['id'] ?>">Edit</a>
<?php foreach (['toggle' => $r['is_active'] ? 'Deactivate' : 'Activate', 'delete' => 'Delete'] as $act => $lbl): ?>
<form class="inline" method="post" <?= $act === 'delete' ? 'onsubmit="return confirm(\'Delete this facility?\')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="sm <?= $act === 'delete' ? 'danger' : 'sec' ?>"><?= $lbl ?></button></form>
<?php endforeach; ?></td></tr><?php endforeach; ?></table></div>
<?php page_footer();
