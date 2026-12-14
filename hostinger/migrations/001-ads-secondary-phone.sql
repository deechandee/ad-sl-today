-- Run once in phpMyAdmin on a site installed before the second phone number was added.
-- Run it BEFORE uploading the new PHP files (the old code ignores the column).
ALTER TABLE ads ADD COLUMN secondary_phone VARCHAR(50) NULL AFTER whatsapp_number;
