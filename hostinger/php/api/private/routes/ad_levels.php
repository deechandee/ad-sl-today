<?php
declare(strict_types=1);

/** Validates the optional fields shared by create and update; returns the columns to write. */
function level_fields(Request $req, Validator $v, bool $creating): array
{
    $fields = [];
    if ($req->has('name')) {
        $name = $req->str('name');
        if ($name === '') {
            $v->add('name', 'Name is required');
        }
        $fields['name'] = $name;
    } elseif ($creating) {
        $v->add('name', 'Name is required');
    }

    if ($req->has('price')) {
        $price = $req->body['price'];
        if (!is_numeric($price) || (float) $price < 0) {
            $v->add('price', 'Price must be a non-negative number');
        }
        $fields['price'] = is_numeric($price) ? (float) $price : 0;
    } elseif ($creating) {
        $v->add('price', 'Price must be a non-negative number');
    }

    if ($req->has('durationDays')) {
        $days = $req->body['durationDays'];
        if ($days === null || $days === '') {
            $fields['duration_days'] = null;
        } elseif (is_numeric($days) && (int) $days == $days && (int) $days >= 1) {
            $fields['duration_days'] = (int) $days;
        } else {
            $v->add('durationDays', 'durationDays must be a positive integer or null');
        }
    }
    if ($req->has('priority') && $req->body['priority'] !== '' && $req->body['priority'] !== null) {
        $priority = $req->body['priority'];
        if (!is_numeric($priority) || (int) $priority != $priority) {
            $v->add('priority', 'priority must be an integer');
        } else {
            $fields['priority'] = (int) $priority;
        }
    }
    if ($req->has('isActive')) {
        $active = to_bool($req->body['isActive']);
        if ($active === null) {
            $v->add('isActive', 'isActive must be a boolean');
        } else {
            $fields['is_active'] = $active ? 1 : 0;
        }
    }
    return $fields;
}

/** GET /ad-levels (public): active levels only, ascending priority. */
function h_levels_list(Request $req): void
{
    $rows = q_all('SELECT * FROM ad_levels WHERE is_active = 1 ORDER BY priority ASC, id ASC');
    respond(['levels' => array_map('level_out', $rows)]);
}

/** GET /ad-levels/admin/all — admin_assistant+ */
function h_levels_list_admin(Request $req): void
{
    $rows = q_all('SELECT * FROM ad_levels ORDER BY priority ASC, id ASC');
    respond(['levels' => array_map('level_out', $rows)]);
}

/** POST /ad-levels — admin_assistant+ */
function h_level_create(Request $req): void
{
    $v = new Validator();
    $fields = level_fields($req, $v, true);
    $v->check();
    if (q_one('SELECT id FROM ad_levels WHERE name = ?', [$fields['name']])) {
        throw new HttpError(409, 'An ad level with this name already exists');
    }
    $now = db_now();
    q(
        'INSERT INTO ad_levels (name, price, duration_days, priority, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$fields['name'], $fields['price'], $fields['duration_days'] ?? null, $fields['priority'] ?? 0, $fields['is_active'] ?? 1, $now, $now]
    );
    $level = q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) db()->lastInsertId()]);
    respond(['message' => 'Ad level created', 'level' => level_out($level)], 201);
}

/** PATCH /ad-levels/:id — admin_assistant+ */
function h_level_update(Request $req): void
{
    $id = $req->params['id'];
    $v = new Validator();
    $fields = level_fields($req, $v, false);
    $v->check();
    $level = is_valid_id($id) ? q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) $id]) : null;
    if (!$level) {
        throw new HttpError(404, 'Ad level not found');
    }
    if (isset($fields['name']) && q_one('SELECT id FROM ad_levels WHERE name = ? AND id <> ?', [$fields['name'], (int) $id])) {
        throw new HttpError(409, 'An ad level with this name already exists');
    }
    if ($fields) {
        update_row('ad_levels', (int) $id, $fields);
    }
    respond(['message' => 'Ad level updated', 'level' => level_out(q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) $id]))]);
}

/** DELETE /ad-levels/:id — admin only. Levels used by ads are deactivated instead of deleted. */
function h_level_delete(Request $req): void
{
    $id = $req->params['id'];
    $level = is_valid_id($id) ? q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) $id]) : null;
    if (!$level) {
        throw new HttpError(404, 'Ad level not found');
    }
    if ((int) q_val('SELECT COUNT(*) FROM ads WHERE ad_level_id = ?', [(int) $id]) === 0) {
        q('DELETE FROM ad_levels WHERE id = ?', [(int) $id]);
        respond(['message' => 'Ad level deleted']);
    }
    update_row('ad_levels', (int) $id, ['is_active' => 0]);
    respond(['message' => 'Ad level is in use by existing ads — deactivated instead of deleted', 'deactivated' => true]);
}

route('GET', '/ad-levels', [], 'h_levels_list');
route('GET', '/ad-levels/admin/all', ['authenticate', 'is_manager'], 'h_levels_list_admin');
route('POST', '/ad-levels', ['authenticate', 'is_manager'], 'h_level_create');
route('PATCH', '/ad-levels/:id', ['authenticate', 'is_manager'], 'h_level_update');
route('DELETE', '/ad-levels/:id', ['authenticate', 'is_admin'], 'h_level_delete');
