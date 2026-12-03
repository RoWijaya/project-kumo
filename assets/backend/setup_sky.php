<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
header('Content-Type: application/json; charset=utf-8');

function kumo_setup_response(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    kumo_setup_response(405, ['success' => false, 'error' => 'Method not allowed']);
}
if (!kumo_csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    kumo_setup_response(403, ['success' => false, 'error' => 'Your session expired. Refresh and try again.']);
}

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    kumo_setup_response(401, ['success' => false, 'error' => 'Authentication required']);
}

$data = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($data) || !isset($data['stage']) || !is_string($data['stage'])) {
    kumo_setup_response(422, ['success' => false, 'error' => 'Invalid setup payload']);
}

$stage = $data['stage'];
if ($stage === 'skip') {
    $stmt = $conn->prepare('UPDATE userdata SET setup_completed = 1 WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();
    $conn->close();
    kumo_setup_response(200, ['success' => true]);
}

$ageRange = isset($data['age_range']) && is_string($data['age_range']) ? trim($data['age_range']) : '';
$allowedStages = ['school', 'university', 'work', 'hybrid', 'other'];
if (!in_array($stage, $allowedStages, true)) {
    kumo_setup_response(422, ['success' => false, 'error' => 'Unsupported setup type']);
}

$cleanArray = static function ($arr): array {
    if (!is_array($arr)) {
        if (is_string($arr) && $arr !== '') {
            $arr = explode(',', $arr);
        } else {
            return [];
        }
    }
    return array_values(array_unique(array_filter(array_map(static function ($item): string {
        return is_string($item) ? trim($item) : '';
    }, $arr), static fn(string $item): bool => $item !== '')));
};

try {
    $conn->begin_transaction();

    // Check if user already has clouds created
    $existing = $conn->prepare('SELECT id FROM clouds WHERE user_id = ? AND parent_id IS NULL LIMIT 1');
    $existing->bind_param('i', $userId);
    $existing->execute();
    $alreadyHasClouds = (bool)$existing->get_result()->fetch_assoc();
    $existing->close();

    if ($alreadyHasClouds) {
        $done = $conn->prepare('UPDATE userdata SET setup_completed = 1 WHERE id = ?');
        $done->bind_param('i', $userId);
        $done->execute();
        $done->close();
        $conn->commit();
        $conn->close();
        kumo_setup_response(200, ['success' => true, 'already_setup' => true]);
    }

    $insertCloud = $conn->prepare('INSERT INTO clouds (user_id, parent_id, name, cloud_type, icon, color_theme) VALUES (?, ?, ?, ?, ?, ?)');

    if ($stage === 'school') {
        $institution = trim((string)($data['institution'] ?? 'High School'));
        if ($institution === '') $institution = 'School';
        $grade = trim((string)($data['grade'] ?? '10th Grade'));
        if ($grade === '') $grade = 'Current Grade';
        $curriculum = trim((string)($data['curriculum'] ?? ''));
        $subjects = $cleanArray($data['subjects'] ?? $data['items'] ?? ['Mathematics', 'Science', 'English']);
        if (empty($subjects)) $subjects = ['Classes & Subjects'];

        // Root
        $parentId = null;
        $rootName = $institution;
        $type = 'category'; $icon = '🏫'; $theme = 'blue';
        $insertCloud->bind_param('iissss', $userId, $parentId, $rootName, $type, $icon, $theme);
        $insertCloud->execute();
        $rootId = (int)$conn->insert_id;

        // Group (Grade / Curriculum)
        $groupName = $curriculum !== '' ? "$grade ($curriculum)" : $grade;
        $type = 'grade'; $icon = '📘'; $theme = 'blue';
        $insertCloud->bind_param('iissss', $userId, $rootId, $groupName, $type, $icon, $theme);
        $insertCloud->execute();
        $groupId = (int)$conn->insert_id;

        // Subjects
        $type = 'subject'; $icon = '☁️'; $theme = 'green';
        foreach ($subjects as $subj) {
            $insertCloud->bind_param('iissss', $userId, $groupId, $subj, $type, $icon, $theme);
            $insertCloud->execute();
        }
    } elseif ($stage === 'university') {
        $institution = trim((string)($data['institution'] ?? 'University'));
        if ($institution === '') $institution = 'University';
        $major = trim((string)($data['major'] ?? ''));
        $academicYear = trim((string)($data['academic_year'] ?? ''));
        $semester = trim((string)($data['semester'] ?? 'Fall Semester'));
        if ($semester === '') $semester = 'Semester';
        $classes = $cleanArray($data['classes'] ?? $data['items'] ?? ['Course 101']);
        if (empty($classes)) $classes = ['My Courses'];

        // Root
        $parentId = null;
        $rootName = $major !== '' ? "$institution — $major" : $institution;
        $type = 'category'; $icon = '🎓'; $theme = 'orange';
        $insertCloud->bind_param('iissss', $userId, $parentId, $rootName, $type, $icon, $theme);
        $insertCloud->execute();
        $rootId = (int)$conn->insert_id;

        // Group (Semester)
        $groupName = $academicYear !== '' ? "$academicYear $semester" : $semester;
        $type = 'semester'; $icon = '📅'; $theme = 'orange';
        $insertCloud->bind_param('iissss', $userId, $rootId, $groupName, $type, $icon, $theme);
        $insertCloud->execute();
        $groupId = (int)$conn->insert_id;

        $saveTerm = $conn->prepare('INSERT INTO academic_terms (user_id, cloud_id, institution, major) VALUES (?, ?, ?, ?)');
        $saveTerm->bind_param('iiss', $userId, $groupId, $institution, $major);
        $saveTerm->execute();
        $saveTerm->close();

        // Classes
        $type = 'class'; $icon = '☁️'; $theme = 'green';
        foreach ($classes as $cls) {
            $insertCloud->bind_param('iissss', $userId, $groupId, $cls, $type, $icon, $theme);
            $insertCloud->execute();
        }
    } elseif ($stage === 'work') {
        $industry = trim((string)($data['industry'] ?? ''));
        $occupation = trim((string)($data['occupation'] ?? 'Professional Work'));
        if ($occupation === '') $occupation = 'Professional Work';
        $specialization = trim((string)($data['specialization'] ?? ''));
        $responsibilities = $cleanArray($data['responsibilities'] ?? $data['items'] ?? ['Primary Projects', 'Daily Tasks']);
        if (empty($responsibilities)) $responsibilities = ['Projects'];

        // Root
        $parentId = null;
        $rootName = $industry !== '' ? "Work — $industry" : 'Work & Projects';
        $type = 'category'; $icon = '💼'; $theme = 'green';
        $insertCloud->bind_param('iissss', $userId, $parentId, $rootName, $type, $icon, $theme);
        $insertCloud->execute();
        $rootId = (int)$conn->insert_id;

        // Group
        $groupName = $specialization !== '' ? "$occupation ($specialization)" : $occupation;
        $type = 'role'; $icon = '🗂'; $theme = 'green';
        $insertCloud->bind_param('iissss', $userId, $rootId, $groupName, $type, $icon, $theme);
        $insertCloud->execute();
        $groupId = (int)$conn->insert_id;

        // Items
        $type = 'responsibility'; $icon = '☁️'; $theme = 'green';
        foreach ($responsibilities as $resp) {
            $insertCloud->bind_param('iissss', $userId, $groupId, $resp, $type, $icon, $theme);
            $insertCloud->execute();
        }
    } elseif ($stage === 'hybrid') {
        // Both studying and working
        $eduName = trim((string)($data['education_title'] ?? 'Academic Studies'));
        if ($eduName === '') $eduName = 'Academic Studies';
        $eduItems = $cleanArray($data['classes'] ?? $data['subjects'] ?? ['Courses']);

        $workName = trim((string)($data['work_title'] ?? 'Professional Career'));
        if ($workName === '') $workName = 'Professional Career';
        $workItems = $cleanArray($data['responsibilities'] ?? ['Key Deliverables']);

        // Academic Root
        $parentId = null;
        $type = 'category'; $icon = '🎓'; $theme = 'blue';
        $insertCloud->bind_param('iissss', $userId, $parentId, $eduName, $type, $icon, $theme);
        $insertCloud->execute();
        $eduRootId = (int)$conn->insert_id;

        $type = 'class'; $icon = '☁️'; $theme = 'green';
        foreach ($eduItems as $item) {
            $insertCloud->bind_param('iissss', $userId, $eduRootId, $item, $type, $icon, $theme);
            $insertCloud->execute();
        }

        // Work Root
        $parentId = null;
        $type = 'category'; $icon = '💼'; $theme = 'green';
        $insertCloud->bind_param('iissss', $userId, $parentId, $workName, $type, $icon, $theme);
        $insertCloud->execute();
        $workRootId = (int)$conn->insert_id;

        $type = 'responsibility'; $icon = '☁️'; $theme = 'green';
        foreach ($workItems as $item) {
            $insertCloud->bind_param('iissss', $userId, $workRootId, $item, $type, $icon, $theme);
            $insertCloud->execute();
        }
    } else { // 'other'
        $customTitle = trim((string)($data['custom_title'] ?? 'Personal Focus'));
        if ($customTitle === '') $customTitle = 'Personal Focus';
        $items = $cleanArray($data['items'] ?? ['Personal Projects', 'Ideas']);

        $parentId = null;
        $type = 'category'; $icon = '✦'; $theme = 'purple';
        $insertCloud->bind_param('iissss', $userId, $parentId, $customTitle, $type, $icon, $theme);
        $insertCloud->execute();
        $rootId = (int)$conn->insert_id;

        $type = 'item'; $icon = '☁️'; $theme = 'green';
        foreach ($items as $item) {
            $insertCloud->bind_param('iissss', $userId, $rootId, $item, $type, $icon, $theme);
            $insertCloud->execute();
        }
    }

    $insertCloud->close();

    $done = $conn->prepare('UPDATE userdata SET setup_completed = 1 WHERE id = ?');
    $done->bind_param('i', $userId);
    $done->execute();
    $done->close();

    $conn->commit();
    $conn->close();

    kumo_setup_response(200, ['success' => true]);
} catch (Throwable $e) {
    $conn->rollback();
    $conn->close();
    error_log('Kumo onboarding setup failed: ' . $e->getMessage());
    kumo_setup_response(500, ['success' => false, 'error' => 'Kumo could not finish setup. Please try again.']);
}
