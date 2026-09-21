<?php
/**
 * Plugin Name:       Codela Commerce Toolkit
 * Description:       WooCommerce tools for agreements, regional addresses, payment plans, gifts, notifications, shipment tracking, support, and automation.
 * Version:           1.0.7
 * Author:            Codela
 * Author URI:        https://codela.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codela-commerce-toolkit
 * Domain Path:       /languages
 * Requires at least: 5.9
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 11.0
 *
 * @fs_premium_only /modules/bank-transfer/payment-reminder/, /modules/cart-recovery/, /modules/checkout/checkout-pro/, /modules/finance/, /modules/marketplace-sync/, /modules/notifications/sms/, /modules/notifications/whatsapp/, /modules/review-request/, /modules/shipping/delay-monitor/
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Direct access prevention
}

/*
 * Freemius generates the premium build under its dedicated plugin directory.
 * When free and premium are active together, the free plugin must own the
 * shared runtime while this file only exposes the premium modules and records
 * the premium basename. Using package-specific constants here avoids the
 * shared CODELA_PLUGIN_* constants being decided by plugin load order.
 */
$codela_runtime_basename  = plugin_basename( __FILE__ );
$codela_premium_basenames = [
    'codela-commerce-toolkit-premium/codela-commerce-toolkit.php',
    'codela-commerce-toolkit-pro/codela-commerce-toolkit.php',
    'codela-commerce-toolkit-pro/codela-commerce-toolkit-pro.php',
];
$codela_is_premium_bridge = in_array( $codela_runtime_basename, $codela_premium_basenames, true );

if ( function_exists( 'codela_fs' ) ) {
    $codela_fs_runtime = codela_fs();
    $codela_fs_runtime->set_basename( $codela_is_premium_bridge, __FILE__ );

    /*
     * Migration guard for 1.0.0 premium packages: when the legacy premium
     * file loads first, its shared SDK instance can initially adopt the free
     * basename. Explicitly restore the installed premium path so its update
     * remains attached to the Pro plugin row.
     */
    if ( ! $codela_is_premium_bridge && defined( 'WP_PLUGIN_DIR' ) ) {
        foreach ( $codela_premium_basenames as $codela_premium_basename ) {
            $codela_installed_premium_file = trailingslashit( WP_PLUGIN_DIR ) . $codela_premium_basename;

            if ( file_exists( $codela_installed_premium_file ) ) {
                $codela_premium_code_type = true;
                $codela_fs_runtime->set_basename( $codela_premium_code_type, $codela_installed_premium_file );
                break;
            }
        }
    }
}

