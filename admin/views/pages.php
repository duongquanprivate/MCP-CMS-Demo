<?php
$title = 'Trang';
$crumbs = [['Website', null], ['Trang', null]];
$counts = db()->query("SELECT page, COUNT(*) AS n FROM fields WHERE page <> '_global' GROUP BY page")->fetchAll(PDO::FETCH_KEY_PAIR);
$lists = [];
foreach (cms_collections() as $c => $d) $lists[$d['page']][] = $d['label'];
$lists['about'][] = cms_collections()['partners']['label'];
?>
<div class="page-head">
  <div><h1>Trang</h1><p class="muted"><?= count(cms_pages()) ?> trang của website, mỗi trang có bản tiếng Việt và tiếng Anh. Bố cục giữ nguyên, bạn chỉ thay chữ, liên kết và ảnh.</p></div>
  <?php if (($user['role'] ?? '') === 'admin'): ?><a class="btn" href="<?= url('import') ?>"><?= icon('plus') ?>Nhập trang mới</a><?php endif ?>
</div>
<div class="card flush">
  <table class="table">
    <thead><tr><th>Tên trang</th><th>Đường dẫn</th><th>Danh sách trên trang</th><th>Đã chỉnh</th><th class="r">Thao tác</th></tr></thead>
    <tbody>
    <?php foreach (cms_pages() as $slug => $p): $n = (int)($counts[$slug] ?? 0); ?>
      <tr>
        <td><a class="strong" href="<?= url("pages/$slug") ?>"><?= e($p['label']) ?></a>
          <?php if (!empty($p['custom'])): ?> <span class="pill <?= $p['status'] === 'published' ? 'pill-published' : '' ?>"><?= $p['status'] === 'published' ? 'Đã đăng' : 'Bản nháp' ?></span><?php endif ?></td>
        <td class="mono muted">/<?= e($p['vi']) ?><br>/<?= e($p['en']) ?></td>
        <td><?= $lists[$slug] ?? [] ? e(implode(', ', array_unique($lists[$slug]))) : '<span class="muted">—</span>' ?></td>
        <td><?= $n ? '<span class="pill pill-published">' . $n . ' trường</span>' : '<span class="pill">Nội dung gốc</span>' ?></td>
        <td class="r nowrap">
          <a class="btn btn-sm btn-primary" href="<?= url("builder/$slug") ?>"><?= icon('cursor') ?>Chỉnh trực quan</a>
          <a class="btn btn-sm" href="<?= url("pages/$slug") ?>">Dạng danh sách</a>
          <a class="icon-btn" href="/<?= e($p['vi']) ?><?= !empty($p['custom']) && $p['status'] !== 'published' ? '?preview=1' : '' ?>" target="_blank" rel="noopener" title="Xem trang" aria-label="Xem <?= e($p['label']) ?>"><?= icon('eye') ?></a>
          <?php if (!empty($p['custom']) && ($user['role'] ?? '') === 'admin'): ?>
            <form method="post" action="<?= url("pages/$slug") ?>" class="inline"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <button class="btn btn-sm" name="action" value="<?= $p['status'] === 'published' ? 'draft' : 'publish' ?>"><?= $p['status'] === 'published' ? 'Gỡ xuống' : 'Đăng' ?></button>
              <button class="btn btn-sm btn-danger" name="action" value="delete_page" data-confirm="Xoá trang này cùng nội dung đã sửa và tệp đi kèm?">Xoá</button>
            </form>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
<div class="hint card">
  <?= icon('layout') ?>
  <div><b>Header và footer dùng chung cho mọi trang.</b> Địa chỉ, email, số điện thoại và menu được sửa ở <a href="<?= url('globals') ?>">Header &amp; Footer</a>.</div>
</div>
