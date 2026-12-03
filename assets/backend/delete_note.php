<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ../../Main/homepage.php'); exit; }
if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Invalid request token. Refresh the editor and try again.'); }
$userId = (int)$_SESSION['user_id'];
$cloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
$noteId = filter_var($_POST['note_id'] ?? null, FILTER_VALIDATE_INT);
if (!$cloudId || $cloudId < 1 || !$noteId || $noteId < 1) { http_response_code(400); exit('Invalid note.'); }

$stmt = $conn->prepare('DELETE n FROM notes n INNER JOIN clouds c ON c.id = n.cloud_id AND c.user_id = n.user_id WHERE n.id = ? AND n.user_id = ? AND n.cloud_id = ? AND c.user_id = ?');
$stmt->bind_param('iiii', $noteId, $userId, $cloudId, $userId);
$stmt->execute();
$deleted = $stmt->affected_rows;
$stmt->close();
$conn->close();
if ($deleted !== 1) { http_response_code(404); exit('This note is not available in this Cloud.'); }
header('Location: ../../Main/homepage.php?cloud_id=' . $cloudId . '&note=deleted'); exit;
