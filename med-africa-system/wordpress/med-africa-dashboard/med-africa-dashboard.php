<?php
/**
 * Plugin Name: Med Africa Dashboard
 * Plugin URI:  https://medafrica.ma
 * Description: لوحة تحكم لإدارة شكاوي العملاء عبر واتساب — Med Africa
 * Version:     1.0.0
 * Author:      Med Africa
 * Author URI:  https://medafrica.ma
 * Text Domain: med-africa
 * Requires PHP: 8.1
 * License:     GPL v2 or later
 */

defined('ABSPATH') || exit;

define('MEDAFRICA_VERSION', '1.0.0');
define('MEDAFRICA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MEDAFRICA_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include classes
require_once MEDAFRICA_PLUGIN_DIR . 'includes/class-sheets-api.php';
require_once MEDAFRICA_PLUGIN_DIR . 'includes/class-admin-pages.php';
require_once MEDAFRICA_PLUGIN_DIR . 'includes/class-rest-api.php';

/**
 * Main plugin class
 */
final class MedAfrica_Dashboard {

    private static ?self $instance = null;
    private MedAfrica_Sheets_API $sheets;
    private MedAfrica_Admin_Pages $admin;
    private MedAfrica_REST_API $rest;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->sheets = new MedAfrica_Sheets_API();
        $this->admin  = new MedAfrica_Admin_Pages($this->sheets);
        $this->rest   = new MedAfrica_REST_API($this->sheets);

        add_action('admin_menu', [$this, 'register_menus']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('rest_api_init', [$this->rest, 'register_routes']);

        register_activation_hook(__FILE__, [$this, 'activate']);
    }

    public function activate(): void {
        // Set default options
        $defaults = [
            'medafrica_sheets_id'       => '',
            'medafrica_sheets_api_key'  => '',
            'medafrica_meta_phone_id'   => '',
            'medafrica_meta_token'      => '',
            'medafrica_manager_number'  => '',
            'medafrica_refresh_interval' => '5',
        ];
        foreach ($defaults as $key => $value) {
            if (get_option($key) === false) {
                add_option($key, $value);
            }
        }
    }

    public function register_menus(): void {
        add_menu_page(
            'Med Africa',
            'Med Africa',
            'manage_options',
            'medafrica-dashboard',
            [$this->admin, 'page_dashboard'],
            'dashicons-whatsapp',
            30
        );

        add_submenu_page(
            'medafrica-dashboard',
            'لوحة التحكم',
            'لوحة التحكم',
            'manage_options',
            'medafrica-dashboard',
            [$this->admin, 'page_dashboard']
        );

        add_submenu_page(
            'medafrica-dashboard',
            'الشكاوي',
            'الشكاوي',
            'manage_options',
            'medafrica-complaints',
            [$this->admin, 'page_complaints']
        );

        add_submenu_page(
            'medafrica-dashboard',
            'الإعدادات',
            'الإعدادات',
            'manage_options',
            'medafrica-settings',
            [$this->admin, 'page_settings']
        );
    }

    public function enqueue_assets(string $hook): void {
        // Only load on our plugin pages
        if (strpos($hook, 'medafrica') === false) {
            return;
        }

        wp_enqueue_style(
            'medafrica-cairo-font',
            'https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&display=swap',
            [],
            null
        );

        wp_enqueue_style(
            'medafrica-style',
            MEDAFRICA_PLUGIN_URL . 'assets/css/style.css',
            ['medafrica-cairo-font'],
            MEDAFRICA_VERSION
        );

        wp_enqueue_script(
            'chart-js',
            'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js',
            [],
            '4.4.1',
            true
        );

        wp_enqueue_script(
            'medafrica-app',
            MEDAFRICA_PLUGIN_URL . 'assets/js/app.js',
            ['chart-js', 'jquery'],
            MEDAFRICA_VERSION,
            true
        );

        wp_localize_script('medafrica-app', 'medafrica', [
            'rest_url'  => rest_url('medafrica/v1/'),
            'nonce'     => wp_create_nonce('wp_rest'),
            'refresh'   => (int) get_option('medafrica_refresh_interval', 5),
        ]);
    }
}

// Initialize
MedAfrica_Dashboard::instance();
