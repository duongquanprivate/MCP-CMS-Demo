<?php
$title = 'Trang';
$crumbs = [['Website', null], ['Trang', null]];
$counts = db()->query("SELECT page, COUNT(*) AS n FROM fields WHERE page <> '_global' GROUP BY page")->fetchAll(PDO::FETCH_KEY_PAIR);
$lists = [];
foreach (cms_collections() as $c => $d) $lists[$d['page']][] = $d['label'];
$lists['about'][] = cms_collections()['partners']['label'];
?>
<div class="page-head">
  <div><h1>Trang</h1><p class="muted">8 trang của website, mỗi trang có bản tiếng Việt và tiếng Anh. Bố cục giữ nguyên, bạn chỉ thay chữ, liên kết và ảnh.</p></div>
</div>
<div class="card flush">
  <table class="table">
    <thead><tr><th>Tên trang</th><th>Đường dẫn</th><th>Danh sách trên trang</th><th>Đã chỉnh</th><th class="r">Thao tác</th></tr></thead>
    <tbody>
    <?php foreach (cms_pages() as $slug => $p): $n = (int)($counts[$slug] ?? 0); ?>
      <tr>
        <td><a class="strong" href="<?= url("pages/$slug") ?>"><?= e($p['label']) ?></a></td>
        <td class="mono muted">/<?= e($p['vi']) ?><br>/<?= e($p['en']) ?></td>
        <td><?= $lists[$slug] ?? [] ? e(implode(', ', array_unique($lists[$slug]))) : '<span class="muted">—</span>' ?></td>
        <td><?= $n ? '<span class="pill pill-published">' . $n . ' trường</span>' : '<span class="pill">Nội dung gốc</span>' ?></td>
        <td class="r nowrap">
          <a class="btn btn-sm" href="<?= url("pages/$slug") ?>">Sửa</a>
          <a class="icon-btn" href="/<?= e($p['vi']) ?>" target="_blank" rel="noopener" title="Xem trang" aria-label="Xem <?= e($p['label']) ?>"><?= icon('eye') ?></a>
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
