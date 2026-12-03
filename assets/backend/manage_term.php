<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !kumo_csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code($_SERVER['REQUEST_METHOD'] === 'POST' ? 403 : 405);
    exit('Invalid request. Refresh the page and try again.');
}

$userId = (int)$_SESSION['user_id'];
$action = (string)($_POST['action'] ?? 'add_term');
$termName = trim((string)($_POST['term_name'] ?? ''));
$institution = trim((string)($_POST['institution'] ?? ''));
$major = trim((string)($_POST['major'] ?? ''));
$rootId = filter_var($_POST['root_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$subjects = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string)($_POST['subjects'] ?? '')) ?: []))));
$categories = array_values(array_intersect(['Notes', 'Assignments', 'Projects', 'Exam Prep'], (array)($_POST['categories'] ?? [])));
$date = static function (string $key): ?string {
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '') return null;
    $parsed = DateTime::createFromFormat('!Y-m-d', $value);
    return $parsed && $parsed->format('Y-m-d') === $value ? $value : false;
};
$start = $date('start_date'); $end = $date('end_date');
$midStart = $date('midterm_start_date'); $midEnd = $date('midterm_end_date');
$finalStart = $date('final_start_date'); $finalEnd = $date('final_end_date');
$validRange = static fn($a, $b): bool => $a !== false && $b !== false && (!$a || !$b || $a <= $b);
$error = static function (string $code): never {
    header('Location: ../../Main/homepage.php?academic_error=' . rawurlencode($code));
    exit;
};

if (!in_array($action, ['add_term', 'update_term', 'auto_organize'], true)
    || $termName === '' || mb_strlen($termName) > 100
    || !$validRange($start, $end) || !$validRange($midStart, $midEnd) || !$validRange($finalStart, $finalEnd)
    || count($subjects) > 20 || array_filter($subjects, static fn($s) => mb_strlen($s) > 100)
    || ($action === 'auto_organize' && (!$subjects || !$categories || $institution === '' || $major === ''))) {
    $error('invalid');
}
foreach ([[$midStart, $midEnd], [$finalStart, $finalEnd]] as [$examStart, $examEnd]) {
    if ($examStart && $start && $examStart < $start) $error('date_range');
    if ($examEnd && $end && $examEnd > $end) $error('date_range');
}

try {
    $conn->begin_transaction();
    $root = null;
    if ($rootId > 0) {
        $findRoot = $conn->prepare("SELECT id, name FROM clouds WHERE id = ? AND user_id = ? AND parent_id IS NULL LIMIT 1");
        $findRoot->bind_param('ii', $rootId, $userId); $findRoot->execute();
        $root = $findRoot->get_result()->fetch_assoc(); $findRoot->close();
        if (!$root) throw new DomainException('invalid_root');
    } elseif ($action === 'auto_organize' || $action === 'add_term') {
        $rootName = $institution !== '' ? $institution . ($major !== '' ? ' — ' . $major : '') : 'Academic Studies';
        $type = 'category'; $icon = '🎓'; $theme = 'green'; $parent = null;
        $createRoot = $conn->prepare('INSERT INTO clouds (user_id,parent_id,name,cloud_type,icon,color_theme) VALUES (?,?,?,?,?,?)');
        $createRoot->bind_param('iissss', $userId, $parent, $rootName, $type, $icon, $theme); $createRoot->execute();
        $root = ['id' => (int)$conn->insert_id, 'name' => $rootName]; $createRoot->close();
    }

    if ($action === 'update_term') {
        $termId = filter_var($_POST['term_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$termId) throw new DomainException('invalid');
        $findTerm = $conn->prepare('SELECT cloud_id FROM academic_terms WHERE id=? AND user_id=? LIMIT 1');
        $findTerm->bind_param('ii', $termId, $userId); $findTerm->execute();
        $termCloudId = (int)($findTerm->get_result()->fetch_assoc()['cloud_id'] ?? 0); $findTerm->close();
        if (!$termCloudId) throw new DomainException('invalid');
        $update = $conn->prepare('UPDATE academic_terms t INNER JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id SET c.name=?, t.start_date=?, t.end_date=?, t.midterm_start_date=?, t.midterm_end_date=?, t.final_start_date=?, t.final_end_date=?, t.institution=?, t.major=? WHERE t.id=? AND t.user_id=?');
        $update->bind_param('sssssssssii', $termName, $start, $end, $midStart, $midEnd, $finalStart, $finalEnd, $institution, $major, $termId, $userId);
        $update->execute();
        if ($update->affected_rows === 0) {
            $check = $conn->prepare('SELECT id FROM academic_terms WHERE id=? AND user_id=?');
            $check->bind_param('ii', $termId, $userId); $check->execute();
            $exists = (bool)$check->get_result()->fetch_assoc(); $check->close();
            if (!$exists) throw new DomainException('invalid');
        }
        $update->close();
    } else {
        $parentId = (int)$root['id'];
        $existingTermStmt = $conn->prepare("SELECT t.cloud_id FROM academic_terms t INNER JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id WHERE t.user_id=? AND c.parent_id=? AND c.cloud_type='semester' AND c.name=? LIMIT 1");
        $existingTermStmt->bind_param('iis', $userId, $parentId, $termName); $existingTermStmt->execute();
        $termCloudId = (int)($existingTermStmt->get_result()->fetch_assoc()['cloud_id'] ?? 0); $existingTermStmt->close();
        if ($termCloudId && $action === 'add_term') throw new DomainException('duplicate');
        if (!$termCloudId) {
            $type = 'semester'; $icon = '📅'; $theme = 'sage';
            $createTerm = $conn->prepare('INSERT INTO clouds (user_id,parent_id,name,cloud_type,icon,color_theme) VALUES (?,?,?,?,?,?)');
            $createTerm->bind_param('iissss', $userId, $parentId, $termName, $type, $icon, $theme); $createTerm->execute();
            $termCloudId = (int)$conn->insert_id; $createTerm->close();
            $saveTerm = $conn->prepare('INSERT INTO academic_terms (user_id,cloud_id,start_date,end_date,midterm_start_date,midterm_end_date,final_start_date,final_end_date,institution,major) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $saveTerm->bind_param('iissssssss', $userId, $termCloudId, $start, $end, $midStart, $midEnd, $finalStart, $finalEnd, $institution, $major);
            $saveTerm->execute(); $saveTerm->close();
        } else {
            $updateTerm = $conn->prepare('UPDATE academic_terms SET start_date=?,end_date=?,midterm_start_date=?,midterm_end_date=?,final_start_date=?,final_end_date=?,institution=?,major=? WHERE cloud_id=? AND user_id=?');
            $updateTerm->bind_param('ssssssssii', $start, $end, $midStart, $midEnd, $finalStart, $finalEnd, $institution, $major, $termCloudId, $userId);
            $updateTerm->execute(); $updateTerm->close();
        }

        if ($action === 'auto_organize') {
            $createClass = $conn->prepare("INSERT INTO clouds (user_id,parent_id,name,cloud_type,icon,color_theme) VALUES (?,?,?,'class','☁️','green')");
            $createCategory = $conn->prepare("INSERT INTO clouds (user_id,parent_id,name,cloud_type,icon,color_theme) VALUES (?,?,?,'category','▤','sage')");
            $findClass = $conn->prepare("SELECT id FROM clouds WHERE user_id=? AND parent_id=? AND name=? AND cloud_type='class' LIMIT 1");
            $findCategory = $conn->prepare("SELECT id FROM clouds WHERE user_id=? AND parent_id=? AND name=? AND cloud_type='category' LIMIT 1");
            foreach ($subjects as $subject) {
                if ($subject === '') continue;
                $findClass->bind_param('iis', $userId, $termCloudId, $subject); $findClass->execute();
                $classId = (int)($findClass->get_result()->fetch_assoc()['id'] ?? 0);
                if (!$classId) { $createClass->bind_param('iis', $userId, $termCloudId, $subject); $createClass->execute(); $classId = (int)$conn->insert_id; }
                foreach ($categories as $category) {
                    $findCategory->bind_param('iis', $userId, $classId, $category); $findCategory->execute();
                    if (!$findCategory->get_result()->fetch_assoc()) { $createCategory->bind_param('iis', $userId, $classId, $category); $createCategory->execute(); }
                }
            }
            $createClass->close(); $createCategory->close(); $findClass->close(); $findCategory->close();
        }
    }

    $conn->commit();
    $conn->close();
    header('Location: ../../Main/homepage.php?cloud_id=' . ($termCloudId ?: (int)$root['id']) . '&academic=' . ($action === 'auto_organize' ? 'organized' : 'saved'));
    exit;
} catch (DomainException $e) {
    $conn->rollback(); $conn->close(); $error($e->getMessage() === 'invalid_root' ? 'root' : ($e->getMessage() === 'duplicate' ? 'duplicate' : 'invalid'));
} catch (Throwable $e) {
    $conn->rollback(); $conn->close();
    error_log('Kumo academic term save failed: ' . $e->getMessage());
    $error('save');
}
