<?php
$title = 'Hộp thư';
$crumbs = [['Hộp thư', $current ? url('messages') : null]];
if ($current) $crumbs[] = [$current['name'], null];
?>
<div class="page-head">
  <div><h1>Hộp thư</h1><p class="muted">Tin nhắn gửi từ form Liên hệ (tiếng Việt và tiếng Anh).</p></div>
</div>
<?php if (!$list): ?>
  <div class="card empty-state"><?= icon('inbox') ?><h3>Chưa có tin nhắn</h3><p class="muted">Khi khách gửi form trên trang <a href="/lien-he.html" target="_blank" rel="noopener">Liên hệ</a>, tin nhắn sẽ hiện ở đây.</p></div>
<?php else: ?>
<div class="inbox card flush">
  <ul class="inbox-list">
    <?php foreach ($list as $m): ?>
      <li><a href="<?= url('messages/' . $m['id']) ?>" class="<?= $m['is_read'] ? '' : 'unread' ?><?= $current && $current['id'] === $m['id'] ? ' on' : '' ?>">
        <span class="inbox-top"><b><?= e($m['name']) ?></b><time><?= e(time_ago($m['created_at'])) ?></time></span>
        <span class="inbox-sub"><?= e($m['subject'] ?: 'Không có chủ đề') ?></span>
        <span class="inbox-prev"><?= e(mb_substr($m['body'], 0, 90)) ?></span>
      </a></li>
    <?php endforeach ?>
  </ul>
  <div class="inbox-view">
    <?php if (!$current): ?>
      <div class="empty-state"><?= icon('inbox') ?><p class="muted">Chọn một tin nhắn để đọc.</p></div>
    <?php else: ?>
      <div class="msg-head">
        <div>
          <h2><?= e($current['subject'] ?: 'Không có chủ đề') ?></h2>
          <p><b><?= e($current['name']) ?></b> · <a href="mailto:<?= e($current['email']) ?>"><?= e($current['email']) ?></a><?= $current['phone'] ? ' · <a href="tel:' . e($current['phone']) . '">' . e($current['phone']) . '</a>' : '' ?></p>
          <p class="muted small"><?= e(local_time($current['created_at'])) ?> · gửi từ trang <?= $current['lang'] === 'en' ? 'tiếng Anh' : 'tiếng Việt' ?></p>
        </div>
        <form method="post" class="msg-actions">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <a class="btn btn-primary" href="mailto:<?= e($current['email']) ?>?subject=<?= rawurlencode('Re: ' . ($current['subject'] ?: 'Mercury Lines')) ?>">Trả lời</a>
          <button class="btn" name="action" value="unread">Đánh dấu chưa đọc</button>
          <button class="icon-btn danger" name="action" value="delete" title="Xoá" aria-label="Xoá tin nhắn" data-confirm="Xoá tin nhắn này?"><?= icon('trash') ?></button>
        </form>
      </div>
      <div class="msg-body"><?= nl2br(e($current['body'])) ?></div>
    <?php endif ?>
  </div>
</div>
<?php endif ?>
