<?php
declare(strict_types=1);

/** SQL scope for what the viewer may see: their own, plus admin broadcasts (user_id NULL) if admin. */
function notification_scope(Request $req): array
{
    $uid = (int) $req->user['id'];
    return $req->user['role'] === 'admin'
        ? ['(user_id = ? OR user_id IS NULL)', [$uid]]
        : ['user_id = ?', [$uid]];
}

/** GET /notifications — newest 50 */
function h_notifications_list(Request $req): void
{
    [$where, $params] = notification_scope($req);
    $rows = q_all("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC LIMIT 50", $params);
    $out = [];
    foreach ($rows as $n) {
        $ad = $n['related_ad_id'] === null ? null : q_one('SELECT id, title FROM ads WHERE id = ?', [(int) $n['related_ad_id']]);
        $out[] = notification_out($n, $ad);
    }
    respond(['notifications' => $out]);
}

/** GET /notifications/unread-count */
function h_notifications_unread(Request $req): void
{
    [$where, $params] = notification_scope($req);
    respond(['count' => (int) q_val("SELECT COUNT(*) FROM notifications WHERE $where AND is_read = 0", $params)]);
}

/** PATCH /notifications/read-all */
function h_notifications_read_all(Request $req): void
{
    [$where, $params] = notification_scope($req);
    q("UPDATE notifications SET is_read = 1, updated_at = ? WHERE $where AND is_read = 0", array_merge([db_now()], $params));
    respond(['message' => 'All notifications marked as read']);
}

/** PATCH /notifications/:id/read */
function h_notification_read(Request $req): void
{
    $id = $req->params['id'];
    [$where, $params] = notification_scope($req);
    $n = is_valid_id($id) ? q_one("SELECT * FROM notifications WHERE id = ? AND $where", array_merge([(int) $id], $params)) : null;
    if (!$n) {
        throw new HttpError(404, 'Notification not found');
    }
    update_row('notifications', (int) $id, ['is_read' => 1]);
    $n = q_one('SELECT * FROM notifications WHERE id = ?', [(int) $id]);
    respond(['message' => 'Marked as read', 'notification' => notification_out($n)]);
}

route('GET', '/notifications', ['authenticate'], 'h_notifications_list');
route('GET', '/notifications/unread-count', ['authenticate'], 'h_notifications_unread');
route('PATCH', '/notifications/read-all', ['authenticate'], 'h_notifications_read_all');
route('PATCH', '/notifications/:id/read', ['authenticate'], 'h_notification_read');
