<?php
declare(strict_types=1);

const AD_STATUSES = ['draft', 'pending_payment', 'approved', 'rejected', 'expired'];
// 15000 characters of Sinhala is ~45KB, inside the 64KB TEXT column.
const MAX_DESCRIPTION_CHARS = 15000;

/** Multipart text arrives with CRLF line breaks; count and store them as one character. */
function description_input(Request $req): string
{
    return str_replace("\r\n", "\n", $req->str('description'));
}

function like_pattern(string $text): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text) . '%';
}

/** Field rules shared by posting an ad and an owner edit request. Returns cleaned values. */
function validate_ad_fields(Request $req, Validator $v, bool $withAdLevel): array
{
    $title = $req->str('title');
    if ($title === '') {
        $v->add('title', 'Title is required');
    } elseif (mb_strlen($title) > 120) {
        $v->add('title', 'Title cannot exceed 120 characters');
    }
    $description = description_input($req);
    if ($description === '') {
        $v->add('description', 'Description is required');
    } elseif (mb_strlen($description) > MAX_DESCRIPTION_CHARS) {
        $v->add('description', 'Description cannot exceed ' . MAX_DESCRIPTION_CHARS . ' characters');
    }
    $city = $req->str('city');
    if (mb_strlen($city) > 100) {
        $v->add('city', 'City cannot exceed 100 characters');
    }
    $whatsapp = $req->str('whatsappNumber');
    if ($whatsapp === '') {
        $v->add('whatsappNumber', 'WhatsApp number is required');
    } elseif (digits_count($whatsapp) < 9 || mb_strlen($whatsapp) > 50) {
        $v->add('whatsappNumber', 'Please enter a valid WhatsApp number');
    }
    $phone2 = $req->str('secondaryPhone');
    if ($phone2 !== '' && (digits_count($phone2) < 9 || mb_strlen($phone2) > 50)) {
        $v->add('secondaryPhone', 'Please enter a valid second phone number');
    }
    $telegram = $req->str('telegramUsername');
    if (mb_strlen($telegram) > 100) {
        $v->add('telegramUsername', 'Telegram username cannot exceed 100 characters');
    }
    $category = $req->str('category');
    if ($category === '') {
        $v->add('category', 'Category is required');
    } elseif (!is_valid_id($category)) {
        $v->add('category', 'Invalid value');
    }
    $adLevel = '';
    if ($withAdLevel) {
        $adLevel = $req->str('adLevel');
        if ($adLevel === '') {
            $v->add('adLevel', 'Ad level is required');
        } elseif (!is_valid_id($adLevel)) {
            $v->add('adLevel', 'Invalid value');
        }
    }
    return compact('title', 'description', 'city', 'whatsapp', 'phone2', 'telegram', 'category', 'adLevel');
}

function require_ad(string $id): array
{
    $row = is_valid_id($id) ? ad_find((int) $id) : null;
    if (!$row) {
        throw new HttpError(404, 'Ad not found');
    }
    return $row;
}

