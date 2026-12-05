<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-store.php';
require_once __DIR__ . '/class-site-review.php';
require_once __DIR__ . '/class-targets.php';
require_once __DIR__ . '/class-connections.php';
require_once __DIR__ . '/class-cost-guard.php';
require_once __DIR__ . '/class-automation.php';
require_once __DIR__ . '/class-inbox.php';
require_once __DIR__ . '/class-dot-import.php';

final class Module extends \Codela\Core\ModuleBase {
    protected $slug = 'customer-acquisition';

    public function init() {
        add_action( Automation::HOOK, [ Automation::class, 'tick' ] );
        add_action( 'codela_growth_discover_now', [ Automation::class, 'tick' ] );
        add_action( 'admin_init', [ Automation::class, 'schedule' ] );
        add_action( Inbox::HOOK, [ Inbox::class, 'tick' ] );
        add_action( 'admin_init', [ Inbox::class, 'schedule' ] );
        // Standalone Brain renders on the front end; callbacks enforce authorization.
        add_filter( 'codela_brain_manual_module_tasks', [ $this, 'tasks' ], 10, 2 );
        add_filter( 'codela_brain_manual_module_action', [ $this, 'action' ], 10, 3 );
        if ( ! is_admin() || wp_doing_cron() ) { return; }
        add_action( 'admin_init', [ Store::class, 'install' ] );
        add_action( 'admin_post_codela_growth_prepare', [ $this, 'prepare' ] );
        add_action( 'admin_post_codela_growth_preferences', [ $this, 'save_preferences' ] );
        add_action( 'admin_post_codela_growth_settings', [ $this, 'save_identity' ] );
        add_action( 'admin_post_codela_growth_discovery', [ $this, 'save_discovery' ] );
        add_action( 'admin_post_codela_growth_run', [ $this, 'run_discovery' ] );
        add_action( 'admin_post_codela_growth_inbox', [ $this, 'save_inbox' ] );
        add_action( 'admin_post_codela_growth_edit_reply', [ $this, 'edit_reply' ] );
        add_action( 'admin_post_codela_growth_archive', [ $this, 'archive' ] );
        add_action( 'admin_post_codela_growth_sending', [ $this, 'save_sending' ] );
        add_action( 'admin_post_codela_growth_edit_draft', [ $this, 'edit_draft' ] );
        add_action( 'admin_post_codela_growth_defaults', [ $this, 'restore_defaults' ] );
        add_action( 'admin_post_codela_growth_research', [ $this, 'research' ] );
        add_action( 'admin_post_codela_growth_dot_preview', [ $this, 'dot_preview' ] );
        add_action( 'admin_post_codela_growth_dot_commit', [ $this, 'dot_commit' ] );
        add_action( 'admin_post_codela_growth_dot_mail', [ $this, 'dot_mail' ] );
        add_action( 'admin_post_codela_growth_external_mode', [ $this, 'external_mode' ] );
        add_action( 'admin_post_codela_growth_connection', [ $this, 'connection' ] );
    }

