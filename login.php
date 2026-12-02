<?php
require_once 'config.php';
require_once 'includes/auth.php';

if (is_logged_in()) {
    redirect('profile.php');
}

$rawNext = $_POST['next'] ?? $_GET['next'] ?? null;
$next = sanitize_next_url(is_scalar($rawNext) ? (string) $rawNext : null);

$errors = [];
$authError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT user_id, full_name, email, password_hash, role, is_active
               FROM users
              WHERE email = ?
              LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (
            !$user
            || (int) $user['is_active'] !== 1
            || !password_verify($password, (string) $user['password_hash'])
        ) {
            $authError = 'Invalid email or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'user_id' => (int) $user['user_id'],
                'role' => (string) $user['role'],
                'full_name' => (string) $user['full_name'],
            ];

            if ($next !== null) {
                redirect($next);
            }

            if ($user['role'] === 'admin' && file_exists(__DIR__ . '/admin/index.php')) {
                redirect('admin/index.php');
            }

            redirect('profile.php');
        }
    }
}

$base = '';
$pageTitle = 'Log in';
$flash = get_flash();
$formAction = 'login.php' . ($next !== null ? '?next=' . rawurlencode($next) : '');

require_once 'includes/header.php';
?>
        <section class="form-card" aria-labelledby="login-heading">
            <h1 id="login-heading">Log In</h1>
            <p class="form-subtitle">Enter your email address and password to access your account.</p>

            <?php if ($flash !== null) { ?>
                <div class="<?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php } ?>

            <?php if ($authError !== '') { ?>
                <div class="alert-error" role="alert">
                    <?php echo e($authError); ?>
                </div>
            <?php } ?>

            <form class="auth-form" action="<?php echo e($formAction); ?>" method="POST" novalidate>
                <?php if ($next !== null) { ?>
                    <input type="hidden" name="next" value="<?php echo e($next); ?>">
                <?php } ?>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo old('email'); ?>"
                        maxlength="150"
                        required
                    >
                    <?php if (isset($errors['email'])) { ?>
                        <span class="error-text" role="alert"><?php echo e($errors['email']); ?></span>
                    <?php } ?>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                    >
                    <?php if (isset($errors['password'])) { ?>
                        <span class="error-text" role="alert"><?php echo e($errors['password']); ?></span>
                    <?php } ?>
                </div>

                <button type="submit" class="btn btn-primary">Log In</button>
            </form>

            <p class="form-footer-link">
                Don't have an account yet? <a href="register.php">Register</a>
            </p>
        </section>
<?php
require_once 'includes/footer.php';
?>
