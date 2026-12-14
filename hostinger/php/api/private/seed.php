<?php
declare(strict_types=1);

/**
 * Loads reference data (categories, ad levels) and, optionally, the Ayurvedic
 * demo ads from seed-data.json. Used only by install.php. Safe to re-run:
 * existing rows (matched by unique name) are left alone.
 *
 * @return array{categories:int, levels:int, demoAds:int, missingImages:string[]}
 */
function adsl_seed(PDO $pdo, bool $withDemoAds): array
{
    $data = json_decode((string) file_get_contents(__DIR__ . '/seed-data.json'), true);
    if (!is_array($data)) {
        throw new RuntimeException('seed-data.json is missing or invalid.');
    }
    $now = static function (int $secondsAgo = 0): string {
        return gmdate('Y-m-d H:i:s', time() - $secondsAgo) . '.000';
    };
    $result = ['categories' => 0, 'levels' => 0, 'demoAds' => 0, 'missingImages' => []];

    $cat = $pdo->prepare('INSERT IGNORE INTO categories (name, slug, created_at, updated_at) VALUES (?, ?, ?, ?)');
    foreach ($data['categories'] as $c) {
        $cat->execute([$c['name'], $c['slug'], $now(), $now()]);
        $result['categories'] += $cat->rowCount();
    }
    $lvl = $pdo->prepare(
        'INSERT IGNORE INTO ad_levels (name, price, duration_days, priority, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($data['adLevels'] as $l) {
        $lvl->execute([$l['name'], $l['price'], $l['durationDays'], $l['priority'], $l['isActive'] ? 1 : 0, $now(), $now()]);
        $result['levels'] += $lvl->rowCount();
    }

    if (!$withDemoAds) {
        return $result;
    }

    // A login-less owner for the demo ads (random password nobody knows).
    $email = 'demo.seller@adsltoday.test';
    $pdo->prepare("INSERT IGNORE INTO users (name, email, password, role, blocked, whatsapp_number, created_at, updated_at) VALUES ('Demo Seller', ?, ?, 'user', 0, '0770000000', ?, ?)")
        ->execute([$email, password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT), $now(), $now()]);
    $ownerId = (int) $pdo->query('SELECT id FROM users WHERE email = ' . $pdo->quote($email))->fetchColumn();

    $catIds = $pdo->query('SELECT name, id FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
    $lvlIds = $pdo->query('SELECT name, id FROM ad_levels')->fetchAll(PDO::FETCH_KEY_PAIR);
    $exists = $pdo->prepare('SELECT 1 FROM ads WHERE user_id = ? AND title = ?');
    $ins = $pdo->prepare(
        "INSERT INTO ads (title, description, city, images, whatsapp_number, category_id, user_id, status, ad_level_id,
                          is_fake, views, likes, has_pending_edit, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'approved', ?, 0, 0, 0, 0, ?, ?)"
    );
    foreach ($data['demoAds'] as $ad) {
        $exists->execute([$ownerId, $ad['title']]);
        if ($exists->fetchColumn() || !isset($catIds[$ad['category']], $lvlIds[$ad['adLevel']])) {
            continue;
        }
        $paths = [];
        foreach ($ad['images'] as $file) {
            if (!is_file(dirname(__DIR__, 2) . '/uploads/ads/' . $file)) {
                $result['missingImages'][] = $file;
                continue;
            }
            $paths[] = '/uploads/ads/' . $file;
        }
        $created = $now((int) $ad['hoursAgo'] * 3600);
        $ins->execute([
            $ad['title'], $ad['description'], $ad['city'], json_encode($paths), $ad['whatsappNumber'],
            $catIds[$ad['category']], $ownerId, $lvlIds[$ad['adLevel']], $created, $created,
        ]);
        $result['demoAds']++;
    }
    return $result;
}
