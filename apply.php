<?php
require_once 'config.php';
require_once 'includes/auth.php';

require_login();

$sessionUser = current_user();
$userId = (int) ($sessionUser['user_id'] ?? 0);

$userStmt = $pdo->prepare(
    'SELECT user_id, is_active
       FROM users
      WHERE user_id = ?
      LIMIT 1'
);
$userStmt->execute([$userId]);
$account = $userStmt->fetch();

if (!$account || (int) $account['is_active'] !== 1) {
    redirect('logout.php');
}

$fallbackUrl = file_exists(__DIR__ . '/pets.php') ? 'pets.php' : 'index.php';

$petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($petId === null || $petId === false) {
    $petId = filter_input(INPUT_GET, 'pet_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}

if ($petId === null || $petId === false) {
    set_flash('error', 'Please select a valid pet to apply.');
    redirect($fallbackUrl);
}

$petStmt = $pdo->prepare(
    'SELECT p.pet_id, p.name, p.breed, p.gender, p.age_months, p.size, p.city, p.image, p.status,
            c.name AS category_name
       FROM pets p
       JOIN pet_categories c ON c.category_id = p.category_id
      WHERE p.pet_id = ?
      LIMIT 1'
);
$petStmt->execute([$petId]);
$pet = $petStmt->fetch();

if (!$pet) {
    set_flash('error', 'Please select a valid pet to apply.');
    redirect($fallbackUrl);
}

$isAvailable = ($pet['status'] === 'available');

$activeAppStmt = $pdo->prepare(
    "SELECT application_id, status
       FROM adoption_applications
      WHERE user_id = ? AND pet_id = ? AND status IN ('pending', 'approved')
      LIMIT 1"
);
$activeAppStmt->execute([$userId, $petId]);
$existingApplication = $activeAppStmt->fetch() ?: null;

$homeTypeLabels = [
    'apartment' => 'Apartment',
    'house' => 'House',
    'house_garden' => 'House with Garden',
    'farm' => 'Farm',
];

$canApply = $isAvailable && $existingApplication === null;
$errors = [];
$submitError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canApply) {
    $homeType = trim((string) ($_POST['home_type'] ?? ''));
    $hasOtherPetsRaw = isset($_POST['has_other_pets']) && is_scalar($_POST['has_other_pets'])
        ? trim((string) $_POST['has_other_pets'])
        : '';
    $experience = trim((string) ($_POST['experience'] ?? ''));
    $motivation = trim((string) ($_POST['motivation'] ?? ''));

    if (!array_key_exists($homeType, $homeTypeLabels)) {
        $errors['home_type'] = 'Please select a valid home type.';
    }

    if ($hasOtherPetsRaw !== '0' && $hasOtherPetsRaw !== '1') {
        $errors['has_other_pets'] = 'Please indicate whether you currently have other pets.';
    }

    if ($experience !== '' && mb_strlen($experience, 'UTF-8') > 500) {
        $errors['experience'] = 'Pet care experience must not exceed 500 characters.';
    }

    $motivationLen = mb_strlen($motivation, 'UTF-8');
    if ($motivation === '') {
        $errors['motivation'] = 'Please tell us why you would like to adopt this pet.';
    } elseif ($motivationLen < 20) {
        $errors['motivation'] = 'Please write at least 20 characters explaining your motivation.';
    } elseif ($motivationLen > 2000) {
        $errors['motivation'] = 'Motivation must not exceed 2000 characters.';
    }

    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO adoption_applications (user_id, pet_id, home_type, has_other_pets, experience, motivation, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insertStmt->execute([
                $userId,
                (int) $pet['pet_id'],
                $homeType,
                (int) $hasOtherPetsRaw,
                $experience !== '' ? $experience : null,
                $motivation,
                'pending',
            ]);

            set_flash('success', 'Your adoption application has been submitted successfully!');
            redirect('profile.php');
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $submitError = 'You have already submitted an application for this pet. Please check your profile for details.';
            } else {
                $submitError = 'Could not submit your application right now. Please try again later.';
            }
        }
    }
}

$years = intdiv((int) $pet['age_months'], 12);
$months = (int) $pet['age_months'] % 12;
$ageParts = [];
if ($years > 0) {
    $ageParts[] = $years . ($years === 1 ? ' year' : ' years');
}
if ($months > 0 || $years === 0) {
    $ageParts[] = $months . ($months === 1 ? ' month' : ' months');
}
$ageText = implode(' ', $ageParts);

$petImage = !empty($pet['image']) ? 'uploads/pets/' . $pet['image'] : 'images/no-photo.png';
$petSpecies = (string) $pet['category_name'];
if ($pet['breed'] !== null && $pet['breed'] !== '') {
    $petSpecies .= ' · ' . $pet['breed'];
}

$selectedHomeType = old('home_type');
$selectedOtherPets = old('has_other_pets');

$base = '';
$pageTitle = 'Apply to Adopt ' . $pet['name'];
$flash = get_flash();

