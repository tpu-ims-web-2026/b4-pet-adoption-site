<?php
require_once '../config.php';
require_once '../includes/auth.php';

$base = '../';
require_admin($base);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle mark read/unread and delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) ? $_SESSION['csrf_token'] : '';
    $postToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
        set_flash('error', 'Your session has expired. Please try again.');
        redirect('messages.php');
    }

    $messageId = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

    if ($messageId === null || $messageId === false) {
        set_flash('error', 'Please select a valid message.');
        redirect('messages.php');
    }

    try {
        if ($action === 'mark_read') {
            $stmt = $pdo->prepare('UPDATE contact_messages SET is_read = 1 WHERE message_id = ?');
            $stmt->execute([$messageId]);
            set_flash('success', 'Message marked as read.');
        } elseif ($action === 'mark_unread') {
            $stmt = $pdo->prepare('UPDATE contact_messages SET is_read = 0 WHERE message_id = ?');
            $stmt->execute([$messageId]);
            set_flash('success', 'Message marked as unread.');
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM contact_messages WHERE message_id = ?');
            $stmt->execute([$messageId]);
            set_flash('success', 'Message deleted.');
        } else {
            set_flash('error', 'Invalid message action.');
        }
    } catch (PDOException $exception) {
        set_flash('error', 'Could not update this message right now. Please try again.');
    }

    redirect('messages.php');
}

// GET filters: read status and search query
$filterLabels = [
    'unread' => 'Unread',
    'read' => 'Read',
];

$readFilter = isset($_GET['filter']) && is_string($_GET['filter']) ? trim($_GET['filter']) : '';
if (!isset($filterLabels[$readFilter])) {
    $readFilter = '';
}

$searchQuery = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if (mb_strlen($searchQuery, 'UTF-8') > 80) {
    $searchQuery = mb_substr($searchQuery, 0, 80, 'UTF-8');
}

// Read/unread counts for filter tabs
$countStmt = $pdo->prepare(
    'SELECT is_read, COUNT(*) AS total
       FROM contact_messages
      GROUP BY is_read'
);
$countStmt->execute();
$readCounts = $countStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$unreadCount = (int) ($readCounts[0] ?? 0);
$readCount = (int) ($readCounts[1] ?? 0);
$totalCount = $unreadCount + $readCount;

// Build WHERE clause from fixed pieces with ? placeholders only
$conditions = [];
$params = [];

if ($readFilter === 'unread') {
    $conditions[] = 'm.is_read = ?';
    $params[] = 0;
} elseif ($readFilter === 'read') {
    $conditions[] = 'm.is_read = ?';
    $params[] = 1;
}

if ($searchQuery !== '') {
    $likeTerm = '%' . $searchQuery . '%';
    $conditions[] = '(m.name LIKE ? OR m.email LIKE ? OR m.subject LIKE ? OR m.body LIKE ?)';
    $params[] = $likeTerm;
    $params[] = $likeTerm;
    $params[] = $likeTerm;
    $params[] = $likeTerm;
}

$whereSql = '';
if (!empty($conditions)) {
    $whereSql = 'WHERE ' . implode(' AND ', $conditions);
}

$listStmt = $pdo->prepare(
    "SELECT m.message_id, m.user_id, m.name, m.email, m.subject, m.body, m.is_read, m.created_at,
            u.full_name AS member_name
       FROM contact_messages m
       LEFT JOIN users u ON u.user_id = m.user_id
     {$whereSql}
      ORDER BY m.is_read ASC, m.created_at DESC, m.message_id DESC"
);
$listStmt->execute($params);
$messages = $listStmt->fetchAll();

$buildFilterUrl = static function (string $filter) use ($searchQuery): string {
    $query = [];
    if ($filter !== '') {
        $query['filter'] = $filter;
    }
    if ($searchQuery !== '') {
        $query['q'] = $searchQuery;
    }

    return 'messages.php' . (!empty($query) ? '?' . http_build_query($query) : '');
};

$pageTitle = 'Contact Messages';
$flash = get_flash();

