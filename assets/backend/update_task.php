<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the page and try again.'); }
$userId = (int)$_SESSION['user_id'];
$taskId = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT);
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
$title = trim((string)($_POST['title'] ?? ''));
$description = trim((string)($_POST['description'] ?? ''));
$priority = (string)($_POST['priority'] ?? 'medium');
$category = trim((string)($_POST['category'] ?? ''));
$dueDate = trim((string)($_POST['due_date'] ?? ''));
if (!$taskId || $taskId < 1 || !$cloudId || $cloudId < 1 || $title === '' || strlen($title) > 255 || strlen($description) > 10000 || strlen($category) > 100 || !in_array($priority, ['low', 'medium', 'high'], true)) { http_response_code(400); exit('Check the title, description, category and priority fields.'); }
if ($dueDate !== '') {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
    if (!$date || $date->format('Y-m-d') !== $dueDate) { http_response_code(400); exit('Enter a valid due date.'); }
}
$stmt = $conn->prepare('UPDATE tasks t INNER JOIN clouds c ON c.id = t.cloud_id AND c.user_id = t.user_id SET t.title = ?, t.description = ?, t.due_date = ?, t.priority = ?, t.category = ? WHERE t.id = ? AND t.user_id = ? AND t.cloud_id = ? AND c.user_id = ?');
$dateValue = $dueDate === '' ? null : $dueDate;
$categoryValue = $category === '' ? null : $category;
$stmt->bind_param('sssssiiii', $title, $description, $dateValue, $priority, $categoryValue, $taskId, $userId, $cloudId, $userId);
$stmt->execute();
$stmt->close();
$conn->close();
header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId . '&task_filter=all'); exit;
