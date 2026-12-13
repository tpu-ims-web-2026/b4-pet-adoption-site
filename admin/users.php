<?php
require_once '../config.php';
require_once '../includes/auth.php';

$base = '../';
require_admin($base);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$currentAdmin = current_user();
$currentAdminId = (int) ($currentAdmin['user_id'] ?? 0);

// Handle role change, activation toggle, and delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
    $postToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
        set_flash('error', 'Your session has expired. Please try again.');
        redirect('users.php');
    }

    $targetUserId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

    if ($targetUserId === null || $targetUserId === false) {
        set_flash('error', 'Please select a valid user.');
        redirect('users.php');
    }

    if ($targetUserId === $currentAdminId) {
        set_flash('error', 'You cannot change your own role, deactivate, or delete your own account.');
        redirect('users.php');
    }

    $targetStmt = $pdo->prepare(
        'SELECT user_id, full_name, role, is_active
           FROM users
          WHERE user_id = ?
          LIMIT 1'
    );
    $targetStmt->execute([$targetUserId]);
    $targetUser = $targetStmt->fetch();

    if (!$targetUser) {
        set_flash('error', 'User not found.');
        redirect('users.php');
    }

    try {
        if ($action === 'make_admin') {
            $stmt = $pdo->prepare("UPDATE users SET role = 'admin' WHERE user_id = ?");
            $stmt->execute([$targetUserId]);
            set_flash('success', $targetUser['full_name'] . ' is now an administrator.');
        } elseif ($action === 'make_user') {
            $stmt = $pdo->prepare("UPDATE users SET role = 'user' WHERE user_id = ?");
            $stmt->execute([$targetUserId]);
            set_flash('success', $targetUser['full_name'] . ' has been changed to a regular member.');
        } elseif ($action === 'activate') {
            $stmt = $pdo->prepare('UPDATE users SET is_active = 1 WHERE user_id = ?');
            $stmt->execute([$targetUserId]);
            set_flash('success', $targetUser['full_name'] . ' has been activated.');
        } elseif ($action === 'deactivate') {
            $stmt = $pdo->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?');
            $stmt->execute([$targetUserId]);
            set_flash('success', $targetUser['full_name'] . ' has been deactivated.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
            $stmt->execute([$targetUserId]);
            set_flash('success', $targetUser['full_name'] . ' has been deleted.');
        } else {
            set_flash('error', 'Invalid user action.');
        }
    } catch (PDOException $exception) {
        set_flash('error', 'Could not update this user right now. Please try again.');
    }

    redirect('users.php');
}

// GET filters: role and search query (name or email)
$roleLabels = [
    'admin' => 'Admins',
    'user' => 'Members',
];

$roleFilter = isset($_GET['role']) && is_string($_GET['role']) ? trim($_GET['role']) : '';
if (!isset($roleLabels[$roleFilter])) {
    $roleFilter = '';
}

$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if (mb_strlen($searchQuery, 'UTF-8') > 80) {
    $searchQuery = mb_substr($searchQuery, 0, 80, 'UTF-8');
}

// Role counts for filter tabs
$countStmt = $pdo->prepare(
    'SELECT role, COUNT(*) AS total
       FROM users
      GROUP BY role'
);
$countStmt->execute();
$roleCounts = $countStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$totalUsers = array_sum(array_map('intval', $roleCounts));

// Build WHERE clause from fixed pieces with ? placeholders only
$conditions = [];
$params = [];

if ($roleFilter !== '') {
    $conditions[] = 'u.role = ?';
    $params[] = $roleFilter;
}

