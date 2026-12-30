<?php
$title = 'Cài đặt';
$crumbs = [['Cài đặt', null]];
$isAdmin = $user['role'] === 'admin';
$tabs = ['profile' => 'Tài khoản'] + ($isAdmin ? ['api' => 'API & MCP', 'users' => 'Người dùng'] : []);
if (!isset($tabs[$tab])) $tab = 'profile';
$csrf = '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
$base = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
?>
<div class="page-head"><div><h1>Cài đặt</h1></div></div>
<div class="settings">
  <nav class="settings-nav" aria-label="Cài đặt">
    <?php foreach ($tabs as $k => $l): ?><a href="<?= url('settings', ['tab' => $k]) ?>"<?= $tab === $k ? ' class="on"' : '' ?>><?= icon(['profile' => 'team', 'api' => 'key', 'users' => 'team'][$k]) ?><?= e($l) ?></a><?php endforeach ?>
  </nav>
  <div class="settings-body">
  <?php if ($tab === 'profile'): ?>
    <section class="set-row">
      <div><h2>Thông tin</h2><p class="muted">Tài khoản đang đăng nhập.</p></div>
      <div class="card"><dl class="kv"><dt>Tên</dt><dd><?= e($user['name']) ?></dd><dt>Email</dt><dd><?= e($user['email']) ?></dd><dt>Vai trò</dt><dd><?= $isAdmin ? 'Quản trị viên' : 'Biên tập viên' ?></dd><dt>Đăng nhập lần trước</dt><dd><?= e(local_time($user['last_login_at'])) ?></dd></dl></div>
    </section>
    <section class="set-row">
      <div><h2>Đổi mật khẩu</h2><p class="muted">Ít nhất 10 ký tự.</p></div>
      <form class="card" method="post"><?= $csrf ?><input type="hidden" name="action" value="password"><input type="hidden" name="tab" value="profile">
        <label class="fld"><span>Mật khẩu hiện tại</span><input type="password" name="current" required autocomplete="current-password"></label>
        <label class="fld"><span>Mật khẩu mới</span><input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
        <label class="fld"><span>Nhập lại mật khẩu mới</span><input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label>
        <button class="btn btn-primary">Đổi mật khẩu</button>
      </form>
    </section>
  <?php elseif ($tab === 'api'): ?>
    <section class="set-row">
      <div><h2>API token</h2><p class="muted">Dùng cho MCP server hoặc công cụ khác đọc và sửa nội dung qua JSON API. Token chỉ hiện một lần khi tạo.</p>
        <p class="small"><code><?= e($base) ?>/api/v1</code></p></div>
      <div>
        <?php if ($newToken): ?>
          <div class="alert ok token-new"><b>Token mới (sao chép ngay, sẽ không hiện lại):</b>
            <input class="mono copy" value="<?= e($newToken) ?>" readonly data-copy aria-label="Token mới">
            <small>Gửi kèm header: <code>Authorization: Bearer &lt;token&gt;</code></small></div>
        <?php endif ?>
        <form class="card" method="post"><?= $csrf ?><input type="hidden" name="action" value="token"><input type="hidden" name="tab" value="api">
          <div class="ed-pair">
            <label class="fld"><span>Tên token</span><input name="name" required maxlength="120" placeholder="Ví dụ: MCP server"></label>
            <label class="fld"><span>Quyền</span><select name="scope"><option value="read">Chỉ đọc</option><option value="write">Đọc và ghi</option></select></label>
          </div>
          <button class="btn btn-primary"><?= icon('plus') ?>Tạo token</button>
        </form>
        <div class="card flush">
          <table class="table">
            <thead><tr><th>Tên</th><th>Token</th><th>Quyền</th><th>Dùng lần cuối</th><th class="r"><span class="sr">Thao tác</span></th></tr></thead>
            <tbody>
            <?php if (!$tokens): ?><tr><td colspan="5" class="muted">Chưa có token nào.</td></tr><?php endif ?>
            <?php foreach ($tokens as $t): ?>
              <tr class="<?= $t['revoked_at'] ? 'revoked' : '' ?>">
                <td><b><?= e($t['name']) ?></b><small class="muted block">tạo <?= e(local_time($t['created_at'], 'd/m/Y')) ?></small></td>
                <td class="mono"><?= e($t['prefix']) ?>…</td>
                <td><span class="tag"><?= $t['scope'] === 'write' ? 'Đọc + ghi' : 'Chỉ đọc' ?></span></td>
                <td class="muted"><?= $t['revoked_at'] ? 'Đã thu hồi' : e(time_ago($t['last_used_at'])) ?></td>
                <td class="r"><?php if (!$t['revoked_at']): ?><form method="post"><?= $csrf ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="tab" value="api"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm" data-confirm="Thu hồi token “<?= e($t['name']) ?>”? Ứng dụng đang dùng sẽ mất quyền truy cập.">Thu hồi</button></form><?php endif ?></td>
              </tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
        <details class="card api-doc"><summary>Ví dụ gọi API</summary>
<pre>curl -H "Authorization: Bearer $TOKEN" <?= e($base) ?>/api/v1/collections/news/items

curl -X PATCH -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"lang":"vi","fields":{"t4":"Tiêu đề mới"}}' <?= e($base) ?>/api/v1/pages/home</pre>
        </details>
      </div>
    </section>
  <?php else: ?>
    <section class="set-row">
      <div><h2>Người dùng</h2><p class="muted">Quản trị viên quản lý được token và người dùng. Biên tập viên sửa được nội dung.</p></div>
      <div>
        <div class="card flush">
          <table class="table">
            <thead><tr><th>Tên</th><th>Email</th><th>Vai trò</th><th>Đăng nhập gần nhất</th></tr></thead>
            <tbody><?php foreach ($users as $u): ?><tr><td><b><?= e($u['name']) ?></b></td><td><?= e($u['email']) ?></td><td><span class="tag"><?= $u['role'] === 'admin' ? 'Quản trị viên' : 'Biên tập viên' ?></span></td><td class="muted"><?= e(time_ago($u['last_login_at'])) ?></td></tr><?php endforeach ?></tbody>
          </table>
        </div>
        <form class="card" method="post"><?= $csrf ?><input type="hidden" name="action" value="user"><input type="hidden" name="tab" value="users">
          <h3>Thêm người dùng</h3>
          <div class="ed-pair">
            <label class="fld"><span>Họ tên</span><input name="name" required maxlength="120"></label>
            <label class="fld"><span>Email</span><input type="email" name="email" required></label>
          </div>
          <div class="ed-pair">
            <label class="fld"><span>Mật khẩu tạm</span><input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
            <label class="fld"><span>Vai trò</span><select name="role"><option value="editor">Biên tập viên</option><option value="admin">Quản trị viên</option></select></label>
          </div>
          <button class="btn btn-primary"><?= icon('plus') ?>Thêm người dùng</button>
        </form>
      </div>
    </section>
  <?php endif ?>
  </div>
</div>
