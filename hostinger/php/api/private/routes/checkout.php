<?php
declare(strict_types=1);

const CHECKOUT_ELIGIBLE = ['pending_payment', 'draft'];
// No look-alike characters (0/O, 1/I) so the code is easy to read out or type into WhatsApp.
const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

function generate_user_code(int $length = 6): string
{
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
    }
    return "ADSL-$code";
}

/**
 * POST /checkout — creates (or returns) the order + unique user code for one of
 * the caller's own ads. The ad level name and price are snapshotted on the order.
 * No bank details are served; the agent shares them on WhatsApp.
 */
function h_checkout_create(Request $req): void
{
    $adId = $req->body['adId'] ?? null;
    if ($adId === null || $adId === '') {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'adId', 'message' => 'adId is required']]]);
    }
    if (!is_valid_id($adId)) {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'adId', 'message' => 'Invalid value']]]);
    }
    $ad = q_one(
        'SELECT a.*, l.name AS l_name, l.price AS l_price FROM ads a JOIN ad_levels l ON l.id = a.ad_level_id WHERE a.id = ?',
        [(int) $adId]
    );
    if (!$ad) {
        throw new HttpError(404, 'Ad not found');
    }
    if ((string) $ad['user_id'] !== (string) $req->user['id']) {
        throw new HttpError(403, 'You do not own this ad');
    }
    if (!in_array($ad['status'], CHECKOUT_ELIGIBLE, true)) {
        throw new HttpError(400, "Ad with status \"{$ad['status']}\" is not eligible for checkout");
    }

    $existing = q_one('SELECT * FROM orders WHERE ad_id = ?', [(int) $adId]);
    if ($existing) {
        respond(['message' => 'Checkout already started for this ad', 'order' => order_out($existing)]);
    }
    if ($ad['status'] === 'draft') {
        update_row('ads', (int) $adId, ['status' => 'pending_payment']);
    }

    $order = null;
    for ($attempt = 0; $attempt < 5 && !$order; $attempt++) {
        try {
            $now = db_now();
            q(
                "INSERT INTO orders (ad_id, user_id, user_code, ad_level_name, price, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'pending_payment', ?, ?)",
                [(int) $adId, (int) $req->user['id'], generate_user_code(), $ad['l_name'], $ad['l_price'], $now, $now]
            );
            $order = q_one('SELECT * FROM orders WHERE id = ?', [(int) db()->lastInsertId()]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062 || $attempt === 4) {
                throw $e;
            }
            // A concurrent request may have created this ad's order already.
            $order = q_one('SELECT * FROM orders WHERE ad_id = ?', [(int) $adId]);
        }
    }
    respond([
        'message' => 'Checkout created. Contact the agent on WhatsApp with your user code to arrange payment.',
        'order' => order_out($order),
    ], 201);
}

/** GET /checkout/:adId */
function h_checkout_get(Request $req): void
{
    $adId = $req->params['adId'];
    if (!is_valid_id($adId)) {
        throw new HttpError(400, 'Invalid adId');
    }
    $order = q_one('SELECT * FROM orders WHERE ad_id = ?', [(int) $adId]);
    if (!$order) {
        throw new HttpError(404, 'No checkout found for this ad');
    }
    if ((string) $order['user_id'] !== (string) $req->user['id']) {
        throw new HttpError(403, 'You do not own this order');
    }
    $out = order_out($order);
    $row = ad_find((int) $adId);
    if ($row) {
        $out['ad'] = ad_out_one($row);
    }
    respond(['order' => $out]);
}

/** GET /checkout/admin/all — admin_assistant+ */
function h_orders_list_admin(Request $req): void
{
    $rows = q_all(
        'SELECT o.*, a.title AS a_title, a.status AS a_status, u.name AS u_name, u.email AS u_email
         FROM orders o
         LEFT JOIN ads a ON a.id = o.ad_id
         LEFT JOIN users u ON u.id = o.user_id
         ORDER BY o.created_at DESC, o.id DESC'
    );
    $orders = array_map(function ($r) {
        $out = order_out($r);
        $out['ad'] = $r['a_title'] === null ? null : ['_id' => sid($r['ad_id']), 'title' => $r['a_title'], 'status' => $r['a_status']];
        $out['user'] = $r['user_id'] === null ? null : ['_id' => sid($r['user_id']), 'name' => $r['u_name'], 'email' => $r['u_email']];
        return $out;
    }, $rows);
    respond(['orders' => $orders]);
}

/** PATCH /checkout/:id/confirm — admin_assistant+. Confirms payment only; approving the ad is separate. */
function h_order_confirm(Request $req): void
{
    $id = $req->params['id'];
    $order = is_valid_id($id) ? q_one('SELECT * FROM orders WHERE id = ?', [(int) $id]) : null;
    if (!$order) {
        throw new HttpError(404, 'Order not found');
    }
    update_row('orders', (int) $id, ['status' => 'confirmed']);
    respond(['message' => 'Payment confirmed', 'order' => order_out(q_one('SELECT * FROM orders WHERE id = ?', [(int) $id]))]);
}

route('GET', '/checkout/admin/all', ['authenticate', 'is_manager'], 'h_orders_list_admin');
route('PATCH', '/checkout/:id/confirm', ['authenticate', 'is_manager'], 'h_order_confirm');
route('POST', '/checkout', ['authenticate'], 'h_checkout_create');
route('GET', '/checkout/:adId', ['authenticate'], 'h_checkout_get');
