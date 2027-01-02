<?php
/**
 * Plugin Name:       Codela – Checkout, Shipping & Notifications for WooCommerce
 * Description:       Manage checkout, shipping, notifications, invoices, customer accounts and conversion tools for WooCommerce in one modular toolkit.
 * Version:           1.2.67
 * Author:            Codela
 * Author URI:        https://codela.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codela-commerce-toolkit
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * WC requires at least: 9.0
 * WC tested up to: 11.4
 *
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Direct access prevention
}

// Constants
if ( ! defined( 'CODELA_VERSION' ) ) {
    define( 'CODELA_VERSION', '1.2.67' );
}
// Build marker to make it obvious which zip is deployed.
if ( ! defined( 'CODELA_BUILD' ) ) {
    define( 'CODELA_BUILD', 'v1.2.67' );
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

// Register custom intervals before module loading.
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
         * Declare compatibility against the running plugin file.
         */
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            CODELA_PLUGIN_FILE,
            true
        );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            CODELA_PLUGIN_FILE,
            true
        );
    }
} );

// Standalone Brain is opt-in and inert on ordinary requests.
require_once CODELA_PLUGIN_DIR . 'includes/standalone-brain.php';

// Admin UI helper functions (cards/layout used by module settings pages).
if ( is_admin() ) {
    require_once CODELA_PLUGIN_DIR . 'includes/admin-ui.php';
}

// Account policy is shared by every presentation, independent of WooCommerce.
require_once CODELA_PLUGIN_DIR . 'includes/account-contract.php';

// Optional theme contract and authorized package management.
require_once CODELA_PLUGIN_DIR . 'includes/theme-support.php';
require_once CODELA_PLUGIN_DIR . 'includes/page-sections.php';
require_once CODELA_PLUGIN_DIR . 'includes/theme-agency-demo.php';
require_once CODELA_PLUGIN_DIR . 'includes/agency-about-migration.php';
require_once CODELA_PLUGIN_DIR . 'includes/public-contact.php';
require_once CODELA_PLUGIN_DIR . 'includes/shared-fields.php';
\Codela\Includes\SharedFields::boot();
require_once CODELA_PLUGIN_DIR . 'includes/seo.php';
require_once CODELA_PLUGIN_DIR . 'includes/site-templates.php';
require_once CODELA_PLUGIN_DIR . 'includes/theme-preset-activation.php';
require_once CODELA_PLUGIN_DIR . 'includes/theme-preset-preview.php';
require_once CODELA_PLUGIN_DIR . 'includes/theme-preset-lifecycle.php';
// Mağazam: the store owner's simplified panel and role (docs/2.1/magazam-paneli.md).
require_once CODELA_PLUGIN_DIR . 'includes/store-panel.php';
// Modules that work through an outside firm; their files are read when they are needed.
require_once CODELA_PLUGIN_DIR . 'includes/store-app-connections.php';
\Codela\Includes\StoreAppConnections::boot();
// Store app: the same owner's panel on the site itself, at /panel/ (docs/2.1/magaza-uygulamasi.md). Opt-in.
require_once CODELA_PLUGIN_DIR . 'includes/store-app-api.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-history.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-changes.php';
\Codela\Includes\StoreAppChanges::boot();
require_once CODELA_PLUGIN_DIR . 'includes/store-app-jobs.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-settings.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-modules.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-tune.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-templates.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-automations.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-outbox.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-presets.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-technical.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-goods.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-figures.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-rules.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-contents.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-requests.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-money.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-people.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-reports.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-coupons.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-refund.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-edit.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-bill.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-team.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-carts.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-new.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-reviews.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-notices.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-link.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-brain.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-options.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-phone.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app-account.php';
require_once CODELA_PLUGIN_DIR . 'modules/shipping/store-pickup/class-pickup.php';
\Codela\Modules\StorePickup\Pickup::boot();
\Codela\Includes\StoreAppGoods::boot();
require_once CODELA_PLUGIN_DIR . 'modules/growth/back-in-stock/class-waiting.php';
\Codela\Modules\BackInStock\Waiting::boot();
require_once CODELA_PLUGIN_DIR . 'modules/growth/visitor-count/class-steps.php';
require_once CODELA_PLUGIN_DIR . 'modules/growth/basket-rules/class-rules.php';
require_once CODELA_PLUGIN_DIR . 'modules/finance/profit/class-ledger.php';
require_once CODELA_PLUGIN_DIR . 'modules/shipping/cargo-tracking/class-parcels.php';
\Codela\Modules\CargoTracking\Parcels::boot();
require_once CODELA_PLUGIN_DIR . 'modules/kvkk/class-etbis.php';
require_once CODELA_PLUGIN_DIR . 'includes/store-app.php';
\Codela\Includes\StoreApp::boot();
// Store setup recipe (`wp codela kurulum`): WP-CLI only, never on a shopper request.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once CODELA_PLUGIN_DIR . 'includes/store-setup.php';
}

// GDPR / KVKK personal-data exporter & eraser registrations for the
// PII-bearing custom tables (cart recovery, EFT notifications, notify logs).
require_once CODELA_PLUGIN_DIR . 'includes/privacy.php';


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

// Agency Client Portal is opt-in/agency-scoped, with independent admin/data logic.
// Existing WooCommerce login, checkout and account layout remain authoritative.
require_once CODELA_PLUGIN_DIR . 'includes/client-portal/bootstrap.php';

// Aktivasyon & Deaktivasyon
register_activation_hook( CODELA_PLUGIN_FILE, function() {
    require_once CODELA_PLUGIN_DIR . 'core/class-activator.php';
    Codela\Core\Activator::activate();
    Codela\Includes\StorePanel::maybe_sync_role();
    if ( class_exists( '\\Codela\\Identity\\IdentityAudit' ) ) {
        \Codela\Identity\IdentityAudit::install_schema();
    }
} );

register_deactivation_hook( CODELA_PLUGIN_FILE, function( $network_wide = false ) {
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
    if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'register_post_status' ) ) return;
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
    if ( ! class_exists( 'WooCommerce' ) ) return;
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

// Preserve the uninstall-data preference without depending on a license SDK.
function codela_uninstall_cleanup() {
    // Access must expire even when the store keeps its settings and records.
    Codela\Includes\StorePanel::remove_role();
    remove_role( Codela\Includes\StoreAppTeam::ROLE );
    $settings = get_option( 'codela_settings', [] );
    if ( empty( $settings['uninstall_data'] ) ) return;
    require_once CODELA_PLUGIN_DIR . 'includes/uninstall-cleanup.php';
    if ( function_exists( 'codela_cleanup_all_data' ) ) codela_cleanup_all_data();
}
register_uninstall_hook( CODELA_PLUGIN_FILE, 'codela_uninstall_cleanup' );

// Boot the plugin
if ( ! function_exists( 'codela_suite' ) ) {
function codela_suite() {
    return \Codela\Core\Codela::get_instance();
}
}

add_action( 'init', 'codela_suite', 0 );

// Dev seed tool (Tools → Codela Test Seed).
if ( is_admin() && file_exists( __DIR__ . '/dev/seed-test-product.php' ) ) {
	require_once __DIR__ . '/dev/seed-test-product.php';
}








