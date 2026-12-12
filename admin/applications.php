<?php
require_once '../config.php';
require_once '../includes/auth.php';

$base = '../';
require_admin($base);

$pageTitle = 'Manage Applications';
$flash = get_flash();

$statusLabels = [
    'pending' => 'Pending',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
];

$homeTypeLabels = [
    'apartment' => 'Apartment',
    'house' => 'House',
    'house_garden' => 'House with Garden',
    'farm' => 'Farm',
];

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if (!isset($statusLabels[$statusFilter])) {
    $statusFilter = '';
}

$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if (mb_strlen($searchQuery, 'UTF-8') > 80) {
    $searchQuery = mb_substr($searchQuery, 0, 80, 'UTF-8');
}

// Application counts per status for filter tabs
$countStmt = $pdo->prepare(
    'SELECT status, COUNT(*) AS total
       FROM adoption_applications
      GROUP BY status'
);
$countStmt->execute();
$statusCounts = $countStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$totalCount = array_sum(array_map('intval', $statusCounts));

// Build WHERE clause from fixed pieces with ? placeholders only
$conditions = [];
$params = [];

if ($statusFilter !== '') {
    $conditions[] = 'a.status = ?';
    $params[] = $statusFilter;
}

if ($searchQuery !== '') {
    $likeTerm = '%' . $searchQuery . '%';
    $conditions[] = '(p.name LIKE ? OR u.full_name LIKE ?)';
    $params[] = $likeTerm;
    $params[] = $likeTerm;
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
}

$listStmt = $pdo->prepare(
    "SELECT a.application_id, a.home_type, a.status, a.admin_note, a.created_at, a.reviewed_at,
            u.user_id, u.full_name AS applicant_name, u.email AS applicant_email,
            p.pet_id, p.name AS pet_name, p.status AS pet_status,
            r.full_name AS reviewer_name
       FROM adoption_applications a
       JOIN users u ON u.user_id = a.user_id
       JOIN pets p ON p.pet_id = a.pet_id
       LEFT JOIN users r ON r.user_id = a.reviewed_by
     {$whereSql}
      ORDER BY CASE WHEN a.status = 'pending' THEN 0 ELSE 1 END,
               a.created_at DESC,
               a.application_id DESC"
);
$listStmt->execute($params);
$applications = $listStmt->fetchAll();

$buildFilterUrl = static function (string $status) use ($searchQuery): string {
    $query = [];
    if ($status !== '') {
        $query['status'] = $status;
    }
    if ($searchQuery !== '') {
        $query['q'] = $searchQuery;
    }

    return 'applications.php' . (!empty($query) ? '?' . http_build_query($query) : '');
};

require_once '../includes/header.php';
?>
        <section class="admin-header" aria-labelledby="applications-heading">
            <div>
                <h1 id="applications-heading">Manage Applications</h1>
                <p class="admin-subtitle">Review adoption requests, filter by status, or search by pet and applicant name.</p>
            </div>
            <div class="admin-quick-links">
                <a href="index.php" class="btn-sm btn-outline">&larr; Dashboard</a>
            </div>
        </section>

        <?php if ($flash !== null): ?>
            <div class="<?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>" role="alert">
                <?= e($flash['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <nav class="status-filter" aria-label="Filter applications by status">
            <a href="<?= e($buildFilterUrl('')) ?>"<?= $statusFilter === '' ? ' class="active" aria-current="page"' : '' ?>>
                All (<?= (int) $totalCount ?>)
            </a>
            <?php foreach ($statusLabels as $value => $label): ?>
                <a href="<?= e($buildFilterUrl($value)) ?>"<?= $statusFilter === $value ? ' class="active" aria-current="page"' : '' ?>>
                    <?= e($label) ?> (<?= (int) ($statusCounts[$value] ?? 0) ?>)
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="admin-section" aria-label="Adoption applications list">
            <div class="admin-toolbar">
                <form class="admin-filters" action="applications.php" method="GET" role="search">
                    <?php if ($statusFilter !== ''): ?>
                        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="app-search">Search by pet or applicant</label>
                        <input
                            type="search"
                            id="app-search"
                            name="q"
                            value="<?= e($searchQuery) ?>"
                            placeholder="e.g. Luna or Deniz"
                            maxlength="80"
                            data-table-search="applications-table"
                        >
                    </div>
                    <div class="admin-actions">
                        <button type="submit" class="btn-sm btn-primary-sm">Search</button>
                        <?php if ($searchQuery !== '' || $statusFilter !== ''): ?>
                            <a href="applications.php" class="btn-sm btn-outline">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if (empty($applications)): ?>
                <p class="empty-state">
                    No applications match the selected filter.
                </p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="admin-table" id="applications-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Applicant</th>
                                <th scope="col">Pet</th>
                                <th scope="col">Home Type</th>
                                <th scope="col">Pet Status</th>
                                <th scope="col">Application Status</th>
                                <th scope="col">Submitted</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $app): ?>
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
                                    <td><?= e($homeTypeLabels[$app['home_type']] ?? ucfirst((string) $app['home_type'])) ?></td>
                                    <td>
                                        <span class="admin-badge badge-<?= e($app['pet_status']) ?>">
                                            <?= e(ucfirst((string) $app['pet_status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-<?= e($app['status']) ?>">
                                            <?= e($statusLabels[$app['status']] ?? ucfirst((string) $app['status'])) ?>
                                        </span>
                                        <?php if ($app['reviewer_name'] !== null && $app['reviewer_name'] !== ''): ?>
                                            <span class="cell-sub">by <?= e($app['reviewer_name']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($app['created_at']) ?></td>
                                    <td class="table-actions">
                                        <a href="application.php?id=<?= (int) $app['application_id'] ?>" class="btn-sm <?= $app['status'] === 'pending' ? 'btn-primary-sm' : 'btn-outline' ?>">
                                            <?= $app['status'] === 'pending' ? 'Review' : 'View' ?>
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
