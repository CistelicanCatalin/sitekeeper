<?php
declare(strict_types=1);

// Three-step installer: database details -> tables -> first account.
// Once an account exists it refuses to run again.

require __DIR__ . '/app/bootstrap.php';
start_session();

$step = 'db';
$error = null;
$configFile = SK_ROOT . '/config.php';
$generated = null;

if (sk_config('db')) {
    try {
        db();
        $step = db_installed() && q_val('SELECT COUNT(*) FROM users') > 0 ? 'done' : 'account';
    } catch (Throwable $e) {
        $step = 'db';
        $error = 'config.php exists, but the database connection failed: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step !== 'done') {
    csrf_check();
    if ($step === 'db') {
        $cfg = [
            'host' => trim((string) $_POST['db_host']) ?: 'localhost',
            'port' => (int) ($_POST['db_port'] ?: 3306),
            'name' => trim((string) $_POST['db_name']),
            'user' => trim((string) $_POST['db_user']),
            'password' => (string) $_POST['db_password'],
        ];
        try {
            new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset=utf8mb4", $cfg['user'], $cfg['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\');
            $generated = "<?php\nreturn " . var_export([
                'db' => $cfg,
                'app_name' => 'SiteKeeper',
                'base_url' => $base,
                'timezone' => trim((string) $_POST['timezone']) ?: 'UTC',
                'cron_key' => bin2hex(random_bytes(16)),
            ], true) . ";\n";
            if (@file_put_contents($configFile, $generated) !== false) {
                redirect('install.php');
            }
            $error = 'The connection works, but config.php could not be written. Create it yourself with the content below, then reload this page.';
        } catch (Throwable $e) {
            $error = 'Could not connect to the database: ' . $e->getMessage();
        }
    } elseif ($step === 'account') {
        $email = mb_strtolower(trim((string) $_POST['email']));
        $password = (string) $_POST['password'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($password) < 10) {
            $error = 'Use a password of at least 10 characters.';
        } else {
            // Strip "-- comments" first: they may contain semicolons.
            $schema = preg_replace('~--[^\n]*~', '', (string) file_get_contents(SK_ROOT . '/schema.sql'));
            foreach (array_filter(array_map('trim', explode(';', $schema))) as $sql) {
                db()->exec($sql);
            }
            q('INSERT INTO users (email, password_hash, created_at) VALUES (?, ?, ?)', [$email, password_hash($password, PASSWORD_DEFAULT), now()]);
            $userId = (int) db()->lastInsertId();
            setting_set('email_to', $email);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            flash('SiteKeeper is installed. Add your first site, then set up the cron job from Settings.');
            redirect('index.php?p=overview');
        }
    }
}

ob_start();
?>
<div class="gate">
  <span class="mark"><span class="dot"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h4l2.5-6 4 12 3-9 2 3H22"/></svg></span><span>SiteKeeper</span></span>
  <?php if ($step === 'done'): ?>
    <h1>Already installed</h1>
    <p>SiteKeeper is set up. <a href="index.php?p=login">Log in</a>.</p>
    <p class="t-nil">You can delete install.php from the server.</p>
  <?php elseif ($step === 'db'): ?>
    <h1>1 · Database</h1>
    <p class="lead">Create an empty MySQL or MariaDB database first, then enter its details.</p>
    <?php if ($error): ?><div class="flash f-bad"><?= e($error) ?></div><?php endif; ?>
    <?php if ($generated): ?><pre class="config"><?= e($generated) ?></pre><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="grid" style="grid-template-columns:2fr 1fr">
        <label>Host <input name="db_host" value="<?= e($_POST['db_host'] ?? 'localhost') ?>"></label>
        <label>Port <input name="db_port" type="number" value="<?= e($_POST['db_port'] ?? '3306') ?>"></label>
      </div>
      <label>Database name <input name="db_name" value="<?= e($_POST['db_name'] ?? 'sitekeeper') ?>" required></label>
      <label>User <input name="db_user" value="<?= e($_POST['db_user'] ?? '') ?>" required autocomplete="off"></label>
      <label>Password <input name="db_password" type="password" autocomplete="new-password"></label>
      <label>Timezone <input name="timezone" value="<?= e($_POST['timezone'] ?? date_default_timezone_get()) ?>" placeholder="Europe/Bucharest"></label>
      <button class="btn go">Connect</button>
    </form>
  <?php else: ?>
    <h1>2 · Your account</h1>
    <p class="lead">The database works. Create the account you will log in with; alerts go to this email by default.</p>
    <?php if ($error): ?><div class="flash f-bad"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label>Email <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="username"></label>
      <label>Password <span class="opt">· 10+ characters</span><input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
      <button class="btn go">Install</button>
    </form>
  <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
$title = 'Install';
$user = null;
require SK_ROOT . '/app/views/layout.php';
