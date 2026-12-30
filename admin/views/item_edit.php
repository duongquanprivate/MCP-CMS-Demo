<?php
$isNew = empty($item['id']);
$heading = $isNew ? 'Thêm ' . $def['singular'] : item_title($c, $item);
$title = $heading;
$crumbs = [[$def['label'], url("c/$c")], [$isNew ? 'Thêm mới' : 'Chỉnh sửa', null]];
$page = cms_pages()[$def['page']];
$data = $item['data'] ?? [];
$status = $item['status'] ?? 'published';
$val = fn(string $n, ?string $l = null) => (string)($l ? ($data[$n][$l] ?? '') : (is_array($data[$n] ?? null) ? '' : ($data[$n] ?? '')));
$i18n = array_filter($def['fields'], fn($f) => !empty($f['i18n']));
$shared = array_filter($def['fields'], fn($f) => empty($f['i18n']));
?>
<form method="post" class="editor" data-dirty-form>
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div class="page-head">
    <div><h1><?= e($heading) ?></h1>
      <p class="muted"><?= $isNew ? 'Điền nội dung tiếng Việt (bắt buộc) và tiếng Anh. Để trống tiếng Anh thì trang EN dùng nội dung tiếng Việt.' : 'Tạo ' . e(local_time($item['created_at'] ?? null)) . ' · cập nhật ' . e(time_ago($item['updated_at'] ?? null)) ?></p></div>
  </div>
  <?php if ($errors): ?><div class="alert err" role="alert"><b>Chưa lưu được:</b><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach ?></ul></div><?php endif ?>
  <div class="item-layout">
    <div class="item-main">
      <section class="card">
        <div class="lang-tabs" role="tablist">
          <?php foreach (CMS_LANGS as $l => $ln): ?><button type="button" role="tab" data-lang-tab="<?= $l ?>" aria-selected="<?= $l === 'vi' ? 'true' : 'false' ?>"><?= e($ln) ?></button><?php endforeach ?>
        </div>
        <?php foreach (CMS_LANGS as $l => $ln): ?>
          <div class="lang-panel" data-lang-panel="<?= $l ?>"<?= $l === 'vi' ? '' : ' hidden' ?>>
            <?php foreach ($i18n as $name => $f): $id = "d-$name-$l"; $v = $val($name, $l); ?>
              <label class="fld" for="<?= $id ?>"><span><?= e($f['label']) ?><?= !empty($f['required']) && $l === 'vi' ? ' <i class="req">*</i>' : '' ?></span>
                <?php if ($f['type'] === 'text'): ?>
                  <input id="<?= $id ?>" name="d[<?= $name ?>][<?= $l ?>]" value="<?= e($v) ?>" lang="<?= $l ?>"<?= !empty($f['required']) && $l === 'vi' ? ' required' : '' ?> placeholder="<?= $l === 'en' ? e($val($name, 'vi')) : '' ?>">
                <?php else: ?>
                  <textarea id="<?= $id ?>" name="d[<?= $name ?>][<?= $l ?>]" rows="<?= $f['type'] === 'specs' ? 7 : textarea_rows($v, 4) ?>" lang="<?= $l ?>" data-autosize<?= $f['type'] === 'specs' ? ' class="mono"' : '' ?><?= !empty($f['required']) && $l === 'vi' ? ' required' : '' ?>><?= e($v) ?></textarea>
                  <?php if ($f['type'] === 'specs'): ?><small class="muted">Ví dụ: <code>Capacity | 1056 TEU</code></small><?php endif ?>
                <?php endif ?>
              </label>
            <?php endforeach ?>
          </div>
        <?php endforeach ?>
      </section>
      <?php foreach ($shared as $name => $f): if ($f['type'] !== 'image') continue; ?>
        <section class="card">
          <div class="card-head"><h2><?= e($f['label']) ?></h2></div>
          <?= image_input("d[$name]", $val($name), "d-$name") ?>
        </section>
      <?php endforeach ?>
    </div>
    <aside class="item-side">
      <section class="card">
        <div class="card-head"><h2>Trạng thái</h2></div>
        <?php foreach (CMS_STATUSES as $s => $l): ?>
          <label class="radio"><input type="radio" name="status" value="<?= $s ?>"<?= $status === $s ? ' checked' : '' ?>><span><b><?= e($l) ?></b><small><?= $s === 'published' ? 'Hiện trên website' : 'Chỉ thấy trong trang quản trị' ?></small></span></label>
        <?php endforeach ?>
      </section>
      <?php foreach ($shared as $name => $f): if ($f['type'] !== 'select') continue; ?>
        <section class="card">
          <label class="fld"><span><?= e($f['label']) ?></span>
            <select name="d[<?= $name ?>]"><?php foreach ($f['options'] as $ov => $ol): ?><option value="<?= e($ov) ?>"<?= $val($name) === (string)$ov ? ' selected' : '' ?>><?= e($ol) ?></option><?php endforeach ?></select>
          </label>
        </section>
      <?php endforeach ?>
      <section class="card">
        <div class="card-head"><h2>Hiển thị tại</h2></div>
        <p class="small"><a href="/<?= e($page['vi']) ?>" target="_blank" rel="noopener">/<?= e($page['vi']) ?></a><br><a href="/<?= e($page['en']) ?>" target="_blank" rel="noopener">/<?= e($page['en']) ?></a></p>
      </section>
      <?php if (!$isNew): ?>
        <button class="btn btn-danger btn-block" name="action" value="delete" formnovalidate data-confirm="Xoá <?= e($def['singular']) ?> này? Không thể hoàn tác."><?= icon('trash') ?>Xoá <?= e($def['singular']) ?></button>
      <?php endif ?>
    </aside>
  </div>
  <div class="savebar<?= $isNew || $errors ? ' show' : '' ?>" data-savebar>
    <span><?= $isNew ? 'Mục mới chưa được lưu' : 'Bạn có thay đổi chưa lưu' ?></span>
    <a class="btn btn-ghost" href="<?= url("c/$c") ?>">Huỷ</a>
    <button class="btn btn-primary" name="action" value="save"><?= $isNew ? 'Tạo ' . e($def['singular']) : 'Lưu thay đổi' ?></button>
  </div>
</form>
