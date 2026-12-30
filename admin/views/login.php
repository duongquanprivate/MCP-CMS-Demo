<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Đăng nhập · Mercury Lines CMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/admin.css?v=1">
</head>
<body class="login-page">
  <main class="login">
    <section class="login-form">
      <img class="login-logo" src="/assets/ml/Logo-Header.svg" alt="Mercury Lines" width="150" height="25">
      <div class="login-box">
        <h1>Đăng nhập quản trị</h1>
        <p class="muted">Quản lý nội dung website Mercury Lines.</p>
        <?php if ($error): ?><p class="alert err" role="alert"><?= e($error) ?></p><?php endif ?>
        <form method="post" action="/admin/login">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <label class="fld"><span>Email</span><input type="email" name="email" value="<?= e($email) ?>" required autocomplete="username" autofocus></label>
          <label class="fld"><span>Mật khẩu</span><input type="password" name="password" required autocomplete="current-password"></label>
          <button class="btn btn-primary btn-block">Đăng nhập</button>
        </form>
      </div>
      <p class="muted small">© <?= date('Y') ?> Mercury Lines · <a href="/">Về trang chủ</a></p>
    </section>
    <aside class="login-art" aria-hidden="true">
      <img src="/assets/ml/hero-port.jpg" alt="">
      <div class="login-quote"><b>Một nơi cho mọi nội dung</b><span>Trang, tin tức, đội tàu, đội ngũ và hộp thư liên hệ, bằng tiếng Việt và tiếng Anh.</span></div>
    </aside>
  </main>
</body>
</html>
