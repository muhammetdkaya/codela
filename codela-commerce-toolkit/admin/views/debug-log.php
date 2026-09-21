<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
}

check_admin_referer( 'codela_debug_log_view' );

$codela_wp_log_path = WP_CONTENT_DIR . '/debug.log';
if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) {
    $codela_wp_log_path = WP_DEBUG_LOG;
} else {
    $codela_ini_path = ini_get( 'error_log' );
    if ( ! empty( $codela_ini_path ) && file_exists( $codela_ini_path ) ) {
        $codela_wp_log_path = $codela_ini_path;
    }
}

$codela_wp_filesystem = function_exists( 'codela_get_wp_filesystem' ) ? codela_get_wp_filesystem() : null;

$codela_cleared      = sanitize_key( wp_unslash( $_GET['cleared'] ?? '' ) );
$codela_log_exists   = $codela_wp_filesystem ? $codela_wp_filesystem->exists( $codela_wp_log_path ) : file_exists( $codela_wp_log_path );
$codela_log_size     = $codela_log_exists ? (int) filesize( $codela_wp_log_path ) : 0;
$codela_log_size_kb  = $codela_log_size > 0 ? round( $codela_log_size / 1024, 1 ) : 0;
$codela_is_too_large = $codela_log_size > 50 * 1024 * 1024;
$codela_log_lines    = [];

if ( $codela_log_exists && $codela_wp_filesystem && ! $codela_is_too_large ) {
    $codela_all_lines = preg_split(
        "/\r\n|\n|\r/",
        (string) $codela_wp_filesystem->get_contents( $codela_wp_log_path ),
        -1,
        PREG_SPLIT_NO_EMPTY
    );

    if ( is_array( $codela_all_lines ) ) {
        $codela_only_lines = array_values(
            array_filter(
                $codela_all_lines,
                static fn( $line ) => stripos( (string) $line, 'codela' ) !== false
            )
        );

        $codela_log_lines = array_values( array_reverse( array_slice( $codela_only_lines, -500 ) ) );
    }
}
?>

<?php if ( $codela_cleared ) : ?>
    <div class="cdl-toast cdl-toast--debug-log" role="status" aria-live="polite">
        <div class="cdl-toast__icon">
            <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
        </div>
        <div class="cdl-toast__body">
            <div class="cdl-toast__title"><?php esc_html_e( 'Debug lines cleared', 'codela-commerce-toolkit' ); ?></div>
            <div class="cdl-toast__sub"><?php esc_html_e( 'Codela debug lines cleared.', 'codela-commerce-toolkit' ); ?></div>
            <div class="cdl-toast__progress"><div class="cdl-toast__progress-bar"></div></div>
        </div>
        <button type="button" class="cdl-toast__close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>
    </div>
<?php endif; ?>

<div class="codela-card" style="overflow:hidden;">
    <div style="background:#020617; border-radius:var(--r-lg);">
        <div style="display:flex; align-items:center; justify-content:space-between; padding:10px 18px; border-bottom:1px solid #1e293b;">
            <span style="font-size:11px; font-family:monospace; color:#64748b;">
                debug.log
                <?php if ( $codela_log_size_kb > 0 ) : ?>
                    &bull; <?php echo esc_html( $codela_log_size_kb ); ?> KB
                <?php endif; ?>
                <?php if ( ! empty( $codela_log_lines ) ) : ?>
                    &bull; <?php echo esc_html( count( $codela_log_lines ) ); ?> <?php esc_html_e( 'Codela line', 'codela-commerce-toolkit' ); ?>
                <?php endif; ?>
            </span>

            <?php if ( $codela_log_exists && $codela_log_size > 0 ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'Codela lines in debug.log will be removed. Are you sure?', 'codela-commerce-toolkit' ); ?>" style="margin:0;">
                    <input type="hidden" name="action" value="codela_debug_clear_log">
                    <?php wp_nonce_field( 'codela_debug_action' ); ?>
                    <button type="submit" style="background:transparent; color:#f87171; border:1px solid rgba(248,113,113,0.3); padding:4px 10px; border-radius:6px; cursor:pointer; font-size:11px;">
                        <?php esc_html_e( 'Clear Codela Lines', 'codela-commerce-toolkit' ); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ( ! $codela_log_exists ) : ?>
            <div style="padding:48px; text-align:center; color:#475569;">
                <div style="font-size:32px; margin-bottom:10px;"><?php esc_html_e( 'Log', 'codela-commerce-toolkit' ); ?></div>
                <p style="font-size:13px; margin:0;"><?php esc_html_e( 'debug.log not found. Make sure WP_DEBUG_LOG is enabled in wp-config.php.', 'codela-commerce-toolkit' ); ?></p>
            </div>
        <?php elseif ( $codela_is_too_large ) : ?>
            <div style="padding:48px; text-align:center; color:#f87171;">
                <p style="font-size:13px; margin:0;"><?php
                /* translators: %s: log file size in megabytes. */
                printf( esc_html__( 'File too large (%s MB). Please download via FTP.', 'codela-commerce-toolkit' ), esc_html( round( $codela_log_size / 1048576, 1 ) ) );
                ?></p>
            </div>
        <?php elseif ( empty( $codela_log_lines ) ) : ?>
            <div style="padding:48px; text-align:center; color:#475569;">
                <div style="font-size:32px; margin-bottom:10px;"><?php esc_html_e( 'Log', 'codela-commerce-toolkit' ); ?></div>
                <p style="font-size:13px; margin:0;"><?php esc_html_e( 'No Codela entries were found in the log file.', 'codela-commerce-toolkit' ); ?></p>
            </div>
        <?php else : ?>
            <div style="max-height:600px; overflow-y:auto; padding:12px 0;">
                <?php foreach ( $codela_log_lines as $codela_index => $codela_line ) : ?>
                    <?php
                    $codela_line_color = '#94a3b8';
                    $codela_line_lower = strtolower( $codela_line );

                    if ( str_contains( $codela_line_lower, 'error' ) || str_contains( $codela_line_lower, 'fatal' ) ) {
                        $codela_line_color = '#f87171';
                    } elseif ( str_contains( $codela_line_lower, 'warning' ) || str_contains( $codela_line_lower, 'notice' ) ) {
                        $codela_line_color = '#fbbf24';
                    } elseif ( str_contains( $codela_line_lower, 'sent' ) || str_contains( $codela_line_lower, 'success' ) ) {
                        $codela_line_color = '#4ade80';
                    }

                    $codela_display_line = preg_replace(
                        '/(\[Codela [A-Za-z_-]+\])/i',
                        '<span style="color:#818cf8;font-weight:700;">$1</span>',
                        esc_html( $codela_line )
                    );
                    ?>
                    <div style="padding:3px 18px; font-family:monospace; font-size:11.5px; line-height:1.6; color:<?php echo esc_attr( $codela_line_color ); ?>; border-bottom:1px solid #0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?php echo esc_attr( $codela_line ); ?>">
                        <span style="color:#334155; margin-right:8px; font-size:10px; user-select:none;"><?php echo esc_html( sprintf( '%04d', $codela_index + 1 ) ); ?></span>
                        <?php echo wp_kses( $codela_display_line, [ 'span' => [ 'style' => true ] ] ); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
