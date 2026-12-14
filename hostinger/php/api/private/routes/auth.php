<?php
declare(strict_types=1);

function validate_email_field(Validator $v, Request $req): string
{
    $email = strtolower($req->str('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $v->add('email', 'A valid email is required');
    }
    return $email;
}

/** POST /auth/register */
function h_register(Request $req): void
{
    $v = new Validator();
    $name = $req->str('name');
    if ($name === '') {
        $v->add('name', 'Name is required');
    } elseif (mb_strlen($name) > 100) {
        $v->add('name', 'Name cannot exceed 100 characters');
    }
    $email = validate_email_field($v, $req);
    $password = (string) ($req->body['password'] ?? '');
    if (mb_strlen($password) < 6) {
        $v->add('password', 'Password must be at least 6 characters long');
    }
    $v->check();

    if (q_one('SELECT id FROM users WHERE email = ?', [$email])) {
        throw new HttpError(409, 'An account with this email already exists');
    }
    $now = db_now();
    q(
        "INSERT INTO users (name, email, password, role, blocked, created_at, updated_at) VALUES (?, ?, ?, 'user', 0, ?, ?)",
        [$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $now, $now]
    );
    $user = q_one('SELECT * FROM users WHERE id = ?', [(int) db()->lastInsertId()]);
    respond(['message' => 'Registration successful', 'token' => issue_token($user), 'user' => user_out($user)], 201);
}

/** POST /auth/login */
function h_login(Request $req): void
{
    $v = new Validator();
    $email = validate_email_field($v, $req);
    $password = (string) ($req->body['password'] ?? '');
    if ($password === '') {
        $v->add('password', 'Password is required');
    }
    $v->check();

    $user = q_one('SELECT * FROM users WHERE email = ?', [$email]);
    if (!$user || !password_verify($password, $user['password'])) {
        throw new HttpError(401, 'Invalid email or password');
    }
    // Checked after the password match so a blocked account is not revealed to someone without the password.
    if ((int) $user['blocked'] === 1) {
        throw new HttpError(403, 'Your account has been blocked. Please contact support.');
    }
    respond(['message' => 'Login successful', 'token' => issue_token($user), 'user' => user_out($user)]);
}

/** GET /auth/me */
function h_me(Request $req): void
{
    respond(['user' => user_out($req->user)]);
}

/** PATCH /auth/me — only name/phone/whatsappNumber/telegramUsername; never email or role. */
function h_update_profile(Request $req): void
{
    $v = new Validator();
    $fields = [];
    if ($req->has('name')) {
        $name = $req->str('name');
        if ($name === '') {
            $v->add('name', 'Name cannot be empty');
        } elseif (mb_strlen($name) > 100) {
            $v->add('name', 'Name cannot exceed 100 characters');
        }
        $fields['name'] = $name;
    }
    if ($req->has('phone')) {
        $fields['phone'] = $req->str('phone') ?: null;
    }
    if ($req->has('whatsappNumber')) {
        $wa = $req->str('whatsappNumber');
        if ($wa !== '' && digits_count($wa) < 9) {
            $v->add('whatsappNumber', 'Please enter a valid WhatsApp number');
        }
        $fields['whatsapp_number'] = $wa ?: null;
    }
    if ($req->has('telegramUsername')) {
        $fields['telegram_username'] = $req->str('telegramUsername') ?: null;
    }
    $v->check();

    if ($fields) {
        update_row('users', (int) $req->user['id'], $fields);
    }
    $user = q_one('SELECT * FROM users WHERE id = ?', [(int) $req->user['id']]);
    respond(['user' => user_out($user)]);
}

/** PATCH /auth/me/password */
function h_change_password(Request $req): void
{
    $v = new Validator();
    $current = (string) ($req->body['currentPassword'] ?? '');
    $new = (string) ($req->body['newPassword'] ?? '');
    if ($current === '') {
        $v->add('currentPassword', 'Current password is required');
    }
    if (mb_strlen($new) < 6) {
        $v->add('newPassword', 'New password must be at least 6 characters long');
    }
    $v->check();

    if (!password_verify($current, $req->user['password'])) {
        throw new HttpError(400, 'Current password is incorrect');
    }
    update_row('users', (int) $req->user['id'], ['password' => password_hash($new, PASSWORD_BCRYPT, ['cost' => 10])]);
    respond(['message' => 'Password updated successfully']);
}

/** GET /auth/admin/users — admin_assistant+ */
function h_users_list(Request $req): void
{
    $page = max(1, (int) ($req->query['page'] ?? 1));
    $limit = max(1, (int) ($req->query['limit'] ?? 20));
    $where = '1=1';
    $params = [];
    $search = trim((string) ($req->query['search'] ?? ''));
    if ($search !== '') {
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
        $where = "(name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
        $params = [$like, $like];
    }
    $total = (int) q_val("SELECT COUNT(*) FROM users WHERE $where", $params);
    $rows = q_all(
        "SELECT * FROM users WHERE $where ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?",
        array_merge($params, [$limit, ($page - 1) * $limit])
    );
    respond([
        'users' => array_map('user_admin_out', $rows),
        'pagination' => ['total' => $total, 'page' => $page, 'limit' => $limit, 'pages' => (int) ceil($total / $limit)],
    ]);
}

/** POST /auth/admin/users — admin_assistant+; only a true admin may send `role`. */
function h_user_create(Request $req): void
{
    $v = new Validator();
    $name = $req->str('name');
    if ($name === '') {
        $v->add('name', 'Name is required');
    } elseif (mb_strlen($name) > 100) {
        $v->add('name', 'Name cannot exceed 100 characters');
    }
    $email = validate_email_field($v, $req);
    $password = (string) ($req->body['password'] ?? '');
    if (mb_strlen($password) < 6) {
        $v->add('password', 'Password must be at least 6 characters long');
    }
    if ($req->has('role') && !in_array($req->body['role'], ALL_ROLES, true)) {
        $v->add('role', 'Invalid role');
    }
    $v->check();

    if ($req->has('role') && $req->user['role'] !== 'admin') {
        throw new HttpError(403, "Only an admin may set a user's role");
    }
    if (q_one('SELECT id FROM users WHERE email = ?', [$email])) {
        throw new HttpError(409, 'An account with this email already exists');
    }
    $now = db_now();
    q(
        'INSERT INTO users (name, email, password, role, blocked, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $req->body['role'] ?? 'user', $now, $now]
    );
    $user = q_one('SELECT * FROM users WHERE id = ?', [(int) db()->lastInsertId()]);
    respond(['message' => 'User created', 'user' => user_admin_out($user)], 201);
}

/** PATCH /auth/admin/users/:id — admin_assistant+ */
function h_user_update(Request $req): void
{
    $id = $req->params['id'];
    $isSelf = $id === (string) $req->user['id'];

    $v = new Validator();
    if ($req->has('name') && mb_strlen($req->str('name')) > 100) {
        $v->add('name', 'Name cannot exceed 100 characters');
    }
    if ($req->has('email') && $req->str('email') !== '' && !filter_var($req->str('email'), FILTER_VALIDATE_EMAIL)) {
        $v->add('email', 'A valid email is required');
    }
    if ($req->has('role') && !in_array($req->body['role'], ALL_ROLES, true)) {
        $v->add('role', 'Invalid role');
    }
    $v->check();

    if ($isSelf && $req->has('role')) {
        throw new HttpError(403, 'You cannot change your own role');
    }
    if ($req->has('role') && $req->user['role'] !== 'admin') {
        throw new HttpError(403, "Only an admin may change a user's role");
    }
    $user = is_valid_id($id) ? q_one('SELECT * FROM users WHERE id = ?', [(int) $id]) : null;
    if (!$user) {
        throw new HttpError(404, 'User not found');
    }

    $fields = [];
    if ($req->has('email') && $req->str('email') !== '') {
        $email = strtolower($req->str('email'));
        if (q_one('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, (int) $id])) {
            throw new HttpError(409, 'An account with this email already exists');
        }
        $fields['email'] = $email;
    }
    if ($req->has('name') && $req->str('name') !== '') {
        $fields['name'] = $req->str('name');
    }
    if ($req->has('phone')) {
        $fields['phone'] = $req->str('phone') ?: null;
    }
    if ($req->has('role')) {
        $fields['role'] = $req->body['role'];
    }
    if ($fields) {
        update_row('users', (int) $id, $fields);
    }
    respond(['message' => 'User updated', 'user' => user_admin_out(q_one('SELECT * FROM users WHERE id = ?', [(int) $id]))]);
}

/** PATCH /auth/admin/users/:id/block — admin_assistant+ */
function h_user_block(Request $req): void
{
    $id = $req->params['id'];
    $blocked = to_bool($req->body['blocked'] ?? null);
    if ($blocked === null) {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'blocked', 'message' => 'blocked must be a boolean']]]);
    }
    if ($id === (string) $req->user['id']) {
        throw new HttpError(403, 'You cannot block your own account');
    }
    $user = is_valid_id($id) ? q_one('SELECT * FROM users WHERE id = ?', [(int) $id]) : null;
    if (!$user) {
        throw new HttpError(404, 'User not found');
    }
    update_row('users', (int) $id, ['blocked' => $blocked ? 1 : 0]);
    respond(['message' => 'User updated', 'user' => user_admin_out(q_one('SELECT * FROM users WHERE id = ?', [(int) $id]))]);
}

