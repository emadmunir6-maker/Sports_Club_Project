<?php
require __DIR__ . '/bootstrap.php';
if (user()) redirect('index.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $_SESSION['fails'] = $_SESSION['fails'] ?? 0;
    if ($_SESSION['fails'] >= 5) { sleep(2); }           // basic brute-force slowdown
    $s = db()->prepare('SELECT * FROM users WHERE email=? AND is_active=1');
    $s->execute([trim($_POST['email'] ?? '')]);
    $u = $s->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {   // FR-02
        session_regenerate_id(true);
        $_SESSION = ['uid' => (int)$u['id']];
        redirect('index.php');
    }
    $_SESSION['fails']++;
    flash('Invalid email or password.', 'err');
    redirect('login.php');
}
page_header('Login'); ?>
<div class="card auth"><h2 style="margin-top:0">Login</h2>
<p class="muted" style="margin-top:-4px">Sign in to manage your bookings or membership.</p>
<form method="post"><?= csrf_field() ?>
<label>Email</label><input type="email" name="email" required autofocus placeholder="name@example.com">
<label>Password</label><input type="password" name="password" required placeholder="Your password"><br><br>
<button>Login</button> <a class="btn sec" href="register.php">Create an account</a></form>
<div class="note" style="margin-top:14px"><b>New here?</b> Click <b>Create an account</b>. Choose <b>Client</b> if you want to book a facility, or <b>Club member</b> if you want a membership.</div>
</div>
<?php page_footer();
