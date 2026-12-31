<?php
/** @var string $content */
/** @var array $user */
$route = trim((string)($_GET['r'] ?? ''), '/');
$active = function (string $prefix) use ($route): string {
    $on = $prefix === '' ? $route === '' : ($route === $prefix || str_starts_with($route, $prefix . '/'));
    return $on ? ' class="on" aria-current="page"' : '';
};
$collIcons = ['news' => 'news', 'jobs' => 'jobs', 'team' => 'team', 'ships' => 'ship', 'partners' => 'handshake', 'timeline' => 'clock'];
$unread = unread_count();
$flash = flash();
?><!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf" content="<?= e(csrf_token()) ?>">
  <title><?= e($title ?? 'Quản trị') ?> · Mercury Lines CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/admin.css?v=2">
</head>
<body>
<div class="app">
  <aside class="side" id="side">
    <a class="side-brand" href="<?= url() ?>"><img src="/assets/ml/Logo-Header.svg" alt="" width="104" height="17"><span>CMS</span></a>
    <nav class="side-nav" aria-label="Quản trị">
      <a href="<?= url() ?>"<?= $active('') ?>><?= icon('home') ?>Tổng quan</a>
      <p class="side-h">Website</p>
      <a href="<?= url('builder/home') ?>"<?= $active('builder') ?>><?= icon('cursor') ?>Chỉnh trực quan</a>
      <a href="<?= url('pages') ?>"<?= $active('pages') ?>><?= icon('page') ?>Trang</a>
      <?php if (($user['role'] ?? '') === 'admin'): ?><a href="<?= url('import') ?>"<?= $active('import') ?>><?= icon('plus') ?>Nhập trang mới</a><?php endif ?>
      <a href="<?= url('globals') ?>"<?= $active('globals') ?>><?= icon('layout') ?>Header &amp; Footer</a>
      <p class="side-h">Nội dung</p>
      <?php foreach (cms_collections() as $c => $d): ?>
        <a href="<?= url("c/$c") ?>"<?= $active("c/$c") ?>><?= icon($collIcons[$c] ?? 'page') ?><?= e($d['label']) ?></a>
      <?php endforeach ?>
      <p class="side-h">Khác</p>
      <a href="<?= url('messages') ?>"<?= $active('messages') ?>><?= icon('inbox') ?>Hộp thư<?php if ($unread): ?><b class="badge"><?= $unread ?></b><?php endif ?></a>
      <a href="<?= url('media') ?>"<?= $active('media') ?>><?= icon('image') ?>Thư viện ảnh</a>
      <a href="<?= url('settings') ?>"<?= $active('settings') ?>><?= icon('gear') ?>Cài đặt</a>
    </nav>
    <div class="side-foot">
      <a class="side-site" href="/" target="_blank" rel="noopener"><?= icon('external') ?>Xem website</a>
      <div class="me">
        <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
        <span class="me-t"><b><?= e($user['name']) ?></b><small><?= e($user['email']) ?></small></span>
        <form method="post" action="<?= url('logout') ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="icon-btn" title="Đăng xuất" aria-label="Đăng xuất"><?= icon('logout') ?></button></form>
      </div>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn burger" id="burger" aria-label="Mở menu" aria-controls="side" aria-expanded="false"><?= icon('menu') ?></button>
      <nav class="crumbs" aria-label="Breadcrumb">
        <?php foreach (($crumbs ?? []) as $i => [$label, $href]): ?>
          <?= $i ? '<span>/</span>' : '' ?><?= $href ? '<a href="' . e($href) . '">' . e($label) . '</a>' : '<b>' . e($label) . '</b>' ?>
        <?php endforeach ?>
      </nav>
      <div class="top-actions"><?= $actions ?? '' ?></div>
    </header>
    <?php if ($flash): ?><div class="toast <?= $flash[1] === 'err' ? 'err' : '' ?>" role="status"><?= e($flash[0]) ?></div><?php endif ?>
    <main class="content"><?= $content ?></main>
  </div>
</div>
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
</body>
</html>