/** GET /ads (public) — approved ads only; boosted ads first, then newest first. */
function h_ads_list(Request $req): void
{
    $where = ["a.status = 'approved'"];
    $params = [];

    $category = $req->query['category'] ?? '';
    if (is_valid_id($category)) {
        $where[] = 'a.category_id = ?';
        $params[] = (int) $category;
    }
    $search = trim((string) ($req->query['search'] ?? ''));
    if ($search !== '') {
        $words = array_slice(preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8);
        $parts = [];
        foreach ($words as $word) {
            $parts[] = "(a.title LIKE ? ESCAPE '!' OR a.description LIKE ? ESCAPE '!')";
            $params[] = like_pattern($word);
            $params[] = like_pattern($word);
        }
        if ($parts) {
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
    }
    $city = trim((string) ($req->query['city'] ?? ''));
    if ($city !== '') {
        $where[] = "a.city LIKE ? ESCAPE '!'";
        $params[] = like_pattern($city);
    }

    $rows = ads_fetch(implode(' AND ', $where), $params);
    // PHP's sort is stable, so newest-first order is kept inside each group.
    usort($rows, fn ($a, $b) => (boost_active($a) ? 0 : 1) <=> (boost_active($b) ? 0 : 1));

    $total = count($rows);
    $page = max(1, (int) ($req->query['page'] ?? 1));
    $limit = min(max((int) ($req->query['limit'] ?? 20) ?: 20, 1), 100);
    $slice = array_slice($rows, ($page - 1) * $limit, $limit);

    respond([
        'ads' => ads_out($slice, ['user' => 'raw', 'boost' => true]),
        'pagination' => ['total' => $total, 'page' => $page, 'limit' => $limit, 'pages' => (int) ceil($total / $limit)],
    ]);
}

/** GET /ads/:id (public) — approved only; counts a view. */
function h_ad_get(Request $req): void
{
    $id = $req->params['id'];
    if (!is_valid_id($id)) {
        throw new HttpError(404, 'Ad not found');
    }
    $st = q("UPDATE ads SET views = views + 1 WHERE id = ? AND status = 'approved'", [(int) $id]);
    if ($st->rowCount() === 0) {
        throw new HttpError(404, 'Ad not found');
    }
    respond(['ad' => ad_out_one(ad_find((int) $id), ['user' => 'name', 'boost' => true])]);
}

/** GET /ads/mine */
function h_ads_mine(Request $req): void
{
    $rows = ads_fetch('a.user_id = ?', [(int) $req->user['id']]);
    respond(['ads' => ads_out($rows, ['order' => true, 'pending' => 'raw'])]);
}

/** GET /ads/mine/stats */
function h_ads_mine_stats(Request $req): void
{
    $s = q_one(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(status = 'approved'), 0) AS approved,
                COALESCE(SUM(views), 0) AS views,
                COALESCE(SUM(likes), 0) AS likes,
                COALESCE(SUM(status = 'pending_payment'), 0) AS pending_payment,
                COALESCE(SUM(has_pending_edit), 0) AS pending_edit
         FROM ads WHERE user_id = ?",
        [(int) $req->user['id']]
    );
    respond([
        'totalAds' => (int) $s['total'],
        'totalApproved' => (int) $s['approved'],
        'totalViews' => (int) $s['views'],
        'totalLikes' => (int) $s['likes'],
        'pendingApprovalCount' => (int) $s['pending_payment'],
        'pendingEditCount' => (int) $s['pending_edit'],
    ]);
}

/** GET /ads/mine/:id — the caller's own ad in any status. */
function h_ad_mine_one(Request $req): void
{
    $row = require_ad($req->params['id']);
    if ((string) $row['user_id'] !== (string) $req->user['id']) {
        throw new HttpError(404, 'Ad not found');
    }
    respond(['ad' => ad_out_one($row, ['pending' => 'pop'])]);
}

/** POST /ads (multipart) — creates the ad as pending_payment. */
function h_ad_create(Request $req): void
{
    $saved = store_ad_images();
    try {
        $v = new Validator();
        $f = validate_ad_fields($req, $v, true);
        $v->check();

        if (!q_one('SELECT id FROM categories WHERE id = ?', [(int) $f['category']])) {
            throw new HttpError(400, 'Invalid category');
        }
        $level = q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) $f['adLevel']]);
        if (!$level || !(int) $level['is_active']) {
            throw new HttpError(400, 'Invalid ad level');
        }

        $now = db_now();
        q(
            "INSERT INTO ads (title, description, city, images, whatsapp_number, secondary_phone, telegram_username, category_id,
                              user_id, status, ad_level_id, is_fake, views, likes, has_pending_edit, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment', ?, 0, 0, 0, 0, ?, ?)",
            [
                $f['title'], $f['description'], $f['city'] ?: null, json_encode($saved), $f['whatsapp'],
                $f['phone2'] ?: null, $f['telegram'] ?: null, (int) $f['category'], (int) $req->user['id'], (int) $f['adLevel'], $now, $now,
            ]
        );
        $row = ad_find((int) db()->lastInsertId());
    } catch (Throwable $e) {
        delete_image_files($saved);
        throw $e;
    }
    respond([
        'message' => 'Ad submitted. Please proceed to checkout to complete payment.',
        'ad' => ad_out_one($row, ['category' => 'raw', 'adLevel' => 'raw']),
    ], 201);
}

