<?php
$title = 'Cài đặt';
$crumbs = [['Cài đặt', null]];
$isAdmin = $user['role'] === 'admin';
$tabs = ['profile' => 'Tài khoản'] + ($isAdmin && empty($user['must_change_password']) ? ['api' => 'API & MCP', 'users' => 'Người dùng'] : []);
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
      <div><h2>Đổi mật khẩu</h2><p class="muted"><?= !empty($user['must_change_password']) ? '<b>Bạn đang dùng mật khẩu tạm.</b> Nhập mật khẩu tạm vào ô "hiện tại" và đặt mật khẩu mới.' : '' ?> Ít nhất 10 ký tự.</p></div>
      <form class="card" method="post"><?= $csrf ?><input type="hidden" name="action" value="password"><input type="hidden" name="tab" value="profile">
        <label class="fld"><span>Mật khẩu hiện tại</span><input type="password" name="current" required autocomplete="current-password"></label>
        <label class="fld"><span>Mật khẩu mới</span><input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
        <label class="fld"><span>Nhập lại mật khẩu mới</span><input type="password" name="confirm" required minlength="10" autocomplete="new-password"></label>
        <button class="btn btn-primary">Đổi mật khẩu</button>
      </form>
    </section>
  <?php elseif ($tab === 'api'): $mcpUrl = mcp_resource(); ?>
    <section class="set-row">
      <div><h2>Kết nối MCP</h2><p class="muted">Cho trợ lý AI (Claude, ChatGPT, Cursor, VS Code, Kiro…) đọc và sửa toàn bộ nội dung website bằng câu lệnh. Đăng nhập bằng OAuth, không cần chép token.</p></div>
      <div>
        <div class="card">
          <label class="fld sm"><span>Địa chỉ MCP server</span></label>
          <div class="mcp-url"><input class="mono copy" value="<?= e($mcpUrl) ?>" readonly data-copy aria-label="Địa chỉ MCP server"></div>
          <ol class="mcp-steps small">
            <li><b>Claude</b> (claude.ai / Desktop): Settings → Connectors → Add custom connector → dán địa chỉ trên.</li>
            <li><b>ChatGPT</b>: Settings → Apps &amp; Connectors → Create (Developer mode) → dán địa chỉ, Authentication: OAuth.</li>
            <li><b>Cursor / VS Code / Kiro</b>: thêm vào cấu hình MCP <code>{"mcpServers":{"mercury-cms":{"url":"<?= e($mcpUrl) ?>"}}}</code> (VS Code dùng khoá <code>servers</code> và <code>"type":"http"</code>).</li>
            <li>Ứng dụng mở trang đăng nhập của CMS. Đăng nhập, chọn quyền, bấm <b>Cho phép</b>. Xong.</li>
          </ol>
          <p class="muted small" style="margin-top:10px">Ví dụ câu lệnh: “Đổi số hotline trên toàn site thành 0909 123 456”, “Thêm tin tuyển dụng Thuyền trưởng ở Hải Phòng, dịch sang tiếng Anh”, “Ẩn tàu M. ISAAC”.</p>
        </div>
        <div class="card flush">
          <table class="table">
            <thead><tr><th>Ứng dụng đã kết nối</th><th>Tài khoản</th><th>Quyền</th><th>Dùng lần cuối</th><th class="r"><span class="sr">Thao tác</span></th></tr></thead>
            <tbody>
            <?php if (!$grants): ?><tr><td colspan="5" class="muted">Chưa có ứng dụng nào kết nối qua OAuth.</td></tr><?php endif ?>
            <?php foreach ($grants as $g): ?>
              <tr>
                <td><b><?= e($g['client_name']) ?></b><small class="muted block">kết nối <?= e(local_time($g['created_at'], 'd/m/Y')) ?><?= $g['kind'] === 'cimd' ? ' · ' . e(parse_url($g['client_id'], PHP_URL_HOST) ?: '') : '' ?></small></td>
                <td class="muted"><?= e($g['email']) ?></td>
                <td><span class="tag"><?= str_contains($g['scope'], 'cms:write') ? 'Đọc + sửa' : 'Chỉ đọc' ?></span></td>
                <td class="muted"><?= e(time_ago($g['last_used_at'] ?? $g['created_at'])) ?></td>
                <td class="r"><form method="post"><?= $csrf ?><input type="hidden" name="action" value="oauth_revoke"><input type="hidden" name="tab" value="api"><input type="hidden" name="family" value="<?= e($g['family']) ?>"><button class="btn btn-sm" data-confirm="Ngắt kết nối “<?= e($g['client_name']) ?>”? Ứng dụng sẽ phải đăng nhập lại.">Ngắt kết nối</button></form></td>
              </tr>
            <?php endforeach ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
    <section class="set-row">
      <div><h2>API token</h2><p class="muted">Cho script hoặc công cụ không hỗ trợ OAuth: dùng với JSON API, hoặc gửi kèm header Authorization khi kết nối MCP. Token chỉ hiện một lần khi tạo.</p>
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
                <td class="muted"><?= $t['revoked_at'] ? 'Đã thu hồi' : (!empty($t['expires_at']) && $t['expires_at'] <= now() ? 'Đã hết hạn' : e(time_ago($t['last_used_at']))) ?>
                  <?php if (!$t['revoked_at'] && !empty($t['expires_at']) && $t['expires_at'] > now()): ?><small class="block">hết hạn <?= e(local_time($t['expires_at'], 'd/m/Y')) ?></small><?php endif ?></td>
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
            <thead><tr><th>Tên</th><th>Email</th><th>Vai trò</th><th>Đăng nhập gần nhất</th><th class="r">Mật khẩu</th></tr></thead>
            <tbody><?php foreach ($users as $u): ?><tr><td><b><?= e($u['name']) ?></b></td><td><?= e($u['email']) ?></td><td><span class="tag"><?= $u['role'] === 'admin' ? 'Quản trị viên' : 'Biên tập viên' ?></span></td><td class="muted"><?= e(time_ago($u['last_login_at'])) ?></td>
              <td class="r">
                <?php if ((int)$u['id'] === (int)$user['id']): ?><span class="muted small">Đổi ở tab Tài khoản</span>
                <?php else: ?>
                  <?php if (!empty($u['must_change_password'])): ?><span class="tag">Chờ đổi mật khẩu</span><?php endif ?>
                  <details class="reset-pw">
                    <summary class="btn btn-sm">Đặt lại</summary>
                    <form method="post"><?= $csrf ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="tab" value="users"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <label class="fld sm"><span>Mật khẩu tạm mới cho <?= e($u['email']) ?></span>
                        <input type="text" name="temp" minlength="10" autocomplete="off" spellcheck="false" placeholder="Để trống để tự tạo ngẫu nhiên"></label>
                      <button class="btn btn-sm btn-primary" data-confirm="Đặt lại mật khẩu của <?= e($u['email']) ?>? Họ sẽ phải đổi mật khẩu khi đăng nhập.">Đặt mật khẩu tạm</button>
                    </form>
                  </details>
                <?php endif ?>
              </td></tr><?php endforeach ?></tbody>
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