if ($searchQuery !== '') {
    $likeTerm = '%' . $searchQuery . '%';
    $conditions[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
    $params[] = $likeTerm;
    $params[] = $likeTerm;
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
}

$listStmt = $pdo->prepare(
    "SELECT u.user_id, u.full_name, u.email, u.phone, u.city, u.role, u.is_active, u.created_at,
            COUNT(a.application_id) AS application_count
       FROM users u
       LEFT JOIN adoption_applications a ON a.user_id = u.user_id
     {$whereSql}
      GROUP BY u.user_id, u.full_name, u.email, u.phone, u.city, u.role, u.is_active, u.created_at
      ORDER BY u.role = 'admin' DESC, u.created_at DESC, u.user_id DESC"
);
$listStmt->execute($params);
$users = $listStmt->fetchAll();

$buildFilterUrl = static function (string $role) use ($searchQuery): string {
    $query = [];
    if ($role !== '') {
        $query['role'] = $role;
    }
    if ($searchQuery !== '') {
        $query['q'] = $searchQuery;
    }

    return 'users.php' . (!empty($query) ? '?' . http_build_query($query) : '');
};

$pageTitle = 'Manage Users';
$flash = get_flash();

require_once '../includes/header.php';
?>
        <section class="admin-header" aria-labelledby="users-heading">
            <div>
                <h1 id="users-heading">Manage Users</h1>
                <p class="admin-subtitle">Search members by name or email, adjust roles, activate or deactivate accounts.</p>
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

        <nav class="status-filter" aria-label="Filter users by role">
            <a href="<?= e($buildFilterUrl('')) ?>"<?= $roleFilter === '' ? ' class="active" aria-current="page"' : '' ?>>
                All (<?= (int) $totalUsers ?>)
            </a>
            <?php foreach ($roleLabels as $value => $label): ?>
                <a href="<?= e($buildFilterUrl($value)) ?>"<?= $roleFilter === $value ? ' class="active" aria-current="page"' : '' ?>>
                    <?= e($label) ?> (<?= (int) ($roleCounts[$value] ?? 0) ?>)
                </a>
            <?php endforeach; ?>
        </nav>

        <section class="admin-section" aria-label="Registered users list">
            <div class="admin-toolbar">
                <form class="admin-filters" action="users.php" method="GET" role="search">
                    <?php if ($roleFilter !== ''): ?>
                        <input type="hidden" name="role" value="<?= e($roleFilter) ?>">
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="user-search">Search by name or email</label>
                        <input
                            type="search"
                            id="user-search"
                            name="q"
                            value="<?= e($searchQuery) ?>"
                            placeholder="e.g. Deniz or @petpal.test"
                            maxlength="80"
                            data-table-search="users-table"
                        >
                    </div>
                    <div class="admin-actions">
                        <button type="submit" class="btn-sm btn-primary-sm">Search</button>
                        <?php if ($searchQuery !== '' || $roleFilter !== ''): ?>
                            <a href="users.php" class="btn-sm btn-outline">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if (empty($users)): ?>
                <p class="empty-state">No users match your search criteria.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="admin-table" id="users-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">User</th>
                                <th scope="col">Contact</th>
                                <th scope="col">Role</th>
                                <th scope="col">Status</th>
                                <th scope="col">Applications</th>
                                <th scope="col">Joined</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <?php $isSelf = ((int) $u['user_id'] === $currentAdminId); ?>
                                <?php $isActive = ((int) $u['is_active'] === 1); ?>
                                <tr>
                                    <td>#<?= (int) $u['user_id'] ?></td>
                                    <td>
                                        <span class="cell-primary">
                                            <?= e($u['full_name']) ?>
                                            <?php if ($isSelf): ?>
                                                <span class="cell-sub">(You)</span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="cell-sub"><?= e($u['email']) ?></span>
                                    </td>
                                    <td>
                                        <span><?= $u['city'] !== null && $u['city'] !== '' ? e($u['city']) : '&mdash;' ?></span>
                                        <?php if ($u['phone'] !== null && $u['phone'] !== ''): ?>
                                            <span class="cell-sub"><?= e($u['phone']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="admin-badge badge-<?= e($u['role']) ?>">
                                            <?= e(ucfirst((string) $u['role'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="admin-badge <?= $isActive ? 'badge-active' : 'badge-inactive' ?>">
                                            <?= $isActive ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td><?= (int) $u['application_count'] ?></td>
                                    <td><?= e($u['created_at']) ?></td>
                                    <td class="table-actions">
                                        <?php if ($isSelf): ?>
                                            <span class="cell-sub">Current account</span>
                                        <?php else: ?>
                                            <?php if ($u['role'] === 'user'): ?>
                                                <form action="users.php" method="POST" data-confirm="Promote <?= e($u['full_name']) ?> to administrator?">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                    <input type="hidden" name="action" value="make_admin">
                                                    <button type="submit" class="btn-sm btn-outline">Make Admin</button>
                                                </form>
                                            <?php else: ?>
                                                <form action="users.php" method="POST" data-confirm="Change <?= e($u['full_name']) ?> to a regular member?">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                    <input type="hidden" name="action" value="make_user">
                                                    <button type="submit" class="btn-sm btn-outline">Make User</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($isActive): ?>
                                                <form action="users.php" method="POST" data-confirm="Deactivate <?= e($u['full_name']) ?>? They will no longer be able to log in.">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                    <input type="hidden" name="action" value="deactivate">
                                                    <button type="submit" class="btn-sm btn-outline">Deactivate</button>
                                                </form>
                                            <?php else: ?>
                                                <form action="users.php" method="POST" data-confirm="Reactivate <?= e($u['full_name']) ?>?">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                    <input type="hidden" name="action" value="activate">
                                                    <button type="submit" class="btn-sm btn-success">Activate</button>
                                                </form>
                                            <?php endif; ?>

                                            <form action="users.php" method="POST" data-confirm="Delete <?= e($u['full_name']) ?> and all their adoption applications? This cannot be undone.">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="btn-sm btn-danger">Delete</button>
                                            </form>
                                        <?php endif; ?>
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
