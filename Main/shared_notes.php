<?php
declare(strict_types=1);
require_once __DIR__ . '/../assets/backend/auth.php';

$userId = (int)$_SESSION['user_id'];
$manage = filter_input(INPUT_GET, 'manage', FILTER_VALIDATE_INT) ?: 0;
$ownerNote = null;
if ($manage) {
    $ownerNote = $conn->execute_query(
        'SELECT n.title FROM notes n JOIN clouds c ON c.id=n.cloud_id AND c.user_id=n.user_id WHERE n.id=? AND n.user_id=?',
        [$manage, $userId]
    )->fetch_assoc();
    if (!$ownerNote) {
        http_response_code(404);
        exit('Note unavailable.');
    }
}

function shareEscape(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$message = $_SESSION['share_feedback'] ?? '';
unset($_SESSION['share_feedback']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    $action = $_POST['action'] ?? '';
    $id = filter_input(INPUT_POST, 'share_id', FILTER_VALIDATE_INT) ?: 0;
    $permission = $_POST['permission'] ?? '';
    if (in_array($action, ['invite', 'change'], true) && !in_array($permission, ['viewer', 'editor'], true)) {
        http_response_code(422);
        exit('Choose a valid permission.');
    }
    if ($manage && $action === 'invite') {
        $username = trim((string)($_POST['username'] ?? ''));
        try {
            $conn->execute_query(
                'INSERT INTO note_shares(note_id,recipient_id,permission)
                 SELECT n.id,u.id,? FROM notes n JOIN userdata u ON u.username=? AND u.id<>n.user_id
                 WHERE n.id=? AND n.user_id=? AND u.email_verified_at IS NOT NULL',
                [$permission, $username, $manage, $userId]
            );
            $message = $conn->affected_rows ? 'Invitation sent.' : 'Choose another verified Kumo username.';
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1062) throw $e;
            $message = 'This person already has an invitation or access.';
        }
    } elseif ($manage && $action === 'change') {
        $conn->execute_query('UPDATE note_shares s JOIN notes n ON n.id=s.note_id SET s.permission=? WHERE s.id=? AND n.id=? AND n.user_id=?', [$permission, $id, $manage, $userId]);
        $message = 'Access list refreshed.';
    } elseif ($manage && $action === 'revoke') {
        $conn->execute_query('DELETE s FROM note_shares s JOIN notes n ON n.id=s.note_id WHERE s.id=? AND n.id=? AND n.user_id=?', [$id, $manage, $userId]);
        $message = 'Access list refreshed.';
    } elseif (!$manage && $action === 'accept') {
        $conn->execute_query('UPDATE note_shares SET accepted_at=CURRENT_TIMESTAMP WHERE id=? AND recipient_id=? AND accepted_at IS NULL', [$id, $userId]);
        $message = $conn->affected_rows ? 'Invitation accepted.' : 'Invitation no longer available.';
    } elseif (!$manage && $action === 'decline') {
        $conn->execute_query('DELETE FROM note_shares WHERE id=? AND recipient_id=? AND accepted_at IS NULL', [$id, $userId]);
        $message = $conn->affected_rows ? 'Invitation declined.' : 'Invitation no longer available.';
    } else {
        http_response_code(400);
        exit('Unknown sharing action.');
    }
    $_SESSION['share_feedback'] = $message;
    header('Location: shared_notes.php' . ($manage ? '?manage=' . $manage : ''), true, 303);
    exit;
}

$rows = $manage
    ? $conn->execute_query('SELECT s.*,u.username FROM note_shares s JOIN userdata u ON u.id=s.recipient_id WHERE s.note_id=? ORDER BY u.username', [$manage])
    : $conn->execute_query('SELECT s.*,n.title,u.username FROM note_shares s JOIN notes n ON n.id=s.note_id JOIN userdata u ON u.id=n.user_id WHERE s.recipient_id=? ORDER BY (s.accepted_at IS NULL) DESC,s.created_at DESC', [$userId]);
$csrf = shareEscape($_SESSION['csrf_token']);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $manage ? 'Share note' : 'Shared notes' ?> · Kumo</title>
<script src="../assets/JS/theme.js"></script><link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/sharing.css"></head>
<body><main class="sharing">
<a href="<?= $manage ? 'note_editor.php?note_id=' . $manage : 'homepage.php' ?>">← <?= $manage ? 'Notebook' : 'Home' ?></a>
<h1><?= $manage ? 'Share this note' : 'Shared notes' ?></h1>
<?php if ($message): ?><p role="status"><?= shareEscape($message) ?></p><?php endif; ?>
<?php if ($manage): ?>
<h2><?= shareEscape($ownerNote['title']) ?></h2>
<form method="post" class="invite"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<label>Kumo username<input name="username" maxlength="100" required autocomplete="off"></label>
<label>Access<select name="permission"><option value="viewer">Can view</option><option value="editor">Can edit</option></select></label>
<button name="action" value="invite">Send invitation</button></form>
<h2>People with access or invitations</h2>
<?php endif; ?>
<?php if (!$rows->num_rows): ?><p><?= $manage ? 'Only you have access.' : 'Your invitations and shared notes will appear here.' ?></p><?php endif; ?>
<?php foreach ($rows as $row): ?>
<section><h3><?= shareEscape($manage ? $row['username'] : $row['title']) ?></h3>
<p><?= $manage ? '' : 'From ' . shareEscape($row['username']) . ' · ' ?><?= $row['accepted_at'] ? 'Accepted' : 'Invitation pending' ?> · <?= $row['permission'] === 'viewer' ? 'Can view' : 'Can edit' ?></p>
<?php if (!$manage && $row['accepted_at']): ?>
<a href="note_editor.php?note_id=<?= (int)$row['note_id'] ?>">Open note</a>
<?php else: ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="share_id" value="<?= (int)$row['id'] ?>">
<?php if ($manage): ?>
<label>Access for <?= shareEscape($row['username']) ?><select name="permission"><option value="viewer">Can view</option><option value="editor" <?= $row['permission']==='editor'?'selected':'' ?>>Can edit</option></select></label>
<button name="action" value="change">Update access</button><button name="action" value="revoke">Revoke</button>
<?php else: ?><button name="action" value="accept">Accept</button><button name="action" value="decline">Decline</button><?php endif; ?>
</form><?php endif; ?></section><?php endforeach; ?></main></body></html>
