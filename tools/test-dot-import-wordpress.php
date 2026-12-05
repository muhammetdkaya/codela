<?php
/** Acceptance on a disposable real WordPress/MySQL install only. */
use Codela\Modules\CustomerAcquisition\DotImport;
use Codela\Modules\CustomerAcquisition\Store;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Automation;
use Codela\Modules\CustomerAcquisition\Inbox;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'http://127.0.0.1:8897' !== untrailingslashit( home_url() ) || '1' !== getenv( 'CODELA_DOT_CI' ) ) {
    throw new RuntimeException( 'Refuse non-CI site' );
}
function dot_check( $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
wp_set_current_user( 1 );
dot_check( codela_is_module_active( 'customer-acquisition' ), 'Native registry activation' );
dot_check( class_exists( DotImport::class ) && Module::available(), 'Native module loaded for administrator' );
Store::install();
dot_check( Store::ready(), 'Real database schema installed' );
dot_check( ! Store::research() && ! Store::recent(), 'Empty disposable site' );

$http_calls = $mail_calls = 0;
add_filter( 'pre_http_request', static function () use ( &$http_calls ) { ++$http_calls; return new WP_Error( 'ci_network_blocked', 'Unexpected HTTP call' ); }, 1 );
add_filter( 'pre_wp_mail', static function () use ( &$mail_calls ) { ++$mail_calls; return false; }, 1 );

// Upgrade an existing installation with discovery enabled and work already scheduled.
$legacy_config = [ 'enabled' => 1, 'provider' => 'openmap' ];
update_option( 'codela_growth_discovery', $legacy_config, false );
update_option( 'codela_growth_inbox_enabled', 1, false );
wp_schedule_event( time() + 600, 'hourly', Automation::HOOK );
wp_schedule_single_event( time() + 600, 'codela_growth_discover_now' );
wp_schedule_event( time() + 600, 'hourly', Inbox::HOOK );
$config = Automation::config();
dot_check( false === get_option( 'codela_growth_external_only', false ) && Module::external_only() && ! $config['enabled'], 'Upgrade defaults to Dot with an empty candidate list' );
Automation::tick();
Inbox::tick();
Automation::schedule();
Inbox::schedule();
dot_check( ! wp_next_scheduled( Automation::HOOK ) && ! wp_next_scheduled( 'codela_growth_discover_now' ) && ! wp_next_scheduled( Inbox::HOOK ), 'Existing queued and recurring legacy jobs retired' );
dot_check( $legacy_config === get_option( 'codela_growth_discovery' ) && ! $http_calls && ! $mail_calls, 'Stored discovery preferences preserved without outbound work' );
ob_start();
require CODELA_PLUGIN_DIR . 'modules/customer-acquisition/views/manage.php';
$empty_list = ob_get_clean();
dot_check( str_contains( $empty_list, 'Onaylı adayları aktar' ) && ! str_contains( $empty_list, 'value="codela_growth_run"' ), 'First visit shows Dot before any candidate is imported' );
dot_check( ! is_wp_error( Module::set_external_mode( false ) ) && ! Module::external_only(), 'Explicit rollback available on an empty list' );
dot_check( ! is_wp_error( Module::set_external_mode( true ) ) && Module::external_only(), 'Return to Dot without creating a candidate' );

$a = [ 'name' => 'Synthetic candidate A', 'website' => 'https://www.example.com/', 'service' => 'web', 'finding' => 'Synthetic evidence only', 'evidence_url' => 'https://example.com/fixture-evidence', 'approval_ref' => 'ci-approval-a' ];
$b = array_replace( $a, [ 'name' => 'Synthetic candidate B', 'website' => 'https://example.org/', 'approval_ref' => 'ci-approval-b' ] );
$invalid = array_replace( $b, [ 'evidence_url' => 'javascript:alert(1)' ] );
$missing = array_replace( $a, [ 'approval_ref' => '' ] );
$json = wp_json_encode( [ $a, $b, $invalid, $missing ] );
$preview = DotImport::preview( $json );
dot_check( is_array( $preview ) && array_column( $preview, 'state' ) === [ 'new', 'new', 'invalid', 'invalid' ], 'Real URL and approval validation' );
dot_check( ! Store::research(), 'Preview writes nothing' );
$token = DotImport::token( $preview );
dot_check( is_wp_error( DotImport::commit( $preview, [ '0' ], $token, false ) ), 'Explicit confirmation required' );
dot_check( is_wp_error( DotImport::commit( $preview, [ '2' ], $token, true ) ), 'Invalid selection rejected' );
dot_check( is_wp_error( DotImport::commit( $preview, [ '0' ], 'invalid', true ) ), 'Nonce rejected' );
$subscriber = wp_insert_user( [ 'user_login' => 'ci-subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ] );
dot_check( ! is_wp_error( $subscriber ), 'Subscriber fixture' );
wp_set_current_user( $subscriber );
dot_check( is_wp_error( DotImport::preview( $json ) ) && is_wp_error( DotImport::commit( $preview, [ '0' ], $token, true ) ), 'Real subscriber denied' );
wp_set_current_user( 0 );
dot_check( is_wp_error( DotImport::preview( $json ) ), 'Guest denied' );
wp_set_current_user( 1 );
$token = DotImport::token( $preview );
$result = DotImport::commit( $preview, [ '0' ], $token, true );
dot_check( is_array( $result ) && 1 === $result['added'] && 1 === count( Store::research() ), 'Only selected row persisted' );
$id = hash( 'sha256', 'example.com' );
wp_cache_delete( 'codela_growth_research', 'options' );
$rows = Store::research();
dot_check( isset( $rows[$id] ) && $rows[$id]['approved_by'] === 1 && $rows[$id]['dot_approved'] && ! $rows[$id]['queued'], 'Native persistent candidate and admin audit' );
dot_check( ! Store::recent() && ! Store::pending( 10 ) && ! Store::research_pending( $config['targets'], true ), 'No lead, draft or automated review' );
$again = DotImport::preview( wp_json_encode( [ array_replace( $a, [ 'website' => 'https://example.com/other' ] ), $b ] ) );
dot_check( is_array( $again ) && array_column( $again, 'state' ) === [ 'duplicate', 'new' ], 'Normalized domain deduplication' );
$replay = DotImport::commit( $preview, [ '0' ], $token, true );
dot_check( is_array( $replay ) && 0 === $replay['added'] && 1 === count( Store::research() ), 'Idempotent replay' );
$_GET = [ 'growth_research' => $id ];
ob_start();
require CODELA_PLUGIN_DIR . 'modules/customer-acquisition/views/manage.php';
$html = ob_get_clean();
$_GET = [];
dot_check( str_contains( $html, 'Kanıt bağlantısı' ) && str_contains( $html, 'https://example.com/fixture-evidence' ) && str_contains( $html, 'Dot · Aday' ), 'Native Brain candidate detail and evidence link' );
ob_start();
require CODELA_PLUGIN_DIR . 'modules/customer-acquisition/views/manage.php';
$list = ob_get_clean();
dot_check( str_contains( $list, 'Onaylı adayları aktar' ) && str_contains( $list, 'Synthetic candidate A' ) && ! str_contains( $list, 'Synthetic candidate B' ), 'Native Brain list shows only selected row' );
dot_check( $config === Automation::config() && 0 === $http_calls && 0 === $mail_calls, 'Discovery unchanged; zero outbound HTTP or mail' );
dot_check( ! Store::recent() && ! Store::pending( 10 ), 'No message approvals created' );

// External drafts are optional on import, but never become mail approvals automatically.
$ready = array_replace( $b, [ 'mail' => [ 'recipient' => 'info@example.org', 'contact_url' => 'https://example.org/contact', 'subject' => 'Synthetic ready subject', 'body' => "Synthetic plain text.\nSecond line." ] ] );
$bad_mail = $ready;
$bad_mail['mail']['recipient'] = 'person@example.org';
$wrong_source = $ready;
$wrong_source['mail']['contact_url'] = 'https://example.com/contact';
$batch = DotImport::preview( wp_json_encode( [ $ready, $bad_mail, $wrong_source ] ) );
dot_check( is_array( $batch ) && array_column( $batch, 'state' ) === [ 'new', 'invalid', 'invalid' ], 'Ready text and generic same-domain address validation' );
$added = DotImport::commit( $batch, [ '0' ], DotImport::token( $batch ), true );
dot_check( is_array( $added ) && 1 === $added['added'] && ! Store::pending( 10 ), 'Ready message stored as candidate, not a send approval' );
$legacy_ai = get_option( 'codela_growth_ai_provider', false );
wp_schedule_single_event( time() + 600, 'codela_growth_discover_now' );
wp_schedule_event( time() + 600, 'hourly', Automation::HOOK );
wp_set_current_user( $subscriber );
dot_check( is_wp_error( Module::set_external_mode( true ) ), 'Subscriber cannot change source mode' );
wp_set_current_user( 1 );
dot_check( ! is_wp_error( Module::set_external_mode( true ) ) && Module::external_only(), 'Admin enables external-only mode' );
dot_check( ! Automation::config()['enabled'] && ! wp_next_scheduled( Automation::HOOK ) && ! wp_next_scheduled( 'codela_growth_discover_now' ) && ! wp_next_scheduled( \Codela\Modules\CustomerAcquisition\Inbox::HOOK ), 'Discovery and inbox schedules disabled' );
dot_check( $legacy_config === get_option( 'codela_growth_discovery', [] ) && $legacy_ai === get_option( 'codela_growth_ai_provider', false ), 'Legacy configuration retained for rollback' );
ob_start();
require CODELA_PLUGIN_DIR . 'modules/customer-acquisition/views/settings.php';
$mail_settings = ob_get_clean();
dot_check( str_contains( $mail_settings, 'E-posta gönderimi' ) && ! str_contains( $mail_settings, 'name="ai_provider"' ) && ! str_contains( $mail_settings, 'name="discovery_enabled"' ) && ! str_contains( $mail_settings, 'name="inbox_enabled"' ) && ! str_contains( $mail_settings, 'name="smtp_included"' ) && str_contains( $mail_settings, 'name="sending_enabled"' ), 'Mail-only settings with a single sending switch' );
ob_start();
require CODELA_PLUGIN_DIR . 'modules/customer-acquisition/views/manage.php';
$external_list = ob_get_clean();
dot_check( ! str_contains( $external_list, 'value="codela_growth_run"' ) && ! str_contains( $external_list, 'value="codela_growth_prepare"' ), 'No legacy discovery or generated draft actions' );
update_option( 'codela_growth_identity', [ 'email' => 'sender@example.org' ], false );
$ready_id = hash( 'sha256', 'example.org' );
$ready_row = Store::research()[$ready_id];
$ready_nonce = DotImport::mail_token( $ready_id, $ready_row );
dot_check( is_wp_error( DotImport::prepare_mail( $ready_id, $ready_nonce, 'Synthetic legal confirmation', false ) ), 'Explicit mail eligibility approval required' );
dot_check( is_wp_error( DotImport::prepare_mail( $ready_id, 'bad', 'Synthetic legal confirmation', true ) ), 'Draft nonce required' );
dot_check( ! is_wp_error( DotImport::prepare_mail( $ready_id, $ready_nonce, 'Synthetic legal confirmation', true ) ), 'Prepare external draft without internal review or generation' );
$pending = Store::pending( 10 );
dot_check( 1 === count( $pending ) && $pending[0]->subject === $ready['mail']['subject'] && $pending[0]->body === $ready['mail']['body'] && 'pending' === $pending[0]->status, 'Exact imported text, awaiting separate Brain send approval' );
dot_check( ! isset( Store::research()[$ready_id] ) && is_wp_error( DotImport::prepare_mail( $ready_id, $ready_nonce, 'Synthetic legal confirmation', true ) ), 'No duplicate conversion' );
dot_check( ! get_option( 'codela_growth_sending_enabled', 0 ) && 0 === $mail_calls && 0 === $http_calls, 'No automatic email or HTTP calls' );
dot_check( ! is_wp_error( Module::set_external_mode( false ) ) && ! Module::external_only(), 'Reversible transition' );
WP_CLI::success( 'Real WordPress/MySQL Dot acceptance passed: selection, persistence, deduplication, permissions, evidence, external draft, mail-only settings, rollback, zero outbound calls.' );
