<?php
require_once 'config.php';
require_once 'includes/auth.php';

$base = '';
$pageTitle = 'About & Contact';

$senderUserId = null;
$defaultName = '';
$defaultEmail = '';

$sessionUser = current_user();
if ($sessionUser !== null && !empty($sessionUser['user_id'])) {
    $userStmt = $pdo->prepare(
        'SELECT user_id, full_name, email
           FROM users
          WHERE user_id = ? AND is_active = 1
          LIMIT 1'
    );
    $userStmt->execute([(int) $sessionUser['user_id']]);
    $activeUser = $userStmt->fetch();

    if ($activeUser) {
        $senderUserId = (int) $activeUser['user_id'];
        $defaultName = (string) $activeUser['full_name'];
        $defaultEmail = (string) $activeUser['email'];
    }
}

$errors = [];
$submitError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $body = trim((string) ($_POST['body'] ?? ''));

    if ($name === '') {
        $errors['name'] = 'Please enter your name.';
    } elseif (mb_strlen($name, 'UTF-8') > 100) {
        $errors['name'] = 'Name must not exceed 100 characters.';
    }

    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (mb_strlen($email, 'UTF-8') > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if ($subject === '') {
        $errors['subject'] = 'Please enter a subject.';
    } elseif (mb_strlen($subject, 'UTF-8') > 120) {
        $errors['subject'] = 'Subject must not exceed 120 characters.';
    }

    $bodyLen = mb_strlen($body, 'UTF-8');
    if ($body === '') {
        $errors['body'] = 'Please write your message.';
    } elseif ($bodyLen < 10) {
        $errors['body'] = 'Message must be at least 10 characters long.';
    } elseif ($bodyLen > 1000) {
        $errors['body'] = 'Message must not exceed 1000 characters.';
    }

    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO contact_messages (user_id, name, email, subject, body)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insertStmt->execute([
                $senderUserId,
                $name,
                $email,
                $subject,
                $body,
            ]);

            set_flash('success', 'Thank you! Your message has been sent. Our shelter team will review it soon.');
            redirect('about.php#contact');
        } catch (PDOException $exception) {
            $submitError = 'Could not send your message right now. Please try again later.';
        }
    }
}

$flash = get_flash();
$nameValue = old('name', $defaultName);
$emailValue = old('email', $defaultEmail);
$subjectValue = old('subject');
$bodyValue = old('body');

require_once 'includes/header.php';
?>
        <div class="form-card">
            <section aria-labelledby="about-heading">
                <h1 id="about-heading">About PetPal</h1>
                <p class="form-subtitle">Connecting shelter animals with safe, permanent homes.</p>
                <p>
                    PetPal is a community animal shelter network where visitors can browse cats, dogs, birds,
                    rabbits, and other pets waiting for adoption. Registered members can submit adoption
                    applications online and follow every step of the review process.
                </p>
                <p>
                    To keep every adoption fair and transparent, each pet can be adopted by only one member.
                    Once our shelter staff approves an application, the pet is marked as adopted and any other
                    pending applications for that pet are closed automatically.
                </p>
                <ul>
                    <li><strong>Shelter Office:</strong> 42 Oak Street, Kadikoy, Istanbul</li>
                    <li><strong>Phone:</strong> +90 555 000 0000</li>
                    <li><strong>Visiting Hours:</strong> Monday &ndash; Saturday, 10:00 &ndash; 18:00</li>
                </ul>
            </section>

            <section id="contact" aria-labelledby="contact-heading">
                <h2 id="contact-heading">Contact Us</h2>
                <p class="form-subtitle">Have a question about a pet, adoption, or volunteering? Send us a message.</p>

                <?php if ($flash !== null) { ?>
                    <div class="<?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                        <?php echo e($flash['message'] ?? ''); ?>
                    </div>
                <?php } ?>

                <?php if ($submitError !== '') { ?>
                    <div class="alert-error" role="alert">
                        <?php echo e($submitError); ?>
                    </div>
                <?php } ?>

                <form class="auth-form" id="contact-form" action="about.php#contact" method="POST" novalidate>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Name</label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                value="<?php echo $nameValue; ?>"
                                maxlength="100"
                                required
                            >
                            <?php if (isset($errors['name'])) { ?>
                                <span class="error-text" role="alert"><?php echo e($errors['name']); ?></span>
                            <?php } ?>
                        </div>

                        <div class="form-group">
                            <label for="email">Email</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?php echo $emailValue; ?>"
                                maxlength="150"
                                required
                            >
                            <?php if (isset($errors['email'])) { ?>
                                <span class="error-text" role="alert"><?php echo e($errors['email']); ?></span>
                            <?php } ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="subject">Subject</label>
                        <input
                            type="text"
                            id="subject"
                            name="subject"
                            value="<?php echo $subjectValue; ?>"
                            maxlength="120"
                            required
                        >
                        <?php if (isset($errors['subject'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['subject']); ?></span>
                        <?php } ?>
                    </div>

                    <div class="form-group">
                        <label for="body">Message</label>
                        <textarea
                            id="body"
                            name="body"
                            rows="5"
                            minlength="10"
                            maxlength="1000"
                            required
                        ><?php echo $bodyValue; ?></textarea>
                        <small id="body-counter" class="form-subtitle">Maximum 1000 characters.</small>
                        <?php if (isset($errors['body'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['body']); ?></span>
                        <?php } ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Send Message</button>
                </form>
            </section>
        </div>
<?php
require_once 'includes/footer.php';
?>
