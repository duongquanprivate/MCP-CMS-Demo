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
            <?php $groupShown = false; foreach ($i18n as $name => $f): $id = "d-$name-$l"; $v = $val($name, $l); ?>
              <?php if (($f['group'] ?? '') === 'seo' && !$groupShown): $groupShown = true; ?>
                <div class="panel-h"><h3>SEO</h3><small class="muted">Để trống thì dùng tiêu đề và tóm tắt bài viết.</small></div>
              <?php endif ?>
              <?php if ($f['type'] === 'richtext'): ?>
                <div class="fld"><span id="<?= $id ?>-l"><?= e($f['label']) ?></span>
                  <textarea id="<?= $id ?>" name="d[<?= $name ?>][<?= $l ?>]" rows="12" lang="<?= $l ?>" class="mono" data-richtext aria-labelledby="<?= $id ?>-l"><?= e($v) ?></textarea>
                </div>
                <?php continue; endif ?>
              <label class="fld" for="<?= $id ?>"><span><?= e($f['label']) ?><?= !empty($f['required']) && $l === 'vi' ? ' <i class="req">*</i>' : '' ?></span>
                <?php if ($f['type'] === 'text'): ?>
                  <input id="<?= $id ?>" name="d[<?= $name ?>][<?= $l ?>]" value="<?= e($v) ?>" lang="<?= $l ?>"<?= ($f['group'] ?? '') === 'seo' ? ' data-count="60"' : '' ?><?= !empty($f['required']) && $l === 'vi' ? ' required' : '' ?> placeholder="<?= $l === 'en' ? e($val($name, 'vi')) : '' ?>">
                <?php else: ?>
                  <textarea id="<?= $id ?>" name="d[<?= $name ?>][<?= $l ?>]" rows="<?= $f['type'] === 'specs' ? 7 : textarea_rows($v, ($f['group'] ?? '') === 'seo' ? 2 : 4) ?>" lang="<?= $l ?>" data-autosize<?= ($f['group'] ?? '') === 'seo' ? ' data-count="160"' : '' ?><?= $f['type'] === 'specs' ? ' class="mono"' : '' ?><?= !empty($f['required']) && $l === 'vi' ? ' required' : '' ?>><?= e($v) ?></textarea>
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
      <?php foreach ($shared as $name => $f): if (!in_array($f['type'], ['slug', 'date'], true)) continue; ?>
        <section class="card">
          <label class="fld"><span><?= e($f['label']) ?></span>
            <?php if ($f['type'] === 'date'): ?>
              <input type="date" name="d[<?= $name ?>]" value="<?= e($val($name)) ?>">
            <?php else: ?>
              <span class="slug-in"><span class="muted mono"><?= e($def['urls']['vi'] ?? '/') ?></span><input name="d[<?= $name ?>]" value="<?= e($val($name)) ?>" pattern="[a-z0-9-]*" spellcheck="false" placeholder="tự tạo từ tiêu đề"></span>
              <small class="muted">Chỉ chữ thường không dấu, số và gạch ngang. Để trống để tự tạo.</small>
            <?php endif ?>
          </label>
        </section>
      <?php endforeach ?>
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
        <?php if (!$isNew && !empty($def['urls']) && $val('slug') !== ''): ?>
          <p class="small" style="margin-top:10px"><b>Trang bài viết</b><br>
            <?php foreach (CMS_LANGS as $l => $ln): $u = $def['urls'][$l] . $val('slug'); ?>
              <a href="<?= e($u) ?><?= $status !== 'published' ? '?preview=1' : '' ?>" target="_blank" rel="noopener"><?= e($u) ?></a><br>
            <?php endforeach ?>
            <?php if ($status !== 'published'): ?><span class="muted">Bản nháp: chỉ bạn xem được khi đang đăng nhập.</span><?php endif ?></p>
        <?php endif ?>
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