    public static function available(): bool {
        return function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'customer-acquisition' ) && current_user_can( 'manage_options' );
    }

    public static function external_only(): bool {
        // Upgrades and new installs use Dot immediately. An explicit rollback is preserved.
        return (bool) get_option( 'codela_growth_external_only', 1 );
    }

    public function external_mode(): void {
        $this->authorize( 'codela_growth_external_mode' );
        $mode = self::field( 'external_only' );
        if ( ! in_array( $mode, [ '0', '1' ], true ) ) {
            $this->finish( new \WP_Error( 'dot_mode', 'Geçerli bir çalışma modu seçin.' ) );
        }
        $this->finish( self::set_external_mode( '1' === $mode ) );
    }

    public static function set_external_mode( bool $enabled ) {
        if ( ! self::available() || ! Store::ready() ) { return new \WP_Error( 'dot_forbidden', 'Yönetici yetkisi gerekli.' ); }
        $owner = CostGuard::claim_discovery( 'codela_growth_discovery_lock' );
        if ( ! $owner ) { return new \WP_Error( 'dot_busy', 'Keşif çalışıyor; tekrar deneyin.' ); }
        try {
            update_option( 'codela_growth_external_only', $enabled ? 1 : 0, false );
            if ( self::external_only() !== $enabled ) { return new \WP_Error( 'dot_save', 'Geçiş kaydedilemedi.' ); }
            Automation::schedule();
            Inbox::schedule();
        } finally { CostGuard::release_discovery( 'codela_growth_discovery_lock', $owner ); }
        return $enabled ? 'Dış kaynak modu etkin. Yalnızca onaylı e-posta gönderimi kullanılabilir.' : 'Önceki keşif ayarları geri yüklendi.';
    }

    public function dot_mail(): void {
        $this->authorize( 'codela_growth_dot_mail' );
        $this->finish( DotImport::prepare_mail( self::field( 'research_id' ), self::field( 'dot_mail_token' ), self::field( 'basis' ), '1' === self::field( 'eligibility' ) ) );
    }

    public static function identity_overrides(): array {
        $saved = get_option( 'codela_growth_identity', [] );
        $result = array_fill_keys( [ 'name', 'registration', 'address', 'email', 'website' ], '' );
        foreach ( $result as $key => $unused ) {
            if ( is_array( $saved ) && is_string( $saved[$key] ?? null ) ) { $result[$key] = trim( $saved[$key] ); }
        }
        return $result;
    }

    public static function identity(): array {
        $contact = function_exists( 'codela_public_contact' ) ? codela_public_contact() : [];
        $contact = is_array( $contact ) ? $contact : [];
        $address = [];
        foreach ( [ 'street', 'district', 'region', 'country' ] as $key ) {
            if ( is_string( $contact[$key] ?? null ) && trim( $contact[$key] ) !== '' ) { $address[] = trim( $contact[$key] ); }
        }
        $email = is_string( $contact['email'] ?? null ) && is_email( $contact['email'] ) ? $contact['email'] : '';
        $identity = [ 'name' => (string) get_option( 'blogname', '' ), 'registration' => '', 'address' => implode( ', ', array_unique( $address ) ), 'email' => $email, 'website' => function_exists( 'home_url' ) ? home_url( '/' ) : '' ];
        foreach ( self::identity_overrides() as $key => $value ) { if ( '' !== $value ) { $identity[$key] = $value; } }
        return $identity;
    }

    private static function field( string $key ): string {
        return isset( $_POST[$key] ) && is_string( $_POST[$key] ) ? wp_unslash( $_POST[$key] ) : '';
    }

    private function finish( $result ): void {
        set_transient( 'codela_growth_notice_' . get_current_user_id(), [ 'error' => is_wp_error( $result ), 'text' => is_wp_error( $result ) ? $result->get_error_message() : (string) $result ], 60 );
        $sections = [ 'codela_growth_prepare' => 'companies', 'codela_growth_edit_draft' => 'companies', 'codela_growth_edit_reply' => 'companies', 'codela_growth_archive' => 'companies', 'codela_growth_settings' => 'mail', 'codela_growth_inbox' => 'mail', 'codela_growth_sending' => 'mail', 'codela_growth_discovery' => 'discovery', 'codela_growth_run' => 'discovery', 'codela_growth_defaults' => 'discovery', 'codela_growth_research' => 'companies', 'codela_growth_dot_preview' => 'companies', 'codela_growth_dot_commit' => 'companies', 'codela_growth_dot_mail' => 'companies', 'codela_growth_connection' => 'connections' ];
        $section = $sections[ self::field( 'action' ) ] ?? 'discovery';
        if ( 'codela_growth_run' === self::field( 'action' ) && '1' === self::field( 'growth_return_brain' ) ) { $section = 'companies'; }
        wp_safe_redirect( self::settings_url( $section ) );
        exit;
    }

    public static function settings_url( string $section = 'discovery' ): string {
        if ( 'companies' === $section ) {
            return add_query_arg( [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'customer-acquisition' ], admin_url( 'admin.php' ) );
        }
        return add_query_arg( [ 'page' => 'codela-commerce-toolkit', 'view' => 'settings', 'tab' => 'customer-acquisition' ], admin_url( 'admin.php' ) );
    }

    public function restore_defaults(): void {
        $this->authorize( 'codela_growth_defaults' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        $current = Automation::config();
        $defaults = Automation::defaults();
        // Only target queries, services and batch are reset. Preserve credentials,
        // data source, legal rights, enable switches and all correspondence.
        foreach ( [ 'queries', 'targets', 'services', 'batch' ] as $key ) { $current[$key] = $defaults[$key]; }
        update_option( 'codela_growth_discovery', $current, false );
        $this->finish( 'Hedef sektörler, hizmetler ve çalışma limiti varsayılan değerlere döndürüldü.' );
    }

    private function authorize( string $nonce ): void {
        if ( ! self::available() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'Yetkisiz işlem.', '', [ 'response' => 403 ] ); }
        check_admin_referer( $nonce );
    }

    public function connection(): void {
        $this->authorize( 'codela_growth_connection' );
        if ( ! is_ssl() ) { $this->finish( new \WP_Error( 'growth_api_https', 'API anahtarları yalnızca HTTPS yönetim panelinden yönetilebilir.' ) ); }
        $provider = self::field( 'provider' );
        $operation = self::field( 'operation' );
        if ( self::external_only() && ( 'smtp' !== $provider || 'resume_cost' !== $operation ) ) { $this->finish( new \WP_Error( 'dot_external_only', 'Harici araştırma ve yapay zekâ bağlantıları kapalı.' ) ); }
        if ( 'resume_cost' === $operation ) { $this->finish( CostGuard::resume( $provider ) ); }
        if ( 'select_ai' === $operation ) {
            if ( ! in_array( $provider, [ 'gemini', 'local' ], true ) ) { $this->finish( new \WP_Error( 'growth_ai_provider', 'Geçersiz yapay zekâ sağlayıcısı.' ) ); }
            update_option( 'codela_growth_ai_provider', $provider, false );
            $this->finish( 'Yapay zekâ sağlayıcısı kaydedildi. Otomatik ücretli geçiş yok.' );
        }
        if ( ! isset( Connections::catalog()[$provider] ) ) { $this->finish( new \WP_Error( 'growth_api_provider', 'Geçersiz bağlantı.' ) ); }
        if ( 'save' === $operation || 'save_test' === $operation ) {
            $result = Connections::save( $provider, self::field( 'api_key' ) );
            if ( is_wp_error( $result ) || 'save' === $operation ) { $this->finish( $result ); }
        } elseif ( 'remove' === $operation ) { $this->finish( Connections::remove( $provider ) ); }
        elseif ( 'test' !== $operation ) { $this->finish( new \WP_Error( 'growth_api_operation', 'Geçersiz işlem.' ) ); }
        $this->finish( Connections::test( $provider ) );
    }

    public function save_identity(): void {
        $this->authorize( 'codela_growth_settings' );
        $identity = [
            'name' => sanitize_text_field( self::field( 'sender_name' ) ),
            'registration' => sanitize_text_field( self::field( 'sender_registration' ) ),
            'address' => sanitize_textarea_field( self::field( 'sender_address' ) ),
            'email' => sanitize_email( self::field( 'sender_email' ) ),
            'website' => esc_url_raw( self::field( 'sender_website' ), [ 'https' ] ),
        ];
        if ( ( '' !== self::field( 'sender_email' ) && ! is_email( $identity['email'] ) ) || ( '' !== self::field( 'sender_website' ) && ! SiteReview::url( $identity['website'] ) ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_identity', 'Girilen e-posta veya HTTPS web sitesi geçersiz. Alanları boş da bırakabilirsiniz.' ) );
        }
        update_option( 'codela_growth_identity', $identity, false );
        $this->finish( 'Gönderen bilgileri kaydedildi. Önceden hazırlanan taslaklar değiştirilmedi.' );
    }

    private static function line_fields( string $key ): string {
        // Existing clients may still submit the previous newline-separated field.
        $raw = $_POST[ $key ] ?? '';
        if ( ! is_array( $raw ) ) { return sanitize_textarea_field( self::field( $key ) ); }
        $lines = [];
        foreach ( array_slice( $raw, 0, 100 ) as $line ) {
            if ( ! is_string( $line ) ) { continue; }
            $line = sanitize_text_field( wp_unslash( $line ) );
            if ( '' !== $line ) { $lines[] = $line; }
        }
        return implode( "\n", array_unique( $lines ) );
    }

    private static function discovery_input() {
        $s = [
            'enabled' => ( 'start' === self::field( 'operation' ) || '1' === self::field( 'discovery_enabled' ) ) ? 1 : 0,
            'provider' => 'feed' === self::field( 'discovery_provider' ) ? 'feed' : 'openmap',
            'feed_url' => esc_url_raw( self::field( 'feed_url' ), [ 'https' ] ),
            'queries' => '',
            'targets' => [],
            'rights' => sanitize_textarea_field( self::field( 'rights' ) ),
            'services' => self::line_fields( 'services' ),
            'batch' => max( 1, min( 3, absint( self::field( 'batch' ) ) ) ),
        ];
        foreach ( Targets::catalog() as $key => $item ) {
            $s['targets'][$key] = [ 'enabled' => '1' === self::field( 'target_enabled_' . $key ) ? 1 : 0, 'weight' => max( 1, min( 10, absint( self::field( 'target_weight_' . $key ) ) ) ), 'queries' => self::line_fields( 'target_queries_' . $key ) ];
        }
        if ( $s['enabled'] && CostGuard::status( $s['provider'] )['reason'] ) { return new \WP_Error( 'growth_cost_policy', CostGuard::status( $s['provider'] )['reason'] ); }
        if ( $s['enabled'] && ! Automation::source_ready( $s ) ) {
            return new \WP_Error( 'customer-acquisition_source', 'En az bir hizmet seçin. Özel kaynak kullanıyorsanız izinli adresi de tanımlayın.' );
        }
        return $s;
    }

    public function save_preferences(): void {
        $this->authorize( 'codela_growth_preferences' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        $this->finish( $this->persist_preferences() );
    }

    // Validate the complete form before changing settings or scheduling work.
    private function persist_preferences() {
        $discovery = self::discovery_input();
        if ( is_wp_error( $discovery ) ) { return $discovery; }
        $ai = self::field( 'ai_provider' );
        if ( ! in_array( $ai, [ 'local', 'gemini' ], true ) ) { return new \WP_Error( 'growth_ai_provider', 'Geçersiz taslak sağlayıcısı.' ); }
        $polling = '1' === self::field( 'inbox_enabled' );
        if ( $polling && CostGuard::status( 'imap' )['reason'] ) { return new \WP_Error( 'growth_cost_policy', CostGuard::status( 'imap' )['reason'] ); }
        if ( $polling && ! Inbox::credentials_available() ) { return new \WP_Error( 'growth_inbox', 'Yanıt takibi için IMAP bağlantısı gerekli.' ); }
        $sending = '1' === self::field( 'sending_enabled' );
        $included = '1' === self::field( 'smtp_included' );
        if ( ( $sending || $included ) && ! is_email( self::identity()['email'] ) ) { return new \WP_Error( 'growth_sender', 'İletişim ayarlarında geçerli bir e-posta ekleyin.' ); }
        // The cost guard must evaluate the submitted attestation. Restore it if
        // validation fails; no discovery/inbox event or outbound mail is started.
        $previous = get_option( 'codela_growth_smtp_included', null );
        $confirmed = CostGuard::confirm_smtp( $included );
        $reason = $confirmed ? ( $sending ? CostGuard::status( 'smtp' )['reason'] : '' ) : 'Posta hizmeti onayı kaydedilemedi.';
        if ( $reason ) {
            if ( null === $previous ) { delete_option( 'codela_growth_smtp_included' ); }
            else { update_option( 'codela_growth_smtp_included', $previous, false ); }
            return new \WP_Error( 'growth_cost_policy', $reason );
        }
        update_option( 'codela_growth_discovery', $discovery, false );
        update_option( 'codela_growth_sending_enabled', $sending ? 1 : 0, false );
        update_option( 'codela_growth_inbox_enabled', $polling ? 1 : 0, false );
        update_option( 'codela_growth_ai_provider', $ai, false );
        Automation::schedule();
        Inbox::schedule();
        if ( $discovery['enabled'] && 'start' === self::field( 'operation' ) ) {
            wp_schedule_single_event( time() + 1, 'codela_growth_discover_now' );
            return 'Ayarlar kaydedildi. Keşif başlatıldı.';
        }
        return 'Ayarlar kaydedildi.';
    }

    public function save_discovery(): void {
        $this->authorize( 'codela_growth_discovery' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        $s = self::discovery_input();
        if ( is_wp_error( $s ) ) { $this->finish( $s ); }
        update_option( 'codela_growth_discovery', $s, false );
        Automation::schedule();
        if ( $s['enabled'] && 'start' === self::field( 'operation' ) ) {
            wp_schedule_single_event( time() + 1, 'codela_growth_discover_now' );
            $this->finish( 'Keşif başlatıldı. Hiçbir e-posta otomatik gönderilmez.' );
        }
        $this->finish( 'Keşif ayarları kaydedildi.' );
    }

    public function dot_preview(): void {
        $this->authorize( 'codela_growth_dot_preview' );
        $preview = DotImport::preview( self::field( 'dot_json' ) );
        delete_transient( DotImport::preview_key() );
        if ( is_wp_error( $preview ) ) { $this->finish( $preview ); }
        if ( ! set_transient( DotImport::preview_key(), $preview, 10 * MINUTE_IN_SECONDS ) ) {
            $this->finish( new \WP_Error( 'dot_preview', 'Önizleme kaydedilemedi.' ) );
        }
        $this->finish( 'Önizleme hazır; hiçbir aday kaydedilmedi.' );
    }

    public function dot_commit(): void {
        $this->authorize( 'codela_growth_dot_commit' );
        $preview = get_transient( DotImport::preview_key() );
        $selected = isset( $_POST['dot_selected'] ) && is_array( $_POST['dot_selected'] ) ? wp_unslash( $_POST['dot_selected'] ) : [];
        $result = DotImport::commit( is_array( $preview ) ? $preview : [], $selected, self::field( 'dot_token' ), '1' === self::field( 'dot_confirm' ) );
        if ( is_wp_error( $result ) ) { $this->finish( $result ); }
        delete_transient( DotImport::preview_key() );
        $this->finish( sprintf( '%d aday eklendi, %d zaten kayıtlı. İleti veya taslak oluşturulmadı.', $result['added'], $result['duplicates'] ) );
    }

    public function research(): void {
        $this->authorize( 'codela_growth_research' );
        $owner = CostGuard::claim_discovery( 'codela_growth_discovery_lock' );
        if ( ! $owner ) { $this->finish( new \WP_Error( 'customer-acquisition_busy', 'Keşif çalışıyor; işlem tamamlanınca yeniden deneyin.' ) ); }
        $result = 'İnceleme kaydı güncellendi; ileti oluşturulmadı.';
        try {
            $id = self::field( 'research_id' );
            if ( preg_match( '/^[a-f0-9]{64}$/D', $id ) ) { Store::research_remove( $id ); }
            elseif ( self::external_only() ) { $result = new \WP_Error( 'dot_external_only', 'Yeni firmaları Onaylı adayları aktar işlemiyle ekleyin.' ); }
            elseif ( ! Store::research_add( self::field( 'research_name' ), self::field( 'research_sector' ), self::field( 'research_service' ) ) ) { $result = new \WP_Error( 'customer-acquisition_research', 'Firma adı ve geçerli hizmet gerekli veya kayıt zaten var.' ); }
        } finally { CostGuard::release_discovery( 'codela_growth_discovery_lock', $owner ); }
        $this->finish( $result );
    }

    public function run_discovery(): void {
        $this->authorize( 'codela_growth_run' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        $s = Automation::config();
        if ( empty( $s['enabled'] ) || ! Automation::source_ready( $s ) || ! Store::ready() ) { $this->finish( new \WP_Error( 'customer-acquisition_disabled', 'Önce izinli keşif kaynağını ve modül ayarlarını kontrol edin.' ) ); }
        $map = 'openmap' === $s['provider'];
        $pending = $map && Store::research_pending( $s['targets'] );
        $reason = $map ? Automation::map_wait_reason() : CostGuard::status( $s['provider'] )['reason'];
        if ( $reason && ! $pending ) { $this->finish( new \WP_Error( 'growth_cost_policy', $reason ) ); }
        if ( CostGuard::discovery_busy( 'codela_growth_discovery_lock' ) ) { $this->finish( new \WP_Error( 'customer-acquisition_busy', 'Keşif kilidi etkin; işlem devam ediyor olabilir.' ) ); }
        if ( wp_next_scheduled( 'codela_growth_discover_now' ) ) { $this->finish( 'Keşif zaten sırada; gönderim yapılmayacak.' ); }
        $queued = wp_schedule_single_event( time() + 1, 'codela_growth_discover_now', [], true );
        if ( is_wp_error( $queued ) || ! $queued ) { $this->finish( new \WP_Error( 'customer-acquisition_schedule', 'Keşif sıraya alınamadı. WP-Cron ayarlarını kontrol edin.' ) ); }
        $this->finish( 'Keşif görevi sıraya alındı; gönderim yapılmayacak.' );
    }

    public function save_inbox(): void {
        $this->authorize( 'codela_growth_inbox' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        $enabled = '1' === self::field( 'inbox_enabled' );
        if ( $enabled && CostGuard::status( 'imap' )['reason'] ) { $this->finish( new \WP_Error( 'growth_cost_policy', CostGuard::status( 'imap' )['reason'] ) ); }
        if ( $enabled && ! Inbox::credentials_available() ) { $this->finish( new \WP_Error( 'customer-acquisition_inbox', 'Ayrı ve doğrulanmış IMAP posta kutusu ile PHP IMAP desteği gerekli.' ) ); }
        update_option( 'codela_growth_inbox_enabled', $enabled ? 1 : 0, false );
        Inbox::schedule();
        $this->finish( 'Gelen kutusu ayarı kaydedildi.' );
    }

    public function save_sending(): void {
        $this->authorize( 'codela_growth_sending' );
        $enabled = '1' === self::field( 'sending_enabled' );
        $identity = self::identity();
        // In external-only mode enabling the single switch explicitly confirms
        // use of the existing non-metered SMTP service. Turning it off never
        // deletes the earlier attestation; server policy and quotas still apply.
        $confirm = self::external_only()
            ? ( ! $enabled || CostGuard::confirm_smtp( true ) )
            : CostGuard::confirm_smtp( '1' === self::field( 'smtp_included' ) );
        if ( ! $confirm ) {
            update_option( 'codela_growth_sending_enabled', 0, false );
            $this->finish( new \WP_Error( 'growth_cost_policy', 'Önce gönderen e-postasını kaydedin. Gönderim kapalı.' ) );
        }
        if ( ! CostGuard::smtp_included() ) { update_option( 'codela_growth_sending_enabled', 0, false ); }
        if ( $enabled && CostGuard::status( 'smtp' )['reason'] ) { $this->finish( new \WP_Error( 'growth_cost_policy', CostGuard::status( 'smtp' )['reason'] ) ); }
        if ( $enabled && ! is_email( $identity['email'] ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_sender', 'Gönderim için iletişim ayarlarında veya isteğe bağlı gönderen ayarında geçerli bir e-posta gerekli.' ) );
        }
        update_option( 'codela_growth_sending_enabled', $enabled ? 1 : 0, false );
        $this->finish( 'Gönderim izni kaydedildi. Her ileti ayrıca Brain onayı gerektirir.' );
    }

    public function archive(): void {
        $this->authorize( 'codela_growth_archive' );
        $row = Store::get( absint( self::field( 'lead_id' ) ) );
        if ( ! $row || ! hash_equals( self::revision( $row ), self::field( 'revision' ) ) || ! Store::archive( $row ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_archive', 'Kayıt arşivlenemedi; güncel durumu kontrol edin.' ) );
        }
        $this->finish( 'İletişim ve firma verileri temizlendi. Tekrar iletişimi engelleyen özet kimlik saklandı.' );
    }

    public function edit_draft(): void {
        $this->authorize( 'codela_growth_edit_draft' );
        $row = Store::get( absint( self::field( 'lead_id' ) ) );
        $subject = sanitize_text_field( self::field( 'draft_subject' ) );
        $body = sanitize_textarea_field( self::field( 'draft_body' ) );
        if ( ! $row || 'pending' !== $row->status || ! $subject || strlen( $subject ) > 190 || ! $body || strlen( $body ) > 8000 || ! hash_equals( self::revision( $row ), self::field( 'revision' ) ) || ! Store::edit_draft( $row, $subject, $body ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_draft', 'Taslak güncellenemedi.' ) );
        }
        $this->finish( 'Taslak güncellendi. Brain onayı yeniden gerekli.' );
    }

    public function edit_reply(): void {
        $this->authorize( 'codela_growth_edit_reply' );
        $id = absint( self::field( 'lead_id' ) );
        $row = Store::get( $id );
        $body = sanitize_textarea_field( self::field( 'reply_draft' ) );
        if ( ! $row || 'reply_pending' !== $row->status || ! $body || strlen( $body ) > 8000 || ! hash_equals( self::revision( $row ), self::field( 'revision' ) ) || ! Store::edit_reply( $row, $body ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_reply', 'Cevap taslağı değiştirilemedi; kaydı yenileyin.' ) );
        }
        $this->finish( 'Cevap güncellendi. Yeni onay Brain ekranında gerekli.' );
    }

    public static function current_revision( object $row ): string {
        return self::revision( $row );
    }

    public function prepare(): void {
        $this->authorize( 'codela_growth_prepare' );
        if ( self::external_only() ) { $this->finish( new \WP_Error( 'dot_external_only', 'Dış kaynak modunda bu işlem kapalı.' ) ); }
        if ( ! Store::ready() ) { $this->finish( new \WP_Error( 'customer-acquisition_db', 'Kayıt tablosu hazır değil.' ) ); }
        $identity = self::identity();
        $name = sanitize_text_field( self::field( 'company' ) );
        $website = SiteReview::url( self::field( 'website' ) );
        $source = SiteReview::url( self::field( 'source' ) );
        $email = strtolower( sanitize_email( self::field( 'recipient' ) ) );
        $basis = sanitize_textarea_field( self::field( 'basis' ) );
        $sector = sanitize_text_field( self::field( 'sector' ) );
        if ( ! $name || ! $website || ! $source || ! $basis || '1' !== self::field( 'eligibility' ) || ! SiteReview::corporate_email( $email, $website ) || SiteReview::host( $source ) !== SiteReview::host( $website ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_candidate', 'Doğrulanmış işletme, kurumsal e-posta kaynağı ve iletişim uygunluğu kaydı gerekli.' ) );
        }
        if ( Targets::excluded_domain( SiteReview::host( $website ) ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_target_excluded', 'Firma hedef kitle dışında.' ) );
        }
        if ( Store::exists( SiteReview::host( $website ), $email ) ) {
            $this->finish( new \WP_Error( 'customer-acquisition_duplicate', 'Bu alan adı veya adres daha önce kaydedilmiş. Tekrar iletişim oluşturulmadı.' ) );
        }
        $service = self::field( 'service' );
        if ( ! isset( Targets::catalog()[$service] ) ) { $service = ''; }
        $review = SiteReview::inspect( $website, $source, $email, $service );
        if ( is_wp_error( $review ) ) { $this->finish( $review ); }
        if ( 'software' === $service && ! SiteReview::specific( $review ) ) { $this->finish( new \WP_Error( 'customer-acquisition_software_evidence', 'Özel yazılım ihtiyacı doğrulanmadı; önce inceleme listesinde değerlendirin.' ) ); }
        $draft = Automation::draft( 'software' === $service ? array_values( array_filter( $review, static function ( $finding ) { return SiteReview::specific( [ $finding ] ); } ) ) : $review, Automation::config(), $identity, $service );
        $subject = $draft['subject'];
        $body = $draft['body'];
        $result = Store::insert( [
            'company' => substr( $name, 0, 180 ), 'domain' => SiteReview::host( $website ), 'email' => $email,
            'website' => $website, 'source_url' => $source, 'sector' => substr( $sector, 0, 100 ), 'service' => $service,
            'basis' => $basis, 'checked_by' => get_current_user_id(), 'checked_at' => time(),
            'findings' => implode( "\n", $review ), 'score' => Targets::score( $service, $review, false, SiteReview::specific( $review ) ), 'subject' => $subject, 'body' => $body,
            'reply_to' => $identity['email'], 'status' => 'pending',
        ] );
        $this->finish( $result );
    }

    private static function revision( object $row ): string {
        return hash( 'sha256', wp_json_encode( [ (int) $row->id, $row->email, $row->subject, $row->body, $row->reply_to, $row->basis, (int) $row->checked_at, $row->status, $row->reply_fingerprint ?? '', $row->reply_draft ?? '' ] ) );
    }

    public function tasks( $tasks, $limit ): array {
        if ( ! is_array( $tasks ) ) { $tasks = []; }
        if ( ! self::available() || ! Store::ready() ) { return $tasks; }
        foreach ( Store::pending( min( 20, max( 1, (int) $limit ) ) ) as $row ) {
            $id = (int) $row->id;
            $rev = self::revision( $row );
            $reply = 'reply_pending' === $row->status;
            if ( ! $reply && Targets::excluded_domain( (string) ( $row->domain ?? '' ) ) ) { continue; }
            $subject = $reply ? 'Re: ' . $row->subject : $row->subject;
            $body = $reply ? $row->reply_draft : $row->body;
            $payload = [ 'id' => $id, 'revision' => $rev, 'approval_nonce' => wp_create_nonce( 'codela_growth_' . $id . '_' . $rev ) ];
            $tasks[] = [
                'id' => 'customer-acquisition_' . $id . '_' . substr( $rev, 0, 12 ), 'module' => 'customer-acquisition',
                'title' => $row->company . ( $reply ? ' · Yanıt onayı' : ' · İleti onayı' ), 'desc' => $row->email . ' · ' . $subject,
                'icon' => 'mail', 'color' => 'var(--cdl-orange)', 'severity' => 'warning', 'category' => 'operations',
                'source' => 'Müşteri Kazanımı', 'reason' => $reply ? $row->reply_body : $row->findings, 'impact' => 'Gönderim yalnızca açık yönetici onayıyla yapılır.',
                'suggestion' => $body, 'last_seen_ts' => (int) $row->checked_at,
                'actions' => [
                    [ 'type' => 'primary', 'action' => 'customer-acquisition_send', 'label' => 'Onayla ve gönder', 'payload' => $payload,
                      'confirm' => "İYS kaydı, alıcı statüsü veya gerekli izin, ret kontrolü ve gönderenin hukuken gerekli tanıtıcı bilgileri mesajda doğrulanmalıdır (tacir için unvan ve MERSİS; esnaf için ad soyad ve ilgili kimlik/vergi numarası).\n\nAlıcı: " . $row->email . "\nKonu: " . $subject . "\n\n" . $body . "\n\nBu tek ileti için gönderen bilgilerini, ticari ileti uygunluğunu, güncel ret/İYS durumunu ve metni doğruladığınızı onaylıyor musunuz?" ],
                    [ 'type' => 'secondary', 'action' => 'customer-acquisition_skip', 'label' => 'Atla', 'payload' => $payload, 'confirm' => 'Bu işletmeye ileti gönderilmeyecek. Onaylıyor musunuz?' ],
                ],
            ];
        }
        return $tasks;
    }

    public function action( $result, $action, $payload ) {
        if ( ! in_array( $action, [ 'customer-acquisition_send', 'customer-acquisition_skip' ], true ) || null !== $result ) { return $result; }
        if ( ! self::available() || ! wp_doing_ajax() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'codela_brain_inline_action' !== self::field( 'action' ) ) {
            return new \WP_Error( 'customer-acquisition_forbidden', 'Brain yönetici onayı zorunlu.' );
        }
        $id = absint( $payload['id'] ?? 0 );
        $row = Store::get( $id );
        $rev = $row ? self::revision( $row ) : '';
        if ( ! $row || ! in_array( $row->status, [ 'pending', 'reply_pending' ], true ) || ! hash_equals( $rev, (string) ( $payload['revision'] ?? '' ) ) ||
            ! wp_verify_nonce( (string) ( $payload['approval_nonce'] ?? '' ), 'codela_growth_' . $id . '_' . $rev ) ) {
            return new \WP_Error( 'customer-acquisition_stale', 'Onay güncel değil. Brain ekranını yenileyin.' );
        }
        $reply = 'reply_pending' === $row->status;
        if ( ! $reply && 'customer-acquisition_send' === $action && Targets::excluded_domain( (string) ( $row->domain ?? '' ) ) ) {
            return new \WP_Error( 'customer-acquisition_target_excluded', 'Firma hedef kitle dışında; ileti gönderilmedi.' );
        }
        if ( 'customer-acquisition_skip' === $action ) {
            return Store::transition( $id, $row->status, $reply ? 'reply_skipped' : 'skipped', 0, $row ) ? [ 'message' => 'İşletme atlandı; ileti gönderilmedi.' ] : new \WP_Error( 'customer-acquisition_locked', 'Kayıt başka bir işlemde.' );
        }
        if ( ! get_option( 'codela_growth_sending_enabled', 0 ) ) {
            return new \WP_Error( 'customer-acquisition_paused', 'Gönderim kapalı. Modül ayarlarını kontrol edin.' );
        }
        $current_email = self::identity()['email'];
        if ( ! is_email( $current_email ) || ! is_email( $row->reply_to ) || strtolower( $current_email ) !== strtolower( $row->reply_to ) ) {
            return new \WP_Error( 'customer-acquisition_sender', 'Yanıt e-postası eksik veya değişmiş. Gönderen ayarını kontrol edip taslağı yeniden kaydedin.' );
        }
        if ( ! SiteReview::corporate_email( $row->email, $row->website ) || ( ! $reply && time() - (int) $row->checked_at > 7 * DAY_IN_SECONDS ) ) {
            return new \WP_Error( 'customer-acquisition_eligibility', 'İletişim uygunluğu geçersiz veya 7 günü aşmış. Gönderim durduruldu.' );
        }
        if ( CostGuard::status( 'smtp' )['reason'] ) { return new \WP_Error( 'growth_cost_policy', CostGuard::status( 'smtp' )['reason'] ); }
        // Atomic state claim BEFORE the irreversible SMTP call. A failed or
        // uncertain attempt is never automatically retried.
        if ( ! Store::transition( $id, $row->status, $reply ? 'reply_sending' : 'sending', get_current_user_id(), $row ) ) {
            return new \WP_Error( 'customer-acquisition_locked', 'Bu ileti zaten işlenmiş veya başka bir işlemde.' );
        }
        try {
            $accepted = CostGuard::run( 'smtp', static function () use ( $row, $reply ) {
                return wp_mail( $row->email, $reply ? 'Re: ' . $row->subject : $row->subject, $reply ? $row->reply_draft : $row->body, [ 'Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $row->reply_to ] );
            } );
            $accepted = true === $accepted;
        } catch ( \Throwable $e ) {
            $accepted = false;
        }
        if ( ! Store::transition( $id, $reply ? 'reply_sending' : 'sending', $reply ? ( $accepted ? 'reply_accepted' : 'reply_uncertain' ) : ( $accepted ? 'accepted' : 'uncertain' ) ) ) {
            return new \WP_Error( 'customer-acquisition_uncertain', 'Gönderim sonucu kaydedilemedi. Tekrar göndermeyin; posta kutusunu kontrol edin.' );
        }
        return $accepted ? [ 'message' => 'İleti WordPress posta sistemine teslim edildi. Alıcıya ulaşma durumu henüz doğrulanmadı.' ] : new \WP_Error( 'customer-acquisition_uncertain', 'Posta gönderimi doğrulanamadı. Tekrar gönderim kilitlendi; SMTP kayıtlarını inceleyin.' );
    }
}
