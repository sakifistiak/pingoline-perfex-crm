<?php

defined('BASEPATH') or exit('No direct script access allowed');

$CI = &get_instance();
$db_prefix = db_prefix();

if (!$CI->db->table_exists($db_prefix . 'pingoline_calls')) {
    $CI->db->query("
        CREATE TABLE `{$db_prefix}pingoline_calls` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `call_uid` VARCHAR(100) NOT NULL,
            `lead_id` INT NULL DEFAULT NULL,
            `client_id` INT NULL DEFAULT NULL,
            `staff_id` INT NULL DEFAULT NULL,
            `extension` VARCHAR(30) NULL DEFAULT NULL,
            `phone` VARCHAR(40) NULL DEFAULT NULL,
            `direction` VARCHAR(20) NOT NULL DEFAULT 'outbound',
            `disposition` VARCHAR(40) NULL DEFAULT NULL,
            `duration` INT NOT NULL DEFAULT 0,
            `billsec` INT NOT NULL DEFAULT 0,
            `has_recording` TINYINT(1) NOT NULL DEFAULT 0,
            `recording_url` VARCHAR(500) NULL DEFAULT NULL,
            `reference` VARCHAR(100) NULL DEFAULT NULL,
            `note` TEXT NULL,
            `started_at` DATETIME NULL DEFAULT NULL,
            `ended_at` DATETIME NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_call_uid` (`call_uid`),
            KEY `idx_lead_id` (`lead_id`),
            KEY `idx_phone` (`phone`),
            KEY `idx_staff_id` (`staff_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

if (!$CI->db->table_exists($db_prefix . 'pingoline_staff_extensions')) {
    $CI->db->query("
        CREATE TABLE `{$db_prefix}pingoline_staff_extensions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `staff_id` INT NOT NULL,
            `extension_number` VARCHAR(30) NOT NULL,
            `sip_username` VARCHAR(120) NULL DEFAULT NULL,
            `sip_password` TEXT NULL DEFAULT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_staff_id` (`staff_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

// Encrypted passwords are longer than the old column.
$CI->db->query("ALTER TABLE `{$db_prefix}pingoline_staff_extensions` MODIFY `sip_password` TEXT NULL");

// Rows made by version 1.0 were read from the wrong fields: read the last 30 days again.
if (get_option('pingoline_crm_active') === '') {
    update_option('pingoline_crm_active', '0');
    update_option('pingoline_last_sync_at', '');
}

if (get_option('pingoline_ws_url') === '') {
    update_option('pingoline_ws_url', 'wss://sip.pingoline.com/ws');
}
if (get_option('pingoline_sip_domain') === '') {
    update_option('pingoline_sip_domain', 'sip.pingoline.com');
}

if (get_option('pingoline_base_url') === '') {
    update_option('pingoline_base_url', 'https://pingoline.com/api/v1');
}
if (get_option('pingoline_live_popup_enabled') === '') {
    update_option('pingoline_live_popup_enabled', '1');
}
