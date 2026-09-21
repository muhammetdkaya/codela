<?php
/**
 * Codela Admin Order Panel - Native Top-Level Dashboard (Zero FOUC / Pure PHP Render)
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\AdminOrderPanel', false ) ) { return; }

class AdminOrderPanel {

    private static array $sections = [];
    private static bool  $hooked   = false;

    public static function register_section(
        string $id,
               $label,
        string $icon,
        int    $priority,
               $callback
    ) : void {
        self::$sections[ $id ] = compact( 'label', 'icon', 'priority', 'callback' );
        self::maybe_hook();
    }

    private static function extract_data_attribute( string $html, string $attribute ): string {
        $pattern = '/\s' . preg_quote( $attribute, '/' ) . '\s*=\s*(["\'])(.*?)\1/is';
        if ( ! preg_match( $pattern, $html, $matches ) ) {
            return '';
        }

        return trim(
            wp_strip_all_tags(
                html_entity_decode( (string) $matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' )
            )
        );
    }

    private static function maybe_hook(): void {
        // Hooks registered in class-codela.php
    }

    public static function register_meta_box(): void {
        if ( empty( self::$sections ) ) { return; }
        foreach ( [ 'shop_order', 'woocommerce_page_wc-orders' ] as $screen ) {
            add_meta_box(
                'cdl-admin-order-panel',
                'Codela Panel', // Bu başlık CSS ile görünmez yapıldı
                [ self::class, 'render' ],
                $screen,
                'normal',
                'high'
            );

            // SİHİRLİ DOKUNUŞ: PHP ile kutumuzu ana dizilimin (Sipariş Verilerinin) en tepesine itiyoruz! (JS Zıplamasını önler)
            global $wp_meta_boxes;
            if ( isset( $wp_meta_boxes[ $screen ]['normal']['high']['cdl-admin-order-panel'] ) ) {
                $my_box = [ 'cdl-admin-order-panel' => $wp_meta_boxes[ $screen ]['normal']['high']['cdl-admin-order-panel'] ];
                unset( $wp_meta_boxes[ $screen ]['normal']['high']['cdl-admin-order-panel'] );
                $wp_meta_boxes[ $screen ]['normal']['high'] = array_merge( $my_box, $wp_meta_boxes[ $screen ]['normal']['high'] );
            }
        }
    }

    public static function render( $post_or_order ): void {
        if ( empty( self::$sections ) ) { return; }

        uasort( self::$sections, static fn( $a, $b ) => $a['priority'] <=> $b['priority'] );

        $all = [];
        foreach ( self::$sections as $id => $sec ) {
            $captured = codela_capture_output_with_assets( static function() use ( $sec, $post_or_order ) {
                call_user_func( $sec['callback'], $post_or_order );
            } );
            $html = trim( $captured['html'] );

            // AKILLI GİZLEME
            if ( $html === '' ) { continue; }

            $summary = self::extract_data_attribute( $html, 'data-card-summary' );
            if ( '' === $summary ) {
                $summary = __( 'View / Edit', 'codela-commerce-toolkit' );
            }

            $all[ $id ] = array_merge(
                $sec,
                [
                    'html'            => $html,
                    'assets'          => $captured['assets'],
                    'summary'         => $summary,
                    'needs_attention' => '1' === self::extract_data_attribute( $html, 'data-needs-attention' ),
                ]
            );
        }

        if ( empty( $all ) ) { return; }

        ?>
        <div class="cdl-modern-dashboard">
            <div class="cdl-widget-grid">
                <?php foreach ( $all as $id => $sec ) : 
                    $label = is_callable( $sec['label'] ) ? call_user_func( $sec['label'] ) : $sec['label'];
                ?>
                <div class="cdl-widget-card<?php echo ! empty( $sec['needs_attention'] ) ? ' needs-attention' : ''; ?>" data-target="<?php echo esc_attr( $id ); ?>" data-title="<?php echo esc_attr( $label ); ?>">
                    <div class="cdl-widget-card-icon">
                        <?php echo wp_kses( (string) $sec['icon'], codela_get_svg_kses_allowed() ); ?>
                    </div>
                    <div class="cdl-widget-card-arrow">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="19" x2="19" y2="5"></line><polyline points="9 5 19 5 19 15"></polyline></svg>
                    </div>
                    <div class="cdl-widget-card-info">
                        <div class="cdl-widget-card-title"><?php echo esc_html( $label ); ?></div>
                        <div class="cdl-widget-card-desc" id="cdl-summary-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $sec['summary'] ); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div id="cdl-hidden-panes">
            <?php foreach ( $all as $id => $sec ) : ?>
                <div class="cdl-pane-content" id="cdl-pane-<?php echo esc_attr( $id ); ?>" style="display: none;">
                    <?php echo wp_kses( $sec['html'], codela_get_panel_kses_allowed() ); ?>
                </div>
                <?php if ( ! empty( $sec['assets'] ) ) : ?>
                    <?php codela_print_captured_inline_assets( $sec['assets'] ); ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="cdl-modal-overlay" id="cdl-modal">
            <div class="cdl-modal-card">
                <div class="cdl-modal-header">
                    <div class="cdl-modal-title-group">
                        <span id="cdl-modal-icon"></span>
                        <h3 id="cdl-modal-title"><?php esc_html_e( 'Details', 'codela-commerce-toolkit' ); ?></h3>
                    </div>
                    <button type="button" class="cdl-modal-close" id="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>
                <div class="cdl-modal-body" id="cdl-modal-body"></div>
            </div>
        </div>

        <?php codela_enqueue_inline_script( 'codela-inline-script-1141e136a3', codela_capture_output( static function() { ?>document.addEventListener('DOMContentLoaded', function() {
            const cdlI18n = {
                viewEdit: '<?php echo esc_js( __( 'View / Edit', 'codela-commerce-toolkit' ) ); ?>',
                scoreLabel: '<?php echo esc_js( __( 'Score:', 'codela-commerce-toolkit' ) ); ?>',
                notificationsWaiting: '<?php echo esc_js( __( 'Notification Pending', 'codela-commerce-toolkit' ) ); ?>',
                notificationsAvailable: '<?php echo esc_js( __( 'notifications available', 'codela-commerce-toolkit' ) ); ?>'
            };
            var hiddenPanes = document.getElementById('cdl-hidden-panes');
            var modal = document.getElementById('cdl-modal');

            // Sadece modalı z-index sorunları olmasın diye body'e taşıyoruz (Görsel sıçrama yapmaz)
            if (modal) document.body.appendChild(modal);
            if (hiddenPanes) document.body.appendChild(hiddenPanes);

            const gridCards = document.querySelectorAll('.cdl-widget-card');
            const modalBody = document.getElementById('cdl-modal-body');
            const modalTitle = document.getElementById('cdl-modal-title');
            const modalIcon = document.getElementById('cdl-modal-icon');
            const modalClose = document.getElementById('cdl-modal-close');
            let currentPaneId = null;

            function updateSummaries() {
                gridCards.forEach(card => {
                    const id = card.dataset.target;
                    const pane = document.getElementById('cdl-pane-' + id);
                    if (!pane) return;
                    
                    const summaryEl = document.getElementById('cdl-summary-' + id);
                    const summarySource = pane.querySelector('[data-card-summary]');
                    let text = summarySource && summarySource.dataset.cardSummary
                        ? summarySource.dataset.cardSummary
                        : (summaryEl ? summaryEl.innerText.trim() : cdlI18n.viewEdit);
                    let needsAttention = summarySource
                        ? summarySource.dataset.needsAttention === '1'
                        : card.classList.contains('needs-attention');

                    if (id === 'fraud') {
                        let score = pane.querySelector('.cdl-fraud-score-val');
                        let status = pane.querySelector('.cdl-fraud-status-badge');
                        let selectedStatus = pane.querySelector('input[name="codela_fraud_status"]:checked');
                        if (score && status) {
                            text = cdlI18n.scoreLabel + ' ' + score.innerText.trim() + ' (' + status.innerText.trim() + ')';
                        }
                        if (selectedStatus) {
                            needsAttention = selectedStatus.value === 'review' || selectedStatus.value === 'blocked';
                        }
                    } else if (id === 'cargo') {
                        let title = pane.querySelector('.cdl-cargo-banner-title');
                        let banner = pane.querySelector('.cdl-cargo-banner');
                        if (title) {
                            text = title.innerText.trim();
                        }
                        if (banner) {
                            needsAttention = banner.classList.contains('is-processing') || banner.className.trim() === 'cdl-cargo-banner';
                        }
                    } else if (id === 'kvkk') {
                        let widget = pane.querySelector('.cdl-kvkk-widget');
                        let status = pane.querySelector('.cdl-kvkk-status-left');
                        if (widget && widget.dataset.cardSummary) {
                            text = widget.dataset.cardSummary;
                        } else if (status) {
                            text = status.innerText.trim();
                        }
                    } else if (id === 'invoice') {
                        let title = pane.querySelector('.cdl-inv-banner-title');
                        let banner = pane.querySelector('.cdl-inv-banner');
                        if (title) {
                            text = title.innerText.trim();
                        }
                        if (banner) {
                            needsAttention = !banner.classList.contains('is-active');
                        }
                    } else if (id === 'eft') {
                        let empty = pane.querySelector('.cdl-eft-empty');
                        if (empty) {
                            text = cdlI18n.notificationsWaiting;
                        } else {
                            let cards = pane.querySelectorAll('.cdl-eft-card');
                            text = cards.length + ' ' + cdlI18n.notificationsAvailable;
                            needsAttention = true;
                        }
                    } else if (id === 'gift') {
                        let title = pane.querySelector('.cdl-gift-banner-title');
                        if (title) text = title.innerText.trim();
                    }

                    if (summaryEl) summaryEl.innerText = text;

                    if (needsAttention) {
                        card.classList.add('needs-attention');
                    } else {
                        card.classList.remove('needs-attention');
                    }
                });
            }

            updateSummaries();

            gridCards.forEach(card => {
                card.addEventListener('click', () => {
                    const id = card.dataset.target;
                    const title = card.dataset.title;
                    const iconHtml = card.querySelector('.cdl-widget-card-icon').innerHTML;
                    
                    if (currentPaneId) {
                        const oldPane = document.getElementById('cdl-pane-' + currentPaneId);
                        if (oldPane) {
                            oldPane.style.display = 'none';
                            hiddenPanes.appendChild(oldPane);
                        }
                    }

                    const newPane = document.getElementById('cdl-pane-' + id);
                    if (newPane) {
                        modalBody.appendChild(newPane);
                        newPane.style.display = 'block';
                    }

                    currentPaneId = id;
                    modalTitle.innerText = title;
                    modalIcon.innerHTML = iconHtml;

                    modal.style.display = 'flex';
                    void modal.offsetWidth; 
                    modal.classList.add('is-open');
                });
            });

            function closeModal() {
                modal.classList.remove('is-open');
                updateSummaries();
                setTimeout(() => {
                    modal.style.display = 'none';
                    if (currentPaneId) {
                        const pane = document.getElementById('cdl-pane-' + currentPaneId);
                        if (pane) {
                            pane.style.display = 'none';
                            hiddenPanes.appendChild(pane);
                        }
                        currentPaneId = null;
                    }
                }, 250);
            }

            modalClose.addEventListener('click', closeModal);
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModal();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
            });
        });<?php } )  ); ?>
        <?php
    }

    public static function print_styles(): void {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen ) return;
        if ( ! in_array( $screen->id, [ 'shop_order', 'woocommerce_page_wc-orders' ], true )
            && strpos( (string) $screen->id, 'wc-orders' ) === false ) {
            return;
        }
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-0a5e8c2cd0', codela_capture_output( static function() { ?>/* ── GİZLİ WP WIDGET ÇERÇEVESİ ── */
        #cdl-admin-order-panel {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            margin-bottom: 30px !important;
        }
        #cdl-admin-order-panel .postbox-header { display: none !important; }
        #cdl-admin-order-panel .inside { padding: 0 !important; margin: 0 !important; background: transparent !important; }

        /* ── Modern Dashboard Grid ── */
        .cdl-modern-dashboard {
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, sans-serif;
            width: 100%;
        }

        .cdl-widget-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); /* KPI kartlarıyla aynı genişlik */
            gap: 16px;
            align-items: stretch !important;
        }

        /* ── Saf Apple / iOS Tarzı Yatay Kart (Sipariş Paneli) ── */
        .cdl-widget-card {
            display: flex !important;
            flex-direction: row !important;
            align-items: stretch !important;
            gap: 18px !important;
            position: relative;
            min-height: 104px !important;
            height: 100% !important;
            background: #ffffff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
            border: 1px solid rgba(0,0,0,0.06) !important;
            border-radius: 18px !important;
            padding: 20px 24px !important;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.25, 0.46, 0.45, 0.94) !important;
            box-shadow: 0 2px 4px -2px rgba(0,0,0,0.02) !important;
            box-sizing: border-box;
            text-decoration: none !important;
        }
        
        .cdl-widget-card:hover {
            transform: scale(1.01) !important;
            box-shadow: 0 14px 28px rgba(0,0,0,0.06), 0 4px 12px rgba(0,0,0,0.03) !important;
            border-color: rgba(0,0,0,0.1) !important;
            z-index: 2;
        }

        /* İkon Kutusu (Sol) */
        .cdl-widget-card-icon {
            width: 52px !important;
            height: 52px !important;
            background: #f8fafc !important;
            color: #0866fe !important;
            border-radius: 14px !important;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 !important;
            border: 1px solid rgba(0,0,0,0.04) !important;
            transition: all 0.3s cubic-bezier(0.25, 0.46, 0.45, 0.94) !important;
            flex-shrink: 0;
            align-self: center !important;
        }
        .cdl-widget-card-icon svg { width: 26px; height: 26px; transition: transform 0.3s; }
        
        .cdl-widget-card:hover .cdl-widget-card-icon {
            background: #0866fe !important;
            color: #ffffff !important;
            box-shadow: 0 4px 12px rgba(8,102,254,0.3) !important;
        }
        .cdl-widget-card:hover .cdl-widget-card-icon svg {
            transform: scale(1.08);
        }

        /* Sağ Üst Ok İşareti */
        .cdl-widget-card-arrow {
            position: absolute;
            top: 20px; right: 20px;
            color: #cbd5e1;
            transition: transform 0.3s, color 0.3s;
        }
        .cdl-widget-card:hover .cdl-widget-card-arrow {
            color: #0866fe; transform: translate(3px, -3px) scale(1.1);
        }

        /* Bilgi Alanı (Sağ) */
        .cdl-widget-card-info {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 5px;
            padding: 0 !important;
        }
        
        .cdl-widget-card-title {
            font-size: 15px !important;
            font-weight: 700 !important;
            color: #0f172a !important;
            line-height: 1.2 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .cdl-widget-card-desc {
            font-size: 13px !important;
            font-weight: 600 !important;
            color: #64748b !important;
            line-height: 1.3 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── DİKKAT GEREKTİREN DURUMLAR (ACTION REQUIRED) ── */
        .cdl-widget-card.needs-attention {
            border-color: rgba(239, 68, 68, 0.4) !important;
            background: #fff !important;
            box-shadow: none !important;
        }
        .cdl-widget-card.needs-attention .cdl-widget-card-title {
            color: #b91c1c !important;
        }
        .cdl-widget-card.needs-attention .cdl-widget-card-desc {
            color: #ef4444 !important;
            font-weight: 700 !important;
        }
        .cdl-widget-card.needs-attention .cdl-widget-card-icon {
            color: #ef4444 !important;
            background: #fef2f2 !important;
        }
        .cdl-widget-card.needs-attention:hover {
            border-color: rgba(239, 68, 68, 0.6) !important;
            box-shadow: 0 14px 28px rgba(239, 68, 68, 0.08), 0 4px 12px rgba(239, 68, 68, 0.04) !important;
        }
        .cdl-widget-card.needs-attention:hover .cdl-widget-card-icon {
            background: #ef4444 !important;
            color: #ffffff !important;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3) !important;
        }
        .cdl-widget-card.needs-attention:hover .cdl-widget-card-arrow {
            color: #ef4444 !important;
        }

        /* ── Modal (Popup) Sistemi ── */
        #cdl-hidden-panes { display: none; }
        .cdl-modal-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(15, 23, 42, 0.4);
            backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px);
            z-index: 999999;
            display: none; align-items: center; justify-content: center;
            opacity: 0; transition: opacity 0.25s ease;
        }
        .cdl-modal-overlay.is-open { opacity: 1; }

        .cdl-modal-card {
            background: #ffffff;
            border-radius: 20px;
            width: 100%; max-width: 420px;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
            transform: scale(0.95) translateY(15px);
            transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
            display: flex; flex-direction: column; max-height: 90vh;
        }
        .cdl-modal-overlay.is-open .cdl-modal-card {
            transform: scale(1) translateY(0);
        }

        .cdl-modal-header {
            display: flex; justify-content: space-between; align-items: center;
            padding: 18px 24px;
            border-bottom: 1px solid #f1f5f9;
        }
        .cdl-modal-title-group {
            display: flex; align-items: center; gap: 12px;
        }
        .cdl-modal-title-group span {
            display: flex; align-items: center; justify-content: center;
            width: 32px; height: 32px; background: #eff6ff; color: #0866fe; border-radius: 8px;
        }
        .cdl-modal-title-group span svg { width: 18px; height: 18px; }
        .cdl-modal-header h3 {
            margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;
        }
        .cdl-modal-close {
            background: transparent; border: none; color: #94a3b8;
            cursor: pointer; padding: 0; display: flex; align-items: center; justify-content: center;
            width: 34px; height: 34px; border-radius: 50%;
            transition: all 0.2s;
        }
        .cdl-modal-close:hover { background: #f1f5f9; color: #ef4444; }

        .cdl-modal-body {
            padding: 24px;
            overflow-y: auto;
        }
        /* ── 1. Details ile İçerik Arasına 50px Ferahlık (Tüm Sütunları Eşit İter) ── */
body.post-type-shop_order #poststuff,
body.woocommerce-page.woocommerce-embed-page #poststuff {
    margin-top: 20px !important;
}

