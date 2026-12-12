<?php
require_once '../config.php';
require_once '../includes/auth.php';

$base = '../';
require_admin($base);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$applicationId = filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($applicationId === null || $applicationId === false) {
    $applicationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}

if ($applicationId === null || $applicationId === false) {
    set_flash('error', 'Please select a valid adoption application.');
    redirect('applications.php');
}

$adminUser = current_user();
$adminId = (int) ($adminUser['user_id'] ?? 0);

// Handle Approve (Signature Transaction) or Reject via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
    $postToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
        set_flash('error', 'Your session has expired. Please try again.');
        redirect('application.php?id=' . $applicationId);
    }

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
    $adminNote = trim((string) ($_POST['admin_note'] ?? ''));

    if (mb_strlen($adminNote, 'UTF-8') > 255) {
        set_flash('error', 'Admin note must not exceed 255 characters.');
        redirect('application.php?id=' . $applicationId);
    }

    if ($action === 'approve') {
        try {
            $pdo->beginTransaction();

            // 1. Lock the application row and ensure it is still pending
            $lockStmt = $pdo->prepare(
                'SELECT application_id, pet_id, status
                   FROM adoption_applications
                  WHERE application_id = ?
                    FOR UPDATE'
            );
            $lockStmt->execute([$applicationId]);
            $lockedApp = $lockStmt->fetch();

            if (!$lockedApp) {
                $pdo->rollBack();
                set_flash('error', 'Application not found.');
                redirect('applications.php');
            }

            if ($lockedApp['status'] !== 'pending') {
                $pdo->rollBack();
                set_flash('error', 'This application has already been processed.');
                redirect('application.php?id=' . $applicationId);
            }

            // 2. Atomically claim the pet: only ONE request can change available -> adopted
            $petUpdateStmt = $pdo->prepare(
                "UPDATE pets
                    SET status = 'adopted'
                  WHERE pet_id = ? AND status = 'available'"
            );
            $petUpdateStmt->execute([(int) $lockedApp['pet_id']]);

            if ($petUpdateStmt->rowCount() !== 1) {
                $pdo->rollBack();
                set_flash('error', 'This pet is no longer available for adoption.');
                redirect('application.php?id=' . $applicationId);
            }

            // 3. Approve this application
            $approveStmt = $pdo->prepare(
                "UPDATE adoption_applications
                    SET status = 'approved',
                        admin_note = ?,
                        reviewed_by = ?,
                        reviewed_at = NOW()
                  WHERE application_id = ?"
            );
            $approveStmt->execute([
                $adminNote !== '' ? $adminNote : null,
                $adminId,
                $applicationId,
            ]);

            // 4. Automatically reject every other pending application for the same pet
            $rejectOthersStmt = $pdo->prepare(
                "UPDATE adoption_applications
                    SET status = 'rejected',
                        admin_note = ?,
                        reviewed_by = ?,
                        reviewed_at = NOW()
                  WHERE pet_id = ? AND status = 'pending' AND application_id <> ?"
            );
            $rejectOthersStmt->execute([
                'Adopted by another applicant',
                $adminId,
                (int) $lockedApp['pet_id'],
                $applicationId,
            ]);
            $autoRejectedCount = $rejectOthersStmt->rowCount();

            $pdo->commit();

            $message = 'Application approved and pet marked as adopted.';
            if ($autoRejectedCount === 1) {
                $message .= ' 1 other pending application was automatically rejected.';
            } elseif ($autoRejectedCount > 1) {
                $message .= ' ' . $autoRejectedCount . ' other pending applications were automatically rejected.';
            }

            set_flash('success', $message);
            redirect('application.php?id=' . $applicationId);
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Could not approve this application right now. Please try again.');
            redirect('application.php?id=' . $applicationId);
        }
    } elseif ($action === 'reject') {
        $rejectStmt = $pdo->prepare(
            "UPDATE adoption_applications
                SET status = 'rejected',
                    admin_note = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()
              WHERE application_id = ? AND status = 'pending'"
        );
        $rejectStmt->execute([
            $adminNote !== '' ? $adminNote : null,
            $adminId,
            $applicationId,
        ]);

        if ($rejectStmt->rowCount() === 1) {
            set_flash('success', 'Application rejected. The pet remains available.');
        } else {
            set_flash('error', 'This application has already been processed.');
        }

        redirect('application.php?id=' . $applicationId);
    } else {
        set_flash('error', 'Invalid review action.');
        redirect('application.php?id=' . $applicationId);
    }
}

