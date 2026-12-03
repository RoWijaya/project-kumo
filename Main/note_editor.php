<?php
require_once __DIR__ . '/../assets/backend/auth.php';
require_once __DIR__ . '/../assets/backend/db.php';
require_once __DIR__ . '/../assets/backend/note_sanitizer.php';

$userId = $_SESSION['user_id'];
$cloudId = isset($_GET['cloud_id']) ? (int)$_GET['cloud_id'] : 0;
$noteId = filter_var($_GET['note_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$isNewNote = isset($_GET['new']) && $_GET['new'] === '1';

$role = 'owner';
$cloudName = 'Shared notes';
$noteTitle = 'Untitled note';
$currentNote = '';
$lastUpdated = '';
$revision = 0;

if ($noteId > 0) {
    $note = $conn->execute_query(
        "SELECT n.*, IF(n.user_id = ?, 'owner', s.permission) AS access_role,
                IF(n.user_id = ?, c.name, NULL) AS own_cloud_name
         FROM notes n JOIN clouds c ON c.id = n.cloud_id AND c.user_id = n.user_id
         LEFT JOIN note_shares s ON s.note_id = n.id AND s.recipient_id = ? AND s.accepted_at IS NOT NULL
         WHERE n.id = ? AND (n.user_id = ? OR s.id IS NOT NULL)",
        [$userId, $userId, $userId, $noteId, $userId]
    )->fetch_assoc();
    if (!$note || ($cloudId && $cloudId !== (int)$note['cloud_id'])) {
        http_response_code(404);
        exit('Note unavailable.');
    }
    $role = $note['access_role'];
    $cloudName = $note['own_cloud_name'] ?? $cloudName;
    $cloudId = (int)$note['cloud_id'];
    $noteTitle = $note['title'];
    $currentNote = kumo_sanitize_note_html($note['content']);
    $lastUpdated = date('M j, Y - g:i A', strtotime($note['last_updated']));
    $revision = (int)$note['revision'];
} else {
    $cloud = $conn->execute_query('SELECT name FROM clouds WHERE id = ? AND user_id = ?', [$cloudId, $userId])->fetch_assoc();
    if (!$cloud) {
        http_response_code(404);
        exit('Cloud unavailable.');
    }
    $cloudName = $cloud['name'];
    if (!$isNewNote) {
        $latest = $conn->execute_query('SELECT id FROM notes WHERE cloud_id = ? AND user_id = ? ORDER BY last_updated DESC, id DESC LIMIT 1', [$cloudId, $userId])->fetch_assoc();
        if ($latest) {
            header('Location: note_editor.php?cloud_id=' . $cloudId . '&note_id=' . (int)$latest['id']);
            exit;
        }
        // Keep the existing direct-to-editor flow for an empty Cloud.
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
    <title><?= htmlspecialchars($noteTitle, ENT_QUOTES, 'UTF-8') ?> · Kumo</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Lora:ital,wght@0,400;0,500;0,600;1,400&family=Poppins:wght@300;400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet" />
    
    <script src="../assets/JS/theme.js?v=20261029-v4"></script>
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet" />
    <link rel="stylesheet" href="../assets/css/editor.css?v=20261108-v12" />
  </head>
  <body>
    <form action="../assets/backend/save_note.php" method="POST" id="note-form" class="note-form">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="cloud_id" value="<?= $cloudId ?>">
      <input type="hidden" name="note_id" value="<?= $noteId ?>">
      <input type="hidden" name="revision" value="<?= $revision ?>">
      <?php if ($noteId === 0): ?><input type="hidden" name="submission_token" value="<?= htmlspecialchars(bin2hex(random_bytes(16)), ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
      <input type="hidden" name="content" id="hidden-content">
      
      <header class="editor-header">
        <div class="header-left">
          <a href="<?= $role === 'owner' ? 'homepage.php?cloud_id=' . $cloudId : 'shared_notes.php' ?>" class="back-link" aria-label="Back to <?= htmlspecialchars($cloudName, ENT_QUOTES, 'UTF-8') ?>">
            <span class="back-icon" aria-hidden="true">&larr;</span><span class="back-copy"><?= $role === 'owner' ? 'Cloud' : 'Shared notes' ?></span>
          </a>
          <span class="divider" aria-hidden="true"></span>
          <div class="header-context">
            <span class="header-eyebrow">NOTEBOOK</span>
            <strong><?= htmlspecialchars($cloudName, ENT_QUOTES, 'UTF-8') ?></strong>
          </div>
          <div class="last-saved" role="status" aria-live="polite">
            <span class="save-indicator" aria-hidden="true"></span>
            <?php if (isset($_GET['saved'])): ?>
              Saved just now
            <?php elseif ($lastUpdated): ?>
              Last saved <?= htmlspecialchars($lastUpdated, ENT_QUOTES, 'UTF-8') ?>
            <?php else: ?>
              New notebook
            <?php endif; ?>
          </div>
        </div>
        
        <div class="editor-actions">
          <?php if ($noteId > 0 && $role === 'owner'): ?><a href="shared_notes.php?manage=<?= $noteId ?>" class="back-link">Share</a> <button type="submit" class="danger-button" form="delete-note-form">Delete</button><?php endif; ?>
          <?php if ($role !== 'viewer'): ?><button disabled type="submit" class="primary-button" id="save-btn" aria-label="Save note"><span aria-hidden="true">&#10003;</span> Save note</button><?php else: ?>View only<?php endif; ?>
        </div>
      </header>

      <div class="editor-container">
        <div class="editor-heading">
          <p class="editor-eyebrow">A QUIET PLACE TO THINK</p>
          <h1>Notebook <span aria-hidden="true">/</span> <?= htmlspecialchars($cloudName, ENT_QUOTES, 'UTF-8') ?></h1>
          <label class="note-title-label" for="note-title">NOTE TITLE</label>
          <input class="note-title-input" type="text" name="title" id="note-title" <?= $role === 'viewer' ? 'readonly' : '' ?> maxlength="255" value="<?= htmlspecialchars($noteTitle, ENT_QUOTES, 'UTF-8') ?>" aria-label="Note title" required>
          <p>Collect the details, questions, and ideas you want to keep close.</p>
        </div>
        <div id="editor"><?= $currentNote ?></div>
      </div>
    </form>
    <?php if ($noteId > 0 && $role === 'owner'): ?>
      <form action="../assets/backend/delete_note.php" method="POST" id="delete-note-form" onsubmit="return confirm('Delete this note permanently?')" hidden>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="cloud_id" value="<?= $cloudId ?>"><input type="hidden" name="note_id" value="<?= $noteId ?>">
      </form>
    <?php endif; ?>

    <?php if ($role !== 'viewer'): ?>
    <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
    
    <script src="https://cdn.jsdelivr.net/npm/quill-image-resize-module@3.0.0/image-resize.min.js"></script>
    
    <script>
      const editor = document.getElementById('editor');
      let contentElement = editor;
      if (window.Quill) {
        const Font = Quill.import('formats/font');
        Font.whitelist = ['poppins', 'lora', 'roboto-mono'];
        Quill.register(Font, true);

        const quill = new Quill('#editor', {
          theme: 'snow',
          placeholder: 'Start typing your class notes here...',
          modules: {
            ...(Quill.imports['modules/imageResize'] ? { imageResize: { displaySize: true } } : {}),
            toolbar: [
              [{ 'font': ['poppins', 'lora', 'roboto-mono'] }, { 'size': ['small', false, 'large', 'huge'] }],
              [{ 'header': [1, 2, 3, false] }],
              ['bold', 'italic', 'underline', 'strike'],
              [{ 'color': [] }, { 'background': [] }],
              [{ 'list': 'ordered'}, { 'list': 'bullet' }, { 'align': [] }],
              ['blockquote', 'code-block'],
              ['link', 'image'],
              ['clean'] // remove formatting button
            ]
          }
        });
        contentElement = quill.root;
      } else {
        editor.contentEditable = 'plaintext-only';
        editor.setAttribute('role', 'textbox');
        editor.setAttribute('aria-multiline', 'true');
        editor.setAttribute('aria-label', 'Note content');
      }

      document.getElementById('save-btn').disabled = false;
      document.getElementById('note-form').addEventListener('submit', function() {
        document.getElementById('hidden-content').value = contentElement.innerHTML;
        
        const btn = document.getElementById('save-btn');
        btn.innerHTML = '<span aria-hidden="true">&#8226;</span> Saving...';
        btn.style.opacity = '0.7';
        btn.style.cursor = 'not-allowed';
      });
    </script>
    <?php endif; ?>
      <script src="../assets/JS/vendor/gsap.min.js?v=3.15.0"></script>
      <script src="../assets/JS/vendor/ScrollTrigger.min.js?v=3.12.5"></script>
    <script src="../assets/JS/gsap-animations.js?v=20261108-v6"></script>
</body>
</html>
