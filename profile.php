<?php
require_once 'config.php';
require_once 'includes/auth.php';

require_login();

$sessionUser = current_user();
$userId = (int) ($sessionUser['user_id'] ?? 0);

$userStmt = $pdo->prepare(
    'SELECT user_id, full_name, email, phone, city, role, is_active, created_at
       FROM users
      WHERE user_id = ?
      LIMIT 1'
);
$userStmt->execute([$userId]);
$profile = $userStmt->fetch();

if (!$profile || (int) $profile['is_active'] !== 1) {
    redirect('logout.php');
}

$appStmt = $pdo->prepare(
    'SELECT a.application_id, a.pet_id, a.home_type, a.status, a.admin_note, a.created_at,
            p.name AS pet_name, p.breed AS pet_breed, p.image AS pet_image,
            c.name AS category_name
       FROM adoption_applications a
       JOIN pets p ON p.pet_id = a.pet_id
       JOIN pet_categories c ON c.category_id = p.category_id
      WHERE a.user_id = ?
      ORDER BY a.created_at DESC'
);
$appStmt->execute([$userId]);
$applications = $appStmt->fetchAll();

$homeTypeLabels = [
    'apartment' => 'Apartment',
    'house' => 'House',
    'house_garden' => 'House with Garden',
    'farm' => 'Farm',
];

$statusMeta = [
    'pending' => ['label' => 'Pending', 'class' => 'badge-pending'],
    'approved' => ['label' => 'Approved', 'class' => 'badge-approved'],
    'rejected' => ['label' => 'Rejected', 'class' => 'badge-rejected'],
];

$memberSince = date('F j, Y', strtotime((string) $profile['created_at']));

$base = '';
$pageTitle = 'Profile';
$flash = get_flash();

require_once 'includes/header.php';
?>
        <h1 class="page-title">My Profile</h1>
        <p class="page-intro">View your account details and track the status of your adoption applications.</p>

        <?php if ($flash !== null) { ?>
            <div class="<?php echo $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>" role="alert">
                <?php echo e($flash['message'] ?? ''); ?>
            </div>
        <?php } ?>

        <div class="profile-layout">
            <section class="profile-card" aria-labelledby="account-info-heading">
                <div class="profile-card-header">
                    <div>
                        <h2 id="account-info-heading"><?php echo e($profile['full_name']); ?></h2>
                        <p class="profile-member-since">Member since <?php echo e($memberSince); ?></p>
                    </div>
                    <?php if ($profile['role'] === 'admin') { ?>
                        <span class="badge badge-adopted">Admin</span>
                    <?php } ?>
                </div>

                <dl class="profile-details">
                    <div class="profile-detail-item">
                        <dt>Full Name</dt>
                        <dd><?php echo e($profile['full_name']); ?></dd>
                    </div>
                    <div class="profile-detail-item">
                        <dt>Email Address</dt>
                        <dd><?php echo e($profile['email']); ?></dd>
                    </div>
                    <div class="profile-detail-item">
                        <dt>Phone</dt>
                        <dd><?php echo $profile['phone'] !== null && $profile['phone'] !== '' ? e($profile['phone']) : 'Not provided'; ?></dd>
                    </div>
                    <div class="profile-detail-item">
                        <dt>City</dt>
                        <dd><?php echo $profile['city'] !== null && $profile['city'] !== '' ? e($profile['city']) : 'Not provided'; ?></dd>
                    </div>
                    <div class="profile-detail-item">
                        <dt>Member Since</dt>
                        <dd><?php echo e($memberSince); ?></dd>
                    </div>
                </dl>
            </section>

            <section class="applications-section" aria-labelledby="applications-heading">
                <div class="section-header">
                    <h2 id="applications-heading">
                        My Adoption Applications (<?php echo count($applications); ?>)
                    </h2>
                    <a href="pets.php">Browse available pets &rarr;</a>
                </div>

                <?php if (empty($applications)) { ?>
                    <div class="empty-state">
                        <p>You have not submitted any adoption applications yet.</p>
                        <p>
                            <a href="pets.php" class="btn btn-primary">Explore Available Pets</a>
                        </p>
                    </div>
                <?php } else { ?>
                    <div class="application-list">
                        <?php foreach ($applications as $app) { ?>
                            <?php
                            $petImage = !empty($app['pet_image'])
                                ? 'uploads/pets/' . $app['pet_image']
                                : 'images/no-photo.png';
                            $petSpecies = (string) $app['category_name'];
                            if ($app['pet_breed'] !== null && $app['pet_breed'] !== '') {
                                $petSpecies .= ' · ' . $app['pet_breed'];
                            }
                            $homeLabel = $homeTypeLabels[$app['home_type']] ?? ucfirst((string) $app['home_type']);
                            $statusKey = (string) $app['status'];
                            $badgeLabel = $statusMeta[$statusKey]['label'] ?? ucfirst($statusKey);
                            $badgeClass = $statusMeta[$statusKey]['class'] ?? 'badge-pending';
                            $submittedDate = date('M j, Y', strtotime((string) $app['created_at']));
                            ?>
                            <article class="application-card">
                                <a href="pet.php?id=<?php echo (int) $app['pet_id']; ?>" class="application-pet-thumb">
                                    <img
                                        src="<?php echo e($petImage); ?>"
                                        alt="Photo of <?php echo e($app['pet_name']); ?>"
                                        loading="lazy"
                                    >
                                </a>

                                <div class="application-body">
                                    <div class="application-top">
                                        <div>
                                            <h3 class="application-pet-name">
                                                <a href="pet.php?id=<?php echo (int) $app['pet_id']; ?>">
                                                    <?php echo e($app['pet_name']); ?>
                                                </a>
                                            </h3>
                                            <p class="application-pet-meta"><?php echo e($petSpecies); ?></p>
                                        </div>
                                        <span class="badge <?php echo e($badgeClass); ?>">
                                            <?php echo e($badgeLabel); ?>
                                        </span>
                                    </div>

                                    <p class="application-meta">
                                        <span><strong>Home Type:</strong> <?php echo e($homeLabel); ?></span>
                                        <span><strong>Applied on:</strong> <?php echo e($submittedDate); ?></span>
                                    </p>

                                    <?php if ($app['admin_note'] !== null && trim((string) $app['admin_note']) !== '') { ?>
                                        <p class="application-admin-note">
                                            <strong>Shelter Note:</strong> <?php echo e($app['admin_note']); ?>
                                        </p>
                                    <?php } ?>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                <?php } ?>
            </section>
        </div>
<?php
require_once 'includes/footer.php';
?>
