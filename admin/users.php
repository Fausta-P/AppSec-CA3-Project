<?php
// Admin: view all user accounts and how much each has ordered.
require '../config.php';
require_admin();

$users = $pdo->query(
    "SELECT u.id, u.name, u.email, u.role, u.created_at,
            COUNT(o.id) AS order_count,
            COALESCE(SUM(o.total), 0) AS total_spent
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id AND o.status = 'paid'
     GROUP BY u.id, u.name, u.email, u.role, u.created_at
     ORDER BY u.id"
)->fetchAll();

$pageTitle = 'Users';
require '../includes/header.php';
?>

<h1>Users</h1>
<p><a href="index.php">Back to admin panel</a></p>

<table>
    <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Joined</th><th>Paid orders</th><th>Total spent</th></tr>
    <?php foreach ($users as $u): ?>
    <tr>
        <td><?= (int)$u['id'] ?></td>
        <td><?= e($u['name']) ?></td>
        <td><?= e($u['email']) ?></td>
        <td><?= e($u['role']) ?></td>
        <td><?= e($u['created_at']) ?></td>
        <td><a href="orders.php?user_id=<?= (int)$u['id'] ?>"><?= (int)$u['order_count'] ?></a></td>
        <td><?= money($u['total_spent']) ?></td>
    </tr>
    <?php endforeach; ?>
</table>

<?php require '../includes/footer.php'; ?>
