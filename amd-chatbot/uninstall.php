<?php
/**
 * AMD Chatbot — uninstall cleanup.
 *
 * Runs only when the plugin is deleted from the WordPress admin. Removes the
 * custom tables and options so no orphaned data is left behind.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Drop custom tables.
$tables = array(
    $wpdb->prefix . 'amd_chatbot_messages',
    $wpdb->prefix . 'amd_chatbot_sessions',
    $wpdb->prefix . 'amd_chatbot_knowledge',
);
foreach ($tables as $table) {
    // Table names cannot be parameterised; they are built from the trusted prefix.
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}

// Remove options.
$options = array(
    'amd_chatbot_settings',
    'amd_chatbot_appearance',
    'amd_chatbot_exclusions',
    'amd_chatbot_db_version',
    'amd_chatbot_keys',
    'amd_chatbot_fallback_salt',
);
foreach ($options as $option) {
    delete_option($option);
}
