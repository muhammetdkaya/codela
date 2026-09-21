<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
/**
 * Settings > Güvenlik / Kimlik koruması.
 *
 * Server-renders the current state, then the setup wizard (a cdl-modal) drives
 * the identity/TCKN encryption key handoff through the AJAX endpoints in
 * \Codela\Identity\IdentitySetup. Default OFF; the wizard is the opt-in path.
 */

if ( ! class_exists( '\\Codela\\Identity\\IdentitySetup' ) ) {
    echo '<div class="codela-card cdl-security-unavailable">' . esc_html__( 'The identity module is not available.', 'codela-commerce-toolkit' ) . '</div>';
    return;
}

$snap  = \Codela\Identity\IdentitySetup::snapshot();
$nonce = wp_create_nonce( \Codela\Identity\IdentitySetup::NONCE_ACTION );

$id_active      = ! empty( $snap['active'] );
$id_forced      = ! empty( $snap['constant_forced'] );
$id_forced_on   = ! empty( $snap['constant_forced_on'] );
$id_healthy     = ! empty( $snap['healthy'] );
$id_keyring_rdy = ! empty( $snap['keyring_present'] ) && $id_healthy;
$id_fps         = is_array( $snap['fingerprints'] ?? null ) ? $snap['fingerprints'] : [];
$id_key_id      = (string) ( $snap['active_key_id'] ?? '' );
if ( 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $id_key_id ) ) {
    $id_key_id = '';
}
$id_fp          = '' !== $id_key_id && isset( $id_fps[ $id_key_id ] ) ? (string) $id_fps[ $id_key_id ] : '';
$id_setup_complete = ! empty( $snap['readiness']['recovery_drill'] ) && ! empty( $snap['readiness']['audit_integrity_key'] );
$pdf            = is_array( $snap['pdf'] ?? null ) ? $snap['pdf'] : [];
$pdf_fp         = (string) ( $pdf['fingerprint'] ?? '' );
$pdf_present    = ! empty( $pdf['present'] );
$pdf_backup_ack = ! empty( $snap['pdf_backup_ack'] );
$stats          = is_array( $snap['stats'] ?? null ) ? $snap['stats'] : [ 'identity_records' => 0, 'pdf_files' => 0 ];
$identity_backup_verified = ! empty( $snap['identity_backup_verified'] );

// 16-hex fingerprint grouped into 4s for the mono footer, e.g. "966c 3c63 ddf1 db03".
$fp_group = static function ( $fp ) {
    return trim( chunk_split( (string) preg_replace( '/[^a-f0-9]/', '', (string) $fp ), 4, ' ' ) );
};

