<?php
declare(strict_types=1);

/**
 * One-time installer for AD SL Today on shared PHP/MySQL hosting.
 * Creates the database tables, your admin account and (optionally) the
 * Ayurvedic demo ads, writes api/private/config.php, then deletes itself.
 */
$private = __DIR__ . '/api/private';
$lockFile = $private . '/installed.lock';
$codeFile = $private . '/setup-code.txt';
$configFile = $private . '/config.php';

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function render(string $title, string $body): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . '</title><style>'
        . 'body{margin:0;background:#f6f6f6;font:16px/1.5 system-ui,sans-serif;color:#111}'
        . '.top{background:#111;color:#fff;padding:14px 20px;font-weight:700}.top b{color:#e0524d}'
        . '.box{max-width:560px;margin:24px auto;background:#fff;border:1px solid #e3e3e3;border-radius:10px;padding:24px}'
        . 'h1{font-size:22px;margin:0 0 4px}h2{font-size:15px;margin:22px 0 8px;color:#555;text-transform:uppercase;letter-spacing:.04em}'
        . 'label{display:block;font-size:14px;font-weight:600;margin:12px 0 4px}'
        . 'input[type=text],input[type=password],input[type=email]{width:100%;box-sizing:border-box;padding:10px;border:1px solid #bbb;border-radius:6px;font-size:16px}'
        . 'button{margin-top:20px;width:100%;padding:12px;background:#d32f2f;color:#fff;border:0;border-radius:6px;font-size:16px;font-weight:700;cursor:pointer}'
        . '.err{background:#fdecea;border:1px solid #f5b5b0;color:#8a1f17;padding:10px;border-radius:6px;margin:12px 0}'
        . '.ok{color:#1b7a2e}.bad{color:#b3261e;font-weight:700}.hint{font-size:13px;color:#666;margin:4px 0 0}'
        . 'ul{padding-left:20px}code{background:#f0f0f0;padding:1px 5px;border-radius:4px}a.btn{display:block;text-align:center;margin-top:12px;padding:12px;background:#111;color:#fff;border-radius:6px;text-decoration:none;font-weight:700}'
        . '</style></head><body><div class="top">AD <b>SL</b> Today &mdash; Setup</div><div class="box">' . $body . '</div></body></html>';
    exit;
}

if (is_file($lockFile)) {
    render('Already installed', '<h1>Already installed</h1><p>The site is set up. For safety, delete <code>install.php</code> from the server if it is still there.</p><a class="btn" href="/">Open the site</a>');
}

$checks = [
    'PHP 8.0 or newer (this server: ' . PHP_VERSION . ')' => version_compare(PHP_VERSION, '8.0.0', '>='),
    'PDO MySQL extension' => extension_loaded('pdo_mysql'),
    'fileinfo extension' => extension_loaded('fileinfo'),
    'mbstring extension' => extension_loaded('mbstring'),
    'Setup code file present (api/private/setup-code.txt)' => is_file($codeFile),
    'api/private is writable' => is_writable($private),
    'uploads/ads is writable' => is_dir(__DIR__ . '/uploads/ads') && is_writable(__DIR__ . '/uploads/ads'),
];
$ready = !in_array(false, $checks, true);

