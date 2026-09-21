<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_invoice_pdf_settings', null ) );
$s = array_merge( [
    'enabled'           => 1,
    'show_in_myaccount' => 1,
    'show_in_email'     => 1,
    'allowed_pdf_hosts' => '',
], is_array( $raw ) ? $raw : [] );
if ( function_exists( 'codela_sanitize_settings' ) ) { $s = codela_sanitize_settings( $s ); }

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'invoice-pdf' ) : false;
$has_external_key = (
    defined( 'CODELA_PRIVATE_PDF_ARTIFACT_KEY' )
    && '' !== trim( (string) constant( 'CODELA_PRIVATE_PDF_ARTIFACT_KEY' ) )
) || (
    defined( 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING' )
    && ! empty( constant( 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING' ) )
);
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="invoice-pdf">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="invoice-pdf" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="invoice-pdf"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'file-text' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Invoice PDF', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Stores invoice PDFs as encrypted private artifacts and delivers them only after order authorization.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['show_in_myaccount'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'users' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'My Account Page', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Shows the invoice download card in order details.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="show_in_myaccount" value="1" <?php checked( ! empty( $s['show_in_myaccount'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['show_in_email'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'mail' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Order Email', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Attaches the verified invoice PDF to supported customer order emails.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="show_in_email" value="1" <?php checked( ! empty( $s['show_in_email'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'lock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Allowed Remote Import Hosts', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Host allow-list used only when an automation imports an externally generated invoice PDF.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                <textarea name="allowed_pdf_hosts" rows="4" class="large-text" placeholder="example.com&#10;*.parasut.com"><?php echo esc_textarea( (string) $s['allowed_pdf_hosts'] ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Enter one HTTPS host per line. Remote imports are disabled while this list is empty; normal admin PDF uploads do not require a host.', 'codela-commerce-toolkit' ); ?></p>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( $has_external_key ? '' : 'cdl-is-off' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Encryption Key Isolation', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub">
                            <?php
                            echo esc_html(
                                $has_external_key
                                    ? __( 'Deployment-supplied invoice key material is active.', 'codela-commerce-toolkit' )
                                    : __( 'The key is stored as a non-autoloaded WordPress option. Configure the deployment keyring for stronger database-backup isolation.', 'codela-commerce-toolkit' )
                            );
                            ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                <p class="description"><?php esc_html_e( 'Back up the active key separately and run a restore test before any key change. Losing all matching keys makes existing encrypted invoices unrecoverable.', 'codela-commerce-toolkit' ); ?></p>
            </div>
        </div>

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>
