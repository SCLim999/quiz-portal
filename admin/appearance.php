<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
$s = appearance_settings();
$mode = $s['game_bg'];
$library = bg_library();
?>
<?php admin_header('Appearance', 'appearance', true); ?>
  <h1>Appearance</h1>
  <p class="muted-left">Choose the background behind the host's projector screen and the students' phones. The colour theme is changed with the dots at the bottom of the sidebar.</p>
  <p id="bg-status" class="error" style="display:none"></p>

  <h2>Scenes</h2>
  <div class="bg-grid">
    <?php foreach (bg_scene_list() as $key => $scene): $active = $mode === $key || ($key === 'default' && !isset(bg_scene_list()[$mode]) && $mode !== 'custom' && $mode !== 'shuffle'); ?>
      <div class="bg-card<?= $active ? ' active' : '' ?>" role="button" tabindex="0" data-bg="<?= $key ?>">
        <div class="scene-preview" data-scene="<?= $key ?>"><span class="mock-tile">Paris</span><span class="mock-tile">Berlin</span></div>
        <div class="bg-meta"><div><strong><?= htmlspecialchars($scene['label']) ?></strong><small><?= htmlspecialchars($scene['note']) ?></small></div><?= $active ? '<span class="bg-active-tag">In use</span>' : '' ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>Your pictures</h2>
  <p class="muted-left">Upload your own artwork (landscape, at least 1280 &times; 720 looks best; PNG, JPG, WebP or GIF up to 5 MB). The screen darkens it slightly so the questions stay readable. You can keep up to 12 and switch between them, or let the portal shuffle.</p>
  <div class="bg-grid">
    <?php foreach ($library as $path): $active = $mode === 'custom' && $s['game_bg_image'] === $path; ?>
      <div class="bg-card<?= $active ? ' active' : '' ?>" role="button" tabindex="0" data-bg="custom" data-image="<?= htmlspecialchars($path) ?>">
        <button type="button" class="bg-delete" data-image="<?= htmlspecialchars($path) ?>" title="Delete this picture" aria-label="Delete this picture">&times;</button>
        <div class="scene-preview" data-scene="custom" style="--scene-image:url('../<?= htmlspecialchars($path) ?>')"><span class="mock-tile">Paris</span><span class="mock-tile">Berlin</span></div>
        <div class="bg-meta"><div><strong>My picture</strong><small>Click to use</small></div><?= $active ? '<span class="bg-active-tag">In use</span>' : '' ?></div>
      </div>
    <?php endforeach; ?>

    <?php if (count($library) >= 2): $active = $mode === 'shuffle'; ?>
      <div class="bg-card<?= $active ? ' active' : '' ?>" role="button" tabindex="0" data-bg="shuffle">
        <div class="scene-preview" data-scene="custom" style="--scene-image:url('../<?= htmlspecialchars($library[0]) ?>')"><span class="mock-tile">Random</span><span class="mock-tile">each game</span></div>
        <div class="bg-meta"><div><strong>Shuffle my pictures</strong><small>A different one every time a page opens</small></div><?= $active ? '<span class="bg-active-tag">In use</span>' : '' ?></div>
      </div>
    <?php endif; ?>

    <?php if (count($library) < 12): ?>
      <label class="bg-card bg-upload" tabindex="0">
        <div class="scene-preview" data-scene="default"><span class="upload-plus">+</span></div>
        <div class="bg-meta"><div><strong>Upload a picture</strong><small>It becomes the active background</small></div></div>
        <input type="file" id="bg-file" accept="image/png,image/jpeg,image/gif,image/webp" hidden>
      </label>
    <?php endif; ?>
  </div>
<?php admin_footer(['appearance.js']); ?>