/** DELETE /ads/:id — the owner or an admin. Removes images, order and likes too. */
function h_ad_delete(Request $req): void
{
    $row = require_ad($req->params['id']);
    $isOwner = (string) $row['user_id'] === (string) $req->user['id'];
    if (!$isOwner && $req->user['role'] !== 'admin') {
        throw new HttpError(403, 'You do not have permission to delete this ad');
    }
    $images = json_decode($row['images'] ?: '[]', true) ?: [];
    if ($row['has_pending_edit'] && $row['pending_changes']) {
        $pending = json_decode($row['pending_changes'], true) ?: [];
        $images = array_merge($images, $pending['images'] ?? []);
    }
    delete_image_files($images);
    q('DELETE FROM ads WHERE id = ?', [(int) $row['id']]);
    respond(['message' => 'Ad deleted']);
}

/** GET /ads/admin/all — moderator+; optional ?status= filter. */
function h_ads_admin_all(Request $req): void
{
    $status = $req->query['status'] ?? '';
    $rows = in_array($status, AD_STATUSES, true) ? ads_fetch('a.status = ?', [$status]) : ads_fetch();
    respond(['ads' => ads_out($rows, ['user' => 'name_email', 'order' => true, 'pending' => 'raw'])]);
}

/** GET /ads/admin/pending-edits — moderator+ */
function h_ads_pending_edits(Request $req): void
{
    $rows = ads_fetch('a.has_pending_edit = 1');
    $submitted = fn ($r) => (json_decode($r['pending_changes'] ?: '{}', true)['submittedAt'] ?? '');
    usort($rows, fn ($a, $b) => strcmp($submitted($b), $submitted($a)));
    respond(['ads' => ads_out($rows, ['user' => 'name_email', 'adLevel' => 'raw', 'pending' => 'pop'])]);
}

