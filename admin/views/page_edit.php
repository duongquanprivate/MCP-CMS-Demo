<?php
$p = cms_pages()[$slug];
$title = $global ? 'Header & Footer' : $p['label'];
$crumbs = $global ? [['Website', null], ['Header & Footer', null]] : [['Trang', url('pages')], [$p['label'], null]];
$actions = '<a class="btn" href="/' . e($global ? 'index.html' : $p['vi']) . '" target="_blank" rel="noopener">' . icon('eye') . 'Xem VI</a>'
    . '<a class="btn" href="/' . e($global ? 'en/index.html' : $p['en']) . '" target="_blank" rel="noopener">' . icon('eye') . 'Xem EN</a>';
$vi = $langs['vi'];
$en = $langs['en'];
// Group fields by section, keeping document order. Header and footer are split for the globals page.
// Consecutive fields of the same section form one group; a section name seen again gets a number.
$groups = [];
$seen = [];
$prev = null;
foreach ($vi as $key => $f) {
    if ($f['section'] !== $prev) {
        $prev = $f['section'];
        $label = section_label($prev);
        $seen[$label] = ($seen[$label] ?? 0) + 1;
        $groups[] = ['label' => $seen[$label] > 1 ? "$label ({$seen[$label]})" : $label, 'fields' => []];
    }
    $groups[count($groups) - 1]['fields'][$key] = $f;
}
$changed = count(array_filter($vi, fn($f) => $f['changed'])) + count(array_filter($en, fn($f) => $f['changed']));
$n = 0;
?>
<form method="post" id="resetForm"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"></form>
<form method="post" class="editor" data-dirty-form>
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div class="page-head">
    <div>
      <h1><?= e($title) ?></h1>
      <p class="muted"><?= $global ? 'Dùng chung cho cả 8 trang. ' : '' ?><?= count($vi) ?> trường có thể sửa<?= $changed ? " · $changed đã chỉnh so với bản gốc" : '' ?>. Cột trái là tiếng Việt, cột phải là tiếng Anh.</p>
    </div>
  </div>
  <div class="ed-layout">
    <nav class="ed-toc" aria-label="Các phần của trang">
      <p class="side-h">Các phần</p>
      <?php foreach ($groups as $gk => $g): ?><a href="#sec-<?= ++$n ?>"><?= e($g['label']) ?><small><?= count($g['fields']) ?></small></a><?php endforeach ?>
      <?php if (!$global): ?>
        <?php foreach (cms_collections() as $c => $d): if ($d['page'] !== $slug && !($slug === 'about' && $c === 'partners')) continue; ?>
          <a class="toc-coll" href="<?= url("c/$c") ?>"><?= e($d['label']) ?> →</a>
        <?php endforeach ?>
      <?php endif ?>
    </nav>
    <div class="ed-main">
      <?php $n = 0; foreach ($groups as $g): ?>
        <section class="card ed-sec" id="sec-<?= ++$n ?>">
          <div class="card-head"><h2><?= e($g['label']) ?></h2></div>
          <div class="ed-cols-head"><span></span><span>Tiếng Việt</span><span>English</span></div>
          <?php foreach ($g['fields'] as $key => $f): $fe = $en[$key] ?? $f; $isChanged = $f['changed'] || $fe['changed']; ?>
            <div class="ed-row<?= $isChanged ? ' is-changed' : '' ?>">
              <div class="ed-label">
                <b><?= e(field_label($f)) ?></b>
                <code><?= e($key) ?></code>
                <?php if ($isChanged): ?><button class="link-btn" form="resetForm" name="reset" value="<?= e($key) ?>" data-confirm="Khôi phục nội dung gốc cho trường này (cả 2 ngôn ngữ)?">Khôi phục gốc</button><?php endif ?>
              </div>
              <?php if ($f['type'] === 'image' || $f['type'] === 'background'): ?>
                <div class="ed-span">
                  <?= image_input("f[vi][$key][value]", $f['value'], "f-$key") ?>
                  <?php if ($f['type'] === 'image'): ?>
                    <div class="ed-pair">
                      <label class="fld sm"><span>Mô tả ảnh (VI)</span><input name="f[vi][<?= e($key) ?>][alt]" value="<?= e($f['alt']) ?>"></label>
                      <label class="fld sm"><span>Alt text (EN)</span><input name="f[en][<?= e($key) ?>][alt]" value="<?= e($fe['alt']) ?>"></label>
                    </div>
                  <?php endif ?>
                </div>
              <?php else: ?>
                <?php foreach (['vi' => $f, 'en' => $fe] as $l => $ff): ?>
                  <div class="ed-cell">
                    <textarea name="f[<?= $l ?>][<?= e($key) ?>][value]" rows="<?= textarea_rows($ff['value']) ?>" lang="<?= $l ?>" aria-label="<?= e(field_label($f) . " $key ($l)") ?>" data-autosize><?= e($ff['value']) ?></textarea>
                    <?php if ($f['type'] === 'link'): ?>
                      <input class="href" name="f[<?= $l ?>][<?= e($key) ?>][href]" value="<?= e($ff['href']) ?>" spellcheck="false" aria-label="Đường dẫn <?= e("$key ($l)") ?>" placeholder="Đường dẫn">
                    <?php endif ?>
                  </div>
                <?php endforeach ?>
              <?php endif ?>
            </div>
          <?php endforeach ?>
        </section>
      <?php endforeach ?>
    </div>
  </div>
  <div class="savebar" data-savebar>
    <span>Bạn có thay đổi chưa lưu</span>
    <button type="reset" class="btn btn-ghost">Huỷ</button>
    <button class="btn btn-primary">Lưu thay đổi</button>
  </div>
</form>