?>
<div class="cdl-security-stack" data-codela-security data-nonce="<?php echo esc_attr( $nonce ); ?>" data-partial-identity-setup="<?php echo $id_keyring_rdy && ! $id_setup_complete ? '1' : '0'; ?>">
    <section id="cdl-identity-protection" class="codela-card cdl-security-card" aria-labelledby="cdl-security-status-title">
        <div class="codela-card-head cdl-security-card__head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></span>
                <div class="cdl-security-card__heading">
                    <h3 id="cdl-security-status-title"><?php esc_html_e( 'Security', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Review each protection below. Keep encryption-key backups offline and separate from site and database backups.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
            <span class="cdl-badge <?php echo esc_attr( $id_active ? 'cdl-badge-success' : 'cdl-badge-warning' ); ?>">
                <?php echo wp_kses_post( codela_render_icon( $id_active ? 'check' : 'alert-triangle' ) ); ?>
                <?php echo $id_active ? esc_html__( 'Active', 'codela-commerce-toolkit' ) : esc_html__( 'Inactive', 'codela-commerce-toolkit' ); ?>
            </span>
        </div>

        <div class="codela-card-body cdl-security-card__body">
            <div class="cdl-list-group cdl-security-list">
                <div class="cdl-list-item cdl-security-row">
                    <span class="cdl-security-row__icon"><?php echo wp_kses_post( codela_render_icon( 'lock' ) ); ?></span>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Identity numbers', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php
                            if ( $id_active ) {
                                $n = (int) ( $stats['identity_records'] ?? 0 );
                                /* translators: %s: number of encrypted identity records. */
                                printf( esc_html__( '%s TCKN / VKN records · last 4 digits shown in the panel', 'codela-commerce-toolkit' ), esc_html( number_format_i18n( $n ) ) );
                            } elseif ( $id_keyring_rdy ) {
                                esc_html_e( 'The key is in place but encryption is paused.', 'codela-commerce-toolkit' );
                            } else {
                                esc_html_e( 'Stored as plain text right now', 'codela-commerce-toolkit' );
                            }
                        ?></span>
                    </div>
                    <span class="cdl-badge <?php echo esc_attr( $id_active ? 'cdl-badge-success' : 'cdl-badge-warning' ); ?>">
                        <?php echo $id_active ? esc_html__( 'encrypted', 'codela-commerce-toolkit' ) : ( $id_keyring_rdy ? esc_html__( 'paused', 'codela-commerce-toolkit' ) : esc_html__( 'not encrypted', 'codela-commerce-toolkit' ) ); ?>
                    </span>
                </div>

                <div class="cdl-list-item cdl-security-row">
                    <span class="cdl-security-row__icon"><?php echo wp_kses_post( codela_render_icon( 'file' ) ); ?></span>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Contract files', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php
                            if ( $pdf_present ) {
                                $pn = (int) ( $stats['pdf_files'] ?? 0 );
                                /* translators: %s: number of encrypted contract PDF files. */
                                printf( esc_html__( '%s PDFs · only an authorized user can download', 'codela-commerce-toolkit' ), esc_html( number_format_i18n( $pn ) ) );
                            } else {
                                esc_html_e( 'No contract encryption key is configured.', 'codela-commerce-toolkit' );
                            }
                        ?></span>
                    </div>
                    <span class="cdl-badge <?php echo esc_attr( $pdf_present ? 'cdl-badge-success' : 'cdl-badge-neutral' ); ?>">
                        <?php echo $pdf_present ? esc_html__( 'encrypted', 'codela-commerce-toolkit' ) : esc_html__( 'Inactive', 'codela-commerce-toolkit' ); ?>
                    </span>
                </div>

                <div class="cdl-list-item cdl-security-row">
                    <span class="cdl-security-row__icon"><?php echo wp_kses_post( codela_render_icon( 'key' ) ); ?></span>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Identity-key recovery', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php
                            if ( $identity_backup_verified ) {
                                esc_html_e( 'Identity-key recovery has been verified. Keep the verified keyring backup protected, offline, and separate from site backups.', 'codela-commerce-toolkit' );
                            } elseif ( $id_active ) {
                                esc_html_e( 'Identity encryption is active, but key recovery has not been verified. Complete the recovery runbook before production use.', 'codela-commerce-toolkit' );
                            } else {
                                esc_html_e( 'Recovery is verified during setup before identity encryption can be activated.', 'codela-commerce-toolkit' );
                            }
                        ?></span>
                    </div>
                    <span class="cdl-badge <?php echo esc_attr( $identity_backup_verified ? 'cdl-badge-success' : 'cdl-badge-warning' ); ?>">
                        <?php echo wp_kses_post( codela_render_icon( $identity_backup_verified ? 'check' : 'alert-triangle' ) ); ?>
                        <?php echo $identity_backup_verified ? esc_html__( 'Verified', 'codela-commerce-toolkit' ) : esc_html__( 'Action required', 'codela-commerce-toolkit' ); ?>
                    </span>
                </div>
            </div>
        </div>
    </section>

    <section class="codela-card cdl-security-card" aria-labelledby="cdl-security-backups-title">
        <div class="codela-card-head cdl-security-card__head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'key' ) ); ?></span>
                <div class="cdl-security-card__heading">
                    <h3 id="cdl-security-backups-title"><?php esc_html_e( 'Key backups', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Keep encryption-key backups offline and separate from every site and database backup.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>

        <div class="codela-card-body cdl-security-card__body">
            <div class="cdl-list-group cdl-security-list">
                <div class="cdl-list-item cdl-security-backup-row">
                    <span class="cdl-security-row__icon"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></span>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Identity recovery backup', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php
                            echo '' !== $id_fp
                                ? esc_html__( 'The raw key is never shown again. Recovery: paste your backup, or read wp-config on the server.', 'codela-commerce-toolkit' )
                                : esc_html__( 'A key is generated on this server and the setup wizard guides you through it.', 'codela-commerce-toolkit' );
                        ?></span>
                        <?php if ( '' !== $id_fp ) : ?>
                            <span class="cdl-security-fingerprint">
                                <span><?php esc_html_e( 'Fingerprint', 'codela-commerce-toolkit' ); ?></span>
                                <code><?php echo esc_html( $fp_group( $id_fp ) ); ?></code>
                                <?php if ( '' !== $id_key_id ) : ?><small><?php echo esc_html( $id_key_id ); ?></small><?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ( $id_active && ! $id_setup_complete ) : ?>
                        <button type="button" class="codela-btn cdl-security-primary-action" data-cdl-id-setup><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?><span data-cdl-btn-label><?php esc_html_e( 'Complete setup', 'codela-commerce-toolkit' ); ?></span></button>
                    <?php elseif ( ! $id_active && ( ! $id_forced || $id_forced_on ) ) : ?>
                        <?php if ( $id_keyring_rdy && $id_setup_complete ) : ?>
                            <button type="button" class="codela-btn cdl-security-primary-action" data-cdl-id-activate><span data-cdl-btn-label><?php esc_html_e( 'Activate', 'codela-commerce-toolkit' ); ?></span></button>
                        <?php else : ?>
                            <button type="button" class="codela-btn cdl-security-primary-action" data-cdl-id-setup><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?><span data-cdl-btn-label><?php echo $id_keyring_rdy ? esc_html__( 'Complete setup', 'codela-commerce-toolkit' ) : esc_html__( 'Set up', 'codela-commerce-toolkit' ); ?></span></button>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="cdl-badge <?php echo esc_attr( $identity_backup_verified ? 'cdl-badge-success' : 'cdl-badge-warning' ); ?>">
                            <?php echo $identity_backup_verified ? esc_html__( 'Verified', 'codela-commerce-toolkit' ) : esc_html__( 'Action required', 'codela-commerce-toolkit' ); ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="cdl-list-item cdl-security-backup-row" data-cdl-pdf-backup-banner>
                    <span class="cdl-security-row__icon"><?php echo wp_kses_post( codela_render_icon( 'file' ) ); ?></span>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Contract PDF encryption key', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Contract PDFs use a separate key. Store its backup offline and separate from both the site backup and the identity keyring.', 'codela-commerce-toolkit' ); ?></span>
                        <?php if ( '' !== $pdf_fp ) : ?>
                            <span class="cdl-security-fingerprint">
                                <span><?php esc_html_e( 'Fingerprint', 'codela-commerce-toolkit' ); ?></span>
                                <code><?php echo esc_html( $fp_group( $pdf_fp ) ); ?></code>
                            </span>
                        <?php endif; ?>
                        <span class="cdl-security-download-feedback" data-cdl-pdf-backup-feedback aria-live="polite"><?php echo $pdf_backup_ack ? esc_html__( 'A backup export was previously generated.', 'codela-commerce-toolkit' ) : ''; ?></span>
                    </div>
                    <?php if ( $pdf_present ) : ?>
                        <button type="button" class="cdl-btn-secondary cdl-btn-compact cdl-security-backup-button" data-cdl-pdf-backup>
                            <?php echo wp_kses_post( codela_render_icon( 'download' ) ); ?>
                            <span data-cdl-btn-label><?php esc_html_e( 'Download PDF key backup', 'codela-commerce-toolkit' ); ?></span>
                        </button>
                    <?php else : ?>
                        <span class="cdl-badge cdl-badge-neutral"><?php esc_html_e( 'Inactive', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ( $id_active && ! $id_forced ) : ?>
                <div class="cdl-security-danger-row">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Turn off encryption', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Existing encrypted records remain readable; new invoice checkouts may be blocked while encryption is off.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <button type="button" class="cdl-btn-danger-light cdl-btn-compact" data-cdl-id-deactivate><?php esc_html_e( 'Turn off encryption', 'codela-commerce-toolkit' ); ?></button>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<div id="cdl-identity-wizard" class="cdl-modal-overlay cdl-security-modal" aria-hidden="true">
  <div class="cdl-modal-card cdl-security-modal__card" role="dialog" aria-modal="true" aria-labelledby="cdl-idw-title" aria-describedby="cdl-idw-description">
    <div class="cdl-modal-header cdl-modal-form-header cdl-security-modal__header">
      <div class="cdl-modal-title-group cdl-modal-form-title">
        <h3 id="cdl-idw-title"><?php esc_html_e( 'Set up identity encryption', 'codela-commerce-toolkit' ); ?></h3>
        <span class="cdl-sub" id="cdl-idw-description"><?php esc_html_e( 'Create, verify and safely store the keys used for customer identity data.', 'codela-commerce-toolkit' ); ?></span>
      </div>
      <div class="cdl-security-modal__header-actions">
        <span class="cdl-badge cdl-badge-neutral" data-cdl-idw-step role="status" aria-live="polite" aria-atomic="true"></span>
        <button type="button" class="cdl-modal-close" data-cdl-idw-x aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>"><?php echo wp_kses_post( codela_render_icon( 'x' ) ); ?></button>
      </div>
    </div>
    <div class="cdl-modal-body cdl-security-modal__body">
      <div class="cdl-security-stepper" aria-hidden="true">
        <span data-cdl-idw-segment="1"></span><span data-cdl-idw-segment="2"></span><span data-cdl-idw-segment="3"></span><span data-cdl-idw-segment="4"></span>
      </div>

      <div class="cdl-security-wizard-step" data-step="1">
        <div class="cdl-info-banner cdl-security-banner--warning">
          <span class="cdl-info-icon"><?php echo wp_kses_post( codela_render_icon( 'alert-triangle' ) ); ?></span>
          <span class="cdl-info-text"><strong><?php esc_html_e( 'Read before you enable', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'This encrypts customer identity numbers. If you lose the key, that data can never be opened again — the responsibility is yours.', 'codela-commerce-toolkit' ); ?></span></span>
        </div>
        <?php if ( $id_keyring_rdy && ! $id_setup_complete ) : ?>
          <p class="cdl-security-copy"><?php esc_html_e( 'A keyring is already active on this site, but audit and recovery setup is incomplete. Select your existing offline keyring backup; its fingerprint must match before setup can continue.', 'codela-commerce-toolkit' ); ?></p>
          <label class="cdl-security-file-picker">
            <input type="file" accept=".json,.txt,application/json,text/plain" data-cdl-idw-existing-file />
            <span class="cdl-security-file-picker__icon"><?php echo wp_kses_post( codela_render_icon( 'upload' ) ); ?></span>
            <span class="cdl-security-file-picker__text"><strong><?php esc_html_e( 'Select the existing offline keyring backup', 'codela-commerce-toolkit' ); ?></strong><span data-cdl-idw-existing-name><?php esc_html_e( 'JSON or TXT file', 'codela-commerce-toolkit' ); ?></span></span>
          </label>
        <?php endif; ?>
        <button type="button" class="codela-btn cdl-security-modal__primary" data-cdl-idw-start><span data-cdl-btn-label><?php esc_html_e( 'Start setup', 'codela-commerce-toolkit' ); ?></span></button>
      </div>

      <div class="cdl-security-wizard-step" data-step="2" hidden>
        <p class="cdl-security-copy"><?php esc_html_e( 'A keyring and an independent audit-integrity key were generated. Download the recovery backup, then select that same file again to prove it can be restored.', 'codela-commerce-toolkit' ); ?></p>
        <div class="cdl-security-meta-panel">
          <span><?php esc_html_e( 'Fingerprint', 'codela-commerce-toolkit' ); ?></span>
          <code data-cdl-idw-fp>…</code>
          <small><?php esc_html_e( 'The file contains both secrets required for identity encryption and audit integrity. Protect it like a password.', 'codela-commerce-toolkit' ); ?></small>
        </div>
        <div class="cdl-security-wizard-task">
          <span class="cdl-security-wizard-task__number">1</span>
          <div class="cdl-list-info"><strong><?php esc_html_e( 'Download backup', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Save the recovery file somewhere offline before continuing.', 'codela-commerce-toolkit' ); ?></span></div>
          <button type="button" class="cdl-btn-secondary cdl-btn-compact" data-cdl-idw-download><?php echo wp_kses_post( codela_render_icon( 'download' ) ); ?><span data-cdl-btn-label><?php esc_html_e( 'Download backup', 'codela-commerce-toolkit' ); ?></span></button>
        </div>
        <div class="cdl-security-wizard-task cdl-security-wizard-task--file">
          <span class="cdl-security-wizard-task__number">2</span>
          <label class="cdl-security-file-picker">
            <input type="file" accept=".json,application/json,text/plain" data-cdl-idw-backup-file />
            <span class="cdl-security-file-picker__icon"><?php echo wp_kses_post( codela_render_icon( 'upload' ) ); ?></span>
            <span class="cdl-security-file-picker__text"><strong><?php esc_html_e( 'Select the backup you just downloaded', 'codela-commerce-toolkit' ); ?></strong><span data-cdl-idw-backup-name><?php esc_html_e( 'JSON recovery file', 'codela-commerce-toolkit' ); ?></span></span>
          </label>
        </div>
        <div data-cdl-idw-restore-message class="cdl-security-live-region" aria-live="polite"></div>
        <button type="button" class="codela-btn cdl-security-modal__primary" data-cdl-idw-next2 disabled><span data-cdl-btn-label><?php esc_html_e( 'Verify backup and continue', 'codela-commerce-toolkit' ); ?></span></button>
        <p class="cdl-security-lock-hint" data-cdl-idw-lockhint><?php esc_html_e( 'Download and re-select the recovery backup to continue.', 'codela-commerce-toolkit' ); ?></p>
      </div>

      <div class="cdl-security-wizard-step" data-step="3" hidden>
        <p class="cdl-security-copy"><?php esc_html_e( 'Recovery was verified. We can add the complete configuration block to wp-config.php for you. If the file cannot be written, copy the block below and add it manually.', 'codela-commerce-toolkit' ); ?></p>
        <p class="cdl-security-note"><?php esc_html_e( 'Activation still checks that the identity audit table and audit storage are healthy.', 'codela-commerce-toolkit' ); ?></p>
        <div data-cdl-idw-verifybox class="cdl-security-live-region" aria-live="polite"></div>
        <button type="button" class="codela-btn cdl-security-modal__primary" data-cdl-idw-auto><span data-cdl-btn-label><?php esc_html_e( 'Add to wp-config automatically and activate', 'codela-commerce-toolkit' ); ?></span></button>
        <details class="cdl-security-manual-setup">
          <summary><?php esc_html_e( 'or add it manually', 'codela-commerce-toolkit' ); ?></summary>
          <code class="cdl-security-config-block" data-cdl-idw-define2>…</code>
          <div class="cdl-security-manual-actions">
            <button type="button" class="cdl-btn-secondary cdl-btn-compact" data-cdl-idw-copy><?php echo wp_kses_post( codela_render_icon( 'clipboard' ) ); ?><span data-cdl-btn-label><?php esc_html_e( 'Copy configuration block', 'codela-commerce-toolkit' ); ?></span></button>
            <button type="button" class="cdl-btn-secondary cdl-btn-compact" data-cdl-idw-verify><?php echo wp_kses_post( codela_render_icon( 'check' ) ); ?><span data-cdl-btn-label><?php esc_html_e( 'I added it manually — verify and activate', 'codela-commerce-toolkit' ); ?></span></button>
          </div>
        </details>
      </div>

      <div class="cdl-security-wizard-step" data-step="4" hidden>
        <div class="cdl-info-banner cdl-security-banner--success">
          <span class="cdl-info-icon"><?php echo wp_kses_post( codela_render_icon( 'check' ) ); ?></span>
          <span class="cdl-info-text"><strong><?php esc_html_e( 'Encryption active', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'New orders now have their identity numbers encrypted.', 'codela-commerce-toolkit' ); ?></span></span>
        </div>
        <div class="cdl-security-meta-panel">
          <span><?php esc_html_e( 'Active key', 'codela-commerce-toolkit' ); ?></span>
          <code data-cdl-idw-fp2>…</code>
          <small><?php esc_html_e( 'The raw key is never shown again. Recovery: paste your backup, or read wp-config on the server.', 'codela-commerce-toolkit' ); ?></small>
        </div>
        <button type="button" class="codela-btn cdl-security-modal__primary" data-cdl-idw-done><span data-cdl-btn-label><?php esc_html_e( 'Done', 'codela-commerce-toolkit' ); ?></span></button>
      </div>
    </div>
  </div>
</div>

<?php
codela_enqueue_inline_script( 'codela-identity-wizard', codela_capture_output( static function () { ?>
(function(){
  var root=document.querySelector('[data-codela-security]'); if(!root) return;
  var nonce=root.getAttribute('data-nonce');
	var modal=document.getElementById('cdl-identity-wizard');
  var ajaxurl=(window.ajaxurl)||'/wp-admin/admin-ajax.php';
	var partialSetup=root.getAttribute('data-partial-identity-setup')==='1';
	var locked=false, dl=false, generatedBackupJson='', verifiedBackupJson='', generationToken='', writeToken='', configBlock='', generatedFingerprint='', lastTrigger=null;

	function post(action, extra){
    var fd=new FormData(); fd.append('action',action); fd.append('nonce',nonce);
    if(extra){for(var k in extra){fd.append(k,extra[k]);}}
	return fetch(ajaxurl,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Cache-Control':'no-store'},body:fd}).then(function(r){
	  return r.json().catch(function(){throw new Error('invalid_response');});
	});
  }
  var READINESS_LABELS=<?php echo wp_json_encode( [
      'vault'               => __( 'verified IdentityVault keyring and cryptography', 'codela-commerce-toolkit' ),
      'recovery_drill'      => __( 'documented offline recovery drill', 'codela-commerce-toolkit' ),
      'audit_integrity_key' => __( 'external audit-integrity key', 'codela-commerce-toolkit' ),
      'audit_table'         => __( 'identity audit table', 'codela-commerce-toolkit' ),
      'audit_storage'       => __( 'healthy identity audit storage', 'codela-commerce-toolkit' ),
  ] ); ?>;
  var DONE_TEXT=<?php echo wp_json_encode( __( 'Done', 'codela-commerce-toolkit' ) ); ?>;
  var MISSING_PREFIX=<?php echo wp_json_encode( __( 'Missing safeguards:', 'codela-commerce-toolkit' ) ); ?>;
  var ERROR_TEXT=<?php echo wp_json_encode( __( 'An unexpected error occurred. Please try again.', 'codela-commerce-toolkit' ) ); ?>;
  function responseMessage(res,fallback){
    var data=res&&res.data; var msg=(data&&data.message)||fallback||ERROR_TEXT;
    var missing=data&&Array.isArray(data.missing)?data.missing:[];
    if(missing.length){ msg+=' '+MISSING_PREFIX+' '+missing.map(function(k){return READINESS_LABELS[k]||k;}).join(', ')+'.'; }
    return msg;
  }
  var STEP_WORD=<?php echo wp_json_encode( __( 'Step', 'codela-commerce-toolkit' ) ); ?>;
  function setButtonLabel(button,text){
    if(!button)return;
    var label=button.querySelector('[data-cdl-btn-label]');
    if(label){label.textContent=text;}else{button.textContent=text;}
  }
  function setBusy(button,busy){
    if(!button)return;
    button.disabled=!!busy;
    if(busy){button.setAttribute('aria-busy','true');}else{button.removeAttribute('aria-busy');}
  }
  function focusCurrentStep(){
    window.setTimeout(function(){
      var current=modal.querySelector('[data-step]:not([hidden])');
      var target=current&&current.querySelector('button:not([disabled]), input:not([disabled]), summary, [href], [tabindex]:not([tabindex="-1"])');
      if(target)target.focus();
    },0);
  }
  function step(n,moveFocus){
    modal.querySelectorAll('[data-step]').forEach(function(el){el.hidden=el.getAttribute('data-step')!==String(n);});
    modal.querySelectorAll('[data-cdl-idw-segment]').forEach(function(el){
      var index=parseInt(el.getAttribute('data-cdl-idw-segment'),10)||0;
      el.classList.toggle('is-complete',index<n);
      el.classList.toggle('is-current',index===n);
    });
    locked=(n>=2 && n<=3);
    var st=modal.querySelector('[data-cdl-idw-step]'); if(st) st.textContent=STEP_WORD+' '+n+' / 4';
    if(moveFocus!==false&&modal.classList.contains('is-open'))focusCurrentStep();
  }
  function showModal(){
    modal.style.display='flex'; modal.style.opacity='1'; modal.style.pointerEvents='auto'; modal.classList.add('is-open'); modal.setAttribute('aria-hidden','false');
    window.setTimeout(function(){var target=modal.querySelector('[data-step]:not([hidden]) button:not([disabled]), [data-step]:not([hidden]) input:not([disabled])');if(target)target.focus();},0);
  }
  function hideModal(){
    modal.style.display='none'; modal.style.opacity='0'; modal.style.pointerEvents='none'; modal.classList.remove('is-open'); modal.setAttribute('aria-hidden','true');
    if(lastTrigger&&document.contains(lastTrigger)){lastTrigger.focus();} lastTrigger=null;
  }
	function open(trigger){
	  lastTrigger=trigger||document.activeElement;
	  dl=false; generatedBackupJson=''; verifiedBackupJson=''; generationToken=''; writeToken=''; configBlock=''; generatedFingerprint='';
	  var file=modal.querySelector('[data-cdl-idw-backup-file]'); if(file) file.value='';
	  var existingFile=modal.querySelector('[data-cdl-idw-existing-file]'); if(existingFile) existingFile.value='';
	  var restore=modal.querySelector('[data-cdl-idw-restore-message]'); if(restore) restore.textContent='';
	  var fp=modal.querySelector('[data-cdl-idw-fp]'); if(fp) fp.textContent='…';
	  var block=modal.querySelector('[data-cdl-idw-define2]'); if(block) block.textContent='…';
	  var verify=modal.querySelector('[data-cdl-idw-verifybox]'); if(verify) verify.textContent='';
	  var manual=modal.querySelector('.cdl-security-manual-setup'); if(manual) manual.open=false;
	  var doneBtn=modal.querySelector('[data-cdl-idw-done]'); if(doneBtn){setBusy(doneBtn,false);setButtonLabel(doneBtn,DONE_TEXT);}
	  var existingName=modal.querySelector('[data-cdl-idw-existing-name]'); if(existingName) existingName.textContent=<?php echo wp_json_encode( __( 'JSON or TXT file', 'codela-commerce-toolkit' ) ); ?>;
	  var backupName=modal.querySelector('[data-cdl-idw-backup-name]'); if(backupName) backupName.textContent=<?php echo wp_json_encode( __( 'JSON recovery file', 'codela-commerce-toolkit' ) ); ?>;
	  setButtonLabel(modal.querySelector('[data-cdl-idw-download]'),<?php echo wp_json_encode( __( 'Download backup', 'codela-commerce-toolkit' ) ); ?>);
	  setButtonLabel(modal.querySelector('[data-cdl-idw-copy]'),<?php echo wp_json_encode( __( 'Copy configuration block', 'codela-commerce-toolkit' ) ); ?>);
	  refresh2();
	  refreshStart();
	  step(1,false); showModal();
	}
  function close(force){ if(locked && !force) return; if(locked && force){ if(!window.confirm(<?php echo wp_json_encode( __( 'Setup is not finished. Your current encryption state will not change. Leave anyway?', 'codela-commerce-toolkit' ) ); ?>)) return; } hideModal(); }
	function download(name,text,type){ var b=new Blob([text],{type:type||'text/plain'}); var u=URL.createObjectURL(b); var a=document.createElement('a'); a.href=u; a.download=name; document.body.appendChild(a); a.click(); a.remove(); setTimeout(function(){URL.revokeObjectURL(u);},1500); }

  modal.addEventListener('click',function(e){ if(e.target===modal) close(true); });
  document.addEventListener('keydown',function(e){
    if(modal.style.display==='none')return;
    if(e.key==='Escape'){close(true);return;}
    if(e.key!=='Tab')return;
    var focusable=Array.prototype.slice.call(modal.querySelectorAll('button:not([disabled]):not([style*="visibility: hidden"]), input:not([disabled]), summary, [href], [tabindex]:not([tabindex="-1"])')).filter(function(el){return !el.closest('[hidden]')&&el.offsetParent!==null;});
    if(!focusable.length)return;
    var first=focusable[0],last=focusable[focusable.length-1];
    if(focusable.indexOf(document.activeElement)===-1){e.preventDefault();(e.shiftKey?last:first).focus();}
    else if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}
    else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}
  });
  var xb=modal.querySelector('[data-cdl-idw-x]'); if(xb) xb.addEventListener('click',function(){close(true);});

  root.querySelectorAll('[data-cdl-id-setup]').forEach(function(el){ el.addEventListener('click',function(){open(this);}); });
	var startBtn=modal.querySelector('[data-cdl-idw-start]');
	var existingFile=modal.querySelector('[data-cdl-idw-existing-file]');
	function refreshStart(){ var ok=!partialSetup||(existingFile&&existingFile.files&&existingFile.files.length===1); if(startBtn){startBtn.disabled=!ok;} }
	if(existingFile) existingFile.addEventListener('change',function(){var name=modal.querySelector('[data-cdl-idw-existing-name]');if(name&&this.files&&this.files[0])name.textContent=this.files[0].name;refreshStart();});
  var activateBtn=root.querySelector('[data-cdl-id-activate]'); if(activateBtn) activateBtn.addEventListener('click',function(){
    var b=this; setBusy(b,true); setButtonLabel(b,'…');
    post('codela_identity_activate').then(function(res){
      if(!res||!res.success){ setBusy(b,false); setButtonLabel(b,<?php echo wp_json_encode( __( 'Activate', 'codela-commerce-toolkit' ) ); ?>); alert(responseMessage(res,ERROR_TEXT)); return; }
      location.reload();
    }).catch(function(){setBusy(b,false);setButtonLabel(b,<?php echo wp_json_encode( __( 'Activate', 'codela-commerce-toolkit' ) ); ?>);alert(ERROR_TEXT);});
  });
  var deact=root.querySelector('[data-cdl-id-deactivate]'); if(deact) deact.addEventListener('click',function(){
    if(!window.confirm(<?php echo wp_json_encode( __( 'Turn off encrypted new writes? Existing encrypted records stay readable, but if identity-number collection is enabled, invoice checkout may be blocked until encryption is turned on again.', 'codela-commerce-toolkit' ) ); ?>)) return;
    var b=this;setBusy(b,true);
    post('codela_identity_deactivate').then(function(res){if(!res||!res.success){setBusy(b,false);alert(responseMessage(res,ERROR_TEXT));return;}location.reload();}).catch(function(){setBusy(b,false);alert(ERROR_TEXT);});
  });
  var DONE_MSG=<?php echo wp_json_encode( __( 'Key backup export generated. If your browser did not save it, try again.', 'codela-commerce-toolkit' ) ); ?>;
  root.querySelectorAll('[data-cdl-pdf-backup]').forEach(function(btn){ btn.addEventListener('click',function(){
    var b=this; setBusy(b,true);
    post('codela_private_pdf_key_export').then(function(res){
      if(!res||!res.success){throw new Error((res&&res.data&&res.data.message)||ERROR_TEXT);}
      var d=res.data;
      download('CODELA-CONTRACT-PDF-KEY-BACKUP.txt','Contract-PDF at-rest key. Store OFFLINE, separate from any site backup.\nFingerprint: '+d.fingerprint+'\n\n'+d.base64+'\n\nwp-config (optional pin):\n'+d.define_line+'\n');
      var feedback=root.querySelector('[data-cdl-pdf-backup-feedback]');if(feedback)feedback.textContent=DONE_MSG;
    }).catch(function(error){alert(error&&error.message&&error.message!=='invalid_response'?error.message:ERROR_TEXT);}).then(function(){setBusy(b,false);});
  }); });

	startBtn.addEventListener('click',function(){
    var b=this; setBusy(b,true); setButtonLabel(b,'…');
	var source=partialSetup&&existingFile&&existingFile.files[0]?readBackupFile(existingFile.files[0]):Promise.resolve('');
	source.then(function(existingText){return post('codela_identity_generate',partialSetup?{existing_backup:existingText}:{});}).then(function(res){
      setBusy(b,false); setButtonLabel(b,<?php echo wp_json_encode( __( 'Start setup', 'codela-commerce-toolkit' ) ); ?>);
      if(!res||!res.success){throw new Error((res&&res.data&&res.data.message)||ERROR_TEXT);}
	  generatedBackupJson=res.data.backup_json||''; generationToken=res.data.generation_token||''; generatedFingerprint=res.data.fingerprint||'';
	  modal.querySelector('[data-cdl-idw-fp]').textContent=generatedFingerprint;
	  refresh2();
      step(2);
	}).catch(function(error){ setBusy(b,false); setButtonLabel(b,<?php echo wp_json_encode( __( 'Start setup', 'codela-commerce-toolkit' ) ); ?>); alert(error&&error.message&&error.message!=='invalid_response'?error.message:<?php echo wp_json_encode( __( 'The existing keyring backup file could not be read.', 'codela-commerce-toolkit' ) ); ?>); });
  });

	var backupFile=modal.querySelector('[data-cdl-idw-backup-file]');
	var restoreMessage=modal.querySelector('[data-cdl-idw-restore-message]');
  var next2=modal.querySelector('[data-cdl-idw-next2]');
	function refresh2(){ var ok=dl&&backupFile&&backupFile.files&&backupFile.files.length===1&&generationToken; next2.disabled=!ok; modal.querySelector('[data-cdl-idw-lockhint]').hidden=ok; }
	backupFile.addEventListener('change',function(){var name=modal.querySelector('[data-cdl-idw-backup-name]');if(name&&this.files&&this.files[0])name.textContent=this.files[0].name;refresh2();});
	function readBackupFile(file){
	  if(file&&typeof file.text==='function') return file.text();
	  return new Promise(function(resolve,reject){ var reader=new FileReader(); reader.onload=function(){resolve(String(reader.result||''));}; reader.onerror=reject; reader.readAsText(file); });
	}
  modal.querySelector('[data-cdl-idw-download]').addEventListener('click',function(){
	  download('CODELA-IDENTITY-RECOVERY-BACKUP.json',generatedBackupJson,'application/json');
    dl=true; setButtonLabel(this,<?php echo wp_json_encode( __( 'Backup downloaded', 'codela-commerce-toolkit' ) ); ?>); refresh2();
  });
	next2.addEventListener('click',function(){
	  if(next2.disabled||!backupFile.files[0])return;
	  next2.disabled=true; restoreMessage.innerHTML=msgInfo(<?php echo wp_json_encode( __( 'Reading and testing the recovery backup…', 'codela-commerce-toolkit' ) ); ?>);
	  readBackupFile(backupFile.files[0]).then(function(text){
		return post('codela_identity_verify_backup',{backup:text,generation_token:generationToken}).then(function(res){return {res:res,text:text};});
	  }).then(function(result){
		var res=result.res;
		if(!res||!res.success||res.data.fingerprint!==generatedFingerprint){
		  throw new Error(responseMessage(res,<?php echo wp_json_encode( __( 'The selected recovery backup could not be verified.', 'codela-commerce-toolkit' ) ); ?>));
		}
		verifiedBackupJson=result.text; writeToken=res.data.write_token||''; configBlock=res.data.config_block||'';
		modal.querySelector('[data-cdl-idw-define2]').textContent=configBlock;
		restoreMessage.innerHTML=msgInfo(<?php echo wp_json_encode( __( 'Recovery backup verified.', 'codela-commerce-toolkit' ) ); ?>);
		step(3);
	  }).catch(function(error){
		next2.disabled=false;
		var fallback=error&&error.message==='invalid_response'?ERROR_TEXT:<?php echo wp_json_encode( __( 'The recovery backup file could not be read.', 'codela-commerce-toolkit' ) ); ?>;
		restoreMessage.innerHTML=msgErr(error&&error.message&&error.message!=='invalid_response'?error.message:fallback);
	  });
	});

  var COPY_LABEL=<?php echo wp_json_encode( __( 'Copy configuration block', 'codela-commerce-toolkit' ) ); ?>;
  var COPY_FAILED=<?php echo wp_json_encode( __( 'Automatic copy failed. The configuration block is selected; press Ctrl+C to copy it.', 'codela-commerce-toolkit' ) ); ?>;
  function selectConfigurationBlock(){
    var block=modal.querySelector('[data-cdl-idw-define2]');
    if(!block||!window.getSelection||!document.createRange)return false;
    var range=document.createRange();range.selectNodeContents(block);
    var selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);
    return true;
  }
  function writeClipboard(text){
    if(!window.isSecureContext||!navigator.clipboard||typeof navigator.clipboard.writeText!=='function')return Promise.reject(new Error('clipboard_unavailable'));
    try{return Promise.resolve(navigator.clipboard.writeText(text));}catch(error){return Promise.reject(error);}
  }
  modal.querySelector('[data-cdl-idw-copy]').addEventListener('click',function(){
	var b=this;setBusy(b,true);
    writeClipboard(configBlock).then(function(){
      setButtonLabel(b,<?php echo wp_json_encode( __( 'Copied', 'codela-commerce-toolkit' ) ); ?>);
      window.setTimeout(function(){setButtonLabel(b,COPY_LABEL);},1600);
    }).catch(function(){
      selectConfigurationBlock();setButtonLabel(b,COPY_LABEL);verifyBox.innerHTML=msgErr(COPY_FAILED);
    }).then(function(){setBusy(b,false);});
  });
  var verifyBox=modal.querySelector('[data-cdl-idw-verifybox]');
  function escapeHtml(t){var node=document.createElement('span');node.textContent=String(t||'');return node.innerHTML;}
  function msgInfo(t){ return '<div class="cdl-security-inline-message is-info">'+escapeHtml(t)+'</div>'; }
  function msgErr(t){ return '<div class="cdl-security-inline-message is-error" role="alert">'+escapeHtml(t)+'</div>'; }
  function finishActivate(res){
    if(!res||!res.success){ verifyBox.innerHTML=msgErr(responseMessage(res,ERROR_TEXT)); return; }
    var fps=res.data.fingerprints||{},activeId=res.data.active_key_id||'',fp=(activeId&&fps[activeId])?String(fps[activeId]):'';
    modal.querySelector('[data-cdl-idw-fp2]').textContent=fp||'—'; locked=false; step(4);
  }
	var MANUAL_HINT=<?php echo wp_json_encode( __( 'Copy the configuration block above, add it to wp-config.php, then use “I added it manually”.', 'codela-commerce-toolkit' ) ); ?>;

  modal.querySelector('[data-cdl-idw-auto]').addEventListener('click',function(){
    var btn=this; setBusy(btn,true); verifyBox.innerHTML=msgInfo(<?php echo wp_json_encode( __( 'Writing to wp-config…', 'codela-commerce-toolkit' ) ); ?>);
	post('codela_identity_write_wpconfig',{backup:verifiedBackupJson,write_token:writeToken}).then(function(res){
	  if(!res||!res.success){ if(res&&res.data&&res.data.write_token){writeToken=res.data.write_token;} setBusy(btn,false); verifyBox.innerHTML=msgErr(((res&&res.data&&res.data.message)||ERROR_TEXT)+' '+MANUAL_HINT); return; }
      verifyBox.innerHTML=msgInfo(<?php echo wp_json_encode( __( 'Added. Activating…', 'codela-commerce-toolkit' ) ); ?>);
      post('codela_identity_activate').then(function(r2){
        setBusy(btn,false);
        if(!(r2&&r2.success)){ verifyBox.innerHTML=msgErr(responseMessage(r2,<?php echo wp_json_encode( __( 'Added, but not verified yet.', 'codela-commerce-toolkit' ) ); ?>)+' '+<?php echo wp_json_encode( __( 'It can take a moment to take effect — use “I added it manually” to re-check.', 'codela-commerce-toolkit' ) ); ?>); return; }
        finishActivate(r2);
      }).catch(function(){setBusy(btn,false);verifyBox.innerHTML=msgErr(ERROR_TEXT);});
    }).catch(function(){setBusy(btn,false);verifyBox.innerHTML=msgErr(ERROR_TEXT);});
  });

  modal.querySelector('[data-cdl-idw-verify]').addEventListener('click',function(){
    var btn=this; setBusy(btn,true); verifyBox.innerHTML=msgInfo(<?php echo wp_json_encode( __( 'Checking…', 'codela-commerce-toolkit' ) ); ?>);
    post('codela_identity_activate').then(function(res){ setBusy(btn,false); finishActivate(res); }).catch(function(){setBusy(btn,false);verifyBox.innerHTML=msgErr(ERROR_TEXT);});
  });
  modal.querySelector('[data-cdl-idw-done]').addEventListener('click',function(){ setBusy(this,true);setButtonLabel(this,'…');location.reload(); });
})();
<?php } ) ); ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
