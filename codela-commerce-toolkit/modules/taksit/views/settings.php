<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$rd       = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'taksit' ) : [];
$defaults = [
    'enabled'       => 1,
    'show_product'  => 1,
    'show_checkout' => 0,
    'title'         => (string) ( $rd['title'] ?? __( 'Payment Plans', 'codela-commerce-toolkit' ) ),
    'banks'         => is_array( $rd['banks'] ?? null ) ? $rd['banks'] : [],
];
$option   = get_option( 'codela_taksit_settings', null );
$raw      = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( $option ) : $option;
$s        = is_array( $raw ) ? array_merge( $defaults, $raw ) : $defaults;
$banks    = isset( $s['banks'] ) && is_array( $s['banks'] ) ? $s['banks'] : $defaults['banks'];
$legacy_bank_labels = [
    'Maximum (Ä°ÅŸ BankasÄ±)'     => 'Maximum (İş Bankası)',
    'World (YapÄ± Kredi, VakÄ±f)' => 'World (Yapı Kredi, Vakıf)',
];
foreach ( $banks as $bank_slug => $bank_data ) {
    if ( is_array( $bank_data ) && isset( $bank_data['label'] ) ) {
        $banks[ $bank_slug ]['label'] = $legacy_bank_labels[ (string) $bank_data['label'] ] ?? $bank_data['label'];
    }
}

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'taksit' ) : false;
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="taksit">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="taksit" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="taksit"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Kart 1: Görünüm -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Appearance', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Select the pages where the instalment table will be shown.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Product Detail Page', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Shows as a tabbed table on the product page.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="show_product" value="1" <?php checked( ! empty( $s['show_product'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Checkout Page', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Displays the instalment table based on the amount selected at checkout.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="show_checkout" value="1" <?php checked( ! empty( $s['show_checkout'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kart 2: Bankalar & Taksit Oranları -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2" ry="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Banks & Instalment Rates', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Enter the interest rate (%) per instalment count for each bank. Empty counts are hidden.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">

                <div id="codela-banks-list" class="cdl-mb-3">
                    <?php foreach ( $banks as $slug => $b_data ) :
                        $b_label   = is_array( $b_data ) ? ( $b_data['label'] ?? ucfirst( $slug ) ) : ucfirst( $slug );
                        $b_enabled = is_array( $b_data ) ? ! empty( $b_data['enabled'] ) : false;
                        $b_rates   = is_array( $b_data ) ? ( $b_data['rates'] ?? [] ) : [];
                    ?>
                    <div class="cdl-bank-row">
                        <div class="cdl-acc-head">
                            <div class="codela-switch cdl-bank-switch">
                                <input type="checkbox" name="banks[<?php echo esc_attr( $slug ); ?>][enabled]" value="1" <?php checked( $b_enabled ); ?> class="bank-toggle-input">
                                <span class="codela-slider"></span>
                            </div>
                            <input type="text"
                                   name="banks[<?php echo esc_attr( $slug ); ?>][label]"
                                   value="<?php echo esc_attr( $b_label ); ?>"
                                   placeholder="<?php esc_attr_e( 'Bank / Card Name', 'codela-commerce-toolkit' ); ?>"
                                   class="cdl-bank-label"
                                   data-codela-stop-click>
                            <button type="button" class="cdl-btn-danger-light cdl-btn-compact del-bank-btn"
                                    data-codela-remove-closest=".cdl-bank-row"
                                    data-codela-confirm="<?php esc_attr_e( 'Are you sure you want to delete this bank?', 'codela-commerce-toolkit' ); ?>">
                                <?php esc_html_e( 'Delete', 'codela-commerce-toolkit' ); ?>
                            </button>
                        </div>
                        <div class="cdl-acc-body">
                            <div class="cdl-rate-grid">
                                <?php for ( $m = 2; $m <= 24; $m++ ) :
                                    $val = isset( $b_rates[ $m ] ) && $b_rates[ $m ] !== '' ? rtrim( rtrim( number_format( (float) $b_rates[ $m ], 2, '.', '' ), '0' ), '.' ) : '';
                                ?>
                                <div class="cdl-rate-cell">
                                    <span><?php echo (int) $m; ?> <?php esc_html_e( 'Instalments', 'codela-commerce-toolkit' ); ?></span>
                                    <input type="text" name="banks[<?php echo esc_attr( $slug ); ?>][rates][<?php echo (int) $m; ?>]"
                                           value="<?php echo esc_attr( $val ); ?>" placeholder="-">
                                </div>
                                <?php endfor; ?>
                            </div>
                            <p class="cdl-acc-note"><?php esc_html_e( '* Leave blank to hide that instalment. Enter 0 for cash price instalment.', 'codela-commerce-toolkit' ); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <button type="button" id="codela-add-bank" class="cdl-add-bank-btn">
                    + <?php esc_html_e( '+ Add New Bank', 'codela-commerce-toolkit' ); ?>
                </button>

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

<?php codela_enqueue_inline_script( 'codela-inline-script-29f67aa6bf', codela_capture_output( static function() { ?>(function(){
    function buildBankRow(slug) {
        var rates = '';
        for (var m = 2; m <= 24; m++) {
            rates +=
                '<div class="cdl-rate-cell">' +
                '<span>' + m + ' <?php echo esc_js( __( 'Instalments', 'codela-commerce-toolkit' ) ); ?></span>' +
                '<input type="text" name="banks[' + slug + '][rates][' + m + ']" placeholder="-">' +
                '</div>';
        }
        var div = document.createElement('div');
        div.className = 'cdl-bank-row is-open';
        div.innerHTML =
            '<div class="cdl-acc-head">' +
                '<div class="codela-switch cdl-bank-switch">' +
                    '<input type="checkbox" name="banks[' + slug + '][enabled]" value="1" checked class="bank-toggle-input">' +
                    '<span class="codela-slider"></span>' +
                '</div>' +
                '<input type="text" name="banks[' + slug + '][label]" placeholder="<?php echo esc_js( __( 'Bank / Card Name', 'codela-commerce-toolkit' ) ); ?>" class="cdl-bank-label" data-codela-stop-click>' +
                '<button type="button" class="cdl-btn-danger-light cdl-btn-compact del-bank-btn" data-codela-remove-closest=".cdl-bank-row" data-codela-confirm="<?php echo esc_js( __( 'Are you sure you want to delete this bank?', 'codela-commerce-toolkit' ) ); ?>"><?php echo esc_js( __( 'Delete', 'codela-commerce-toolkit' ) ); ?></button>' +
            '</div>' +
            '<div class="cdl-acc-body">' +
                '<div class="cdl-rate-grid">' + rates + '</div>' +
                '<p class="cdl-acc-note"><?php echo esc_js( __( '* Leave blank to hide that instalment. Enter 0 for cash price instalment.', 'codela-commerce-toolkit' ) ); ?></p>' +
            '</div>';
        return div;
    }

    // Banka Ekle
    document.getElementById('codela-add-bank')?.addEventListener('click', function(){
        var slug = 'bank_' + Date.now();
        var row  = buildBankRow(slug);
        var list = document.getElementById('codela-banks-list');
        list.appendChild(row);
        row.querySelector('.cdl-bank-label').focus();
    });

    // Akordiyonu aç/kapat
    document.addEventListener('click', function(e){
        var head = e.target.closest('.cdl-acc-head');
        if (!head) return;
        if (e.target.closest('.codela-switch, .cdl-btn-danger-light, .cdl-bank-label')) return;
        var row  = head.closest('.cdl-bank-row');
        var body = row.querySelector('.cdl-acc-body');
        row.classList.toggle('is-open');
        body.style.display = row.classList.contains('is-open') ? 'block' : 'none';
    });

    // Toggle switch → akordiyon durumunu güncelle
    document.addEventListener('change', function(e){
        if (!e.target.classList.contains('bank-toggle-input')) return;
        var row  = e.target.closest('.cdl-bank-row');
        var body = row.querySelector('.cdl-acc-body');
        if (e.target.checked) {
            row.classList.add('is-open');
            body.style.display = 'block';
        } else {
            row.classList.remove('is-open');
            body.style.display = 'none';
        }
    });
})();<?php } )  ); ?>
