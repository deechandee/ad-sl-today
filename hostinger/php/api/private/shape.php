<?php
declare(strict_types=1);

// JSON shapes that mirror what the Node/Mongoose API returned, so the React
// frontend needs no changes. Every id is a STRING (the frontend compares ids
// with ===).

function sid($id): ?string
{
    return $id === null ? null : (string) $id;
}

function user_out(array $u): array
{
    return [
        'id' => sid($u['id']),
        'name' => $u['name'],
        'email' => $u['email'],
        'phone' => $u['phone'],
        'whatsappNumber' => $u['whatsapp_number'],
        'telegramUsername' => $u['telegram_username'],
        'role' => $u['role'],
        'createdAt' => iso($u['created_at']),
    ];
}

/** Admin-panel user: carries both `_id` (list view) and `id` (create/update view). */
function user_admin_out(array $u): array
{
    return ['_id' => sid($u['id'])] + user_out($u) + [
        'blocked' => (bool) $u['blocked'],
        'updatedAt' => iso($u['updated_at']),
    ];
}

function category_out(array $c, bool $full = true): array
{
    $out = ['_id' => sid($c['id']), 'name' => $c['name'], 'slug' => $c['slug']];
    if ($full) {
        $out['createdAt'] = iso($c['created_at']);
        $out['updatedAt'] = iso($c['updated_at']);
    }
    return $out;
}

function level_out(array $l): array
{
    return [
        '_id' => sid($l['id']),
        'name' => $l['name'],
        'price' => (float) $l['price'],
        'durationDays' => $l['duration_days'] === null ? null : (int) $l['duration_days'],
        'priority' => (int) $l['priority'],
        'isActive' => (bool) $l['is_active'],
        'createdAt' => iso($l['created_at']),
        'updatedAt' => iso($l['updated_at']),
    ];
}

function order_out(array $o): array
{
    return [
        '_id' => sid($o['id']),
        'ad' => sid($o['ad_id']),
        'user' => sid($o['user_id']),
        'userCode' => $o['user_code'],
        'adLevelName' => $o['ad_level_name'],
        'price' => (float) $o['price'],
        'status' => $o['status'],
        'createdAt' => iso($o['created_at']),
        'updatedAt' => iso($o['updated_at']),
    ];
}

function compute_expires_at(?array $level): ?string
{
    if (!$level || empty($level['duration_days'])) {
        return null;
    }
    return gmdate('Y-m-d H:i:s', time() + (int) $level['duration_days'] * 86400) . '.000';
}

/** A boost is active if the level has priority > 0 and (for timed levels) it has not expired. */
function boost_active(array $row): bool
{
    if (!empty($row['l_duration_days']) && $row['expires_at'] !== null && (ts($row['expires_at']) ?? 0) < time()) {
        return false;
    }
    return (int) $row['l_priority'] > 0;
}

const AD_SELECT = 'SELECT a.*,
        c.name AS c_name, c.slug AS c_slug, c.created_at AS c_created_at, c.updated_at AS c_updated_at,
        l.name AS l_name, l.price AS l_price, l.duration_days AS l_duration_days, l.priority AS l_priority,
        l.is_active AS l_is_active, l.created_at AS l_created_at, l.updated_at AS l_updated_at,
        u.name AS u_name, u.email AS u_email,
        o.user_code AS o_user_code, o.status AS o_status
    FROM ads a
    JOIN categories c ON c.id = a.category_id
    JOIN ad_levels l ON l.id = a.ad_level_id
    LEFT JOIN users u ON u.id = a.user_id
    LEFT JOIN orders o ON o.ad_id = a.id';

/** Fetches ads joined with category, level, owner and order. $where/$order are trusted SQL fragments. */
function ads_fetch(string $where = '', array $params = [], string $order = 'a.created_at DESC'): array
{
    $sql = AD_SELECT . ($where !== '' ? " WHERE $where" : '') . " ORDER BY $order";
    return q_all($sql, $params);
}

function ad_find(int $id): ?array
{
    $rows = ads_fetch('a.id = ?', [$id]);
    return $rows[0] ?? null;
}

/** ad id => [user ids] for the given ad rows. */
function likes_map(array $rows): array
{
    $ids = array_map(fn ($r) => (int) $r['id'], $rows);
    $map = [];
    if (!$ids) {
        return $map;
    }
    foreach (q_all('SELECT ad_id, user_id FROM ad_likes WHERE ad_id IN (' . placeholders($ids) . ') ORDER BY user_id', $ids) as $l) {
        $map[(int) $l['ad_id']][] = (string) $l['user_id'];
    }
    return $map;
}

function category_lookup(int $id): ?array
{
    static $cache = [];
    if (!array_key_exists($id, $cache)) {
        $cache[$id] = q_one('SELECT * FROM categories WHERE id = ?', [$id]);
    }
    return $cache[$id];
}

