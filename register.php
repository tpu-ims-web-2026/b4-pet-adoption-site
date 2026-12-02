<?php
require_once 'config.php';
require_once 'includes/auth.php';

if (is_logged_in()) {
    redirect('profile.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    $fullNameLen = mb_strlen($fullName, 'UTF-8');
    if ($fullName === '') {
        $errors['full_name'] = 'Full name is required.';
    } elseif ($fullNameLen < 2 || $fullNameLen > 100) {
        $errors['full_name'] = 'Full name must be between 2 and 100 characters.';
    }

    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 150) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($phone !== '' && mb_strlen($phone, 'UTF-8') > 20) {
        $errors['phone'] = 'Phone number must not exceed 20 characters.';
    }

    if ($city !== '' && mb_strlen($city, 'UTF-8') > 60) {
        $errors['city'] = 'City must not exceed 60 characters.';
    }

    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (mb_strlen($password, 'UTF-8') < 8) {
        $errors['password'] = 'Password must be at least 8 characters long.';
    }

    if ($passwordConfirm === '') {
        $errors['password_confirm'] = 'Please confirm your password.';
    } elseif ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }

    if (!isset($errors['email'])) {
        $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$email]);
        if ($checkStmt->fetch()) {
            $errors['email'] = 'An account with this email address already exists.';
        }
    }

    if (empty($errors)) {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insertStmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, phone, city, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insertStmt->execute([
            $fullName,
            $email,
            $passwordHash,
            $phone !== '' ? $phone : null,
            $city !== '' ? $city : null,
            'user',
            1,
        ]);

        set_flash('success', 'Registration successful. Please log in.');
        redirect('login.php');
    }
}

$base = '';
$pageTitle = 'Register';
$flash = get_flash();

require_once 'includes/header.php';
?>
        <section class="form-card" aria-labelledby="register-heading">
            <h1 id="register-heading">Create Account</h1>
            <p class="form-subtitle">Join the PetPal community and track your adoption applications.</p>

            <?php if ($flash !== null) { ?>
                <div class="<?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php } ?>

            <form class="auth-form" action="register.php" method="POST" novalidate>
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        value="<?php echo old('full_name'); ?>"
                        minlength="2"
                        maxlength="100"
                        required
                    >
                    <?php if (isset($errors['full_name'])) { ?>
                        <span class="error-text" role="alert"><?php echo e($errors['full_name']); ?></span>
                    <?php } ?>
                </div>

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

                <div class="form-row">
                    <div class="form-group">
                        <label for="phone">Phone (Optional)</label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            value="<?php echo old('phone'); ?>"
                            maxlength="20"
                        >
                        <?php if (isset($errors['phone'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['phone']); ?></span>
                        <?php } ?>
                    </div>

                    <div class="form-group">
                        <label for="city">City (Optional)</label>
                        <input
                            type="text"
                            id="city"
                            name="city"
                            value="<?php echo old('city'); ?>"
                            maxlength="60"
                        >
                        <?php if (isset($errors['city'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['city']); ?></span>
                        <?php } ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        required
                    >
                    <?php if (isset($errors['password'])) { ?>
                        <span class="error-text" role="alert"><?php echo e($errors['password']); ?></span>
                    <?php } ?>
                </div>

                <div class="form-group">
                    <label for="password_confirm">Confirm Password</label>
                    <input
                        type="password"
                        id="password_confirm"
                        name="password_confirm"
                        minlength="8"
                        required
                    >
                    <?php if (isset($errors['password_confirm'])) { ?>
                        <span class="error-text" role="alert"><?php echo e($errors['password_confirm']); ?></span>
                    <?php } ?>
                </div>

                <button type="submit" class="btn btn-primary">Register</button>
            </form>

            <p class="form-footer-link">
                Already have an account? <a href="login.php">Log In</a>
            </p>
        </section>
<?php
require_once 'includes/footer.php';
?>