$val = static fn (string $k, string $d = ''): string => trim((string) ($_POST[$k] ?? $d));
$error = '';

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $code = trim((string) file_get_contents($codeFile));
        if ($code === '' || !hash_equals($code, $val('setup_code'))) {
            throw new RuntimeException('The setup code is wrong. Open api/private/setup-code.txt in File Manager and copy the code from it.');
        }
        $adminName = $val('admin_name');
        $adminEmail = strtolower($val('admin_email'));
        $adminPass = (string) ($_POST['admin_pass'] ?? '');
        if ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter an admin name and a valid admin email.');
        }
        if (strlen($adminPass) < 8) {
            throw new RuntimeException('The admin password must be at least 8 characters.');
        }
        if ($adminPass !== (string) ($_POST['admin_pass2'] ?? '')) {
            throw new RuntimeException('The two admin passwords do not match.');
        }

        $host = $val('db_host', 'localhost') ?: 'localhost';
        $port = '';
        if (preg_match('/^(.+):(\d+)$/', $host, $m)) {
            [$host, $port] = [$m[1], $m[2]];
        }
        try {
            $pdo = new PDO(
                'mysql:host=' . $host . ($port !== '' ? ';port=' . $port : '') . ';dbname=' . $val('db_name') . ';charset=utf8mb4',
                $val('db_user'),
                (string) ($_POST['db_pass'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } catch (PDOException $e) {
            throw new RuntimeException('Could not connect to the database. Check the host, database name, user and password. (' . $e->getMessage() . ')');
        }

        foreach (require $private . '/schema.php' as $statement) {
            $pdo->exec($statement);
        }
        require $private . '/seed.php';
        $seeded = adsl_seed($pdo, isset($_POST['demo']));

        $now = gmdate('Y-m-d H:i:s') . '.000';
        $existing = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $existing->execute([$adminEmail]);
        if ($existing->fetchColumn()) {
            $pdo->prepare("UPDATE users SET role = 'admin', blocked = 0, name = ?, password = ?, updated_at = ? WHERE email = ?")
                ->execute([$adminName, password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 10]), $now, $adminEmail]);
        } else {
            $pdo->prepare("INSERT INTO users (name, email, password, role, blocked, created_at, updated_at) VALUES (?, ?, ?, 'admin', 0, ?, ?)")
                ->execute([$adminName, $adminEmail, password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 10]), $now, $now]);
        }

        $config = [
            'db_host' => $host,
            'db_port' => $port,
            'db_name' => $val('db_name'),
            'db_user' => $val('db_user'),
            'db_pass' => (string) ($_POST['db_pass'] ?? ''),
            'jwt_secret' => bin2hex(random_bytes(32)),
            'jwt_expires_days' => 7,
            'cors_origin' => '',
        ];
        if (file_put_contents($configFile, "<?php\nreturn " . var_export($config, true) . ";\n") === false) {
            throw new RuntimeException('Could not write api/private/config.php (folder not writable).');
        }
        file_put_contents($lockFile, gmdate('c') . "\n");
        @unlink($codeFile);
        $selfDeleted = @unlink(__FILE__);

        $note = '';
        if ($seeded['missingImages']) {
            $note = '<p class="bad">Some demo images were missing from uploads/ads and were skipped: ' . h(implode(', ', array_unique($seeded['missingImages']))) . '</p>';
        }
        render('Installed', '<h1 class="ok">Installed</h1><p>Categories: ' . $seeded['categories'] . ' &middot; ad levels: ' . $seeded['levels']
            . ' &middot; demo ads: ' . $seeded['demoAds'] . '</p>' . $note
            . ($selfDeleted
                ? '<p>The installer deleted itself.</p>'
                : '<p class="bad">Delete <code>install.php</code> from the server now (File Manager).</p>')
            . '<ul><li>Log in with the admin email and password you just chose.</li><li>The admin dashboard is at <code>/admin</code> after logging in.</li></ul>'
            . '<a class="btn" href="/login">Go to login</a><a class="btn" href="/">Open the site</a>');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$rows = '';
foreach ($checks as $label => $pass) {
    $rows .= '<li class="' . ($pass ? 'ok' : 'bad') . '">' . ($pass ? 'OK' : 'PROBLEM') . ' &mdash; ' . h($label) . '</li>';
}
$form = '';
if ($ready) {
    $form = '<form method="post" autocomplete="off">'
        . '<h2>1. Setup code</h2><label>Setup code</label><input type="text" name="setup_code" required value="' . h($val('setup_code')) . '">'
        . '<p class="hint">Copy it from <code>api/private/setup-code.txt</code> using File Manager.</p>'
        . '<h2>2. Database (from hPanel &rarr; Databases)</h2>'
        . '<label>Database host</label><input type="text" name="db_host" value="' . h($val('db_host', 'localhost')) . '">'
        . '<label>Database name</label><input type="text" name="db_name" required value="' . h($val('db_name')) . '">'
        . '<label>Database user</label><input type="text" name="db_user" required value="' . h($val('db_user')) . '">'
        . '<label>Database password</label><input type="password" name="db_pass">'
        . '<h2>3. Your admin account</h2>'
        . '<label>Name</label><input type="text" name="admin_name" required value="' . h($val('admin_name')) . '">'
        . '<label>Email</label><input type="email" name="admin_email" required value="' . h($val('admin_email')) . '">'
        . '<label>Password (8+ characters)</label><input type="password" name="admin_pass" required>'
        . '<label>Repeat password</label><input type="password" name="admin_pass2" required>'
        . '<h2>4. Content</h2><label style="font-weight:400"><input type="checkbox" name="demo" value="1" checked> Add the 20 Ayurvedic demo ads (for showing the site)</label>'
        . '<button type="submit">Install</button></form>';
}
render('Setup', '<h1>Set up your site</h1><p>Takes a minute. You will not need this page again.</p>'
    . ($error !== '' ? '<div class="err">' . h($error) . '</div>' : '')
    . '<h2>Server check</h2><ul>' . $rows . '</ul>' . $form);
