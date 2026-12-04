<?php
// Admin: read-only view of the security log. There is deliberately no delete or edit
// button here, and the database triggers would refuse it anyway.
require '../config.php';
require_admin();

$types = ['login_success', 'login_failure', 'login_locked', 'logout', 'session_timeout'];
$type  = input_text($_GET, 'type');
if (!in_array($type, $types, true)) {
    $type = '';
}

// Latest 200 events (optionally one event type)
$sql    = 'SELECT * FROM security_log';
$params = [];
if ($type !== '') {
    $sql .= ' WHERE event_type = ?';
    $params[] = $type;
}
$sql .= ' ORDER BY id DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();

// Counts for the last 24 hours
$counts = $pdo->query(
    "SELECT event_type, COUNT(*) FROM security_log
     WHERE created_at > NOW() - INTERVAL 1 DAY GROUP BY event_type"
)->fetchAll(PDO::FETCH_KEY_PAIR);

// Possible brute-force / credential stuffing: 5+ failed logins from one IP in the last hour
$suspicious = $pdo->query(
    "SELECT ip, COUNT(*) AS fails, COUNT(DISTINCT email) AS emails, MAX(created_at) AS last_seen
     FROM security_log
     WHERE event_type = 'login_failure' AND created_at > NOW() - INTERVAL 1 HOUR
     GROUP BY ip HAVING COUNT(*) >= 5
     ORDER BY fails DESC"
)->fetchAll();

$pageTitle = 'Security log';
require '../includes/header.php';
?>

<h1>Security log</h1>
<p><a href="index.php">Back to admin panel</a></p>

<div class="stats">
    <div class="box"><span class="big"><?= (int)($counts['login_success'] ?? 0) ?></span> successful logins (24h)</div>
    <div class="box"><span class="big"><?= (int)($counts['login_failure'] ?? 0) ?></span> failed logins (24h)</div>
    <div class="box"><span class="big"><?= (int)($counts['login_locked'] ?? 0) ?></span> lockout events (24h)</div>
</div>

<?php if ($suspicious): ?>
<div class="error">
    <strong>Suspicious activity (last hour):</strong>
    <ul>
        <?php foreach ($suspicious as $s): ?>
            <li>
                <?= e($s['ip']) ?>: <?= (int)$s['fails'] ?> failed logins against
                <?= (int)$s['emails'] ?> email(s), last at <?= e($s['last_seen']) ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form class="search" method="get">
    <label>Event
        <select name="type">
            <option value="">All events</option>
            <?php foreach ($types as $t): ?>
                <option value="<?= e($t) ?>"<?= $t === $type ? ' selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit">Filter</button>
</form>

<p class="muted small">Showing the latest <?= count($events) ?> events (max 200). Entries cannot be edited or deleted.</p>

<table>
    <tr><th>Time</th><th>Event</th><th>Email</th><th>User</th><th>IP</th><th>Details</th><th>Browser</th></tr>
    <?php foreach ($events as $ev): ?>
    <tr>
        <td class="nowrap"><?= e($ev['created_at']) ?></td>
        <td><?= e($ev['event_type']) ?></td>
        <td><?= e($ev['email']) ?></td>
        <td><?= $ev['user_id'] !== null ? '#' . (int)$ev['user_id'] : '-' ?></td>
        <td><?= e($ev['ip']) ?></td>
        <td><?= e($ev['details']) ?></td>
        <td class="small muted"><?= e($ev['user_agent']) ?></td>
    </tr>
    <?php endforeach; ?>
</table>

<?php require '../includes/footer.php'; ?>