if ( $codela_is_premium_bridge ) {
    $codela_premium_file        = __FILE__;
    $codela_premium_dir         = plugin_dir_path( $codela_premium_file );
    $codela_premium_url         = plugin_dir_url( $codela_premium_file );
    $codela_free_file_suffix    = '/codela-commerce-toolkit.php';
    $codela_active_plugins      = (array) get_option( 'active_plugins', [] );
    $codela_free_plugin_active  = false;

    if ( is_multisite() ) {
        $codela_active_plugins = array_merge(
            $codela_active_plugins,
            array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) )
        );
    }

    foreach ( array_unique( array_map( 'strval', $codela_active_plugins ) ) as $codela_active_basename ) {
        if (
            $codela_active_basename === $codela_runtime_basename
            || substr( $codela_active_basename, -strlen( $codela_free_file_suffix ) ) !== $codela_free_file_suffix
            || strpos( $codela_active_basename, 'codela-commerce-toolkit-premium/' ) === 0
            || strpos( $codela_active_basename, 'codela-commerce-toolkit-pro/' ) === 0
        ) {
            continue;
        }

        $codela_free_plugin_active = true;
        break;
    }

    if ( ! defined( 'CODELA_PREMIUM_PLUGIN_FILE' ) ) {
        define( 'CODELA_PREMIUM_PLUGIN_FILE', $codela_premium_file );
    }
    if ( ! defined( 'CODELA_PREMIUM_PLUGIN_DIR' ) ) {
        define( 'CODELA_PREMIUM_PLUGIN_DIR', $codela_premium_dir );
    }
    if ( ! defined( 'CODELA_PREMIUM_PLUGIN_URL' ) ) {
        define( 'CODELA_PREMIUM_PLUGIN_URL', $codela_premium_url );
    }
    if ( ! defined( 'CODELA_PREMIUM_PLUGIN_BASENAME' ) ) {
        define( 'CODELA_PREMIUM_PLUGIN_BASENAME', $codela_runtime_basename );
    }

    /*
     * The premium file may load before the free file. Registering again on
     * plugins_loaded covers that order without creating a second SDK instance.
     */
    add_action( 'plugins_loaded', static function() use ( $codela_premium_file ) {
        if ( function_exists( 'codela_fs' ) ) {
            codela_fs()->set_basename( true, $codela_premium_file );
        }
    }, -999 );

    add_filter( 'codela_module_roots', static function( $roots ) use ( $codela_premium_dir, $codela_premium_url ) {
        $roots = is_array( $roots ) ? $roots : [];

        foreach ( $roots as $root ) {
            if (
                is_array( $root )
                && ! empty( $root['dir'] )
                && wp_normalize_path( (string) $root['dir'] ) === wp_normalize_path( $codela_premium_dir . 'modules/' )
            ) {
                return $roots;
            }
        }

        $roots[] = [
            'dir' => $codela_premium_dir . 'modules/',
            'url' => $codela_premium_url . 'modules/',
        ];

        return $roots;
    }, 20 );

    /*
     * The premium build returns early below to let the free plugin own the
     * shared runtime, so it never reaches the free file's WooCommerce feature
     * declaration. Declare the premium package's own compatibility here — using
     * its own file — so WooCommerce marks the Pro plugin row compatible and does
     * not show the HPOS/blocks incompatibility notice in parallel activation.
     */
    add_action( 'before_woocommerce_init', static function() use ( $codela_premium_file ) {
        if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $codela_premium_file, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $codela_premium_file, true );
        }
    } );

    if ( ! $codela_free_plugin_active ) {
        add_action( 'admin_notices', static function() {
            echo '<div class="notice notice-error"><p>' .
                esc_html__( 'Codela Commerce Toolkit Pro requires the free Codela Commerce Toolkit plugin to be installed and active.', 'codela-commerce-toolkit' ) .
                '</p></div>';
        } );
    }

    /*
     * Premium is an add-on runtime. The free plugin owns shared classes,
     * constants, hooks and the Freemius singleton in parallel activation mode.
     */
    return;
}

