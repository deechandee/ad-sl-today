<?php
declare(strict_types=1);

/** GET /categories (public) */
function h_categories_list(Request $req): void
{
    $rows = q_all('SELECT * FROM categories ORDER BY name ASC');
    respond(['categories' => array_map('category_out', $rows)]);
}

/** POST /categories — admin_assistant+. Family-friendly categories only. */
function h_category_create(Request $req): void
{
    $name = $req->str('name');
    if ($name === '') {
        throw new HttpError(400, 'Validation failed', ['errors' => [['field' => 'name', 'message' => 'Category name is required']]]);
    }
    if (mb_strlen($name) > 190) {
        throw new HttpError(400, 'Category name is too long');
    }
    if (q_one('SELECT id FROM categories WHERE name = ?', [$name])) {
        throw new HttpError(409, 'Category already exists');
    }
    $slug = slugify($name);
    // Sinhala-only names slugify to '' — keep slugs unique anyway.
    if ($slug === '' || q_one('SELECT id FROM categories WHERE slug = ?', [$slug])) {
        $slug = ($slug === '' ? 'category' : $slug) . '-' . bin2hex(random_bytes(3));
    }
    $now = db_now();
    q('INSERT INTO categories (name, slug, created_at, updated_at) VALUES (?, ?, ?, ?)', [$name, $slug, $now, $now]);
    $category = q_one('SELECT * FROM categories WHERE id = ?', [(int) db()->lastInsertId()]);
    respond(['message' => 'Category created', 'category' => category_out($category)], 201);
}

/**
 * DELETE /categories/:id?reassignTo=<id> — admin only. If ads still use the
 * category, they must be moved to another one first.
 */
function h_category_delete(Request $req): void
{
    $id = $req->params['id'];
    $category = is_valid_id($id) ? q_one('SELECT * FROM categories WHERE id = ?', [(int) $id]) : null;
    if (!$category) {
        throw new HttpError(404, 'Category not found');
    }
    $adsCount = (int) q_val('SELECT COUNT(*) FROM ads WHERE category_id = ?', [(int) $id]);
    if ($adsCount > 0) {
        $reassign = $req->query['reassignTo'] ?? '';
        if ($reassign === '') {
            throw new HttpError(
                400,
                "This category has $adsCount ad(s). Choose a replacement category to move them into before deleting.",
                ['adsCount' => $adsCount]
            );
        }
        if ((string) $reassign === (string) $id) {
            throw new HttpError(400, 'Replacement category must be different from the one being deleted');
        }
        $replacement = is_valid_id($reassign) ? q_one('SELECT id FROM categories WHERE id = ?', [(int) $reassign]) : null;
        if (!$replacement) {
            throw new HttpError(400, 'Replacement category not found');
        }
        q('UPDATE ads SET category_id = ?, updated_at = ? WHERE category_id = ?', [(int) $reassign, db_now(), (int) $id]);
    }
    q('DELETE FROM categories WHERE id = ?', [(int) $id]);
    respond(['message' => 'Category deleted']);
}

route('GET', '/categories', [], 'h_categories_list');
route('POST', '/categories', ['authenticate', 'is_manager'], 'h_category_create');
route('DELETE', '/categories/:id', ['authenticate', 'is_admin'], 'h_category_delete');
