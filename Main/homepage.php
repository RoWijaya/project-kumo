<?php
require_once __DIR__ . '/../assets/backend/auth.php';
require_once __DIR__ . '/../assets/backend/db.php';

if (!function_exists('kumo_initial_char')) {
    function kumo_initial_char(string $value): string {
        if ($value === '') return 'K';
        if (function_exists('mb_substr') && function_exists('mb_strtoupper')) return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8');
        return strtoupper(substr($value, 0, 1));
    }
}

$userId = (int)$_SESSION['user_id'];

// Resolve the signed-in account only by its stable primary key. A cached username
// or a request-supplied email must never decide which profile is displayed.
$userColumns = [];
try {
    $columnsResult = $conn->query("SHOW COLUMNS FROM userdata");
    while ($column = $columnsResult->fetch_assoc()) $userColumns[(string)$column['Field']] = true;
    $columnsResult->free();
} catch (Throwable $columnError) {
    error_log('Kumo could not inspect available profile fields.');
}
$userSelect = ['username', 'email'];
foreach (['full_name', 'avatar_path', 'created_at', 'setup_completed', 'tour_completed', 'email_verified_at'] as $optionalColumn) {
    if (isset($userColumns[$optionalColumn])) $userSelect[] = $optionalColumn;
}
$stmt = $conn->prepare('SELECT ' . implode(', ', $userSelect) . ' FROM userdata WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
if (!$user) {
    $_SESSION = [];
    session_regenerate_id(true);
    header('Location: ../auth/login.html?error=session_expired');
    exit;
}
$displayName = trim((string)($user['full_name'] ?? ''));
if ($displayName === '') $displayName = trim((string)($user['username'] ?? ''));
if ($displayName === '') $displayName = 'there';
$hourOfDay = (int)date('G');
$greeting = $hourOfDay < 12 ? 'Good morning' : ($hourOfDay < 18 ? 'Good afternoon' : 'Good evening');
$_SESSION['display_name'] = $displayName;
$isFirstTimeUser = (int)($user['setup_completed'] ?? 1) === 0;
$tourNeeded = (int)($user['tour_completed'] ?? 0) === 0 && !$isFirstTimeUser;

$avatarPath = (string)($user['avatar_path'] ?? '');
if (!preg_match('~^assets/uploads/avatars/[a-f0-9]{40}\.(?:jpg|png|webp)$~', $avatarPath)) $avatarPath = '';
$avatarUrl = $avatarPath !== '' ? '../' . $avatarPath : '';

$preferences = [
    'theme' => 'light', 'accent_color' => 'sage', 'density' => 'comfortable',
    'reduce_motion' => 0, 'show_clouds' => 1, 'show_upcoming' => 1,
    'show_recent_activity' => 1, 'show_progress' => 1,
    'first_section' => 'clouds',
];
try {
    $prefStmt = $conn->prepare('SELECT theme, accent_color, density, reduce_motion, show_clouds, show_upcoming, show_recent_activity, show_progress, first_section FROM user_preferences WHERE user_id = ? LIMIT 1');
    $prefStmt->bind_param('i', $userId);
    $prefStmt->execute();
    $storedPreferences = $prefStmt->get_result()->fetch_assoc();
    $prefStmt->close();
    if (is_array($storedPreferences)) $preferences = array_merge($preferences, $storedPreferences);
} catch (Throwable $preferencesNotMigrated) {
    // The dashboard remains usable with safe defaults until the additive preferences migration is applied.
}
$widgetInstances = [];
try {
    $widgetStmt = $conn->prepare('SELECT instance_id, widget_type, is_visible, display_order, size, config FROM dashboard_widgets WHERE user_id=? ORDER BY display_order, created_at');
    $widgetStmt->bind_param('i', $userId); $widgetStmt->execute(); $widgetResult = $widgetStmt->get_result();
    while ($widget = $widgetResult->fetch_assoc()) { $widget['config'] = json_decode((string)$widget['config'], true) ?: []; $widgetInstances[] = $widget; }
    $widgetStmt->close();
} catch (Throwable $widgetsNotMigrated) { }
$visibleWidgetTypes = array_values(array_unique(array_column(array_filter($widgetInstances, static fn($widget) => (int)$widget['is_visible'] === 1), 'widget_type')));
$allowedThemes = ['light', 'dark', 'system'];
if (!in_array((string)$preferences['theme'], $allowedThemes, true)) $preferences['theme'] = 'light';
$allowedAccents = ['sage', 'forest', 'ocean', 'lavender'];
if (!in_array((string)$preferences['accent_color'], $allowedAccents, true)) $preferences['accent_color'] = 'sage';
$preferences['reduce_motion'] = (int)$preferences['reduce_motion'] === 1 ? 1 : 0;
foreach (['show_clouds', 'show_upcoming', 'show_recent_activity', 'show_progress'] as $flag) {
    $preferences[$flag] = (int)$preferences[$flag] === 1 ? 1 : 0;
}

$currentCloudId = isset($_GET['cloud_id']) ? (int)$_GET['cloud_id'] : null;
$currentCloudName = "Your Clouds";
$currentCloudType = '';
$parentCloudId = null;

if ($currentCloudId) {
    $infoStmt = $conn->prepare("SELECT name, parent_id, cloud_type FROM clouds WHERE id = ? AND user_id = ?");
    $infoStmt->bind_param("ii", $currentCloudId, $userId);
    $infoStmt->execute();
    $infoResult = $infoStmt->get_result();
    if ($cloudInfo = $infoResult->fetch_assoc()) {
        $currentCloudName = $cloudInfo['name'];
        $currentCloudType = (string)$cloudInfo['cloud_type'];
        $parentCloudId = $cloudInfo['parent_id'];
    } else {
        $infoStmt->close();
        header('Location: homepage.php?error=cloud_not_found');
        exit;
    }
    $infoStmt->close();
}

if ($currentCloudId) {
    $gridStmt = $conn->prepare("SELECT id, name, cloud_type, color_theme, updated_at FROM clouds WHERE user_id = ? AND parent_id = ? ORDER BY updated_at DESC, id DESC");
    $gridStmt->bind_param("ii", $userId, $currentCloudId);
} else {
    $gridStmt = $conn->prepare("SELECT id, name, cloud_type, color_theme, updated_at FROM clouds WHERE user_id = ? AND parent_id IS NULL ORDER BY updated_at DESC, id DESC");
    $gridStmt->bind_param("i", $userId);
}
$gridStmt->execute();
$gridResult = $gridStmt->get_result();
$displayClouds = [];
while ($row = $gridResult->fetch_assoc()) {
    $displayClouds[] = $row;
}
$gridStmt->close();

$allCloudsStmt = $conn->prepare("SELECT id, name, parent_id, cloud_type, updated_at FROM clouds WHERE user_id = ? ORDER BY id ASC");
$allCloudsStmt->bind_param("i", $userId);
$allCloudsStmt->execute();
$allCloudsResult = $allCloudsStmt->get_result();
$allUserClouds = [];
while ($row = $allCloudsResult->fetch_assoc()) {
    $allUserClouds[] = $row;
}

$taskFilter = (string)($_GET['task_filter'] ?? 'open');
if (!in_array($taskFilter, ['open', 'completed', 'all'], true)) $taskFilter = 'open';
$taskSort = (string)($_GET['task_sort'] ?? 'due');
if (!in_array($taskSort, ['due', 'priority'], true)) $taskSort = 'due';
$taskOrderSql = $taskSort === 'priority'
    ? "FIELD(priority, 'high', 'medium', 'low'), (due_date IS NULL), due_date ASC, id DESC"
    : 'is_completed ASC, (due_date IS NULL), due_date ASC, FIELD(priority, \'high\', \'medium\', \'low\'), id DESC';
$taskStatusSql = $taskFilter === 'open' ? ' AND is_completed = 0' : ($taskFilter === 'completed' ? ' AND is_completed = 1' : '');
$tasksStmt = $conn->prepare("SELECT id, title, description, due_date, priority, category, is_completed FROM tasks WHERE user_id = ? AND cloud_id = ?" . $taskStatusSql . " ORDER BY " . $taskOrderSql);
$tasksStmt->bind_param("ii", $userId, $currentCloudId);
$tasksStmt->execute();
$tasksResult = $tasksStmt->get_result();
$currentTasks = [];
while ($row = $tasksResult->fetch_assoc()) {
    $currentTasks[] = $row;
}
$tasksStmt->close();

$noteQuery = is_string($_GET['note_query'] ?? null) ? mb_substr(trim($_GET['note_query']), 0, 200) : '';
$noteStmt = $conn->prepare("SELECT id, title, last_updated FROM notes WHERE user_id = ? AND cloud_id = ? AND LOCATE(?, title) > 0 ORDER BY last_updated DESC, id DESC");
$noteStmt->bind_param("iis", $userId, $currentCloudId, $noteQuery);
$noteStmt->execute();
$noteResult = $noteStmt->get_result();
$currentCloudNotes = [];
while ($row = $noteResult->fetch_assoc()) $currentCloudNotes[] = $row;
$noteStmt->close();
$allCloudsStmt->close();

$currentDepth = 0;
$tempPId = $parentCloudId;
while ($tempPId) {
    $currentDepth++;
    $nextPId = null;
    foreach ($allUserClouds as $c) {
        if ($c['id'] == $tempPId) {
            $nextPId = $c['parent_id'];
            break;
        }
    }
    $tempPId = $nextPId;
}

$academicTerms = [];
try {
    $termStmt = $conn->prepare('SELECT t.id AS term_id, t.cloud_id, c.name AS term_name, t.start_date, t.end_date, t.midterm_start_date, t.midterm_end_date, t.final_start_date, t.final_end_date, t.institution, t.major, (SELECT COUNT(*) FROM clouds cls WHERE cls.parent_id=t.cloud_id AND cls.user_id=t.user_id AND cls.cloud_type="class") AS class_count FROM academic_terms t INNER JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id WHERE t.user_id=? ORDER BY (t.start_date IS NULL), t.start_date DESC, t.id DESC');
    $termStmt->bind_param('i', $userId); $termStmt->execute();
    $termResult = $termStmt->get_result();
    while ($termRow = $termResult->fetch_assoc()) $academicTerms[] = $termRow;
    $termStmt->close();
} catch (Throwable $termsNotMigrated) {
    error_log('Kumo academic terms are unavailable until the additive migration is applied.');
}

// Check if current cloud has a class schedule
$currentCloudSchedule = null;
if ($currentCloudId) {
    try {
        $csStmt = $conn->prepare("SELECT id, class_day, midterm_week, final_week, midterm_start_date, midterm_end_date, final_start_date, final_end_date FROM class_schedules WHERE cloud_id = ? AND user_id = ? LIMIT 1");
        if ($csStmt) {
            $csStmt->bind_param("ii", $currentCloudId, $userId);
            $csStmt->execute();
            $currentCloudSchedule = $csStmt->get_result()->fetch_assoc();
            $csStmt->close();
        }
    } catch (Throwable $e) {
        // Table or columns may be dynamically upgraded
    }
}

$currentAcademicTerm = null;
if ($currentCloudId) {
    $ancestorId = $currentCloudId;
    for ($depth = 0; $depth < 12 && $ancestorId; $depth++) {
        $ancestorCloud = null;
        foreach ($allUserClouds as $cloudRow) {
            if ((int)$cloudRow['id'] === (int)$ancestorId) { $ancestorCloud = $cloudRow; break; }
        }
        if (!$ancestorCloud) break;
        if ((string)$ancestorCloud['cloud_type'] === 'semester') {
            try {
                $termCalendarStmt = $conn->prepare('SELECT t.*, c.name AS term_name FROM academic_terms t INNER JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id WHERE t.cloud_id=? AND t.user_id=? LIMIT 1');
                $termCalendarStmt->bind_param('ii', $ancestorId, $userId); $termCalendarStmt->execute();
                $currentAcademicTerm = $termCalendarStmt->get_result()->fetch_assoc() ?: null; $termCalendarStmt->close();
            } catch (Throwable $termCalendarNotMigrated) { }
            break;
        }
        $ancestorId = $ancestorCloud['parent_id'] === null ? null : (int)$ancestorCloud['parent_id'];
    }
}

// Summary and upcoming items are derived exclusively from this user's records.
$totalClouds = 0;
$pendingTasks = 0;
$totalTasks = 0;
$recentClouds = [];
$recentNotes = [];
$upcomingTasks = [];
$overdueTasks = [];
$taskPreview = [];
$taskProgress = 0;
$dashboardDataFailed = false;
try {
    $countStmt = $conn->prepare('SELECT COUNT(*) AS n FROM clouds WHERE user_id = ?');
    $countStmt->bind_param('i', $userId); $countStmt->execute();
    $totalClouds = (int)($countStmt->get_result()->fetch_assoc()['n'] ?? 0); $countStmt->close();
    $countStmt = $conn->prepare('SELECT COUNT(*) AS n FROM tasks WHERE user_id = ? AND is_completed = 0');
    $countStmt->bind_param('i', $userId); $countStmt->execute();
    $pendingTasks = (int)($countStmt->get_result()->fetch_assoc()['n'] ?? 0); $countStmt->close();
    $taskCountStmt = $conn->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_completed = 1), 0) AS completed FROM tasks WHERE user_id = ?');
    $taskCountStmt->bind_param('i', $userId); $taskCountStmt->execute();
    $taskCounts = $taskCountStmt->get_result()->fetch_assoc() ?: ['total' => 0, 'completed' => 0];
    $taskCountStmt->close();
    $totalTasks = (int)$taskCounts['total'];
    $taskProgress = (int)$taskCounts['total'] > 0 ? (int)round(((int)$taskCounts['completed'] / (int)$taskCounts['total']) * 100) : 0;
    $recentStmt = $conn->prepare('SELECT id, name, cloud_type, updated_at FROM clouds WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 4');
    $recentStmt->bind_param('i', $userId); $recentStmt->execute();
    $recentResult = $recentStmt->get_result();
    while ($recent = $recentResult->fetch_assoc()) $recentClouds[] = $recent;
    $recentStmt->close();
    $upcomingStmt = $conn->prepare('SELECT t.id, t.title, t.due_date, c.name AS cloud_name FROM tasks t INNER JOIN clouds c ON c.id = t.cloud_id AND c.user_id = t.user_id WHERE t.user_id = ? AND t.is_completed = 0 AND t.due_date >= CURDATE() ORDER BY t.due_date ASC, t.id ASC LIMIT 4');
    $upcomingStmt->bind_param('i', $userId); $upcomingStmt->execute();
    $upcomingResult = $upcomingStmt->get_result();
    while ($upcoming = $upcomingResult->fetch_assoc()) $upcomingTasks[] = $upcoming;
    $upcomingStmt->close();
    $overdueStmt = $conn->prepare('SELECT t.id, t.title, t.due_date, t.priority, c.id AS cloud_id, c.name AS cloud_name FROM tasks t INNER JOIN clouds c ON c.id = t.cloud_id AND c.user_id = t.user_id WHERE t.user_id = ? AND t.is_completed = 0 AND t.due_date < CURDATE() ORDER BY t.due_date ASC, FIELD(t.priority, \'high\', \'medium\', \'low\') LIMIT 3');
    $overdueStmt->bind_param('i', $userId); $overdueStmt->execute();
    $overdueResult = $overdueStmt->get_result();
    while ($overdue = $overdueResult->fetch_assoc()) $overdueTasks[] = $overdue;
    $overdueStmt->close();
    $previewStmt = $conn->prepare('SELECT t.id, t.title, t.due_date, t.is_completed, t.priority, c.id AS cloud_id, c.name AS cloud_name FROM tasks t INNER JOIN clouds c ON c.id = t.cloud_id AND c.user_id = t.user_id WHERE t.user_id = ? AND t.is_completed = 0 ORDER BY (t.due_date IS NULL), t.due_date ASC, FIELD(t.priority, \'high\', \'medium\', \'low\'), t.id DESC LIMIT 3');
    $previewStmt->bind_param('i', $userId); $previewStmt->execute();
    $previewResult = $previewStmt->get_result();
    while ($task = $previewResult->fetch_assoc()) $taskPreview[] = $task;
    $previewStmt->close();
    $recentNotesStmt = $conn->prepare("SELECT n.id AS note_id, n.cloud_id, n.title, n.last_updated, c.name AS cloud_name, LEFT(REPLACE(REPLACE(n.content, '<', ' '), '>', ' '), 180) AS note_preview FROM notes n INNER JOIN clouds c ON c.id = n.cloud_id AND c.user_id = n.user_id WHERE n.user_id = ? AND n.content <> '' ORDER BY n.last_updated DESC, n.id DESC LIMIT 3");
    $recentNotesStmt->bind_param('i', $userId); $recentNotesStmt->execute();
    $recentNotesResult = $recentNotesStmt->get_result();
    while ($note = $recentNotesResult->fetch_assoc()) $recentNotes[] = $note;
    $recentNotesStmt->close();
} catch (Throwable $dashboardDataError) {
    $dashboardDataFailed = true;
    error_log('Kumo dashboard summary query failed: ' . $dashboardDataError->getMessage());
}

