<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the page and try again.'); }
$userId = (int)$_SESSION['user_id'];
$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT);
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
if (!$taskId || !$cloudId) { header('Location: ../../Main/homepage.php'); exit; }
$completed = $_POST['completed'] ?? null;
if ($completed !== null && !in_array($completed, ['0', '1'], true)) {
    http_response_code(422);
    exit('Choose a valid completion state.');
}
// Older open tabs send only the task ID. Current forms specify the desired state.
$conn->execute_query(
    'UPDATE tasks t JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id
     SET t.is_completed=COALESCE(?, 1-t.is_completed)
     WHERE t.id=? AND t.user_id=? AND t.cloud_id=?',
    [$completed, $taskId, $userId, $cloudId]
);
header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId); exit;
