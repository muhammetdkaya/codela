<?php
/** Acceptance on a disposable real WordPress/MySQL install only. */
use Codela\Modules\CustomerAcquisition\DotImport;
use Codela\Modules\CustomerAcquisition\Store;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Automation;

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

// Keep the legacy discovery configuration intact during this pilot.
$config = Automation::config();
$http_calls = $mail_calls = 0;
add_filter( 'pre_http_request', static function () use ( &$http_calls ) { ++$http_calls; return new WP_Error( 'ci_network_blocked', 'Unexpected HTTP call' ); }, 1 );
add_filter( 'pre_wp_mail', static function () use ( &$mail_calls ) { ++$mail_calls; return false; }, 1 );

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
WP_CLI::success( 'Real WordPress/MySQL Dot acceptance passed: selection, persistence, deduplication, permissions, evidence, zero outbound calls.' );
