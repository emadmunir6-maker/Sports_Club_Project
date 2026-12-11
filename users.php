<?php
require __DIR__ . '/bootstrap.php';
$me = require_role('admin'); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $a = $_POST['action'] ?? '';
    try {
        if ($a === 'create') {                                  // FR-05
            $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
            $role = $_POST['role'] ?? ''; $pw = $_POST['password'] ?? '';
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['admin','staff','member','client'], true) || !valid_password($pw))
                throw new RuntimeException('Check name, email, role and password (min 8 chars).');
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO users (name,email,phone,password_hash,role) VALUES (?,?,?,?,?)')
                ->execute([$name, $email, trim($_POST['phone'] ?? '') ?: null, password_hash($pw, PASSWORD_DEFAULT), $role]);
            $uid = (int)$pdo->lastInsertId();
            if ($role === 'member') $pdo->prepare('INSERT INTO members (user_id) VALUES (?)')->execute([$uid]);
            if ($role === 'client') $pdo->prepare('INSERT INTO clients (user_id) VALUES (?)')->execute([$uid]);
            $pdo->commit(); flash('User created.');
        } elseif ($a === 'toggle') {
            $id = (int)$_POST['id'];
            if ($id === $me['id']) throw new RuntimeException('You cannot deactivate your own account.');
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id=?')->execute([$id]); flash('Status updated.');
        } elseif ($a === 'reset') {
            if (!valid_password($_POST['password'] ?? '')) throw new RuntimeException('Password must be at least 8 characters.');
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), (int)$_POST['id']]);
            flash('Password reset.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getCode() === '23000' ? 'Email already exists.' : 'Database error.', 'err');
    } catch (RuntimeException $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash($ex->getMessage(), 'err'); }
    redirect('users.php');
}
$users = $pdo->query('SELECT * FROM users ORDER BY role, name')->fetchAll();
page_header('User accounts'); ?>
<div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="row"><div><label>Name</label><input name="name" required></div><div><label>Email</label><input type="email" name="email" required></div>
<div><label>Phone</label><input name="phone"></div><div><label>Password</label><input type="password" name="password" minlength="8" required></div>
<div><label>Role</label><select name="role"><option value="staff">Booking Staff</option><option value="member">Member</option><option value="client">Client</option><option value="admin">Admin</option></select></div></div>
<br><button>Create user</button></form></div>
<div class="scroll"><table><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($users as $x): ?><tr><td><?= e($x['name']) ?></td><td><?= e($x['email']) ?></td><td><?= e($x['role']) ?></td>
<td><?= badge($x['is_active'] ? 'active' : 'suspended') ?></td><td>
<form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="sm sec"><?= $x['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
<form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="password" name="password" placeholder="New password" minlength="8" required><button class="sm">Reset</button></form>
</td></tr><?php endforeach; ?></table></div>
<?php page_footer();
