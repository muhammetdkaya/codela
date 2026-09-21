<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).
if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) { wp_die( 'Unauthorized access.' ); }

$raw = codela_b64_unserialize( get_option( 'codela_accounting_export_settings', null ) );
$s = array_merge( [ 'statuses' => [ 'wc-processing', 'wc-completed' ], 'include_shipping' => 1 ], is_array( $raw ) ? $raw : [] );
if ( function_exists( 'codela_sanitize_settings' ) ) { $s = codela_sanitize_settings( $s ); }

$all_statuses = function_exists( 'codela_get_selectable_wc_order_statuses_safe' ) ? codela_get_selectable_wc_order_statuses_safe() : [
    'wc-processing' => __( 'Processing', 'codela-commerce-toolkit' ),
    'wc-completed'  => __( 'Completed', 'codela-commerce-toolkit' ),
];

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'accounting-export' ) : false;

$save_url          = codela_esc_url( admin_url( 'admin-post.php' ) );
$save_nonce        = wp_create_nonce( 'codela_save_module_settings' );
$export_nonce      = wp_create_nonce( 'codela_accounting_export' );
$selected_statuses = is_array( $s['statuses'] ?? null ) ? $s['statuses'] : [ 'wc-processing', 'wc-completed' ];
$selected_statuses = array_values(
    array_unique(
        array_map(
            static fn( $status ) => 'wc-kargoda' === sanitize_key( (string) $status ) ? 'wc-shipped' : sanitize_key( (string) $status ),
            $selected_statuses
        )
    )
);
?>


<div class="cdl-flex-col cdl-gap-4">

    <?php if ( ! $is_active ) : ?>
    <div class="cdl-submodule-inactive-banner">
        <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;- <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
        <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="accounting-export"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
    </div>
    <?php endif; ?>

    <div id="cdl-submodule-settings-wrap" data-slug="accounting-export" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <form id="cdl-accounting-export-form" method="post" action="<?php echo esc_url( $save_url ); ?>" class="cdl-flex-col cdl-settings-form">

            <input type="hidden" name="action" value="codela_save_module_settings">
            <input type="hidden" name="codela_module_slug" value="accounting-export">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $save_nonce ); ?>">
            <input type="hidden" name="codela_save_nonce" value="<?php echo esc_attr( $save_nonce ); ?>">
            <input type="hidden" name="codela_export_nonce" value="<?php echo esc_attr( $export_nonce ); ?>">
            <?php wp_referer_field(); ?>

            <div class="codela-card">
                <div class="codela-card-head">
                    <div class="cdl-card-head-row">
                        <span class="cdl-card-icon">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        </span>
                        <div class="cdl-card-head-text">
                            <h3><?php esc_html_e( 'Accounting Export', 'codela-commerce-toolkit' ); ?></h3>
                            <span class="cdl-sub"><?php esc_html_e( 'Export order data in Excel-compatible UTF-8 CSV format.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                    </div>
                </div>
                <div class="codela-card-body cdl-p-0">
                    <div class="cdl-list-group">

                        <div class="cdl-list-item">
                            <div class="cdl-list-info">
                                <strong><?php esc_html_e( 'Shipping Row', 'codela-commerce-toolkit' ); ?></strong>
                                <span><?php esc_html_e( 'Adds the shipping amount as a separate row in the CSV.', 'codela-commerce-toolkit' ); ?></span>
                            </div>
                            <label class="codela-switch">
                                <input type="checkbox" name="include_shipping" value="1" <?php checked( ! empty( $s['include_shipping'] ) ); ?>>
                                <span class="codela-slider"></span>
                            </label>
                        </div>

                        <div class="cdl-list-item cdl-list-item--col">
                            <div class="cdl-list-info">
                                <strong><?php esc_html_e( 'Order Statuses', 'codela-commerce-toolkit' ); ?></strong>
                                <span><?php esc_html_e( 'Select the statuses to include in the report.', 'codela-commerce-toolkit' ); ?></span>
                            </div>
                            <div class="cdl-cat-list cdl-w-full">
                                <?php foreach ( $all_statuses as $k => $label ) : ?>
                                <label class="cdl-cat-item">
                                    <input type="checkbox" name="statuses[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $selected_statuses, true ) ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="cdl-list-item cdl-list-item--col">
                            <div class="cdl-cols-2 cdl-w-full">
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Start Date', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="date" name="date_from" value="<?php echo esc_attr( wp_date( 'Y-m-01' ) ); ?>">
                                </div>
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'End Date', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="date" name="date_to" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
                                </div>
                            </div>
                        </div>

                        <div class="cdl-list-item cdl-list-item--col">
                            <div class="codela-field cdl-w-full">
                                <label><?php esc_html_e( 'Report Mode', 'codela-commerce-toolkit' ); ?></label>
                                <select name="mode">
                                    <option value="summary"><?php esc_html_e( 'Summary (Day + Payment + Tax)', 'codela-commerce-toolkit' ); ?></option>
                                    <option value="detail"><?php esc_html_e( 'Detailed (All Rows)', 'codela-commerce-toolkit' ); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="cdl-list-item">
                            <p class="cdl-hint"><?php esc_html_e( 'This module creates operational CSV reports for accounting workflows; it does not claim legal e-ledger compliance.', 'codela-commerce-toolkit' ); ?></p>
                        </div>

                    </div>
                </div>
            </div>

            <div class="codela-save-bar">
                <button type="submit" id="cdl-accounting-export-save" class="codela-btn codela-btn--save">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                    <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
                </button>
                <button type="button" id="cdl-accounting-export-download" class="cdl-btn-secondary cdl-btn-compact">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <?php esc_html_e( 'Download CSV', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>

        </form>

    </div>

</div>

<?php codela_enqueue_inline_script( 'codela-inline-script-b7e146ac9b', codela_capture_output( static function() { ?>(function(){
    var form     = document.getElementById('cdl-accounting-export-form');
    var saveBtn  = document.getElementById('cdl-accounting-export-save');
    var dlBtn    = document.getElementById('cdl-accounting-export-download');
    var saveUrl  = '<?php echo esc_js( admin_url( 'admin-post.php' ) ); ?>';

    if (!form || !saveBtn || !dlBtn) return;

    saveBtn.addEventListener('click', function(){
        form.querySelector('[name="action"]').value = 'codela_save_module_settings';
        form.action = saveUrl;
        var nonce = form.querySelector('[name="_wpnonce"]');
        var saveNonce = form.querySelector('[name="codela_save_nonce"]');
        if (nonce && saveNonce) { nonce.value = saveNonce.value; }
    });

    dlBtn.addEventListener('click', function(){
        form.querySelector('[name="action"]').value = 'codela_accounting_export';
        form.action = saveUrl;
        var nonce = form.querySelector('[name="_wpnonce"]');
        var exportNonce = form.querySelector('[name="codela_export_nonce"]');
        if (nonce && exportNonce) { nonce.value = exportNonce.value; }
        form.submit();
    });
})();<?php } )  ); ?>