/** DELETE /auth/admin/users/:id — admin only. Ads and orders are kept (owner becomes empty). */
function h_user_delete(Request $req): void
{
    $id = $req->params['id'];
    if ($id === (string) $req->user['id']) {
        throw new HttpError(403, 'You cannot delete your own account');
    }
    $user = is_valid_id($id) ? q_one('SELECT id FROM users WHERE id = ?', [(int) $id]) : null;
    if (!$user) {
        throw new HttpError(404, 'User not found');
    }
    q('DELETE FROM users WHERE id = ?', [(int) $id]);
    respond(['message' => 'User deleted']);
}

route('POST', '/auth/register', [], 'h_register');
route('POST', '/auth/login', [], 'h_login');
route('GET', '/auth/me', ['authenticate'], 'h_me');
route('PATCH', '/auth/me', ['authenticate'], 'h_update_profile');
route('PATCH', '/auth/me/password', ['authenticate'], 'h_change_password');
route('GET', '/auth/admin/users', ['authenticate', 'is_manager'], 'h_users_list');
route('POST', '/auth/admin/users', ['authenticate', 'is_manager'], 'h_user_create');
route('PATCH', '/auth/admin/users/:id', ['authenticate', 'is_manager'], 'h_user_update');
route('PATCH', '/auth/admin/users/:id/block', ['authenticate', 'is_manager'], 'h_user_block');
route('DELETE', '/auth/admin/users/:id', ['authenticate', 'is_admin'], 'h_user_delete');