/**
 * Shapes one joined ad row.
 * $o: user = raw|name|name_email, category = pop|raw, adLevel = pop|raw,
 *     pending = none|raw|pop, order = bool, boost = bool.
 */
function ad_out(array $r, array $likes, array $o = []): array
{
    $o += ['user' => 'raw', 'category' => 'pop', 'adLevel' => 'pop', 'pending' => 'none', 'order' => false, 'boost' => false];

    $user = sid($r['user_id']);
    if ($o['user'] !== 'raw') {
        $user = $r['user_id'] === null ? null : ['_id' => sid($r['user_id']), 'name' => $r['u_name']];
        if ($user && $o['user'] === 'name_email') {
            $user['email'] = $r['u_email'];
        }
    }

    $category = $o['category'] === 'pop'
        ? category_out(['id' => $r['category_id'], 'name' => $r['c_name'], 'slug' => $r['c_slug']], false)
        : sid($r['category_id']);

    $level = sid($r['ad_level_id']);
    if ($o['adLevel'] === 'pop') {
        $level = level_out([
            'id' => $r['ad_level_id'], 'name' => $r['l_name'], 'price' => $r['l_price'],
            'duration_days' => $r['l_duration_days'], 'priority' => $r['l_priority'], 'is_active' => $r['l_is_active'],
            'created_at' => $r['l_created_at'], 'updated_at' => $r['l_updated_at'],
        ]);
    }

    $pending = null;
    if ($o['pending'] !== 'none' && $r['pending_changes']) {
        $p = json_decode($r['pending_changes'], true) ?: [];
        $pcat = $p['category'] ?? null;
        if ($o['pending'] === 'pop' && $pcat !== null) {
            $cat = category_lookup((int) $pcat);
            $pcat = $cat ? category_out($cat, false) : null;
        } else {
            $pcat = sid($pcat);
        }
        $pending = [
            'title' => $p['title'] ?? '',
            'description' => $p['description'] ?? '',
            'images' => $p['images'] ?? [],
            'city' => $p['city'] ?? null,
            'category' => $pcat,
            'whatsappNumber' => $p['whatsappNumber'] ?? '',
            'secondaryPhone' => $p['secondaryPhone'] ?? null,
            'telegramUsername' => $p['telegramUsername'] ?? null,
            'submittedAt' => $p['submittedAt'] ?? null,
        ];
    }

    $ad = [
        '_id' => sid($r['id']),
        'title' => $r['title'],
        'description' => $r['description'],
        'city' => $r['city'],
        'images' => json_decode($r['images'] ?: '[]', true) ?: [],
        'whatsappNumber' => $r['whatsapp_number'],
        'secondaryPhone' => $r['secondary_phone'],
        'telegramUsername' => $r['telegram_username'],
        'category' => $category,
        'user' => $user,
        'status' => $r['status'],
        'rejectionReason' => $r['rejection_reason'],
        'adLevel' => $level,
        'isFake' => (bool) $r['is_fake'],
        'expiresAt' => iso($r['expires_at']),
        'views' => (int) $r['views'],
        'likes' => (int) $r['likes'],
        'likedBy' => $likes[(int) $r['id']] ?? [],
        'hasPendingEdit' => (bool) $r['has_pending_edit'],
        'pendingChanges' => $pending,
        'createdAt' => iso($r['created_at']),
        'updatedAt' => iso($r['updated_at']),
    ];
    if ($o['order']) {
        $ad['userCode'] = $r['o_user_code'];
        $ad['orderStatus'] = $r['o_status'];
    }
    if ($o['boost']) {
        $ad['boostActive'] = boost_active($r);
    }
    return $ad;
}

function ads_out(array $rows, array $o = []): array
{
    $likes = likes_map($rows);
    return array_map(fn ($r) => ad_out($r, $likes, $o), $rows);
}

function ad_out_one(array $row, array $o = []): array
{
    return ads_out([$row], $o)[0];
}

function notification_out(array $n, ?array $ad = null): array
{
    return [
        '_id' => sid($n['id']),
        'user' => sid($n['user_id']),
        'type' => $n['type'],
        'message' => $n['message'],
        'read' => (bool) $n['is_read'],
        'relatedAdId' => $n['related_ad_id'] === null
            ? null
            : ($ad ? ['_id' => sid($n['related_ad_id']), 'title' => $ad['title']] : sid($n['related_ad_id'])),
        'createdAt' => iso($n['created_at']),
        'updatedAt' => iso($n['updated_at']),
    ];
}

function create_notification(string $type, ?int $userId, string $message, ?int $adId): void
{
    $now = db_now();
    q(
        'INSERT INTO notifications (user_id, type, message, is_read, related_ad_id, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?, ?)',
        [$userId, $type, $message, $adId, $now, $now]
    );
}