require_once '../includes/header.php';
?>
        <section class="admin-header" aria-labelledby="messages-heading">
            <div>
                <h1 id="messages-heading">Contact Messages</h1>
                <p class="admin-subtitle">Read inquiries submitted through the About &amp; Contact page.</p>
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

        <nav class="status-filter" aria-label="Filter messages by read status">
            <a href="<?= e($buildFilterUrl('')) ?>"<?= $readFilter === '' ? ' class="active" aria-current="page"' : '' ?>>
                All (<?= $totalCount ?>)
            </a>
            <a href="<?= e($buildFilterUrl('unread')) ?>"<?= $readFilter === 'unread' ? ' class="active" aria-current="page"' : '' ?>>
                Unread (<?= $unreadCount ?>)
            </a>
            <a href="<?= e($buildFilterUrl('read')) ?>"<?= $readFilter === 'read' ? ' class="active" aria-current="page"' : '' ?>>
                Read (<?= $readCount ?>)
            </a>
        </nav>

        <section class="admin-section" aria-label="Contact messages inbox">
            <div class="admin-toolbar">
                <form class="admin-filters" action="messages.php" method="GET" role="search">
                    <?php if ($readFilter !== ''): ?>
                        <input type="hidden" name="filter" value="<?= e($readFilter) ?>">
                    <?php endif; ?>
                    <div class="form-group">
                        <label for="message-search">Search messages</label>
                        <input
                            type="search"
                            id="message-search"
                            name="q"
                            value="<?= e($searchQuery) ?>"
                            placeholder="Sender, subject, or keyword"
                            maxlength="80"
                            data-table-search="messages-table"
                        >
                    </div>
                    <div class="admin-actions">
                        <button type="submit" class="btn-sm btn-primary-sm">Search</button>
                        <?php if ($searchQuery !== '' || $readFilter !== ''): ?>
                            <a href="messages.php" class="btn-sm btn-outline">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if (empty($messages)): ?>
                <p class="empty-state">No contact messages match the selected filter.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="admin-table" id="messages-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Sender</th>
                                <th scope="col">Subject &amp; Message</th>
                                <th scope="col">Status</th>
                                <th scope="col">Received</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($messages as $msg): ?>
                                <?php $isRead = ((int) $msg['is_read'] === 1); ?>
                                <tr<?= !$isRead ? ' class="row-unread"' : '' ?>>
                                    <td>#<?= (int) $msg['message_id'] ?></td>
                                    <td>
                                        <span class="cell-primary"><?= e($msg['name']) ?></span>
                                        <span class="cell-sub"><?= e($msg['email']) ?></span>
                                        <?php if ($msg['user_id'] !== null): ?>
                                            <span class="cell-sub">Registered member</span>
                                        <?php else: ?>
                                            <span class="cell-sub">Visitor</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="cell-message">
                                        <span class="cell-primary"><?= e($msg['subject']) ?></span>
                                        <div><?= nl2br(e($msg['body'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="admin-badge <?= $isRead ? 'badge-read' : 'badge-unread' ?>">
                                            <?= $isRead ? 'Read' : 'Unread' ?>
                                        </span>
                                    </td>
                                    <td><?= e($msg['created_at']) ?></td>
                                    <td class="table-actions">
                                        <?php if (!$isRead): ?>
                                            <form action="messages.php" method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="message_id" value="<?= (int) $msg['message_id'] ?>">
                                                <input type="hidden" name="action" value="mark_read">
                                                <button type="submit" class="btn-sm btn-success">Mark Read</button>
                                            </form>
                                        <?php else: ?>
                                            <form action="messages.php" method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="message_id" value="<?= (int) $msg['message_id'] ?>">
                                                <input type="hidden" name="action" value="mark_unread">
                                                <button type="submit" class="btn-sm btn-outline">Mark Unread</button>
                                            </form>
                                        <?php endif; ?>

                                        <form action="messages.php" method="POST" data-confirm="Delete this message from <?= e($msg['name']) ?>? This cannot be undone.">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="message_id" value="<?= (int) $msg['message_id'] ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="btn-sm btn-danger">Delete</button>
                                        </form>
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