// Constants
if ( ! defined( 'CODELA_VERSION' ) ) {
    define( 'CODELA_VERSION', '1.0.7' );
}
// Build marker to make it obvious which zip is deployed.
if ( ! defined( 'CODELA_BUILD' ) ) {
    define( 'CODELA_BUILD', 'v1.0.7-wordpress-org-release' );
}
if ( ! defined( 'CODELA_PLUGIN_DIR' ) ) {
    define( 'CODELA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CODELA_PLUGIN_URL' ) ) {
    define( 'CODELA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'CODELA_PLUGIN_FILE' ) ) {
    define( 'CODELA_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'CODELA_PLUGIN_BASENAME' ) ) {
    define( 'CODELA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'CODELA_UPGRADE_URL' ) ) {
    define( 'CODELA_UPGRADE_URL', 'https://codela.dev' );
}

if ( ! function_exists( 'codela_register_cron_schedules' ) ) {
    function codela_register_cron_schedules( $schedules ) {
        $minute = defined( 'MINUTE_IN_SECONDS' ) ? MINUTE_IN_SECONDS : 60;
        $hour   = defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600;
        $late   = function_exists( '__' ) && function_exists( 'did_action' ) && did_action( 'init' );

        if ( ! isset( $schedules['codela_15min'] ) ) {
            $schedules['codela_15min'] = [
                'interval' => 15 * $minute,
                'display'  => $late ? __( 'Codela 15 minutes', 'codela-commerce-toolkit' ) : 'Codela 15 minutes',
            ];
        }

        if ( ! isset( $schedules['codela_hourly'] ) ) {
            $schedules['codela_hourly'] = [
                'interval' => $hour,
                'display'  => $late ? __( 'Codela Hourly', 'codela-commerce-toolkit' ) : 'Codela Hourly',
            ];
        }

        if ( ! isset( $schedules['codela_twice_daily'] ) ) {
            $schedules['codela_twice_daily'] = [
                'interval' => 12 * $hour,
                'display'  => $late ? __( 'Codela Twice Daily', 'codela-commerce-toolkit' ) : 'Codela Twice Daily',
            ];
        }

        return $schedules;
    }
}

// Register custom intervals before module loading or premium/free runtime guards run.
add_filter( 'cron_schedules', 'codela_register_cron_schedules', 1 );

/*
 * Register bundled translations and use them as a fallback for language packs.
 *
 * WordPress gives WP_LANG_DIR/plugins priority over a plugin's own /languages
 * directory. That is normally desirable, but a language pack can lag behind a
 * newly released plugin and leave newer strings in English. Load WordPress's
 * preferred catalog first, then merge the bundled catalog behind it: existing
 * language-pack translations keep priority while missing strings fall back to
 * the catalog shipped with this release.
 *
 * This runs on after_setup_theme rather than init on purpose: the checkout
 * modules register additional checkout fields on woocommerce_init (which fires
 * during init priority 0), and WooCommerce freezes each field label at
 * registration time — so the text domain must already be loaded before then.
 * Loading inside after_setup_theme also keeps WordPress 6.7+'s "translation
 * loading triggered too early" notice from firing, because its guard treats a
 * load happening during after_setup_theme as on-time.
 */
add_action( 'after_setup_theme', static function() {
    $domain        = 'codela-commerce-toolkit';
    $locale        = determine_locale();
    $languages_dir = plugin_dir_path( __FILE__ ) . 'languages/';
    $bundled_mo    = $languages_dir . $domain . '-' . $locale . '.mo';

    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Intentional: registers the bundled fallback directory before WooCommerce freezes translated checkout labels during init.
    load_plugin_textdomain(
        $domain,
        false,
        dirname( plugin_basename( __FILE__ ) ) . '/languages'
    );

    if ( ! is_readable( $bundled_mo ) ) {
        return;
    }

    // Trigger the normal WordPress.org language pack first so it keeps priority.
    get_translations_for_domain( $domain );

    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_textdomainFound -- Intentional: merge the shipped catalog as a fallback for strings missing from an older global language pack.
    load_textdomain( $domain, $bundled_mo, $locale );
} );

add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        /*
         * Declare against __FILE__ — the plugin file actually running — not the
         * shared CODELA_PLUGIN_FILE constant. In parallel free+premium activation
         * the free plugin loads first and owns CODELA_PLUGIN_FILE, so the premium
         * build would otherwise re-declare the free file and leave its own plugin
         * row undeclared, triggering WooCommerce's feature-incompatibility notice.
         * __FILE__ resolves to the free file in the free build and to the premium
         * file in the Freemius-generated premium build, so each declares itself.
         */
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            __FILE__,
            true
        );
    }
} );

if ( ! function_exists( 'codela_current_runtime_basename' ) ) {
    function codela_current_runtime_basename(): string {
        return plugin_basename( __FILE__ );
    }
}

if ( ! function_exists( 'codela_get_active_plugin_basenames' ) ) {
    function codela_get_active_plugin_basenames(): array {
        $active_plugins = (array) get_option( 'active_plugins', [] );

        if ( is_multisite() ) {
            $network_active_plugins = array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) );
            $active_plugins         = array_merge( $active_plugins, $network_active_plugins );
        }

        return array_values( array_unique( array_filter( array_map( 'strval', $active_plugins ) ) ) );
    }
}

