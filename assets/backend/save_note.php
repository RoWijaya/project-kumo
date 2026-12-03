<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/note_sanitizer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the editor and try again.'); }
$userId = (int)$_SESSION['user_id'];
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
$noteId = filter_var($_POST['note_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$title = trim((string)($_POST['title'] ?? 'Untitled note'));
$content = kumo_sanitize_note_html((string)($_POST['content'] ?? ''));
if (!$cloudId || $cloudId < 1 || $title === '' || strlen($title) > 255 || strlen($content) > 5000000) { header('Location: ../../Main/homepage.php?error=note_invalid'); exit; }

if ($noteId > 0) {
    $revision = filter_var($_POST['revision'] ?? null, FILTER_VALIDATE_INT);
    $conn->execute_query(
        "UPDATE notes n JOIN clouds c ON c.id = n.cloud_id AND c.user_id = n.user_id
         LEFT JOIN note_shares s ON s.note_id = n.id AND s.recipient_id = ? AND s.accepted_at IS NOT NULL
         SET n.title = ?, n.content = ?, n.revision = n.revision + 1, n.last_updated = CURRENT_TIMESTAMP
         WHERE n.id = ? AND n.cloud_id = ? AND n.revision = ?
           AND (n.user_id = ? OR s.permission = 'editor')",
        [$userId, $title, $content, $noteId, $cloudId, $revision ?: 0, $userId]
    );
    if ($conn->affected_rows !== 1) {
        http_response_code(409);
        header('Content-Type: text/html; charset=UTF-8');
        ?>
        <!doctype html>
        <html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Recover your draft · Kumo</title><script src="../JS/theme.js"></script>
        <link rel="stylesheet" href="../css/main.css"><link rel="stylesheet" href="../css/sharing.css"></head>
        <body><main class="sharing">
          <h1>Your changes could not be saved</h1>
          <p>The note changed or your access ended. Copy your draft before opening the latest version.</p>
          <article><h2><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h2><?= $content ?></article>
          <p><a href="../../Main/note_editor.php?note_id=<?= $noteId ?>">Open latest note</a></p>
        </main></body></html>
        <?php
        exit;
    }
} else {
    $cloud = $conn->prepare('SELECT id FROM clouds WHERE id = ? AND user_id = ? LIMIT 1');
    $cloud->bind_param('ii', $cloudId, $userId); $cloud->execute(); $ownedCloud = $cloud->get_result()->fetch_assoc(); $cloud->close();
    if (!$ownedCloud) { http_response_code(403); exit('This Cloud is not available to your account.'); }
    $submissionToken = (string)($_POST['submission_token'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $submissionToken)) { http_response_code(400); exit('Refresh the editor and try again.'); }
    $usedTokens = is_array($_SESSION['kumo_note_submissions'] ?? null) ? $_SESSION['kumo_note_submissions'] : [];
    foreach ($usedTokens as $token => $createdAt) if ((int)$createdAt < time() - 1800) unset($usedTokens[$token]);
    if (isset($usedTokens[$submissionToken])) { http_response_code(409); exit('This note was already created.'); }
    $usedTokens[$submissionToken] = time();
    $_SESSION['kumo_note_submissions'] = array_slice($usedTokens, -40, null, true);
    $stmt = $conn->prepare('INSERT INTO notes (user_id, cloud_id, title, content) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('iiss', $userId, $cloudId, $title, $content);
    $stmt->execute();
    $noteId = (int)$conn->insert_id;
    $stmt->close();
}
$conn->close();
header('Location: ../../Main/note_editor.php?cloud_id=' . $cloudId . '&note_id=' . $noteId . '&saved=1'); exit;
