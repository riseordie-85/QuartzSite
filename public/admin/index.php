<?php
// The Quartz admin page: one sign-in for everything the site keeps on the
// server rather than in the repo.
//
//   QuartzInk extras   wallpapers, overlays and fonts (/extras/, extras.php)
//   Launcher themes    Quartz Launcher themes (/themes/, themes.php)
//   Stats              the counter's daily totals (/count/, stats.php)
//
// The password comes from the EXTRAS_ADMIN_PASSWORD repository secret: the
// deploy writes its hash to config.php. Written for PHP 7.4 and newer.

declare(strict_types=1);

require __DIR__ . '/common.php';
require __DIR__ . '/extras.php';
require __DIR__ . '/themes.php';
require __DIR__ . '/stats.php';

const SECTIONS = [
    'themes' => ['label' => 'Launcher themes', 'view' => '/themes/', 'viewLabel' => 'View themes'],
    'extras' => ['label' => 'QuartzInk extras', 'view' => '/extras/', 'viewLabel' => 'View extras'],
    'stats' => ['label' => 'Stats', 'view' => '/counts/', 'viewLabel' => 'What visitors are told'],
];

session_set_cookie_params([
    'path' => '/admin/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$hash = config_hash();
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$loggedIn = !empty($_SESSION['admin']);
$loginError = null;
$section = (string)($_POST['section'] ?? $_GET['section'] ?? 'themes');
if (!isset(SECTIONS[$section])) {
    $section = 'themes';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // PHP drops the whole form (token and all) when it's over post_max_size, so this comes first.
    flash('That upload is larger than the server allows (' . ini_get('post_max_size') . ' in all). Try fewer or smaller files.', true);
    redirect_self();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'login' && $hash !== null) {
        check_csrf();
        if (login_blocked($ip)) {
            $loginError = 'Too many tries. Wait 15 minutes.';
        } elseif (password_verify((string)($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect_self();
        } else {
            note_login_failure($ip);
            sleep(1);
            $loginError = 'Wrong password.';
        }
    } elseif ($loggedIn) {
        check_csrf();
        try {
            if ($action === 'logout') {
                $_SESSION = [];
                session_destroy();
            } elseif ($section === 'stats') {
                // Stats has nothing to change.
            } elseif ($section === 'themes') {
                $result = themes_action($action);
                is_array($result) ? flash($result[0], false, $result[1]) : flash($result);
            } else {
                switch ($action) {
                    case 'add':
                        flash(add_item());
                        break;
                    case 'edit':
                        flash(edit_item());
                        break;
                    case 'delete':
                        flash(delete_item());
                        break;
                    case 'convert':
                        flash(convert_item());
                        break;
                }
            }
        } catch (Throwable $e) {
            flash($e->getMessage(), true);
        }
        redirect_self();
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Admin | Quartz</title>
  <link rel="icon" href="/favicon.svg" type="image/svg+xml">
  <style>
    :root { color-scheme: dark; --bg: #1e1a2e; --raised: #27223a; --deep: #17142a; --text: #ece8f4; --muted: #ada6c2; --line: rgb(236 232 244 / 0.16); --stone: #b39cf0; --bad: #f4a7b9; }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--bg); color: var(--text); font: 380 16px/1.55 Jost, system-ui, sans-serif; }
    .wrap { max-width: 60rem; margin: 0 auto; padding: 1.5rem clamp(1rem, 4vw, 2rem) 4rem; }
    header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem; }
    header form { display: flex; align-items: center; gap: 1rem; }
    h1 { font-weight: 340; font-size: 1.8rem; margin: 0; }
    h2 { font-weight: 400; font-size: 1.25rem; margin: 0 0 1rem; }
    a { color: inherit; }
    .tabs { display: inline-flex; gap: 0.25rem; padding: 0.25rem; border-radius: 999px; border: 1px solid var(--line); margin-bottom: 1.25rem; }
    .tabs a { text-decoration: none; padding: 0.45rem 1.05rem; border-radius: 999px; color: var(--muted); }
    .tabs a[aria-current] { background: var(--stone); color: #17142a; font-weight: 500; }
    .card { background: var(--raised); border: 1px solid var(--line); border-radius: 18px; padding: 1.25rem; margin-bottom: 1.25rem; }
    label { display: block; font-size: 0.9rem; color: var(--muted); margin: 0.75rem 0 0.3rem; }
    label.check { display: flex; align-items: center; gap: 0.5rem; }
    .optional { color: var(--muted); opacity: 0.75; }
    input[type=text], input[type=url], input[type=password], select, textarea { width: 100%; padding: 0.6rem 0.75rem; border-radius: 10px; border: 1px solid var(--line); background: var(--deep); color: var(--text); font: inherit; }
    textarea { resize: vertical; min-height: 4.5rem; }
    input[type=file] { width: 100%; color: var(--muted); }
    .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 1rem; }
    button { font: inherit; font-weight: 500; border-radius: 10px; padding: 0.55rem 1.1rem; border: 1px solid var(--line); background: var(--deep); color: var(--text); cursor: pointer; }
    button:disabled { opacity: 0.4; cursor: default; }
    button.primary { background: var(--stone); border-color: var(--stone); color: #17142a; }
    button.danger { color: var(--bad); }
    .actions { margin-top: 1rem; display: flex; gap: 0.6rem; flex-wrap: wrap; }
    .note { color: var(--muted); font-size: 0.9rem; margin: 0.5rem 0 0; }
    .desc { margin: 0.4rem 0 0; white-space: pre-line; font-size: 0.95rem; }
    .flash { padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 1.25rem; background: rgb(142 209 168 / 0.15); border: 1px solid rgb(142 209 168 / 0.4); }
    .flash.warn, .warn { background: rgb(242 198 109 / 0.12); border-color: rgb(242 198 109 / 0.45); }
    p.warn { margin: 0.4rem 0 0; padding: 0.4rem 0.65rem; border-radius: 8px; border: 1px solid rgb(242 198 109 / 0.45); color: #f2c66d; font-size: 0.85rem; }
    .flash.error { background: rgb(244 167 185 / 0.12); border-color: rgb(244 167 185 / 0.45); }
    .items { display: grid; gap: 0.75rem; }
    .item { display: grid; grid-template-columns: 96px 1fr; gap: 1rem; padding: 0.75rem; border: 1px solid var(--line); border-radius: 14px; background: var(--deep); }
    .thumb { width: 96px; height: 120px; border-radius: 8px; background: #fff; object-fit: contain; }
    .thumb.photo { height: 170px; object-fit: cover; background: #27223a; }
    .thumb.none { display: grid; place-items: center; color: #555; font-size: 0.8rem; }
    .tag { display: inline-block; font-size: 0.75rem; padding: 0.1rem 0.55rem; border-radius: 99px; border: 1px solid var(--line); color: var(--muted); margin-left: 0.4rem; }
    .swatches { display: inline-flex; gap: 0.25rem; margin-left: 0.5rem; vertical-align: middle; }
    .swatches i { width: 0.9rem; height: 0.9rem; border-radius: 50%; box-shadow: inset 0 0 0 1px rgb(255 255 255 / 0.25); }
    form.inline { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 0.6rem; }
    form.inline button { font-size: 0.8rem; padding: 0.25rem 0.75rem; }
    .convert { display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; margin: 0.3rem 0 0; font-size: 0.85rem; }
    .convert button { font-size: 0.8rem; padding: 0.2rem 0.7rem; }
    .status.good { color: #9fe0b8; }
    .status.pending { color: var(--stone); }
    .status.bad { color: var(--bad); }
    details summary { cursor: pointer; color: var(--muted); font-size: 0.9rem; margin-top: 0.6rem; }
    .login { max-width: 22rem; margin: 15vh auto 0; }
    [hidden] { display: none !important; }
    @media (max-width: 560px) { .grid2 { grid-template-columns: 1fr; } }
  </style>
</head>
<body>
<div class="wrap">
<?php if ($hash === null): ?>
  <div class="card login">
    <h1>Admin</h1>
    <p class="note">Not set up yet. Add a repository secret named <code>EXTRAS_ADMIN_PASSWORD</code> to the QuartzSite repo on GitHub, then run the deploy again.</p>
  </div>
<?php elseif (!$loggedIn): ?>
  <form class="card login" method="post">
    <h1>Admin</h1>
    <?php if ($loginError): ?><div class="flash error" role="alert"><?= h($loginError) ?></div><?php endif; ?>
    <label for="password">Password</label>
    <input type="password" id="password" name="password" autocomplete="current-password" required autofocus>
    <input type="hidden" name="action" value="login">
    <input type="hidden" name="section" value="<?= h($section) ?>">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div class="actions"><button class="primary">Sign in</button></div>
  </form>
<?php else: ?>
  <header>
    <h1>Quartz admin</h1>
    <form method="post">
      <a href="<?= h(SECTIONS[$section]['view']) ?>"><?= h(SECTIONS[$section]['viewLabel']) ?></a>
      <input type="hidden" name="action" value="logout">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button>Sign out</button>
    </form>
  </header>

  <nav class="tabs" aria-label="Sections">
    <?php foreach (SECTIONS as $key => $info): ?>
      <a href="?section=<?= h($key) ?>"<?= $key === $section ? ' aria-current="page"' : '' ?>><?= h($info['label']) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($flash): ?><div class="flash<?= $flash['error'] ? ' error' : (!empty($flash['warn']) ? ' warn' : '') ?>" role="status"><?= h($flash['message']) ?></div><?php endif; ?>

  <?php if ($section === 'themes') { themes_view(); } elseif ($section === 'stats') { stats_view(); } else { extras_view(); } ?>
<?php endif; ?>
</div>
</body>
</html>
