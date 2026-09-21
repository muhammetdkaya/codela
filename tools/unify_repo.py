#!/usr/bin/env python3
"""One-off migration from original Codela 1.0.7 to a unified free edition."""
from pathlib import Path
import shutil, sys
R = Path(sys.argv[1]).resolve()
def edit(p, fn):
 f=R/p; a=f.read_text(encoding='utf-8'); b=fn(a)
 assert b!=a,p
 f.write_text(b,encoding='utf-8'); print('Updated',p)
def cut(s,start,end,new=''):
 assert s.count(start)==s.count(end)==1,(start,end)
 i=s.index(start); j=s.index(end); assert i<j
 return s[:i]+new+s[j:]
def sub(s,a,b,n=1):
 assert s.count(a)==n,(a[:75],s.count(a),n)
 return s.replace(a,b)
def main(s):
 s=cut(s,'/*\n * Freemius generates the premium build','// Constants')
 s=cut(s,"if ( ! function_exists( 'codela_current_runtime_basename' ) ) {",'// Admin UI helper functions')
 s=cut(s,"if ( ! function_exists( 'codela_has_parallel_premium_package' ) ) {",'// Safe wrapper:')
 s=cut(s,'// Freemius SDK bootstrap.','// Boot the plugin', '''// Preserve the uninstall-data preference without depending on a license SDK.
function codela_uninstall_cleanup() {
    $settings = get_option( 'codela_settings', [] );
    if ( empty( $settings['uninstall_data'] ) ) return;
    require_once CODELA_PLUGIN_DIR . 'includes/uninstall-cleanup.php';
    if ( function_exists( 'codela_cleanup_all_data' ) ) codela_cleanup_all_data();
}
register_uninstall_hook( __FILE__, 'codela_uninstall_cleanup' );

''')
 s=cut(s,"if ( ! function_exists( 'codela_register_freemius_hooks' ) ) {","add_action( 'init', 'codela_suite', 0 );")
 s=sub(s,' * Version:           1.0.7',' * Version:           1.0.8')
 s=sub(s,"define( 'CODELA_VERSION', '1.0.7' );","define( 'CODELA_VERSION', '1.0.8' );")
 s=sub(s,"define( 'CODELA_BUILD', 'v1.0.7-wordpress-org-release' );","define( 'CODELA_BUILD', 'v1.0.8-unified-free' );")
 s=cut(s,"if ( ! defined( 'CODELA_UPGRADE_URL' ) ) {","if ( ! function_exists( 'codela_register_cron_schedules' ) ) {")
 s=sub(s,' * @fs_premium_only /modules/bank-transfer/payment-reminder/, /modules/cart-recovery/, /modules/checkout/checkout-pro/, /modules/finance/, /modules/marketplace-sync/, /modules/notifications/sms/, /modules/notifications/whatsapp/, /modules/review-request/, /modules/shipping/delay-monitor/\n','')
 return sub(s,'// Register custom intervals before module loading or premium/free runtime guards run.','// Register custom intervals before module loading.')
edit('codela-commerce-toolkit.php',main)
def registry(s):
 s=cut(s,'        // License gate.','        return in_array( $slug, $this->active_slugs(), true );')
 s=cut(s,"        $type = sanitize_key( (string) ( $mod['type'] ?? 'starter' ) );",'    /**\n     * List of active module slugs',"        return empty( $mod['dev_disabled'] ) && ( $mod['type'] ?? '' ) !== 'dev';\n    }\n\n")
 s=sub(s,'        return $meta;\n    }\n}',"        if ( in_array( sanitize_key( (string) $meta['type'] ), [ 'pro', 'business' ], true ) ) {\n            $meta['type'] = 'starter';\n        }\n        $meta['price_url'] = null;\n        return $meta;\n    }\n}")
 return sub(s,'Can this module be activated (license + type check)?','Can this shipped module be activated?')
edit('core/class-module-registry.php',registry)
def helpers(s):
 s=cut(s,'/**\n * Returns the required license tier for a module slug.','/**\n * Format phone number for Turkey',"/** All bundled modules have the same free tier. */\nfunction codela_required_tier_for_module( string $slug ) : string { return 'starter'; }\n\n")
 s=cut(s,'// =============================================================================\n// Freemius access helpers and premium-availability guards.','function codela_webhooks_default_settings(): array {', '''// Compatibility functions for existing modules; no billing or licensing.
function codela_fs_loaded(): bool { return false; }
function codela_is_pro(): bool { return true; }
function codela_can_use_module_tier( string $slug ): bool { return true; }
function codela_module_requires_pro( string $slug ): bool { return false; }
function codela_render_upsell_banner( string $slug ): void {}
function codela_get_upgrade_url( string $slug = '' ) : string { return ''; }
function codela_group_has_visible_children( string $slug ): bool {
    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
    foreach ( (array) ( $registry[ $slug ]['children'] ?? [] ) as $child ) {
        $child = sanitize_key( (string) $child );
        if ( isset( $registry[ $child ] ) && codela_module_view_exists( $child, 'settings' ) ) return true;
    }
    return false;
}
function codela_render_group_upsell_page( string $slug ): void {}

''')
 s=sub(s,'        // Settings sidebar should also show locked Pro modules even when inactive.','        // Settings sidebar also shows inactive modules.')
 return sub(s,"        if ( $view === 'manage' && in_array( $type, [ 'pro', 'business' ], true ) && ! codela_is_pro() ) {\n            continue;\n        }\n",'')