if ( ! function_exists( 'codela_is_parallel_premium_runtime' ) ) {
    function codela_is_parallel_premium_runtime(): bool {
        $runtime_basename = codela_current_runtime_basename();

        $legacy_pro_file = '/codela-commerce-toolkit-pro.php';

        return strpos( $runtime_basename, 'codela-commerce-toolkit-premium/' ) === 0
            || strpos( $runtime_basename, 'codela-commerce-toolkit-pro/' ) === 0
            || substr( $runtime_basename, -strlen( $legacy_pro_file ) ) === $legacy_pro_file;
    }
}

if ( ! function_exists( 'codela_is_parallel_free_active' ) ) {
    function codela_is_parallel_free_active(): bool {
        $runtime_basename = codela_current_runtime_basename();

        foreach ( codela_get_active_plugin_basenames() as $basename ) {
            if ( $basename === $runtime_basename ) {
                continue;
            }

            $free_file_suffix = '/codela-commerce-toolkit.php';

            if ( substr( $basename, -strlen( $free_file_suffix ) ) !== $free_file_suffix ) {
                continue;
            }

            if ( strpos( $basename, 'premium/' ) !== false || strpos( $basename, '-pro/' ) !== false ) {
                continue;
            }

            return true;
        }

        return false;
    }
}

if ( ! function_exists( 'codela_maybe_block_parallel_premium_without_free' ) ) {
    function codela_maybe_block_parallel_premium_without_free(): bool {
        if ( ! codela_is_parallel_premium_runtime() ) {
            return false;
        }

        if ( codela_is_parallel_free_active() ) {
            return false;
        }

        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p>' .
                esc_html__( 'Codela Commerce Toolkit requires the free Codela Commerce Toolkit plugin to be installed and active.', 'codela-commerce-toolkit' ) .
                '</p></div>';
        } );

        return true;
    }
}

if ( codela_maybe_block_parallel_premium_without_free() ) {
    return;
}

// Admin UI helper functions (cards/layout used by module settings pages).
if ( is_admin() ) {
    require_once CODELA_PLUGIN_DIR . 'includes/admin-ui.php';
}

// GDPR / KVKK personal-data exporter & eraser registrations for the
// PII-bearing custom tables (cart recovery, EFT notifications, notify logs).
require_once CODELA_PLUGIN_DIR . 'includes/privacy.php';


// Show build marker in Plugins screen for easier debugging.
add_filter( 'plugin_row_meta', function( $links, $file ) {
    if ( $file === CODELA_PLUGIN_BASENAME && defined( 'CODELA_BUILD' ) ) {
        $links[] = 'Build: <code>' . esc_html( CODELA_BUILD ) . '</code>';
    }
    return $links;
}, 10, 2 );

if ( ! function_exists( 'codela_has_parallel_premium_package' ) ) {
    function codela_has_parallel_premium_package(): bool {
        return function_exists( 'codela_fs' );
    }
}

// Safe wrapper: avoid PHP 8.1+ deprecations when WordPress core helpers receive null URLs.
// esc_url()/add_query_arg() eventually call strpos()/str_replace(), which now warn on null.
if ( ! function_exists( 'codela_esc_url' ) ) {
    function codela_esc_url( $url = '', $protocols = null, $context = 'display' ) {
        if ( $url === null ) {
            $url = '';
        }
        return esc_url( $url, $protocols, $context );
    }
}

// Debug (WP_DEBUG acikken otomatik aktif)
if ( ! defined( "CODELA_DEBUG" ) ) {
    define( "CODELA_DEBUG", defined( "WP_DEBUG" ) && WP_DEBUG );
}

