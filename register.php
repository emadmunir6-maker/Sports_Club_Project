<?php
require __DIR__ . '/bootstrap.php';
if (user()) redirect('index.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? ''); $pw = $_POST['password'] ?? '';
    $role = ($_POST['role'] ?? '') === 'member' ? 'member' : 'client';
    $err = null;
    if ($name === '' || strlen($name) > 100) $err = 'Enter a valid name.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email.';
    elseif ($phone !== '' && !preg_match('/^[0-9+\-\s]{6,30}$/', $phone)) $err = 'Enter a valid phone number.';
    elseif (!valid_password($pw)) $err = 'Password must be at least 8 characters.';
    if (!$err) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO users (name,email,phone,password_hash,role) VALUES (?,?,?,?,?)')
                ->execute([$name, $email, $phone ?: null, password_hash($pw, PASSWORD_DEFAULT), $role]);
            $uid = (int)$pdo->lastInsertId();
            $pdo->prepare($role === 'member' ? 'INSERT INTO members (user_id) VALUES (?)' : 'INSERT INTO clients (user_id) VALUES (?)')->execute([$uid]);
            $pdo->commit();
            flash('Account created successfully. Please login with your email and password.'); redirect('login.php');
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $err = $ex->getCode() === '23000' ? 'This email is already registered.' : 'Could not create the account.';
        }
    }
    flash($err, 'err'); redirect('register.php');
}
page_header('Create account'); ?>
<div class="card" style="max-width:760px;margin:20px auto">
  <h2 style="margin-top:0">Create your account</h2>
  <p class="muted" style="margin-top:-4px">Follow the steps below. It takes less than a minute.</p>

  <div class="grid" style="margin:14px 0">
    <div class="card" style="margin:0;background:#f8fbff">
      <b>Step 1 — Choose account type</b>
      <p class="muted" style="margin:6px 0 0"><b>Client</b>: you want to book facilities (football pitch, tennis court, swimming pool, etc.).<br><br><b>Club member</b>: you have/need a club membership and want to view your membership and payments.</p>
    </div>
    <div class="card" style="margin:0;background:#f8fbff">
      <b>Step 2 — How it works</b>
      <p class="muted" style="margin:6px 0 0">1. Register an account.<br>2. Login to your dashboard.<br>3. Client: choose a facility, date and time, then submit a booking request.<br>4. Staff/Admin confirms or rejects the request. You can track the status from "My bookings".</p>
    </div>
  </div>

  <form method="post" autocomplete="off"><?= csrf_field() ?>
    <div class="row">
      <div><label>Full name *</label><input name="name" required maxlength="100" placeholder="e.g. Ahmed Ali"></div>
      <div><label>Email address *</label><input type="email" name="email" required placeholder="name@example.com"></div>
    </div>
    <div class="row">
      <div><label>Phone number (optional)</label><input name="phone" placeholder="e.g. 0912345678"></div>
      <div><label>Password * <small class="muted">(minimum 8 characters)</small></label><input type="password" name="password" minlength="8" required placeholder="Enter a password"></div>
    </div>

    <label>Account type *</label>
    <div class="role-pick">
      <label class="role-option"><input type="radio" name="role" value="client" checked>
        <span><b>Client (I want to book facilities)</b><small class="muted">Choose this if you want to reserve a pitch/court/pool. You can submit booking requests and track their status.</small></span>
      </label>
      <label class="role-option"><input type="radio" name="role" value="member">
        <span><b>Club member (I want a membership)</b><small class="muted">Choose this if you are joining the club as a member. The admin manages your membership and payments.</small></span>
      </label>
    </div>

    <br>
    <button type="submit">Create account</button>
    <a class="btn sec" href="login.php" style="margin-left:6px">I already have an account</a>
  </form>
  <p class="muted" style="margin-bottom:0"><small>We only collect the data needed for membership and bookings.</small></p>
</div>
<?php page_footer();
