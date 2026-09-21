<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_quote_pdf_settings', null ) );
$s = array_merge( [
    'catalog_mode'    => 0,
    'catalog_type'    => 'all',
    'catalog_ids'     => '',
    'catalog_btn_txt' => __( 'Request a Quote', 'codela-commerce-toolkit' ),
    'hide_price'      => 1,
    'company_name'    => get_bloginfo( 'name' ),
    'company_address' => '',
    'company_tax'     => '',
    'valid_days'      => 7,
    'note'            => '',
], is_array( $raw ) ? $raw : [] );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'quote-pdf' ) : false;
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="quote-pdf">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="quote-pdf" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="quote-pdf"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Kart 1: Katalog Modu -->
        <div class="codela-card <?php echo esc_attr( empty( $s['catalog_mode'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'box' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Catalogue Mode', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Prices are hidden and the quote button is shown.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="catalog_mode" value="1" <?php checked( ! empty( $s['catalog_mode'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Scope', 'codela-commerce-toolkit' ); ?></label>
                                <select name="catalog_type" id="cdl-catalog-type">
                                    <option value="all" <?php selected( $s['catalog_type'], 'all' ); ?>><?php esc_html_e( 'All Products', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="outofstock" <?php selected( $s['catalog_type'], 'outofstock' ); ?>><?php esc_html_e( 'Out of Stock Products', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="selected" <?php selected( $s['catalog_type'], 'selected' ); ?>><?php esc_html_e( 'Specific Products', 'codela-commerce-toolkit' ); ?></option>
                                </select>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Button Text', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="catalog_btn_txt" value="<?php echo esc_attr( $s['catalog_btn_txt'] ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col <?php echo esc_attr( $s['catalog_type'] !== 'selected' ? 'cdl-hidden' : '' ); ?>" id="cdl-catalog-ids-row">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Product IDs (comma-separated)', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="catalog_ids" value="<?php echo esc_attr( $s['catalog_ids'] ); ?>" placeholder="12, 35, 88">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Hide price', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Hide the product price while catalogue mode is active. Turn off to keep prices visible alongside the quote button.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="hide_price" value="1" <?php checked( ! empty( $s['hide_price'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                </div>
            </div>
        </div>

        <!-- Kart 2: PDF Bilgileri -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'file' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'PDF Details', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Company details and validity period shown on the Quote PDF.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Company Name', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="company_name" value="<?php echo esc_attr( $s['company_name'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Tax Information', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="company_tax" value="<?php echo esc_attr( $s['company_tax'] ); ?>" placeholder="<?php esc_attr_e( 'Tax No: 1234567890', 'codela-commerce-toolkit' ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Adres', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="company_address" rows="3"><?php echo esc_textarea( $s['company_address'] ); ?></textarea>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-cols-equal cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Validity Period (days)', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" min="1" name="valid_days" value="<?php echo esc_attr( (int) $s['valid_days'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Not / Dipnot', 'codela-commerce-toolkit' ); ?></label>
                                <textarea name="note"><?php echo esc_textarea( $s['note'] ); ?></textarea>
                            </div>
                        </div>
                    </div>

                </div>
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

<?php codela_enqueue_inline_script( 'codela-inline-script-41b2bdcb49', codela_capture_output( static function() { ?>(function(){
    var select = document.getElementById('cdl-catalog-type');
    var row    = document.getElementById('cdl-catalog-ids-row');
    if (!select || !row) return;
    select.addEventListener('change', function(){
        row.classList.toggle('cdl-hidden', this.value !== 'selected');
    });
})();<?php } )  ); ?>