require_once 'includes/header.php';
?>
        <section class="form-card apply-card" aria-labelledby="apply-heading">
            <h1 id="apply-heading">Adoption Application</h1>
            <p class="form-subtitle">Tell us about your home and why you would be a great match for <?php echo e($pet['name']); ?>.</p>

            <?php if ($flash !== null) { ?>
                <div class="<?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php } ?>

            <article class="pet-summary-card" aria-label="Selected pet summary">
                <a href="pet.php?id=<?php echo (int) $pet['pet_id']; ?>" class="application-pet-thumb">
                    <img
                        src="<?php echo e($petImage); ?>"
                        alt="Photo of <?php echo e($pet['name']); ?>"
                    >
                </a>
                <div class="pet-summary-body">
                    <div class="pet-summary-top">
                        <h2 class="pet-summary-name">
                            <a href="pet.php?id=<?php echo (int) $pet['pet_id']; ?>">
                                <?php echo e($pet['name']); ?>
                            </a>
                        </h2>
                        <span class="badge badge-<?php echo e($pet['status']); ?>">
                            <?php echo e(ucfirst((string) $pet['status'])); ?>
                        </span>
                    </div>
                    <p class="application-pet-meta"><?php echo e($petSpecies); ?></p>
                    <p class="pet-summary-details">
                        <span><strong>Age:</strong> <?php echo e($ageText); ?></span>
                        <span><strong>City:</strong> <?php echo e($pet['city']); ?></span>
                    </p>
                </div>
            </article>

            <?php if (!$isAvailable) { ?>
                <div class="alert-warning" role="alert">
                    This pet is no longer available for adoption.
                </div>
                <div class="apply-actions">
                    <a href="<?php echo e($fallbackUrl); ?>" class="btn btn-primary">Browse Available Pets</a>
                    <a href="pet.php?id=<?php echo (int) $pet['pet_id']; ?>" class="btn btn-secondary">Back to Pet Details</a>
                </div>
            <?php } elseif ($existingApplication !== null) { ?>
                <div class="alert-warning" role="alert">
                    You already have an active (<?php echo e((string) $existingApplication['status']); ?>) adoption application for <?php echo e($pet['name']); ?>.
                </div>
                <div class="apply-actions">
                    <a href="profile.php" class="btn btn-primary">View My Applications</a>
                    <a href="pet.php?id=<?php echo (int) $pet['pet_id']; ?>" class="btn btn-secondary">Back to Pet Details</a>
                </div>
            <?php } else { ?>
                <?php if ($submitError !== '') { ?>
                    <div class="alert-error" role="alert">
                        <?php echo e($submitError); ?>
                    </div>
                <?php } ?>

                <form class="auth-form" action="apply.php?pet_id=<?php echo (int) $pet['pet_id']; ?>" method="POST" novalidate>
                    <input type="hidden" name="pet_id" value="<?php echo (int) $pet['pet_id']; ?>">

                    <div class="form-group">
                        <label for="home_type">Home Type</label>
                        <select id="home_type" name="home_type" required>
                            <option value="">Select your home type</option>
                            <?php foreach ($homeTypeLabels as $value => $label) { ?>
                                <option
                                    value="<?php echo e($value); ?>"
                                    <?php echo $selectedHomeType === $value ? 'selected' : ''; ?>
                                >
                                    <?php echo e($label); ?>
                                </option>
                            <?php } ?>
                        </select>
                        <?php if (isset($errors['home_type'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['home_type']); ?></span>
                        <?php } ?>
                    </div>

                    <fieldset class="form-group radio-fieldset">
                        <legend>Do you currently have other pets?</legend>
                        <div class="radio-group">
                            <label class="radio-option" for="has_other_pets_yes">
                                <input
                                    type="radio"
                                    id="has_other_pets_yes"
                                    name="has_other_pets"
                                    value="1"
                                    <?php echo $selectedOtherPets === '1' ? 'checked' : ''; ?>
                                    required
                                >
                                <span>Yes</span>
                            </label>
                            <label class="radio-option" for="has_other_pets_no">
                                <input
                                    type="radio"
                                    id="has_other_pets_no"
                                    name="has_other_pets"
                                    value="0"
                                    <?php echo $selectedOtherPets === '0' ? 'checked' : ''; ?>
                                    required
                                >
                                <span>No</span>
                            </label>
                        </div>
                        <?php if (isset($errors['has_other_pets'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['has_other_pets']); ?></span>
                        <?php } ?>
                    </fieldset>

                    <div class="form-group">
                        <label for="experience">Pet Care Experience (Optional)</label>
                        <textarea
                            id="experience"
                            name="experience"
                            maxlength="500"
                            placeholder="Share any previous experience caring for pets (up to 500 characters)."
                        ><?php echo old('experience'); ?></textarea>
                        <?php if (isset($errors['experience'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['experience']); ?></span>
                        <?php } ?>
                    </div>

                    <div class="form-group">
                        <label for="motivation">Why would you like to adopt <?php echo e($pet['name']); ?>?</label>
                        <textarea
                            id="motivation"
                            name="motivation"
                            minlength="20"
                            maxlength="2000"
                            placeholder="Tell us about your daily routine, living environment, and why you want to welcome this pet into your home."
                            required
                        ><?php echo old('motivation'); ?></textarea>
                        <?php if (isset($errors['motivation'])) { ?>
                            <span class="error-text" role="alert"><?php echo e($errors['motivation']); ?></span>
                        <?php } ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Submit Application</button>
                </form>

                <p class="form-footer-link">
                    Changed your mind? <a href="pet.php?id=<?php echo (int) $pet['pet_id']; ?>">Back to <?php echo e($pet['name']); ?>'s details</a>
                </p>
            <?php } ?>
        </section>
<?php
require_once 'includes/footer.php';
?>