if (!function_exists('renderCloudTree')) {
    function renderCloudTree($clouds, $parentId = null, $currentCloudId = null, $level = 0) {
        $html = '';
        foreach ($clouds as $cloud) {
            if ($cloud['parent_id'] == $parentId) {
                $hasChildren = false;
                foreach ($clouds as $c) {
                    if ($c['parent_id'] == $cloud['id']) {
                        $hasChildren = true;
                        break;
                    }
                }

                $pad = 1 + ($level * 1.5); 
                $isActive = ($currentCloudId == $cloud['id']) ? 'active' : '';

                if ($hasChildren) {
                    $html .= '<details class="cloud-folder" data-cloud-id="' . $cloud['id'] . '">'; 
                    $html .= '<summary class="nav-link ' . $isActive . '" style="padding-left: ' . $pad . 'rem; cursor: pointer;">';
                    $html .= '<span class="icon material-symbols-outlined" aria-hidden="true">cloud</span> <span style="flex: 1;">' . htmlspecialchars($cloud['name']) . '</span>';
                    $html .= '</summary>';
                    $html .= '<div class="folder-content">';
                    $html .= renderCloudTree($clouds, $cloud['id'], $currentCloudId, $level + 1);
                    $html .= '</div>';
                    $html .= '</details>';
                } else {
                    $html .= '<a href="homepage.php?cloud_id=' . $cloud['id'] . '" class="nav-link ' . $isActive . '" style="padding-left: ' . $pad . 'rem;">';
                    $html .= '<span class="icon material-symbols-outlined" aria-hidden="true">cloud</span> <span style="flex: 1;">' . htmlspecialchars($cloud['name']) . '</span>';
                    $html .= '</a>';
                }
            }
        }
        return $html;
    }
}

$conn->close();
?>