/** PATCH /ads/:id/approve — moderator+. Recomputes the boost expiry from the ad's level. */
function h_ad_approve(Request $req): void
{
    $row = require_ad($req->params['id']);
    update_row('ads', (int) $row['id'], [
        'status' => 'approved',
        'rejection_reason' => null,
        'expires_at' => compute_expires_at(['duration_days' => $row['l_duration_days']]),
    ]);
    respond(['message' => 'Ad approved', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw'])]);
}

/** PATCH /ads/:id/reject — moderator+; a reason is required. */
function h_ad_reject(Request $req): void
{
    $reason = $req->str('reason');
    if ($reason === '') {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'reason', 'message' => 'Rejection reason is required']]]);
    }
    $row = require_ad($req->params['id']);
    update_row('ads', (int) $row['id'], ['status' => 'rejected', 'rejection_reason' => $reason]);
    respond(['message' => 'Ad rejected', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw'])]);
}

/** PATCH /ads/:id/admin — moderator+ edits content; only admin_assistant+ may change the ad level. */
function h_ad_admin_update(Request $req): void
{
    if ($req->user['role'] === 'moderator' && $req->has('adLevel')) {
        throw new HttpError(403, "Moderators cannot change an ad's pricing level");
    }
    $v = new Validator();
    $fields = [];
    $text = [
        'title' => ['title', 120, 'Title cannot exceed 120 characters', 'Title is required'],
        'description' => ['description', MAX_DESCRIPTION_CHARS,
            'Description cannot exceed ' . MAX_DESCRIPTION_CHARS . ' characters', 'Description is required'],
    ];
    foreach ($text as $key => [$col, $max, $tooLong, $required]) {
        if ($req->has($key)) {
            $val = $key === 'description' ? description_input($req) : $req->str($key);
            if ($val === '') {
                $v->add($key, $required);
            } elseif (mb_strlen($val) > $max) {
                $v->add($key, $tooLong);
            }
            $fields[$col] = $val;
        }
    }
    if ($req->has('city')) {
        if (mb_strlen($req->str('city')) > 100) {
            $v->add('city', 'City cannot exceed 100 characters');
        }
        $fields['city'] = $req->str('city') ?: null;
    }
    if ($req->has('whatsappNumber')) {
        $wa = $req->str('whatsappNumber');
        if (digits_count($wa) < 9 || mb_strlen($wa) > 50) {
            $v->add('whatsappNumber', 'Please enter a valid WhatsApp number');
        }
        $fields['whatsapp_number'] = $wa;
    }
    if ($req->has('secondaryPhone')) {
        $phone2 = $req->str('secondaryPhone');
        if ($phone2 !== '' && (digits_count($phone2) < 9 || mb_strlen($phone2) > 50)) {
            $v->add('secondaryPhone', 'Please enter a valid second phone number');
        }
        $fields['secondary_phone'] = $phone2 ?: null;
    }
    if ($req->has('telegramUsername')) {
        if (mb_strlen($req->str('telegramUsername')) > 100) {
            $v->add('telegramUsername', 'Telegram username cannot exceed 100 characters');
        }
        $fields['telegram_username'] = $req->str('telegramUsername') ?: null;
    }
    if ($req->has('category')) {
        if (!is_valid_id($req->str('category'))) {
            $v->add('category', 'Invalid category id');
        }
    }
    if ($req->has('adLevel')) {
        if (!is_valid_id($req->str('adLevel'))) {
            $v->add('adLevel', 'Invalid ad level id');
        }
    }
    if ($req->has('isFake')) {
        $fake = to_bool($req->body['isFake']);
        if ($fake === null) {
            $v->add('isFake', 'isFake must be a boolean');
        } else {
            $fields['is_fake'] = $fake ? 1 : 0;
        }
    }
    $v->check();

    $row = require_ad($req->params['id']);
    if ($req->has('category')) {
        if (!q_one('SELECT id FROM categories WHERE id = ?', [(int) $req->str('category')])) {
            throw new HttpError(400, 'Invalid category');
        }
        $fields['category_id'] = (int) $req->str('category');
    }
    if ($req->has('adLevel')) {
        $level = q_one('SELECT * FROM ad_levels WHERE id = ?', [(int) $req->str('adLevel')]);
        if (!$level) {
            throw new HttpError(400, 'Invalid ad level');
        }
        $fields['ad_level_id'] = (int) $level['id'];
        if ($row['status'] === 'approved') {
            $fields['expires_at'] = compute_expires_at($level);
        }
    }
    if ($fields) {
        update_row('ads', (int) $row['id'], $fields);
    }
    respond(['message' => 'Ad updated', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw'])]);
}

/** PATCH /ads/:id/admin/images/remove — moderator+ */
function h_ad_remove_image(Request $req): void
{
    $image = $req->str('image');
    if ($image === '') {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'image', 'message' => 'image is required']]]);
    }
    $row = require_ad($req->params['id']);
    $images = json_decode($row['images'] ?: '[]', true) ?: [];
    if (!in_array($image, $images, true)) {
        throw new HttpError(400, 'Image not found on this ad');
    }
    update_row('ads', (int) $row['id'], ['images' => json_encode(array_values(array_diff($images, [$image])))]);
    delete_image_files([$image]);
    respond(['message' => 'Image removed', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw'])]);
}

/** PATCH /ads/:id/like — toggles the caller's like (one per user). */
function h_ad_like(Request $req): void
{
    $row = require_ad($req->params['id']);
    $adId = (int) $row['id'];
    $userId = (int) $req->user['id'];
    $liked = q_one('SELECT 1 FROM ad_likes WHERE ad_id = ? AND user_id = ?', [$adId, $userId]) !== null;
    if ($liked) {
        q('DELETE FROM ad_likes WHERE ad_id = ? AND user_id = ?', [$adId, $userId]);
    } else {
        q('INSERT IGNORE INTO ad_likes (ad_id, user_id) VALUES (?, ?)', [$adId, $userId]);
    }
    $likes = (int) q_val('SELECT COUNT(*) FROM ad_likes WHERE ad_id = ?', [$adId]);
    q('UPDATE ads SET likes = ? WHERE id = ?', [$likes, $adId]);
    respond(['message' => $liked ? 'Ad unliked' : 'Ad liked', 'liked' => !$liked, 'likes' => $likes]);
}

/**
 * POST /ads/:id/edit-request (multipart) — owner edits their ad. For an approved
 * (public) ad the change is only staged for admin review; the live ad is untouched.
 */
function h_ad_edit_request(Request $req): void
{
    $saved = store_ad_images();
    try {
        $v = new Validator();
        $f = validate_ad_fields($req, $v, false);
        $existingRaw = $req->body['existingImages'] ?? '[]';
        if (is_string($existingRaw) && $existingRaw !== '' && json_decode($existingRaw) === null) {
            $v->add('existingImages', 'existingImages must be a JSON array');
        }
        $v->check();

        $row = require_ad($req->params['id']);
        if ((string) $row['user_id'] !== (string) $req->user['id']) {
            throw new HttpError(403, 'You do not own this ad');
        }
        $category = q_one('SELECT id FROM categories WHERE id = ?', [(int) $f['category']]);
        if (!$category) {
            throw new HttpError(400, 'Invalid category');
        }

        $current = json_decode($row['images'] ?: '[]', true) ?: [];
        $requested = is_array($existingRaw) ? $existingRaw : (json_decode((string) $existingRaw, true) ?: []);
        $requested = is_array($requested) ? $requested : [];
        // Only paths already on this ad may be kept — clients can't inject arbitrary paths.
        $kept = array_values(array_filter($requested, fn ($img) => in_array($img, $current, true)));
        $final = array_merge($kept, $saved);
        if (count($final) > MAX_AD_IMAGES) {
            throw new HttpError(400, MSG_TOO_MANY_IMAGES);
        }

        if ($row['status'] === 'approved') {
            if ($row['has_pending_edit'] && $row['pending_changes']) {
                $old = json_decode($row['pending_changes'], true)['images'] ?? [];
                $stillUsed = array_merge($current, $final);
                delete_image_files(array_filter($old, fn ($img) => !in_array($img, $stillUsed, true)));
            }
            $pending = [
                'title' => $f['title'], 'description' => $f['description'], 'city' => $f['city'] ?: null,
                'category' => (int) $f['category'], 'whatsappNumber' => $f['whatsapp'],
                'secondaryPhone' => $f['phone2'] ?: null,
                'telegramUsername' => $f['telegram'] ?: null, 'images' => $final, 'submittedAt' => iso(db_now()),
            ];
            update_row('ads', (int) $row['id'], ['pending_changes' => json_encode($pending), 'has_pending_edit' => 1]);
            create_notification('edit_submitted', null, "{$req->user['name']} submitted an edit for ad \"{$row['title']}\"", (int) $row['id']);
            $message = 'Edit submitted for review';
        } else {
            update_row('ads', (int) $row['id'], [
                'title' => $f['title'], 'description' => $f['description'], 'city' => $f['city'] ?: null,
                'category_id' => (int) $f['category'], 'whatsapp_number' => $f['whatsapp'],
                'secondary_phone' => $f['phone2'] ?: null,
                'telegram_username' => $f['telegram'] ?: null, 'images' => json_encode($final),
            ]);
            delete_image_files(array_diff($current, $final));
            $message = 'Ad updated';
        }
    } catch (Throwable $e) {
        delete_image_files($saved);
        throw $e;
    }
    respond(['message' => $message, 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw', 'pending' => 'raw'])]);
}

/** PATCH /ads/:id/edit-request/approve — moderator+. Merges the staged edit onto the live ad. */
function h_edit_approve(Request $req): void
{
    $row = require_ad($req->params['id']);
    if (!$row['has_pending_edit'] || !$row['pending_changes']) {
        throw new HttpError(404, 'No pending edit found for this ad');
    }
    $p = json_decode($row['pending_changes'], true) ?: [];
    $old = json_decode($row['images'] ?: '[]', true) ?: [];
    $new = $p['images'] ?? [];
    update_row('ads', (int) $row['id'], [
        'title' => $p['title'], 'description' => $p['description'], 'city' => $p['city'] ?? null,
        'category_id' => (int) $p['category'], 'whatsapp_number' => $p['whatsappNumber'],
        'secondary_phone' => $p['secondaryPhone'] ?? null,
        'telegram_username' => $p['telegramUsername'] ?? null, 'images' => json_encode($new),
        'pending_changes' => null, 'has_pending_edit' => 0,
    ]);
    delete_image_files(array_diff($old, $new));
    if ($row['user_id'] !== null) {
        create_notification('edit_approved', (int) $row['user_id'], 'ඔබගේ දැන්වීමට කළ වෙනස්කම් අනුමත කරන ලදී.', (int) $row['id']);
    }
    respond(['message' => 'Edit approved', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw'])]);
}

/** PATCH /ads/:id/edit-request/reject — moderator+; reason optional. */
function h_edit_reject(Request $req): void
{
    $row = require_ad($req->params['id']);
    if (!$row['has_pending_edit'] || !$row['pending_changes']) {
        throw new HttpError(404, 'No pending edit found for this ad');
    }
    $reason = $req->str('reason');
    $p = json_decode($row['pending_changes'], true) ?: [];
    $live = json_decode($row['images'] ?: '[]', true) ?: [];
    delete_image_files(array_diff($p['images'] ?? [], $live));
    update_row('ads', (int) $row['id'], ['pending_changes' => null, 'has_pending_edit' => 0]);
    if ($row['user_id'] !== null) {
        $message = $reason !== ''
            ? "ඔබගේ දැන්වීමට කළ වෙනස්කම් ප්‍රතික්ෂේප කරන ලදී. හේතුව: $reason"
            : 'ඔබගේ දැන්වීමට කළ වෙනස්කම් ප්‍රතික්ෂේප කරන ලදී.';
        create_notification('edit_rejected', (int) $row['user_id'], $message, (int) $row['id']);
    }
    respond(['message' => 'Edit rejected', 'ad' => ad_out_one(ad_find((int) $row['id']), ['category' => 'raw', 'adLevel' => 'raw'])]);
}

// Order matters: fixed paths such as /ads/mine and /ads/admin/all come before /ads/:id.
route('GET', '/ads', [], 'h_ads_list');
route('GET', '/ads/mine', ['authenticate'], 'h_ads_mine');
route('GET', '/ads/mine/stats', ['authenticate'], 'h_ads_mine_stats');
route('GET', '/ads/mine/:id', ['authenticate'], 'h_ad_mine_one');
route('POST', '/ads', ['authenticate'], 'h_ad_create');
route('GET', '/ads/admin/all', ['authenticate', 'is_moderator'], 'h_ads_admin_all');
route('GET', '/ads/admin/pending-edits', ['authenticate', 'is_moderator'], 'h_ads_pending_edits');
route('PATCH', '/ads/:id/approve', ['authenticate', 'is_moderator'], 'h_ad_approve');
route('PATCH', '/ads/:id/reject', ['authenticate', 'is_moderator'], 'h_ad_reject');
route('PATCH', '/ads/:id/admin', ['authenticate', 'is_moderator'], 'h_ad_admin_update');
route('PATCH', '/ads/:id/admin/images/remove', ['authenticate', 'is_moderator'], 'h_ad_remove_image');
route('PATCH', '/ads/:id/edit-request/approve', ['authenticate', 'is_moderator'], 'h_edit_approve');
route('PATCH', '/ads/:id/edit-request/reject', ['authenticate', 'is_moderator'], 'h_edit_reject');
route('PATCH', '/ads/:id/like', ['authenticate'], 'h_ad_like');
route('POST', '/ads/:id/edit-request', ['authenticate'], 'h_ad_edit_request');
route('DELETE', '/ads/:id', ['authenticate'], 'h_ad_delete');
route('GET', '/ads/:id', [], 'h_ad_get');
