<?php
/**
 * Builds the WordPress.org banner HTML from Codela's real component markup and
 * CSS (WhatsApp notification, product page widgets, checkout cards).
 *
 * Run in a disposable WordPress + WooCommerce install with English locale and
 * USD currency (it changes options there), then render with render-banner.py:
 *   wp eval-file tools/wporg-banner/build-banner.php
 *   python3 tools/wporg-banner/render-banner.py
 * Output: wporg-assets/banner-1544x500.png and banner-772x250.png.
 */
$dir = CODELA_PLUGIN_DIR;
$css = '';
foreach ( [ 'modules/growth/assets/conversion-tools.css', 'modules/growth/delivery-eta/assets/frontend.css', 'modules/growth/free-shipping-bar/assets/frontend.css',
            'modules/growth/whatsapp-button/assets/frontend.css', 'modules/growth/trust-badges/assets/frontend.css', 'modules/checkout/checkout-pro/assets/checkout-pro.css' ] as $f ) {
    $css .= file_get_contents( $dir . $f ) . "\n";
}
// Delivery: last order time late tonight so the live countdown shows.
$k = 'codela_delivery_eta_settings';
$raw = codela_b64_unserialize( get_option( $k, null ) ); $raw = is_array( $raw ) ? $raw : [];
$now = new DateTimeImmutable( 'now', wp_timezone() ); $cut = $now->modify( '+2 hours +14 minutes' );
$raw = array_merge( $raw, [ 'cutoff_hour' => 23, 'cutoff_minute' => 59, 'working_days' => [1,2,3,4,5,6,7], 'show_timer' => 1, 'msg_before' => 'Order by {cutoff} to ship {ship}!' ] );
update_option( 'blogname', 'Your Store' );
$gk = 'codela_gift_wrap_settings'; $g = codela_b64_unserialize( get_option( $gk, null ) ); $g = is_array( $g ) ? $g : [];
update_option( $gk, codela_b64_serialize( array_merge( $g, [ 'label' => 'Add gift wrapping', 'fee_enabled' => 1, 'fee_amount' => 4.9, 'note_enabled' => 1, 'note_label' => 'Gift note', 'note_placeholder' => 'Write a short message…' ] ) ), false );
update_option( $k, codela_b64_serialize( $raw ), false );

$m = fn( $s ) => codela_module_preview_instance( $s );
$delivery = $m( 'delivery-eta' )->render_markup();
$delivery = preg_replace( '/ data-after="[^"]*"/', '', $delivery );
// Illustrative state for the banner: a 17:00 cut-off with 2 h 14 min left.
$delivery = str_replace( '23:59', '17:00', $delivery );
$delivery = preg_replace( '~(<strong class="cdl-de-timer"[^>]*>)[^<]*~', '${1}2 h 14 min', $delivery );
$fsb      = $m( 'free-shipping-bar' )->render_markup( 350.0, 500.0, 'product' );
$wa       = $m( 'whatsapp-button' )->render_markup( 'Linen shirt', 'https://example.com/', '905000000000' );
$address  = $m( 'checkout-pro' )->preview_markup();
$gift     = $m( 'gift-wrap' ) ? $m( 'gift-wrap' )->render_markup( true ) : '';
$giftcss  = method_exists( $m( 'gift-wrap' ), 'preview_styles' ) ? $m( 'gift-wrap' )->preview_styles() : '';
$notif    = codela_module_preview_notifications();
preg_match( '~<div class="nt-thread nt-thread--whatsapp">.*?</div></div></div>~s', $notif, $wt );
preg_match( '~<style>\s*\.nt-thread.*?</style>~s', $notif, $ntcss );
$wa_thread = $wt[0] ?? '';
$times     = [ '14:02', '16:41' ];
$wa_thread = preg_replace_callback( '~(<span class="nt-time">)[^<]*~', static function ( $m ) use ( &$times ) { return $m[1] . array_shift( $times ); }, $wa_thread );
$price     = wc_price( 39 );
ob_start(); ?>
<!doctype html><html><head><meta charset="utf-8"><style>
<?php echo $css; echo $giftcss; echo strip_tags( $ntcss[0] ?? '' ); ?>
*{box-sizing:border-box} html,body{margin:0}
body{width:1544px;height:500px;overflow:hidden;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:#1d1d1f;-webkit-font-smoothing:antialiased;
 background:radial-gradient(1200px 500px at 50% 120%,#e8eefb 0%,rgba(232,238,251,0) 60%),linear-gradient(180deg,#fbfbfd 0%,#f2f4f8 100%)}
.stage{position:relative;width:1544px;height:500px}
.card{position:absolute;background:#fff;border:1px solid #e5e7eb;border-radius:18px;box-shadow:0 1px 2px rgba(15,23,42,.04),0 20px 50px -18px rgba(15,23,42,.22)}
.product{left:532px;top:44px;width:480px;padding:22px 24px 10px}
.product .row{display:flex;gap:16px;align-items:center;margin-bottom:16px}
.thumb{width:84px;height:84px;border-radius:12px;background:linear-gradient(145deg,#efece6,#e2ddd3);display:flex;align-items:center;justify-content:center}
.thumb svg{width:40px;opacity:.35}
.title{font-size:20px;font-weight:650;letter-spacing:-.01em;margin:0 0 4px}
.price{font-size:17px;color:#1d1d1f}
.cart{display:flex;gap:10px;margin:0 0 16px}.qty{width:56px;height:44px;border:1px solid #d2d2d7;border-radius:8px;display:flex;align-items:center;justify-content:center}
.btn{flex:1;height:44px;border:0;border-radius:8px;background:#1d1d1f;color:#fff;font:inherit;font-weight:600;font-size:15px}
.product .cdl-fsb,.product #codela-delivery-eta,.product .cdl-wa{max-width:none}
.chat{left:64px;top:96px;width:400px;padding:16px}
.chat .head{display:flex;align-items:center;gap:10px;margin:0 0 12px}
.chat .av{width:34px;height:34px;border-radius:50%;background:#1f9d55;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700}
.chat .nm{font-size:14px;font-weight:650}.chat .st{font-size:12px;color:#6e6e73}
.checkout{left:1080px;top:86px;width:410px;padding:16px}
.checkout .codela-checkout-address-summary{margin:0}
.checkout .gift{margin-top:12px}
.checkout .codela-gift-wrap{margin:0}.checkout textarea{font:inherit;font-size:13px;resize:none;border:1px solid #d2d2d7;border-radius:8px;padding:8px 10px}
</style></head><body class="cdl-ct cdl-ct--calm single-product"><div class="stage">
<div class="card chat"><div class="head"><span class="av">S</span><div><div class="nm">Your Store</div><div class="st">WhatsApp</div></div></div><?php echo $wa_thread; ?></div>
<div class="card product">
 <div class="row"><div class="thumb"><svg viewBox="0 0 24 24" fill="none" stroke="#1d1d1f" stroke-width="1.4"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg></div>
 <div><p class="title">Linen shirt</p><div class="price"><?php echo $price; ?></div></div></div>
 <div class="cart"><span class="qty">1</span><button class="btn">Add to cart</button></div>
 <?php echo $fsb . $delivery . $wa; ?>
</div>
<div class="card checkout"><?php echo $address; ?><div class="gift"><?php echo $gift; ?></div></div>
</div></body></html>
<?php
file_put_contents( getenv( 'CODELA_BANNER_HTML' ) ?: sys_get_temp_dir() . '/codela-banner.html', ob_get_clean() );
echo "ok\n";
