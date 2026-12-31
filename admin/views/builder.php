<?php
/** Full-screen visual builder. Renders its own document (no sidebar layout). */
$page = cms_pages()[$slug];
$q = fn(string $s, string $l) => url("builder/$s", ['lang' => $l]);
?><!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf" content="<?= e(csrf_token()) ?>">
  <title>Chỉnh trực quan · <?= e($page['label']) ?> · Mercury Lines CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/admin.css?v=1">
  <link rel="stylesheet" href="/admin/builder.css?v=1">
</head>
<body class="builder" data-slug="<?= e($slug) ?>" data-lang="<?= e($lang) ?>">
<header class="bb">
  <a class="bb-back" href="<?= url('pages') ?>" title="Về danh sách trang"><svg class="i" viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>Quản trị</a>
  <select id="bbPage" aria-label="Trang">
    <?php foreach (cms_pages() as $s => $p): ?><option value="<?= e($s) ?>"<?= $s === $slug ? ' selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach ?>
  </select>
  <div class="seg" role="group" aria-label="Ngôn ngữ">
    <?php foreach (CMS_LANGS as $l => $label): ?><button type="button" data-lang="<?= e($l) ?>" aria-pressed="<?= $l === $lang ? 'true' : 'false' ?>"><?= e(strtoupper($l)) ?></button><?php endforeach ?>
  </div>
  <div class="seg" role="group" aria-label="Kích thước màn hình">
    <button type="button" data-w="100%" aria-pressed="true" title="Máy tính"><svg class="i" viewBox="0 0 24 24"><path d="M3 4h18v12H3zM8 20h8M12 16v4"/></svg></button>
    <button type="button" data-w="820px" aria-pressed="false" title="Máy tính bảng"><svg class="i" viewBox="0 0 24 24"><path d="M5 3h14v18H5zM11 18h2"/></svg></button>
    <button type="button" data-w="390px" aria-pressed="false" title="Điện thoại"><svg class="i" viewBox="0 0 24 24"><path d="M8 3h8v18H8zM11 18h2"/></svg></button>
  </div>
  <span class="bb-hint">Bấm vào chữ để sửa, bấm vào ảnh để thay.</span>
  <span class="bb-status" id="bbStatus" role="status"></span>
  <a class="btn btn-sm" id="bbForm" href="<?= url("pages/$slug") ?>">Dạng danh sách</a>
  <button class="btn btn-sm" id="bbDiscard" type="button" disabled>Huỷ thay đổi</button>
  <button class="btn btn-sm btn-primary" id="bbSave" type="button" disabled>Lưu</button>
</header>
<main class="bb-stage">
  <iframe id="bbFrame" title="Trang đang chỉnh sửa" src="/admin/builder/frame/<?= e($slug) ?>/<?= e($lang) ?>"></iframe>
</main>
<div data-imgfield hidden><input id="bbPickInput"><button type="button" data-pick id="bbPickBtn"></button></div>
<dialog class="picker" id="picker">
  <form method="dialog" class="picker-head"><h2>Chọn ảnh</h2><button class="icon-btn" aria-label="Đóng">✕</button></form>
  <div class="picker-tools">
    <input type="search" id="pickerQ" placeholder="Tìm theo tên tệp" aria-label="Tìm ảnh">
    <label class="btn"><?= icon('plus') ?>Tải ảnh lên<input type="file" id="pickerFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label>
  </div>
  <p class="picker-msg" id="pickerMsg" role="status"></p>
  <div class="picker-grid" id="pickerGrid"></div>
</dialog>
<script src="/admin/admin.js?v=1"></script>
<script src="/admin/builder.js?v=1"></script>
</body>
</html>