<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="../assets/icons/kumo_fluffy_cloud_icon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="current-cloud-id" content="<?= (int)($currentCloudId ?? 0) ?>" />
    <meta name="kumo-theme" content="<?= htmlspecialchars((string)$preferences['theme'], ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="kumo-accent" content="<?= htmlspecialchars((string)$preferences['accent_color'], ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="kumo-density" content="<?= htmlspecialchars((string)$preferences['density'], ENT_QUOTES, 'UTF-8') ?>" />
    <meta name="kumo-reduce-motion" content="<?= (int)$preferences['reduce_motion'] ?>" />
    <title>Kumo</title>
    <script src="../assets/JS/theme.js?v=20261029-v4"></script>
    <link rel="stylesheet" href="../assets/css/main.css?v=20261108-v14" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" />

  </head>

  <body>
    <div class="app sidebar-open" id="kumo-app">
      <button class="sidebar-peek" id="sidebar-peek" type="button" aria-label="Collapse navigation" aria-expanded="true" title="Collapse navigation">
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
      </button>
      <aside class="sidebar" id="kumo-sidebar" aria-label="Main navigation">
        <a href="homepage.php" class="sidebar-brand">
          <img src="../assets/icons/kumo_fluffy_cloud_symbol.svg" alt="" class="sidebar-brand-icon" aria-hidden="true" />
          <span class="kumo-logo">Kumo</span>
        </a>

        <nav class="nav">
          <a href="homepage.php" class="nav-link <?= !$currentCloudId ? 'active' : '' ?>">
            <span class="icon material-symbols-outlined" aria-hidden="true">home</span>
            <span style="flex: 1;">Home</span>
          </a>

          <a href="calendar.php" class="nav-link"><span class="icon material-symbols-outlined" aria-hidden="true">calendar_month</span>Calendar</a>
          <a href="#search-input" class="nav-link" id="sidebar-search">
            <span class="icon material-symbols-outlined" aria-hidden="true">search</span>
            <span style="flex: 1;">Search</span>
          </a>

          <div class="divider"></div>

          <div class="section-title">
            <span class="icon material-symbols-outlined" aria-hidden="true">cloud</span>
            CLOUDS
          </div>

          <div id="cloud-tree">
            <?= renderCloudTree($allUserClouds, null, $currentCloudId, 0) ?>
          </div>

          <button class="create-cloud-btn" id="create-cloud-sidebar">
            + Create Cloud
          </button>

          <div class="divider"></div>

          <div class="section-title">
            <span class="icon material-symbols-outlined" aria-hidden="true">groups</span>
            COMMUNITY
          </div>

          <a class="nav-link" href="shared_notes.php"><span class="icon material-symbols-outlined" aria-hidden="true">group</span>Shared notes</a>
          <button type="button" class="nav-link atmosphere-trigger" id="join-atmosphere-trigger">
            <span class="icon material-symbols-outlined" aria-hidden="true">public</span><span style="flex:1">Join an Atmosphere</span><small class="coming-soon-pill">Soon</small>
          </button>
        </nav>

        <div class="user-area">
          <button class="user" id="profile-menu-button" type="button" title="Open profile and settings">
            <?php if ($avatarUrl !== ''): ?><img class="avatar avatar-image" src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" /><?php else: ?><span class="avatar avatar-fallback" aria-hidden="true"><?= htmlspecialchars(kumo_initial_char($displayName), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
            <span class="user-display-name"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></span>
          </button>
          <button class="settings" type="button" aria-label="Open settings" title="Settings">⚙</button>
          <form class="logout-form" action="../assets/backend/logout.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
            <button type="submit" class="logout-button"><span aria-hidden="true">↗</span> Log out</button>
          </form>
        </div>
      </aside>

      <main class="main <?= !$currentCloudId ? 'dashboard-home' : 'cloud-view' ?><?= $dashboardDataFailed ? ' has-dashboard-error' : '' ?>" data-first-section="<?= htmlspecialchars((string)($preferences['first_section'] ?? 'clouds'), ENT_QUOTES, 'UTF-8') ?>">
        <div class="search">
          <div class="search-field">
            <input type="search" placeholder="Search your Clouds..." id="search-input" aria-label="Search your Clouds" />
            <span class="shortcut" aria-hidden="true">Ctrl + K</span>
          </div>
          <button type="button" id="theme-toggle" class="theme-toggle-top" aria-label="Switch to dark theme" title="Switch to dark theme" aria-pressed="false"><span class="material-symbols-outlined" aria-hidden="true">dark_mode</span></button>
        </div>

        <section class="welcome">
          <div>
            <p class="eyebrow welcome-date"><time id="local-date" datetime="<?= date('Y-m-d') ?>"><?= htmlspecialchars(strtoupper(date('l, F j, Y')), ENT_QUOTES, 'UTF-8') ?></time></p>
            <h1><?= htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?> <span class="welcome-sparkle" aria-hidden="true">✳</span></h1>
            <p>Your clouds are waiting. Take the next step at your own pace.</p>
          </div>
          <div class="welcome-actions"><button class="btn btn-secondary" type="button" id="welcome-create-cloud">Add Cloud</button><button class="arrange arrange-primary" type="button" id="arrange-your-sky">Arrange Your Sky</button></div>
        </section>

        <?php if ($dashboardDataFailed): ?>
          <div class="dashboard-error" role="alert"><strong>Some workspace data could not be loaded.</strong><span>Your saved content has not been changed. Refresh the page and check the database connection if this continues.</span></div>
        <?php endif; ?>

        <?php if (!$currentCloudId): ?>
          <?php if ((int)$preferences['show_progress'] !== 0 && !in_array('productivity', $visibleWidgetTypes, true) && $totalTasks > 0): ?>
            <section class="dashboard-stats" data-dashboard-section="progress" aria-label="Workspace summary">
              <span><?= $pendingTasks ?> open steps</span><span><?= $taskProgress ?>% of steps complete</span>
            </section>
          <?php endif; ?>
          <?php if (((int)$preferences['show_upcoming'] !== 0 && ($upcomingTasks || $overdueTasks) && !in_array('tasks', $visibleWidgetTypes, true)) || ((int)$preferences['show_recent_activity'] !== 0 && $recentNotes && !in_array('notes', $visibleWidgetTypes, true))): ?>
            <section class="dashboard-columns dashboard-overview">
              <?php if ((int)$preferences['show_upcoming'] !== 0 && ($upcomingTasks || $overdueTasks) && !in_array('tasks', $visibleWidgetTypes, true)): ?>
                <article class="dashboard-card overview-card" data-dashboard-section="upcoming">
                  <div class="section-heading"><div><p class="eyebrow">COMING UP</p><h2>Next steps</h2></div></div>
                  <?php if ($overdueTasks): ?><div class="overdue-task-list"><p class="overdue-heading">Past due</p><?php foreach ($overdueTasks as $item): ?><a class="overdue-task" href="homepage.php?cloud_id=<?= (int)$item['cloud_id'] ?>&amp;task_filter=open"><span><strong><?= htmlspecialchars((string)$item['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$item['cloud_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(date('M j', strtotime((string)$item['due_date'])), ENT_QUOTES, 'UTF-8') ?></small></span><span class="priority-chip priority-<?= htmlspecialchars((string)$item['priority'], ENT_QUOTES, 'UTF-8') ?>"><?= ucfirst((string)$item['priority']) ?></span></a><?php endforeach; ?></div><?php endif; ?>
                  <?php if ($upcomingTasks): ?><div class="upcoming-list"><?php foreach ($upcomingTasks as $item): ?><div class="upcoming-item"><span class="upcoming-mark"></span><div><strong><?= htmlspecialchars((string)$item['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$item['cloud_name'], ENT_QUOTES, 'UTF-8') ?></small></div><time datetime="<?= htmlspecialchars((string)$item['due_date'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(date('M j', strtotime((string)$item['due_date'])), ENT_QUOTES, 'UTF-8') ?></time></div><?php endforeach; ?></div><?php endif; ?>
                </article>
              <?php endif; ?>
              <?php if ((int)$preferences['show_recent_activity'] !== 0 && $recentNotes && !in_array('notes', $visibleWidgetTypes, true)): ?>
                <article class="dashboard-card overview-card" data-dashboard-section="recent">
                  <div class="section-heading"><div><p class="eyebrow">RECENT NOTES</p><h2>Pick up where you left off</h2></div></div>
                  <div class="recent-cloud-list"><?php foreach ($recentNotes as $recent): ?><a href="note_editor.php?cloud_id=<?= (int)$recent['cloud_id'] ?>&amp;note_id=<?= (int)$recent['note_id'] ?>" class="recent-cloud-item"><span class="recent-cloud-icon material-symbols-outlined" aria-hidden="true">description</span><span><strong><?= htmlspecialchars((string)$recent['title'], ENT_QUOTES, 'UTF-8') ?></strong><small><?= htmlspecialchars((string)$recent['cloud_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(date('M j', strtotime((string)$recent['last_updated'])), ENT_QUOTES, 'UTF-8') ?></small></span><span class="recent-arrow material-symbols-outlined" aria-hidden="true">arrow_forward</span></a><?php endforeach; ?></div>
                </article>
              <?php endif; ?>
            </section>
          <?php endif; ?>
        <?php endif; ?>

        <?php if (!$currentCloudId): ?>
          <section class="dashboard-card academic-terms-panel" id="academic-tools" aria-labelledby="academic-tools-title">
            <div class="section-heading">
              <div><p class="eyebrow">ACADEMIC ORGANIZATION</p><h2 id="academic-tools-title">Terms &amp; study spaces</h2><p>Keep classes, notes, tasks, and exam dates together under each term.</p></div>
              <span class="mini-icon" aria-hidden="true">▦</span>
            </div>
            <?php if ($academicTerms): ?>
              <div class="academic-term-list">
                <?php foreach ($academicTerms as $term): ?>
                  <?php $termIsCurrent = (!empty($term['start_date']) ? (string)$term['start_date'] <= date('Y-m-d') : false) && (empty($term['end_date']) || (string)$term['end_date'] >= date('Y-m-d')); ?>
                  <article class="academic-term-item">
                    <a class="academic-term-open" href="homepage.php?cloud_id=<?= (int)$term['cloud_id'] ?>"><span class="academic-term-icon" aria-hidden="true">▦</span><span><strong><?= htmlspecialchars((string)$term['term_name'], ENT_QUOTES, 'UTF-8') ?><?= $termIsCurrent ? ' <em class="current-term-badge">Current</em>' : '' ?></strong><small><?= htmlspecialchars((string)($term['institution'] ?: 'Academic term'), ENT_QUOTES, 'UTF-8') ?><?= $term['major'] ? ' · ' . htmlspecialchars((string)$term['major'], ENT_QUOTES, 'UTF-8') : '' ?> · <?= (int)$term['class_count'] ?> classes</small></span><span class="academic-term-dates"><?= $term['start_date'] ? htmlspecialchars(date('M j, Y', strtotime((string)$term['start_date'])), ENT_QUOTES, 'UTF-8') : 'Dates not set' ?><?= $term['end_date'] ? ' – ' . htmlspecialchars(date('M j, Y', strtotime((string)$term['end_date'])), ENT_QUOTES, 'UTF-8') : '' ?></span></a>
                    <details class="academic-term-edit"><summary>Edit dates</summary><form action="../assets/backend/manage_term.php" method="post" class="academic-term-form">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="update_term"><input type="hidden" name="term_id" value="<?= (int)$term['term_id'] ?>">
                      <label>Term name<input name="term_name" maxlength="100" required value="<?= htmlspecialchars((string)$term['term_name'], ENT_QUOTES, 'UTF-8') ?>"></label>
                      <label>Institution<input name="institution" maxlength="160" value="<?= htmlspecialchars((string)$term['institution'], ENT_QUOTES, 'UTF-8') ?>"></label><label>Major<input name="major" maxlength="160" value="<?= htmlspecialchars((string)$term['major'], ENT_QUOTES, 'UTF-8') ?>"></label>
                      <label>Term starts<input type="date" name="start_date" value="<?= htmlspecialchars((string)$term['start_date'], ENT_QUOTES, 'UTF-8') ?>"></label><label>Term ends<input type="date" name="end_date" value="<?= htmlspecialchars((string)$term['end_date'], ENT_QUOTES, 'UTF-8') ?>"></label>
                      <label>Midterms start<input type="date" name="midterm_start_date" value="<?= htmlspecialchars((string)$term['midterm_start_date'], ENT_QUOTES, 'UTF-8') ?>"></label><label>Midterms end<input type="date" name="midterm_end_date" value="<?= htmlspecialchars((string)$term['midterm_end_date'], ENT_QUOTES, 'UTF-8') ?>"></label>
                      <label>Finals start<input type="date" name="final_start_date" value="<?= htmlspecialchars((string)$term['final_start_date'], ENT_QUOTES, 'UTF-8') ?>"></label><label>Finals end<input type="date" name="final_end_date" value="<?= htmlspecialchars((string)$term['final_end_date'], ENT_QUOTES, 'UTF-8') ?>"></label>
                      <button type="submit" class="primary-button">Save term</button>
                    </form></details>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php else: ?><p class="academic-terms-empty">No academic terms yet. Add one, or build a reviewed class structure with Auto Organize.</p><?php endif; ?>
            <div class="academic-tools-grid">
              <details class="academic-tool" id="add-term-tool"><summary><span>＋</span><strong>Add a term</strong><small>Set dates and exam periods</small></summary>
                <form action="../assets/backend/manage_term.php" method="post" class="academic-term-form">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="add_term">
                  <label>Term name<input name="term_name" maxlength="100" placeholder="Fall 2026" required></label><label>Institution<input name="institution" maxlength="160" placeholder="University or school"></label><label>Major or program<input name="major" maxlength="160" placeholder="Computer science"></label>
                  <?php if ($allUserClouds): ?><label>Place under<select name="root_id"><option value="0">Create an academic workspace</option><?php foreach ($allUserClouds as $rootOption): if ($rootOption['parent_id'] !== null) continue; ?><option value="<?= (int)$rootOption['id'] ?>"><?= htmlspecialchars((string)$rootOption['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label><?php endif; ?>
                  <label>Term starts<input type="date" name="start_date"></label><label>Term ends<input type="date" name="end_date"></label>
                  <fieldset><legend>Midterm examination period</legend><label>Starts<input type="date" name="midterm_start_date"></label><label>Ends<input type="date" name="midterm_end_date"></label></fieldset>
                  <fieldset><legend>Final examination period</legend><label>Starts<input type="date" name="final_start_date"></label><label>Ends<input type="date" name="final_end_date"></label></fieldset>
                  <button type="submit" class="primary-button">Create term</button>
                </form>
              </details>
              <details class="academic-tool" id="auto-organize-tool"><summary><span>✳</span><strong>Auto Organize</strong><small>Review and edit your term structure</small></summary>
                <form action="../assets/backend/manage_term.php" method="post" class="academic-term-form auto-organize-form">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="auto_organize">
                  <label>Institution<input name="institution" maxlength="160" placeholder="University or school" required></label><label>Major or program<input name="major" maxlength="160" placeholder="Computer science" required></label><label>Term name<input name="term_name" maxlength="100" placeholder="Fall 2026" required></label>
                  <?php if ($allUserClouds): ?><label>Academic workspace<select name="root_id"><option value="0">Create a new workspace</option><?php foreach ($allUserClouds as $rootOption): if ($rootOption['parent_id'] !== null) continue; ?><option value="<?= (int)$rootOption['id'] ?>"><?= htmlspecialchars((string)$rootOption['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label><?php endif; ?>
                  <label>Classes or subjects, one per line<textarea name="subjects" rows="4" maxlength="2400" placeholder="Data Structures&#10;Research Methods&#10;Statistics" required></textarea></label>
                  <fieldset class="organize-categories"><legend>Categories to add under every class</legend><?php foreach (['Notes','Assignments','Projects','Exam Prep'] as $category): ?><label><input type="checkbox" name="categories[]" value="<?= $category ?>" checked><span><?= $category ?></span></label><?php endforeach; ?></fieldset>
                  <label>Term starts<input type="date" name="start_date"></label><label>Term ends<input type="date" name="end_date"></label>
                  <fieldset><legend>Midterm examination period</legend><label>Starts<input type="date" name="midterm_start_date"></label><label>Ends<input type="date" name="midterm_end_date"></label></fieldset>
                  <fieldset><legend>Final examination period</legend><label>Starts<input type="date" name="final_start_date"></label><label>Ends<input type="date" name="final_end_date"></label></fieldset>
                  <div class="organize-preview" aria-live="polite"><strong>Review structure</strong><p>Academic workspace → term → each class → selected categories</p><ul class="organize-preview-list"></ul></div>
                  <button type="submit" class="primary-button">Create reviewed structure</button>
                </form>
              </details>
            </div>
            <?php if (isset($_GET['academic_error'])): ?><p class="academic-form-error" role="alert">Could not save this academic setup (<?= htmlspecialchars((string)$_GET['academic_error'], ENT_QUOTES, 'UTF-8') ?>). Check dates and fields, then try again.</p><?php endif; ?>
          </section>
        <?php endif; ?>

        <?php if (!$currentCloudId && $widgetInstances): ?><section class="sky-widgets" aria-label="Your dashboard widgets"><?php foreach($widgetInstances as $widget): if(!(int)$widget['is_visible']) continue; $type=(string)$widget['widget_type']; ?><article class="sky-widget sky-size-<?= htmlspecialchars((string)$widget['size']) ?>" data-widget-instance="<?= htmlspecialchars((string)$widget['instance_id']) ?>"><header><h2><?= htmlspecialchars(ucwords(str_replace('_',' ',$type))) ?></h2></header><?php if($type==='clock'): ?><time class="widget-clock" data-live-clock><?= date('g:i') ?></time><small><?= date('l, F j') ?></small><?php elseif($type==='tasks'): foreach(array_slice($taskPreview,0,3) as $task): ?><p><?= htmlspecialchars((string)$task['title']) ?></p><?php endforeach; if(!$taskPreview): ?><p>No open tasks.</p><?php endif; ?><a href="homepage.php#task-overview-panel">View tasks</a><?php elseif($type==='notes'): foreach(array_slice($recentNotes,0,3) as $note): ?><a href="note_editor.php?cloud_id=<?= (int)$note['cloud_id'] ?>&amp;note_id=<?= (int)$note['note_id'] ?>"><?= htmlspecialchars((string)$note['title']) ?></a><?php endforeach; if(!$recentNotes): ?><p>No notes yet.</p><?php endif; ?><?php elseif($type==='productivity'): ?><p><?= $pendingTasks ?> open tasks · <?= $taskProgress ?>% complete</p><?php elseif($type==='calendar'): ?><p><?= count($academicTerms) ?> academic terms</p><a href="calendar.php">Open calendar</a><?php elseif($type==='daily_schedule'): ?><p>Class schedule setup is available inside each class Cloud.</p><?php elseif($type==='weather'): ?><p>Forecast integration is not configured.</p><?php endif; ?></article><?php endforeach; ?></section><?php endif; ?>

        <section class="dashboard-card clouds-section" data-dashboard-section="clouds" <?= (!$currentCloudId && (int)$preferences['show_clouds'] === 0) ? 'hidden' : '' ?>>
          <div class="section-heading<?= $currentCloudId ? ' cloudspace-heading' : '' ?>">
            <div class="cloudspace-title">
              <?php if ($currentCloudId): ?><p class="eyebrow">YOUR WORKSPACE / CLOUD</p><?php endif; ?>
              <h2><?= htmlspecialchars($currentCloudId ? $currentCloudName : 'My Clouds', ENT_QUOTES, 'UTF-8') ?></h2>
              <?php if ($currentCloudId): ?>
                <p class="cloudspace-summary"><?php if ($displayClouds): ?><?= count($displayClouds) ?> <?= count($displayClouds) === 1 ? 'space is' : 'spaces are' ?> organized inside this Cloud.<?php elseif ($currentDepth >= 3): ?>Keep the next task and your notes close to this Cloud.<?php else: ?>A quiet place for related spaces, notes, and next steps.<?php endif; ?></p>
              <?php else: ?>
                <p class="cloudspace-summary">Spaces for the things you want to keep close.</p>
              <?php endif; ?>
            </div>
            <?php if ($currentCloudId): ?>
              <div class="cloud-header-actions" style="display: flex; gap: 8px; align-items: center;">
                <a href="manage_cloud.php?id=<?= (int)$currentCloudId ?>" class="btn btn-secondary">Manage Cloud</a>
                <?php if ($currentCloudType === 'class' || $currentCloudSchedule): ?>
                  <button type="button" class="btn btn-secondary inline-action-btn" id="btn-edit-schedule" style="padding: 6px 12px; font-size: 12px; border-radius: 8px; display: inline-flex; align-items: center; gap: 4px;">
                    <span class="material-symbols-outlined" style="font-size: 16px;">calendar_month</span>
                    <?= $currentCloudSchedule ? 'Edit Schedule & Exams' : 'Set Class Schedule' ?>
                  </button>
                <?php endif; ?>
                <a href="<?= $parentCloudId ? 'homepage.php?cloud_id='.(int)$parentCloudId : 'homepage.php' ?>" class="cloud-back-link">
                  <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span> Back to parent
                </a>
              </div>
            <?php endif; ?>
          </div>

          <?php if ($currentAcademicTerm): ?>
            <aside class="term-calendar-summary" aria-label="Academic term dates">
              <span class="term-calendar-icon" aria-hidden="true">▦</span><span><strong><?= htmlspecialchars((string)$currentAcademicTerm['term_name'], ENT_QUOTES, 'UTF-8') ?></strong><small>Term <?= $currentAcademicTerm['start_date'] ? htmlspecialchars(date('M j, Y', strtotime((string)$currentAcademicTerm['start_date'])), ENT_QUOTES, 'UTF-8') : 'start date not set' ?><?= $currentAcademicTerm['end_date'] ? ' – ' . htmlspecialchars(date('M j, Y', strtotime((string)$currentAcademicTerm['end_date'])), ENT_QUOTES, 'UTF-8') : '' ?></small></span>
              <?php if ($currentAcademicTerm['midterm_start_date'] || $currentAcademicTerm['final_start_date']): ?><span class="term-exam-dates"><?php if ($currentAcademicTerm['midterm_start_date']): ?>Midterms <?= htmlspecialchars(date('M j', strtotime((string)$currentAcademicTerm['midterm_start_date'])), ENT_QUOTES, 'UTF-8') ?><?= $currentAcademicTerm['midterm_end_date'] ? '–' . htmlspecialchars(date('M j', strtotime((string)$currentAcademicTerm['midterm_end_date'])), ENT_QUOTES, 'UTF-8') : '' ?><?php endif; ?><?php if ($currentAcademicTerm['final_start_date']): ?><?= $currentAcademicTerm['midterm_start_date'] ? ' · ' : '' ?>Finals <?= htmlspecialchars(date('M j', strtotime((string)$currentAcademicTerm['final_start_date'])), ENT_QUOTES, 'UTF-8') ?><?= $currentAcademicTerm['final_end_date'] ? '–' . htmlspecialchars(date('M j', strtotime((string)$currentAcademicTerm['final_end_date'])), ENT_QUOTES, 'UTF-8') : '' ?><?php endif; ?></span><?php endif; ?>
            </aside>
          <?php endif; ?>

          <?php if ($currentCloudId): ?>
            <div class="cloud-task-composer">
              <form action="../assets/backend/add_task.php" method="POST" class="task-add-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="submission_token" value="<?= htmlspecialchars(bin2hex(random_bytes(16)), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="cloud_id" value="<?= (int)$currentCloudId ?>">
                <input type="text" name="title" placeholder="Add a task to this cloud..." maxlength="255" required />
                <input type="date" name="due_date" aria-label="Task due date" />
                <select name="priority" aria-label="Task priority"><option value="medium">Medium priority</option><option value="high">High priority</option><option value="low">Low priority</option></select>
                <input type="text" name="category" maxlength="100" placeholder="Category (optional)" aria-label="Task category" />
                <details class="task-description-field"><summary>Add a description</summary><textarea name="description" maxlength="10000" rows="2" placeholder="Add context or a next step..."></textarea></details>
                <button type="submit" class="primary-button">Add Task</button>
              </form>
            </div>

            <nav class="task-filters" aria-label="Filter tasks">
                <?php foreach (['open' => 'Open', 'completed' => 'Completed', 'all' => 'All'] as $filterKey => $filterLabel): ?>
                  <a class="task-filter<?= $taskFilter === $filterKey ? ' is-active' : '' ?>" href="homepage.php?cloud_id=<?= (int)$currentCloudId ?>&amp;task_filter=<?= $filterKey ?>&amp;task_sort=<?= $taskSort ?>"<?= $taskFilter === $filterKey ? ' aria-current="page"' : '' ?>><?= $filterLabel ?></a>
                <?php endforeach; ?>
                <label class="task-sort-label" for="task-sort">Sort</label><select id="task-sort" class="task-sort" onchange="location.href='homepage.php?cloud_id=<?= (int)$currentCloudId ?>&amp;task_filter=<?= $taskFilter ?>&amp;task_sort='+this.value"><option value="due" <?= $taskSort === 'due' ? 'selected' : '' ?>>Due date</option><option value="priority" <?= $taskSort === 'priority' ? 'selected' : '' ?>>Priority</option></select>
            </nav>
            <?php if (count($currentTasks) > 0): ?>
              <div class="task-list">
                <?php foreach ($currentTasks as $task): ?>
                  <div class="task-row" id="task-<?= (int)$task['id'] ?>">
                    <div class="task-row-main">
                      <form action="../assets/backend/toggle_task.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
                        <input type="hidden" name="cloud_id" value="<?= $currentCloudId ?>">
                        <input type="hidden" name="completed" value="<?= $task['is_completed'] ? '0' : '1' ?>">
                        <input type="checkbox" onChange="this.form.submit()" <?= $task['is_completed'] ? 'checked' : '' ?> aria-label="<?= $task['is_completed'] ? 'Reopen task' : 'Mark task complete' ?>" />
                      </form>
                      <span class="task-label <?= $task['is_completed'] ? 'is-complete' : '' ?>"><?= htmlspecialchars((string)$task['title'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <form action="../assets/backend/update_task.php" method="POST" class="task-edit-form">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><input type="hidden" name="cloud_id" value="<?= (int)$currentCloudId ?>">
                      <label class="visually-hidden" for="task-title-<?= (int)$task['id'] ?>">Task title</label><input id="task-title-<?= (int)$task['id'] ?>" type="text" name="title" value="<?= htmlspecialchars((string)$task['title'], ENT_QUOTES, 'UTF-8') ?>" maxlength="255" required>
                      <label class="visually-hidden" for="task-date-<?= (int)$task['id'] ?>">Due date</label><input id="task-date-<?= (int)$task['id'] ?>" type="date" name="due_date" value="<?= htmlspecialchars((string)($task['due_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                      <details class="task-edit-details"><summary>Edit details</summary><textarea name="description" maxlength="10000" rows="2" aria-label="Task description"><?= htmlspecialchars((string)($task['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea><select name="priority" aria-label="Priority"><option value="low" <?= $task['priority'] === 'low' ? 'selected' : '' ?>>Low</option><option value="medium" <?= $task['priority'] === 'medium' ? 'selected' : '' ?>>Medium</option><option value="high" <?= $task['priority'] === 'high' ? 'selected' : '' ?>>High</option></select><input type="text" name="category" maxlength="100" value="<?= htmlspecialchars((string)($task['category'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Category" aria-label="Category"></details>
                      <button type="submit" class="task-action">Save</button>
                    </form>
                    <form action="../assets/backend/delete_task.php" method="POST" class="task-delete-form" onsubmit="return confirm('Delete this task?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><input type="hidden" name="cloud_id" value="<?= (int)$currentCloudId ?>"><button type="submit" class="task-delete-button" aria-label="Delete <?= htmlspecialchars((string)$task['title'], ENT_QUOTES, 'UTF-8') ?>">Delete</button></form>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="cloud-task-empty">
                <span class="eyebrow">A SMALL STEP</span>
                <p><?= $taskFilter === 'open' ? 'No open tasks in this Cloud. Add one above whenever you&rsquo;re ready.' : ($taskFilter === 'completed' ? 'No completed tasks in this Cloud yet.' : 'No tasks in this Cloud yet. Add one above whenever you&rsquo;re ready.') ?></p>
              </div>
            <?php endif; ?>

            <div class="notebook-section" id="notebook">
              <div class="card-heading"><h2>Notebook</h2><p>Keep the notes and ideas for this Cloud together.</p></div>
              <a href="note_editor.php?cloud_id=<?= $currentCloudId ?>&amp;new=1" class="notebook-link">
                <span class="notebook-leading">
                  <span class="notebook-icon" aria-hidden="true">📝</span>
                  <span class="notebook-copy">
                    <strong>New note</strong>
                    <span>Write in this Cloud</span>
                  </span>
                </span>
                <span class="notebook-action" aria-hidden="true">→</span>
              </a>
              <?php if ($currentCloudNotes || $noteQuery !== ''): ?>
              <form class="notebook-search" method="get" action="homepage.php#notebook" role="search" aria-label="Find a note">
                <input type="hidden" name="cloud_id" value="<?= (int)$currentCloudId ?>">
                <input type="hidden" name="task_filter" value="<?= $taskFilter ?>">
                <input type="hidden" name="task_sort" value="<?= $taskSort ?>">
                <input type="search" name="note_query" maxlength="200" aria-label="Search note titles" placeholder="Search note titles" value="<?= htmlspecialchars($noteQuery, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary">Search</button>
              </form>
              <?php endif; ?>
              <?php if ($noteQuery !== '' && !$currentCloudNotes): ?><p>No notes match this title.</p><?php endif; ?>
              <div class="cloud-note-list" aria-label="Notes in this Cloud">
                <?php foreach ($currentCloudNotes as $cloudNote): ?>
                  <a href="note_editor.php?cloud_id=<?= (int)$currentCloudId ?>&amp;note_id=<?= (int)$cloudNote['id'] ?>" class="cloud-note-link"><span aria-hidden="true">▤</span><span><strong><?= htmlspecialchars((string)$cloudNote['title'], ENT_QUOTES, 'UTF-8') ?></strong><small>Edited <?= htmlspecialchars(date('M j, Y', strtotime((string)$cloudNote['last_updated'])), ENT_QUOTES, 'UTF-8') ?></small></span><span aria-hidden="true">→</span></a>
                <?php endforeach; ?>
              </div>
            </div>

          <?php endif; ?>

          <?php if (count($displayClouds) > 0): ?>
            <div class="cloud-preview-grid">
              <?php foreach ($displayClouds as $cloud): ?>
                <a href="homepage.php?cloud_id=<?= $cloud['id'] ?>" class="cloud-card-link">
                  <div class="cloud-card-item" data-color="<?= htmlspecialchars((string)$cloud['color_theme'], ENT_QUOTES, 'UTF-8') ?>">
                    <span class="material-symbols-outlined" aria-hidden="true">cloud</span>
                    <h3><?= htmlspecialchars($cloud['name']) ?></h3>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php elseif (!$currentCloudId || ($currentDepth < 3 && count($displayClouds) === 0)): ?>
            <div class="empty-cloud-state">
              <div class="empty-icon" aria-hidden="true">☁</div>
              <?php if (!$currentCloudId): ?>
                <h3>No clouds yet</h3>
                <p>Create your first cloud to give notes and tasks a calm place to land.</p>
                <button class="primary-button inline-primary" type="button" data-open-cloud>+ Add Your First Cloud</button>
              <?php else: ?>
                <h3>It&rsquo;s empty in here.</h3>
                <p>Start adding things to <?= htmlspecialchars($currentCloudName) ?>.</p>
                <div class="empty-cloud-actions" style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; margin-top: 14px;">
                  <?php if ($currentCloudType === 'class' && !$currentCloudSchedule): ?>
                    <button class="primary-button inline-primary" type="button" id="btn-open-schedule">📅 Set Class Schedule &amp; Exams</button>
                  <?php endif; ?>
                  <button class="primary-button inline-primary" type="button" id="btn-open-category-modal">+ Add Content (Notes / Tasks)</button>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </section>

        <?php if (!$currentCloudId && $taskPreview && !in_array('tasks', $visibleWidgetTypes, true)): ?>
          <section class="dashboard-card task-overview" id="task-overview-panel" aria-label="Your next tasks">
            <div class="section-heading"><div><p class="eyebrow">SMALL STEPS COUNT</p><h2>Small Steps Count</h2></div><span class="mini-icon" aria-hidden="true">✓</span></div>
            <details class="quick-task-disclosure"><summary>＋ Add a task</summary>
              <?php if ($allUserClouds): ?>
                <form action="../assets/backend/add_task.php" method="POST" class="quick-task-form">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="submission_token" value="<?= htmlspecialchars(bin2hex(random_bytes(16)), ENT_QUOTES, 'UTF-8') ?>">
                  <label class="visually-hidden" for="quick-task-title">Task title</label><input id="quick-task-title" type="text" name="title" placeholder="What needs a small step?" maxlength="255" required>
                  <label class="visually-hidden" for="quick-task-cloud">Cloud</label><select id="quick-task-cloud" name="cloud_id" required><?php foreach ($allUserClouds as $taskCloud): ?><option value="<?= (int)$taskCloud['id'] ?>"><?= htmlspecialchars((string)$taskCloud['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select>
                  <label class="visually-hidden" for="quick-task-date">Due date</label><input id="quick-task-date" type="date" name="due_date">
                  <select name="priority" aria-label="Priority"><option value="medium">Medium</option><option value="high">High</option><option value="low">Low</option></select>
                  <button type="submit" class="primary-button">Add task</button>
                </form>
              <?php else: ?><p class="quick-task-hint">Create a Cloud first to give this task a home. <button type="button" class="text-action" data-open-cloud>Create a Cloud</button></p><?php endif; ?>
            </details>
            <?php if ($taskPreview): ?>
              <div class="task-list">
                <?php foreach ($taskPreview as $task): ?>
                  <div class="task-row">
                    <div class="task-row-main">
                      <form action="../assets/backend/toggle_task.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
                        <input type="hidden" name="cloud_id" value="<?= (int)$task['cloud_id'] ?>">
                        <input type="checkbox" onChange="this.form.submit()" aria-label="Mark <?= htmlspecialchars((string)$task['title'], ENT_QUOTES, 'UTF-8') ?> complete">
                      </form>
                      <span class="task-label"><?= htmlspecialchars((string)$task['title'], ENT_QUOTES, 'UTF-8') ?><small class="task-context"><?= htmlspecialchars((string)$task['cloud_name'], ENT_QUOTES, 'UTF-8') ?></small></span>
                    </div>
                    <span class="task-due"><?= !empty($task['due_date']) ? htmlspecialchars(date('M j', strtotime((string)$task['due_date'])), ENT_QUOTES, 'UTF-8') : 'Whenever' ?></span><span class="priority-chip priority-<?= htmlspecialchars((string)$task['priority'], ENT_QUOTES, 'UTF-8') ?>"><?= ucfirst((string)$task['priority']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="overview-empty"><span aria-hidden="true">✓</span><p>No open tasks right now. Add one above whenever you&rsquo;re ready.</p></div>
            <?php endif; ?>
          </section>
        <?php endif; ?>

      </main>
    </div>

    <div class="modal-overlay" id="schedule-modal" aria-hidden="true">
      <div class="modal schedule-modal" style="width: min(100%, 520px);">
        <button type="button" class="modal-close" id="close-schedule-modal">×</button>
        <div class="modal-icon">📅</div>
        <h2 id="schedule-title"><?= $currentCloudSchedule ? 'Update Academic Schedule' : 'Academic Calendar & Schedule' ?></h2>
        <p class="modal-description">Organize this class into weekly modules and keep track of key exam periods.</p>
        
        <form action="../assets/backend/generate_schedule.php" method="POST">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="cloud_id" value="<?= (int)$currentCloudId ?>">
          
          <div class="settings-field">
            <label for="class-day" style="display: block; margin-top: 14px; font-weight: 600;">Day of the class</label>
            <select name="class_day" id="class-day" class="modal-input" style="width: 100%; margin: 6px 0 14px 0;">
              <?php
                $selDay = $currentCloudSchedule['class_day'] ?? 'monday';
                foreach (['monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday', 'thursday' => 'Thursday', 'friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday'] as $val => $label):
              ?>
                <option value="<?= $val ?>" <?= $selDay === $val ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
            <div class="settings-field">
              <label for="midterm-week" style="display: block; font-weight: 600;">Midterm Week</label>
              <input type="number" name="midterm_week" id="midterm-week" value="<?= (int)($currentCloudSchedule['midterm_week'] ?? 8) ?>" min="1" max="20" class="modal-input" style="width: 100%; margin: 6px 0 12px 0;" required />
            </div>

            <div class="settings-field">
              <label for="final-week" style="display: block; font-weight: 600;">Finals Week</label>
              <input type="number" name="final_week" id="final-week" value="<?= (int)($currentCloudSchedule['final_week'] ?? 16) ?>" min="1" max="30" class="modal-input" style="width: 100%; margin: 6px 0 12px 0;" required />
            </div>
          </div>

          <div class="settings-field" style="margin-top: 6px; padding: 12px 14px; border: 1px dashed var(--line); border-radius: 12px; background: var(--surface-2);">
            <strong style="display: block; font-size: 13px; margin-bottom: 8px;">Midterm Exam Period (Optional)</strong>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
              <div>
                <small style="color: var(--muted); display: block; margin-bottom: 4px;">Start Date</small>
                <input type="date" name="midterm_start_date" id="midterm-start-date" class="modal-input" value="<?= htmlspecialchars((string)($currentCloudSchedule['midterm_start_date'] ?? $currentAcademicTerm['midterm_start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width: 100%; margin: 0; padding: 8px 10px;" />
              </div>
              <div>
                <small style="color: var(--muted); display: block; margin-bottom: 4px;">End Date</small>
                <input type="date" name="midterm_end_date" id="midterm-end-date" class="modal-input" value="<?= htmlspecialchars((string)($currentCloudSchedule['midterm_end_date'] ?? $currentAcademicTerm['midterm_end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width: 100%; margin: 0; padding: 8px 10px;" />
              </div>
            </div>
          </div>

          <div class="settings-field" style="margin-top: 10px; margin-bottom: 20px; padding: 12px 14px; border: 1px dashed var(--line); border-radius: 12px; background: var(--surface-2);">
            <strong style="display: block; font-size: 13px; margin-bottom: 8px;">Final Exam Period (Optional)</strong>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
              <div>
                <small style="color: var(--muted); display: block; margin-bottom: 4px;">Start Date</small>
                <input type="date" name="final_start_date" id="final-start-date" class="modal-input" value="<?= htmlspecialchars((string)($currentCloudSchedule['final_start_date'] ?? $currentAcademicTerm['final_start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width: 100%; margin: 0; padding: 8px 10px;" />
              </div>
              <div>
                <small style="color: var(--muted); display: block; margin-bottom: 4px;">End Date</small>
                <input type="date" name="final_end_date" id="final-end-date" class="modal-input" value="<?= htmlspecialchars((string)($currentCloudSchedule['final_end_date'] ?? $currentAcademicTerm['final_end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width: 100%; margin: 0; padding: 8px 10px;" />
              </div>
            </div>
          </div>

          <button type="submit" class="primary-button" style="width: 100%;">
            <?= $currentCloudSchedule ? 'Save Changes' : 'Generate Weekly Calendar' ?>
          </button>
        </form>
      </div>
    </div>

    <div class="modal-overlay" id="category-modal" aria-hidden="true">
      <div class="modal category-modal">
        <button class="modal-close" id="close-category-modal">×</button>
        <div class="modal-icon">✦</div>
        <h2 id="category-title">What's inside?</h2>
        <p class="modal-description">Choose what you want to keep inside this cloud.</p>
        <div class="category-grid">
          <button class="category-option" data-category="notes">
            <span>📝</span>
            <strong>Notes</strong>
            <small>Write and organize notes</small>
          </button>
          <button class="category-option" data-category="tasks">
            <span>✓</span>
            <strong>Tasks</strong>
            <small>Things you need to get done</small>
          </button>
          <button class="category-option" data-category="files">
            <span>📎</span>
            <strong>Files</strong>
            <small>Store useful documents</small>
          </button>
        </div>
        <p id="category-save-message" class="panel-subtitle" role="status" aria-live="polite" hidden></p>
        <button type="button" class="primary-button" id="save-categories">Add Selected Content</button>
      </div>
    </div>

    <div class="modal-overlay" id="settings-modal" aria-hidden="true">
      <section class="modal settings-modal" role="dialog" aria-modal="true" aria-labelledby="settings-heading" aria-describedby="settings-intro">
        <button type="button" class="modal-close" id="close-settings-modal" aria-label="Close settings">×</button>
        <div class="settings-layout">
          <aside class="settings-tabs" aria-label="Settings categories">
            <p class="settings-eyebrow">YOUR WORKSPACE</p>
            <h3>Settings</h3>
            <button type="button" class="settings-tab active" data-tab="profile"><span>◉</span> Profile</button>
            <button type="button" class="settings-tab" data-tab="appearance"><span>◐</span> Appearance</button>
            <button type="button" class="settings-tab" data-tab="dashboard"><span>▦</span> Dashboard</button>
            <button type="button" class="settings-tab" data-tab="notifications"><span>♧</span> Notifications</button>
            <button type="button" class="settings-tab" data-tab="security"><span>◇</span> Privacy &amp; Security</button>
            <button type="button" class="settings-tab" data-tab="account"><span>○</span> Account</button>
            <button type="button" class="settings-tab" data-tab="help"><span>?</span> Help &amp; tour</button>
          </aside>
          <div class="settings-panels">
            <p id="settings-intro" class="panel-subtitle">Tune Kumo to the way you think, work, and focus.</p>
            <p id="settings-message" class="settings-feedback" role="status" aria-live="polite" hidden></p>

            <section class="settings-panel active" data-panel="profile">
              <h2 id="settings-heading">Your profile</h2>
              <p class="panel-subtitle">Keep the name and profile picture shown across your workspace up to date.</p>
              <div class="profile-edit-head">
                <?php if ($avatarUrl !== ''): ?><img class="profile-avatar-preview" id="avatar-preview" src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Current profile picture" /><?php else: ?><span class="profile-avatar-preview avatar-fallback" id="avatar-preview-fallback" aria-hidden="true"><?= htmlspecialchars(kumo_initial_char($displayName), ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                <div><strong><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></strong><small>Profile picture · JPEG, PNG, or WebP, up to 2 MB</small></div>
              </div>
              <form id="avatar-upload-form" class="avatar-upload-form" action="../assets/backend/upload_avatar.php" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
                <label for="avatar-file">Choose a profile picture</label>
                <input type="file" name="avatar" id="avatar-file" accept="image/jpeg,image/png,image/webp" />
                <button class="secondary-button" type="submit" id="avatar-upload-button">Upload picture</button>
                <button class="text-action" type="button" id="remove-avatar-button">Remove picture</button>
              </form>
              <form id="profile-settings-form" action="../assets/backend/update_profile.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
                <div class="settings-field"><label for="profile-full-name">Display name</label><input type="text" id="profile-full-name" name="full_name" maxlength="100" value="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>" required /></div>
                <div class="settings-field"><label for="profile-username">Username</label><input type="text" id="profile-username" value="<?= htmlspecialchars((string)($user['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" readonly /><small>Your username remains your sign-in identifier.</small></div>
                <div class="settings-field"><label for="profile-email">Email address</label><input type="email" id="profile-email" value="<?= htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" readonly /><small>Email is read-only here. Changing it requires a separate re-verification step.</small></div>
                <button type="submit" class="primary-button settings-save">Save profile</button>
              </form>
            </section>

            <section class="settings-panel" data-panel="appearance">
              <h2>Appearance</h2><p class="panel-subtitle">A comfortable visual environment for long study sessions.</p>
              <form id="appearance-settings-form">
                <div class="settings-field"><label for="theme-choice">Theme</label><select id="theme-choice" name="theme"><option value="light" <?= $preferences['theme'] === 'light' ? 'selected' : '' ?>>Light</option><option value="dark" <?= $preferences['theme'] === 'dark' ? 'selected' : '' ?>>Dark</option><option value="system" <?= $preferences['theme'] === 'system' ? 'selected' : '' ?>>System</option></select><small>New accounts default to Light. System only applies after you choose it.</small></div>
                <div class="settings-field"><label for="accent-choice">Accent color</label><select id="accent-choice" name="accent_color"><option value="sage" <?= $preferences['accent_color'] === 'sage' ? 'selected' : '' ?>>Sage (Kumo green)</option><option value="forest" <?= $preferences['accent_color'] === 'forest' ? 'selected' : '' ?>>Forest</option><option value="ocean" <?= $preferences['accent_color'] === 'ocean' ? 'selected' : '' ?>>Ocean</option><option value="lavender" <?= $preferences['accent_color'] === 'lavender' ? 'selected' : '' ?>>Lavender</option></select></div>
                <div class="settings-field"><label for="density-choice">Layout density</label><select id="density-choice" name="density"><option value="comfortable" <?= $preferences['density'] === 'comfortable' ? 'selected' : '' ?>>Comfortable</option><option value="compact" <?= $preferences['density'] === 'compact' ? 'selected' : '' ?>>Compact</option></select></div>
                <label class="setting-check"><input type="checkbox" name="reduce_motion" value="1" <?= $preferences['reduce_motion'] ? 'checked' : '' ?> /><span><strong>Reduce motion</strong><small>Use calmer transitions and respect accessibility preferences.</small></span></label>
                <button type="submit" class="primary-button settings-save">Save appearance</button>
              </form>
            </section>

            <section class="settings-panel" data-panel="dashboard">
              <h2>Dashboard</h2><p class="panel-subtitle">Choose which sections help you stay oriented. Counts and lists use your actual saved records.</p>
              <form id="dashboard-settings-form">
                <label class="setting-check"><input type="checkbox" name="show_clouds" value="1" <?= $preferences['show_clouds'] ? 'checked' : '' ?> /><span><strong>Your Clouds</strong><small>Show your cloud list on the main dashboard.</small></span></label>
                <label class="setting-check"><input type="checkbox" name="show_upcoming" value="1" <?= $preferences['show_upcoming'] ? 'checked' : '' ?> /><span><strong>Coming up</strong><small>Show upcoming tasks with dates.</small></span></label>
                <label class="setting-check"><input type="checkbox" name="show_recent_activity" value="1" <?= $preferences['show_recent_activity'] ? 'checked' : '' ?> /><span><strong>Recent spaces</strong><small>Show recently updated Clouds.</small></span></label>
                <label class="setting-check"><input type="checkbox" name="show_progress" value="1" <?= $preferences['show_progress'] ? 'checked' : '' ?> /><span><strong>Workspace summary</strong><small>Show live counts for Clouds, open tasks, and saved notes.</small></span></label>
                <div class="settings-field"><label for="first-section-choice">Show first</label><select id="first-section-choice" name="first_section"><option value="clouds" <?= $preferences['first_section'] === 'clouds' ? 'selected' : '' ?>>Your Clouds</option><option value="upcoming" <?= $preferences['first_section'] === 'upcoming' ? 'selected' : '' ?>>Coming up</option><option value="recent" <?= $preferences['first_section'] === 'recent' ? 'selected' : '' ?>>Recent spaces</option></select><small>This changes the order of dashboard sections, without removing any Cloud data.</small></div>
                <button type="submit" class="primary-button settings-save">Save dashboard</button>
                <button type="button" id="reset-dashboard-settings" class="text-action">Reset dashboard to defaults</button>
              </form>
            </section>

            <section class="settings-panel" data-panel="notifications">
              <h2>Notifications</h2><p class="panel-subtitle">See what Kumo can notify you about today.</p>
              <div class="unavailable-setting"><strong>Upcoming task list</strong><span>Available in Dashboard</span><p>Kumo shows real upcoming tasks with due dates on your dashboard. Use Dashboard settings to show or hide this section.</p></div>
              <div class="unavailable-setting"><strong>Separate in-app alerts</strong><span>Not implemented</span><p>Persistent reminder alerts and push notifications are not implemented, so there is no toggle that would pretend to control them.</p></div>
              <div class="unavailable-setting"><strong>Email notifications</strong><span>Unavailable</span><p>Email delivery is not configured and tested in this build, so Kumo will not claim to send emails.</p></div>
            </section>

            <section class="settings-panel" data-panel="security">
              <h2>Privacy &amp; Security</h2><p class="panel-subtitle">Change your password after confirming your current password.</p>
              <form id="change-password-form" action="../assets/backend/change_password.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" />
                <div class="settings-field"><label for="current-password">Current password</label><input type="password" id="current-password" name="current_password" autocomplete="current-password" required /></div>
                <div class="settings-field"><label for="new-password">New password</label><input type="password" id="new-password" name="new_password" minlength="8" maxlength="20" autocomplete="new-password" required /><small>8&ndash;20 characters, including uppercase, lowercase, number, and special character.</small></div>
                <div class="settings-field"><label for="confirm-new-password">Confirm new password</label><input type="password" id="confirm-new-password" name="confirm_password" minlength="8" maxlength="20" autocomplete="new-password" required /></div>
                <button type="submit" class="primary-button settings-save">Change password</button>
              </form>
              <div class="unavailable-setting"><strong>Sign out all sessions</strong><span>Not available</span><p>This build supports secure sign-out on this device. A session-management screen is not implemented.</p></div>
            </section>

            <section class="settings-panel" data-panel="account">
              <h2>Account</h2><p class="panel-subtitle">Your account details, in one place.</p>
              <dl class="account-details"><div><dt>Username</dt><dd><?= htmlspecialchars((string)($user['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Email</dt><dd><?= htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd></div><div><dt>Created</dt><dd><?= !empty($user['created_at']) ? htmlspecialchars(date('F j, Y', strtotime((string)$user['created_at'])), ENT_QUOTES, 'UTF-8') : 'Not available in the current account record' ?></dd></div><div><dt>Email verification</dt><dd><?= !empty($user['email_verified_at']) ? 'Verified' : 'Not verified' ?></dd></div></dl>
              <p class="panel-subtitle">Account deletion and email changes are intentionally unavailable here because they require additional reauthentication and verification workflows.</p>
            </section>

            <section class="settings-panel" data-panel="help">
              <h2>Help &amp; tour</h2>
              <p class="panel-subtitle">Take a quick guided look at your Kumo workspace. You can replay the tour whenever you need it.</p>
              <button type="button" class="primary-button" id="start-kumo-tour">Start the Kumo tour</button>
            </section>
          </div>
        </div>
      </section>
    </div>

    <div class="modal-overlay" id="cloud-modal" aria-hidden="true">
      <section class="modal" role="dialog" aria-modal="true" aria-labelledby="cloud-modal-title">
        <button type="button" class="modal-close" id="close-cloud-modal" aria-label="Close">×</button>
        <div class="modal-icon">☁</div>
        <h2 id="cloud-modal-title">Create a Cloud</h2>
        <p class="modal-description">Give this space a name. You can keep it in My Sky or nest it inside the Cloud you are viewing.</p>
        <form id="create-cloud-form" novalidate>
          <div class="settings-field" style="text-align:left">
            <label for="cloud-name">Cloud name</label>
            <input type="text" id="cloud-name" maxlength="100" class="modal-input" placeholder="e.g. Calculus, Personal, Kumo project" autocomplete="off" required>
          </div>
          <div class="settings-field" style="text-align:left">
            <label for="cloud-location">Place it in</label>
            <select id="cloud-location" class="modal-input" style="width:100%">
              <option value="root">My Sky (top level)</option>
              <option value="current" <?= $currentCloudId ? '' : 'disabled' ?>>Inside &ldquo;<?= htmlspecialchars($currentCloudName, ENT_QUOTES, 'UTF-8') ?>&rdquo;</option>
            </select>
          </div>
          <p id="cloud-create-message" class="panel-subtitle" role="status" aria-live="polite" hidden></p>
          <button type="submit" class="primary-button" id="create-cloud-confirm">Create Cloud</button>
        </form>
      </section>
    </div>

    <div class="modal-overlay" id="atmosphere-modal" aria-hidden="true">
      <section class="modal coming-soon-modal" role="dialog" aria-modal="true" aria-labelledby="atmosphere-modal-title">
        <button type="button" class="modal-close" id="close-atmosphere-modal" aria-label="Close">×</button>
        <div class="modal-icon">♧</div>
        <span class="coming-soon-label">COMING SOON</span>
        <h2 id="atmosphere-modal-title">A wider sky is on the way.</h2>
        <p class="modal-description">Join Atmosphere is planned as a way to share ideas and work alongside others. It is not available yet, and nothing will be sent or created from this preview.</p>
        <button type="button" class="primary-button" id="dismiss-atmosphere-modal">Sounds good</button>
      </section>
    </div>

    <div class="modal-overlay" id="onboarding-modal" aria-hidden="true">
      <section class="modal onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="onboarding-title">
        <button type="button" class="modal-close" id="close-onboarding-modal" aria-label="Skip setup">×</button>
        <div id="onboarding-progress" class="onboarding-progress" aria-hidden="true"></div>
        <div id="onboarding-viewport" class="onboarding-viewport"></div>
        <p id="onboarding-error" class="panel-subtitle" role="alert" hidden></p>
      </section>
    </div>

    <div class="info-popover" id="info-popover-template">
      <strong><span>✦</span> <span id="info-popover-title"></span></strong>
      <span id="info-popover-body"></span>
    </div>

    <script src="../assets/JS/vendor/gsap.min.js?v=3.15.0"></script>
    <script src="../assets/JS/vendor/ScrollTrigger.min.js?v=3.12.5"></script>
    <script src="../assets/JS/gsap-animations.js?v=20261108-v7"></script>
    <script src="../assets/JS/main.js?v=20261203"></script>

    
    <script>
        const isFirstTimeUser = <?php echo json_encode($isFirstTimeUser); ?>;
        const tourNeeded = <?php echo json_encode($tourNeeded); ?>;

        if (isFirstTimeUser) {
          window.kumoStartOnboarding?.();
        } else if (tourNeeded) {
          if (window.kumoTour && typeof window.kumoTour.start === 'function') {
            window.setTimeout(() => {
              window.kumoTour.start();
            }, 500);
          }
        }

        // Sidebar State Persistence 
        const sidebarDetails = document.querySelectorAll('.cloud-folder');
        let openFolders = [];
        try {
          const storedFolders = localStorage.getItem('kumoSidebarState');
          openFolders = storedFolders ? JSON.parse(storedFolders) : [];
          if (!Array.isArray(openFolders)) openFolders = [];
        } catch (e) { openFolders = []; }

        sidebarDetails.forEach(details => {
          const id = details.getAttribute('data-cloud-id');
          
          if (openFolders.includes(id)) {
            details.classList.add('preload-open');
            details.setAttribute('open', '');
          }

          details.addEventListener('toggle', () => {
            let currentOpen = [];
            try {
              const stored = localStorage.getItem('kumoSidebarState');
              currentOpen = stored ? JSON.parse(stored) : [];
              if (!Array.isArray(currentOpen)) currentOpen = [];
            } catch (e) { currentOpen = []; }
            if (details.open) {
              if (!currentOpen.includes(id)) currentOpen.push(id);
              details.classList.remove('preload-open');
            } else {
              currentOpen = currentOpen.filter(item => item !== id);
            }
            try { localStorage.setItem('kumoSidebarState', JSON.stringify(currentOpen)); } catch (e) {}
          });
        });

        const btnOpenSchedule = document.getElementById('btn-open-schedule');
        const btnEditSchedule = document.getElementById('btn-edit-schedule');
        const btnOpenCategory = document.getElementById('btn-open-category-modal') || document.getElementById('btn-open-category');
        const scheduleModal = document.getElementById('schedule-modal');
        const closeScheduleModal = document.getElementById('close-schedule-modal');
        const categoryModal = document.getElementById('category-modal');
        const closeCategoryModal = document.getElementById('close-category-modal');
        const saveCategoriesBtn = document.getElementById('save-categories');

        const openScheduleHandler = () => {
          if (window.kumoOpenModal) window.kumoOpenModal(scheduleModal);
          else if (scheduleModal) scheduleModal.classList.add('active');
        };

        if (btnOpenSchedule) btnOpenSchedule.addEventListener('click', openScheduleHandler);
        if (btnEditSchedule) btnEditSchedule.addEventListener('click', openScheduleHandler);

        if (btnOpenCategory) {
          btnOpenCategory.addEventListener('click', () => {
            if (window.kumoOpenModal) window.kumoOpenModal(categoryModal);
            else if (categoryModal) categoryModal.classList.add('active');
          });
        }

        if (closeScheduleModal) {
          closeScheduleModal.addEventListener('click', () => window.kumoCloseModal ? window.kumoCloseModal(scheduleModal) : scheduleModal.classList.remove('active'));
        }

        if (closeCategoryModal) {
          closeCategoryModal.addEventListener('click', () => window.kumoCloseModal ? window.kumoCloseModal(categoryModal) : categoryModal.classList.remove('active'));
        }

        const categoryOptions = document.querySelectorAll('.category-option');
        categoryOptions.forEach(option => {
          option.addEventListener('click', () => {
            option.classList.toggle('selected');
            if (option.classList.contains('selected')) {
               option.style.borderColor = '#6b8c7a';
               option.style.backgroundColor = '#f4f7f5';
            } else {
               option.style.borderColor = '#e5e7eb';
               option.style.backgroundColor = '#ffffff';
            }
          });
        });

        if (saveCategoriesBtn) {
            saveCategoriesBtn.addEventListener('click', () => {
              const selectedCategories = Array.from(document.querySelectorAll('.category-option.selected'))
                                             .map(btn => btn.dataset.category);
              if (selectedCategories.length === 0) {
                  alert("Please select at least one type of content.");
                  return;
              }
              const message = document.getElementById('category-save-message');
              const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
              const currentCloudId = document.querySelector('meta[name="current-cloud-id"]')?.content || '0';
              const body = new URLSearchParams({ cloud_id: currentCloudId, csrf_token: token });
              selectedCategories.forEach(category => body.append('categories[]', category));
              saveCategoriesBtn.disabled = true;
              saveCategoriesBtn.textContent = 'Adding…';
              if (message) { message.hidden = true; message.textContent = ''; }
              fetch('../assets/backend/add_cloud_categories.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
                body
              }).then(async response => {
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.error || 'Could not add this content.');
                window.location.assign(result.redirect || 'homepage.php');
              }).catch(error => {
                if (message) { message.hidden = false; message.textContent = error.message || 'Please try again.'; }
              }).finally(() => {
                saveCategoriesBtn.disabled = false;
                saveCategoriesBtn.textContent = 'Add Selected Content';
              });
            });
        }

        document.querySelectorAll('[data-open-academic]').forEach(button => {
          button.addEventListener('click', () => {
            const panel = document.getElementById('academic-tools');
            const detail = document.getElementById(button.dataset.openAcademic);
            if (panel && detail) {
              detail.open = true;
              panel.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
              detail.querySelector('summary')?.focus({ preventScroll: true });
            }
          });
        });

        const organizeForm = document.querySelector('.auto-organize-form');
        if (organizeForm) {
          const subjectsInput = organizeForm.querySelector('[name="subjects"]');
          const categoriesInput = organizeForm.querySelectorAll('[name="categories[]"]');
          const previewList = organizeForm.querySelector('.organize-preview-list');
          const refreshStructurePreview = () => {
            const subjects = (subjectsInput.value || '').split(/[\n,]+/).map(value => value.trim()).filter(Boolean);
            const categories = Array.from(categoriesInput).filter(input => input.checked).map(input => input.value);
            previewList.replaceChildren(...subjects.map(subject => {
              const item = document.createElement('li');
              item.textContent = subject + (categories.length ? ' · ' + categories.join(', ') : '');
              return item;
            }));
          };
          subjectsInput.addEventListener('input', refreshStructurePreview);
          categoriesInput.forEach(input => input.addEventListener('change', refreshStructurePreview));
          refreshStructurePreview();
        }
    </script>
    <dialog class="sky-editor" id="sky-editor" aria-labelledby="sky-editor-title">
      <header><div><p class="eyebrow">YOUR PERSONAL SPACE</p><h2 id="sky-editor-title">Arrange Your Sky</h2><p>Choose a few gentle helpers. Your Clouds stay your focus.</p></div><button type="button" data-editor-close aria-label="Close editor">×</button></header>
      <div class="sky-editor-grid"><section><h3>My Sky <small>Drag to arrange</small></h3><div class="sky-editor-active" id="sky-editor-active"></div><p class="sky-editor-empty">Choose a helper from the library when you want a little more on your home.</p></section><section><h3>Widget Library</h3><div class="sky-library"><?php foreach(['clock'=>'Clock','weather'=>'Weather','calendar'=>'Calendar','tasks'=>'Tasks','daily_schedule'=>'Daily Schedule','notes'=>'Notes Shortcuts','productivity'=>'Productivity Overview'] as $widgetType=>$widgetLabel): ?><button type="button" data-add-widget="<?= $widgetType ?>"><span class="widget-library-copy"><strong><?= $widgetLabel ?></strong><small><?= ['clock'=>'A quiet glance at the time','weather'=>'City preference only; no forecast yet','calendar'=>'Task deadlines and academic dates','tasks'=>'Your existing open tasks','daily_schedule'=>'Class schedules in your Clouds','notes'=>'Shortcuts to recent notes','productivity'=>'A small summary of your steps'][$widgetType] ?></small></span><span class="widget-library-add" aria-hidden="true">＋</span></button><?php endforeach; ?></div></section></div>
      <footer><button type="button" id="sky-reset" class="text-action">Restore defaults</button><span id="sky-save-status" aria-live="polite"></span><button type="button" id="sky-save" class="primary-button">Save my Sky</button></footer>
    </dialog>
    <script>
    (()=>{const dialog=document.getElementById('sky-editor');if(!dialog)return;let widgets=<?= json_encode(array_map(static fn($w)=>['id'=>$w['instance_id'],'type'=>$w['widget_type'],'visible'=>(bool)$w['is_visible'],'size'=>$w['size'],'config'=>$w['config']],$widgetInstances),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;const labels={clock:'Clock',weather:'Weather',calendar:'Calendar',tasks:'Tasks',daily_schedule:'Daily Schedule',notes:'Notes Shortcuts',productivity:'Productivity Overview'};const summaries={clock:'Local time, kept simple',weather:'City setting · no forecast available',calendar:'Task deadlines and academic dates',tasks:'A glance at your open tasks',daily_schedule:'Class schedules from your Clouds',notes:'Recent notes, ready to reopen',productivity:'Your saved task progress'};const list=document.getElementById('sky-editor-active');const empty=list.parentElement.querySelector('.sky-editor-empty');const render=()=>{list.replaceChildren(...widgets.map((w,i)=>{const row=document.createElement('article');row.draggable=true;row.dataset.index=i;row.innerHTML=`<span class="widget-grip" aria-hidden="true">⠿</span><span class="widget-active-copy"><strong>${labels[w.type]}</strong><small>${summaries[w.type]}</small></span><label>Size<select data-size="${w.id}"><option value="small" ${w.size==='small'?'selected':''}>Small</option><option value="medium" ${w.size==='medium'?'selected':''}>Medium</option><option value="wide" ${w.size==='wide'?'selected':''}>Wide</option></select></label>${w.type==='weather'?`<label>City<input data-city="${w.id}" value="${String(w.config.city||'').replace(/[&<>"']/g,'')}" placeholder="Jakarta"></label>`:''}<button type="button" data-move="-1" data-id="${w.id}" aria-label="Move ${labels[w.type]} up">↑</button><button type="button" data-move="1" data-id="${w.id}" aria-label="Move ${labels[w.type]} down">↓</button><button type="button" data-remove="${w.id}">Remove</button>`;return row;}));if(empty)empty.hidden=widgets.length>0;};
      document.getElementById('arrange-your-sky')?.addEventListener('click',()=>{render();dialog.showModal();});dialog.querySelector('[data-editor-close]').onclick=()=>dialog.close();document.querySelectorAll('[data-add-widget]').forEach(b=>b.onclick=()=>{const type=b.dataset.addWidget;widgets.push({id:crypto.randomUUID(),type,visible:true,size:'medium',config:{}});render();});list.addEventListener('click',e=>{const rm=e.target.closest('[data-remove]');if(rm){widgets=widgets.filter(w=>w.id!==rm.dataset.remove);render();return;}const move=e.target.closest('[data-move]');if(move){const i=widgets.findIndex(w=>w.id===move.dataset.id),j=i+Number(move.dataset.move);if(j>=0&&j<widgets.length)[widgets[i],widgets[j]]=[widgets[j],widgets[i]];render();}});list.addEventListener('change',e=>{const w=widgets.find(x=>x.id===e.target.dataset.size||x.id===e.target.dataset.city);if(w){if(e.target.dataset.size)w.size=e.target.value;else w.config.city=e.target.value;}});let drag=-1;list.addEventListener('dragstart',e=>{drag=Number(e.target.closest('[data-index]')?.dataset.index);});list.addEventListener('dragover',e=>e.preventDefault());list.addEventListener('drop',e=>{e.preventDefault();const to=Number(e.target.closest('[data-index]')?.dataset.index);if(Number.isInteger(to)&&drag>=0){const [w]=widgets.splice(drag,1);widgets.splice(to,0,w);render();}});document.getElementById('sky-reset').onclick=()=>{widgets=[];render();};document.getElementById('sky-save').onclick=async()=>{const button=document.getElementById('sky-save'),status=document.getElementById('sky-save-status');if(button.disabled)return;button.disabled=true;button.textContent='Saving…';status.textContent='Saving your layout…';try{const r=await fetch('../assets/backend/save_widgets.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf_token:<?= json_encode((string)($_SESSION['csrf_token']??'')) ?>,widgets})});const data=await r.json();if(!r.ok)throw Error(data.error||'Save failed');status.textContent='Saved';location.reload();}catch(err){status.textContent=err.message||'Could not save. Your changes are still here; try again.';}finally{button.disabled=false;button.textContent='Save my Sky';}};render();document.querySelectorAll('[data-live-clock]').forEach(el=>{const tick=()=>{const n=new Date();el.textContent=n.toLocaleTimeString([], {hour:'numeric',minute:'2-digit'});};tick();setInterval(tick,30000);});})();
    </script>
  </body>
</html>
