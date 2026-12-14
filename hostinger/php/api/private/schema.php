<?php
declare(strict_types=1);

/** MySQL/MariaDB schema, one statement per entry (run in order by install.php). */
return [
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(190) NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('user','moderator','admin_assistant','admin') NOT NULL DEFAULT 'user',
        blocked TINYINT(1) NOT NULL DEFAULT 0,
        phone VARCHAR(50) NULL,
        whatsapp_number VARCHAR(50) NULL,
        telegram_username VARCHAR(100) NULL,
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        UNIQUE KEY uq_users_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(190) NOT NULL,
        slug VARCHAR(190) NOT NULL,
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        UNIQUE KEY uq_categories_name (name),
        UNIQUE KEY uq_categories_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS ad_levels (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(190) NOT NULL,
        price DECIMAL(12,2) NOT NULL DEFAULT 0,
        duration_days INT NULL,
        priority INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        UNIQUE KEY uq_ad_levels_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS ads (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        description TEXT NOT NULL,
        city VARCHAR(100) NULL,
        images LONGTEXT NOT NULL,
        whatsapp_number VARCHAR(50) NOT NULL,
        secondary_phone VARCHAR(50) NULL,
        telegram_username VARCHAR(100) NULL,
        category_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        status ENUM('draft','pending_payment','approved','rejected','expired') NOT NULL DEFAULT 'draft',
        rejection_reason TEXT NULL,
        ad_level_id INT UNSIGNED NOT NULL,
        is_fake TINYINT(1) NOT NULL DEFAULT 0,
        expires_at DATETIME(3) NULL,
        views INT UNSIGNED NOT NULL DEFAULT 0,
        likes INT UNSIGNED NOT NULL DEFAULT 0,
        has_pending_edit TINYINT(1) NOT NULL DEFAULT 0,
        pending_changes LONGTEXT NULL,
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        KEY idx_ads_status_created (status, created_at),
        KEY idx_ads_category (category_id),
        KEY idx_ads_user (user_id),
        KEY idx_ads_pending (has_pending_edit),
        CONSTRAINT fk_ads_category FOREIGN KEY (category_id) REFERENCES categories (id),
        CONSTRAINT fk_ads_level FOREIGN KEY (ad_level_id) REFERENCES ad_levels (id),
        CONSTRAINT fk_ads_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS ad_likes (
        ad_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (ad_id, user_id),
        CONSTRAINT fk_likes_ad FOREIGN KEY (ad_id) REFERENCES ads (id) ON DELETE CASCADE,
        CONSTRAINT fk_likes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS orders (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        ad_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        user_code VARCHAR(32) NOT NULL,
        ad_level_name VARCHAR(190) NOT NULL,
        price DECIMAL(12,2) NOT NULL DEFAULT 0,
        status ENUM('pending_payment','confirmed') NOT NULL DEFAULT 'pending_payment',
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        UNIQUE KEY uq_orders_ad (ad_id),
        UNIQUE KEY uq_orders_code (user_code),
        CONSTRAINT fk_orders_ad FOREIGN KEY (ad_id) REFERENCES ads (id) ON DELETE CASCADE,
        CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "CREATE TABLE IF NOT EXISTS notifications (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        type ENUM('edit_submitted','edit_approved','edit_rejected') NOT NULL,
        message TEXT NOT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        related_ad_id INT UNSIGNED NULL,
        created_at DATETIME(3) NOT NULL,
        updated_at DATETIME(3) NOT NULL,
        KEY idx_notifications_user (user_id, is_read),
        CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
        CONSTRAINT fk_notif_ad FOREIGN KEY (related_ad_id) REFERENCES ads (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
