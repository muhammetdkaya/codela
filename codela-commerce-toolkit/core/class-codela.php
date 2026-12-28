<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Codela {

    private static $instance = null;
    private $loader;
    private $modules = [];

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        $this->load_modules();
        $this->loader->run();
    }

    private function load_dependencies() {
        require_once CODELA_PLUGIN_DIR . 'core/class-loader.php';
        require_once CODELA_PLUGIN_DIR . 'includes/helpers.php';
        require_once CODELA_PLUGIN_DIR . 'includes/storefront-design.php';
        require_once CODELA_PLUGIN_DIR . 'includes/module-preview.php';
        require_once CODELA_PLUGIN_DIR . 'includes/conversion-tools.php';
        require_once CODELA_PLUGIN_DIR . 'includes/class-private-pdf-artifact-store.php';
        require_once CODELA_PLUGIN_DIR . 'includes/class-private-pdf-lifecycle.php';
        \Codela\Includes\PrivatePdfLifecycle::register_hooks();
        require_once CODELA_PLUGIN_DIR . 'includes/store-appearance.php';
        require_once CODELA_PLUGIN_DIR . 'includes/consent-sync.php';
        require_once CODELA_PLUGIN_DIR . 'includes/consent-center.php';
        require_once CODELA_PLUGIN_DIR . 'includes/module-i18n.php';
        require_once CODELA_PLUGIN_DIR . 'includes/failsafe.php';
        if ( function_exists( 'codela_failsafe_recover_opcache_false_positives' ) ) {
            codela_failsafe_recover_opcache_false_positives();
        }
        // Presentation definitions remain available to admin previews.
        require_once CODELA_PLUGIN_DIR . 'includes/order-panel.php';
        require_once CODELA_PLUGIN_DIR . 'includes/my-account-layout.php';
        require_once CODELA_PLUGIN_DIR . 'includes/product-layout.php';
        $this->register_commerce_integrations();
        require_once CODELA_PLUGIN_DIR . 'modules/system/codela-brain/class-brain.php';
        if ( class_exists( 'Codela\\System\\CodelaBrain\\AutopilotEngine' ) ) {
            \Codela\System\CodelaBrain\AutopilotEngine::register_hooks();
        }
        if ( class_exists( 'Codela\\System\\CodelaBrain\\HealthEngine' ) ) {
            \Codela\System\CodelaBrain\HealthEngine::register_hooks();
        }

        // Cron: dosya log bakÄ±mÄ±
        if ( function_exists( 'codela_log_maintenance' ) ) {
            add_action( 'codela_log_maintenance', 'codela_log_maintenance' );
            add_action( 'init', function() {
                if ( ! wp_next_scheduled( 'codela_log_maintenance' ) ) {
                    wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'codela_log_maintenance' );
                }
            } );
        }

        // Cron: notification log maintenance.
        add_action( 'init', function() {
            if ( ! wp_next_scheduled( 'codela_notify_log_cleanup' ) ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'codela_notify_log_cleanup' );
            }
        } );

        if ( function_exists( 'codela_failsafe_bootstrap' ) ) {
            codela_failsafe_bootstrap();
        }
        require_once CODELA_PLUGIN_DIR . 'core/class-module-registry.php';
        require_once CODELA_PLUGIN_DIR . 'core/class-region-data.php';
        require_once CODELA_PLUGIN_DIR . 'core/class-locale-data.php';
        require_once CODELA_PLUGIN_DIR . 'core/class-module-base.php';

        if ( function_exists( 'codela_maybe_migrate_settings' ) ) {
            codela_maybe_migrate_settings();
        }
        if ( class_exists( '\\Codela\\Includes\\StoreAppearance' ) ) {
            \Codela\Includes\StoreAppearance::maybe_migrate();
        }

        $this->loader = new Loader();

        if ( is_admin() ) {
            require_once CODELA_PLUGIN_DIR . 'core/preset-handler.php';
            require_once CODELA_PLUGIN_DIR . 'core/settings-handler.php';

            require_once CODELA_PLUGIN_DIR . 'admin/class-admin.php';
            $admin = new \Codela\Admin\Admin();
            if ( method_exists( $admin, 'add_menu' ) )        { $this->loader->add_action( 'admin_menu',           $admin, 'add_menu' ); }
            if ( method_exists( $admin, 'admin_notices' ) )   { $this->loader->add_action( 'admin_notices',        $admin, 'admin_notices' ); }
            if ( method_exists( $admin, 'enqueue_menu_icon_style' ) ) { $this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_menu_icon_style' ); }
            if ( method_exists( $admin, 'enqueue_assets' ) )  { $this->loader->add_action( 'admin_enqueue_scripts',$admin, 'enqueue_assets' ); }
            if ( method_exists( $admin, 'admin_body_class' ) ) { $this->loader->add_filter( 'admin_body_class',     $admin, 'admin_body_class' ); }
            add_filter( 'admin_footer_text', static function( $t ) {
                $s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
                return ( $s && false !== strpos( (string) $s->id, 'codela' ) ) ? '' : $t;
            } );
            if ( method_exists( $admin, 'register_ajax' ) ) { $this->loader->add_action( 'init', $admin, 'register_ajax' ); }
        }
    }

    /** Register commerce presentation only when WooCommerce has booted.
     * Privacy cleanup and common admin/Brain services intentionally stay shared.
     */
    private function register_commerce_integrations(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }
        \Codela\Includes\MyAccountLayout::register_hooks();
        \Codela\Includes\ProductLayout::register_hooks();
        if ( is_admin() ) {
            require_once CODELA_PLUGIN_DIR . 'includes/admin-order-panel.php';
            add_action( 'add_meta_boxes', [ 'Codela\\Includes\\AdminOrderPanel', 'register_meta_box' ], 99 );
            add_action( 'admin_head', [ 'Codela\\Includes\\AdminOrderPanel', 'print_styles' ] );
        }
    }

    private function load_modules() {
        ModuleRegistry::instance()->migrate_group_selections();
        if ( class_exists( 'WooCommerce' ) ) {
            \Codela\Includes\StoreAppConnections::migrate();
        }
        $registry = ModuleRegistry::instance()->all();

        foreach ( $registry as $slug => $config ) {
            if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $slug ) ) { continue; }

            $settings_only = ! empty( $config['settings_only'] );
            if ( ! $settings_only && ! codela_is_module_active( $slug ) ) { continue; }
            if ( $settings_only && ! is_admin() ) { continue; }
            if ( empty( $config['class'] ) )           { continue; }
            if ( ! ModuleRegistry::instance()->dependencies_available( $slug ) ) { continue; }

            $class = $config['class'];
            if ( class_exists( $class, false ) ) {
                if ( function_exists( 'codela_disable_module' ) ) {
                    codela_disable_module( $slug, [ 'reason' => 'class_conflict', 'error' => "Class already declared: {$class}" ] );
                }
                continue;
            }

            $module_file = ! empty( $config['base_dir'] )
                ? rtrim( $config['base_dir'], '/' ) . '/class-module.php'
                : CODELA_PLUGIN_DIR . 'modules/' . $slug . '/class-module.php';

            if ( ! file_exists( $module_file ) ) { continue; }
            if ( function_exists( 'codela_failsafe_can_load_file' ) && ! codela_failsafe_can_load_file( $slug, $module_file ) ) { continue; }

            if ( ! codela_guarded_require_module( $slug, $module_file ) ) { continue; }
            if ( class_exists( $class ) ) {
                $module = new $class( $this->loader );
                $module->init();
                $this->modules[ $slug ] = $module;
            }
        }

        // â”€â”€ Parent modÃ¼l yÃ¼kleyici â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
        // Bir alt modÃ¼l (whatsapp, sms, email) aktifse ve Ã¼st modÃ¼lÃ¼
        // (notifications) aktif listesinde yoksa, parent sÄ±nÄ±f dosyasÄ±nÄ±
        // yÃ¼kle ve init() Ã§aÄŸÄ±r. Bu sayede Module::notify() her zaman
        // eriÅŸilebilir olur ve register_log_cpt() Ã§alÄ±ÅŸÄ±r.
        foreach ( $this->modules as $slug => $module_obj ) {
            $config      = $registry[ $slug ] ?? [];
            $parent_slug = $config['parent'] ?? null;

            if ( ! $parent_slug || isset( $this->modules[ $parent_slug ] ) ) {
                continue; // Parent zaten yÃ¼klÃ¼
            }
            if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $parent_slug ) ) { continue; }

            $parent_config = $registry[ $parent_slug ] ?? null;
            $parent_active = codela_is_module_active( $parent_slug );
            // Settings-only children may need static defaults while paused.
            // Load the definitions for admin configuration, but never init hooks.
            if ( ! $parent_active && empty( $config['settings_only'] ) ) { continue; }
            if ( ! $parent_config || empty( $parent_config['class'] ) || ! ModuleRegistry::instance()->dependencies_available( $parent_slug ) ) { continue; }

            $parent_class = $parent_config['class'];
            if ( class_exists( $parent_class, false ) ) {
                if ( ! $parent_active ) { continue; }
                // SÄ±nÄ±f yÃ¼klÃ¼ ama instantiate edilmemiÅŸ â€” nesne oluÅŸtur
                $parent_obj = new $parent_class( $this->loader );
                $parent_obj->init();
                $this->modules[ $parent_slug ] = $parent_obj;
                continue;
            }

            $parent_file = ! empty( $parent_config['base_dir'] )
                ? rtrim( $parent_config['base_dir'], '/' ) . '/class-module.php'
                : CODELA_PLUGIN_DIR . 'modules/' . $parent_slug . '/class-module.php';

            if ( ! file_exists( $parent_file ) ) { continue; }
            if ( function_exists( 'codela_failsafe_can_load_file' ) && ! codela_failsafe_can_load_file( $parent_slug, $parent_file ) ) { continue; }

            if ( ! codela_guarded_require_module( $parent_slug, $parent_file ) ) { continue; }
            if ( $parent_active && class_exists( $parent_class ) ) {
                $parent_obj = new $parent_class( $this->loader );
                $parent_obj->init();
                $this->modules[ $parent_slug ] = $parent_obj;
            }
        }
    }

    public function get_module( $slug ) {
        return $this->modules[ $slug ] ?? null;
    }
}
