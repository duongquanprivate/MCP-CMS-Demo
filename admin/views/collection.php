<?php
$title = $def['label'];
$crumbs = [['Nội dung', null], [$def['label'], null]];
$actions = '<a class="btn btn-primary" href="' . url("c/$c/new") . '">' . icon('plus') . 'Thêm ' . e($def['singular']) . '</a>';
$imgField = null;
$sub = [];
$alts = array_filter(array_column($def['fields'], 'alt'));
foreach ($def['fields'] as $name => $f) {
    if ($f['type'] === 'image' && !$imgField) $imgField = $name;
    if ($name !== $def['title'] && in_array($f['type'], ['text', 'select', 'date'], true) && empty($f['group']) && count($sub) < 2 && empty($f['hide_empty']) && !in_array($name, $alts, true)) $sub[] = $name;
}
$canSort = $status === null && $q === '';
$page = cms_pages()[$def['page']];
$published = count(array_filter($items, fn($i) => $i['status'] === 'published'));
?>
<div class="page-head">
  <div>
    <h1><?= e($def['label']) ?></h1>
    <p class="muted"><?= $all ?> <?= e($def['singular']) ?>, hiển thị trên trang <a href="/<?= e($page['vi']) ?>" target="_blank" rel="noopener"><?= e($page['label']) ?></a><?= $c === 'partners' ? ' và Về chúng tôi' : '' ?>. <?= $canSort && count($items) > 1 ? 'Kéo biểu tượng ⋮⋮ để đổi thứ tự.' : '' ?></p>
  </div>
</div>
<div class="toolbar">
  <nav class="seg" aria-label="Lọc theo trạng thái">
    <a href="<?= url("c/$c", array_filter(['q' => $q])) ?>"<?= $status === null ? ' class="on"' : '' ?>>Tất cả</a>
    <?php foreach (CMS_STATUSES as $s => $l): ?><a href="<?= url("c/$c", array_filter(['status' => $s, 'q' => $q])) ?>"<?= $status === $s ? ' class="on"' : '' ?>><?= e($l) ?></a><?php endforeach ?>
  </nav>
  <form class="search" method="get" action="<?= url("c/$c") ?>" role="search">
    <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
    <?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm trong <?= e(mb_strtolower($def['label'])) ?>" aria-label="Tìm kiếm">
  </form>
</div>
<div class="card flush">
  <?php if (!$items): ?>
    <div class="empty-state">
      <?= icon('search') ?>
      <h3><?= $q !== '' || $status ? 'Không có kết quả phù hợp' : 'Chưa có ' . e($def['singular']) . ' nào' ?></h3>
      <p class="muted"><?= $q !== '' || $status ? 'Thử từ khoá khác hoặc bỏ bộ lọc.' : 'Thêm mục đầu tiên, nó sẽ hiện ngay trên website.' ?></p>
      <a class="btn btn-primary" href="<?= url("c/$c/new") ?>"><?= icon('plus') ?>Thêm <?= e($def['singular']) ?></a>
    </div>
  <?php else: ?>
  <table class="table" <?= $canSort ? 'data-sortable data-url="' . e(url("c/$c")) . '"' : '' ?>>
    <thead><tr>
      <?php if ($canSort): ?><th class="w-grip"><span class="sr">Thứ tự</span></th><?php endif ?>
      <th><?= e($def['fields'][$def['title']]['label']) ?></th>
      <?php foreach ($sub as $s): ?><th><?= e($def['fields'][$s]['label']) ?></th><?php endforeach ?>
      <th>Trạng thái</th><th>Cập nhật</th><th class="r"><span class="sr">Thao tác</span></th>
    </tr></thead>
    <tbody>
    <?php foreach ($items as $it): ?>
      <tr data-id="<?= $it['id'] ?>">
        <?php if ($canSort): ?><td class="grip" draggable="true" title="Kéo để đổi thứ tự"><?= icon('grip') ?></td><?php endif ?>
        <td>
          <a class="cell-title" href="<?= url("c/$c/{$it['id']}") ?>">
            <?php if ($imgField): $src = (string)($it['data'][$imgField] ?? ''); ?>
              <span class="thumb<?= $c === 'partners' ? ' contain' : '' ?>"><?php if ($src !== ''): ?><img src="<?= e(img_src($src)) ?>" alt="" loading="lazy"><?php endif ?></span>
            <?php endif ?>
            <span><?= e(item_title($c, $it)) ?><?php $enT = item_title($c, $it, 'en'); if ($enT !== '(chưa có tiêu đề)' && $enT !== item_title($c, $it)): ?><small><?= e($enT) ?></small><?php endif ?></span>
          </a>
        </td>
        <?php foreach ($sub as $s): $f = $def['fields'][$s]; $v = $it['data'][$s] ?? ''; $v = is_array($v) ? ($v['vi'] ?? '') : $v; ?>
          <td><?= $f['type'] === 'select' ? '<span class="tag">' . e($f['options'][$v] ?? $v) . '</span>' : e($v) ?></td>
        <?php endforeach ?>
        <td><?= status_pill($it['status']) ?></td>
        <td class="muted nowrap" title="<?= e(local_time($it['updated_at'])) ?>"><?= e(time_ago($it['updated_at'])) ?></td>
        <td class="r"><a class="btn btn-sm" href="<?= url("c/$c/{$it['id']}") ?>">Sửa</a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>
</div>
<?php if ($items && $published < count($items)): ?><p class="muted small">Bản nháp không hiện trên website.</p><?php endif ?>
