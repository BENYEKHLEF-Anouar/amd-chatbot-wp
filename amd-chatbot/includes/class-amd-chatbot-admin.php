<?php
/**
 * Admin Panel Manager for AMD Chatbot
 */

if (!defined('ABSPATH')) {
    exit;
}

class AMDChatbot_Admin {
    private static $instance = null;

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Hooks for admin menu and asset enqueues
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_post_amd_chatbot_save_settings', array($this, 'save_settings'));
        add_action('admin_post_amd_chatbot_crawl_url', array($this, 'crawl_url'));
        add_action('admin_post_amd_chatbot_upload_file', array($this, 'upload_file'));
        add_action('admin_post_amd_chatbot_save_exclusions', array($this, 'save_exclusions'));
        add_action('admin_post_amd_chatbot_bulk_delete_sessions', array($this, 'bulk_delete_sessions'));
        add_action('admin_post_amd_chatbot_add_manual_knowledge', array($this, 'add_manual_knowledge'));
        add_action('admin_post_amd_chatbot_clear_all_knowledge', array($this, 'clear_all_knowledge'));
        add_action('admin_post_amd_chatbot_bulk_delete_knowledge', array($this, 'bulk_delete_knowledge'));
        add_action('wp_ajax_amd_chatbot_fetch_models', array($this, 'ajax_fetch_models'));
        add_action('admin_notices', array($this, 'maybe_salt_warning'));
    }

    /**
     * Warn admins when WordPress security salts are missing, so they know the
     * stored API keys are protected only by the generated per-site fallback salt
     * and should add proper salts to wp-config.php.
     */
    public function maybe_salt_warning() {
        if (!current_user_can('manage_options') || !function_exists('amd_chatbot_missing_wp_salts')) {
            return;
        }
        if (!amd_chatbot_missing_wp_salts()) {
            return;
        }
        echo '<div class="notice notice-warning"><p><strong>AMD Chatbot :</strong> '
            . esc_html__(
                "Les clés de sécurité WordPress (SECURE_AUTH_KEY / AUTH_KEY) sont absentes. Vos clés API sont chiffrées avec une clé de secours générée localement — pour une protection optimale, ajoutez des salts uniques à votre fichier wp-config.php.",
                'amd-chatbot'
            )
            . ' <a href="https://api.wordpress.org/secret-key/1.1/salt/" target="_blank" rel="noopener noreferrer">'
            . esc_html__('Générer des salts', 'amd-chatbot') . '</a></p></div>';
    }

    /**
     * Register Admin Dashboard Menu
     */
    public function add_admin_menu() {
        $robot_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="14" height="11" rx="2"/><path d="M10 6V3M8 3h4"/><circle cx="7" cy="11" r="1" fill="currentColor"/><circle cx="13" cy="11" r="1" fill="currentColor"/><path d="M7 14h6"/></svg>';
        $icon_url = 'data:image/svg+xml;base64,' . base64_encode($robot_svg);

        add_menu_page(
            'AMD Chatbot',
            'AMD Chatbot',
            'manage_options',
            'amd-chatbot',
            array($this, 'render_dashboard'),
            $icon_url,
            100
        );
    }

    /**
     * Enqueue Admin Styles and Scripts
     */
    public function enqueue_admin_assets($hook) {
        if ('toplevel_page_amd-chatbot' !== $hook) {
            return;
        }
        
        wp_add_inline_style('wp-admin', "
            .amd-spin { animation: amd-spin 1.2s linear infinite; }
            @keyframes amd-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
            .amd-dashboard { max-width: 1200px; margin: 20px 20px 20px 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen-Sans, Ubuntu, Cantarell, sans-serif; }
            .amd-card { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; box-shadow: 0 1px 1px rgba(0,0,0,.04); padding: 24px; margin-bottom: 20px; }
            .amd-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; border-bottom: 1px solid #f0f0f1; padding-bottom: 16px; }
            .amd-title { font-size: 20px; font-weight: 600; color: #1d2327; margin: 0; display: flex; align-items: center; gap: 8px; }
            .amd-tabs { display: flex; border-bottom: 1px solid #dcdcde; margin-bottom: 20px; gap: 0; }
            .amd-tab-link { padding: 10px 16px; text-decoration: none; color: #1d2327; font-weight: 500; font-size: 14px; border: 1px solid transparent; border-bottom: none; background: transparent; cursor: pointer; margin-bottom: -1px; transition: none; border-radius: 4px 4px 0 0; }
            .amd-tab-link:hover { color: #2271b1; background: #f6f7f7; }
            .amd-tab-link.active { color: #1d2327; background: #fff; border-color: #dcdcde; border-bottom-color: #fff; font-weight: 600; }
            .amd-tab-content { display: none; }
            .amd-tab-content.active { display: block; padding-top: 14px; }
            .amd-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 24px; }
            @media (max-width: 820px) { .amd-grid { grid-template-columns: 1fr; } }
            
            /* Modern, clean form lines */
            .amd-form-row { display: flex; padding: 16px 0; border-bottom: 1px solid #f0f0f1; margin-bottom: 0; align-items: flex-start; }
            .amd-form-row:last-child { border-bottom: none; }
            .amd-form-row label { width: 220px; flex-shrink: 0; font-weight: 600; color: #1d2327; font-size: 14px; padding-top: 8px; }
            .amd-form-field { flex: 1; }
            
            .amd-input-text { padding: 8px 12px; border: 1px solid #8c8f94; border-radius: 4px; font-size: 14px; color: #2c3338; width: 100%; max-width: 500px; box-sizing: border-box; outline: none; transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out; background-color: #fff; }
            .amd-input-text:focus { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; outline: 2px solid transparent; }
            .amd-input-masked { -webkit-text-security: disc !important; text-security: disc !important; }
            
            select.amd-input-text {
                max-width: 280px;
                padding-right: 32px;
                background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20400%20400%22%3E%3Cpath%20fill%3D%22%232c3338%22%20d%3D%22M100%20150l100%20100%20100-100H100z%22%2F%3E%3C%2Fsvg%3E') !important;
                background-repeat: no-repeat !important;
                background-position: right 10px top 50% !important;
                background-size: 12px 12px !important;
                appearance: none !important;
                -webkit-appearance: none !important;
            }
            .amd-textarea { min-height: 140px; resize: vertical; line-height: 1.5; font-family: Consolas, Monaco, monospace; font-size: 13px; }
            
            .amd-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; background: #2271b1; color: #fff; border: 1px solid #135e96; padding: 8px 18px; border-radius: 3px; font-weight: 500; font-size: 13px; cursor: pointer; box-shadow: 0 1px 0 #135e96; text-decoration: none; }
            .amd-btn:hover { background: #135e96; border-color: #0f4c7a; color: #fff; }
            .amd-btn-primary { background: #2271b1; }
            .amd-btn-primary:hover { background: #135e96; }
            .amd-btn-secondary { background: #f6f7f7; color: #2271b1; border-color: #2271b1; box-shadow: none; }
            .amd-btn-secondary:hover { background: #f0f0f1; border-color: #135e96; color: #135e96; }
            
            .amd-subcard { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; margin-bottom: 20px; box-shadow: 0 1px 1px rgba(0,0,0,.04); }
            .amd-subcard .amd-form-row { flex-direction: column; align-items: stretch; padding: 10px 0; border-bottom: none; }
            .amd-subcard .amd-form-row label { width: auto; padding-top: 0; margin-bottom: 8px; }
            .amd-subcard-title { font-size: 14px; font-weight: 600; color: #1d2327; margin-top: 0; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid #f0f0f1; padding-bottom: 10px; }
            .amd-badge { display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; text-transform: uppercase; }
            .amd-badge-success { background: #dcfce7; color: #166534; }
            .amd-badge-info { background: #dbeafe; color: #1e40af; }
            
            .amd-table { width: 100%; border-collapse: collapse; text-align: left; margin-top: 8px; }
            .amd-table th { padding: 14px 14px; border-bottom: 1px solid #c3c4c7; color: #1d2327; font-weight: 600; font-size: 13px; }
            .amd-table td { padding: 16px 14px; border-bottom: 1px solid #f0f0f1; font-size: 13px; color: #2c3338; }
            .amd-table tr:hover td { background: #f6f7f7; }

            /* --- Toolbars (filters + bulk actions) --- */
            .amd-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px 16px; flex-wrap: wrap; margin-bottom: 20px; }
            .amd-toolbar__group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            /* Unified control: same 36px height for inputs, selects, date pickers and buttons. */
            .amd-control { height: 36px; box-sizing: border-box; margin: 0; padding: 0 12px; border: 1px solid #8c8f94; border-radius: 4px; background-color: #fff; font-size: 13px; color: #2c3338; line-height: normal; outline: none; transition: border-color 0.15s, box-shadow 0.15s; }
            .amd-control:focus { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
            select.amd-control {
                padding-right: 30px; cursor: pointer;
                appearance: none; -webkit-appearance: none;
                background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20400%20400%22%3E%3Cpath%20fill%3D%22%232c3338%22%20d%3D%22M100%20150l100%20100%20100-100H100z%22%2F%3E%3C%2Fsvg%3E');
                background-repeat: no-repeat; background-position: right 10px center; background-size: 11px 11px;
            }
            input[type=date].amd-control { padding-right: 8px; }
            .amd-control--search { min-width: 230px; }
            .amd-field { display: inline-flex; align-items: center; gap: 6px; }
            .amd-field > .dashicons { color: #646970; font-size: 17px; width: 17px; height: 17px; flex-shrink: 0; }
            /* Buttons sitting in a toolbar match the 36px control height. */
            .amd-toolbar .amd-btn, .amd-btn.amd-btn-tool { height: 36px; padding: 0 14px; }
            
            /* Hide WordPress' own admin notices on this screen so only our styled banner shows. */
            .wrap.amd-dashboard > .notice,
            .wrap.amd-dashboard > .updated,
            .wrap.amd-dashboard > .error { display: none !important; }

            /* On-brand notice banner (success / error) */
            .amd-notice { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border: 1px solid; border-radius: 6px; margin: 0 0 20px 0; font-size: 13.5px; line-height: 1.5; animation: amd-notice-in 0.25s ease; }
            @keyframes amd-notice-in { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
            .amd-notice--success { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
            .amd-notice--error { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
            .amd-notice__icon { flex-shrink: 0; margin-top: 1px; font-size: 18px; width: 18px; height: 18px; }
            .amd-notice__msg { flex: 1; }
            .amd-notice__close { background: none; border: none; cursor: pointer; color: inherit; opacity: 0.55; padding: 0; font-size: 16px; line-height: 1; width: 18px; height: 18px; }
            .amd-notice__close .dashicons { font-size: 18px; width: 18px; height: 18px; }
            .amd-notice__close:hover { opacity: 1; }
            .amd-notice.amd-notice--hiding { opacity: 0; transform: translateY(-6px); transition: opacity 0.4s ease, transform 0.4s ease; }
            
            .amd-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); z-index: 99999; justify-content: center; align-items: center; }
            .amd-modal-content { background: #fff; width: 420px; height: 600px; border-radius: 8px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.15); border: 1px solid #c3c4c7; }
            .amd-modal-header { background: #1d2327; color: #fff; padding: 14px 18px; display: flex; align-items: center; justify-content: space-between; }
            .amd-modal-title { font-weight: 600; font-size: 14px; margin: 0; display: flex; align-items: center; gap: 8px; }
            .amd-modal-close { background: transparent; border: none; color: #fff; font-size: 22px; cursor: pointer; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 50%; }
            .amd-modal-close:hover { background: rgba(255,255,255,0.1); }
            .amd-modal-messages { flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 10px; background: #f6f7f7; }
            .amd-modal-msg { max-width: 85%; padding: 8px 12px; border-radius: 8px; font-size: 13px; line-height: 1.5; word-wrap: break-word; white-space: pre-wrap; }
            .amd-modal-msg-user { background: #dbeafe; color: #1e40af; align-self: flex-end; border-bottom-right-radius: 1px; }
            .amd-modal-msg-bot { background: #fff; color: #2c3338; align-self: flex-start; border-bottom-left-radius: 1px; border: 1px solid #dcdcde; }
        ");
    }

    /**
     * Build a styled, dismissible notice banner.
     *
     * @param string $type    'success' or 'error'.
     * @param string $message Plain-text message (escaped here).
     * @return string Safe HTML.
     */
    private function render_notice($type, $message) {
        $type = ($type === 'error') ? 'error' : 'success';
        $icon = ($type === 'error') ? 'warning' : 'yes-alt';
        return sprintf(
            '<div class="amd-notice amd-notice--%1$s" role="status" aria-live="polite">'
                . '<span class="amd-notice__icon dashicons dashicons-%2$s"></span>'
                . '<span class="amd-notice__msg">%3$s</span>'
                . '<button type="button" class="amd-notice__close" aria-label="%4$s"><span class="dashicons dashicons-no-alt"></span></button>'
            . '</div>',
            esc_attr($type),
            esc_attr($icon),
            esc_html($message),
            esc_attr__('Fermer', 'amd-chatbot')
        );
    }

    /**
     * Strip stray backslashes from short UI text fields (title, welcome message,
     * placeholder). Earlier saves that didn't unslash $_POST left runaway escaping
     * artifacts like "aujourd\\\'hui"; these fields never legitimately contain a
     * backslash, so removing them all is safe and self-heals the stored value.
     */
    private function clean_quote_slashes($value) {
        return str_replace('\\', '', (string) $value);
    }

    /**
     * Derive a human-readable device type and operating system from a raw
     * User-Agent string. Best-effort heuristics — good enough for a history log.
     *
     * @return array{device:string, os:string}
     */
    private function parse_user_agent($ua) {
        $ua = (string) $ua;
        if ($ua === '') {
            return array('device' => '—', 'os' => '—');
        }

        // Operating system.
        if (preg_match('/Windows NT 10/i', $ua))      $os = 'Windows 10/11';
        elseif (preg_match('/Windows NT 6\.3/i', $ua)) $os = 'Windows 8.1';
        elseif (preg_match('/Windows NT 6\.1/i', $ua)) $os = 'Windows 7';
        elseif (preg_match('/Windows/i', $ua))         $os = 'Windows';
        elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) $os = 'iOS';
        elseif (preg_match('/Mac OS X/i', $ua))        $os = 'macOS';
        elseif (preg_match('/Android/i', $ua))         $os = 'Android';
        elseif (preg_match('/Linux/i', $ua))           $os = 'Linux';
        else                                            $os = 'Inconnu';

        // Device type.
        if (preg_match('/iPad|Tablet/i', $ua))                       $device = 'Tablette';
        elseif (preg_match('/Mobi|iPhone|Android.*Mobile/i', $ua))   $device = 'Mobile';
        else                                                          $device = 'Ordinateur';

        return array('device' => $device, 'os' => $os);
    }

    /**
     * Compact a URL to "host/path" (truncated) for display in a narrow cell.
     */
    private function short_url($url) {
        $url = (string) $url;
        if ($url === '') {
            return '';
        }
        $parts = wp_parse_url($url);
        if (!$parts || empty($parts['host'])) {
            $short = $url;
        } else {
            $short = $parts['host'] . ($parts['path'] ?? '');
        }
        return mb_strlen($short) > 40 ? mb_substr($short, 0, 37) . '…' : $short;
    }

    /**
     * Render the Admin Dashboard
     */
    public function render_dashboard() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $settings = get_option('amd_chatbot_settings', array());
        $appearance = get_option('amd_chatbot_appearance', array());

        // Resolve the active tab server-side (from ?tab=) so the correct tab renders
        // immediately — no flash of the General tab before JS kicks in.
        $allowed_tabs = array('general', 'keys', 'appearance', 'knowledge', 'conversations');
        $tab_param = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'general';
        if (!in_array($tab_param, $allowed_tabs, true)) {
            $tab_param = 'general';
        }
        $active_tab = 'tab-' . $tab_param;

        global $wpdb;
        $table_knowledge = $wpdb->prefix . 'amd_chatbot_knowledge';
        $knowledge_items = $wpdb->get_results("SELECT * FROM $table_knowledge ORDER BY id DESC LIMIT 50");

        $table_sessions = $wpdb->prefix . 'amd_chatbot_sessions';
        $sessions = $wpdb->get_results("SELECT s.*, count(m.id) as msg_count FROM $table_sessions s LEFT JOIN {$wpdb->prefix}amd_chatbot_messages m ON s.id = m.session_id GROUP BY s.id ORDER BY s.updated_at DESC LIMIT 20");
        ?>
        <?php 
        $keys = get_option('amd_chatbot_keys', array());
        $has_keys = array(
            'claude' => !empty($keys['claude']),
            'gemini' => !empty($keys['gemini']),
            'openai' => !empty($keys['openai']),
        );
        ?>
        <script>
            var amdChatbotAdmin = {
                ajaxurl: '<?php echo esc_url(admin_url('admin-ajax.php')); ?>',
                security: '<?php echo esc_js(wp_create_nonce('amd_chatbot_admin_ajax')); ?>',
                savedModel: '<?php echo esc_js($settings['model'] ?? ''); ?>',
                hasKeys: <?php echo wp_json_encode($has_keys); ?>
            };
        </script>
        <div class="wrap amd-dashboard">
            <h1 class="screen-reader-text">AMD Chatbot — Administration</h1>
            <?php
            // Map URL flags to a single styled banner. Success keys first, then errors.
            $notices = array(
                'settings-saved'   => array('success', 'Configuration enregistrée avec succès.'),
                'crawled'          => array('success', 'Page indexée et ajoutée à la base de connaissances.'),
                'uploaded'         => array('success', 'Fichier importé et indexé avec succès.'),
                'exclusions-saved' => array('success', 'Liste des exclusions enregistrée.'),
                'deleted'          => array('success', 'Ressource supprimée.'),
            );
            $errors = array(
                'empty-url'    => 'Veuillez fournir une URL valide à indexer.',
                'empty-file'   => 'Aucun fichier sélectionné.',
                'empty-manual' => 'Veuillez remplir tous les champs obligatoires.',
            );

            $amd_notice_html = '';
            foreach ($notices as $key => $notice) {
                if (isset($_GET[$key])) {
                    $amd_notice_html = $this->render_notice('success', $notice[1]);
                    break; // one banner at a time
                }
            }
            if ($amd_notice_html === '' && isset($_GET['error']) && isset($errors[$_GET['error']])) {
                $amd_notice_html = $this->render_notice('error', $errors[$_GET['error']]);
            }
            ?>
            <script>
            (function() {
                if (window.history && window.history.replaceState) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('settings-saved');
                    url.searchParams.delete('crawled');
                    url.searchParams.delete('uploaded');
                    url.searchParams.delete('exclusions-saved');
                    url.searchParams.delete('deleted');
                    url.searchParams.delete('error');
                    window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
                }
            })();
            </script>
            <div class="amd-card">
                <div class="amd-header">
                    <h2 class="amd-title">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="width: 24px; height: 24px; color: #2271b1; flex-shrink: 0;"><rect x="3" y="6" width="14" height="11" rx="2"/><path d="M10 6V3M8 3h4"/><circle cx="7" cy="11" r="1" fill="currentColor"/><circle cx="13" cy="11" r="1" fill="currentColor"/><path d="M7 14h6"/></svg>
                        <span>AMD Chatbot — Administration</span>
                    </h2>
                    <span class="amd-badge amd-badge-info">Version <?php echo esc_html(AMD_CHATBOT_VERSION); ?></span>
                </div>

                <?php echo $amd_notice_html; // already escaped in render_notice() ?>

                <div class="amd-tabs">
                    <button class="amd-tab-link <?php echo $active_tab === 'tab-general' ? 'active' : ''; ?>" data-target="tab-general">Paramètres Généraux</button>
                    <button class="amd-tab-link <?php echo $active_tab === 'tab-keys' ? 'active' : ''; ?>" data-target="tab-keys">Gestion des Clés API</button>
                    <button class="amd-tab-link <?php echo $active_tab === 'tab-appearance' ? 'active' : ''; ?>" data-target="tab-appearance">Apparence du Widget</button>
                    <button class="amd-tab-link <?php echo $active_tab === 'tab-knowledge' ? 'active' : ''; ?>" data-target="tab-knowledge">Base de Connaissances</button>
                    <button class="amd-tab-link <?php echo $active_tab === 'tab-conversations' ? 'active' : ''; ?>" data-target="tab-conversations">Conversations</button>
                </div>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="amd_chatbot_save_settings">
                    <input type="hidden" name="active_tab" id="active-tab-input" value="<?php echo esc_attr($active_tab); ?>">
                    <?php wp_nonce_field('amd_chatbot_save_action', 'amd_chatbot_nonce'); ?>

                    <!-- TAB 1: GENERAL SETTINGS -->
                    <div id="tab-general" class="amd-tab-content <?php echo $active_tab === 'tab-general' ? 'active' : ''; ?>">
                        <div class="amd-form-row">
                            <label for="provider">Fournisseur de Modèle</label>
                            <div class="amd-form-field">
                                <select id="provider" name="provider" class="amd-input-text" onchange="
                                    if (this.value === 'gemini') {
                                        document.getElementById('api_key_label').textContent = 'Clé API Google (Gemini)';
                                        document.getElementById('api_key').placeholder = 'AIzaSy...';
                                    } else if (this.value === 'openai') {
                                        document.getElementById('api_key_label').textContent = 'Clé API OpenAI (ChatGPT)';
                                        document.getElementById('api_key').placeholder = 'sk-...';
                                    } else {
                                        document.getElementById('api_key_label').textContent = 'Clé API Anthropic (Claude)';
                                        document.getElementById('api_key').placeholder = 'sk-ant-...';
                                    }
                                ">
                                    <option value="claude" <?php selected($settings['provider'] ?? 'claude', 'claude'); ?>>Anthropic Claude</option>
                                    <option value="gemini" <?php selected($settings['provider'] ?? 'claude', 'gemini'); ?>>Google Gemini</option>
                                    <option value="openai" <?php selected($settings['provider'] ?? 'claude', 'openai'); ?>>OpenAI ChatGPT</option>
                                </select>
                            </div>
                        </div>

                        <div class="amd-form-row">
                            <label for="model">Modèle IA</label>
                            <div class="amd-form-field" style="display: flex; gap: 8px; align-items: center;">
                                <select id="model" name="model" class="amd-input-text" style="max-width: 320px;">
                                    <option value="">Chargement des modèles...</option>
                                </select>
                                <button type="button" id="btn-fetch-models" class="amd-btn amd-btn-secondary" style="height: 38px; padding: 0 14px;">
                                    <span class="dashicons dashicons-update" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px; vertical-align: middle;"></span>
                                    <span>Actualiser</span>
                                </button>
                                <span id="fetch-models-spinner" style="display: none; color: #2271b1; font-size: 18px; width: 18px; height: 18px; line-height: 18px; margin-left: 4px;" class="dashicons dashicons-update amd-spin"></span>
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="temperature">Créativité (Température)</label>
                            <div class="amd-form-field">
                                <input type="number" id="temperature" name="temperature" class="amd-input-text" step="0.1" min="0" max="1" 
                                       value="<?php echo esc_attr($settings['temperature'] ?? 0.5); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="max_tokens">Tokens Maximum</label>
                            <div class="amd-form-field">
                                <input type="number" id="max_tokens" name="max_tokens" class="amd-input-text" min="1" max="8192" step="1"
                                       value="<?php echo esc_attr($settings['max_tokens'] ?? 1000); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="rate_limit">Limite de requêtes (par minute)</label>
                            <div class="amd-form-field">
                                <input type="number" id="rate_limit" name="rate_limit" class="amd-input-text" min="1" max="120" step="1"
                                       value="<?php echo esc_attr($settings['rate_limit'] ?? 20); ?>">
                                <p class="description">Protège votre budget API contre les abus. Au-delà de cette limite, le visiteur reçoit une erreur temporaire.</p>
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="system_prompt">Consigne Système (System Prompt)</label>
                            <div class="amd-form-field">
                                <textarea id="system_prompt" name="system_prompt" class="amd-input-text amd-textarea" style="height: 240px; max-width: 600px;"><?php echo esc_textarea($settings['system_prompt'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #f0f0f1;">
                            <button type="submit" class="amd-btn">
                                <span class="dashicons dashicons-saved" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px; vertical-align: middle;"></span>
                                <span>Enregistrer les Paramètres</span>
                            </button>
                        </div>
                    </div>

                    <!-- TAB 2: GESTION DES CLÉS API -->
                    <div id="tab-keys" class="amd-tab-content <?php echo $active_tab === 'tab-keys' ? 'active' : ''; ?>">
                        <p class="description" style="margin-bottom: 20px;">
                            Saisissez vos clés API pour les différents fournisseurs. Pour des raisons de sécurité, toutes les clés sont chiffrées en base de données à l'aide de l'algorithme AES-256-CBC avec une clé dérivée de vos configurations WordPress.
                        </p>
                        
                        <?php
                        $keys = get_option('amd_chatbot_keys', array());
                        $claude_raw = !empty($keys['claude']) ? amd_chatbot_decrypt_key($keys['claude']) : '';
                        $gemini_raw = !empty($keys['gemini']) ? amd_chatbot_decrypt_key($keys['gemini']) : '';
                        $openai_raw = !empty($keys['openai']) ? amd_chatbot_decrypt_key($keys['openai']) : '';

                        $claude_placeholder = !empty($claude_raw) ? esc_attr(substr($claude_raw, 0, 8)) . '•••••••• (Clé enregistrée)' : 'sk-ant-...';
                        $gemini_placeholder = !empty($gemini_raw) ? esc_attr(substr($gemini_raw, 0, 8)) . '•••••••• (Clé enregistrée)' : 'AIzaSy...';
                        $openai_placeholder = !empty($openai_raw) ? esc_attr(substr($openai_raw, 0, 8)) . '•••••••• (Clé enregistrée)' : 'sk-...';
                        ?>

                        <!-- Claude Key Field -->
                        <div class="amd-form-row">
                            <label for="key_claude">Clé API Anthropic (Claude)</label>
                            <div class="amd-form-field">
                                <input type="text" id="key_claude" name="key_claude" class="amd-input-text amd-input-masked" autocomplete="new-password"
                                       value=""
                                       placeholder="<?php echo $claude_placeholder; ?>">
                                <?php if (!empty($claude_raw)) : ?>
                                    <span class="amd-badge amd-badge-success" style="margin-top: 6px; display: inline-block;">Configurée</span>
                                    <p class="description" style="font-family: monospace; font-size: 11px; margin-top: 4px;">
                                        Empreinte SHA-256 : <?php echo esc_html(substr(hash('sha256', $claude_raw), 0, 16)); ?>...
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Gemini Key Field -->
                        <div class="amd-form-row">
                            <label for="key_gemini">Clé API Google (Gemini)</label>
                            <div class="amd-form-field">
                                <input type="text" id="key_gemini" name="key_gemini" class="amd-input-text amd-input-masked" autocomplete="new-password"
                                       value=""
                                       placeholder="<?php echo $gemini_placeholder; ?>">
                                <?php if (!empty($gemini_raw)) : ?>
                                    <span class="amd-badge amd-badge-success" style="margin-top: 6px; display: inline-block;">Configurée</span>
                                    <p class="description" style="font-family: monospace; font-size: 11px; margin-top: 4px;">
                                        Empreinte SHA-256 : <?php echo esc_html(substr(hash('sha256', $gemini_raw), 0, 16)); ?>...
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- OpenAI Key Field -->
                        <div class="amd-form-row">
                            <label for="key_openai">Clé API OpenAI (ChatGPT)</label>
                            <div class="amd-form-field">
                                <input type="text" id="key_openai" name="key_openai" class="amd-input-text amd-input-masked" autocomplete="new-password"
                                       value=""
                                       placeholder="<?php echo $openai_placeholder; ?>">
                                <?php if (!empty($openai_raw)) : ?>
                                    <span class="amd-badge amd-badge-success" style="margin-top: 6px; display: inline-block;">Configurée</span>
                                    <p class="description" style="font-family: monospace; font-size: 11px; margin-top: 4px;">
                                        Empreinte SHA-256 : <?php echo esc_html(substr(hash('sha256', $openai_raw), 0, 16)); ?>...
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #f0f0f1;">
                            <button type="submit" class="amd-btn">
                                <span class="dashicons dashicons-saved" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px; vertical-align: middle;"></span>
                                <span>Enregistrer les Clés API</span>
                            </button>
                        </div>
                    </div>

                    <!-- TAB 3: APPEARANCE -->
                    <div id="tab-appearance" class="amd-tab-content <?php echo $active_tab === 'tab-appearance' ? 'active' : ''; ?>">
                        <div class="amd-form-row">
                            <label for="title">Titre du Widget</label>
                            <div class="amd-form-field">
                                <input type="text" id="title" name="title" class="amd-input-text" 
                                       value="<?php echo esc_attr($appearance['title'] ?? 'Support AMD'); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="welcome_message">Message de Bienvenue</label>
                            <div class="amd-form-field">
                                <textarea id="welcome_message" name="welcome_message" class="amd-input-text amd-textarea" style="height: 100px; max-width: 600px;"><?php echo esc_textarea($appearance['welcome_message'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="placeholder">Texte de Saisie (Placeholder)</label>
                            <div class="amd-form-field">
                                <input type="text" id="placeholder" name="placeholder" class="amd-input-text" 
                                       value="<?php echo esc_attr($appearance['placeholder'] ?? 'Écrivez votre message...'); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="position">Position sur l'écran</label>
                            <div class="amd-form-field">
                                <select id="position" name="position" class="amd-input-text">
                                    <option value="bottom-right" <?php selected($appearance['position'] ?? '', 'bottom-right'); ?>>En bas à droite</option>
                                    <option value="bottom-left" <?php selected($appearance['position'] ?? '', 'bottom-left'); ?>>En bas à gauche</option>
                                    <option value="top-right" <?php selected($appearance['position'] ?? '', 'top-right'); ?>>En haut à droite</option>
                                    <option value="top-left" <?php selected($appearance['position'] ?? '', 'top-left'); ?>>En haut à gauche</option>
                                </select>
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="primary_color">Couleur Primaire (Widget & Lanceur)</label>
                            <div class="amd-form-field">
                                <input type="color" id="primary_color" name="primary_color" class="amd-input-text" style="height: 40px; width: 80px; padding: 2px;"
                                       value="<?php echo esc_attr($appearance['primary_color'] ?? '#2563eb'); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="user_bubble_color">Couleur Bulle Utilisateur</label>
                            <div class="amd-form-field">
                                <input type="color" id="user_bubble_color" name="user_bubble_color" class="amd-input-text" style="height: 40px; width: 80px; padding: 2px;"
                                       value="<?php echo esc_attr($appearance['user_bubble_color'] ?? '#eff6ff'); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="widget_bg">Couleur Fond du Widget</label>
                            <div class="amd-form-field">
                                <input type="color" id="widget_bg" name="widget_bg" class="amd-input-text" style="height: 40px; width: 80px; padding: 2px;"
                                       value="<?php echo esc_attr($appearance['widget_bg'] ?? '#ffffff'); ?>">
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label>Suggestions de messages</label>
                            <div class="amd-form-field">
                                <div id="suggestions-inputs-container">
                                    <?php
                                    $suggestions_raw = $appearance['suggestions'] ?? '';
                                    $suggestions = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $suggestions_raw))));
                                    if (empty($suggestions)) {
                                        $suggestions = array(''); // Ensure at least one empty row
                                    }
                                    foreach ($suggestions as $suggestion) :
                                        ?>
                                        <div class="suggestion-input-row" style="display: flex; gap: 8px; margin-bottom: 8px; align-items: center;">
                                            <input type="text" name="suggestions[]" value="<?php echo esc_attr($suggestion); ?>" class="amd-input-text" style="max-width: 480px;" placeholder="Ex: Quels sont vos tarifs ?">
                                            <button type="button" class="amd-btn amd-btn-secondary remove-suggestion-btn" style="padding: 0; color: #ef4444; border-color: #fecaca; display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; font-size: 20px; flex-shrink: 0;" title="Supprimer cette suggestion">&times;</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" id="add-suggestion-btn" class="amd-btn amd-btn-secondary" style="margin-top: 8px; display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; font-size: 13px;">
                                    <span class="dashicons dashicons-plus" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span> Ajouter une suggestion
                                </button>
                                <p class="description" style="margin-top: 10px;">Ajoutez ou supprimez des questions ou suggestions rapides de discussion. Elles apparaîtront sous forme de boutons cliquables au début de la conversation.</p>
                            </div>
                        </div>
                        <div class="amd-form-row">
                            <label for="visibility_type">Pages où afficher le widget</label>
                            <div class="amd-form-field">
                                <select id="visibility_type" name="visibility_type" class="amd-input-text" style="max-width: 420px; width: 100%;" onchange="
                                    if (this.value === 'all') {
                                        document.getElementById('visibility-pages-row').style.display = 'none';
                                    } else {
                                        document.getElementById('visibility-pages-row').style.display = 'flex';
                                    }
                                ">
                                    <option value="all" <?php selected($appearance['visibility_type'] ?? 'all', 'all'); ?>>Afficher sur toutes les pages</option>
                                    <option value="include" <?php selected($appearance['visibility_type'] ?? 'all', 'include'); ?>>Afficher uniquement sur les pages listées</option>
                                    <option value="exclude" <?php selected($appearance['visibility_type'] ?? 'all', 'exclude'); ?>>Afficher sur toutes les pages SAUF celles listées</option>
                                </select>
                            </div>
                        </div>
                        <div class="amd-form-row" id="visibility-pages-row" style="display: <?php echo (($appearance['visibility_type'] ?? 'all') === 'all') ? 'none' : 'flex'; ?>;">
                            <label for="visibility_pages">Liste des pages (Slugs, IDs ou Chemins)</label>
                            <div class="amd-form-field">
                                <textarea id="visibility_pages" name="visibility_pages" class="amd-input-text amd-textarea" style="height: 100px; max-width: 600px;" placeholder="Ex:&#10;contact&#10;/boutique/&#10;45"><?php echo esc_textarea($appearance['visibility_pages'] ?? ''); ?></textarea>
                                <p class="description">Entrez un identifiant de page (ex: 45), un slug (ex: contact), ou un chemin (ex: /categorie/produits/), un par ligne.</p>
                            </div>
                        </div>
                        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #f0f0f1;">
                            <button type="submit" class="amd-btn">
                                <span class="dashicons dashicons-saved" style="font-size: 16px; width: 16px; height: 16px; margin-right: 4px; vertical-align: middle;"></span>
                                <span>Enregistrer l'Apparence</span>
                            </button>
                        </div>
                    </div>
                </form>

                <!-- TAB 3: KNOWLEDGE BASE (NEEDS CRAWLER FORM) -->
                <div id="tab-knowledge" class="amd-tab-content <?php echo $active_tab === 'tab-knowledge' ? 'active' : ''; ?>">
                    <div class="amd-grid" style="margin-top: 20px;">
                        <div>
                            <!-- Subcard 1: Crawl URL -->
                            <div class="amd-subcard">
                                <h3 class="amd-subcard-title">
                                    <span class="dashicons dashicons-admin-site" style="font-size: 18px; width: 18px; height: 18px; color: #2271b1; vertical-align: middle; margin-right: 6px;"></span>
                                    <span>Indexer une URL (Crawler)</span>
                                </h3>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="amd_chatbot_crawl_url">
                                    <?php wp_nonce_field('amd_chatbot_crawl_action', 'amd_chatbot_crawl_nonce'); ?>
                                    
                                    <div class="amd-form-row">
                                        <label for="crawl_url">Entrer une URL à crawler (Interne ou Externe)</label>
                                        <div style="display: flex; gap: 8px;">
                                            <input type="url" id="crawl_url" name="crawl_url" class="amd-input-text" required placeholder="https://monsite.com/page-info">
                                            <button type="submit" class="amd-btn amd-btn-primary">Crawler</button>
                                        </div>
                                        <p class="description" style="margin-top: 6px;">Le crawler chargera la page, nettoiera le code HTML et l'ajoutera aux connaissances du chatbot.</p>
                                    </div>
                                </form>
                            </div>

                            <!-- Subcard 2: File Upload -->
                            <div class="amd-subcard">
                                <h3 class="amd-subcard-title">
                                    <span class="dashicons dashicons-media-document" style="font-size: 18px; width: 18px; height: 18px; color: #2271b1; vertical-align: middle; margin-right: 6px;"></span>
                                    <span>Importer un Fichier (.txt, .json)</span>
                                </h3>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="amd_chatbot_upload_file">
                                    <?php wp_nonce_field('amd_chatbot_upload_action', 'amd_chatbot_upload_nonce'); ?>
                                    
                                    <div class="amd-form-row">
                                        <label for="knowledge_file">Sélectionner un fichier (.txt ou .json)</label>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <input type="file" id="knowledge_file" name="knowledge_file" accept=".txt,.json" required style="font-size: 13px;">
                                            <button type="submit" class="amd-btn amd-btn-primary">Importer</button>
                                        </div>
                                        <p class="description" style="margin-top: 6px;">Le contenu textuel brut du fichier sera extrait et indexé.</p>
                                    </div>
                                </form>
                            </div>

                            <!-- Subcard 4: Manual Resource Entry -->
                            <div class="amd-subcard" style="margin-top: 20px;">
                                <h3 class="amd-subcard-title">
                                    <span class="dashicons dashicons-edit" style="font-size: 18px; width: 18px; height: 18px; color: #2271b1; vertical-align: middle; margin-right: 6px;"></span>
                                    <span>Ajouter une ressource manuellement</span>
                                </h3>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="amd_chatbot_add_manual_knowledge">
                                    <?php wp_nonce_field('amd_chatbot_manual_action', 'amd_chatbot_manual_nonce'); ?>
                                    
                                    <div class="amd-form-row">
                                        <label for="manual_title">Titre de la ressource</label>
                                        <input type="text" id="manual_title" name="manual_title" class="amd-input-text" required placeholder="Ex: Horaires de support, Tarifs...">
                                    </div>
                                    
                                    <div class="amd-form-row" style="margin-top: 10px;">
                                        <label for="manual_content">Contenu de la ressource</label>
                                        <textarea id="manual_content" name="manual_content" class="amd-input-text amd-textarea" style="height: 100px;" required placeholder="Entrez les informations importantes ici..."></textarea>
                                    </div>
                                    
                                    <button type="submit" class="amd-btn amd-btn-primary" style="margin-top: 12px; width: 100%;">Ajouter aux Connaissances</button>
                                </form>
                            </div>
                        </div>

                        <div>
                            <!-- Subcard 3: Exclusions -->
                            <div class="amd-subcard" style="height: calc(100% - 24px); box-sizing: border-box; display: flex; flex-direction: column;">
                                <h3 class="amd-subcard-title">
                                    <span class="dashicons dashicons-shield" style="font-size: 18px; width: 18px; height: 18px; color: #ef4444; vertical-align: middle; margin-right: 6px;"></span>
                                    <span>Blacklist de pages (Exclusions)</span>
                                </h3>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                                    <input type="hidden" name="action" value="amd_chatbot_save_exclusions">
                                    <?php wp_nonce_field('amd_chatbot_exclusions_action', 'amd_chatbot_exclusions_nonce'); ?>
                                    
                                    <div class="amd-form-row" style="flex: 1;">
                                        <label for="exclusions">URLs ou Chemins exclus (un par ligne)</label>
                                        <textarea id="exclusions" name="exclusions" class="amd-input-text amd-textarea" style="flex: 1; min-height: 200px; font-family: monospace; font-size: 13px;" placeholder="Exemples :&#10;/cgv&#10;/mon-compte&#10;https://monsite.com/contact"><?php 
                                            $exclusions = get_option('amd_chatbot_exclusions', '');
                                            echo esc_textarea($exclusions); 
                                        ?></textarea>
                                        <p class="description" style="margin-top: 6px;">Ces URLs ou chemins seront ignorés lors du crawl. L'agent refusera également d'y accéder.</p>
                                    </div>
                                    <button type="submit" class="amd-btn" style="width: 100%; margin-top: 12px;">Enregistrer la Blacklist</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 28px; margin-bottom: 12px;">
                        <h3 style="margin: 0;">Données Indexées (RAG local)</h3>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin: 0;" onsubmit="return confirm('Voulez-vous VRAIMENT supprimer toutes les ressources indexées ? Cette action est irréversible.');">
                            <input type="hidden" name="action" value="amd_chatbot_clear_all_knowledge">
                            <?php wp_nonce_field('amd_chatbot_clear_all_action', 'amd_chatbot_clear_all_nonce'); ?>
                            <button type="submit" class="amd-btn amd-btn-secondary" style="color: #ef4444; border-color: #fecaca; display: inline-flex; align-items: center; gap: 4px; padding: 6px 14px; font-size: 13px; height: 34px; box-sizing: border-box;">
                                <span class="dashicons dashicons-trash" style="font-size: 14px; width: 14px; height: 14px; color: #ef4444; vertical-align: middle;"></span> Tout Supprimer
                            </button>
                        </form>
                    </div>
                    <?php if (empty($knowledge_items)) : ?>
                        <p class="description">Aucune donnée indexée pour le moment.</p>
                    <?php else : ?>
                        <form id="knowledge-bulk-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="amd_chatbot_bulk_delete_knowledge">
                            <input type="hidden" name="single_knowledge_id" id="single-knowledge-id" value="">
                            <?php wp_nonce_field('amd_chatbot_bulk_knowledge_action', 'amd_chatbot_bulk_knowledge_nonce'); ?>

                            <div class="amd-toolbar" style="justify-content: flex-end;">
                                <div class="amd-toolbar__group">
                                    <select name="bulk_action" id="knowledge-bulk-action-selector" class="amd-control">
                                        <option value="-1">Actions groupées</option>
                                        <option value="delete">Supprimer définitivement</option>
                                    </select>
                                    <button type="button" id="do-knowledge-bulk-action" class="amd-btn amd-btn-secondary amd-btn-tool">Appliquer</button>
                                </div>
                            </div>

                            <table class="amd-table">
                                <thead>
                                    <tr>
                                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="cb-select-all-knowledge"></th>
                                        <th>ID</th>
                                        <th>Titre</th>
                                        <th>Source</th>
                                        <th>Contenu (Extrait)</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($knowledge_items as $item) : ?>
                                        <tr>
                                            <td style="text-align: center;"><input type="checkbox" name="knowledge_ids[]" value="<?php echo esc_attr($item->id); ?>" class="cb-select-knowledge"></td>
                                            <td><?php echo esc_html($item->id); ?></td>
                                            <td><strong><?php echo esc_html($item->title); ?></strong></td>
                                            <td><span class="amd-badge amd-badge-info"><?php echo esc_html($item->source_type); ?></span></td>
                                            <td><?php echo esc_html(wp_html_excerpt($item->content, 120, '...')); ?></td>
                                            <td>
                                                <button type="button" class="amd-btn amd-btn-secondary delete-single-knowledge-btn" data-id="<?php echo esc_attr($item->id); ?>" style="padding: 4px 10px; color: #ef4444; border-color: #fecaca; display: inline-flex; align-items: center; gap: 4px;">
                                                    <span class="dashicons dashicons-trash" style="font-size: 14px; width: 14px; height: 14px; color: #ef4444; vertical-align: middle;"></span> Supprimer
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- TAB 5: CONVERSATIONS LOG -->
                <div id="tab-conversations" class="amd-tab-content <?php echo $active_tab === 'tab-conversations' ? 'active' : ''; ?>">
                    <h3 style="margin: 0 0 4px;">Journal d'historique des discussions</h3>
                    <p class="description" style="margin: 0 0 22px;">Consultez, exportez ou supprimez les conversations enregistrées par le chatbot.</p>
                    <?php if (empty($sessions)) : ?>
                        <p class="description">Aucune conversation enregistrée pour le moment.</p>
                    <?php else : ?>
                        <form id="conversations-bulk-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="amd_chatbot_bulk_delete_sessions">
                            <input type="hidden" name="single_session_token" id="single-session-token" value="">
                            <?php wp_nonce_field('amd_chatbot_bulk_sessions_action', 'amd_chatbot_bulk_sessions_nonce'); ?>

                            <div class="amd-toolbar">
                                <div class="amd-toolbar__group">
                                    <div class="amd-field">
                                        <span class="dashicons dashicons-search"></span>
                                        <input type="text" id="conv-search" placeholder="Rechercher par token, IP..." class="amd-control amd-control--search">
                                    </div>
                                    <div class="amd-field">
                                        <span class="dashicons dashicons-filter"></span>
                                        <select id="conv-filter" class="amd-control">
                                            <option value="all">Tous les messages</option>
                                            <option value="has-msgs">Avec messages</option>
                                            <option value="no-msgs">Sans messages</option>
                                        </select>
                                    </div>
                                    <div class="amd-field">
                                        <span class="dashicons dashicons-calendar-alt"></span>
                                        <input type="date" id="conv-date" class="amd-control">
                                    </div>
                                    <button type="button" id="reset-filters-btn" class="amd-btn amd-btn-secondary amd-btn-tool">
                                        <span class="dashicons dashicons-image-rotate" style="font-size: 15px; width: 15px; height: 15px;"></span> Réinitialiser
                                    </button>
                                </div>

                                <div class="amd-toolbar__group">
                                    <select name="bulk_action" id="bulk-action-selector" class="amd-control">
                                        <option value="-1">Actions groupées</option>
                                        <option value="delete">Supprimer définitivement</option>
                                        <option value="download_txt">Télécharger en .TXT</option>
                                        <option value="download_json">Télécharger en .JSON</option>
                                    </select>
                                    <button type="button" id="do-bulk-action" class="amd-btn amd-btn-secondary amd-btn-tool">Appliquer</button>
                                </div>
                            </div>

                            <table class="amd-table">
                                <thead>
                                    <tr>
                                        <th style="width: 30px; text-align: center; padding: 12px 6px;"><input type="checkbox" id="select-all-sessions"></th>
                                        <th>Date</th>
                                        <th>Token</th>
                                        <th>Visiteur</th>
                                        <th>Appareil</th>
                                        <th>Page</th>
                                        <th>Msgs</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sessions as $session) : ?>
                                        <?php
                                        $session_date = substr((string)$session->updated_at, 0, 10);
                                        $ua_info = $this->parse_user_agent($session->user_agent ?? '');
                                        $region = ($session->region ?? '') !== '' ? $session->region : '—';
                                        $source_url = $session->source_url ?? '';
                                        ?>
                                        <tr class="amd-session-row"
                                            data-token="<?php echo esc_attr($session->session_token); ?>"
                                            data-ip="<?php echo esc_attr($session->ip_address); ?>"
                                            data-region="<?php echo esc_attr($region); ?>"
                                            data-device="<?php echo esc_attr($ua_info['device']); ?>"
                                            data-os="<?php echo esc_attr($ua_info['os']); ?>"
                                            data-page="<?php echo esc_attr($source_url); ?>"
                                            data-created="<?php echo esc_attr($session->created_at); ?>"
                                            data-updated="<?php echo esc_attr($session->updated_at); ?>"
                                            data-count="<?php echo esc_attr($session->msg_count); ?>"
                                            data-date="<?php echo esc_attr($session_date); ?>">
                                            <td style="text-align: center; padding: 12px 6px;"><input type="checkbox" class="session-select-checkbox" name="session_tokens[]" value="<?php echo esc_attr($session->session_token); ?>"></td>
                                            <td style="white-space: nowrap;">
                                                <span><?php echo esc_html($session->updated_at); ?></span>
                                                <span class="description" style="display: block; font-size: 11px; color: #646970;">Créé : <?php echo esc_html($session->created_at); ?></span>
                                            </td>
                                            <td><code style="font-size: 11px; cursor: help;" title="<?php echo esc_attr($session->session_token); ?>"><?php echo esc_html(substr((string)$session->session_token, 0, 12)); ?>…</code></td>
                                            <td style="white-space: nowrap;">
                                                <span><?php echo esc_html($session->ip_address); ?></span>
                                                <span class="description" style="display: block; font-size: 11px; color: #646970;"><?php echo esc_html($region); ?></span>
                                            </td>
                                            <td style="white-space: nowrap;">
                                                <span><?php echo esc_html($ua_info['device']); ?></span>
                                                <span class="description" style="display: block; font-size: 11px; color: #646970;"><?php echo esc_html($ua_info['os']); ?></span>
                                            </td>
                                            <td style="max-width: 180px;">
                                                <?php if ($source_url !== '') : ?>
                                                    <a href="<?php echo esc_url($source_url); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr($source_url); ?>" style="display: inline-block; max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom;"><?php echo esc_html($this->short_url($source_url)); ?></a>
                                                <?php else : ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="amd-badge amd-badge-success"><?php echo esc_html($session->msg_count); ?></span></td>
                                            <td>
                                                <div style="display: flex; gap: 6px; align-items: center;">
                                                    <button type="button" class="amd-btn amd-btn-secondary view-chat-btn" style="padding: 4px 10px; display: inline-flex; align-items: center; gap: 4px;" data-token="<?php echo esc_attr($session->session_token); ?>">
                                                        <span class="dashicons dashicons-visibility" style="font-size: 14px; width: 14px; height: 14px; margin-right: 4px; vertical-align: middle;"></span> Voir
                                                    </button>
                                                    <button type="button" class="amd-btn amd-btn-secondary download-chat-btn" style="padding: 4px 8px; display: inline-flex; align-items: center; gap: 2px;" data-token="<?php echo esc_attr($session->session_token); ?>" data-format="txt" title="Télécharger en .TXT">
                                                        <span class="dashicons dashicons-download" style="font-size: 13px; width: 13px; height: 13px; vertical-align: middle;"></span> TXT
                                                    </button>
                                                    <button type="button" class="amd-btn amd-btn-secondary download-chat-btn" style="padding: 4px 8px; display: inline-flex; align-items: center; gap: 2px;" data-token="<?php echo esc_attr($session->session_token); ?>" data-format="json" title="Télécharger en .JSON">
                                                        <span class="dashicons dashicons-download" style="font-size: 13px; width: 13px; height: 13px; vertical-align: middle;"></span> JSON
                                                    </button>
                                                    <button type="button" class="amd-btn amd-btn-secondary delete-single-session-btn" style="padding: 4px 10px; color: #ef4444; border-color: #fecaca; display: inline-flex; align-items: center; gap: 4px;" data-token="<?php echo esc_attr($session->session_token); ?>">
                                                        <span class="dashicons dashicons-trash" style="font-size: 14px; width: 14px; height: 14px; color: #ef4444; vertical-align: middle;"></span> Supprimer
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </form>
                    <?php endif; ?>
                </div>

            </div>

            <!-- Chat Transcript Modal -->
            <div id="amd-chat-modal" class="amd-modal">
                <div class="amd-modal-content">
                    <div class="amd-modal-header">
                        <h3 class="amd-modal-title">
                            <span class="dashicons dashicons-message" style="font-size: 18px; width: 18px; height: 18px; margin-right: 6px; vertical-align: middle;"></span>
                            <span>Visualiseur de Discussion</span>
                        </h3>
                        <button id="amd-modal-close" class="amd-modal-close" aria-label="Fermer">&times;</button>
                    </div>
                    <div id="amd-modal-messages" class="amd-modal-messages"></div>
                </div>
            </div>

            <!-- JavaScript Logic -->
            <script>
            (function() {
                function initAMDDashboard() {
                    const tabs = document.querySelectorAll('.amd-tab-link');
                    const contents = document.querySelectorAll('.amd-tab-content');
                    
                    tabs.forEach(tab => {
                        tab.addEventListener('click', function(e) {
                            e.preventDefault();
                            const target = this.getAttribute('data-target');
                            
                            tabs.forEach(t => t.classList.remove('active'));
                            contents.forEach(c => c.classList.remove('active'));
                            
                            this.classList.add('active');
                            const targetEl = document.getElementById(target);
                            if (targetEl) {
                                targetEl.classList.add('active');
                            }
                            // Persist the active tab in the ?tab= query param (PHP reads it on
                            // reload, so there's no flash of the General tab). Avoid a hash.
                            if (window.history && window.history.replaceState) {
                                const url = new URL(window.location.href);
                                url.searchParams.set('tab', target.replace(/^tab-/, ''));
                                url.hash = '';
                                window.history.replaceState(null, '', url.pathname + url.search);
                            }

                            const activeTabInput = document.getElementById('active-tab-input');
                            if (activeTabInput) {
                                activeTabInput.value = target;
                            }
                        });
                    });

                    // Restore tab state from Hash or Query Parameter on page load
                    let activeTabId = '';
                    const hash = window.location.hash;
                    if (hash && hash.startsWith('#tab-')) {
                        activeTabId = hash.substring(1);
                    } else {
                        const params = new URLSearchParams(window.location.search);
                        const queryTab = params.get('tab');
                        if (queryTab) {
                            activeTabId = 'tab-' + queryTab;
                        }
                    }

                    if (activeTabId) {
                        const tabBtn = document.querySelector('.amd-tab-link[data-target="' + activeTabId + '"]');
                        if (tabBtn) {
                            tabs.forEach(t => t.classList.remove('active'));
                            contents.forEach(c => c.classList.remove('active'));
                            tabBtn.classList.add('active');
                            const targetEl = document.getElementById(activeTabId);
                            if (targetEl) {
                                targetEl.classList.add('active');
                            }
                            
                            const activeTabInput = document.getElementById('active-tab-input');
                            if (activeTabInput) {
                                activeTabInput.value = activeTabId;
                            }
                        }
                    }
                    // Notice banner: manual close + auto-dismiss.
                    document.querySelectorAll('.amd-notice').forEach(notice => {
                        const dismiss = () => {
                            if (notice.classList.contains('amd-notice--hiding')) return;
                            notice.classList.add('amd-notice--hiding');
                            setTimeout(() => notice.remove(), 450);
                        };
                        const closeBtn = notice.querySelector('.amd-notice__close');
                        if (closeBtn) closeBtn.addEventListener('click', dismiss);
                        // Success messages auto-dismiss; errors stay until closed.
                        if (notice.classList.contains('amd-notice--success')) {
                            setTimeout(dismiss, 4500);
                        }
                    });

                    // Dynamic message suggestions add/remove fields
                    const suggContainer = document.getElementById('suggestions-inputs-container');
                    const addSuggBtn = document.getElementById('add-suggestion-btn');
                    if (suggContainer && addSuggBtn) {
                        addSuggBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            const row = document.createElement('div');
                            row.className = 'suggestion-input-row';
                            row.style.display = 'flex';
                            row.style.gap = '8px';
                            row.style.marginBottom = '8px';
                            row.style.alignItems = 'center';
                            
                            row.innerHTML = `
                                <input type="text" name="suggestions[]" value="" class="amd-input-text" style="max-width: 480px;" placeholder="Ex: Quels sont vos tarifs ?">
                                <button type="button" class="amd-btn amd-btn-secondary remove-suggestion-btn" style="padding: 0; color: #ef4444; border-color: #fecaca; display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; font-size: 20px; flex-shrink: 0;" title="Supprimer cette suggestion">&times;</button>
                            `;
                            suggContainer.appendChild(row);
                            row.querySelector('input').focus();
                        });

                        suggContainer.addEventListener('click', function(e) {
                            if (e.target.classList.contains('remove-suggestion-btn')) {
                                e.preventDefault();
                                const row = e.target.closest('.suggestion-input-row');
                                if (row) {
                                    row.remove();
                                }
                            }
                        });
                    }

                    // Modal Viewer Logic
                    const modal = document.getElementById('amd-chat-modal');
                    const modalMsgBox = document.getElementById('amd-modal-messages');
                    const modalClose = document.getElementById('amd-modal-close');
                    if (modal) {
                        document.querySelectorAll('.view-chat-btn').forEach(btn => {
                            btn.addEventListener('click', function(e) {
                                e.preventDefault();
                                const token = this.getAttribute('data-token');
                                modalMsgBox.innerHTML = '<div style="text-align:center; padding:20px; color:#64748b;">Chargement de la discussion...</div>';
                                modal.style.display = 'flex';

                                fetch('<?php echo esc_url_raw(rest_url('amd-chatbot/v1/')); ?>chat/history?session=' + encodeURIComponent(token), {
                                    headers: { 'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>' }
                                })
                                .then(r => r.ok ? r.json() : [])
                                .then(history => {
                                    modalMsgBox.innerHTML = '';
                                    if (history && history.length > 0) {
                                        history.forEach(m => {
                                            const div = document.createElement('div');
                                            div.className = 'amd-modal-msg amd-modal-msg-' + (m.role === 'user' ? 'user' : 'bot');
                                            
                                            let text = m.content;
                                            if (m.role === 'bot') {
                                                text = text.replace(/<xml_artifact\b[^>]*>([\s\S]*?)<\/xml_artifact>/gi, '[Artefact]');
                                            }
                                            div.textContent = text;
                                            modalMsgBox.appendChild(div);
                                        });
                                        modalMsgBox.scrollTop = modalMsgBox.scrollHeight;
                                    } else {
                                        modalMsgBox.innerHTML = '<div style="text-align:center; padding:20px; color:#64748b;">Aucun message dans cette session.</div>';
                                    }
                                })
                                .catch(() => {
                                    modalMsgBox.innerHTML = '<div style="text-align:center; padding:20px; color:#ef4444;">Erreur de chargement.</div>';
                                });
                            });
                        });

                        modalClose.addEventListener('click', function() { modal.style.display = 'none'; });
                        window.addEventListener('click', function(e) {
                            if (e.target === modal) modal.style.display = 'none';
                        });
                    }

                    // Client-side search and filtering for sessions list
                    const searchInput = document.getElementById('conv-search');
                    const filterSelect = document.getElementById('conv-filter');
                    const dateInput = document.getElementById('conv-date');
                    const rows = document.querySelectorAll('.amd-session-row');
                    const selectAllCheckbox = document.getElementById('select-all-sessions');

                    // Read the per-session metadata carried on each row's data-* attributes,
                    // so exports can include IP / region / device / page without extra requests.
                    function getSessionMeta(token) {
                        const row = document.querySelector('.amd-session-row[data-token="' + (window.CSS && CSS.escape ? CSS.escape(token) : token) + '"]');
                        if (!row) return {};
                        return {
                            ip: row.getAttribute('data-ip') || '',
                            region: row.getAttribute('data-region') || '',
                            device: row.getAttribute('data-device') || '',
                            os: row.getAttribute('data-os') || '',
                            page: row.getAttribute('data-page') || '',
                            created_at: row.getAttribute('data-created') || '',
                            updated_at: row.getAttribute('data-updated') || ''
                        };
                    }

                    // Plain-text header block describing a session, used by TXT exports.
                    function sessionMetaTextBlock(token) {
                        const m = getSessionMeta(token);
                        let b = 'Session      : ' + token + '\n';
                        if (m.ip)         b += 'Adresse IP   : ' + m.ip + '\n';
                        if (m.region)     b += 'Région       : ' + m.region + '\n';
                        if (m.device || m.os) b += 'Appareil     : ' + [m.device, m.os].filter(Boolean).join(' · ') + '\n';
                        if (m.page)       b += 'Page         : ' + m.page + '\n';
                        if (m.created_at) b += 'Créé le      : ' + m.created_at + '\n';
                        if (m.updated_at) b += 'Dernière act.: ' + m.updated_at + '\n';
                        return b;
                    }
                    
                    function filterSessions() {
                        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
                        const filter = filterSelect ? filterSelect.value : 'all';
                        const selectedDate = dateInput ? dateInput.value : '';
                        
                        rows.forEach(row => {
                            const token = row.getAttribute('data-token').toLowerCase();
                            const ip = row.getAttribute('data-ip').toLowerCase();
                            const count = parseInt(row.getAttribute('data-count'), 10);
                            const rowDate = row.getAttribute('data-date');
                            
                            let matchesQuery = token.includes(query) || ip.includes(query);
                            let matchesFilter = true;
                            if (filter === 'has-msgs') {
                                matchesFilter = count > 0;
                            } else if (filter === 'no-msgs') {
                                matchesFilter = count === 0;
                            }
                            
                            let matchesDate = true;
                            if (selectedDate) {
                                matchesDate = rowDate === selectedDate;
                            }
                            
                            if (matchesQuery && matchesFilter && matchesDate) {
                                row.style.display = '';
                            } else {
                                row.style.display = 'none';
                                // Uncheck hidden checkboxes
                                const cb = row.querySelector('.session-select-checkbox');
                                if (cb) {
                                    cb.checked = false;
                                }
                            }
                        });
                    }
                    
                    if (searchInput && filterSelect) {
                        searchInput.addEventListener('input', filterSessions);
                        filterSelect.addEventListener('change', filterSessions);
                    }
                    if (dateInput) {
                        dateInput.addEventListener('change', filterSessions);
                    }

                    // Reset Filters Handler
                    const resetBtn = document.getElementById('reset-filters-btn');
                    if (resetBtn) {
                        resetBtn.addEventListener('click', function() {
                            if (searchInput) searchInput.value = '';
                            if (filterSelect) filterSelect.value = 'all';
                            if (dateInput) dateInput.value = '';
                            if (selectAllCheckbox) selectAllCheckbox.checked = false;
                            
                            document.querySelectorAll('.session-select-checkbox').forEach(cb => {
                                cb.checked = false;
                            });
                            
                            filterSessions();
                        });
                    }

                    // Checkbox select all visible rows
                    if (selectAllCheckbox) {
                        selectAllCheckbox.addEventListener('change', function() {
                            document.querySelectorAll('.session-select-checkbox').forEach(cb => {
                                const row = cb.closest('tr');
                                if (row && row.style.display !== 'none') {
                                    cb.checked = selectAllCheckbox.checked;
                                }
                            });
                        });
                    }

                    // Single deletion click handler
                    document.querySelectorAll('.delete-single-session-btn').forEach(btn => {
                        btn.addEventListener('click', function(e) {
                            e.preventDefault();
                            if (confirm('Voulez-vous vraiment supprimer cette conversation ?')) {
                                const token = this.getAttribute('data-token');
                                const singleInput = document.getElementById('single-session-token');
                                const bulkForm = document.getElementById('conversations-bulk-form');
                                if (singleInput && bulkForm) {
                                    singleInput.value = token;
                                    bulkForm.submit();
                                }
                            }
                        });
                    });

                    // Bulk deletion / download click handler
                    const doBulkBtn = document.getElementById('do-bulk-action');
                    if (doBulkBtn) {
                        doBulkBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            const bulkAction = document.getElementById('bulk-action-selector').value;
                            if (bulkAction === '-1') {
                                alert('Veuillez sélectionner une action groupée valide.');
                                return;
                            }

                            const checkedCbs = document.querySelectorAll('.session-select-checkbox:checked');
                            const checkedCount = checkedCbs.length;
                            if (checkedCount === 0) {
                                alert('Veuillez sélectionner au moins une conversation.');
                                return;
                            }

                            if (bulkAction === 'delete') {
                                if (confirm('Voulez-vous vraiment supprimer définitivement les ' + checkedCount + ' conversations sélectionnées ?')) {
                                    const singleInput = document.getElementById('single-session-token');
                                    const bulkForm = document.getElementById('conversations-bulk-form');
                                    if (singleInput && bulkForm) {
                                        singleInput.value = ''; // Ensure we delete from checkboxes array
                                        bulkForm.submit();
                                    }
                                }
                            } else if (bulkAction === 'download_txt' || bulkAction === 'download_json') {
                                doBulkBtn.disabled = true;
                                const originalText = doBulkBtn.textContent;
                                doBulkBtn.textContent = 'Téléchargement...';

                                const tokens = Array.from(checkedCbs).map(cb => cb.value);
                                const promises = tokens.map(token => {
                                    return fetch('<?php echo esc_url_raw(rest_url('amd-chatbot/v1/')); ?>chat/history?session=' + encodeURIComponent(token), {
                                        headers: { 'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>' }
                                    })
                                    .then(r => r.ok ? r.json() : [])
                                    .then(history => ({ token, history }));
                                });

                                Promise.all(promises)
                                    .then(results => {
                                        doBulkBtn.disabled = false;
                                        doBulkBtn.textContent = originalText;

                                        if (bulkAction === 'download_txt') {
                                            let finalTxt = 'EXPORT DE MULTIPLES DISCUSSIONS AMD CHATBOT\n';
                                            finalTxt += '===============================================\n\n';
                                            results.forEach(res => {
                                                finalTxt += '=== DISCUSSION ===\n';
                                                finalTxt += sessionMetaTextBlock(res.token) + '\n';
                                                if (res.history && res.history.length > 0) {
                                                    res.history.forEach(m => {
                                                        const roleName = m.role === 'user' ? 'Visiteur' : 'Assistant';
                                                        let text = m.content.replace(/<xml_artifact\b[^>]*>([\s\S]*?)<\/xml_artifact>/gi, '[Artefact]');
                                                        finalTxt += '[' + roleName + '] : ' + text + '\n\n';
                                                    });
                                                } else {
                                                    finalTxt += '(Aucun message dans cette session)\n\n';
                                                }
                                                finalTxt += '-----------------------------------------------\n\n';
                                            });

                                            const blob = new Blob([finalTxt], { type: 'text/plain;charset=utf-8' });
                                            const url = URL.createObjectURL(blob);
                                            const a = document.createElement('a');
                                            a.href = url;
                                            a.download = 'export-discussions-' + Date.now() + '.txt';
                                            a.click();
                                            URL.revokeObjectURL(url);
                                        } else {
                                            // JSON export
                                            const exportData = results.map(res => ({
                                                session_token: res.token,
                                                metadata: getSessionMeta(res.token),
                                                messages: res.history.map(m => ({
                                                    role: m.role,
                                                    content: m.content
                                                }))
                                            }));

                                            const blob = new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json;charset=utf-8' });
                                            const url = URL.createObjectURL(blob);
                                            const a = document.createElement('a');
                                            a.href = url;
                                            a.download = 'export-discussions-' + Date.now() + '.json';
                                            a.click();
                                            URL.revokeObjectURL(url);
                                        }
                                    })
                                    .catch(err => {
                                        doBulkBtn.disabled = false;
                                        doBulkBtn.textContent = originalText;
                                        alert('Erreur lors de l\'exportation des discussions.');
                                    });
                            }
                        });
                    }

                    // Download conversation history handler
                    document.querySelectorAll('.download-chat-btn').forEach(btn => {
                        btn.addEventListener('click', function(e) {
                            e.preventDefault();
                            const token = this.getAttribute('data-token');
                            const format = this.getAttribute('data-format') || 'txt';
                            
                            this.disabled = true;
                            
                            fetch('<?php echo esc_url_raw(rest_url('amd-chatbot/v1/')); ?>chat/history?session=' + encodeURIComponent(token), {
                                headers: { 'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>' }
                            })
                            .then(r => r.ok ? r.json() : [])
                            .then(history => {
                                this.disabled = false;
                                if (history && history.length > 0) {
                                    if (format === 'json') {
                                        const exportData = {
                                            session_token: token,
                                            metadata: getSessionMeta(token),
                                            messages: history.map(m => ({
                                                role: m.role,
                                                content: m.content
                                            }))
                                        };
                                        const blob = new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json;charset=utf-8' });
                                        const url = URL.createObjectURL(blob);
                                        const a = document.createElement('a');
                                        a.href = url;
                                        a.download = 'discussion-' + token.slice(0, 8) + '.json';
                                        a.click();
                                        URL.revokeObjectURL(url);
                                    } else {
                                        let transcript = 'Historique Discussion - AMD Chatbot\n';
                                        transcript += '==================================================\n';
                                        transcript += sessionMetaTextBlock(token) + '\n';
                                        history.forEach(m => {
                                            const roleName = m.role === 'user' ? 'Visiteur' : 'Assistant';
                                            let text = m.content;
                                            text = text.replace(/<xml_artifact\b[^>]*>([\s\S]*?)<\/xml_artifact>/gi, '[Artefact]');
                                            transcript += roleName + ' : ' + text + '\n\n';
                                        });
                                        
                                        const blob = new Blob([transcript], { type: 'text/plain;charset=utf-8' });
                                        const url = URL.createObjectURL(blob);
                                        const a = document.createElement('a');
                                        a.href = url;
                                        a.download = 'discussion-' + token.slice(0, 8) + '.txt';
                                        a.click();
                                        URL.revokeObjectURL(url);
                                    }
                                } else {
                                    alert('Aucun message dans cette session.');
                                }
                            })
                            .catch(() => {
                                this.disabled = false;
                                alert('Erreur lors du téléchargement de l\'historique.');
                            });
                        });
                    });
                    // Checkbox select all for knowledge
                    const selectAllKbCb = document.getElementById('cb-select-all-knowledge');
                    if (selectAllKbCb) {
                        selectAllKbCb.addEventListener('change', function() {
                            document.querySelectorAll('.cb-select-knowledge').forEach(cb => {
                                cb.checked = selectAllKbCb.checked;
                            });
                        });
                    }

                    // Single deletion click handler for knowledge
                    document.querySelectorAll('.delete-single-knowledge-btn').forEach(btn => {
                        btn.addEventListener('click', function(e) {
                            e.preventDefault();
                            if (confirm('Voulez-vous vraiment supprimer cette ressource ?')) {
                                const id = this.getAttribute('data-id');
                                const singleInput = document.getElementById('single-knowledge-id');
                                const bulkForm = document.getElementById('knowledge-bulk-form');
                                const actionSelector = document.getElementById('knowledge-bulk-action-selector');
                                if (singleInput && bulkForm && actionSelector) {
                                    singleInput.value = id;
                                    actionSelector.value = 'delete';
                                    bulkForm.submit();
                                }
                            }
                        });
                    });

                    // Bulk deletion click handler for knowledge
                    const doKbBulkBtn = document.getElementById('do-knowledge-bulk-action');
                    if (doKbBulkBtn) {
                        doKbBulkBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            const bulkAction = document.getElementById('knowledge-bulk-action-selector').value;
                            if (bulkAction !== 'delete') {
                                alert('Veuillez sélectionner une action groupée valide.');
                                return;
                            }
                            
                            const checkedCount = document.querySelectorAll('.cb-select-knowledge:checked').length;
                            if (checkedCount === 0) {
                                alert('Veuillez sélectionner au moins une ressource à supprimer.');
                                return;
                            }

                            if (confirm('Voulez-vous vraiment supprimer définitivement les ' + checkedCount + ' ressources sélectionnées ?')) {
                                const singleInput = document.getElementById('single-knowledge-id');
                                const bulkForm = document.getElementById('knowledge-bulk-form');
                                if (singleInput && bulkForm) {
                                    singleInput.value = ''; // Ensure we delete from checkboxes array
                                    bulkForm.submit();
                                }
                            }
                        });
                    }

                    // Dynamic Model Loading Controller
                    const modelSelect = document.getElementById('model');
                    const providerSelect = document.getElementById('provider');
                    const fetchBtn = document.getElementById('btn-fetch-models');
                    const spinner = document.getElementById('fetch-models-spinner');

                    function updateModelDropdown(models, selectedVal) {
                        modelSelect.innerHTML = '';
                        if (!models || models.length === 0) {
                            const opt = document.createElement('option');
                            opt.value = '';
                            opt.textContent = "Aucun modèle disponible.";
                            modelSelect.appendChild(opt);
                            return;
                        }
                        models.forEach(m => {
                            const opt = document.createElement('option');
                            opt.value = m.id;
                            opt.textContent = m.name;
                            if (m.id === selectedVal) {
                                opt.selected = true;
                            }
                            modelSelect.appendChild(opt);
                        });
                    }

                    function showModelSelectMessage(message) {
                        modelSelect.innerHTML = '';
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = message;
                        modelSelect.appendChild(opt);
                    }

                    function fetchAvailableModels() {
                        const provider = providerSelect.value;
                        const keyField = document.getElementById('key_' + provider);
                        const apiKey = keyField ? keyField.value.trim() : '';

                        const hasSavedKey = amdChatbotAdmin.hasKeys[provider];

                        // No key entered and no saved key is present -> clear dropdown
                        if (!apiKey && !hasSavedKey) {
                            showModelSelectMessage("Veuillez saisir votre clé API pour charger les modèles.");
                            modelSelect.disabled = true;
                            return;
                        }

                        modelSelect.disabled = false;
                        showModelSelectMessage("Chargement des modèles...");
                        if (spinner) spinner.style.display = 'inline-block';
                        if (fetchBtn) fetchBtn.disabled = true;

                        const formData = new FormData();
                        formData.append('action', 'amd_chatbot_fetch_models');
                        formData.append('security', amdChatbotAdmin.security);
                        formData.append('provider', provider);
                        formData.append('api_key', apiKey);

                        fetch(amdChatbotAdmin.ajaxurl, {
                            method: 'POST',
                            body: formData
                        })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success && res.data && res.data.models) {
                                updateModelDropdown(res.data.models, amdChatbotAdmin.savedModel);
                            } else {
                                const errorMsg = (res.data && typeof res.data === 'string') ? res.data : "Erreur de chargement.";
                                showModelSelectMessage("Erreur: " + errorMsg);
                            }
                        })
                        .catch(() => {
                            showModelSelectMessage("Erreur de connexion.");
                        })
                        .finally(() => {
                            if (spinner) spinner.style.display = 'none';
                            if (fetchBtn) fetchBtn.disabled = false;
                        });
                    }

                    if (providerSelect && modelSelect) {
                        providerSelect.addEventListener('change', fetchAvailableModels);
                        
                        // Attach listeners to all API key fields
                        ['claude', 'gemini', 'openai'].forEach(p => {
                            const input = document.getElementById('key_' + p);
                            if (input) {
                                input.addEventListener('change', fetchAvailableModels);
                            }
                        });

                        if (fetchBtn) {
                            fetchBtn.addEventListener('click', function(e) {
                                e.preventDefault();
                                fetchAvailableModels();
                            });
                        }
                        // Run on load to fetch saved models if API key exists
                        fetchAvailableModels();
                    }
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', initAMDDashboard);
                } else {
                    initAMDDashboard();
                }
            })();
            </script>
        </div>
        <?php
    }

    /**
     * Form Handler: Save plugin settings
     */
    public function save_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_nonce'], 'amd_chatbot_save_action')) {
            wp_die(__('Security token validation failed.'));
        }

        // Load existing settings so we can preserve fields the form doesn't resend (e.g. the API key).
        $existing = get_option('amd_chatbot_settings', array());

        $provider = sanitize_text_field($_POST['provider'] ?? 'claude');
        if (!in_array($provider, array('claude', 'gemini', 'openai'), true)) {
            $provider = 'claude';
        }
        $model = sanitize_text_field($_POST['model'] ?? '');

        // Keep the legacy key just for backwards compatibility
        $api_key = $existing['api_key'] ?? '';

        // Clamp numeric inputs to sane bounds.
        $temperature = floatval($_POST['temperature'] ?? 0.5);
        $temperature = max(0, min(1, $temperature));
        $max_tokens = intval($_POST['max_tokens'] ?? 1000);
        $max_tokens = max(1, min(8192, $max_tokens));
        $rate_limit = intval($_POST['rate_limit'] ?? 20);
        $rate_limit = max(1, min(120, $rate_limit));

        $system_prompt = sanitize_textarea_field(wp_unslash($_POST['system_prompt'] ?? ''));

        $settings = array(
            'provider'         => $provider,
            'api_key'          => $api_key,
            'model'            => $model,
            'system_prompt'    => $system_prompt,
            'temperature'      => $temperature,
            'max_tokens'       => $max_tokens,
            'rate_limit'       => $rate_limit,
            'enable_artifacts' => isset($_POST['enable_artifacts']) ? 1 : 0,
        );
        update_option('amd_chatbot_settings', $settings);

        // Save encrypted API keys
        $keys = get_option('amd_chatbot_keys', array());
        
        $post_claude = isset($_POST['key_claude']) ? trim((string) $_POST['key_claude']) : '';
        $post_gemini = isset($_POST['key_gemini']) ? trim((string) $_POST['key_gemini']) : '';
        $post_openai = isset($_POST['key_openai']) ? trim((string) $_POST['key_openai']) : '';

        if ($post_claude !== '') {
            $keys['claude'] = amd_chatbot_encrypt_key($post_claude);
        }
        if ($post_gemini !== '') {
            $keys['gemini'] = amd_chatbot_encrypt_key($post_gemini);
        }
        if ($post_openai !== '') {
            $keys['openai'] = amd_chatbot_encrypt_key($post_openai);
        }
        update_option('amd_chatbot_keys', $keys);

        // Save Appearance
        $posted_suggestions = $_POST['suggestions'] ?? '';
        if (is_array($posted_suggestions)) {
            $suggestions_str = implode("\n", array_filter(array_map('trim', wp_unslash($posted_suggestions))));
        } else {
            $suggestions_str = sanitize_textarea_field(wp_unslash($posted_suggestions));
        }

        $appearance = array(
            'position' => sanitize_text_field(wp_unslash($_POST['position'] ?? 'bottom-right')),
            'primary_color' => sanitize_text_field(wp_unslash($_POST['primary_color'] ?? '#2563eb')),
            'user_bubble_color' => sanitize_text_field(wp_unslash($_POST['user_bubble_color'] ?? '#eff6ff')),
            'widget_bg' => sanitize_text_field(wp_unslash($_POST['widget_bg'] ?? '#ffffff')),
            'title' => $this->clean_quote_slashes(sanitize_text_field(wp_unslash($_POST['title'] ?? 'Support AMD'))),
            'welcome_message' => $this->clean_quote_slashes(sanitize_textarea_field(wp_unslash($_POST['welcome_message'] ?? ''))),
            'placeholder' => $this->clean_quote_slashes(sanitize_text_field(wp_unslash($_POST['placeholder'] ?? ''))),
            'suggestions' => $suggestions_str,
            'visibility_type' => sanitize_text_field(wp_unslash($_POST['visibility_type'] ?? 'all')),
            'visibility_pages' => sanitize_textarea_field(wp_unslash($_POST['visibility_pages'] ?? '')),
            'launcher_icon' => 'message-square' // Default for now
        );
        update_option('amd_chatbot_appearance', $appearance);

        // Preserve the tab the user was on, as a query param the renderer can read
        // (a URL hash would not survive the server round-trip and causes a tab flash).
        $active_tab = isset($_POST['active_tab']) ? sanitize_key($_POST['active_tab']) : 'tab-general';
        $tab_slug = preg_replace('/^tab-/', '', $active_tab);
        $allowed = array('general', 'keys', 'appearance', 'knowledge', 'conversations');
        if (!in_array($tab_slug, $allowed, true)) {
            $tab_slug = 'general';
        }
        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=' . $tab_slug . '&settings-saved=1'));
        exit;
    }

    /**
     * Action Handler: Crawl and index HTML content from a URL
     */
    public function crawl_url() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_crawl_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_crawl_nonce'], 'amd_chatbot_crawl_action')) {
            wp_die(__('Security token validation failed.'));
        }

        $url = esc_url_raw(wp_unslash($_POST['crawl_url'] ?? ''));
        if (empty($url)) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&error=empty-url'));
            exit;
        }

        // Only ever fetch http(s) URLs — blocks file://, ftp://, gopher://, etc.,
        // which could otherwise be used to reach the local filesystem or services.
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, array('http', 'https'), true)) {
            wp_die(esc_html__('Seules les URLs http(s) peuvent être indexées.', 'amd-chatbot'));
        }

        // Blacklist check. Match on the normalised host+path rather than a raw
        // substring of the whole URL, so scheme/credentials/query tricks (e.g.
        // "https://evil.com/?x=/private") can't slip a blocked target past it.
        $parsed    = wp_parse_url($url);
        $host_path = strtolower(($parsed['host'] ?? '') . ($parsed['path'] ?? ''));
        $exclusions_raw = get_option('amd_chatbot_exclusions', '');
        $exclusions = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $exclusions_raw))));
        foreach ($exclusions as $exclude_rule) {
            $rule = strtolower(trim($exclude_rule));
            // Normalise a rule entered as a full URL down to host+path as well.
            $rule_parsed = wp_parse_url($rule);
            if (!empty($rule_parsed['host'])) {
                $rule = $rule_parsed['host'] . ($rule_parsed['path'] ?? '');
            }
            $rule = trim($rule, '/');
            if ($rule !== '' && strpos($host_path, $rule) !== false) {
                wp_die(sprintf(__('L\'URL [%s] ne peut pas être indexée car elle correspond à une règle d\'exclusion : %s'), esc_url($url), esc_html($exclude_rule)));
            }
        }

        // Fetch via the safe HTTP API: wp_safe_remote_get blocks private/loopback
        // IPs (SSRF), and we cap redirects and response size as extra guards.
        $response = wp_safe_remote_get($url, array(
            'timeout'             => 15,
            'redirection'         => 3,
            'limit_response_size' => 2 * MB_IN_BYTES,
        ));
        if (is_wp_error($response)) {
            wp_die(__('Failed to retrieve the webpage. Error: ') . $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            wp_die(__('Webpage body is empty.'));
        }

        // Standard stripping of unwanted HTML formatting blocks
        $clean_text = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', "", $body);
        $clean_text = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', "", $clean_text);
        $clean_text = wp_strip_all_tags($clean_text);
        
        // Compact duplicate whitespace
        $clean_text = preg_replace('/\s+/', ' ', $clean_text);
        $clean_text = trim($clean_text);

        // Neutralise prompt-injection payloads planted in the crawled page before
        // it ever reaches the knowledge base (defence against indirect injection).
        $clean_text = amd_chatbot_neutralize_untrusted($clean_text);

        // Fetch page title
        $title = $url;
        if (preg_match('/<title>(.*?)<\/title>/is', $body, $matches)) {
            $title = sanitize_text_field($matches[1]);
        }

        // Check if content hash already exists to prevent duplicate indexing
        $hash = md5($clean_text);
        global $wpdb;
        $table_knowledge = $wpdb->prefix . 'amd_chatbot_knowledge';
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_knowledge WHERE hash = %s", $hash));
        if ($exists) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&crawled=1'));
            exit;
        }

        // Insert into database (source_id defaults to NULL)
        $wpdb->insert(
            $table_knowledge,
            array(
                'title' => $title,
                'content' => $clean_text,
                'source_type' => 'url',
                'hash' => $hash,
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&crawled=1'));
        exit;
    }

    /**
     * Action Handler: Parse and upload files
     */
    public function upload_file() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_upload_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_upload_nonce'], 'amd_chatbot_upload_action')) {
            wp_die(__('Security token validation failed.'));
        }

        if (empty($_FILES['knowledge_file']['name'])) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&error=empty-file'));
            exit;
        }

        $file = $_FILES['knowledge_file'];

        // Reject anything that wasn't a genuine HTTP upload.
        if (!is_uploaded_file($file['tmp_name']) || !empty($file['error'])) {
            wp_die(esc_html__('File upload failed.', 'amd-chatbot'));
        }

        // Size guard (2 MB) to avoid bloating the knowledge table.
        if ((int) $file['size'] > 2 * MB_IN_BYTES) {
            wp_die(esc_html__('File is too large (max 2 MB).', 'amd-chatbot'));
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, array('txt', 'json'), true)) {
            wp_die(esc_html__('Only .txt and .json files are allowed.', 'amd-chatbot'));
        }

        $content = file_get_contents($file['tmp_name']);
        if ($content === false || trim($content) === '') {
            wp_die(esc_html__('The uploaded file is empty.', 'amd-chatbot'));
        }

        $title = sanitize_file_name($file['name']);
        
        // Clean and prepare content
        if (strtolower($ext) === 'json') {
            $json_data = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $content = wp_json_encode($json_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            }
        } else {
            $content = sanitize_textarea_field($content);
        }

        // Neutralise any prompt-injection payload before indexing the file.
        $content = amd_chatbot_neutralize_untrusted($content);

        // Check if content hash already exists to prevent duplicate indexing
        $hash = md5($content);
        global $wpdb;
        $table_knowledge = $wpdb->prefix . 'amd_chatbot_knowledge';
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_knowledge WHERE hash = %s", $hash));
        if ($exists) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&uploaded=1'));
            exit;
        }

        // Insert into database (source_id defaults to NULL)
        $wpdb->insert(
            $table_knowledge,
            array(
                'title' => $title,
                'content' => $content,
                'source_type' => 'file',
                'hash' => $hash,
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&uploaded=1'));
        exit;
    }

    /**
     * Action Handler: Save list of path exclusions
     */
    public function save_exclusions() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_exclusions_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_exclusions_nonce'], 'amd_chatbot_exclusions_action')) {
            wp_die(__('Security token validation failed.'));
        }

        $exclusions = sanitize_textarea_field($_POST['exclusions']);
        update_option('amd_chatbot_exclusions', $exclusions);

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&exclusions-saved=1'));
        exit;
    }

    /**
     * Action Handler: Delete a knowledge row from base
     */


    /**
     * Action Handler: Delete conversations (single or bulk)
     */
    public function bulk_delete_sessions() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_bulk_sessions_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_bulk_sessions_nonce'], 'amd_chatbot_bulk_sessions_action')) {
            wp_die(__('Security token validation failed.'));
        }

        global $wpdb;
        $table_sessions = $wpdb->prefix . 'amd_chatbot_sessions';
        $table_messages = $wpdb->prefix . 'amd_chatbot_messages';

        $single_token = isset($_POST['single_session_token']) ? sanitize_text_field(trim($_POST['single_session_token'])) : '';
        $tokens_to_delete = array();

        if ($single_token !== '') {
            $tokens_to_delete[] = $single_token;
        } elseif (isset($_POST['session_tokens']) && is_array($_POST['session_tokens'])) {
            foreach ($_POST['session_tokens'] as $tok) {
                $tokens_to_delete[] = sanitize_text_field($tok);
            }
        }

        if (!empty($tokens_to_delete)) {
            foreach ($tokens_to_delete as $token) {
                // Get the session ID first
                $session_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_sessions WHERE session_token = %s", $token));
                if ($session_id) {
                    // Delete associated messages
                    $wpdb->delete($table_messages, array('session_id' => $session_id), array('%d'));
                    // Delete session row
                    $wpdb->delete($table_sessions, array('id' => $session_id), array('%d'));
                }
            }
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=conversations&deleted=1'));
            exit;
        }

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=conversations'));
        exit;
    }

    /**
     * Action Handler: Add manual resource entry to knowledge base
     */
    public function add_manual_knowledge() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_manual_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_manual_nonce'], 'amd_chatbot_manual_action')) {
            wp_die(__('Security token validation failed.'));
        }

        $title = sanitize_text_field(wp_unslash($_POST['manual_title'] ?? ''));
        $content = sanitize_textarea_field(wp_unslash($_POST['manual_content'] ?? ''));

        if (empty($title) || empty($content)) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&error=empty-manual'));
            exit;
        }

        // Check if content hash already exists to prevent duplicate indexing
        $hash = md5($content);
        global $wpdb;
        $table = $wpdb->prefix . 'amd_chatbot_knowledge';
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE hash = %s", $hash));
        if ($exists) {
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&uploaded=1'));
            exit;
        }

        // Insert into database (source_id defaults to NULL)
        $wpdb->insert(
            $table,
            array(
                'title'       => $title,
                'content'     => $content,
                'source_type' => 'manual',
                'hash'        => $hash,
                'created_at'  => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&uploaded=1'));
        exit;
    }

    /**
     * Action Handler: Clear all knowledge base entries
     */
    public function clear_all_knowledge() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_clear_all_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_clear_all_nonce'], 'amd_chatbot_clear_all_action')) {
            wp_die(__('Security token validation failed.'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'amd_chatbot_knowledge';
        $wpdb->query("TRUNCATE TABLE $table");

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&deleted=1'));
        exit;
    }

    /**
     * Action Handler: Delete knowledge items in bulk or single
     */
    public function bulk_delete_knowledge() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized user access.'));
        }

        if (!isset($_POST['amd_chatbot_bulk_knowledge_nonce']) || !wp_verify_nonce($_POST['amd_chatbot_bulk_knowledge_nonce'], 'amd_chatbot_bulk_knowledge_action')) {
            wp_die(__('Security token validation failed.'));
        }

        global $wpdb;
        $table = $wpdb->prefix . 'amd_chatbot_knowledge';

        $single_id = isset($_POST['single_knowledge_id']) ? intval($_POST['single_knowledge_id']) : 0;
        $ids_to_delete = array();

        if ($single_id > 0) {
            $ids_to_delete[] = $single_id;
        } elseif (isset($_POST['knowledge_ids']) && is_array($_POST['knowledge_ids'])) {
            foreach ($_POST['knowledge_ids'] as $id) {
                $ids_to_delete[] = intval($id);
            }
        }

        if (!empty($ids_to_delete)) {
            $ids_placeholder = implode(',', array_fill(0, count($ids_to_delete), '%d'));
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM $table WHERE id IN ($ids_placeholder)",
                    $ids_to_delete
                )
            );
            wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge&deleted=1'));
            exit;
        }

        wp_redirect(admin_url('admin.php?page=amd-chatbot&tab=knowledge'));
        exit;
    }

    /**
     * AJAX Handler: Fetch available models from selected provider API dynamically.
     */
    public function ajax_fetch_models() {
        check_ajax_referer('amd_chatbot_admin_ajax', 'security');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access.', 'amd-chatbot'), 403);
        }

        $provider = sanitize_text_field($_POST['provider'] ?? '');
        $api_key = sanitize_text_field($_POST['api_key'] ?? '');

        // If the key is empty or masked, load the saved (encrypted, per-provider) key.
        if ($api_key === '' || strpos($api_key, '••••') !== false) {
            $keys = get_option('amd_chatbot_keys', array());
            $api_key = !empty($keys[$provider]) ? amd_chatbot_decrypt_key($keys[$provider]) : '';
        }

        if (empty($api_key)) {
            wp_send_json_error(__('Clé API manquante.', 'amd-chatbot'), 400);
        }

        $models = array();

        if ($provider === 'claude') {
            $response = wp_safe_remote_get('https://api.anthropic.com/v1/models', array(
                'headers' => array(
                    'x-api-key'         => $api_key,
                    'anthropic-version' => '2023-06-01',
                    'content-type'      => 'application/json',
                ),
                'timeout' => 15,
            ));
            if (is_wp_error($response)) {
                wp_send_json_error($response->get_error_message(), 500);
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($body['error']['message'])) {
                wp_send_json_error($body['error']['message'], 400);
            }
            if (isset($body['data']) && is_array($body['data'])) {
                foreach ($body['data'] as $model_item) {
                    if (isset($model_item['id'])) {
                        $models[] = array(
                            'id'   => $model_item['id'],
                            'name' => $model_item['display_name'] ?? $model_item['id'],
                        );
                    }
                }
            }
        } elseif ($provider === 'gemini') {
            $response = wp_safe_remote_get('https://generativelanguage.googleapis.com/v1beta/models', array(
                'headers' => array(
                    'x-goog-api-key' => $api_key,
                    'content-type'   => 'application/json',
                ),
                'timeout' => 15,
            ));
            if (is_wp_error($response)) {
                wp_send_json_error($response->get_error_message(), 500);
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($body['error']['message'])) {
                wp_send_json_error($body['error']['message'], 400);
            }
            if (isset($body['models']) && is_array($body['models'])) {
                // Non-text modalities to hide (image e.g. "nano banana", video, audio,
                // TTS, embeddings, answering-QA) so only chat models remain.
                $gemini_deny = array('embedding', 'image', 'imagen', 'veo', 'tts', 'audio', 'aqa');
                foreach ($body['models'] as $model_item) {
                    if (!isset($model_item['name'])) {
                        continue;
                    }
                    $raw_name = $model_item['name'];
                    $model_id = (strpos($raw_name, 'models/') === 0) ? substr($raw_name, 7) : $raw_name;
                    // Must support text generation.
                    if (isset($model_item['supportedGenerationMethods']) && !in_array('generateContent', $model_item['supportedGenerationMethods'], true)) {
                        continue;
                    }
                    // Drop non-text models by id keyword.
                    $lc = strtolower($model_id);
                    foreach ($gemini_deny as $bad) {
                        if (strpos($lc, $bad) !== false) {
                            continue 2;
                        }
                    }
                    $models[] = array(
                        'id'   => $model_id,
                        'name' => $model_item['displayName'] ?? $model_id,
                    );
                }
            }
        } elseif ($provider === 'openai') {
            $response = wp_safe_remote_get('https://api.openai.com/v1/models', array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'content-type'  => 'application/json',
                ),
                'timeout' => 15,
            ));
            if (is_wp_error($response)) {
                wp_send_json_error($response->get_error_message(), 500);
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (isset($body['error']['message'])) {
                wp_send_json_error($body['error']['message'], 400);
            }
            if (isset($body['data']) && is_array($body['data'])) {
                // Chat-capable families…
                $openai_allow = array('gpt-', 'chatgpt-', 'o1', 'o3', 'o4');
                // …minus non-text / non-chat variants (audio, image, realtime,
                // transcription, TTS, web-search, legacy completions, embeddings…).
                $openai_deny = array('audio', 'realtime', 'transcribe', 'tts', 'image', 'search', 'instruct', 'embedding', 'moderation', 'dall-e');
                foreach ($body['data'] as $model_item) {
                    if (!isset($model_item['id'])) {
                        continue;
                    }
                    $model_id = $model_item['id'];
                    $lc = strtolower($model_id);

                    $allowed = false;
                    foreach ($openai_allow as $prefix) {
                        if (strpos($lc, $prefix) === 0) {
                            $allowed = true;
                            break;
                        }
                    }
                    if (!$allowed) {
                        continue;
                    }
                    foreach ($openai_deny as $bad) {
                        if (strpos($lc, $bad) !== false) {
                            continue 2;
                        }
                    }
                    $models[] = array(
                        'id'   => $model_id,
                        'name' => $model_id,
                    );
                }
                usort($models, function($a, $b) {
                    return strcasecmp($a['name'], $b['name']);
                });
            }
        }

        wp_send_json_success(array('models' => $models));
    }
}
