<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../Main/homepage.php');
    exit;
}

if (!kumo_csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Invalid request token. Refresh the page and try again.');
}

$userId = (int)$_SESSION['user_id'];
$parentCloudId = filter_var($_POST['cloud_id'] ?? null, FILTER_VALIDATE_INT);
$classDay = strtolower(trim((string)($_POST['class_day'] ?? 'monday')));
$midtermWeek = filter_var($_POST['midterm_week'] ?? null, FILTER_VALIDATE_INT);
$finalWeek = filter_var($_POST['final_week'] ?? null, FILTER_VALIDATE_INT);

// Optional explicit examination date ranges
$midtermStartDate = trim((string)($_POST['midterm_start_date'] ?? ''));
$midtermEndDate = trim((string)($_POST['midterm_end_date'] ?? ''));
$finalStartDate = trim((string)($_POST['final_start_date'] ?? ''));
$finalEndDate = trim((string)($_POST['final_end_date'] ?? ''));

$validateDate = static function (string $d): ?string {
    if ($d === '') return null;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return ($dt && $dt->format('Y-m-d') === $d) ? $d : null;
};

$mStart = $validateDate($midtermStartDate);
$mEnd = $validateDate($midtermEndDate);
$fStart = $validateDate($finalStartDate);
$fEnd = $validateDate($finalEndDate);

$allowedDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
if (!$parentCloudId || !in_array($classDay, $allowedDays, true) || !$midtermWeek || !$finalWeek
    || $midtermWeek < 1 || $finalWeek > 30 || $midtermWeek >= $finalWeek) {
    header('Location: ../../Main/homepage.php?cloud_id=' . max(0, (int)$parentCloudId) . '&error=schedule_invalid');
    exit;
}

$check = $conn->prepare("SELECT id, name FROM clouds WHERE id = ? AND user_id = ? AND cloud_type = 'class' LIMIT 1");
$check->bind_param('ii', $parentCloudId, $userId);
$check->execute();
$ownedClass = $check->get_result()->fetch_assoc();
$check->close();

if (!$ownedClass) {
    http_response_code(403);
    exit('This Cloud is not available to your account.');
}

try {
    // Check if columns exist
    $hasDateCols = false;
    $res = $conn->query("SHOW COLUMNS FROM class_schedules LIKE 'midterm_start_date'");
    if ($res && $res->num_rows > 0) {
        $hasDateCols = true;
    }
    if (!$hasDateCols) {
        $conn->query("ALTER TABLE class_schedules ADD COLUMN midterm_start_date DATE NULL DEFAULT NULL, ADD COLUMN midterm_end_date DATE NULL DEFAULT NULL, ADD COLUMN final_start_date DATE NULL DEFAULT NULL, ADD COLUMN final_end_date DATE NULL DEFAULT NULL");
    }

    $conn->begin_transaction();

    $find = $conn->prepare('SELECT id FROM class_schedules WHERE cloud_id = ? AND user_id = ? LIMIT 1');
    $find->bind_param('ii', $parentCloudId, $userId);
    $find->execute();
    $existingSchedule = $find->get_result()->fetch_assoc();
    $find->close();

    if ($existingSchedule) {
        // Update existing schedule
        $scheduleId = (int)$existingSchedule['id'];
        $up = $conn->prepare('UPDATE class_schedules SET class_cloud_id = ?, cloud_id = ?, class_day = ?, midterm_week = ?, final_week = ?, midterm_start_date = ?, midterm_end_date = ?, final_start_date = ?, final_end_date = ? WHERE id = ?');
        $up->bind_param('iisiissssi', $parentCloudId, $parentCloudId, $classDay, $midtermWeek, $finalWeek, $mStart, $mEnd, $fStart, $fEnd, $scheduleId);
        $up->execute();
        $up->close();
    } else {
        // Insert new schedule
        $ins = $conn->prepare('INSERT INTO class_schedules (user_id, class_cloud_id, cloud_id, class_day, midterm_week, final_week, midterm_start_date, midterm_end_date, final_start_date, final_end_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->bind_param('iiisiissss', $userId, $parentCloudId, $parentCloudId, $classDay, $midtermWeek, $finalWeek, $mStart, $mEnd, $fStart, $fEnd);
        $ins->execute();
        $ins->close();

        // Create weeks only if no child clouds exist yet
        $hasChildren = $conn->prepare('SELECT id FROM clouds WHERE parent_id = ? AND user_id = ? LIMIT 1');
        $hasChildren->bind_param('ii', $parentCloudId, $userId);
        $hasChildren->execute();
        $childrenExist = (bool)$hasChildren->get_result()->fetch_assoc();
        $hasChildren->close();

        if (!$childrenExist) {
            $insert = $conn->prepare("INSERT INTO clouds (user_id, parent_id, name, cloud_type, icon, color_theme) VALUES (?, ?, ?, 'week', '📘', 'blue')");
            for ($i = 1; $i <= $finalWeek; $i++) {
                $name = $i === $midtermWeek ? 'Midterm Week' : ($i === $finalWeek ? 'Finals Week' : 'Week ' . $i);
                $insert->bind_param('iis', $userId, $parentCloudId, $name);
                $insert->execute();
            }
            $insert->close();
        }
    }

    $conn->commit();
    $conn->close();

    header('Location: ../../Main/homepage.php?cloud_id=' . $parentCloudId . '&schedule=saved');
    exit;
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    error_log('Kumo schedule generation failed: ' . $e->getMessage());
    header('Location: ../../Main/homepage.php?cloud_id=' . $parentCloudId . '&error=schedule_failed');
    exit;
}
