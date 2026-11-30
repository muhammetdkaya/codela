<?php
defined( 'ABSPATH' ) || exit;

use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Store;
use Codela\Modules\CustomerAcquisition\Automation;
use Codela\Modules\CustomerAcquisition\Inbox;
use Codela\Modules\CustomerAcquisition\Targets;
use Codela\Modules\CustomerAcquisition\Connections;
use Codela\Modules\CustomerAcquisition\CostGuard;

if ( ! Module::available() ) { return; }
$identity = Module::identity();
$discovery = Automation::config();
$last_discovery = get_option( 'codela_growth_last_discovery', [] );
$sending = (bool) get_option( 'codela_growth_sending_enabled', 0 );
$polling = (bool) get_option( 'codela_growth_inbox_enabled', 0 );
$sender_overrides = Module::identity_overrides();
$notice = get_transient( 'codela_growth_notice_' . get_current_user_id() );
if ( is_array( $notice ) ) { delete_transient( 'codela_growth_notice_' . get_current_user_id() ); }
$post_url = admin_url( 'admin-post.php' );
$brain_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' );
$card_head = static function ( string $title, string $description, string $icon = 'settings' ): void { ?>
    <div class="codela-card-head"><div class="cdl-card-head-row">
        <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( $icon ) ); ?></span>
        <div class="cdl-card-head-text"><h3><?php echo esc_html( $title ); ?></h3><?php if ( $description !== '' ) : ?><span class="cdl-sub"><?php echo esc_html( $description ); ?></span><?php endif; ?></div>
    </div></div>
<?php };
$badge = static function ( bool $ready, string $yes = 'Hazır', string $no = 'Eksik' ): void { ?>
    <span class="cdl-badge <?php echo $ready ? 'cdl-badge-success' : 'cdl-badge-neutral'; ?>"><?php echo esc_html( $ready ? $yes : $no ); ?></span>
<?php };
$toggle = static function ( string $name, bool $enabled, string $title, string $description ): void { ?>
    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $title ); ?></strong><?php if ( $description !== '' ) : ?><span><?php echo esc_html( $description ); ?></span><?php endif; ?></div>
        <label class="codela-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" aria-label="<?php echo esc_attr( $title ); ?>" <?php checked( $enabled ); ?>><span class="codela-slider"></span></label>
    </div>
<?php };
$input = static function ( string $name, string $label, string $value = '', string $type = 'text', bool $required = false, string $placeholder = '' ): void { ?>
    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
        <input class="cdl-input" id="cdl-growth-<?php echo esc_attr( $name ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) { echo 'required'; } ?>>
    </div>
<?php };
$textarea = static function ( string $name, string $label, string $value = '', int $rows = 3, bool $required = false ): void { ?>
    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
        <textarea class="cdl-textarea" id="cdl-growth-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="<?php echo esc_attr( $rows ); ?>" <?php if ( $required ) { echo 'required'; } ?>><?php echo esc_textarea( $value ); ?></textarea>
    </div>
<?php };
$rows = static function ( string $name, string $label, string $value ): void {
    $items = array_values( array_filter( array_map( 'trim', preg_split( '/\\R/u', $value ) ?: [] ) ) );
    $items = array_merge( $items, [ '', '' ] );
    ?>
    <div class="cdl-field"><span class="cdl-label"><?php echo esc_html( $label ); ?></span>
        <?php foreach ( $items as $index => $item ) : ?>
        <input type="text" class="cdl-input" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $item ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . ( $index + 1 ) ); ?>" placeholder="<?php echo esc_attr( $item === '' ? 'Yeni ekle' : '' ); ?>">
        <?php endforeach; ?>
        <span class="cdl-hint">Silmek için ilgili satırı boşaltın. Yeni satır ekleyip kaydedebilirsiniz.</span>
    </div>
    <?php
};

$popup_open = static function ( string $id, string $title ): void { ?>
    <div id="cdl-growth-<?php echo esc_attr( $id ); ?>-modal" class="cdl-modal-overlay" data-cdl-shared-dialog aria-hidden="true" hidden>
        <div class="cdl-modal-card" role="dialog" aria-modal="true" aria-labelledby="cdl-growth-<?php echo esc_attr( $id ); ?>-title">
            <div class="cdl-modal-header"><div class="cdl-modal-title-group"><h3 id="cdl-growth-<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $title ); ?></h3></div><button type="button" class="cdl-modal-close" data-cdl-dialog-close aria-label="Kapat"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
            <div class="cdl-modal-body cdl-settings-form cdl-flex-col">
<?php };
$popup_close = static function (): void { echo '</div></div></div>'; };
$popup_row = static function ( string $id, string $title, string $description, string $icon = '' ): void { ?>
    <a href="#cdl-growth-<?php echo esc_attr( $id ); ?>-modal" class="cdl-list-item cdl-settings-popup-trigger" data-cdl-dialog-open="cdl-growth-<?php echo esc_attr( $id ); ?>-modal" aria-haspopup="dialog" aria-controls="cdl-growth-<?php echo esc_attr( $id ); ?>-modal">
        <span class="cdl-list-info"><strong><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $description ); ?></span></span>
        <span class="cdl-current-region-display" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>
    </a>
<?php };
$popup_done = static function (): void { echo '<button type="button" class="codela-btn" data-cdl-dialog-close>Tamam</button>'; };

?>
    <?php if ( is_array( $notice ) ) : ?><div class="codela-card"><div class="codela-card-body" role="status"><span class="cdl-badge <?php echo ! empty( $notice['error'] ) ? 'cdl-badge-error' : 'cdl-badge-success'; ?>"><?php echo ! empty( $notice['error'] ) ? 'Kontrol gerekli' : 'Tamamlandı'; ?></span><p class="cdl-sub"><?php echo esc_html( $notice['text'] ?? '' ); ?></p></div></div><?php endif; ?>