// Fetch full application details
$detailStmt = $pdo->prepare(
    'SELECT a.application_id, a.home_type, a.has_other_pets, a.experience, a.motivation,
            a.status, a.admin_note, a.reviewed_at, a.created_at,
            u.user_id, u.full_name AS applicant_name, u.email AS applicant_email,
            u.phone AS applicant_phone, u.city AS applicant_city,
            p.pet_id, p.name AS pet_name, p.breed AS pet_breed, p.city AS pet_city,
            p.status AS pet_status, p.image AS pet_image,
            c.name AS category_name,
            r.full_name AS reviewer_name
       FROM adoption_applications a
       JOIN users u ON u.user_id = a.user_id
       JOIN pets p ON p.pet_id = a.pet_id
       JOIN pet_categories c ON c.category_id = p.category_id
       LEFT JOIN users r ON r.user_id = a.reviewed_by
      WHERE a.application_id = ?
      LIMIT 1'
);
$detailStmt->execute([$applicationId]);
$application = $detailStmt->fetch();

if (!$application) {
    set_flash('error', 'Adoption application not found.');
    redirect('applications.php');
}

// Count competing pending applications for the same pet
$otherPendingStmt = $pdo->prepare(
    "SELECT COUNT(*)
       FROM adoption_applications
      WHERE pet_id = ? AND status = 'pending' AND application_id <> ?"
);
$otherPendingStmt->execute([(int) $application['pet_id'], $applicationId]);
$otherPendingCount = (int) $otherPendingStmt->fetchColumn();

$homeTypeLabels = [
    'apartment' => 'Apartment',
    'house' => 'House',
    'house_garden' => 'House with Garden',
    'farm' => 'Farm',
];

$petImage = !empty($application['pet_image'])
    ? '../uploads/pets/' . $application['pet_image']
    : '../images/no-photo.png';

$pageTitle = 'Review Application #' . $applicationId;
$flash = get_flash();

