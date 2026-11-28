<?php
namespace Codela\Modules\Growth;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-store.php';
require_once __DIR__ . '/class-site-review.php';

final class Module extends \Codela\Core\ModuleBase {
    protected $slug = 'growth';

    public function init() {
        if ( ! is_admin() || wp_doing_cron() ) { return; }
        add_action( 'admin_init', [ Store::class, 'install' ] );
        add_action( 'admin_post_codela_growth_prepare', [ $this, 'prepare' ] );
        add_action( 'admin_post_codela_growth_settings', [ $this, 'save_identity' ] );
        add_filter( 'codela_brain_manual_module_tasks', [ $this, 'tasks' ], 10, 2 );
        add_filter( 'codela_brain_manual_module_action', [ $this, 'action' ], 10, 3 );
    }

    public static function available(): bool {
        return function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'growth' ) && current_user_can( 'manage_options' );
    }

    public static function identity(): array {
        $saved = get_option( 'codela_growth_identity', [] );
        return wp_parse_args( is_array( $saved ) ? $saved : [], [ 'name' => '', 'address' => '', 'email' => '', 'website' => home_url( '/' ) ] );
    }

    private static function field( string $key ): string {
        return isset( $_POST[$key] ) && is_string( $_POST[$key] ) ? wp_unslash( $_POST[$key] ) : '';
    }

    private function finish( $result ): void {
        set_transient( 'codela_growth_notice_' . get_current_user_id(), [ 'error' => is_wp_error( $result ), 'text' => is_wp_error( $result ) ? $result->get_error_message() : (string) $result ], 60 );
        wp_safe_redirect( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=growth' ) );
        exit;
    }

    private function authorize( string $nonce ): void {
        if ( ! self::available() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'Yetkisiz işlem.', '', [ 'response' => 403 ] ); }
        check_admin_referer( $nonce );
    }

    public function save_identity(): void {
        $this->authorize( 'codela_growth_settings' );
        $identity = [
            'name' => sanitize_text_field( self::field( 'sender_name' ) ),
            'address' => sanitize_textarea_field( self::field( 'sender_address' ) ),
            'email' => sanitize_email( self::field( 'sender_email' ) ),
            'website' => esc_url_raw( self::field( 'sender_website' ), [ 'https' ] ),
        ];
        if ( ! $identity['name'] || ! $identity['address'] || ! is_email( $identity['email'] ) || ! SiteReview::url( $identity['website'] ) ) {
            $this->finish( new \WP_Error( 'growth_identity', 'Gönderenin yasal unvanını, iletişim adresini, e-posta adresini ve HTTPS web sitesini eksiksiz girin.' ) );
        }
        update_option( 'codela_growth_identity', $identity, false );
        $this->finish( 'Gönderen bilgileri kaydedildi. Önceden hazırlanan taslaklar değiştirilmedi.' );
    }

    public function prepare(): void {
        $this->authorize( 'codela_growth_prepare' );
        if ( ! Store::ready() ) { $this->finish( new \WP_Error( 'growth_db', 'Kayıt tablosu hazır değil.' ) ); }
        $identity = self::identity();
        if ( ! $identity['name'] || ! $identity['address'] || ! is_email( $identity['email'] ) || ! SiteReview::url( $identity['website'] ) ) {
            $this->finish( new \WP_Error( 'growth_identity', 'Önce gönderen bilgilerini tamamlayın.' ) );
        }
        $name = sanitize_text_field( self::field( 'company' ) );
        $website = SiteReview::url( self::field( 'website' ) );
        $source = SiteReview::url( self::field( 'source' ) );
        $email = strtolower( sanitize_email( self::field( 'recipient' ) ) );
        $basis = sanitize_textarea_field( self::field( 'basis' ) );
        $sector = sanitize_text_field( self::field( 'sector' ) );
        if ( ! $name || ! $website || ! $source || ! $basis || '1' !== self::field( 'eligibility' ) || ! SiteReview::corporate_email( $email, $website ) || SiteReview::host( $source ) !== SiteReview::host( $website ) ) {
            $this->finish( new \WP_Error( 'growth_candidate', 'Doğrulanmış işletme, kurumsal e-posta kaynağı ve iletişim uygunluğu kaydı gerekli.' ) );
        }
        if ( Store::exists( SiteReview::host( $website ), $email ) ) {
            $this->finish( new \WP_Error( 'growth_duplicate', 'Bu alan adı veya adres daha önce kaydedilmiş. Tekrar iletişim oluşturulmadı.' ) );
        }
        $review = SiteReview::inspect( $website, $source, $email );
        if ( is_wp_error( $review ) ) { $this->finish( $review ); }
        $subject = 'Web siteniz hakkında kısa bir gözlem';
        $body = "Merhaba,\n\n" . implode( "\n", $review ) . "\n\nCodela olarak web siteleri ve dijital çözümler geliştiriyoruz. İlgilenirseniz bulguyu ve çözüm önerimizi paylaşabiliriz.\n\nİyi çalışmalar,\n" . $identity['name'] . "\n" . $identity['website'] . "\n" . $identity['address'] . "\n" . $identity['email'] . "\n\nBu ileti Codela'nın hizmet tanıtımı amacıyla hazırlanmıştır. Tekrar ileti almak istemiyorsanız bu e-postaya ret bildirimiyle yanıt verebilirsiniz.";
        $result = Store::insert( [
            'company' => substr( $name, 0, 180 ), 'domain' => SiteReview::host( $website ), 'email' => $email,
            'website' => $website, 'source_url' => $source, 'sector' => substr( $sector, 0, 100 ),
            'basis' => $basis, 'checked_by' => get_current_user_id(), 'checked_at' => time(),
            'findings' => implode( "\n", $review ), 'subject' => $subject, 'body' => $body,
            'reply_to' => $identity['email'], 'status' => 'pending',
        ] );
        $this->finish( $result );
    }

    private static function revision( object $row ): string {
        return hash( 'sha256', wp_json_encode( [ (int) $row->id, $row->email, $row->subject, $row->body, $row->reply_to, $row->basis, (int) $row->checked_at, $row->status ] ) );
    }

    public function tasks( $tasks, $limit ): array {
        if ( ! is_array( $tasks ) ) { $tasks = []; }
        if ( ! self::available() || ! Store::ready() ) { return $tasks; }
        foreach ( Store::pending( min( 20, max( 1, (int) $limit ) ) ) as $row ) {
            $id = (int) $row->id;
            $rev = self::revision( $row );
            $payload = [ 'id' => $id, 'revision' => $rev, 'approval_nonce' => wp_create_nonce( 'codela_growth_' . $id . '_' . $rev ) ];
            $tasks[] = [
                'id' => 'growth_' . $id . '_' . substr( $rev, 0, 12 ), 'module' => 'growth',
                'title' => $row->company . ' · İleti onayı', 'desc' => $row->email . ' · ' . $row->subject,
                'icon' => 'mail', 'color' => 'var(--cdl-orange)', 'severity' => 'warning', 'category' => 'operations',
                'source' => 'Müşteri Kazanımı', 'reason' => $row->findings, 'impact' => 'Gönderim yalnızca açık yönetici onayıyla yapılır.',
                'suggestion' => $row->body, 'last_seen_ts' => (int) $row->checked_at,
                'actions' => [
                    [ 'type' => 'primary', 'action' => 'growth_send', 'label' => 'Onayla ve gönder', 'payload' => $payload,
                      'confirm' => "Alıcı: " . $row->email . "\nKonu: " . $row->subject . "\n\n" . $row->body . "\n\nBu tek ileti için ticari ileti uygunluğunu, güncel ret/İYS durumunu ve metni doğruladığınızı onaylıyor musunuz?" ],
                    [ 'type' => 'secondary', 'action' => 'growth_skip', 'label' => 'Atla', 'payload' => $payload, 'confirm' => 'Bu işletmeye ileti gönderilmeyecek. Onaylıyor musunuz?' ],
                ],
            ];
        }
        return $tasks;
    }

    public function action( $result, $action, $payload ) {
        if ( ! in_array( $action, [ 'growth_send', 'growth_skip' ], true ) || null !== $result ) { return $result; }
        if ( ! self::available() || ! wp_doing_ajax() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'codela_brain_inline_action' !== self::field( 'action' ) ) {
            return new \WP_Error( 'growth_forbidden', 'Brain yönetici onayı zorunlu.' );
        }
        $id = absint( $payload['id'] ?? 0 );
        $row = Store::get( $id );
        $rev = $row ? self::revision( $row ) : '';
        if ( ! $row || 'pending' !== $row->status || ! hash_equals( $rev, (string) ( $payload['revision'] ?? '' ) ) ||
            ! wp_verify_nonce( (string) ( $payload['approval_nonce'] ?? '' ), 'codela_growth_' . $id . '_' . $rev ) ) {
            return new \WP_Error( 'growth_stale', 'Onay güncel değil. Brain ekranını yenileyin.' );
        }
        if ( 'growth_skip' === $action ) {
            return Store::transition( $id, 'pending', 'skipped' ) ? [ 'message' => 'İşletme atlandı; ileti gönderilmedi.' ] : new \WP_Error( 'growth_locked', 'Kayıt başka bir işlemde.' );
        }
        if ( ! SiteReview::corporate_email( $row->email, $row->website ) || ! $row->basis || time() - (int) $row->checked_at > 7 * DAY_IN_SECONDS || ! is_email( $row->reply_to ) ) {
            return new \WP_Error( 'growth_eligibility', 'İletişim uygunluğu geçersiz veya 7 günü aşmış. Gönderim durduruldu.' );
        }
        // Atomic state claim BEFORE the irreversible SMTP call. A failed or
        // uncertain attempt is never automatically retried.
        if ( ! Store::transition( $id, 'pending', 'sending', get_current_user_id() ) ) {
            return new \WP_Error( 'growth_locked', 'Bu ileti zaten işlenmiş veya başka bir işlemde.' );
        }
        try {
            $accepted = wp_mail( $row->email, $row->subject, $row->body, [ 'Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $row->reply_to ] );
        } catch ( \Throwable $e ) {
            $accepted = false;
        }
        if ( ! Store::transition( $id, 'sending', $accepted ? 'accepted' : 'uncertain' ) ) {
            return new \WP_Error( 'growth_uncertain', 'Gönderim sonucu kaydedilemedi. Tekrar göndermeyin; posta kutusunu kontrol edin.' );
        }
        return $accepted ? [ 'message' => 'İleti WordPress posta sistemine teslim edildi. Alıcıya ulaşma durumu henüz doğrulanmadı.' ] : new \WP_Error( 'growth_uncertain', 'Posta gönderimi doğrulanamadı. Tekrar gönderim kilitlendi; SMTP kayıtlarını inceleyin.' );
    }
}
