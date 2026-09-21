<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view templates use local variables supplied in template scope.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This view only reads admin redirect flags; saving is handled by nonce-protected admin-post actions.

$module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'email' ) : null;
$raw    = $module ? $module->get_settings() : [];
$s      = array_merge( [
    'admin_email' => get_option( 'admin_email', '' ),
], is_array( $raw ) ? $raw : [] );

$test_nonce = wp_create_nonce( 'codela_email_test' );

// SMTP eklentisi kontrolü (performans dostu - sadece aktif eklenti listesine bakıyor)
$smtp_configured = false;
$smtp_plugin_name = '';
$active_plugins = (array) get_option( 'active_plugins', [] );
$smtp_plugins = [
    'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP',
    'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP',
    'post-smtp/postman-smtp.php' => 'Post SMTP',
    'fluent-smtp/fluent-smtp.php' => 'FluentSMTP',
    'smtp-mailer/main.php' => 'SMTP Mailer',
    'gmail-smtp/main.php' => 'Gmail SMTP',
];
foreach ( $smtp_plugins as $plugin_file => $plugin_name ) {
    if ( in_array( $plugin_file, $active_plugins, true ) ) {
        $smtp_configured = true;
        $smtp_plugin_name = $plugin_name;
        break;
    }
}
?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="email">
    <?php 
    $is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'email' ) : false;
    wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); 
    ?>

    <div id="cdl-submodule-settings-wrap" data-slug="email" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button type="button" class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="email"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <?php if ( $smtp_configured ) : ?>
        <div class="cdl-info-banner">
            <span class="cdl-info-icon">
                <?php echo wp_kses_post( codela_render_icon( 'bell-ring' ) ); ?>
            </span>
            <div class="cdl-info-text">
                <strong><?php esc_html_e( 'SMTP Configured', 'codela-commerce-toolkit' ); ?></strong>
                <span><?php /* translators: %s: active SMTP plugin name. */ printf( esc_html__( '%s plugin is active. Emails will be sent through this plugin.', 'codela-commerce-toolkit' ), '<strong>' . esc_html( $smtp_plugin_name ) . '</strong>' ); ?></span>
            </div>
        </div>
        <?php else : ?>
        <div class="cdl-info-banner">
            <span class="cdl-info-icon">
                <?php echo wp_kses_post( codela_render_icon( 'bell-ring' ) ); ?>
            </span>
            <div class="cdl-info-text">
                <strong><?php esc_html_e( 'SMTP Configuration May Be Needed', 'codela-commerce-toolkit' ); ?></strong>
                <span><?php esc_html_e( 'We recommend installing an SMTP plugin (WP Mail SMTP, FluentSMTP, etc.) for reliable email delivery.', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>
        <?php endif; ?>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'send' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Connection Test', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Verify your WordPress email infrastructure by sending a test email.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <label for="cdl-test-email" class="screen-reader-text"><?php esc_html_e( 'Test email address', 'codela-commerce-toolkit' ); ?></label>
                        <input type="email" id="cdl-test-email" placeholder="test@example.com" style="flex:1;">
                        <button type="button" id="cdl-test-btn" class="codela-btn"><?php esc_html_e( 'Send Test Email', 'codela-commerce-toolkit' ); ?></button>
                    </div>
                    <div id="cdl-test-result" class="cdl-list-item" hidden></div>
                </div>
            </div>
        </div>

    </div><div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-inline-script-9744297199', codela_capture_output( function() use ( $test_nonce ) { ?>(function(){
    var testBtn    = document.getElementById('cdl-test-btn');
    var testEmail  = document.getElementById('cdl-test-email');
    var testResult = document.getElementById('cdl-test-result');
    var ajaxUrl    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    var testNonce  = <?php echo wp_json_encode( $test_nonce ); ?>;
    var lblTest    = <?php echo wp_json_encode( __( 'Send Test Email', 'codela-commerce-toolkit' ) ); ?>;
    var lblSending = <?php echo wp_json_encode( __( 'Sending...', 'codela-commerce-toolkit' ) ); ?>;
    var lblConnErr = <?php echo wp_json_encode( __( '❌ Connection error.', 'codela-commerce-toolkit' ) ); ?>;

    testBtn.addEventListener('click', function(){
        var email = testEmail.value.trim();
        if ( ! email ) { testEmail.focus(); return; }

        testBtn.disabled = true;
        testBtn.textContent = lblSending;
        testResult.hidden = true;

        var fd = new FormData();
        fd.append('action', 'codela_email_test_message');
        fd.append('nonce', testNonce);
        fd.append('email', email);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(j){
                testResult.hidden = false;
                if ( j.success ) {
                    testResult.style.cssText = 'color:#15803d;background:#f0fdf4;border:1px solid #bbf7d0;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                } else {
                    testResult.style.cssText = 'color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                }
                testResult.textContent = j.data;
            })
            .catch(function(){
                testResult.hidden = false;
                testResult.style.cssText = 'color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                testResult.textContent = lblConnErr;
            })
            .finally(function(){
                testBtn.disabled = false;
                testBtn.textContent = lblTest;
            });
    });
})();<?php } )  ); ?>
