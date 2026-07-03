<?php
require_once '../config.php';
require_once '../functions.php';

start_secure_session();
if (!empty($_SESSION['user_id']) && $_SESSION['user_role'] === 'admin') {
    redirect('admin/dashboard.php');
}

$error = ''; 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token.';
    } else {
        $email = validate_email($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            $error = 'Email and password are required.';
        } else {
            $conn = db_connect();
            $stmt = $conn->prepare('SELECT id, password_hash, name, role FROM users WHERE email = ? AND is_active = 1');
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            if (!$user || !verify_password($password, $user['password_hash'])) {
                $error = 'Invalid email or password.';
            } elseif ($user['role'] !== 'admin') {
                $error = 'Admin access required.';
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['name'];
                redirect('admin/dashboard.php');
            }
        }
    }
}

$page_title = 'Admin Login';
include '../includes/header.php';
?>
<div class="container" style="max-width: 420px; margin: 4rem auto;">
    <div class="card">
        <h1>Admin Login</h1>
        <p>Sign in to manage MintBook.</p>
        <?php if ($error): ?>
            <div class="alert alert-danger" style="background:#ffe3e3;color:#922; padding:1rem;border-radius:12px;margin-bottom:1rem;">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required>
            </div>
            <button type="submit" class="btn">Sign In</button>
        </form>
    </div>
</div>
<?php include '../includes/footer.php'; ?>