/* ── 2. Sol Panel ile Sağ Paneli Üstten Milimetrik Hizalama ── */
.cdl-modern-dashboard {
    margin-top: 0 !important; /* Eski 10px boşluğu sıfırladık, sağ kutuyla hiza eşitlendi */
}

/* (Opsiyonel) WordPress'in kendi başlık altı çizgisindeki gereksiz boşluğu eziyoruz */
hr.wp-header-end {
    margin-bottom: 0 !important;
}
/* ── Mobil Görünümde Sütun Sıralamasını Düzeltme (Codela Panel En Üste) ── */
@media screen and (max-width: 782px) {
    body.post-type-shop_order #post-body,
    body.woocommerce-page.woocommerce-embed-page #post-body {
        display: flex !important;
        flex-direction: column !important;
    }
    
    /* Bizim panelin ve Sipariş Verilerinin olduğu ana sütunu 1. sıraya al */
    body.post-type-shop_order #postbox-container-2,
    body.woocommerce-page.woocommerce-embed-page #postbox-container-2 {
        order: 1 !important;
    }
    
    /* Sağdaki "Sipariş eylemleri" vb. kutuları 2. sıraya (alta) at */
    body.post-type-shop_order #postbox-container-1,
    body.woocommerce-page.woocommerce-embed-page #postbox-container-1 {
        order: 2 !important;
        margin-top: 24px !important; /* Alt sütuna geçerken araya ferah bir boşluk bırakır */
    }
}
/* ── MOBİL GÖRÜNÜM (iOS Kontrol Merkezi 3'lü Grid & Modal Boşluğu) ── */
@media screen and (max-width: 782px) {
    
    /* 1. Popup (Modal) Kenar Boşlukları */
    .cdl-modal-overlay {
        padding: 16px !important; 
        box-sizing: border-box !important;
    }
    .cdl-modal-card {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
    }

    /* 2. Kartları Yanyana 3'lü Dizme */
    .cdl-modern-dashboard .cdl-widget-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 10px !important; 
    }

    /* 3. Kart İçeriği (İkon üstte, ana başlık ve alt yazı altta) */
    .cdl-modern-dashboard .cdl-widget-card {
        flex-direction: column !important;
        align-items: center !important;
        justify-content: center !important;
        text-align: center !important;
        padding: 12px 6px !important;
        min-height: 110px !important; /* Alt yazıya yer açmak için kutuyu biraz daha uzattık */
        gap: 6px !important;
    }

    /* İkonu küçült ve tam ortala */
    .cdl-modern-dashboard .cdl-widget-card-icon {
        width: 36px !important;
        height: 36px !important;
        margin: 0 auto !important;
        border-radius: 10px !important;
    }
    .cdl-modern-dashboard .cdl-widget-card-icon svg {
        width: 18px !important;
        height: 18px !important;
    }

    /* Sağ üstteki oku mobilde gizle (kalabalık yapmasın) */
    .cdl-modern-dashboard .cdl-widget-card-arrow {
        display: none !important;
    }

    /* Yazıları ortala */
    .cdl-modern-dashboard .cdl-widget-card-info {
        align-items: center !important;
        gap: 3px !important;
        padding-top: 0 !important;
    }
    
    /* Ana Details */
    .cdl-modern-dashboard .cdl-widget-card-title {
        font-size: 11px !important;
        white-space: normal !important;
        line-height: 1.1 !important;
    }

    /* Alt Yazı (Artık GİZLİ DEĞİL!) */
    .cdl-modern-dashboard .cdl-widget-card-desc {
        display: -webkit-box !important; /* Gizlemeyi kaldırdık */
        font-size: 9.5px !important; /* 3'lü dizilime sığması için zarif boyuta çektik */
        line-height: 1.2 !important;
        opacity: 0.85; /* Ana başlıktan ayırmak için hafif saydam */
        -webkit-line-clamp: 2 !important; /* Taşıp tasarımı bozmaması için maks 2 satır */
        -webkit-box-orient: vertical !important;
        overflow: hidden !important;
        white-space: normal !important;
    }
}<?php } )  ); ?>
        <?php
    }
}