// WP 6.x + PHP 8.1+: Suppress E_DEPRECATED notices that originate inside Codela files.
// Autoloader
spl_autoload_register( function( $class ) {
    $prefix   = 'Codela\\';
    $base_dir = CODELA_PLUGIN_DIR;

    if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
        return;
    }

    $relative_class = substr( $class, strlen( $prefix ) );
    $parts          = explode( '\\', strtolower( $relative_class ) );
    $class_name     = array_pop( $parts );
    $path           = implode( '/', $parts );
    $file           = $base_dir . $path . '/class-' . str_replace( '_', '-', $class_name ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

// IdentityVault infrastructure (P1/P2). Loading only defines classes + helper
// functions (and, under WP-CLI, the `wp codela identity` command). It changes no
// behaviour on its own: encrypted-new-write stays OFF until
// codela_identity_encrypted_writes_enabled() is deliberately turned on behind the
// readiness gate, so the order store is inert (reader falls back to legacy,
// writer is a no-op) until then.
require_once CODELA_PLUGIN_DIR . 'includes/identity/bootstrap.php';

// Aktivasyon & Deaktivasyon
register_activation_hook( __FILE__, function() {
    require_once CODELA_PLUGIN_DIR . 'core/class-activator.php';
    Codela\Core\Activator::activate();
    if ( class_exists( '\\Codela\\Identity\\IdentityAudit' ) ) {
        \Codela\Identity\IdentityAudit::install_schema();
    }
} );

register_deactivation_hook( __FILE__, function( $network_wide = false ) {
    require_once CODELA_PLUGIN_DIR . 'core/class-deactivator.php';
    Codela\Core\Deactivator::deactivate( (bool) $network_wide );
} );

if ( ! function_exists( 'codela_shipped_order_status_label' ) ) {
    function codela_shipped_order_status_label(): string {
        return __( 'Shipped', 'codela-commerce-toolkit' );
    }
}

if ( ! function_exists( 'codela_order_status_count_label' ) ) {
    function codela_order_status_count_label( string $label ): array {
        $count_label = $label . ' <span class="count">(%s)</span>';

        return [
            'singular' => $count_label,
            'plural'   => $count_label,
            'context'  => null,
            'domain'   => 'codela-commerce-toolkit',
        ];
    }
}

// Register one canonical shipping status.
add_action( 'init', function() {
    if ( ! function_exists( 'register_post_status' ) ) return;
    $codela_shipped_label = codela_shipped_order_status_label();
    register_post_status( 'wc-shipped', [
        'label'                     => $codela_shipped_label,
        'public'                    => true,
        'exclude_from_search'       => false,
        'show_in_admin_all_list'    => true,
        'show_in_admin_status_list' => true,
        'label_count'               => codela_order_status_count_label( $codela_shipped_label ),
    ] );
}, 5 );

// Add the canonical status to WooCommerce's ordered status list.
// Registered inside init (priority 2) so:
//   - translated labels are resolved after the textdomain is loaded
//   - fires before WC's wc_register_order_types (priority 5) so wc-shipped is visible there
//   - late enough that wc_order_statuses is never called before init
add_action( 'init', function() {
    add_filter( 'wc_order_statuses', function( $statuses ) {
        $custom = [
            'wc-shipped' => codela_shipped_order_status_label(),
        ];
        $new = [];

        foreach ( $statuses as $key => $label ) {
            if ( isset( $custom[ $key ] ) ) {
                continue;
            }

            $new[ $key ] = $label;
            if ( 'wc-processing' === $key ) {
                foreach ( $custom as $custom_key => $custom_label ) {
                    $new[ $custom_key ] = $custom_label;
                }
            }
        }

        foreach ( $custom as $custom_key => $custom_label ) {
            if ( ! isset( $new[ $custom_key ] ) ) {
                $new[ $custom_key ] = $custom_label;
            }
        }

        return $new;
    }, 5 );
}, 2 );

// Freemius SDK bootstrap.
if ( ! function_exists( 'codela_fs' ) ) {
    function codela_fs() {
        global $codela_fs;

        if ( isset( $codela_fs ) ) {
            return $codela_fs;
        }

        $sdk_start = CODELA_PLUGIN_DIR . 'vendor/freemius/start.php';
        if ( ! file_exists( $sdk_start ) ) {
            return null;
        }

        require_once $sdk_start;

        $codela_fs = fs_dynamic_init(
            [
                'id'                  => '27052',
                'slug'                => 'codela-commerce-toolkit',
                'premium_slug'        => 'codela-commerce-toolkit-premium',
                'type'                => 'plugin',
                'public_key'          => 'pk_dcbee8ec0166abfa5f1f2ca4ff6aa',
                'is_premium'          => false,
                'premium_suffix'      => 'Pro',
                'has_premium_version' => true,
                'has_addons'          => false,
                'has_paid_plans'      => true,
                'is_org_compliant'    => true,
                'wp_org_gatekeeper'   => 'OA7#BoRiBNqdf52FvzEf!!074aRLPs8fspif$7K1#4u4Csys1fQlCecVcUTOs2mcpeVHi#C2j9d09fOTvbC0HloPT7fFee5WdS3G',
                // Allow free + premium to stay active together. Freemius will
                // package the premium build under its own slug, while the
                // runtime keeps using the same shared codebase.
                'parallel_activation' => [
                    'enabled'                  => true,
                    'premium_version_basename' => 'codela-commerce-toolkit-premium/codela-commerce-toolkit.php',
                ],
                'trial'               => [
                    'days'               => 14,
                    'is_require_payment' => false,
                ],
                'menu'                => [
                    'slug'    => 'codela-commerce-toolkit',
                    'support' => false,
                ],
            ]
        );

        return $codela_fs;
    }
}

if ( ! function_exists( 'codela_fs_uninstall_cleanup' ) ) {
    function codela_fs_uninstall_cleanup() {
        $settings = get_option( 'codela_settings', [] );
        if ( empty( $settings['uninstall_data'] ) ) {
            return;
        }

        require_once CODELA_PLUGIN_DIR . 'includes/uninstall-cleanup.php';
        if ( function_exists( 'codela_cleanup_all_data' ) ) {
            codela_cleanup_all_data();
        }
    }
}

/**
 * Clear in-memory module state after Freemius plan/license changes.
 */
if ( ! function_exists( 'codela_fs_on_plan_change' ) ) {
    function codela_fs_on_plan_change() {
        if ( class_exists( '\\Codela\\Core\\ModuleRegistry' ) ) {
            \Codela\Core\ModuleRegistry::instance()->flush();
        }
        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }
    }
}

// Boot the plugin
if ( ! function_exists( 'codela_suite' ) ) {
function codela_suite() {
    return \Codela\Core\Codela::get_instance();
}
}

if ( ! function_exists( 'codela_register_freemius_hooks' ) ) {
function codela_register_freemius_hooks() {
    static $registered = false;
    if ( $registered ) {
        return;
    }

    $fs = codela_fs();
    if ( ! $fs || ! is_object( $fs ) ) {
        return;
    }

    if ( method_exists( $fs, 'add_action' ) ) {
        $fs->add_action( 'after_uninstall', 'codela_fs_uninstall_cleanup' );
        $fs->add_action( 'after_plan_change', 'codela_fs_on_plan_change' );
        $fs->add_action( 'license_activation', 'codela_fs_on_plan_change' );
    }

    $registered = true;
    do_action( 'codela_fs_loaded' );
}
}

// Freemius registers WordPress' stored uninstall callback against this main
// plugin file. Initialize it while this file is loaded so the Freemius class
// and our after_uninstall handler also exist when WordPress includes an
// inactive plugin during deletion; waiting for `init` is too late there.
codela_register_freemius_hooks();

add_action( 'init', 'codela_suite', 0 );

// Dev seed tool (Tools → Codela Test Seed).
if ( is_admin() && file_exists( __DIR__ . '/dev/seed-test-product.php' ) ) {
	require_once __DIR__ . '/dev/seed-test-product.php';
}
