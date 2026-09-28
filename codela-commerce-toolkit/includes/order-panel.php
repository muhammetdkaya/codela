<?php
/**
 * Codela Unified Order Panel
 *
 * Collects output from all Codela modules that want to render something
 * on the order detail page, then renders one accessible order hub: the cargo
 * summary stays visible while the remaining services open in shared dialogs.
 *
 * Usage (in each module):
 *   \Codela\Includes\OrderPanel::register_section( $id, $label, $icon_svg, $priority, $callback );
 *   // $callback( WC_Order $order ) — echo your HTML, no outer card wrapper needed.
 *
 * The panel hooks itself into woocommerce_order_details_before_order_table
 * at priority 5, so it renders before anything else that might still hook
 * at a higher priority.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\OrderPanel', false ) ) { return; }

class OrderPanel {

    /** @var array<string, array{label:string|callable, icon:string, priority:int, callback:callable, open:bool, badge_callback:callable|null, visibility_callback:callable|null, description:string|callable|null}> */
    private static array $sections = [];
    private static bool  $hooked   = false;

    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $built_cache = [];

    /**
     * Register a section to be rendered inside the panel.
     *
     * @param string          $id        Unique slug, e.g. 'cargo', 'invoice'.
     * @param string|callable $label     Translated display name, OR a callable that returns it.
     *                                   Pass a closure so __() runs at render time (after init),
     *                                   not at registration time (plugins_loaded) — avoids WP 6.7
     *                                   "translation loaded too early" notice.
     * @param string          $icon      Raw SVG string (24×24, stroke-based).
     * @param int             $priority  Determines the order sections appear (lower = higher).
     * @param callable        $callback  function( WC_Order $order ) : void — echo content only.
     * @param bool            $open      Legacy registration flag retained for compatibility.
     * @param callable|null   $badge_callback      Optional trigger badge renderer.
     * @param callable|null   $visibility_callback Optional function( WC_Order $order ): bool.
     * @param string|callable|null $description    Optional one-line service description.
     */
    public static function register_section(
        string   $id,
                 $label,          // string|callable
        string   $icon,
        int      $priority,
                 $callback,       // callable( WC_Order ) : void
        bool     $open = true,
                 $badge_callback = null,  // callable( WC_Order ) : string  — returns ready-to-echo HTML or ''
                 $visibility_callback = null,
                 $description = null
    ): void {
        self::$sections[ $id ] = compact( 'label', 'icon', 'priority', 'callback', 'open', 'badge_callback', 'visibility_callback', 'description' );
        self::$built_cache = [];
        self::maybe_hook();
    }

    /** Hook the panel renderer once into WC's order detail page. */
    private static function maybe_hook(): void {
        if ( self::$hooked ) return;
        self::$hooked = true;
        add_action( 'woocommerce_order_details_before_order_table', [ self::class, 'render' ], 5 );
    }

    /** Render the full panel — called by WC hook. */
    public static function render( $order ): void {
        if ( self::uses_codela_order_layout() ) return;

        $built = self::build_sections( $order );

        if ( empty( $built ) ) return;

        self::render_styles();
        self::render_panel( $built, $order );
        self::render_script();
    }

    /** Render the persistent cargo region in the Codela order composition. */
    public static function render_primary( $order ): void {
        $built = self::build_sections( $order );
        if ( empty( $built['cargo'] ) ) return;

        self::render_styles();
        self::render_panel( [ 'cargo' => $built['cargo'] ], $order );
        self::render_script();
    }

    /** Render registry-backed order services after the product list. */
    public static function render_actions( $order ): void {
        $built = self::build_sections( $order );
        unset( $built['cargo'] );
        if ( empty( $built ) ) return;

        self::render_styles();
        self::render_panel( $built, $order );
        self::render_script();
    }

    /** Whether the official WooCommerce hooks are composing the Codela view. */
    private static function uses_codela_order_layout(): bool {
        return ! is_admin()
            && function_exists( 'is_user_logged_in' )
            && is_user_logged_in()
            && function_exists( 'is_account_page' )
            && is_account_page()
            && function_exists( 'is_wc_endpoint_url' )
            && is_wc_endpoint_url( 'view-order' )
            && function_exists( 'codela_store_appearance_is_enabled' )
            && codela_store_appearance_is_enabled( 'account' );
    }

    /**
     * Capture each registered section once per order request so the split
     * regions never execute a module callback or form renderer twice.
     *
     * @param mixed $order WooCommerce order object.
     * @return array<string, array<string, mixed>>
     */
    private static function build_sections( $order ): array {
        if ( empty( self::$sections ) ) return [];

        $cache_key = is_object( $order ) && is_callable( [ $order, 'get_id' ] )
            ? 'order-' . (string) $order->get_id()
            : ( is_object( $order ) ? 'object-' . spl_object_hash( $order ) : 'unknown' );
        if ( isset( self::$built_cache[ $cache_key ] ) ) {
            return self::$built_cache[ $cache_key ];
        }

        $sections = self::$sections;
        uasort( $sections, static fn( $a, $b ) => $a['priority'] <=> $b['priority'] );

        $built = [];
        foreach ( $sections as $id => $sec ) {
            if (
                ! empty( $sec['visibility_callback'] )
                && is_callable( $sec['visibility_callback'] )
                && ! (bool) call_user_func( $sec['visibility_callback'], $order )
            ) {
                continue;
            }

            $captured = codela_capture_output_with_assets( static function() use ( $sec, $order ) {
                call_user_func( $sec['callback'], $order );
            } );
            $html = trim( $captured['html'] );
            if ( '' === $html ) continue;

            $built[ $id ] = array_merge( $sec, [ 'html' => $html, 'assets' => $captured['assets'] ] );
        }

        self::$built_cache[ $cache_key ] = $built;

        return $built;
    }

    // ── Styles ────────────────────────────────────────────────────────────────

    /** Use the exact customer-panel CSS in the isolated module preview. */
    public static function render_preview_styles(): void {
        self::render_styles();
    }

    private static function render_styles(): void {
        static $printed = false;
        if ( $printed ) return;
        $printed = true;
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-4f50e676dd', codela_capture_output( static function() { ?>/* Compact support activity indicator. */
        .cdl-ops__notification-icon {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            margin-left: auto;
            color: var(--cdl-account-muted,#64748b);
            flex: 0 0 20px;
        }
        .cdl-ops__notification-icon svg {
            width: 16px;
            height: 16px;
            stroke: currentColor;
        }
        .cdl-ops__notification-icon.is-unread {
            color: var(--cdl-account-danger,#dc2626);
        }
        .cdl-ops__notification-icon.is-unread::after {
            position: absolute;
            top: 1px;
            right: 0;
            width: 5px;
            height: 5px;
            border: 1.5px solid var(--cdl-account-surface,#fff);
            border-radius: 50%;
            background: var(--cdl-account-danger,#ef4444);
            content: "";
            box-sizing: content-box;
        }

        /* Modal contents merge into the shared dialog surface. */
        .cdl-order-panel .cdl-support-card {
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
            padding: 0 !important;
            border-radius: 0 !important;
            background: transparent !important;
        }
        .cdl-order-panel .cdl-support-head {
            display: none !important;
        }

        /* Passive module cards merge into the shared dialog surface. */
        .cdl-order-panel .cdl-billing-address-card,
        .cdl-order-panel .cdl-billing-profile,
        .cdl-order-panel .cdl-invoice-item,
        .cdl-order-panel .cdl-kvkk2-item,
        .cdl-order-panel .cdl-gift-note-card {
            background: transparent !important;
        }
        .cdl-order-panel .cdl-invoice-item:hover,
        .cdl-order-panel .cdl-kvkk2-item:hover {
            background: var(--cdl-account-soft,#eef2f7) !important;
            border-color: var(--cdl-account-line-strong,#cbd5e1);
        }

        /* Fixed shipment summary + modal action launcher. */
        .cdl-order-panel.cdl-order-hub{width:100%;margin:0;overflow:visible;border:0;border-radius:0;background:transparent;box-shadow:none}
        .cdl-order-panel__primary{width:100%;margin:0;padding:20px 22px;border:1px solid var(--cdl-account-line,#e2e8f0);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cdl-account-soft,#f8fafc)}
        .cdl-order-panel.cdl-order-hub .cdl-order-panel__primary .cdl-pb-card{width:100%;max-width:920px;margin:0 auto 0 0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important}
        .cdl-order-actions{margin:0;padding:18px 0 22px;border:0;border-radius:0;background:transparent;box-shadow:none}
        .cdl-order-actions__title{margin:0 0 14px;color:var(--cdl-account-ink,#0f172a);font-size:16px;font-weight:700;line-height:1.35}
        .cdl-order-panel__primary+.cdl-order-actions{border-top:1px solid var(--cdl-account-line,#e2e8f0)}
        .cdl-order-actions__grid{display:grid;grid-template-columns:minmax(0,1fr);align-items:stretch;width:100%;max-width:920px;margin:0 auto 0 0;overflow:hidden;border:1px solid var(--cdl-account-line,#e2e8f0);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cdl-account-surface,#fff)}
        .cdl-order-action{display:flex;width:100%;align-items:center;gap:11px;min-width:0;min-height:52px;margin:0;padding:10px 13px;border:0;border-bottom:1px solid var(--cdl-account-line,#e2e8f0);border-radius:0;background:var(--cdl-account-surface,#fff);color:var(--cdl-account-ink,#0f172a);font:inherit;text-align:left;cursor:pointer;box-shadow:none;transition:border-color .15s ease,background .15s ease,box-shadow .15s ease;-webkit-tap-highlight-color:transparent}
        .cdl-order-action:last-child{border-bottom:0}
        .cdl-order-action:hover{background:var(--cdl-account-soft,#f8fafc);box-shadow:none}
        .cdl-order-action:focus{outline:none}
        .cdl-order-action:focus-visible{position:relative;z-index:1;box-shadow:inset 0 0 0 3px rgba(100,116,139,.15)}
        .cdl-order-action__icon{display:flex;align-items:center;justify-content:center;width:24px;height:24px;border:0;background:transparent;color:var(--cdl-account-muted,#475569);flex:0 0 24px}
        .cdl-order-modal__icon{display:flex;align-items:center;justify-content:center;width:26px;height:26px;border:0;border-radius:var(--cdl-sf-radius-control,2px);background:var(--cdl-account-soft,#f7f7f7);color:var(--cdl-account-muted,#686868);flex:0 0 26px}
        .cdl-order-action__icon svg{width:17px;height:17px;stroke:currentColor}
        .cdl-order-modal__icon svg{width:16px;height:16px;stroke:currentColor}
        .cdl-order-action__content{display:grid;gap:3px;min-width:0;flex:1}
        .cdl-order-action__label{min-width:0;color:var(--cdl-account-ink,#0f172a);font-size:13px;font-weight:650;line-height:1.35;white-space:normal}
        .cdl-order-action__description{min-width:0;color:var(--cdl-account-muted,#64748b);font-size:12px;font-weight:450;line-height:1.4;white-space:normal}
        .cdl-order-action__chevron{display:block;width:8px;height:8px;margin:0 3px 0 auto;border-top:1.75px solid currentColor;border-right:1.75px solid currentColor;color:var(--cdl-account-muted,#64748b);transform:rotate(45deg);flex:0 0 8px}
        .cdl-order-modal[hidden]{display:none!important}
        .cdl-order-modal{position:fixed;z-index:999999;inset:0;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(15,23,42,.4);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);opacity:0;transition:opacity .25s ease}
        .cdl-order-modal.is-open{opacity:1}
        .cdl-order-modal__backdrop{position:absolute;inset:0;background:transparent}
        .cdl-order-modal__dialog{position:relative;display:flex;flex-direction:column;width:100%;max-width:680px;max-height:90vh;overflow:hidden;border:0;border-radius:var(--cdl-sf-radius-surface,4px);background:#fff;box-shadow:0 25px 50px -12px rgba(0,0,0,.25);transform:scale(.95) translateY(15px);transition:transform .25s cubic-bezier(.34,1.56,.64,1)}
        .cdl-order-modal.is-open .cdl-order-modal__dialog{transform:scale(1) translateY(0)}
        .cdl-order-modal__header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 24px 0;border:0;background:#fff}
        .cdl-order-modal__title-group{display:flex;min-width:0;flex-direction:column;align-items:flex-start;gap:4px}
        .cdl-order-modal__title{min-width:0;margin:0;color:var(--cdl-account-ink,#111);font-size:20px;font-weight:700;line-height:1.3}
        .cdl-order-modal__order{color:var(--cdl-account-muted,#64748b);font-size:12px;font-weight:600;line-height:1.35}
        .cdl-order-modal__back{display:none;align-items:center;justify-content:center;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:50%;background:transparent;color:var(--cdl-account-ink,#0f172a);cursor:pointer;flex:0 0 44px}
        .cdl-order-modal__back>span{display:block;width:10px;height:10px;margin-left:4px;border-bottom:2px solid currentColor;border-left:2px solid currentColor;transform:rotate(45deg)}
        .cdl-order-modal__close{display:flex;align-items:center;justify-content:center;width:44px;height:44px;margin-left:auto;padding:0;border:0;border-radius:50%;background:transparent;color:var(--cdl-account-muted,#686868);cursor:pointer;transition:all .2s}
        .cdl-order-modal__close:hover{background:var(--cdl-account-soft,#f7f7f7);color:var(--cdl-account-danger,#a12b23)}
        .cdl-order-modal__close:focus-visible{outline:2px solid var(--cdl-account-muted,#686868);outline-offset:2px}
        .cdl-order-modal__close svg{width:20px;height:20px;stroke:currentColor}
        .cdl-order-modal__body{min-height:0;padding:16px 24px 24px;overflow:auto;overscroll-behavior:contain;background:#fff}
        body.cdl-order-modal-open{overflow:hidden}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content>p:has(mark.order-number){display:none!important}
        body.codela-my-account-layout.codela-account-view-order .cdl-order-panel__primary{
            padding:30px 32px 28px;
            border:0;
            border-radius:0;
            background:var(--cdl-account-soft,#f8fafc);
        }
        body.codela-my-account-layout.codela-account-view-order .cdl-order-actions{
            margin:0;
            padding:18px 32px 22px;
            border-top:1px solid var(--cdl-account-line,#dedede);
        }

        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--primary .cdl-order-panel__primary{
            padding:24px 0;
            border:0;
            border-bottom:1px solid var(--cdl-account-line,#e2e8f0);
            border-radius:0;
            background:transparent;
        }
        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--primary .cdl-pb-order-meta{
            display:none;
        }
        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--primary .cdl-pb-cargo-info{
            grid-column:1;
            grid-row:1;
        }
        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--actions .cdl-order-actions{
            padding:24px 0 0;
        }
        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--actions .cdl-order-actions__grid{
            max-width:none;
            margin:0;
            border:0;
            border-radius:0;
        }
        body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--actions .cdl-order-action{
            min-height:72px;
            padding:13px 2px;
        }

        /* Keep inner controls tighter than the outer cards and modal shell. */
        .cdl-order-action{border-radius:0}
        .cdl-order-action__icon{border-radius:var(--cdl-sf-radius-control,2px)}
        .cdl-order-modal__body .cdl-billing-address-card,
        .cdl-order-modal__body .cdl-billing-profile,
        .cdl-order-modal__body .cdl-invoice-item,
        .cdl-order-modal__body .cdl-kvkk2-item,
        .cdl-order-modal__body .cdl-gift-note-card,
        .cdl-order-modal__body .cdl-eft-card,
        .cdl-order-modal__body .cdl-eft-empty,
        .cdl-order-modal__body .cdl-inv-info,
        .cdl-order-modal__body .cdl-kvkk-status{border-radius:var(--cdl-sf-radius-control,2px)!important}
        .cdl-order-modal__body .cdl-invoice-icon,
        .cdl-order-modal__body .cdl-kvkk2-file-icon,
        .cdl-order-modal__body .cdl-eft-empty-icon,
        .cdl-order-modal__body .cdl-gift-banner-icon{border-radius:var(--cdl-sf-radius-control,2px)!important}
        .cdl-order-modal__body .cdl-invoice-dl-btn,
        .cdl-order-modal__body .cdl-kvkk2-dl-btn,
        .cdl-order-modal__body .cdl-eft-dl-btn,
        .cdl-order-modal__body .cdl-inv-btn-main,
        .cdl-order-modal__body .cdl-inv-btn-link,
        .cdl-order-modal__body input:not([type="checkbox"]):not([type="radio"]),
        .cdl-order-modal__body select,
        .cdl-order-modal__body textarea{border-radius:var(--cdl-sf-radius-control,2px)!important}

        /* Native WooCommerce order details, matched to the Codela card system. */
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details{margin:0!important;overflow:visible;border:0;border-radius:0;background:transparent;box-shadow:none}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details__title{
            margin:0 auto 0 32px!important;
            padding:20px 0 12px;
            border:0;
            background:transparent;
            color:var(--cdl-account-ink,#111);
            font-size:13px;
            font-weight:700;
            line-height:1.3;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details{
            display:table!important;
            width:100%!important;
            margin:0!important;
            overflow:visible!important;
            border:0!important;
            border-collapse:collapse!important;
            border-radius:0!important;
            background:transparent;
            box-shadow:inset 0 -1px var(--cdl-account-line,#dedede);
            table-layout:auto;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details thead{display:table-header-group!important;background:transparent}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tbody{display:table-row-group!important}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot{display:table-footer-group!important}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tr{display:table-row!important}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details th,
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details td{
            display:table-cell!important;
            height:auto!important;
            padding:12px 18px!important;
            border:0!important;
            border-bottom:1px solid var(--cdl-account-line,#dedede)!important;
            background:transparent!important;
            color:var(--cdl-account-text,#303030);
            font-size:12px;
            line-height:1.5;
            text-align:left;
            vertical-align:middle;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details thead th{
            color:var(--cdl-account-muted,#686868);
            font-size:10px;
            font-weight:700;
            letter-spacing:.04em;
            text-transform:uppercase;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .product-name{width:68%}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .product-total{
            width:32%;
            text-align:right!important;
            white-space:nowrap;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tbody .product-name a{
            color:var(--cdl-account-ink,#111);
            font-weight:650;
            text-decoration:none;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tbody .product-name a:hover{color:var(--cdl-account-ink,#111);text-decoration:underline;text-underline-offset:3px}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .product-quantity{color:var(--cdl-account-muted,#686868);font-weight:600}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .wc-item-meta{
            margin:5px 0 0;
            padding:0;
            color:var(--cdl-account-muted,#686868);
            font-size:10px;
            list-style:none;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot th{
            width:68%;
            color:var(--cdl-account-muted,#686868);
            font-weight:600;
            text-align:right!important;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot td{
            width:32%;
            color:var(--cdl-account-ink,#111);
            font-weight:650;
            text-align:right!important;
            white-space:nowrap;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot tr:last-child th,
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot tr:last-child td{
            border-bottom:0!important;
            font-size:13px;
            font-weight:700;
        }
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details .order-again{width:calc(100% - 64px);max-width:920px;margin:16px auto 24px 32px;box-sizing:border-box}
        body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .order-again .button{
            min-height:44px;
            padding:9px 14px;
            border:1px solid var(--cdl-account-line,#dedede);
            border-radius:var(--cdl-sf-radius-control,2px);
            background:var(--cdl-account-soft,#f7f7f7);
            color:var(--cdl-account-ink,#111);
            font-size:12px;
            font-weight:650;
            box-shadow:none;
        }
        @media(prefers-reduced-motion:reduce){.cdl-order-action,.cdl-order-modal,.cdl-order-modal__dialog{transition:none}}
        @media(max-width:560px){
            .cdl-order-panel.cdl-order-hub .cdl-order-panel__primary .cdl-pb-card{padding:0!important}
            .cdl-order-panel__primary{padding:17px 16px}
            .cdl-order-actions{padding:14px 0}
            .cdl-order-actions__grid{display:grid;grid-template-columns:minmax(0,1fr);gap:0}
            .cdl-order-action{width:100%;min-width:0;min-height:52px;padding:10px 12px}
            .cdl-order-action__icon{width:24px;height:24px;flex-basis:24px}
            .cdl-order-action__label{font-size:13px}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details{border-radius:0}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details__title{margin:0 16px!important;padding:18px 0 10px}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-order-details .order-again{width:calc(100% - 32px);margin:14px 16px 20px}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details th,
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details td{
                padding:10px 12px!important;
                font-size:11px;
            }
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details thead th{font-size:9px}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .product-name{width:64%}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details .product-total{width:36%}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot th{width:64%}
            body.codela-my-account-layout.woocommerce-account .woocommerce-MyAccount-content .woocommerce-table--order-details tfoot td{width:36%}
            body.codela-my-account-layout.codela-account-view-order .cdl-order-panel__primary{padding:22px 16px 21px}
            body.codela-my-account-layout.codela-account-view-order .cdl-order-actions{padding:16px 16px 20px}
            body.codela-my-account-layout.codela-account-view-order .cdl-order-action__label{white-space:normal}
            body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--primary .cdl-order-panel__primary{padding:20px 0}
            body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--actions .cdl-order-actions{padding:20px 0 0}
            body.codela-my-account-layout.codela-account-view-order .woocommerce-order-details>.cdl-order-hub--actions .cdl-order-action{padding:12px 0}
        }
        @media(max-width:767px){
            body.codela-my-account-layout.codela-account-view-order .cdl-order-panel__primary{border-radius:var(--cdl-sf-radius-control,2px) var(--cdl-sf-radius-control,2px) 0 0}
            .cdl-order-modal{align-items:flex-end;justify-content:stretch;padding:0}
            .cdl-order-modal__backdrop{background:rgba(15,23,42,.3)}
            .cdl-order-modal__dialog{width:100%;max-width:none;max-height:85vh;max-height:85dvh;border-radius:16px 16px 0 0;box-shadow:0 -4px 24px rgba(0,0,0,.12);transform:translateY(100%);transition:transform .3s cubic-bezier(.32,.72,0,1)}
            .cdl-order-modal.is-open .cdl-order-modal__dialog{transform:translateY(0)}
            .cdl-order-modal__header{position:relative;z-index:2;display:grid;grid-template-columns:minmax(0,1fr) 40px;gap:8px;min-height:56px;padding:20px 12px 12px 16px;border-bottom:1px solid var(--cdl-account-line,#e2e8f0);background:var(--cdl-account-surface,#fff);border-radius:16px 16px 0 0}
            .cdl-order-modal__header::before{content:'';position:absolute;top:8px;left:50%;transform:translateX(-50%);width:36px;height:4px;border-radius:2px;background:var(--cdl-account-line-strong,#cbd5e1)}
            .cdl-order-modal__back{display:none}
            .cdl-order-modal__close{display:flex}
            .cdl-order-modal__title-group{gap:1px}
            .cdl-order-modal__title{overflow:hidden;width:100%;font-size:16px;font-weight:700;line-height:1.3;text-overflow:ellipsis;white-space:nowrap}
            .cdl-order-modal__order{overflow:hidden;width:100%;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
            .cdl-order-modal__body{flex:1;min-height:0;padding:18px 16px calc(20px + env(safe-area-inset-bottom));overflow:auto;overscroll-behavior:contain;background:var(--cdl-account-surface,#fff)}
        }
        @media(max-width:370px){.cdl-order-actions__grid{grid-template-columns:1fr}}

        .cdl-eft-notice {
            padding: 14px 18px;
            border-radius: var(--cdl-sf-radius-control,2px);
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .cdl-eft-notice--success {
            background: var(--cdl-sf-success-soft,#f0fdf4);
            color: var(--cdl-sf-success,#15803d);
            border: 1px solid var(--cdl-sf-success-soft,#bbf7d0);
        }
        .cdl-eft-notice--error {
            background: var(--cdl-sf-danger-soft,#fff7ed);
            color: var(--cdl-sf-danger,#92400e);
            border: 1px solid var(--cdl-sf-danger-soft,#fed7aa);
        }
        .cdl-eft-form { display: flex; flex-direction: column; gap: 14px; }
        .cdl-eft-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .cdl-eft-label { display: block; font-size: 12px; font-weight: 600; color: var(--cdl-account-muted,#475569); margin-bottom: 5px; }
        .cdl-eft-input {
            width: 100%;
            padding: 11px 15px;
            border: 1px solid var(--cdl-account-line,#e2e8f0);
            border-radius: var(--cdl-sf-radius-control,2px);
            font-size: 14px;
            background: var(--cdl-account-soft,#f8fafc);
            outline: none;
            box-sizing: border-box;
            transition: border-color .15s, background .15s, box-shadow .15s;
        }
        .cdl-eft-input:focus {
            background: #fff;
            border-color: var(--cdl-account-accent,#0866fe);
            box-shadow: 0 0 0 3px rgba(var(--cdl-account-accent-rgb,8,102,254),.13);
        }
        .cdl-eft-upload {
            background: transparent;
            border: 0;
            border-radius: 0;
            padding: 0;
            text-align: left;
        }
        .cdl-eft-upload-picker {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
            min-height: 56px;
            margin: 0;
            padding: 11px 14px;
            border: 1px dashed var(--cdl-account-line-strong,#cbd5e1);
            border-radius: var(--cdl-sf-radius-control,2px);
            background: var(--cdl-account-soft,#f8fafc);
            color: var(--cdl-account-ink,#0f172a);
            cursor: pointer;
            transition: all .2s;
            box-sizing: border-box;
        }
        .cdl-eft-upload-picker:hover {
            background: #fff;
            border-color: var(--cdl-account-accent,#0866fe);
            box-shadow: 0 0 0 4px rgba(var(--cdl-account-accent-rgb,8,102,254),.08);
        }
        .cdl-eft-upload-picker input[type="file"] {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }
        .cdl-eft-upload-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: var(--cdl-sf-radius-control,2px);
            background: var(--cdl-account-accent-soft,#eff6ff);
            color: var(--cdl-account-accent,#0866fe);
            flex: 0 0 auto;
        }
        .cdl-eft-upload-copy { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
        .cdl-eft-upload-copy span { font-size: 14px; font-weight: 700; line-height: 1.2; color: var(--cdl-account-ink,#0f172a); }
        .cdl-eft-upload-copy small { font-size: 12px; font-weight: 500; line-height: 1.2; color: var(--cdl-account-muted,#64748b); }
        .cdl-eft-submit {
            margin-top: 4px;
            background: var(--cdl-account-accent,#0866fe);
            color: #fff;
            border: none;
            padding: 13px 20px;
            border-radius: var(--cdl-sf-radius-control,2px);
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            cursor: pointer;
            box-shadow: none;
        }
        /* order-details page wrapper */
        #eft-form {
            margin-top: 40px;
            padding: 30px;
            background: #fff;
            border: 1px solid var(--cdl-account-line,#e2e8f0);
            border-radius: var(--cdl-sf-radius-surface,4px);
            box-shadow: none;
        }
        #eft-form .cdl-eft-header { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        #eft-form .cdl-eft-icon {
            width: 40px; height: 40px; border-radius: var(--cdl-sf-radius-control,2px); background: var(--cdl-account-accent-soft,#eff6ff);
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        #eft-form .cdl-eft-title { margin: 0; font-size: 18px; font-weight: 700; color: var(--cdl-account-ink,#0f172a); }
        #eft-form .cdl-eft-grid { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
        #eft-form .cdl-eft-label { font-size: 13px; margin-bottom: 6px; }
        #eft-form .cdl-eft-input { padding: 12px 16px; border-color: var(--cdl-account-line-strong,#cbd5e1); transition: all 0.2s; }
        #eft-form .cdl-eft-upload { border-radius: 0; padding: 0; }
        #eft-form .cdl-eft-submit { margin-top: 8px; padding: 14px 24px; font-size: 15px; box-shadow: none; }
        #eft-form .cdl-eft-notice { padding: 16px 20px; }<?php } )  ); ?>
        <?php
    }

    // ── Renderer ──────────────────────────────────────────────────────────────

    /**
     * Resolve a concise service description without hardcoding visibility or
     * inventing actions. Registered descriptions win; known legacy section IDs
     * receive only presentation copy.
     *
     * @param string               $id  Section identifier.
     * @param array<string, mixed> $sec Section definition.
     */
    private static function get_section_description( string $id, array $sec ): string {
        $description = $sec['description'] ?? null;
        if ( is_callable( $description ) ) {
            $description = call_user_func( $description );
        }
        if ( is_string( $description ) && '' !== trim( $description ) ) {
            return trim( $description );
        }

        $fallbacks = [
            'billing'  => __( 'View the billing profile and address archived with this order.', 'codela-commerce-toolkit' ),
            'invoice'  => __( 'View or download the invoice document for this order.', 'codela-commerce-toolkit' ),
            'kvkk'     => __( 'View the archived agreement documents for this order.', 'codela-commerce-toolkit' ),
            'eft'      => __( 'Submit your bank transfer payment details.', 'codela-commerce-toolkit' ),
            'helpdesk' => __( 'Get help about this order.', 'codela-commerce-toolkit' ),
            'gift'     => __( 'View the gift wrapping details for this order.', 'codela-commerce-toolkit' ),
        ];

        return $fallbacks[ $id ] ?? '';
    }

    /** @param array<string,array> $built */
    private static function render_panel( array $built, $order ): void {
        $panel_id     = 'cdl-order-panel-' . wp_generate_uuid4();
        $order_number = is_object( $order ) && is_callable( [ $order, 'get_order_number' ] )
            ? (string) $order->get_order_number()
            : '';
        $order_label  = '' !== $order_number
            ? sprintf(
                /* translators: %s: order number. */
                __( 'Order #%s', 'codela-commerce-toolkit' ),
                $order_number
            )
            : __( 'Order details', 'codela-commerce-toolkit' );
        $appearance_mode = function_exists( 'codela_store_appearance_get_surface_mode' )
            ? codela_store_appearance_get_surface_mode( 'account' )
            : 'theme';
        $primary      = $built['cargo'] ?? null;
        $primary_label = $primary
            ? ( is_callable( $primary['label'] ) ? call_user_func( $primary['label'] ) : $primary['label'] )
            : '';
        $actions      = $built;
        unset( $actions['cargo'] );
        $region       = $primary && empty( $actions )
            ? 'primary'
            : ( ! $primary && ! empty( $actions ) ? 'actions' : 'combined' );
        ?>
        <div
            class="cdl-order-panel cdl-order-hub cdl-order-hub--<?php echo esc_attr( $appearance_mode ); ?> cdl-order-hub--<?php echo esc_attr( $region ); ?>"
            id="<?php echo esc_attr( $panel_id ); ?>"
            data-cdl-appearance="<?php echo esc_attr( $appearance_mode ); ?>"
            data-cdl-order-label="<?php echo esc_attr( $order_label ); ?>"
        >
            <?php if ( $primary ) : ?>
                <section
                    class="cdl-order-panel__primary"
                    data-cdl-primary="cargo"
                    aria-label="<?php echo esc_attr( (string) $primary_label ); ?>"
                >
                    <?php if ( ! empty( $primary['assets'] ) ) : ?>
                        <?php codela_print_captured_inline_assets( $primary['assets'] ); ?>
                    <?php endif; ?>
                    <?php echo wp_kses( $primary['html'], codela_get_panel_kses_allowed() ); ?>
                </section>
            <?php endif; ?>

            <?php if ( ! empty( $actions ) ) : ?>
            <section class="cdl-order-actions" aria-label="<?php esc_attr_e( 'Order Services', 'codela-commerce-toolkit' ); ?>">
                <h2 class="cdl-order-actions__title"><?php esc_html_e( 'Order Services', 'codela-commerce-toolkit' ); ?></h2>
                <div class="cdl-order-actions__grid">
                    <?php foreach ( $actions as $id => $sec ) :
                        $action_id = $panel_id . '-action-' . sanitize_html_class( $id );
                        $modal_id  = $panel_id . '-modal-' . sanitize_html_class( $id );
                        $label     = is_callable( $sec['label'] ) ? call_user_func( $sec['label'] ) : $sec['label'];
                        $description = self::get_section_description( (string) $id, $sec );
                    ?>
                    <button
                        class="cdl-order-action"
                        type="button"
                        id="<?php echo esc_attr( $action_id ); ?>"
                        data-cdl-action="<?php echo esc_attr( $id ); ?>"
                        aria-haspopup="dialog"
                        aria-controls="<?php echo esc_attr( $modal_id ); ?>"
                        aria-expanded="false"
                    >
                        <span class="cdl-order-action__icon" aria-hidden="true">
                            <?php echo wp_kses( (string) $sec['icon'], codela_get_svg_kses_allowed() ); ?>
                        </span>
                        <span class="cdl-order-action__content">
                            <span class="cdl-order-action__label"><?php echo esc_html( $label ); ?></span>
                            <?php if ( '' !== $description ) : ?>
                                <span class="cdl-order-action__description"><?php echo esc_html( $description ); ?></span>
                            <?php endif; ?>
                            <?php
                            if ( ! empty( $sec['badge_callback'] ) && is_callable( $sec['badge_callback'] ) ) {
                                $badge_html = call_user_func( $sec['badge_callback'], $order );
                                if ( $badge_html ) {
                                    echo wp_kses( $badge_html, codela_get_panel_kses_allowed() );
                                }
                            }
                            ?>
                        </span>
                        <span class="cdl-order-action__chevron" aria-hidden="true"></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ( ! empty( $actions ) ) : ?>
            <?php foreach ( $actions as $id => $sec ) :
                $modal_id  = $panel_id . '-modal-' . sanitize_html_class( $id );
                $title_id  = $modal_id . '-title';
                $label     = is_callable( $sec['label'] ) ? call_user_func( $sec['label'] ) : $sec['label'];
            ?>
            <div
                class="cdl-order-modal"
                id="<?php echo esc_attr( $modal_id ); ?>"
                data-cdl-modal="<?php echo esc_attr( $id ); ?>"
                hidden
            >
                <div class="cdl-order-modal__backdrop" data-cdl-modal-close aria-hidden="true"></div>
                <div
                    class="cdl-order-modal__dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
                    tabindex="-1"
                >
                    <div class="cdl-order-modal__header">
                        <button
                            class="cdl-order-modal__back"
                            type="button"
                            data-cdl-modal-close
                            aria-label="<?php esc_attr_e( 'Back', 'codela-commerce-toolkit' ); ?>"
                        >
                            <span aria-hidden="true"></span>
                        </button>
                        <div class="cdl-order-modal__title-group">
                            <h3 class="cdl-order-modal__title" id="<?php echo esc_attr( $title_id ); ?>">
                                <?php echo esc_html( $label ); ?>
                            </h3>
                            <span class="cdl-order-modal__order"><?php echo esc_html( $order_label ); ?></span>
                        </div>
                        <button
                            class="cdl-order-modal__close"
                            type="button"
                            data-cdl-modal-close
                            aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke-width="2.25"
                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18"/>
                                <line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                        </button>
                    </div>
                    <div class="cdl-order-modal__body">
                        <?php
                        if ( ! empty( $sec['assets'] ) ) {
                            codela_print_captured_inline_assets( $sec['assets'] );
                        }
                        ?>
                        <?php echo wp_kses( $sec['html'], codela_get_panel_kses_allowed() ); ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>

        </div>
        <?php
    }

    // ── Script ────────────────────────────────────────────────────────────────

    private static function render_script(): void {
        static $printed = false;
        if ( $printed ) return;
        $printed = true;
        ?>
        <?php codela_enqueue_inline_script( 'codela-inline-script-212be1a187', codela_capture_output( static function() { ?>(function () {
            'use strict';

            function focusableElements(modal) {
                return Array.prototype.filter.call(
                    modal.querySelectorAll(
                        'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])'
                    ),
                    function (element) {
                        return !element.hasAttribute('hidden')
                            && element.getAttribute('aria-hidden') !== 'true'
                            && element.getClientRects().length > 0;
                    }
                );
            }

            function closeModal(modal, immediate) {
                if (!modal || modal.hasAttribute('hidden')) return;
                window.clearTimeout(modal.cdlCloseTimer);
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                if (modal.cdlReturnFocus && modal.cdlReturnFocus.hasAttribute('aria-controls')) {
                    modal.cdlReturnFocus.setAttribute('aria-expanded', 'false');
                }
                if (!document.querySelector('.cdl-order-modal.is-open')) {
                    document.body.classList.remove('cdl-order-modal-open');
                }
                if (modal.cdlReturnFocus && document.documentElement.contains(modal.cdlReturnFocus)) {
                    modal.cdlReturnFocus.focus();
                }
                var finish = function () {
                    modal.setAttribute('hidden', '');
                    modal.style.pointerEvents = '';
                };
                if (immediate) {
                    finish();
                } else {
                    modal.style.pointerEvents = 'none';
                    modal.cdlCloseTimer = window.setTimeout(finish, 250);
                }
            }

            function openModal(modal, opener) {
                if (!modal) return;
                if (!modal.hasAttribute('hidden') && modal.classList.contains('is-open')) return;
                document.querySelectorAll('.cdl-order-modal:not([hidden])').forEach(function (open) {
                    if (open !== modal) closeModal(open, true);
                });
                window.clearTimeout(modal.cdlCloseTimer);
                modal.cdlReturnFocus = opener || document.activeElement;
                modal.style.pointerEvents = '';
                modal.setAttribute('aria-hidden', 'false');
                modal.removeAttribute('hidden');
                document.body.classList.add('cdl-order-modal-open');
                if (opener) opener.setAttribute('aria-expanded', 'true');
                void modal.offsetWidth;
                modal.classList.add('is-open');
                var dialog = modal.querySelector('.cdl-order-modal__dialog');
                var focusable = focusableElements(modal);
                (focusable[0] || dialog).focus();
            }

            function currentOpenSlug() {
                return new URLSearchParams(window.location.search).get('codela_open') || '';
            }

            function updateOpenSlug(slug, method, state) {
                if (!window.history || typeof window.history[method] !== 'function') return false;

                var url = new URL(window.location.href);
                if (slug) {
                    url.searchParams.set('codela_open', slug);
                } else {
                    url.searchParams.delete('codela_open');
                }
                window.history[method](state, '', url.toString());
                return true;
            }

            function requestModalClose(modal) {
                if (!modal) return;

                var slug  = modal.getAttribute('data-cdl-modal') || '';
                var state = window.history ? window.history.state : null;
                var ownsCurrentEntry = state
                    && state.cdlOrderPanel === true
                    && state.cdlOrderPanelSlug === slug
                    && currentOpenSlug() === slug;

                if (ownsCurrentEntry && typeof window.history.back === 'function') {
                    window.history.back();
                    return;
                }

                if (currentOpenSlug() === slug) {
                    var nextState = state && typeof state === 'object'
                        ? Object.assign({}, state)
                        : {};
                    delete nextState.cdlOrderPanel;
                    delete nextState.cdlOrderPanelSlug;
                    updateOpenSlug('', 'replaceState', nextState);
                }

                closeModal(modal);
            }

            function hideWooOrderSummary(panel) {
				if (panel.getAttribute('data-cdl-appearance') !== 'codela') return;
                var account = panel.closest('.woocommerce-MyAccount-content');
                if (!account) return;
                account.querySelectorAll('p').forEach(function (paragraph) {
                    if (!paragraph.closest('.cdl-order-panel') && paragraph.querySelector('mark.order-number')) {
                        paragraph.hidden = true;
                    }
                });
            }

            function findByData(panel, attribute, value) {
                var found = null;
                panel.querySelectorAll('[' + attribute + ']').forEach(function (element) {
                    if (!found && element.getAttribute(attribute) === value) found = element;
                });
                return found;
            }

            function showTrackingWarning(button) {
                var warningId = button.getAttribute('aria-describedby');
                var summary   = button.closest('.cdl-pb-summary');
                var warning   = summary
                    ? summary.querySelector('.cdl-pb-track-warning')
                    : null;
                if (!warning && warningId) {
                    warning = document.getElementById(warningId);
                }
                if (!warning) return;

                warning.classList.add('is-visible');
                warning.style.setProperty('display', 'flex', 'important');
                button.setAttribute('aria-expanded', 'true');
                window.clearTimeout(warning.cdlHideTimer);
                warning.cdlHideTimer = window.setTimeout(function () {
                    warning.classList.remove('is-visible');
                    warning.style.removeProperty('display');
                    button.setAttribute('aria-expanded', 'false');
                    if (document.activeElement === button) button.blur();
                }, 5000);
            }

            document.addEventListener('click', function (event) {
                var target = event.target;
                if (!target || typeof target.closest !== 'function') return;

                var button = target.closest('.cdl-pb-btn--unavailable');
                if (!button) return;

                event.preventDefault();
                showTrackingWarning(button);
            });

            function initPanel(panel) {
                if (panel.dataset.cdlOrderHubReady === '1') return;
                panel.dataset.cdlOrderHubReady = '1';
                hideWooOrderSummary(panel);

                panel.querySelectorAll('[data-cdl-action]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        var modal = document.getElementById(button.getAttribute('aria-controls'));
                        var slug  = button.getAttribute('data-cdl-action') || '';
                        var state = window.history && window.history.state && typeof window.history.state === 'object'
                            ? Object.assign({}, window.history.state)
                            : {};

                        state.cdlOrderPanel = true;
                        state.cdlOrderPanelSlug = slug;
                        updateOpenSlug(slug, 'pushState', state);
                        openModal(modal, button);
                    });
                });

                panel.querySelectorAll('[data-cdl-modal-close]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        requestModalClose(button.closest('.cdl-order-modal'));
                    });
                });

                panel.querySelectorAll('.cdl-order-modal').forEach(function (modal) {
                    modal.addEventListener('keydown', function (event) {
                        if (event.key === 'Escape') {
                            event.preventDefault();
                            requestModalClose(modal);
                            return;
                        }
                        if (event.key !== 'Tab') return;

                        var focusable = focusableElements(modal);
                        if (!focusable.length) {
                            event.preventDefault();
                            modal.querySelector('.cdl-order-modal__dialog').focus();
                            return;
                        }

                        var first = focusable[0];
                        var last  = focusable[focusable.length - 1];
                        if (event.shiftKey && document.activeElement === first) {
                            event.preventDefault();
                            last.focus();
                        } else if (!event.shiftKey && document.activeElement === last) {
                            event.preventDefault();
                            first.focus();
                        }
                    });
                });
            }

            function syncPanelsToLocation(options) {
                var panels   = document.querySelectorAll('.cdl-order-hub');
                var openSlug = currentOpenSlug();
                var matched  = false;
                options = options || {};

                panels.forEach(function (panel) {
                    if (openSlug === 'cargo') {
                        var primary = panel.querySelector('[data-cdl-primary="cargo"]');
                        if (primary && options.scrollCargo) {
                            primary.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                        matched = !!primary || matched;
                        return;
                    }

                    var action = findByData(panel, 'data-cdl-action', openSlug);
                    var modal  = findByData(panel, 'data-cdl-modal', openSlug);
                    if (openSlug && modal) {
                        matched = true;
                        openModal(modal, action);
                    }
                });

                if (!openSlug || !matched || openSlug === 'cargo') {
                    document.querySelectorAll('.cdl-order-modal:not([hidden])').forEach(function (modal) {
                        closeModal(modal, !!options.immediate);
                    });
                }
            }

            function init() {
                var panels = document.querySelectorAll('.cdl-order-hub');
                panels.forEach(initPanel);
                syncPanelsToLocation({ immediate: true, scrollCargo: true });
            }

            window.addEventListener('popstate', function () {
                syncPanelsToLocation({ immediate: false, scrollCargo: false });
            });

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init);
            } else {
                init();
            }
        }());<?php } )  ); ?>
        <?php
    }
}