require_once '../includes/header.php';
?>
        <section class="admin-header" aria-labelledby="review-heading">
            <div>
                <h1 id="review-heading">Application #<?= (int) $application['application_id'] ?></h1>
                <p class="admin-subtitle">
                    Submitted on <?= e($application['created_at']) ?> &middot;
                    <span class="badge-<?= e($application['status']) ?>"><?= e(ucfirst((string) $application['status'])) ?></span>
                </p>
            </div>
            <div class="admin-quick-links">
                <a href="applications.php" class="btn-sm btn-outline">&larr; Back to Applications</a>
            </div>
        </section>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="alert">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <div class="detail-grid">
            <section class="detail-card" aria-labelledby="applicant-info-heading">
                <h2 id="applicant-info-heading">Applicant Information</h2>
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Full Name</dt>
                        <dd><?= e($application['applicant_name']) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Email</dt>
                        <dd><?= e($application['applicant_email']) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Phone</dt>
                        <dd><?= $application['applicant_phone'] !== null && $application['applicant_phone'] !== '' ? e($application['applicant_phone']) : 'Not provided' ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>City</dt>
                        <dd><?= $application['applicant_city'] !== null && $application['applicant_city'] !== '' ? e($application['applicant_city']) : 'Not provided' ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Home Type</dt>
                        <dd><?= e($homeTypeLabels[$application['home_type']] ?? ucfirst((string) $application['home_type'])) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Has Other Pets</dt>
                        <dd><?= (int) $application['has_other_pets'] === 1 ? 'Yes' : 'No' ?></dd>
                    </div>
                </dl>
            </section>

            <section class="detail-card" aria-labelledby="pet-info-heading">
                <h2 id="pet-info-heading">Pet Information</h2>
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Photo</dt>
                        <dd>
                            <img src="<?= e($petImage) ?>" alt="Photo of <?= e($application['pet_name']) ?>" class="table-thumb" width="64" height="48">
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Name</dt>
                        <dd>
                            <a href="../pet.php?id=<?= (int) $application['pet_id'] ?>" class="cell-primary">
                                <?= e($application['pet_name']) ?>
                            </a>
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Category</dt>
                        <dd><?= e($application['category_name']) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Breed</dt>
                        <dd><?= $application['pet_breed'] !== null && $application['pet_breed'] !== '' ? e($application['pet_breed']) : 'Not specified' ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>City</dt>
                        <dd><?= e($application['pet_city']) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Current Status</dt>
                        <dd>
                            <span class="admin-badge badge-<?= e($application['pet_status']) ?>">
                                <?= e(ucfirst((string) $application['pet_status'])) ?>
                            </span>
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <section class="admin-section" aria-labelledby="answers-heading">
            <div class="admin-section-header">
                <h2 id="answers-heading">Application Details</h2>
            </div>

            <h3>Pet Care Experience</h3>
            <p><?= $application['experience'] !== null && $application['experience'] !== '' ? nl2br(e($application['experience'])) : 'No experience notes provided.' ?></p>

            <h3>Motivation</h3>
            <p><?= nl2br(e($application['motivation'])) ?></p>
        </section>

        <section class="admin-section" aria-labelledby="decision-heading">
            <div class="admin-section-header">
                <h2 id="decision-heading">Review Decision</h2>
            </div>

            <?php if ($application['status'] === 'pending'): ?>
                <?php if ($application['pet_status'] !== 'available'): ?>
                    <div class="alert-error" role="alert">
                        This pet is currently marked as <strong><?= e($application['pet_status']) ?></strong> and cannot be approved for adoption.
                    </div>
                <?php elseif ($otherPendingCount > 0): ?>
                    <p class="admin-subtitle">
                        Note: Approving this application will mark <strong><?= e($application['pet_name']) ?></strong> as adopted and automatically reject
                        <strong><?= $otherPendingCount ?></strong> other pending application<?= $otherPendingCount === 1 ? '' : 's' ?> for this pet.
                    </p>
                <?php endif; ?>

                <form class="auth-form" action="application.php?id=<?= (int) $application['application_id'] ?>" method="POST">
                    <input type="hidden" name="application_id" value="<?= (int) $application['application_id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                    <div class="form-group">
                        <label for="admin_note">Admin Note (Optional, shown to applicant)</label>
                        <textarea
                            id="admin_note"
                            name="admin_note"
                            rows="3"
                            maxlength="255"
                            placeholder="Add an optional note explaining your decision (max 255 characters)."
                        ></textarea>
                    </div>

                    <div class="decision-actions">
                        <?php if ($application['pet_status'] === 'available'): ?>
                            <button
                                type="submit"
                                name="action"
                                value="approve"
                                class="btn-sm btn-success"
                                data-confirm="Approve this application for <?= e($application['pet_name']) ?>? The pet will be marked as adopted and all other pending applications for this pet will be automatically rejected."
                            >
                                Approve Adoption
                            </button>
                        <?php endif; ?>
                        <button
                            type="submit"
                            name="action"
                            value="reject"
                            class="btn-sm btn-danger"
                            data-confirm="Reject this application? The pet will remain available for other applicants."
                        >
                            Reject Application
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Final Decision</dt>
                        <dd><span class="badge-<?= e($application['status']) ?>"><?= e(ucfirst((string) $application['status'])) ?></span></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Reviewed By</dt>
                        <dd><?= $application['reviewer_name'] !== null && $application['reviewer_name'] !== '' ? e($application['reviewer_name']) : 'System' ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Reviewed At</dt>
                        <dd><?= $application['reviewed_at'] !== null ? e($application['reviewed_at']) : '&mdash;' ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Admin Note</dt>
                        <dd><?= $application['admin_note'] !== null && $application['admin_note'] !== '' ? e($application['admin_note']) : 'No note provided' ?></dd>
                    </div>
                </dl>
            <?php endif; ?>
        </section>
<?php
require_once '../includes/footer.php';
?>
