<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

function kumo_tour_response(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    kumo_tour_response(405, ['success' => false, 'error' => 'Method not allowed']);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
if (!kumo_csrf_valid($token)) {
    kumo_tour_response(403, ['success' => false, 'error' => 'Your session expired. Refresh and try again.']);
}

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    kumo_tour_response(401, ['success' => false, 'error' => 'Authentication required']);
}

try {
    $hasCol = false;
    $res = $conn->query("SHOW COLUMNS FROM userdata LIKE 'tour_completed'");
    if ($res && $res->num_rows > 0) {
        $hasCol = true;
    }
    if (!$hasCol) {
        $conn->query("ALTER TABLE userdata ADD COLUMN tour_completed TINYINT(1) NOT NULL DEFAULT 0");
    }

    $stmt = $conn->prepare('UPDATE userdata SET tour_completed = 1 WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();
    $conn->close();

    kumo_tour_response(200, ['success' => true, 'message' => 'Tour completed.']);
} catch (Throwable $e) {
    error_log('Kumo tour update failed: ' . $e->getMessage());
    $conn->close();
    kumo_tour_response(500, ['success' => false, 'error' => 'Could not save tour state.']);
}

