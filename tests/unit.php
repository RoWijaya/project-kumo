<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../assets/backend/note_sanitizer.php';
require_once __DIR__ . '/../assets/backend/security.php';

function expect(bool $condition, string $description): void {
    if (!$condition) throw new RuntimeException($description);
    echo "PASS $description\n";
}

expect(kumo_sanitize_note_html('') === '', 'empty notebook');
$note = kumo_sanitize_note_html('<p>Café <strong>research</strong></p>');
expect(str_contains($note, 'Café') && str_contains($note, '<strong>research</strong>'), 'Unicode and basic formatting');
$note = kumo_sanitize_note_html('<section><p>Keep this paragraph</p></section>');
expect(str_contains($note, '<p>Keep this paragraph</p>') && !str_contains($note, '<section'), 'unsupported wrapper preserves note text');
expect(kumo_csrf_valid($_SESSION['csrf_token']), 'current form token');
expect(!kumo_csrf_valid(null) && !kumo_csrf_valid(''), 'missing form token rejected');