edit('includes/helpers.php',helpers)
def admin(s):
 s=cut(s,'        // 2) Free → Pro upsell (low priority)','        // 3) Disabled modules (errors)')
 return cut(s,"if ( ! function_exists( 'codela_render_sidebar_license_footer' ) ) {","if ( ! function_exists( 'codela_get_module_meta' ) ) {",'''if ( ! function_exists( 'codela_render_sidebar_license_footer' ) ) {
    function codela_render_sidebar_license_footer() { ?>
        <div class="cdl-sb-license cdl-sb-license--free" data-cdl-sb-license>
            <span class="cdl-sb-license__dot" aria-hidden="true"></span>
            <span class="cdl-sb-license__body">
                <span class="cdl-sb-license__title">Codela Commerce Toolkit</span>
                <span class="cdl-sb-license__meta"><?php esc_html_e( 'All modules are free', 'codela-commerce-toolkit' ); ?></span>
            </span>
        </div>
    <?php }
}

''')
edit('includes/admin-ui.php',admin)
def readme(s):
 s=sub(s,'Stable tag: 1.0.7','Stable tag: 1.0.8')
 s=sub(s,'= Included free tools =','= Included tools (all free) =')
 s=cut(s,'= Optional premium package =','== Installation ==','''= All modules included at no cost =

The unified edition includes WhatsApp and SMS delivery, advanced checkout, PDF documents, cart recovery, payment reminders, review requests and shipping delay monitoring. No license, trial, Freemius account or paid add-on is needed. Third-party messaging services can charge their own usage fees.

''')
 s=sub(s,'WhatsApp delivery is available through the optional premium package and requires a Twilio account with valid WhatsApp credentials. Free modules, including Agreements and Consent, can be used without Twilio.','WhatsApp delivery requires a Twilio account with valid WhatsApp credentials; Twilio may charge usage fees. Other modules can be used without Twilio.')
 s=cut(s,'= Freemius =','= Twilio WhatsApp API =')
 s=sub(s,'When the optional premium WhatsApp module sends','When the optional WhatsApp module sends')
 return sub(s,'== Changelog ==','''== Changelog ==

= 1.0.8 =
* Removed Freemius SDK, paid-plan gates and upgrade prompts.
* Included all bundled modules in one free package while preserving existing enablement and uninstall-data preferences.
''')
edit('readme.txt',readme)
edit('core/settings-handler.php',lambda s:sub(sub(s,"    $posted_license_key     = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );\n",''),"    // License key\n    if ( isset( $_POST['license_key'] ) ) {\n        $current['license_key'] = $posted_license_key;\n    }\n\n",''))
edit('admin/views/partials/settings-genel.php',lambda s:sub(s,"Manage your store\\'s regional infrastructure, templates and license here.","Manage your store\\'s regional infrastructure and templates here."))
edit('includes/uninstall-cleanup.php',lambda s:sub(s,'Data removal routine used by the Freemius after_uninstall hook.','Data removal routine used by the WordPress uninstall hook.'))
for path in ['modules/fraud/views/settings.php','modules/helpdesk/views/settings.php','modules/bank-transfer/eft-notify/views/settings.php','modules/shipping/cargo-tracking/views/settings.php','modules/shipping/stock-alert/views/settings.php']:
 edit(path,lambda s:sub(s,"<span class=\"codela-badge codela-badge-pro\"><?php esc_html_e( 'Pro', 'codela-commerce-toolkit' ); ?></span>","<span class=\"codela-badge codela-badge-free\"><?php esc_html_e( 'Free', 'codela-commerce-toolkit' ); ?></span>",s.count("<span class=\"codela-badge codela-badge-pro\"><?php esc_html_e( 'Pro', 'codela-commerce-toolkit' ); ?></span>")))
edit('modules/webhooks/class-module.php',lambda s:sub(sub(s,"'proPlanSummary'             => __( 'Pro plan active: all webhook nodes are available.', 'codela-commerce-toolkit' ),","'proPlanSummary'             => __( 'All webhook nodes are available.', 'codela-commerce-toolkit' ),"),"'proOnlyFeature'             => __( 'Pro feature', 'codela-commerce-toolkit' ),","'proOnlyFeature'             => __( 'Included feature', 'codela-commerce-toolkit' ),"))
for manifest in (R/'modules').rglob('module.php'):
 src=manifest.read_text(encoding='utf-8')
 dst=src.replace("'type' => 'pro'","'type' => 'starter'").replace("'type' => 'business'","'type' => 'starter'")
 if dst!=src:
  manifest.write_text(dst,encoding='utf-8'); print('Unified module:',manifest.relative_to(R))
shutil.rmtree(R/'vendor/freemius'); print('Removed Freemius SDK')
