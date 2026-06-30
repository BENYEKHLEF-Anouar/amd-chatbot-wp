<?php
/**
 * Plugin Name: AMD Chatbot
 * Plugin URI:  https://agence-marketing-digital.ma
 * Description: Chatbot IA intelligent et personnalisé pour votre site WordPress, alimenté par Claude et Gemini avec intégration d'une base de connaissances locale (RAG).
 * Version:     1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: <a href="https://anouar-benyekhlef-portfolio.vercel.app/">Anouar BENYEKHLEF</a>
 * Author URI:  https://agence-marketing-digital.ma
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: amd-chatbot
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define plugin constants
define('AMD_CHATBOT_VERSION', '1.0.0');
define('AMD_CHATBOT_DB_VERSION', '2'); // bump to trigger dbDelta on upgrade
define('AMD_CHATBOT_FILE', __FILE__);
define('AMD_CHATBOT_BASENAME', plugin_basename(__FILE__));
define('AMD_CHATBOT_PATH', plugin_dir_path(__FILE__));
define('AMD_CHATBOT_URL', plugin_dir_url(__FILE__));

/**
 * Return the SQL statements used to (re)create the plugin tables.
 * Shared by activation and the version-gated upgrade routine so the schema
 * has a single source of truth.
 *
 * @return string[]
 */
function amd_chatbot_table_schemas() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $table_sessions  = $wpdb->prefix . 'amd_chatbot_sessions';
    $table_messages  = $wpdb->prefix . 'amd_chatbot_messages';
    $table_knowledge = $wpdb->prefix . 'amd_chatbot_knowledge';

    return array(
        "CREATE TABLE $table_sessions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_token varchar(64) NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            ip_address varchar(45) NOT NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            updated_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            UNIQUE KEY session_token (session_token)
        ) $charset_collate;",

        "CREATE TABLE $table_messages (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id bigint(20) NOT NULL,
            role varchar(20) NOT NULL,
            content longtext NOT NULL,
            tokens_used int(11) DEFAULT 0,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY session_id (session_id)
        ) $charset_collate;",

        "CREATE TABLE $table_knowledge (
            id int(11) NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            content longtext NOT NULL,
            source_type varchar(50) NOT NULL,
            source_id bigint(20) DEFAULT NULL,
            hash varchar(32) NOT NULL,
            created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
            PRIMARY KEY  (id),
            KEY hash (hash)
        ) $charset_collate;",
    );
}

/**
 * Create/upgrade tables via dbDelta.
 */
function amd_chatbot_install_tables() {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    foreach (amd_chatbot_table_schemas() as $sql) {
        dbDelta($sql);
    }
    update_option('amd_chatbot_db_version', AMD_CHATBOT_DB_VERSION);
}

/**
 * Seed default options without clobbering existing configuration.
 */
function amd_chatbot_seed_default_options() {
    if (false === get_option('amd_chatbot_settings')) {
        update_option('amd_chatbot_settings', array(
            'provider'         => 'claude',
            'api_key'          => '',
            'model'            => 'claude-opus-4-8',
            'system_prompt'    => 'Tu es AMD Chatbot, un assistant utile représentant l\'Agence Marketing Digital au Maroc. Réponds de manière polie et professionnelle en français.',
            'temperature'      => 0.5,
            'max_tokens'       => 1000,
            'rate_limit'       => 20, // requests per minute, per IP
            'enable_artifacts' => 0,
        ));
    }

    if (false === get_option('amd_chatbot_appearance')) {
        update_option('amd_chatbot_appearance', array(
            'position'         => 'bottom-right',
            'primary_color'    => '#2563eb',
            'user_bubble_color' => '#eff6ff',
            'widget_bg'        => '#ffffff',
            'title'            => 'Support AMD',
            'welcome_message'  => 'Bonjour ! Comment puis-je vous aider aujourd\'hui ?',
            'placeholder'      => 'Écrivez votre message...',
            'launcher_icon'    => 'message-square',
        ));
    }
}

/**
 * Activation Hook: create tables + seed defaults.
 */
function amd_chatbot_activate() {
    amd_chatbot_install_tables();
    amd_chatbot_seed_default_options();
}
register_activation_hook(__FILE__, 'amd_chatbot_activate');

/**
 * Main plugin bootstrap (singleton).
 */
class AMDChatbot {
    private static $instance = null;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->maybe_upgrade();
        $this->load_modules();
    }

    /**
     * Run schema upgrades when the bundled DB version is newer than what's stored.
     * Lets the plugin self-heal its tables after an update without re-activation.
     */
    private function maybe_upgrade() {
        if (get_option('amd_chatbot_db_version') !== AMD_CHATBOT_DB_VERSION) {
            amd_chatbot_install_tables();
            amd_chatbot_seed_default_options();
        }
    }

    private function load_modules() {
        if (is_admin()) {
            require_once AMD_CHATBOT_PATH . 'includes/class-amd-chatbot-admin.php';
            AMDChatbot_Admin::get_instance();
        }

        require_once AMD_CHATBOT_PATH . 'includes/class-amd-chatbot-public.php';
        AMDChatbot_Public::get_instance();
    }
}

// Start the plugin engine once WordPress has loaded all plugins.
add_action('plugins_loaded', array('AMDChatbot', 'get_instance'));

/**
 * Get secure encryption key derived from WordPress configuration salts.
 */
function amd_chatbot_get_encryption_key() {
    $salt = defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '';
    if (empty($salt) && defined('AUTH_KEY')) {
        $salt = AUTH_KEY;
    }
    if (empty($salt)) {
        $salt = 'amd_default_fallback_salt_39824';
    }
    return hash_hmac('sha256', 'amd_chatbot_key_derivation_v1', $salt, true);
}

/**
 * Encrypt a string using AES-256-CBC.
 */
function amd_chatbot_encrypt_key($plaintext) {
    if (empty($plaintext)) {
        return '';
    }
    $key = amd_chatbot_get_encryption_key();
    $iv_length = openssl_cipher_iv_length('aes-256-cbc');
    $iv = openssl_random_pseudo_bytes($iv_length);
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $ciphertext);
}

/**
 * Decrypt a string using AES-256-CBC.
 */
function amd_chatbot_decrypt_key($cipher_base64) {
    if (empty($cipher_base64)) {
        return '';
    }
    $data = base64_decode($cipher_base64);
    $key = amd_chatbot_get_encryption_key();
    $iv_length = openssl_cipher_iv_length('aes-256-cbc');
    if (strlen($data) <= $iv_length) {
        return '';
    }
    $iv = substr($data, 0, $iv_length);
    $ciphertext = substr($data, $iv_length);
    return openssl_decrypt($ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
}
