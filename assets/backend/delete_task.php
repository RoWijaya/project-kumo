<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the page and try again.'); }
$userId = (int)$_SESSION['user_id'];
$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT);
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
if (!$taskId || $taskId < 1 || !$cloudId || $cloudId < 1) { http_response_code(400); exit('Invalid task.'); }
$stmt = $conn->prepare('DELETE t FROM tasks t INNER JOIN clouds c ON c.id = t.cloud_id AND c.user_id = t.user_id WHERE t.id = ? AND t.user_id = ? AND t.cloud_id = ? AND c.user_id = ?');
$stmt->bind_param('iiii', $taskId, $userId, $cloudId, $userId);
$stmt->execute();
$deleted = $stmt->affected_rows;
$stmt->close();
$conn->close();
if ($deleted !== 1) { http_response_code(404); exit('This task is not available in this Cloud.'); }
header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId); exit;
