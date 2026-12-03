<?php
declare(strict_types=1);
require_once __DIR__ . '/../assets/backend/auth.php';

$userId = (int)$_SESSION['user_id'];
$period = $_GET['month'] ?? date('Y-m');
if (!is_string($period) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period)) {
    http_response_code(400);
    exit('Choose a month in YYYY-MM format.');
}
$month = new DateTimeImmutable($period . '-01');
$first = $month->format('Y-m-d');
$last = $month->format('Y-m-t');
$events = [];
$tasks = $conn->execute_query(
    'SELECT t.id,t.cloud_id,t.title,t.due_date,t.is_completed,c.name FROM tasks t
     JOIN clouds c ON c.id=t.cloud_id AND c.user_id=t.user_id
     WHERE t.user_id=? AND t.due_date BETWEEN ? AND ?',
    [$userId, $first, $last]
);
foreach ($tasks as $task) {
    $events[] = [
        'start' => $task['due_date'], 'end' => $task['due_date'],
        'title' => $task['title'], 'context' => $task['name'],
        'kind' => $task['is_completed'] ? 'Completed task' : 'Task due',
        'link' => 'homepage.php?cloud_id=' . (int)$task['cloud_id'] . '&task_filter=all#task-' . (int)$task['id']
    ];
}
foreach (['academic_terms', 'class_schedules'] as $source) {
    $ranges = ['Midterms' => 'midterm_', 'Final exams' => 'final_'];
    if ($source === 'academic_terms') $ranges['Academic term'] = '';
    foreach ($ranges as $label => $prefix) {
        $start = "s.{$prefix}start_date";
        $finish = "s.{$prefix}end_date";
        // Some older schedules have just one date for an exam period.
        $result = $conn->execute_query(
            "SELECT c.id,c.name,COALESCE($start,$finish) AS starts,COALESCE($finish,$start) AS ends
             FROM $source s JOIN clouds c ON c.id=s.cloud_id AND c.user_id=s.user_id
             WHERE s.user_id=? AND COALESCE($start,$finish)<=? AND COALESCE($finish,$start)>=?",
            [$userId, $last, $first]
        );
        foreach ($result as $row) {
            $events[] = ['start' => $row['starts'], 'end' => $row['ends'], 'title' => $label,
                'context' => $row['name'], 'kind' => 'Academic dates', 'link' => 'homepage.php?cloud_id=' . (int)$row['id']];
        }
    }
}
usort($events, static fn($a, $b) => [$a['start'], $a['title'], $a['link']] <=> [$b['start'], $b['title'], $b['link']]);
function calEscape(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $month->format('F Y') ?> · Kumo calendar</title><script src="../assets/JS/theme.js"></script>
<link rel="stylesheet" href="../assets/css/main.css"><link rel="stylesheet" href="../assets/css/sharing.css"></head>
<body><main class="sharing agenda">
<a href="homepage.php">← Home</a>
<header><p>Calendar</p><h1><?= $month->format('F Y') ?></h1></header>
<nav aria-label="Choose calendar month">
<?php if ($period > '1000-01'): ?><a rel="prev" href="?month=<?= $month->modify('-1 month')->format('Y-m') ?>">← Previous month</a><?php endif; ?>
<a href="calendar.php">This month</a>
<?php if ($period < '9999-12'): ?><a rel="next" href="?month=<?= $month->modify('+1 month')->format('Y-m') ?>">Next month →</a><?php endif; ?>
</nav>
<?php if (!$events): ?><p>No deadlines or academic dates this month.</p><?php endif; ?>
<ul class="agenda-list">
<?php foreach ($events as $event): ?>
<li><div class="agenda-date"><time datetime="<?= $event['start'] ?>"><?= date('M j', strtotime($event['start'])) ?></time>
<?php if ($event['end'] !== $event['start']): ?> – <time datetime="<?= $event['end'] ?>"><?= date('M j', strtotime($event['end'])) ?></time><?php endif; ?></div>
<div><a href="<?= calEscape($event['link']) ?>"><?= calEscape($event['title']) ?></a><p><?= calEscape($event['context']) ?> · <?= $event['kind'] ?></p></div></li>
<?php endforeach; ?></ul></main></body></html>
