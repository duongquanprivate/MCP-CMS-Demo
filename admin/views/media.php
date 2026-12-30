<?php
$title = 'Thư viện ảnh';
$crumbs = [['Thư viện ảnh', null]];
$uploads = array_values(array_filter($media, fn($m) => $m['source'] === 'upload'));
$site = array_values(array_filter($media, fn($m) => $m['source'] === 'site'));
$list = $tab === 'site' ? $site : $uploads;
$kb = fn(int $b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
?>
<div class="page-head">
  <div><h1>Thư viện ảnh</h1><p class="muted">JPG, PNG, WebP hoặc GIF, tối đa 8 MB. Dán đường dẫn ảnh vào bất kỳ trường ảnh nào, hoặc bấm “Chọn ảnh” khi sửa nội dung.</p></div>
</div>
<form class="dropzone card" method="post" action="<?= url('media/upload') ?>" enctype="multipart/form-data" data-dropzone>
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <?= icon('image') ?>
  <p><b>Kéo thả ảnh vào đây</b> hoặc <label class="link">chọn tệp<input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden data-autosubmit></label></p>
  <small class="muted">Ảnh được lưu trong <code>assets/uploads/</code></small>
</form>
<div class="toolbar">
  <nav class="seg" aria-label="Nguồn ảnh">
    <a href="<?= url('media') ?>"<?= $tab === 'upload' ? ' class="on"' : '' ?>>Đã tải lên <small><?= count($uploads) ?></small></a>
    <a href="<?= url('media', ['tab' => 'site']) ?>"<?= $tab === 'site' ? ' class="on"' : '' ?>>Ảnh có sẵn của website <small><?= count($site) ?></small></a>
  </nav>
</div>
<?php if (!$list): ?>
  <div class="card empty-state"><?= icon('image') ?><h3>Chưa có ảnh tải lên</h3><p class="muted">Ảnh bạn tải lên sẽ hiện ở đây.</p></div>
<?php else: ?>
  <ul class="media-grid">
    <?php foreach ($list as $m): ?>
      <li class="media-card">
        <a class="media-img" href="<?= e(img_src($m['path'])) ?>" target="_blank" rel="noopener"><img src="<?= e(img_src($m['path'])) ?>" alt="" loading="lazy"></a>
        <div class="media-meta">
          <input class="mono copy" value="<?= e($m['path']) ?>" readonly aria-label="Đường dẫn ảnh" data-copy title="Bấm để sao chép">
          <small class="muted"><?= e($kb((int)$m['size'])) ?><?= !empty($m['width']) ? ' · ' . (int)$m['width'] . '×' . (int)$m['height'] : '' ?></small>
        </div>
        <?php if ($m['source'] === 'upload'): ?>
          <form method="post" action="<?= url('media/delete') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="icon-btn danger" title="Xoá ảnh" aria-label="Xoá ảnh" data-confirm="Xoá ảnh này? Những chỗ đang dùng ảnh sẽ bị trống."><?= icon('trash') ?></button></form>
        <?php endif ?>
      </li>
    <?php endforeach ?>
  </ul>
<?php endif ?>
