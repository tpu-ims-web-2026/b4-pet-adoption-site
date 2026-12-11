<?php
require_once '../config.php';
require_once '../includes/auth.php';

$base = '../';
require_admin($base);

$pageTitle = 'Admin Dashboard';
$flash = get_flash();

// 1. Pet counts grouped by status
$petStatsStmt = $pdo->prepare(
    'SELECT status, COUNT(*) AS total
       FROM pets
      WHERE status IN (?, ?, ?)
      GROUP BY status'
);
$petStatsStmt->execute(['available', 'adopted', 'hidden']);
$petCounts = $petStatsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

$availablePets = (int) ($petCounts['available'] ?? 0);
$adoptedPets = (int) ($petCounts['adopted'] ?? 0);
$hiddenPets = (int) ($petCounts['hidden'] ?? 0);
$totalPets = $availablePets + $adoptedPets + $hiddenPets;

// 2. Application counts grouped by status
$appStatsStmt = $pdo->prepare(
    'SELECT status, COUNT(*) AS total
       FROM adoption_applications
      WHERE status IN (?, ?, ?)
      GROUP BY status'
);
$appStatsStmt->execute(['pending', 'approved', 'rejected']);
$appCounts = $appStatsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

$pendingApps = (int) ($appCounts['pending'] ?? 0);
$approvedApps = (int) ($appCounts['approved'] ?? 0);
$rejectedApps = (int) ($appCounts['rejected'] ?? 0);

// 3. User counts
$userStatsStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total_users,
            SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) AS active_users
       FROM users'
);
$userStatsStmt->execute([1]);
$userStats = $userStatsStmt->fetch() ?: ['total_users' => 0, 'active_users' => 0];
$totalUsers = (int) ($userStats['total_users'] ?? 0);
$activeUsers = (int) ($userStats['active_users'] ?? 0);

// 4. Contact message counts
$msgStatsStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total_messages,
            SUM(CASE WHEN is_read = ? THEN 1 ELSE 0 END) AS unread_messages
       FROM contact_messages'
);
$msgStatsStmt->execute([0]);
$msgStats = $msgStatsStmt->fetch() ?: ['total_messages' => 0, 'unread_messages' => 0];
$totalMessages = (int) ($msgStats['total_messages'] ?? 0);
$unreadMessages = (int) ($msgStats['unread_messages'] ?? 0);

// 5. Latest 5 adoption applications
$latestAppsStmt = $pdo->prepare(
    'SELECT a.application_id, a.status, a.created_at,
            u.full_name AS applicant_name, u.email AS applicant_email,
            p.pet_id, p.name AS pet_name, p.status AS pet_status
       FROM adoption_applications a
       JOIN users u ON u.user_id = a.user_id
       JOIN pets p ON p.pet_id = a.pet_id
      ORDER BY a.created_at DESC, a.application_id DESC
      LIMIT ?'
);
$latestAppsStmt->bindValue(1, 5, PDO::PARAM_INT);
$latestAppsStmt->execute();
$latestApplications = $latestAppsStmt->fetchAll();

require_once '../includes/header.php';
?>
        <section class="admin-header" aria-labelledby="dashboard-heading">
            <div>
                <h1 id="dashboard-heading">Admin Dashboard</h1>
                <p class="admin-subtitle">Overview of shelter pets, adoption applications, members, and incoming messages.</p>
            </div>
            <div class="admin-quick-links">
                <a href="applications.php?status=pending" class="btn-sm btn-primary-sm">Review Pending (<?= $pendingApps ?>)</a>
                <a href="messages.php" class="btn-sm btn-outline">Inbox (<?= $unreadMessages ?>)</a>
                <a href="users.php" class="btn-sm btn-outline">Manage Users</a>
            </div>
        </section>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="alert">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <section class="admin-stats" aria-label="Shelter statistics">
            <article class="stat-card stat-card-accent">
                <span class="stat-label">Available Pets</span>
                <span class="stat-value"><?= $availablePets ?></span>
                <span class="stat-meta"><?= $totalPets ?> total pets &middot; <?= $hiddenPets ?> hidden</span>
            </article>

            <article class="stat-card stat-card-secondary">
                <span class="stat-label">Adopted Pets</span>
                <span class="stat-value"><?= $adoptedPets ?></span>
                <span class="stat-meta"><?= $approvedApps ?> approved applications</span>
            </article>

            <article class="stat-card stat-card-warning">
                <span class="stat-label">Pending Applications</span>
                <span class="stat-value"><?= $pendingApps ?></span>
                <span class="stat-meta"><a href="applications.php?status=pending">Open review queue &rarr;</a></span>
            </article>

            <article class="stat-card">
                <span class="stat-label">Registered Users</span>
                <span class="stat-value"><?= $totalUsers ?></span>
                <span class="stat-meta"><?= $activeUsers ?> active &middot; <a href="users.php">Manage</a></span>
            </article>

            <article class="stat-card">
                <span class="stat-label">Unread Messages</span>
                <span class="stat-value"><?= $unreadMessages ?></span>
                <span class="stat-meta"><?= $totalMessages ?> total &middot; <a href="messages.php">View inbox</a></span>
            </article>
        </section>

        <section class="admin-section" aria-labelledby="latest-apps-heading">
            <div class="admin-section-header">
                <h2 id="latest-apps-heading">Latest Applications</h2>
                <a href="applications.php" class="btn-sm btn-outline">View All Applications</a>
            </div>

            <?php if (empty($latestApplications)): ?>
                <p class="empty-state">No adoption applications have been submitted yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Applicant</th>
                                <th>Pet</th>
                                <th>Pet Status</th>
                                <th>Application Status</th>
                                <th>Submitted</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($latestApplications as $app): ?>
                                <tr>
                                    <td>#<?= (int) $app['application_id'] ?></td>
                                    <td>
                                        <span class="cell-primary"><?= e($app['applicant_name']) ?></span>
                                        <span class="cell-sub"><?= e($app['applicant_email']) ?></span>
                                    </td>
                                    <td>
                                        <a href="../pet.php?id=<?= (int) $app['pet_id'] ?>" class="cell-primary">
                                            <?= e($app['pet_name']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="admin-badge badge-<?= e($app['pet_status']) ?>">
                                            <?= e(ucfirst((string) $app['pet_status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-<?= e($app['status']) ?>">
                                            <?= e(ucfirst((string) $app['status'])) ?>
                                        </span>
                                    </td>
                                    <td><?= e($app['created_at']) ?></td>
                                    <td>
                                        <a href="application.php?id=<?= (int) $app['application_id'] ?>" class="btn-sm btn-primary-sm">
                                            Review
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
<?php
require_once '../includes/footer.php';
?>
