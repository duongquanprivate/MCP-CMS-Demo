<?php
$title = 'Nhập trang mới';
$crumbs = [['Website', null], ['Trang', url('pages')], ['Nhập trang mới', null]];
$mcp = site_url() . '/mcp';
?>
<div class="page-head">
  <div><h1>Nhập trang mới từ thiết kế HTML/CSS</h1>
    <p class="muted">Bạn đưa thư mục thiết kế cho trợ lý AI (Claude, ChatGPT) đã kết nối với CMS. AI đọc cấu trúc, tạo các trường chỉnh sửa và đăng trang kèm khả năng sửa. Ảnh và font có thể thả ở đây để AI không phải gửi từng tệp.</p></div>
</div>
<div class="card" style="padding:20px">
  <h2>1. Thả thư mục thiết kế</h2>
  <p class="muted small">Chọn tên trang (slug), rồi thả cả thư mục. Giữ nguyên cấu trúc thư mục. Chỉ nhận <?= e(implode(', ', $types)) ?>; các tệp .html được bỏ qua (AI gửi HTML trực tiếp).</p>
  <div style="display:flex;gap:10px;align-items:center;margin:14px 0">
    <label class="fld sm" style="margin:0"><span>Slug trang</span><input id="impSlug" value="<?= e($slug) ?>" placeholder="vd: bang-gia" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="48" spellcheck="false"></label>
    <label class="btn" style="margin-top:20px">Chọn thư mục<input type="file" id="impDir" webkitdirectory directory multiple hidden></label>
    <label class="btn" style="margin-top:20px">Chọn tệp<input type="file" id="impFiles" multiple hidden></label>
  </div>
  <div class="dropzone" id="impDrop" data-dropzone-import style="border:2px dashed var(--line);border-radius:var(--r);padding:36px;text-align:center;color:var(--muted)">Thả thư mục hoặc tệp vào đây</div>
  <ul id="impLog" class="small" style="margin-top:12px"></ul>
</div>
<div class="card" style="padding:20px;margin-top:16px">
  <h2>2. Nhờ AI thêm trang</h2>
  <p class="muted small">Kết nối AI với CMS bằng địa chỉ <code><?= e($mcp) ?></code> (Claude: Settings → Connectors; ChatGPT: Developer mode → thêm MCP server). Cần tài khoản quản trị. Sau đó nhắn, ví dụ:</p>
  <pre class="mono" style="white-space:pre-wrap;background:var(--bg);padding:12px;border-radius:var(--r-sm)">Thêm trang này vào website. Dùng slug "bang-gia", tên "Bảng giá". Đọc hướng dẫn bằng get_page_authoring_guide trước, tải CSS/JS lên, kiểm tra rồi tạo trang ở dạng bản nháp và dịch sang tiếng Anh.</pre>
  <p class="muted small">Trang được lưu ở dạng bản nháp. Bạn xem và sửa trực quan trong CMS rồi bấm Đăng ở mục Trang.</p>
</div>
<?php if ($folders): ?>
<div class="card flush" style="margin-top:16px">
  <table class="table">
    <thead><tr><th>Thư mục (slug)</th><th>Số tệp</th><th>Dung lượng</th><th>Trang</th><th class="r"></th></tr></thead>
    <tbody>
    <?php foreach ($folders as $d => $f): ?>
      <tr><td class="mono"><?= e($d) ?></td><td><?= (int)$f['files'] ?></td><td><?= round($f['size'] / 1024) ?> KB</td>
        <td><?= $f['page'] ? '<a href="' . e(url("pages/$d")) . '">Đã có trang</a>' : '<span class="muted">Chưa có trang</span>' ?></td>
        <td class="r"><?php if (!$f['page']): ?><form method="post" action="<?= url('import/delete') ?>" class="inline"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="slug" value="<?= e($d) ?>"><button class="btn btn-sm btn-danger" data-confirm="Xoá toàn bộ tệp của thư mục này?">Xoá</button></form><?php endif ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
<?php endif ?>
<script src="/admin/import.js?v=1"></script>
