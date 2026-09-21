<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$codela_webhooks_state            = [ 'nodes' => [], 'edges' => [] ];
$codela_webhooks_seed             = [ 'nodes' => [], 'edges' => [] ];
$codela_webhooks_events           = \Codela\Modules\Webhooks\Module::get_registered_events();
$codela_webhooks_event_map        = \Codela\Modules\Webhooks\Module::get_flat_event_map();
$codela_webhooks_action_catalog   = \Codela\Modules\Webhooks\Module::get_runtime_action_catalog();
$codela_webhooks_view_data        = [];
$codela_webhooks_logs             = [];
$codela_webhooks_group_counts     = [];
$codela_webhooks_runtime_contract = [ 'native_channels' => [], 'native_events' => [], 'native_variant_count' => 0, 'native_event_summaries' => [], 'extension_hooks' => [], 'smoke_cases' => [] ];
$codela_webhooks_total_events     = 0;
$codela_webhooks_total_actions    = 0;
$codela_webhooks_total_groups     = 0;

try {
    $codela_webhooks_module           = \Codela\Modules\Webhooks\Module::instance();
    $codela_webhooks_view_data        = $codela_webhooks_module->get_manage_view_data();
    $codela_webhooks_state            = is_array( $codela_webhooks_view_data['state'] ?? null ) ? $codela_webhooks_view_data['state'] : $codela_webhooks_state;
    $codela_webhooks_seed             = is_array( $codela_webhooks_view_data['seed'] ?? null ) ? $codela_webhooks_view_data['seed'] : $codela_webhooks_seed;
    $codela_webhooks_events           = is_array( $codela_webhooks_view_data['events'] ?? null ) ? $codela_webhooks_view_data['events'] : $codela_webhooks_events;
    $codela_webhooks_event_map        = is_array( $codela_webhooks_view_data['event_map'] ?? null ) ? $codela_webhooks_view_data['event_map'] : $codela_webhooks_event_map;
    $codela_webhooks_action_catalog   = is_array( $codela_webhooks_view_data['action_catalog'] ?? null ) ? $codela_webhooks_view_data['action_catalog'] : $codela_webhooks_action_catalog;
    $codela_webhooks_logs             = is_array( $codela_webhooks_view_data['logs'] ?? null ) ? $codela_webhooks_view_data['logs'] : $codela_webhooks_logs;
    $codela_webhooks_group_counts     = is_array( $codela_webhooks_view_data['group_counts'] ?? null ) ? $codela_webhooks_view_data['group_counts'] : $codela_webhooks_group_counts;
    $codela_webhooks_runtime_contract = is_array( $codela_webhooks_view_data['runtime_contract'] ?? null ) ? $codela_webhooks_view_data['runtime_contract'] : $codela_webhooks_runtime_contract;
} catch ( \Throwable $e ) {
    if ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) {
        echo '<div class="cdl-notice cdl-notice-error cdl-mb-4"><strong>' . esc_html__( 'Webhooks canvas could not be initialized.', 'codela-commerce-toolkit' ) . '</strong><pre class="cdl-flowboard-error-pre">' . esc_html( $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() ) . '</pre></div>';
    }
}

$codela_webhooks_total_groups = count( $codela_webhooks_events );
foreach ( (array) $codela_webhooks_events as $codela_webhooks_group ) {
    $codela_webhooks_total_events += count( (array) ( $codela_webhooks_group['events'] ?? [] ) );
}
foreach ( (array) $codela_webhooks_action_catalog as $codela_webhooks_event_actions ) {
    $codela_webhooks_total_actions += count( (array) $codela_webhooks_event_actions );
}
?>
<div class="cdl-flowboard-page">

    <div class="cdl-flowboard-stage cdl-flowboard-stage--react">
        <div id="cdl-react-flow-app"></div>
    </div>
</div>

<?php
wp_add_inline_script(
    'codela-webhooks-flow-react-app',
    'window.CodelaCommerceToolkitCanvas=Object.assign(window.CodelaCommerceToolkitCanvas||{},' . wp_json_encode(
        [
            'state'         => $codela_webhooks_state,
            'seed'          => $codela_webhooks_seed,
            'events'        => $codela_webhooks_events,
            'actionCatalog' => $codela_webhooks_action_catalog,
        ],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) . ');',
    'before'
);
?>
