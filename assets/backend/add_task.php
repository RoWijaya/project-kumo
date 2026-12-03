<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the page and try again.'); }
$submissionToken = (string)($_POST['submission_token'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $submissionToken)) { http_response_code(400); exit('Refresh the page and submit the task again.'); }
$usedTokens = is_array($_SESSION['kumo_task_submissions'] ?? null) ? $_SESSION['kumo_task_submissions'] : [];
foreach ($usedTokens as $token => $createdAt) if ((int)$createdAt < time() - 1800) unset($usedTokens[$token]);
if (isset($usedTokens[$submissionToken])) { http_response_code(409); exit('This task was already submitted.'); }
$usedTokens[$submissionToken] = time();
$_SESSION['kumo_task_submissions'] = array_slice($usedTokens, -40, null, true);
$userId = (int)$_SESSION['user_id'];
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
$title = trim((string)($_POST['title'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$priority = (string)($_POST['priority'] ?? 'medium');
$category = trim((string)($_POST['category'] ?? ''));
$dueDate = trim((string)($_POST['due_date'] ?? ''));
if (!$cloudId || $cloudId < 1 || $title === '' || strlen($title) > 255 || strlen($description) > 10000 || strlen($category) > 100 || !in_array($priority, ['low', 'medium', 'high'], true)) { header('Location: ../../Main/homepage.php?cloud_id=' . (int)$cloudId . '&error=task_invalid'); exit; }
if ($dueDate !== '') {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
    if (!$date || $date->format('Y-m-d') !== $dueDate) { header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId . '&error=task_invalid'); exit; }
}
$check = $conn->prepare('SELECT id FROM clouds WHERE id = ? AND user_id = ? LIMIT 1');
$check->bind_param('ii', $cloudId, $userId); $check->execute(); $owned = $check->get_result()->fetch_assoc(); $check->close();
if (!$owned) { http_response_code(403); exit('This Cloud is not available to your account.'); }
if ($dueDate === '') {
    $stmt = $conn->prepare('INSERT INTO tasks (user_id, cloud_id, title, description, due_date, priority, category) VALUES (?, ?, ?, ?, NULL, ?, ?)');
    $stmt->bind_param('iissss', $userId, $cloudId, $title, $description, $priority, $category);
} else {
    $stmt = $conn->prepare('INSERT INTO tasks (user_id, cloud_id, title, description, due_date, priority, category) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iisssss', $userId, $cloudId, $title, $description, $dueDate, $priority, $category);
}
$stmt->execute(); $stmt->close(); $conn->close();
header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId); exit;
