<?php
declare(strict_types=1);
require_once __DIR__ . '/../assets/backend/auth.php';

$userId = (int)$_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(404);
    exit('Cloud unavailable.');
}
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && !kumo_csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Refresh this page and try again.');
}
if ($isPost) $conn->begin_transaction();
$cloud = $conn->execute_query(
    'SELECT name,parent_id,color_theme FROM clouds WHERE id=? AND user_id=?' . ($isPost ? ' FOR UPDATE' : ''),
    [$id, $userId]
)->fetch_assoc();
if (!$cloud) {
    if ($isPost) $conn->rollback();
    http_response_code(404);
    exit('Cloud unavailable.');
}
// Check all dependents before allowing removal. The Cloud row lock prevents a
// concurrent foreign-key insert from landing between this check and deletion.
$counts = $conn->execute_query(
    'SELECT (SELECT COUNT(*) FROM clouds WHERE parent_id=?) AS spaces,
            (SELECT COUNT(*) FROM notes WHERE cloud_id=?) AS notes,
            (SELECT COUNT(*) FROM tasks WHERE cloud_id=?) AS tasks,
            (SELECT COUNT(*) FROM academic_terms WHERE cloud_id=?) AS terms,
            (SELECT COUNT(*) FROM class_schedules WHERE cloud_id=? OR class_cloud_id=?) AS schedules',
    array_fill(0, 6, $id)
)->fetch_assoc();
$occupied = array_sum($counts) > 0;
$colors = ['green' => 'Sage', 'blue' => 'Sky', 'orange' => 'Apricot', 'purple' => 'Lavender'];
$error = '';
if ($isPost) {
    $action = $_POST['action'] ?? '';
    if ($action === 'rename') {
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $color = $_POST['color_theme'] ?? $cloud['color_theme'];
        if ($name === '' || mb_strlen($name) > 100 || preg_match('/[[:cntrl:]]/', $name)) {
            $error = 'Enter a name between 1 and 100 characters.';
        } elseif (!is_string($color) || ($color !== $cloud['color_theme'] && !isset($colors[$color]))) {
            $error = 'Choose one of the available Cloud colors.';
        } else {
            $conn->execute_query('UPDATE clouds SET name=?,color_theme=? WHERE id=? AND user_id=?', [$name, $color, $id, $userId]);
        }
    } elseif ($action === 'delete' && !$occupied && ($_POST['confirm'] ?? '') === 'yes') {
        $conn->execute_query('DELETE FROM clouds WHERE id=? AND user_id=?', [$id, $userId]);
    } else {
        $error = $occupied ? 'Only an empty Cloud can be deleted.' : 'Confirm deletion before continuing.';
    }
    if ($error === '') {
        $conn->commit();
        $target = $action === 'rename' ? $id : (int)$cloud['parent_id'];
        header('Location: homepage.php' . ($target ? '?cloud_id=' . $target : ''), true, 303);
        exit;
    }
    $conn->rollback();
    http_response_code(422);
}
function cloudEscape(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$csrf = cloudEscape($_SESSION['csrf_token']);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Cloud · Kumo</title><script src="../assets/JS/theme.js"></script>
<link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/sharing.css"></head>
<body><main class="sharing">
<a href="homepage.php?cloud_id=<?= $id ?>">← <?= cloudEscape($cloud['name']) ?></a>
<h1>Manage Cloud</h1>
<?php if ($error): ?><p role="alert"><?= cloudEscape($error) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<label>Cloud name<input name="name" maxlength="100" required value="<?= cloudEscape($cloud['name']) ?>"></label>
<label>Cloud color<select name="color_theme">
<?php if (!isset($colors[$cloud['color_theme']])): ?><option selected value="<?= cloudEscape($cloud['color_theme']) ?>">Current color</option><?php endif; ?>
<?php foreach ($colors as $value => $label): ?><option value="<?= $value ?>" <?= $value === $cloud['color_theme'] ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
</select></label>
<button name="action" value="rename">Save changes</button></form>
<section><h2>Delete this Cloud</h2>
<?php if ($occupied): ?>
<p>This Cloud contains <?= (int)$counts['spaces'] ?> nested Clouds, <?= (int)$counts['notes'] ?> notes, <?= (int)$counts['tasks'] ?> tasks, and <?= (int)$counts['schedules'] + (int)$counts['terms'] ?> academic records. Only empty Clouds can be deleted.</p>
<?php else: ?><p>This Cloud is empty. Deleting it is permanent.</p>
<form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>">
<label><span><input type="checkbox" name="confirm" value="yes" required> Delete <?= cloudEscape($cloud['name']) ?></span></label>
<button name="action" value="delete">Delete Cloud</button></form><?php endif; ?></section>
</main></body></html>
