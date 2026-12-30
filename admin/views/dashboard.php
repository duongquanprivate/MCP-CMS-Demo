<?php
$title = 'Tổng quan';
$crumbs = [['Tổng quan', null]];
$h = (int)(new DateTime('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('G');
$greet = $h < 11 ? 'Chào buổi sáng' : ($h < 14 ? 'Chào buổi trưa' : ($h < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));
$cols = cms_collections();
$pages = cms_pages();
?>
<div class="page-head">
  <div><h1><?= e($greet) ?>, <?= e($user['name']) ?></h1><p class="muted">Đây là tình hình nội dung website hôm nay.</p></div>
</div>

<div class="stats">
  <a class="stat" href="<?= url('messages') ?>"><span class="stat-l">Tin nhắn chưa đọc</span><b><?= $unread ?></b><span class="stat-s">Từ form Liên hệ</span></a>
  <?php foreach (['news', 'ships', 'team', 'jobs'] as $c): ?>
    <a class="stat" href="<?= url("c/$c") ?>"><span class="stat-l"><?= e($cols[$c]['label']) ?></span><b><?= $counts[$c] ?></b><span class="stat-s"><?= e($cols[$c]['singular']) ?></span></a>
  <?php endforeach ?>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Tin nhắn mới</h2><a class="link" href="<?= url('messages') ?>">Xem tất cả</a></div>
    <?php if (!$messages): ?>
      <p class="empty">Chưa có tin nhắn nào. Tin nhắn từ form Liên hệ trên website sẽ hiện ở đây.</p>
    <?php else: ?>
      <ul class="rows">
        <?php foreach ($messages as $m): ?>
          <li><a href="<?= url('messages/' . $m['id']) ?>" class="row-link<?= $m['is_read'] ? '' : ' unread' ?>">
            <span class="avatar sm"><?= e(mb_strtoupper(mb_substr($m['name'], 0, 1))) ?></span>
            <span class="row-main"><b><?= e($m['name']) ?></b><small><?= e($m['subject'] ?: mb_substr($m['body'], 0, 70)) ?></small></span>
            <time><?= e(time_ago($m['created_at'])) ?></time></a></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Thao tác nhanh</h2></div>
    <div class="quick">
      <a class="quick-a" href="<?= url('c/news/new') ?>"><?= icon('news') ?><span>Viết tin mới</span></a>
      <a class="quick-a" href="<?= url('c/jobs/new') ?>"><?= icon('jobs') ?><span>Đăng tuyển dụng</span></a>
      <a class="quick-a" href="<?= url('pages/home') ?>"><?= icon('page') ?><span>Sửa trang chủ</span></a>
      <a class="quick-a" href="<?= url('media') ?>"><?= icon('image') ?><span>Tải ảnh lên</span></a>
    </div>
    <div class="card-head"><h2>Chỉnh sửa gần đây</h2></div>
    <?php if (!$recent): ?>
      <p class="empty">Chưa có chỉnh sửa nào trên trang.</p>
    <?php else: ?>
      <ul class="rows">
        <?php foreach ($recent as $r): $pl = $r['page'] === '_global' ? 'Header & Footer' : ($pages[$r['page']]['label'] ?? $r['page']); ?>
          <li class="row-plain"><span class="row-main"><b><?= e($pl) ?></b><small><?= e($r['fkey']) ?> · <?= e(strtoupper($r['lang'])) ?> · <?= e($r['updated_by']) ?></small></span><time><?= e(time_ago($r['updated_at'])) ?></time></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </section>
</div>
