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
        <div class="cdl-card-head-text"><h3><?php echo esc_html( $title ); ?></h3><span class="cdl-sub"><?php echo esc_html( $description ); ?></span></div>
    </div></div>
<?php };
$badge = static function ( bool $ready, string $yes = 'Hazır', string $no = 'Eksik' ): void { ?>
    <span class="cdl-badge <?php echo $ready ? 'cdl-badge-success' : 'cdl-badge-neutral'; ?>"><?php echo esc_html( $ready ? $yes : $no ); ?></span>
<?php };
$toggle = static function ( string $name, bool $enabled, string $title, string $description ): void { ?>
    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $description ); ?></span></div>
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
codela_enqueue_inline_style( 'codela-acquisition-settings', '
.cdl-acquisition{min-width:0;display:grid;gap:12px}
.cdl-acquisition .codela-card{margin-bottom:0}
.cdl-acquisition .cdl-acq-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.cdl-acquisition .cdl-acq-actions form{margin:0}
.cdl-acquisition .cdl-acq-pre{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.6}
.cdl-acquisition .cdl-acq-detail>summary{cursor:pointer;list-style:none;padding:16px 20px;display:flex;gap:12px;align-items:center;justify-content:space-between}
.cdl-acquisition .cdl-acq-detail>summary::-webkit-details-marker{display:none}
.cdl-acquisition .cdl-acq-detail>summary::after{content:"";width:7px;height:7px;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);flex:0 0 7px;opacity:.65;margin-right:3px}
.cdl-acquisition .cdl-acq-detail[open]>summary::after{transform:rotate(225deg)}
.cdl-acquisition .cdl-acq-detail>summary:focus-visible{outline:2px solid var(--accent);outline-offset:-3px}
.cdl-acquisition .cdl-acq-detail>summary>.cdl-acq-summary{flex:1;display:grid;gap:4px}
.cdl-acquisition .cdl-acq-detail>summary>.cdl-badge{flex:0 0 auto;max-width:42%}
.cdl-acquisition .cdl-acq-detail>summary>span:first-child{min-width:0;overflow-wrap:anywhere}
.cdl-acquisition .cdl-acq-detail[open]>summary{border-bottom:1px solid var(--glass-border)}
.cdl-acquisition .cdl-acq-detail+.cdl-acq-detail{border-top:1px solid var(--glass-border)}
.cdl-acquisition .cdl-acq-detail .cdl-badge{white-space:normal;text-align:right}
.cdl-acquisition .cdl-acq-status{overflow-wrap:anywhere}
.cdl-acquisition .cdl-acq-form{display:grid;gap:16px;min-width:0}
.cdl-acquisition .cdl-acq-form p{margin:0}
.cdl-acquisition .cdl-acq-form .cdl-field{min-width:0}
.cdl-acquisition .cdl-acq-form :is(input,select,textarea){box-sizing:border-box;max-width:100%}
.cdl-acquisition .cdl-acq-form textarea{min-height:84px}
.cdl-acquisition .cdl-acq-actions .cdl-btn-secondary{justify-content:center;min-height:44px}
@media(max-width:640px){.cdl-acquisition .cdl-acq-actions>form{flex:1 1 100%}.cdl-acquisition .cdl-acq-actions>form>button{width:100%}.cdl-acquisition .cdl-acq-form :is(input,select,textarea){font-size:16px}}
.cdl-acquisition .cdl-acq-services{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;padding:16px 20px}
.cdl-acquisition .cdl-acq-services label{display:flex;align-items:center;gap:8px;min-height:44px;min-width:0}
.cdl-acquisition .cdl-acq-services input{flex-shrink:0}
.cdl-acquisition .codela-save-bar{margin:0;padding:16px 20px}
.cdl-acquisition [hidden]{display:none!important}
@media(max-width:640px){.cdl-acquisition .cdl-grid-2{grid-template-columns:minmax(0,1fr)}.cdl-acquisition .cdl-acq-detail>summary{padding:14px 12px}}
' );
?>
    <?php if ( is_array( $notice ) ) : ?><div class="codela-card"><div class="codela-card-body" role="status"><span class="cdl-badge <?php echo ! empty( $notice['error'] ) ? 'cdl-badge-error' : 'cdl-badge-success'; ?>"><?php echo ! empty( $notice['error'] ) ? 'Kontrol gerekli' : 'Tamamlandı'; ?></span><p class="cdl-acq-status"><?php echo esc_html( $notice['text'] ?? '' ); ?></p></div></div><?php endif; ?>

