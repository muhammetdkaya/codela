<?php
namespace Codela\Modules\Webhooks;

use Codela\Core\ModuleBase;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\Module', false ) ) {
    return;
}

foreach ( [
    'class-canvas-graph-helper.php',
    'class-canvas-delivery.php',
    'class-canvas-state.php',
    'class-canvas-seed-builder.php',
    'class-canvas-dispatcher.php',
    'class-canvas-ajax-controller.php',
    'class-canvas-runtime.php',
    'class-canvas-merge-helper.php',
    'class-canvas-log-repository.php',
] as $codela_canvas_include ) {
    $codela_canvas_include_path = __DIR__ . '/includes/' . $codela_canvas_include;
    if ( file_exists( $codela_canvas_include_path ) ) {
        require_once $codela_canvas_include_path;
    }
}

class Module extends ModuleBase {

    protected $slug = 'webhooks';

    private const OPTION_STATE = 'codela_canvas_state';
    private const OPTION_STATE_VERSION = 'codela_canvas_state_version';
    private const OPTION_SHIPPED_SEED_SYNCED = 'codela_canvas_shipped_seed_synced';
    private const OPTION_SHIPPED_SEED_DEDUPED = 'codela_canvas_shipped_seed_deduped';
    private const OPTION_SHIPPED_EMAIL_SEED_SYNCED = 'codela_canvas_shipped_email_seed_synced';
    private const OPTION_SHIPPED_SEED_SCHEMA = 'codela_canvas_shipped_seed_schema';
    private const OPTION_CARGO_TRACKING_CUSTOMER_SEED_REMOVED = 'codela_canvas_cargo_tracking_customer_seed_removed';
    private const SHIPPED_SEED_SCHEMA_VERSION = 2;
    private const OPTION_LOGS = 'codela_webhooks_logs';
    private const MAX_FREE_EXTERNAL_NODES = PHP_INT_MAX;
    private const MAX_FREE_LOGS = 50;
    private const SAVE_NONCE        = 'codela_canvas_save_state';
    private const TEST_NONCE        = 'codela_canvas_test_node';
    private const CLEAR_LOGS_NONCE  = 'codela_canvas_clear_logs';
    private const STATE_VERSION = 15;


    private static function ensure_canvas_runtime_loaded(): bool {
        if ( class_exists( __NAMESPACE__ . '\CanvasRuntime', false ) ) {
            return true;
        }

        $runtime_file = __DIR__ . '/includes/class-canvas-runtime.php';
        if ( file_exists( $runtime_file ) ) {
            require_once $runtime_file;
        }

        return class_exists( __NAMESPACE__ . '\CanvasRuntime', false );
    }

    private static function ensure_canvas_helper_loaded( string $short_class, string $relative_file ): bool {
        $fqcn = __NAMESPACE__ . '\\' . $short_class;
        if ( class_exists( $fqcn, false ) ) {
            return true;
        }

        $path = __DIR__ . '/includes/' . ltrim( $relative_file, '/' );
        if ( file_exists( $path ) ) {
            require_once $path;
        }

        return class_exists( $fqcn, false );
    }

    public function init() {
        add_action( 'codela_canvas_deliver_external', [ $this, 'deliver_external' ], 10, 3 );
        add_action( 'codela_canvas_deliver_internal_email', [ $this, 'deliver_internal_email' ], 10, 3 );
        add_action( 'codela_canvas_action_order_status', [ $this, 'handle_canvas_order_status_action' ], 10, 3 );
        add_action( 'codela_canvas_action_order_note', [ $this, 'handle_canvas_order_note_action' ], 10, 3 );
        add_action( 'codela_canvas_action_order_meta', [ $this, 'handle_canvas_order_meta_action' ], 10, 3 );
        add_action( 'codela_canvas_action_order_meta_delete', [ $this, 'handle_canvas_order_meta_delete_action' ], 10, 3 );
        add_action( 'codela_canvas_action_customer_meta', [ $this, 'handle_canvas_customer_meta_action' ], 10, 3 );
        add_action( 'codela_canvas_action_customer_meta_delete', [ $this, 'handle_canvas_customer_meta_delete_action' ], 10, 3 );
        add_action( 'codela_canvas_action_wait', [ $this, 'handle_canvas_wait_action' ], 10, 3 );
        add_action( 'codela_canvas_resume_wait_action', [ $this, 'resume_canvas_wait_action' ], 10, 3 );
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'handle_order_created' ], 20, 3 );
        add_action( 'woocommerce_order_status_changed', [ $this, 'handle_order_status_changed' ], 20, 4 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_edit_assets' ] );

        add_action( 'wp_ajax_codela_canvas_save_state', [ $this, 'ajax_save_state' ] );
        add_action( 'wp_ajax_codela_canvas_reset_state', [ $this, 'ajax_reset_state' ] );
        add_action( 'wp_ajax_codela_canvas_test_node', [ $this, 'ajax_test_node' ] );
        add_action( 'wp_ajax_codela_canvas_clear_logs', [ $this, 'ajax_clear_logs' ] );
        add_action( 'admin_post_codela_webhook_log_clear_all', [ $this, 'handle_clear_logs' ] );
    }

    public function handle_clear_logs(): void {
        check_admin_referer( 'codela_webhook_log_action' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }
        update_option( 'codela_webhooks_logs', wp_json_encode( [] ), false );
        wp_safe_redirect( add_query_arg(
            [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'webhooks', 'wpc_cleared' => '1', '_wpnonce' => wp_create_nonce( 'codela_webhooks_manage_view' ) ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    public function enqueue_edit_assets(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only route flags only decide whether to enqueue webhooks editor assets.
        $page = sanitize_key( (string) wp_unslash( $_GET['page'] ?? '' ) );
        $tab  = sanitize_key( (string) wp_unslash( $_GET['tab'] ?? '' ) );
        $view = sanitize_key( (string) wp_unslash( $_GET['view'] ?? '' ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $is_webhooks_screen = false;

        if ( $page === 'codela-webhooks' ) {
            $is_webhooks_screen = true;
        } elseif ( $page === 'codela-commerce-toolkit' && $tab === 'webhooks' ) {
            $is_webhooks_screen = in_array( $view, [ '', 'settings' ], true );
        }

        if ( ! $is_webhooks_screen ) {
            return;
        }

        $react_style_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/CdlFlowReact.css';
        $vendor_style_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/vendor/reactflow.css';
        $vendor_script_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/vendor/reactflow.umd.js';
        $react_shim_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/react-shim.js';
        $elk_vendor_script_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/vendor/elk.bundled.js';

        wp_enqueue_style(
            'codela-webhooks-reactflow-vendor',
            CODELA_PLUGIN_URL . 'modules/webhooks/assets/vendor/reactflow.css',
            [ 'codela-admin' ],
            file_exists( $vendor_style_file ) ? filemtime( $vendor_style_file ) : CODELA_VERSION
        );

        wp_enqueue_style(
            'codela-webhooks-flow-react',
            CODELA_PLUGIN_URL . 'modules/webhooks/assets/CdlFlowReact.css',
            [ 'codela-webhooks-reactflow-vendor' ],
            file_exists( $react_style_file ) ? filemtime( $react_style_file ) : CODELA_VERSION
        );

        wp_enqueue_script(
            'codela-webhooks-react-shim',
            CODELA_PLUGIN_URL . 'modules/webhooks/assets/react-shim.js',
            [ 'wp-element' ],
            file_exists( $react_shim_file ) ? filemtime( $react_shim_file ) : CODELA_VERSION,
            true
        );

        wp_enqueue_script(
            'codela-webhooks-reactflow-vendor',
            CODELA_PLUGIN_URL . 'modules/webhooks/assets/vendor/reactflow.umd.js',
            [ 'codela-webhooks-react-shim' ],
            file_exists( $vendor_script_file ) ? filemtime( $vendor_script_file ) : CODELA_VERSION,
            true
        );

        // ELK artik sayfa yuklemesinde enqueue edilmiyor; ihtiyac duyuldugunda
        // CdlFlowReactApp.js icindeki loadElk() fonksiyonu tarafindan dinamik olarak yuklenir.

        $script_map = [
            'codela-webhooks-flow-react-adapter' => 'CdlFlowReactAdapter.js',
            'codela-webhooks-flow-react-nodes'   => 'CdlFlowReactNodes.js',
            'codela-webhooks-flow-react-ajax'    => 'CdlFlowReactAjax.js',
            'codela-webhooks-flow-react-app'     => 'CdlFlowReactApp.js',
        ];

        $dependencies = [ 'codela-webhooks-reactflow-vendor', 'wp-element' ];

        foreach ( $script_map as $handle => $file ) {
            $script_file = CODELA_PLUGIN_DIR . 'modules/webhooks/assets/' . $file;

            wp_enqueue_script(
                $handle,
                CODELA_PLUGIN_URL . 'modules/webhooks/assets/' . $file,
                $dependencies,
                file_exists( $script_file ) ? filemtime( $script_file ) : CODELA_VERSION,
                true
            );
        }

        wp_localize_script(
            'codela-webhooks-flow-react-app',
            'CodelaCommerceToolkitCanvas',
            [
                'nonce'         => wp_create_nonce( self::SAVE_NONCE ),
                'testNonce'     => wp_create_nonce( self::TEST_NONCE ),
                'isPro'         => function_exists( 'codela_is_pro' ) && codela_is_pro(),
                'maxFreeExternalNodes' => self::MAX_FREE_EXTERNAL_NODES,
                'upgradeUrl'    => function_exists( 'codela_get_upgrade_url' ) ? codela_get_upgrade_url( 'webhooks' ) : '',
                'ajaxurl'       => admin_url( 'admin-ajax.php' ),
                'logs'          => ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) ? codela_webhooks_get_logs() : [],
                'allEvents'     => array_keys( self::get_runtime_action_catalog() ),
                'tokenSchemaByEvent' => self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' )
                    ? array_reduce(
                        array_keys( self::get_runtime_action_catalog() ),
                        static function ( array $carry, $event_key ): array {
                            $carry[ (string) $event_key ] = CanvasDelivery::get_token_schema_for_event( (string) $event_key );
                            return $carry;
                        },
                        []
                    )
                    : [],
                'supportedInternalEvents' => self::get_supported_internal_events(),
                'internalRecipients' => self::get_default_internal_recipient_map(),
                'sharedVisibilityBuckets' => self::get_internal_notification_visibility_bucket_map(),
                'customActions' => self::get_module_bridge_custom_actions(),
                'orderStatuses' => $this->get_order_status_options(),
                'autosaveEnabled' => (bool) apply_filters( 'codela_webhooks_canvas_autosave_enabled', true ),
                'elkUrl'         => plugins_url( 'assets/vendor/elk.bundled.js', __FILE__ ),
                'settingsLinks' => [
                    'email'    => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=email' ),
                    'sms'      => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=sms' ),
                    'whatsapp' => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=whatsapp' ),
                ],
                'i18n'          => [
                    'saveFailed'                 => __( 'Canvas save failed.', 'codela-commerce-toolkit' ),
                    'saved'                      => __( 'Canvas saved.', 'codela-commerce-toolkit' ),
                    'canvasOverview'             => __( 'Canvas Overview', 'codela-commerce-toolkit' ),
                    'fallbackMode'               => __( 'Fallback mode', 'codela-commerce-toolkit' ),
                    'reactFlowUnavailable'       => __( 'React Flow unavailable', 'codela-commerce-toolkit' ),
                    'reactFlowLoadFailed'        => __( 'React Flow could not be loaded.', 'codela-commerce-toolkit' ),
                    'canvasDataEmpty'            => __( 'Canvas data unavailable.', 'codela-commerce-toolkit' ),
                    'proFeatureLocked'           => __( 'This node is available in Codela Pro.', 'codela-commerce-toolkit' ),
                    'noFreeVariantsAvailable'    => __( 'This node does not have a free-plan variant.', 'codela-commerce-toolkit' ),
                    'freePlanBadge'              => __( 'Free', 'codela-commerce-toolkit' ),
                    'proPlanBadge'               => __( 'Pro', 'codela-commerce-toolkit' ),
                    'lockedInFreePlan'           => __( 'Locked in free plan', 'codela-commerce-toolkit' ),
                    'partialFreeLabel'           => __( 'free', 'codela-commerce-toolkit' ),
                    'addItemWaitLabel'           => __( 'Wait', 'codela-commerce-toolkit' ),
                    'addItemWaitDesc'            => __( 'Pauses the flow and resumes it after the specified time', 'codela-commerce-toolkit' ),
                    'freeWebhookUsageLabel'      => __( 'used', 'codela-commerce-toolkit' ),
                    'freeWebhookPlanSummaryPrefix' => __( 'Free plan external webhooks', 'codela-commerce-toolkit' ),
                    'proPlanSummary'             => __( 'Pro plan active: all webhook nodes are available.', 'codela-commerce-toolkit' ),
                    'freeWebhookLimitReached'    => sprintf(
                        /* translators: %d: maximum number of external webhook nodes allowed in the free plan. */
                        __( 'The free version allows up to %d external webhook node.', 'codela-commerce-toolkit' ),
                        self::MAX_FREE_EXTERNAL_NODES
                    ),
                    'nodeCountSuffix'            => __( 'node', 'codela-commerce-toolkit' ),
                    'genericNodeLabel'           => __( 'Node', 'codela-commerce-toolkit' ),
                    'nodesLabel'                 => __( 'Nodes', 'codela-commerce-toolkit' ),
                    'edgesLabel'                 => __( 'Edges', 'codela-commerce-toolkit' ),
                    'selectPlaceholder'          => __( '—', 'codela-commerce-toolkit' ),
                    'unsavedChanges'             => __( 'Unsaved changes', 'codela-commerce-toolkit' ),
                    'allFlowsLabel'              => __( 'All Flows', 'codela-commerce-toolkit' ),
                    'focusSelectionLabel'        => __( 'Focus Selection', 'codela-commerce-toolkit' ),
                    'focusGroupLabel'            => __( 'Focus Group', 'codela-commerce-toolkit' ),
                    'insertNodeTitle'            => __( 'Insert node', 'codela-commerce-toolkit' ),
                    'insertTriggerNotAllowed'    => __( 'Trigger nodes can only be added at the start of a flow.', 'codela-commerce-toolkit' ),
                    'undoTitle'                  => __( 'Undo (Ctrl+Z)', 'codela-commerce-toolkit' ),
                    'redoTitle'                  => __( 'Redo (Ctrl+Shift+Z)', 'codela-commerce-toolkit' ),
                    'undoApplied'                => __( 'Undone', 'codela-commerce-toolkit' ),
                    'redoApplied'                => __( 'Redone', 'codela-commerce-toolkit' ),
                    'httpMethodLabel'            => __( 'HTTP Method', 'codela-commerce-toolkit' ),
                    'customHeadersLabel'         => __( 'Custom Headers', 'codela-commerce-toolkit' ),
                    'headerKeyPlaceholder'       => __( 'Header name', 'codela-commerce-toolkit' ),
                    'headerValuePlaceholder'     => __( 'Value', 'codela-commerce-toolkit' ),
                    'removeHeader'               => __( 'Remove header', 'codela-commerce-toolkit' ),
                    'addHeader'                  => __( 'Add header', 'codela-commerce-toolkit' ),
                    'bodyModeLabel'              => __( 'Request Body', 'codela-commerce-toolkit' ),
                    'bodyModeAuto'               => __( 'Auto (event payload as JSON)', 'codela-commerce-toolkit' ),
                    'bodyModeJsonTemplate'       => __( 'JSON template', 'codela-commerce-toolkit' ),
                    'bodyModeRaw'                => __( 'Raw body', 'codela-commerce-toolkit' ),
                    'bodyModeForm'               => __( 'Form-encoded', 'codela-commerce-toolkit' ),
                    'bodyTemplateLabel'          => __( 'Template', 'codela-commerce-toolkit' ),
                    'bodyTemplatePlaceholder'    => __( 'Use {{variable}} tokens', 'codela-commerce-toolkit' ),
                    'timeoutLabel'               => __( 'Timeout (seconds)', 'codela-commerce-toolkit' ),
                    'retryMaxLabel'              => __( 'Max retries', 'codela-commerce-toolkit' ),
                    'retryBackoffLabel'          => __( 'Retry backoff (seconds)', 'codela-commerce-toolkit' ),
                    'proOnlyFeature'             => __( 'Pro feature', 'codela-commerce-toolkit' ),
                    'upgradeCta'                 => __( 'Upgrade', 'codela-commerce-toolkit' ),
                    'insertVariableLabel'        => __( 'Insert variable', 'codela-commerce-toolkit' ),
                    'noTokensAvailable'          => __( 'No variables available (connect a trigger first)', 'codela-commerce-toolkit' ),
                    'rearrangeNodesTitle'        => __( 'Re-arrange nodes', 'codela-commerce-toolkit' ),
                    'arrangeAction'              => __( 'Arrange', 'codela-commerce-toolkit' ),
                    'openFullscreenTitle'        => __( 'Open canvas in full screen', 'codela-commerce-toolkit' ),
                    'exitFullscreenLabel'        => __( 'Exit Full Screen', 'codela-commerce-toolkit' ),
                    'fullscreenLabel'            => __( 'Full Screen', 'codela-commerce-toolkit' ),
                    'focusedTriggerLabel'        => __( 'Focused trigger', 'codela-commerce-toolkit' ),
                    'channelEmail'               => __( 'Email', 'codela-commerce-toolkit' ),
                    'recipientTypeLabel'         => __( 'Who should receive it?', 'codela-commerce-toolkit' ),
                    'addItemWebhookDesc'         => __( 'Sends POST data to an external URL', 'codela-commerce-toolkit' ),
                    'eventLabel'                 => __( 'Event', 'codela-commerce-toolkit' ),
                    'stateVariantSectionTitle'   => __( '1. Choose the flow', 'codela-commerce-toolkit' ),
                    'stateVariantSectionDesc'    => __( 'First choose which module state flow should run.', 'codela-commerce-toolkit' ),
                    'whichFlowShouldRunLabel'    => __( 'Which flow should run?', 'codela-commerce-toolkit' ),
                    'stateVariantLabelDesc'      => __( 'Choose which module state flow this node should run.', 'codela-commerce-toolkit' ),
                    'newStateSectionTitle'       => __( '2. Set the new state', 'codela-commerce-toolkit' ),
                    'fillRequiredFieldsForFlow'  => __( 'Fill in the required fields for the selected flow.', 'codela-commerce-toolkit' ),
                    'ticketStatusVariantSectionDesc' => __( 'First choose which ticket status flow should run.', 'codela-commerce-toolkit' ),
                    'orderCartStatusVariantSectionDesc' => __( 'First choose which status flow should run.', 'codela-commerce-toolkit' ),
                    'ticketStatusVariantLabelDesc' => __( 'Choose which ticket status flow this node should run.', 'codela-commerce-toolkit' ),
                    'orderCartStatusVariantLabelDesc' => __( 'Choose which status flow this node should run.', 'codela-commerce-toolkit' ),
                    'notificationVariantSectionTitle' => __( '1. Choose the notification', 'codela-commerce-toolkit' ),
                    'notificationVariantSectionDesc' => __( 'First choose which module notification should be triggered.', 'codela-commerce-toolkit' ),
                    'whichNotificationShouldSendLabel' => __( 'Which notification should be sent?', 'codela-commerce-toolkit' ),
                    'notificationVariantLabelDesc' => __( 'Choose which module notification this node should trigger.', 'codela-commerce-toolkit' ),
                    'notificationDetailsSectionTitle' => __( '2. Notification details', 'codela-commerce-toolkit' ),
                    'notificationDetailsSectionDesc' => __( 'Fill in the fields required for the selected notification.', 'codela-commerce-toolkit' ),
                    'metaScopeSectionTitle'      => __( '1. Choose record and action', 'codela-commerce-toolkit' ),
                    'metaScopeSectionDesc'       => __( 'First decide on which record the meta information should change and how.', 'codela-commerce-toolkit' ),
                    'recordTypeLabel'            => __( 'Record type', 'codela-commerce-toolkit' ),
                    'operationLabel'             => __( 'Operation', 'codela-commerce-toolkit' ),
                    'setOrUpdateLabel'           => __( 'Write / Update', 'codela-commerce-toolkit' ),
                    'removeLabel'                => __( 'Remove', 'codela-commerce-toolkit' ),
                    'metaKeySectionTitle'        => __( '2. Enter the meta information', 'codela-commerce-toolkit' ),
                    'metaKeySectionRemoveDesc'   => __( 'Enter the meta key to remove.', 'codela-commerce-toolkit' ),
                    'metaKeySectionSetDesc'      => __( 'Enter the meta key and value to save.', 'codela-commerce-toolkit' ),
                    'metaKeyLabel'               => __( 'Meta key', 'codela-commerce-toolkit' ),
                    'metaKeyDescription'         => __( 'Example: fraud_score or cdl_segment', 'codela-commerce-toolkit' ),
                    'metaValueLabel'             => __( 'Meta value', 'codela-commerce-toolkit' ),
                    'metaValueDescription'       => __( 'Enter the value to store.', 'codela-commerce-toolkit' ),
                    'trackingOperationSectionTitle' => __( '1. Choose the tracking action', 'codela-commerce-toolkit' ),
                    'trackingOperationSectionDesc' => __( 'First decide what should happen with the tracking information.', 'codela-commerce-toolkit' ),
                    'trackingOperationLabel'     => __( 'Tracking action', 'codela-commerce-toolkit' ),
                    'trackingSetLabel'           => __( 'Write / update information', 'codela-commerce-toolkit' ),
                    'trackingClearLabel'         => __( 'Clear information', 'codela-commerce-toolkit' ),
                    'trackingFieldsSectionTitle' => __( '2. Enter tracking information', 'codela-commerce-toolkit' ),
                    'trackingFieldsSectionDesc'  => __( 'Fill in the shipment details and optionally notify the customer.', 'codela-commerce-toolkit' ),
                    'carrierLabel'               => __( 'Carrier', 'codela-commerce-toolkit' ),
                    'carrierDescription'         => __( 'Enter the carrier slug used by the cargo tracking module.', 'codela-commerce-toolkit' ),
                    'trackingNumberLabel'        => __( 'Tracking number', 'codela-commerce-toolkit' ),
                    'trackingNumberDescription'  => __( 'The tracking number that will be saved on the order.', 'codela-commerce-toolkit' ),
                    'notifyCustomerAfterSaveLabel' => __( 'Notify the customer after saving', 'codela-commerce-toolkit' ),
                    'notifyCustomerAfterSaveDescription' => __( 'Also triggers the module notification when tracking information is saved.', 'codela-commerce-toolkit' ),
                    'fieldVariantSectionTitle'   => __( '1. Choose the field flow', 'codela-commerce-toolkit' ),
                    'fieldVariantSectionDesc'    => __( 'First choose which field update flow should run.', 'codela-commerce-toolkit' ),
                    'whichFieldShouldUpdateLabel' => __( 'Which field should be updated?', 'codela-commerce-toolkit' ),
                    'fieldVariantLabelDesc'      => __( 'Choose which field update flow this node should run.', 'codela-commerce-toolkit' ),
                    'fieldValuesSectionTitle'    => __( '2. Enter field values', 'codela-commerce-toolkit' ),
                    'fieldValuesSectionDesc'     => __( 'Fill in the values required for the selected field flow.', 'codela-commerce-toolkit' ),
                    'newStateLabel'              => __( 'New state', 'codela-commerce-toolkit' ),
                    'close'                      => __( 'Close', 'codela-commerce-toolkit' ),
                    'orderAction'                => __( 'Order Actions', 'codela-commerce-toolkit' ),
                    'flowAction'                 => __( 'Flow Actions', 'codela-commerce-toolkit' ),
                    'changeOrderStatus'          => __( 'Change Order Status', 'codela-commerce-toolkit' ),
                    'targetStatus'               => __( 'Target Status', 'codela-commerce-toolkit' ),
                    'chooseStatus'               => __( 'Choose a status', 'codela-commerce-toolkit' ),
                    'addOrderNote'               => __( 'Add Order Note', 'codela-commerce-toolkit' ),
                    'orderNote'                  => __( 'Order Note', 'codela-commerce-toolkit' ),
                    'orderNotePlaceholder'       => __( 'Write the note that should be added to the order.', 'codela-commerce-toolkit' ),
                    'customerNote'               => __( 'Customer Note', 'codela-commerce-toolkit' ),
                    'waitAction'                 => __( 'Wait', 'codela-commerce-toolkit' ),
                    'delayMinutes'               => __( 'Delay Minutes', 'codela-commerce-toolkit' ),
                    'waitHint'                   => __( 'Wait before continuing', 'codela-commerce-toolkit' ),
                    'setOrderMeta'               => __( 'Set Order Meta', 'codela-commerce-toolkit' ),
                    'orderMetaKey'               => __( 'Order Meta Key', 'codela-commerce-toolkit' ),
                    'orderMetaKeyPlaceholder'    => __( 'example_key', 'codela-commerce-toolkit' ),
                    'orderMetaValue'             => __( 'Order Meta Value', 'codela-commerce-toolkit' ),
                    'orderMetaValuePlaceholder'  => __( 'Enter the order meta value.', 'codela-commerce-toolkit' ),
                    'removeOrderMeta'            => __( 'Remove Order Meta', 'codela-commerce-toolkit' ),
                    'setCustomerMeta'            => __( 'Set Customer Meta', 'codela-commerce-toolkit' ),
                    'customerMetaKey'            => __( 'Customer Meta Key', 'codela-commerce-toolkit' ),
                    'customerMetaKeyPlaceholder' => __( 'example_customer_key', 'codela-commerce-toolkit' ),
                    'customerMetaValue'          => __( 'Customer Meta Value', 'codela-commerce-toolkit' ),
                    'customerMetaValuePlaceholder' => __( 'Enter the customer meta value.', 'codela-commerce-toolkit' ),
                    'removeCustomerMeta'         => __( 'Remove Customer Meta', 'codela-commerce-toolkit' ),
                
                    'addFirstNodeHint' => __( 'Add your first node with Add Node', 'codela-commerce-toolkit' ),
                    'addItemFieldUpdateDesc' => __( 'Runs field-based technical updates from one place', 'codela-commerce-toolkit' ),
                    'addItemFilterDesc' => __( 'Adds a condition and decision step to the flow', 'codela-commerce-toolkit' ),
                    'addItemConditionDesc' => __( 'Branch the flow into true or false paths', 'codela-commerce-toolkit' ),
                    'addItemConditionLabel' => __( 'Condition', 'codela-commerce-toolkit' ),
                    'addItemFilterLabel' => __( 'Filter', 'codela-commerce-toolkit' ),
                    'addItemInternalNotificationDesc' => __( 'Send email, SMS, or WhatsApp', 'codela-commerce-toolkit' ),
                    'addItemInternalNotificationLabel' => __( 'Internal notification', 'codela-commerce-toolkit' ),
                    'addItemMetaUpdateDesc' => __( 'Write, update, or remove order or customer account metadata', 'codela-commerce-toolkit' ),
                    'addItemMetaUpdateLabel' => __( 'Update meta', 'codela-commerce-toolkit' ),
                    'addItemModuleNotificationDesc' => __( 'Runs a saved module notification or an immediate-send action', 'codela-commerce-toolkit' ),
                    'addItemModuleNotificationLabel' => __( 'Send module notification', 'codela-commerce-toolkit' ),
                    'addItemModuleStateDesc' => __( 'Change the selected module state store-wide from one place', 'codela-commerce-toolkit' ),
                    'addItemOrderCartStatusDesc' => __( 'Update the status of orders, carts, and related records', 'codela-commerce-toolkit' ),
                    'addItemTicketStatusDesc' => __( 'Update the support ticket status from one place', 'codela-commerce-toolkit' ),
                    'addItemTrackingDesc' => __( 'Save or clear the carrier and tracking information', 'codela-commerce-toolkit' ),
                    'addItemTrackingLabel' => __( 'Update cargo tracking', 'codela-commerce-toolkit' ),
                    'addItemTriggerDesc' => __( 'Starts the flow when an event occurs', 'codela-commerce-toolkit' ),
                    'addItemTriggerLabel' => __( 'Trigger', 'codela-commerce-toolkit' ),
                    'addNodeSubtitle' => __( 'Choose a node type to add to your flow', 'codela-commerce-toolkit' ),
                    'addNodeTitle' => __( 'Add Node', 'codela-commerce-toolkit' ),
                    'adminLabel' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'canvasEmptyAddFirstHint' => __( 'Canvas is empty. Add a node first.', 'codela-commerce-toolkit' ),
                    'canvasEmptyTitle' => __( 'Canvas is empty', 'codela-commerce-toolkit' ),
                    'categoryPrePurchase' => __( 'Pre-purchase', 'codela-commerce-toolkit' ),
                    'categoryOrders' => __( 'Orders', 'codela-commerce-toolkit' ),
                    'categoryDelivery' => __( 'Shipping', 'codela-commerce-toolkit' ),
                    'categoryPostPurchase' => __( 'Post-purchase', 'codela-commerce-toolkit' ),
                    'categorySupport' => __( 'Support', 'codela-commerce-toolkit' ),
                    'categoryDescriptionCustomer' => __( 'Flows that start with customer behavior.', 'codela-commerce-toolkit' ),
                    'categoryDescriptionDefault' => __( 'This column contains flows that start from similar events.', 'codela-commerce-toolkit' ),
                    'categoryDescriptionOrder' => __( 'Order events and the flows triggered by them.', 'codela-commerce-toolkit' ),
                    'categoryDescriptionPayment' => __( 'Triggers and actions related to the payment flow.', 'codela-commerce-toolkit' ),
                    'categoryDescriptionStock' => __( 'Flows triggered by stock and product status changes.', 'codela-commerce-toolkit' ),
                    'channelLabel' => __( 'Which channel should be used?', 'codela-commerce-toolkit' ),
                    'comparisonContains' => __( 'Contains', 'codela-commerce-toolkit' ),
                    'comparisonEq' => __( 'Equals', 'codela-commerce-toolkit' ),
                    'comparisonExists' => __( 'Exists', 'codela-commerce-toolkit' ),
                    'comparisonGt' => __( 'Greater than', 'codela-commerce-toolkit' ),
                    'comparisonGte' => __( 'Greater than or equal', 'codela-commerce-toolkit' ),
                    'comparisonLt' => __( 'Less than', 'codela-commerce-toolkit' ),
                    'comparisonLte' => __( 'Less than or equal', 'codela-commerce-toolkit' ),
                    'comparisonNeq' => __( 'Does not equal', 'codela-commerce-toolkit' ),
                    'comparisonNotContains' => __( 'Does not contain', 'codela-commerce-toolkit' ),
                    'comparisonNotExists' => __( 'Does not exist', 'codela-commerce-toolkit' ),
                    'comparisonTypeLabel' => __( 'Comparison type', 'codela-commerce-toolkit' ),
                    'comparisonValueLabel' => __( 'Value to compare', 'codela-commerce-toolkit' ),
                    'customActionDescription' => __( 'Custom action', 'codela-commerce-toolkit' ),
                    'customActionLabel' => __( 'Custom Action', 'codela-commerce-toolkit' ),
                    'customerLabel' => __( 'Customer', 'codela-commerce-toolkit' ),
                    'customerAccountLabel' => __( 'Customer account', 'codela-commerce-toolkit' ),
                    'deleteAction' => __( 'Delete', 'codela-commerce-toolkit' ),
                    'detailsLabel' => __( 'Details', 'codela-commerce-toolkit' ),
                    'editTitleAction' => __( 'Edit title', 'codela-commerce-toolkit' ),
                    'familyCargoTracking' => __( 'Cargo & Tracking', 'codela-commerce-toolkit' ),
                    'familyField' => __( 'Field Updates', 'codela-commerce-toolkit' ),
                    'familyMeta' => __( 'Meta Operations', 'codela-commerce-toolkit' ),
                    'familyNotify' => __( 'Messaging & Notifications', 'codela-commerce-toolkit' ),
                    'familyOps' => __( 'Operations & Commerce', 'codela-commerce-toolkit' ),
                    'familyOrderCartStatus' => __( 'Status Operations', 'codela-commerce-toolkit' ),
                    'familyOther' => __( 'Other Operations', 'codela-commerce-toolkit' ),
                    'familyState' => __( 'State & Visibility', 'codela-commerce-toolkit' ),
                    'familySupport' => __( 'Support Operations', 'codela-commerce-toolkit' ),
                    'familyTiming' => __( 'Timing & Tracking', 'codela-commerce-toolkit' ),
                    'falseBranchLabel' => __( 'False', 'codela-commerce-toolkit' ),
                    'fieldFilterModeDescription' => __( 'First choose what the filter should check.', 'codela-commerce-toolkit' ),
                    'fieldFilterModeLabel' => __( 'What should be checked?', 'codela-commerce-toolkit' ),
                    'fieldFallback' => __( 'field', 'codela-commerce-toolkit' ),
                    'fieldManagedTitle' => __( 'This field is controlled by settings.', 'codela-commerce-toolkit' ),
                    'fieldNextStatusLabel' => __( 'Next status', 'codela-commerce-toolkit' ),
                    'fieldPathDescription' => __( 'Example: order.total or customer.city', 'codela-commerce-toolkit' ),
                    'fieldPathLabel' => __( 'Field to check', 'codela-commerce-toolkit' ),
                    'fieldPreviousStatusLabel' => __( 'Previous status', 'codela-commerce-toolkit' ),
                    'fieldStartEventDescription' => __( 'Choose the event that will start the flow.', 'codela-commerce-toolkit' ),
                    'fieldStartEventLabel' => __( 'Which event should start the flow?', 'codela-commerce-toolkit' ),
                    'filterModePayloadCompare' => __( 'Custom field comparison', 'codela-commerce-toolkit' ),
                    'filterModeStatusTransition' => __( 'Order status transition', 'codela-commerce-toolkit' ),
                    'friendlyChangeModuleState' => __( 'Change module state', 'codela-commerce-toolkit' ),
                    'friendlyChangeOrderCartStatus' => __( 'Update status', 'codela-commerce-toolkit' ),
                    'friendlyChangeTicketStatus' => __( 'Change ticket status', 'codela-commerce-toolkit' ),
                    'friendlyClearTracking' => __( 'Clear tracking information', 'codela-commerce-toolkit' ),
                    'friendlyConditionBranch' => __( 'If / else condition', 'codela-commerce-toolkit' ),
                    'friendlyConditionFilter' => __( 'Condition filter', 'codela-commerce-toolkit' ),
                    'friendlySendEmail' => __( 'Send email', 'codela-commerce-toolkit' ),
                    'friendlySendModuleNotification' => __( 'Send module notification', 'codela-commerce-toolkit' ),
                    'friendlySendSms' => __( 'Send SMS', 'codela-commerce-toolkit' ),
                    'friendlySendWebhook' => __( 'Send webhook', 'codela-commerce-toolkit' ),
                    'friendlySendWhatsapp' => __( 'Send WhatsApp', 'codela-commerce-toolkit' ),
                    'friendlyStatusFilter' => __( 'Status filter', 'codela-commerce-toolkit' ),
                    'friendlyUpdateField' => __( 'Update field', 'codela-commerce-toolkit' ),
                    'friendlyUpdateMetaSuffix' => __( 'meta update', 'codela-commerce-toolkit' ),
                    'friendlyUpdateTracking' => __( 'Update tracking information', 'codela-commerce-toolkit' ),
                    'genericTriggerLabel' => __( 'trigger', 'codela-commerce-toolkit' ),
                    'groupAdvanced' => __( 'Advanced Fields', 'codela-commerce-toolkit' ),
                    'groupCheckout' => __( 'Cart & Checkout', 'codela-commerce-toolkit' ),
                    'groupCommerce' => __( 'Operations', 'codela-commerce-toolkit' ),
                    'groupData' => __( 'Data & State', 'codela-commerce-toolkit' ),
                    'groupNotifications' => __( 'Notifications', 'codela-commerce-toolkit' ),
                    'groupSupport' => __( 'Support', 'codela-commerce-toolkit' ),
                    'groupTiming' => __( 'Timing & Follow-up', 'codela-commerce-toolkit' ),
                    'inspectorEmptySelectionHint' => __( 'Select a node to view details. Press the Details button again to open the first node automatically.', 'codela-commerce-toolkit' ),
                    'issueCarrierMissing' => __( 'Missing: carrier is not entered.', 'codela-commerce-toolkit' ),
                    'issueChannelMissing' => __( 'Missing: delivery channel is not selected.', 'codela-commerce-toolkit' ),
                    'issueComparisonValueMissing' => __( 'Missing: comparison value is not entered.', 'codela-commerce-toolkit' ),
                    'issueEmailContentMissing' => __( 'Missing: define a subject, message, or template for email.', 'codela-commerce-toolkit' ),
                    'issueFieldPathMissing' => __( 'Missing: field path is not selected.', 'codela-commerce-toolkit' ),
                    'issueFieldVariantMissing' => __( 'Missing: field update flow is not selected.', 'codela-commerce-toolkit' ),
                    'issueKvkkSmsConsentMissing' => __( 'Missing: SMS consent is not selected.', 'codela-commerce-toolkit' ),
                    'issueKvkkEmailConsentMissing' => __( 'Missing: email consent is not selected.', 'codela-commerce-toolkit' ),
                    'issueKvkkWhatsappConsentMissing' => __( 'Missing: WhatsApp consent is not selected.', 'codela-commerce-toolkit' ),
                    'issueKvkkOrderConsentMissing' => __( 'Missing: order consent value is not selected.', 'codela-commerce-toolkit' ),
                    'issueOrderNoteMissing' => __( 'Missing: note text is not entered.', 'codela-commerce-toolkit' ),
                    'issueResolutionNoteMissing' => __( 'Missing: resolution note is not entered.', 'codela-commerce-toolkit' ),
                    'issueReplyMessageMissing' => __( 'Missing: reply message is not entered.', 'codela-commerce-toolkit' ),
                    'issueRequestCountMissing' => __( 'Missing: request count is not entered.', 'codela-commerce-toolkit' ),
                    'issueQuoteTotalMissing' => __( 'Missing: quote total is not entered.', 'codela-commerce-toolkit' ),
                    'issueTargetEmailMissing' => __( 'Missing: target email address is not entered.', 'codela-commerce-toolkit' ),
                    'issueFilterStatusMissing' => __( 'Missing: at least one status must be selected.', 'codela-commerce-toolkit' ),
                    'issueMessageOrTemplateMissing' => __( 'Missing: define a message or template.', 'codela-commerce-toolkit' ),
                    'issueMetaKeyMissing' => __( 'Missing: meta key is not entered.', 'codela-commerce-toolkit' ),
                    'issueMetaValueMissing' => __( 'Missing: meta value is not entered.', 'codela-commerce-toolkit' ),
                    'issueNotificationVariantMissing' => __( 'Missing: notification flow is not selected.', 'codela-commerce-toolkit' ),
                    'issueOperatorMissing' => __( 'Missing: comparison operator is not selected.', 'codela-commerce-toolkit' ),
                    'issueRecipientMissing' => __( 'Missing: recipient is not selected.', 'codela-commerce-toolkit' ),
                    'issueStateVariantMissing' => __( 'Missing: module action flow is not selected.', 'codela-commerce-toolkit' ),
                    'issueStatusVariantMissing' => __( 'Missing: status flow is not selected.', 'codela-commerce-toolkit' ),
                    'issueTargetStateMissing' => __( 'Missing: target state is not selected.', 'codela-commerce-toolkit' ),
                    'issueTargetStatusMissing' => __( 'Missing: target status is not selected.', 'codela-commerce-toolkit' ),
                    'issueTemplateEventMissing' => __( 'Missing: template event is not selected.', 'codela-commerce-toolkit' ),
                    'issueTrackingNumberMissing' => __( 'Missing: tracking number is not entered.', 'codela-commerce-toolkit' ),
                    'issueTriggerEventMissing' => __( 'Missing: event is not selected.', 'codela-commerce-toolkit' ),
                    'issueWebhookUrlMissing' => __( 'Missing: webhook URL is not entered.', 'codela-commerce-toolkit' ),
                    'managedActionInfo' => __( 'This action is managed by module settings. It is shown for information only and cannot be edited here.', 'codela-commerce-toolkit' ),
                    'managedFilterInfo' => __( 'This filter comes automatically from module settings. It is shown for information only and cannot be edited here.', 'codela-commerce-toolkit' ),
                    'managedNodeInfo' => __( 'This node is managed by module settings. Use the related module settings page to configure it.', 'codela-commerce-toolkit' ),
                    'managedStepNote' => __( 'This step is managed by module settings. It is shown on the canvas for information only.', 'codela-commerce-toolkit' ),
                    'managedTriggerInfo' => __( 'This trigger comes automatically from module settings. It is shown for information only and cannot be edited here.', 'codela-commerce-toolkit' ),
                    'messageBodyLabel' => __( 'Content to send', 'codela-commerce-toolkit' ),
                    'messageBodyWhatsappLabel' => __( 'Message text', 'codela-commerce-toolkit' ),
                    'missingConfigurationTitle' => __( 'Missing configuration', 'codela-commerce-toolkit' ),
                    'moduleSettingChip' => __( 'Module setting', 'codela-commerce-toolkit' ),
                    'noNodesMatchPrefix' => __( 'No nodes match', 'codela-commerce-toolkit' ),
                    'nodeTypeCustomAction' => __( 'Custom action', 'codela-commerce-toolkit' ),
                    'nodeTypeCondition' => __( 'Condition', 'codela-commerce-toolkit' ),
                    'nodeTypeFieldUpdate' => __( 'Field update', 'codela-commerce-toolkit' ),
                    'nodeTypeFilter' => __( 'Filter', 'codela-commerce-toolkit' ),
                    'nodeTypeInternalAction' => __( 'Internal action', 'codela-commerce-toolkit' ),
                    'nodeTypeModuleNotification' => __( 'Module notification', 'codela-commerce-toolkit' ),
                    'nodeTypeModuleState' => __( 'Module state', 'codela-commerce-toolkit' ),
                    'nodeTypeOrderCartStatus' => __( 'Status update', 'codela-commerce-toolkit' ),
                    'nodeTypeTicketStatus' => __( 'Ticket status', 'codela-commerce-toolkit' ),
                    'nodeTypeTrigger' => __( 'Trigger', 'codela-commerce-toolkit' ),
                    'nodeTypeWebhook' => __( 'Webhook', 'codela-commerce-toolkit' ),
                    'nodesAvailableSuffix' => __( 'nodes available', 'codela-commerce-toolkit' ),
                    'orderLabel' => __( 'Order', 'codela-commerce-toolkit' ),
                    'pressEscToClose' => __( 'Press Esc to close', 'codela-commerce-toolkit' ),
                    'reactFlowBootFailed' => __( 'React Flow canvas failed to boot:', 'codela-commerce-toolkit' ),
                    'saveAction' => __( 'Save', 'codela-commerce-toolkit' ),
                    'saveFailedLabel' => __( 'Save failed', 'codela-commerce-toolkit' ),
                    'savedStatus' => __( 'Saved', 'codela-commerce-toolkit' ),
                    'savingCanvas' => __( 'Saving canvas...', 'codela-commerce-toolkit' ),
                    'savingStatus' => __( 'Saving...', 'codela-commerce-toolkit' ),
                    'searchNodesPlaceholder' => __( 'Search nodes...', 'codela-commerce-toolkit' ),
                    'statusActive' => __( 'Active', 'codela-commerce-toolkit' ),
                    'statusPassive' => __( 'Passive', 'codela-commerce-toolkit' ),
                    'subjectLineLabel' => __( 'Subject line', 'codela-commerce-toolkit' ),
                    'summaryDefaultAction' => __( 'This node runs the selected step in the flow.', 'codela-commerce-toolkit' ),
                    'summaryExternalAction' => __( 'Sends an external webhook request.', 'codela-commerce-toolkit' ),
                    'summaryFieldAction' => __( 'Applies the values required for the selected field flow.', 'codela-commerce-toolkit' ),
                    'summaryFilter' => __( 'Decides whether the flow should continue based on the condition.', 'codela-commerce-toolkit' ),
                    'summaryCondition' => __( 'Routes the flow through true or false branches.', 'codela-commerce-toolkit' ),
                    'summaryInternalAction' => __( 'Sends an internal notification to the customer or admin.', 'codela-commerce-toolkit' ),
                    'summaryMetaAction' => __( 'Updates order or customer account metadata.', 'codela-commerce-toolkit' ),
                    'summaryModuleNotification' => __( 'Triggers the selected module notification at this step.', 'codela-commerce-toolkit' ),
                    'summaryOrderCartStatusAction' => __( 'Updates the status of the selected order, cart, or related record.', 'codela-commerce-toolkit' ),
                    'summaryStateAction' => __( 'Changes the selected module state store-wide.', 'codela-commerce-toolkit' ),
                    'summaryTicketStatusAction' => __( 'Runs the support ticket status flow.', 'codela-commerce-toolkit' ),
                    'summaryTrackingAction' => __( 'Writes, updates, or clears cargo tracking information.', 'codela-commerce-toolkit' ),
                    'summaryTrigger' => __( 'Defines the event that starts the flow.', 'codela-commerce-toolkit' ),
                    'tabAdvanced' => __( 'Advanced', 'codela-commerce-toolkit' ),
                    'tabCheckout' => __( 'Checkout', 'codela-commerce-toolkit' ),
                    'tabCore' => __( 'Core', 'codela-commerce-toolkit' ),
                    'tabIntegrations' => __( 'Integrations', 'codela-commerce-toolkit' ),
                    'tabRecommended' => __( 'Recommended', 'codela-commerce-toolkit' ),
                    'templateKeyDescription' => __( 'Fill this if you use a template; it can also stay empty.', 'codela-commerce-toolkit' ),
                    'templateKeyLabel' => __( 'Template key', 'codela-commerce-toolkit' ),
                    'trueBranchLabel' => __( 'True', 'codela-commerce-toolkit' ),
                    'testAction' => __( 'Test node', 'codela-commerce-toolkit' ),
                    'testFailed' => __( 'Test failed.', 'codela-commerce-toolkit' ),
                    'testQueued' => __( 'Test queued.', 'codela-commerce-toolkit' ),
                    'testRunning' => __( 'Test running...', 'codela-commerce-toolkit' ),
                    'testingNode' => __( 'Testing node...', 'codela-commerce-toolkit' ),
                    'viewPanelTitle' => __( 'View', 'codela-commerce-toolkit' ),
                    'webhookSecretDescription' => __( 'Fill this only if needed.', 'codela-commerce-toolkit' ),
                    'webhookSecretLabel' => __( 'Signature / secret key', 'codela-commerce-toolkit' ),
                    'webhookUrlDescription' => __( 'The full URL that will receive the request.', 'codela-commerce-toolkit' ),
                    'webhookUrlLabel' => __( 'Webhook URL', 'codela-commerce-toolkit' ),
                    'webhooksHeader' => __( 'Webhooks', 'codela-commerce-toolkit' ),
                    'nodeTypeTitle' => __( 'Node type', 'codela-commerce-toolkit' ),
                    'managedBySettingsTitle' => __( 'Managed by settings', 'codela-commerce-toolkit' ),
                    'systemTag' => __( 'System', 'codela-commerce-toolkit' ),
                    'settingsDisabledTag' => __( 'Settings: Disabled', 'codela-commerce-toolkit' ),
                    'categoryLabel' => __( 'Category', 'codela-commerce-toolkit' ),
                    'categoryDescriptionDefault' => __( 'This column contains flows that start from similar events.', 'codela-commerce-toolkit' ),
                    'expandCategoryAction' => __( 'Expand category', 'codela-commerce-toolkit' ),
                    'collapseCategoryAction' => __( 'Collapse category', 'codela-commerce-toolkit' ),
                    'flowsLabel' => __( 'flows', 'codela-commerce-toolkit' ),
                    'nodesLabelLower' => __( 'nodes', 'codela-commerce-toolkit' ),
                    'nodeWord' => __( 'node', 'codela-commerce-toolkit' ),
                    'nodesWord' => __( 'nodes', 'codela-commerce-toolkit' ),
                    'groupSingular' => __( 'group', 'codela-commerce-toolkit' ),
                    'groupPlural' => __( 'groups', 'codela-commerce-toolkit' ),
                    'booleanOn' => __( 'On', 'codela-commerce-toolkit' ),
                    'booleanOff' => __( 'Off', 'codela-commerce-toolkit' ),
                    'webhookDispatchSummary' => __( 'Webhook delivery', 'codela-commerce-toolkit' ),
                    'flowStartsHereLabel' => __( 'Flow starts here', 'codela-commerce-toolkit' ),
                    'comparisonValueFallback' => __( 'value', 'codela-commerce-toolkit' ),
                    'internalStepLabel' => __( 'Internal step', 'codela-commerce-toolkit' ),
                    'notificationNotSelected' => __( 'Notification not selected', 'codela-commerce-toolkit' ),
                    'metaKeyFallback' => __( 'meta key', 'codela-commerce-toolkit' ),
                    'removeVerb' => __( 'remove', 'codela-commerce-toolkit' ),
                    'updateVerb' => __( 'update', 'codela-commerce-toolkit' ),
                    'metaLabel' => __( 'meta', 'codela-commerce-toolkit' ),
                    'trackingInfoCleared' => __( 'Tracking information is cleared', 'codela-commerce-toolkit' ),
                    'carrierFallback' => __( 'carrier', 'codela-commerce-toolkit' ),
                    'fieldActionNotSelected' => __( 'Field action not selected', 'codela-commerce-toolkit' ),
                    'statusFilterLabel' => __( 'Status filter', 'codela-commerce-toolkit' ),
                    'conditionFilterLabel' => __( 'Condition filter', 'codela-commerce-toolkit' ),
                    'sendModuleNotificationLabel' => __( 'Send module notification', 'codela-commerce-toolkit' ),
                    'metaRemoveLabel' => __( 'meta remove', 'codela-commerce-toolkit' ),
                    'metaUpdateLabel' => __( 'meta update', 'codela-commerce-toolkit' ),
                    'removeTrackingInfoLabel' => __( 'Remove tracking information', 'codela-commerce-toolkit' ),
                    'trackingShortLabel' => __( 'Tracking', 'codela-commerce-toolkit' ),
                    'updateCargoTrackingLabel' => __( 'Update cargo tracking', 'codela-commerce-toolkit' ),
                    'channelSms' => __( 'SMS', 'codela-commerce-toolkit' ),
                    'channelWhatsApp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
                    'autosavingStatus' => __( 'Autosaving...', 'codela-commerce-toolkit' ),
                    'largeCanvasNotice' => __( 'Large canvas detected — showing one flow at a time for performance. Use the toolbar to switch flows or view all.', 'codela-commerce-toolkit' ),
                    'resetCanvasAction' => __( 'Reset Canvas', 'codela-commerce-toolkit' ),
                    'resetCanvasDescription' => __( 'Clears saved canvas layout and connections, then rebuilds the default canvas.', 'codela-commerce-toolkit' ),
                    'resetCanvasConfirm' => __( 'Reset the canvas? Saved node positions and connections will be removed.', 'codela-commerce-toolkit' ),
                    'resettingStatus' => __( 'Resetting...', 'codela-commerce-toolkit' ),
                    'resetCompleted' => __( 'Canvas reset complete.', 'codela-commerce-toolkit' ),
                ],
            ]
        );

        wp_add_inline_script(
            'codela-webhooks-flow-react-app',
            'window.CdlFlowReactApp && window.CdlFlowReactApp.boot && window.CdlFlowReactApp.boot();',
            'after'
        );

    }

    public function ajax_save_state(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( false === check_ajax_referer( self::SAVE_NONCE, 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $state_json = isset( $_POST['state'] ) && is_string( $_POST['state'] )
            ? filter_var( wp_unslash( $_POST['state'] ), FILTER_UNSAFE_RAW )
            : '';
        $state_json = is_string( $state_json ) ? wp_check_invalid_utf8( $state_json, true ) : '';
        if ( strlen( $state_json ) > 4 * 1024 * 1024 ) {
            wp_send_json_error( [ 'message' => __( 'Canvas payload exceeds the maximum allowed size.', 'codela-commerce-toolkit' ) ], 413 );
            return;
        }

        $state      = json_decode( $state_json, true );
        $debug_meta = $this->get_canvas_debug_meta_from_request();

        if ( ! is_array( $state ) ) {
            wp_send_json_error( [ 'message' => __( 'Canvas state is invalid.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $frontend_summary = $this->capture_canvas_node_snapshot( $state );
        $this->log_canvas_state_transition( 'FRONTEND_SAVE_REQUEST', $frontend_summary, [
            'encoding'   => 'identity',
            'debug_meta' => $debug_meta,
        ] );

        $GLOBALS['codela_webhooks_canvas_diff_debug'] = [
            'frontend_snapshot' => $frontend_summary,
        ];

        try {
            $saved_state = $this->save_canvas_state( $state );
            $this->log_canvas_debug( 'canvas state saved', $saved_state, $debug_meta );
            wp_send_json_success( [ 'state' => $this->apply_action_availability_to_state( $saved_state ) ] );
        } catch ( \Throwable $e ) {
            $this->log_canvas_debug( 'canvas state save failed', is_array( $state ) ? $state : [], array_merge( $debug_meta, [ 'exception' => $e->getMessage() ] ) );
            wp_send_json_error( [ 'message' => $e->getMessage() !== '' ? $e->getMessage() : __( 'Canvas state could not be saved.', 'codela-commerce-toolkit' ) ], 500 );
        } finally {
            unset( $GLOBALS['codela_webhooks_canvas_diff_debug'] );
        }
    }

    public function ajax_reset_state(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( false === check_ajax_referer( self::SAVE_NONCE, 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }

        delete_option( self::OPTION_STATE );
        delete_option( self::OPTION_STATE_VERSION );
        delete_option( self::OPTION_SHIPPED_SEED_SYNCED );
        delete_option( self::OPTION_SHIPPED_SEED_DEDUPED );
        delete_option( self::OPTION_SHIPPED_EMAIL_SEED_SYNCED );
        delete_option( self::OPTION_SHIPPED_SEED_SCHEMA );
        delete_option( self::OPTION_CARGO_TRACKING_CUSTOMER_SEED_REMOVED );

        $state = $this->save_canvas_state( $this->build_initial_canvas_state() );

        wp_send_json_success( [
            'state' => $this->apply_action_availability_to_state( $state ),
            'message' => __( 'Canvas reset complete.', 'codela-commerce-toolkit' ),
        ] );
    }

    public function ajax_clear_logs(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( false === check_ajax_referer( self::CLEAR_LOGS_NONCE, 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }
        $this->save_delivery_logs( [] );
        wp_send_json_success( [ 'message' => __( 'Logs cleared.', 'codela-commerce-toolkit' ) ] );
    }

    public function ajax_test_node(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( false === check_ajax_referer( self::TEST_NONCE, 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }

        if ( ! self::ensure_canvas_helper_loaded( 'CanvasAjaxController', 'class-canvas-ajax-controller.php' ) ) {
            wp_send_json_error( [ 'message' => __( 'Canvas test controller could not be loaded.', 'codela-commerce-toolkit' ) ], 500 );
        }

        $request = [
            'node_id' => isset( $_POST['node_id'] ) && ! is_array( $_POST['node_id'] )
                ? sanitize_text_field( wp_unslash( $_POST['node_id'] ) )
                : '',
        ];

        CanvasAjaxController::test_node(
            $request,
            function() : void {
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
                }
                if ( false === check_ajax_referer( self::TEST_NONCE, 'nonce', false ) ) {
                    wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
                }
            },
            fn(): array => $this->get_canvas_state(),
            fn( array $state, string $node_id ): ?array => $this->find_node_by_id( $state, $node_id ),
            fn( string $event ): array => $this->build_sample_payload( $event ),
            fn( string $event, array $payload ): array => $this->build_envelope( $event, $payload ),
            fn( array $node, string $event, array $payload, array $envelope ): array => $this->build_test_feedback( $node, $event, $payload, $envelope ),
            function( string $node_id, string $event, array $payload ) : void {
                $this->deliver_external( $node_id, $event, $payload );
            },
            function( string $event, array $payload ) : void {
                self::dispatch( $event, $payload );
            },
            fn(): array => $this->get_delivery_logs(),
            // deliver_single_node: fires ONLY the clicked action node, not the full event.
            // This prevents other connected nodes from being triggered during a node test.
            function( array $node, string $event, array $envelope ) use ( $module ) : void {
                $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
                if ( $type === 'action_internal' ) {
        // TEST MODE: do NOT send a real notification.
                    // Resolve recipient + route from the envelope and write a simulated
                    // log entry so the user can confirm config is correct without
                    // accidentally messaging real customers or admin.
                    if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
                        $feedback  = CanvasDelivery::build_test_feedback( $node, $event, $envelope['payload'] ?? $envelope, $envelope );
                        $channel   = sanitize_key( (string) ( $node['channel'] ?? '' ) );
                        $recipient = (string) ( $feedback['recipient'] ?? '' );
                        $route     = (string) ( $feedback['route'] ?? '' );
                        $warnings  = (array) ( $feedback['warnings'] ?? [] );

                        if ( ! empty( $warnings ) ) {
                            $log_message = '[TEST] ' . implode( ' | ', $warnings );
                            $log_status  = 'failed';
                        } elseif ( $recipient === '' ) {
                            $log_message = '[TEST] Recipient could not be resolved from sample payload.';
                            $log_status  = 'failed';
                        } else {
                            $log_message = sprintf(
                                /* translators: 1: channel, 2: recipient, 3: route */
                                '[TEST] Would send %1$s to %2$s via %3$s. No real message was sent.',
                                strtoupper( $channel ),
                                $recipient,
                                $route
                            );
                            $log_status  = 'success';
                        }

                        CanvasDelivery::append_simulated_test_log(
                            $module,
                            $node,
                            $event,
                            $log_status,
                            $log_message
                        );
                    }
                } else {
                    // Bridge actions (helpdesk, cart-recovery, fraud, etc.): dispatch only
                    // this node. Bridge handlers already validate their payload requirements
                    // and call record_bridge_action_log on both success and failure.
                    $this->dispatch_bridge_action( $node, $event, $envelope );
                }
            }
        );
    }

    public function handle_order_created( int $order_id, array $posted_data, $order ): void {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        self::dispatch(
            'order.created',
            [
                'order'    => codela_webhooks_order_payload( $order ),
                'customer' => codela_webhooks_customer_payload( $order ),
                'checkout' => [
                    'posted_keys' => array_map( 'sanitize_key', array_keys( $posted_data ) ),
                ],
            ]
        );
    }

    public function handle_order_status_changed( int $order_id, string $from, string $to, $order ): void {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $this->log_canvas_state_transition(
            'ORDER_STATUS_CHANGED_HOOK',
            [
                'order_id'     => $order_id,
                'order_number' => $order->get_order_number(),
                'from'         => $from,
                'to'           => $to,
                'current'      => $order->get_status(),
            ]
        );

        $base_payload = [
            'order'    => array_merge(
                codela_webhooks_order_payload( $order ),
                [
                    'status_from' => $from,
                    'status_to'   => $to,
                ]
            ),
            'customer' => codela_webhooks_customer_payload( $order ),
        ];

        self::dispatch( 'order.status_changed', $base_payload );

        if ( $to === 'completed' ) {
            self::dispatch( 'order.completed', $base_payload );
        } elseif ( $to === 'cancelled' ) {
            self::dispatch( 'order.cancelled', $base_payload );
        } elseif ( $to === 'refunded' ) {
            self::dispatch( 'order.refunded', $base_payload );
        }
    }

    public static function instance(): self {
        $suite = function_exists( 'codela_suite' ) ? codela_suite() : null;
        if ( $suite && method_exists( $suite, 'get_module' ) ) {
            $module = $suite->get_module( 'webhooks' );
            if ( $module instanceof self ) {
                return $module;
            }
        }

        static $fallback = null;
        if ( null === $fallback ) {
            $fallback = new self( null );
        }

        return $fallback;
    }


    private function canvas_state_needs_seed_repair( array $state ): bool {
        $nodes        = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $edges        = is_array( $state['edges'] ?? null ) ? $state['edges'] : [];
        $action_types = self::get_dispatchable_action_types();

        // Empty canvas -> repair.
        if ( empty( $nodes ) ) {
            return true;
        }

        // Index nodes by id and categorise them.
        $node_types = [];
        $has_filter = false;
        $has_action = false;
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }
            $id   = (string) ( $node['id'] ?? '' );
            $type = (string) ( $node['type'] ?? '' );
            if ( $id === '' ) {
                continue;
            }
            $node_types[ $id ] = $type;
            if ( $type === 'filter' || $type === 'condition' ) {
                $has_filter = true;
            } elseif ( in_array( $type, $action_types, true ) ) {
                $has_action = true;
            }
        }

        // No filter/action survives -> skeleton only, repair.
        if ( ! $has_filter && ! $has_action ) {
            return true;
        }

        // Filter/action nodes exist but the edge set is empty -> graph broken.
        if ( empty( $edges ) ) {
            return true;
        }

        // Build incoming/outgoing maps using the backend schema (from/to).
        $incoming       = [];
        $outgoing       = [];
        $has_valid_edge = false;
        foreach ( $edges as $edge ) {
            if ( ! is_array( $edge ) ) {
                continue;
            }
            $from = (string) ( $edge['from'] ?? '' );
            $to   = (string) ( $edge['to'] ?? '' );
            if ( $from === '' || $to === '' ) {
                continue;
            }
            if ( ! isset( $node_types[ $from ] ) || ! isset( $node_types[ $to ] ) ) {
                continue;
            }
            $has_valid_edge      = true;
            $outgoing[ $from ][] = $to;
            $incoming[ $to ][]   = $from;
        }

        // Edges exist but none reference live nodes -> repair.
        if ( ! $has_valid_edge ) {
            return true;
        }

        // Every filter / action node must have at least one incoming parent.
        // Every filter node must also have at least one outgoing child.
        // Triggers are not checked: they are the graph roots.
        foreach ( $node_types as $id => $type ) {
            $is_filter = in_array( $type, [ 'filter', 'condition' ], true );
            $is_action = in_array( $type, $action_types, true );
            if ( ! $is_filter && ! $is_action ) {
                continue;
            }
            if ( empty( $incoming[ $id ] ) ) {
                return true;
            }
            if ( $is_filter && empty( $outgoing[ $id ] ) ) {
                return true;
            }
        }

        return false;
    }

    private function canvas_state_needs_shipped_seed_sync( array $state ): bool {
        $nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $seen  = [
            'email|kargoda'    => false,
            'whatsapp|kargoda' => false,
            'sms|kargoda'      => false,
        ];

        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) || (string) ( $node['type'] ?? '' ) !== 'action_internal' ) {
                continue;
            }

            if ( sanitize_key( (string) ( $node['template_key'] ?? '' ) ) !== 'status_shipped' ) {
                continue;
            }

            $signature = sanitize_key( (string) ( $node['channel'] ?? '' ) ) . '|' . sanitize_key( (string) ( $node['to_status'] ?? '' ) );
            if ( array_key_exists( $signature, $seen ) ) {
                $seen[ $signature ] = true;
            }
        }

        return in_array( false, $seen, true );
    }

    private function canvas_state_needs_shipped_email_seed_sync( array $state ): bool {
        $nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];

        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) || (string) ( $node['type'] ?? '' ) !== 'action_internal' ) {
                continue;
            }

            if (
                sanitize_key( (string) ( $node['channel'] ?? '' ) ) === 'email' &&
                sanitize_key( (string) ( $node['template_key'] ?? '' ) ) === 'status_shipped' &&
                sanitize_key( (string) ( $node['to_status'] ?? '' ) ) === 'kargoda'
            ) {
                return false;
            }
        }

        return true;
    }

    private function normalize_shipped_seed_state( array $state ): array {
        $nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $edges = is_array( $state['edges'] ?? null ) ? $state['edges'] : [];

        $remove_ids = [];
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $id        = (string) ( $node['id'] ?? '' );
            $type      = (string) ( $node['type'] ?? '' );
            $to_status = sanitize_key( (string) ( $node['to_status'] ?? '' ) );
            if ( $id === '' || $to_status !== 'shipped' ) {
                continue;
            }

            if (
                $type === 'filter' &&
                sanitize_key( (string) ( $node['kind'] ?? 'status_transition' ) ) === 'status_transition' &&
                sanitize_key( (string) ( $node['from_status'] ?? '' ) ) === ''
            ) {
                $remove_ids[ $id ] = true;
                continue;
            }

            if (
                $type === 'action_internal' &&
                sanitize_key( (string) ( $node['template_key'] ?? '' ) ) === 'status_shipped'
            ) {
                $remove_ids[ $id ] = true;
            }
        }

        if ( empty( $remove_ids ) ) {
            return $state;
        }

        $nodes = array_values(
            array_filter(
                $nodes,
                static fn( array $node ): bool => ! isset( $remove_ids[ (string) ( $node['id'] ?? '' ) ] )
            )
        );
        $edges = array_values(
            array_filter(
                $edges,
                static fn( array $edge ): bool => ! isset( $remove_ids[ (string) ( $edge['from'] ?? '' ) ] ) && ! isset( $remove_ids[ (string) ( $edge['to'] ?? '' ) ] )
            )
        );

        return $this->sanitize_canvas_state( [ 'nodes' => $nodes, 'edges' => $edges ] );
    }

    private function normalize_cargo_tracking_customer_seed_state( array $state ): array {
        $nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $edges = is_array( $state['edges'] ?? null ) ? $state['edges'] : [];

        $node_map = [];
        $incoming = [];
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }
            $node_id = (string) ( $node['id'] ?? '' );
            if ( $node_id !== '' ) {
                $node_map[ $node_id ] = $node;
            }
        }
        foreach ( $edges as $edge ) {
            if ( ! is_array( $edge ) ) {
                continue;
            }
            $from = (string) ( $edge['from'] ?? '' );
            $to   = (string) ( $edge['to'] ?? '' );
            if ( $from !== '' && $to !== '' ) {
                $incoming[ $to ][] = $from;
            }
        }

        $remove_ids = [];
        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) || (string) ( $node['type'] ?? '' ) !== 'action_internal' ) {
                continue;
            }

            $id = (string) ( $node['id'] ?? '' );
            if ( $id === '' ) {
                continue;
            }

            $context = CanvasMergeHelper::resolve_node_context( $id, $node_map, $incoming );
            if ( (string) ( $context['event'] ?? '' ) !== 'cargo.tracking_saved' ) {
                continue;
            }

            $channel        = sanitize_key( (string) ( $node['channel'] ?? '' ) );
            $recipient_type = sanitize_key( (string) ( $node['recipient_type'] ?? '' ) );
            $label          = sanitize_title( (string) ( $node['label'] ?? '' ) );
            $is_legacy_tracking_action = in_array( $channel, [ 'email', 'whatsapp', 'sms' ], true )
                && ( $recipient_type === 'customer' || str_starts_with( $label, 'tracking-' ) );

            if ( $is_legacy_tracking_action ) {
                $remove_ids[ $id ] = true;
            }
        }

        if ( empty( $remove_ids ) ) {
            return $state;
        }

        $nodes = array_values(
            array_filter(
                $nodes,
                static fn( array $node ): bool => ! isset( $remove_ids[ (string) ( $node['id'] ?? '' ) ] )
            )
        );
        $edges = array_values(
            array_filter(
                $edges,
                static fn( array $edge ): bool => ! isset( $remove_ids[ (string) ( $edge['from'] ?? '' ) ] ) && ! isset( $remove_ids[ (string) ( $edge['to'] ?? '' ) ] )
            )
        );

        return $this->sanitize_canvas_state( [ 'nodes' => $nodes, 'edges' => $edges ] );
    }

    /**
     * Zero out node coordinates after a graph-integrity-driven seed repair
     * so the client falls through to computeFallbackLayout and produces a
     * fresh layout instead of reusing the stale absolute positions that
     * were persisted while the graph was broken.
     *
     * manual_position is already reset to 0 inside CanvasSeedBuilder::merge_seed_state,
     * but the client's hasMeaningfulSavedLayout probe reads raw x/y values, not the flag
     * so positions must be wiped here as well for the fallback layout to kick in.
     */
    private function reset_node_positions_for_relayout( array $state ): array {
        $nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        foreach ( $nodes as &$node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }
            $node['x']               = 0;
            $node['y']               = 0;
            $node['manual_position'] = 0;
        }
        unset( $node );

        $state['nodes'] = array_values( $nodes );
        return $state;
    }

    private static function is_protected_meta_key( string $key ): bool {
        // Keys that could invalidate user sessions or escalate privileges.
        $blocked = [ 'session_tokens', 'user_pass', 'user_activation_key' ];
        if ( in_array( $key, $blocked, true ) ) {
            return true;
        }
        // Block capability keys regardless of table prefix (e.g. "wp_capabilities", "wp3_capabilities").
        if ( preg_match( '/capabilities$/', $key ) ) {
            return true;
        }
        return false;
    }

    private function sanitize_canvas_state( array $state ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasState', 'class-canvas-state.php' ) ) {
            return CanvasState::sanitize_canvas_state(
                $state,
                self::get_flat_event_map(),
                function_exists( 'codela_is_pro' ) && codela_is_pro(),
                self::MAX_FREE_EXTERNAL_NODES,
                self::get_dispatchable_action_types(),
                self::get_module_bridge_custom_actions()
            );
        }

        $nodes = array_values( array_filter( (array) ( $state['nodes'] ?? [] ), static fn( $node ): bool => is_array( $node ) ) );
        $edges = array_values( array_filter( (array) ( $state['edges'] ?? [] ), static fn( $edge ): bool => is_array( $edge ) ) );
        return [ 'nodes' => $nodes, 'edges' => $edges ];
    }

    private function maybe_migrate_legacy_flows(): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasState', 'class-canvas-state.php' ) ) {
            return CanvasState::maybe_migrate_legacy_flows(
                codela_webhooks_get_settings(),
                fn( array $payload ): array => $this->sanitize_canvas_state( $payload )
            );
        }

        return [ 'nodes' => [], 'edges' => [] ];
    }

    private function build_initial_canvas_state(): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasSeedBuilder', 'class-canvas-seed-builder.php' ) ) {
            return CanvasSeedBuilder::build_initial_canvas_state(
                self::get_registered_events(),
                self::get_seed_action_catalog(),
                fn( array $payload ): array => $this->sanitize_canvas_state( $payload )
            );
        }

        $nodes = [];
        $edges = [];
        $trigger_x = 80;
        $filter_x = 350;
        $action_x = 640;
        $spacing_y = 160;
        $index = 0;
        $catalog = self::get_seed_action_catalog();
        foreach ( (array) self::get_registered_events() as $group ) {
            $group_key = sanitize_key( (string) ( $group['key'] ?? '' ) );
            $group_events = (array) ( $group['events'] ?? [] );

            foreach ( $group_events as $event ) {
                if ( ! is_array( $event ) ) {
                    continue;
                }

                $event_key = (string) ( $event['key'] ?? '' );
                if ( $event_key === '' ) {
                    continue;
                }

                $base_y = 120 + ( $index * $spacing_y );
                $trigger_id = sanitize_key( 'trigger_' . $event_key );
                $nodes[] = [
                    'id' => $trigger_id,
                    'type' => 'trigger',
                    'event' => $event_key,
                    'label' => (string) ( $event['label'] ?? $event_key ),
                    'enabled' => 1,
                    'x' => $trigger_x,
                    'y' => $base_y,
                    'group_key' => $group_key !== '' ? $group_key : 'orders',
                ];
                $action_row = 0;
                foreach ( (array) ( $catalog[ $event_key ] ?? [] ) as $action_def ) {
                    $action_type = (string) ( $action_def['type'] ?? 'action_internal' );
                    if ( $action_type === 'filter' ) {
                        continue;
                    }
                    $action_id = sanitize_key( $action_type . '_' . $event_key . '_' . $action_row );
                    $action_node = [
                        'id' => $action_id,
                        'type' => $action_type,
                        'label' => (string) ( $action_def['label'] ?? $action_type ),
                        'enabled' => 1,
                        'x' => $action_x,
                        'y' => $base_y + ( $action_row * 68 ),
                        'group_key' => (string) $group_key,
                    ];
                    if ( $action_type === 'action_internal' ) {
                        $action_node['channel'] = sanitize_key( (string) ( $action_def['channel'] ?? 'email' ) );
                        $action_node['template_key'] = sanitize_key( (string) ( $action_def['template_key'] ?? '' ) );
                        $action_node['recipient_type'] = sanitize_key( (string) ( $action_def['recipient_type'] ?? '' ) );
                        $action_node['source'] = sanitize_key( (string) ( $action_def['source'] ?? 'native' ) );
                    } else {
                        $action_node['url'] = esc_url_raw( (string) ( $action_def['url'] ?? '' ) );
                        $action_node['secret'] = sanitize_text_field( (string) ( $action_def['secret'] ?? '' ) );
                    }
                    $nodes[] = $action_node;
                    $edges[] = [ 'id' => sanitize_key( 'edge_' . $trigger_id . '_' . $action_id ), 'from' => $trigger_id, 'to' => $action_id ];
                    $action_row++;
                }
                $index++;
            }
        }
        return $this->sanitize_canvas_state( [ 'nodes' => $nodes, 'edges' => $edges ] );
    }

    private function merge_seed_state( array $state ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasSeedBuilder', 'class-canvas-seed-builder.php' ) && self::ensure_canvas_helper_loaded( 'CanvasMergeHelper', 'class-canvas-merge-helper.php' ) ) {
            return CanvasSeedBuilder::merge_seed_state(
                $state,
                $this->build_initial_canvas_state(),
                self::get_registered_events(),
                fn( array $payload ): array => $this->sanitize_canvas_state( $payload ),
                fn( string $node_id, array $node_map, array $incoming ): array => CanvasMergeHelper::resolve_node_context( $node_id, $node_map, $incoming ),
                fn( string $event, string $from_status = '', string $to_status = '' ): string => CanvasMergeHelper::build_filter_signature( $event, $from_status, $to_status ),
                fn( string $event, array $node, string $from_status = '', string $to_status = '' ): string => CanvasMergeHelper::build_action_signature( $event, $node, $from_status, $to_status ),
                self::get_dispatchable_action_types()
            );
        }

        if ( $this->canvas_state_needs_seed_repair( $state ) ) {
            return $this->reset_node_positions_for_relayout( $this->build_initial_canvas_state() );
        }
        return $this->sanitize_canvas_state( $state );
    }


    private function queue_external_delivery( string $node_id, string $event, array $payload ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            CanvasDelivery::queue_external_delivery( $node_id, $event, $payload );
        }
    }

    private function dispatch_bridge_action( array $node, string $event, array $payload ): void {
        $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
        if ( $type === '' || in_array( $type, [ 'action_internal', 'action_external' ], true ) ) {
            return;
        }

        if ( $type === 'action_wait' ) {
            do_action( 'codela_canvas_action_wait', $node, $event, $payload );
            return;
        }

        $handler = self::get_module_bridge_action_handlers()[ $type ] ?? null;

        if ( is_string( $handler ) && $handler !== '' ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names come from the module bridge registry and are limited to plugin-controlled definitions.
            do_action( $handler, $node, $event, $payload, $this );
            return;
        }

        if ( is_array( $handler ) ) {
            $hook = isset( $handler['hook'] ) ? (string) $handler['hook'] : '';
            if ( $hook !== '' ) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names come from the module bridge registry and are limited to plugin-controlled definitions.
                do_action( $hook, $node, $event, $payload, $this, $handler );
                return;
            }
        }

        do_action( 'codela_canvas_dispatch_bridge_action', $type, $node, $event, $payload, $this );
    }

    public function handle_canvas_order_status_action( array $node, string $event, array $payload ): void {
        $target_status = function_exists( 'codela_normalize_wc_order_status_slug' )
            ? codela_normalize_wc_order_status_slug( (string) ( $node['target_status'] ?? '' ) )
            : sanitize_key( (string) ( $node['target_status'] ?? '' ) );
        if ( 'kargoda' === $target_status ) {
            $target_status = 'shipped';
        }

        if ( $target_status === '' || ! function_exists( 'wc_get_order' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order status action is missing a valid target status or WooCommerce order access.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order status action could not resolve an order id from the event payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order status action could not load the WooCommerce order.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $current_status = function_exists( 'codela_normalize_wc_order_status_slug' )
            ? codela_normalize_wc_order_status_slug( (string) $order->get_status() )
            : sanitize_key( (string) $order->get_status() );
        if ( 'kargoda' === $current_status ) {
            $current_status = 'shipped';
        }

        if ( $current_status === $target_status ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'success',
                __( 'Order already has the requested status.', 'codela-commerce-toolkit' ),
                200
            );
            return;
        }

        $allowed_statuses = array_map(
            static function( $status_key ): string {
                if ( function_exists( 'codela_normalize_wc_order_status_slug' ) ) {
                    return codela_normalize_wc_order_status_slug( (string) $status_key );
                }

                $status = sanitize_key( str_replace( 'wc-', '', (string) $status_key ) );
                return 'kargoda' === $status ? 'shipped' : $status;
            },
            function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : []
        );
        $allowed_statuses = array_values( array_unique( $allowed_statuses ) );

        if ( ! empty( $allowed_statuses ) && ! in_array( $target_status, $allowed_statuses, true ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Target order status is not allowed.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order->update_status(
            $target_status,
            sprintf(
                /* translators: 1: event key, 2: target order status */
                __( 'Codela canvas action (%1$s) changed the order status to %2$s.', 'codela-commerce-toolkit' ),
                $event,
                $target_status
            ),
            true
        );

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: order status */
                __( 'Order status changed to %s.', 'codela-commerce-toolkit' ),
                $target_status
            ),
            200
        );
    }

    public function handle_canvas_order_note_action( array $node, string $event, array $payload ): void {
        $note = trim( (string) ( $node['note'] ?? '' ) );
        if ( $note === '' || ! function_exists( 'wc_get_order' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order note action is missing note content or WooCommerce order access.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order note action could not resolve an order id from the event payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order note action could not load the WooCommerce order.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order->add_order_note( $note, ! empty( $node['is_customer_note'] ) );

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            ! empty( $node['is_customer_note'] )
                ? __( 'Customer-visible order note added.', 'codela-commerce-toolkit' )
                : __( 'Internal order note added.', 'codela-commerce-toolkit' ),
            200
        );
    }

    public function handle_canvas_order_meta_action( array $node, string $event, array $payload ): void {
        $meta_key = sanitize_key( (string) ( $node['meta_key'] ?? '' ) );
        $meta_value = (string) ( $node['meta_value'] ?? '' );
        if ( $meta_key === '' || $meta_value === '' || ! function_exists( 'wc_get_order' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta action is missing a meta key, meta value, or WooCommerce order access.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( self::is_protected_meta_key( $meta_key ) ) {
            $this->append_canvas_action_log( $node, $event, 'failed', __( 'Order meta action blocked: the specified meta key is protected.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta action could not resolve an order id from the event payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta action could not load the WooCommerce order.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order->update_meta_data( $meta_key, $meta_value );
        $order->save();

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: meta key */
                __( 'Order meta updated: %s', 'codela-commerce-toolkit' ),
                $meta_key
            ),
            200
        );
    }

    public function handle_canvas_order_meta_delete_action( array $node, string $event, array $payload ): void {
        $meta_key = sanitize_key( (string) ( $node['meta_key'] ?? '' ) );
        if ( $meta_key === '' || ! function_exists( 'wc_get_order' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta delete action is missing a meta key or WooCommerce order access.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( self::is_protected_meta_key( $meta_key ) ) {
            $this->append_canvas_action_log( $node, $event, 'failed', __( 'Order meta delete action blocked: the specified meta key is protected.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta delete action could not resolve an order id from the event payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Order meta delete action could not load the WooCommerce order.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $order->delete_meta_data( $meta_key );
        $order->save();

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: meta key */
                __( 'Order meta removed: %s', 'codela-commerce-toolkit' ),
                $meta_key
            ),
            200
        );
    }

    public function handle_canvas_customer_meta_action( array $node, string $event, array $payload ): void {
        $meta_key   = sanitize_key( (string) ( $node['meta_key'] ?? '' ) );
        $meta_value = (string) ( $node['meta_value'] ?? '' );

        if ( $meta_key === '' || $meta_value === '' ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta action is missing a meta key or meta value.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( self::is_protected_meta_key( $meta_key ) ) {
            $this->append_canvas_action_log( $node, $event, 'failed', __( 'Customer meta action blocked: the specified meta key is protected.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $customer_payload = is_array( $event_payload['customer'] ?? null ) ? $event_payload['customer'] : [];
        $customer_id = absint( $customer_payload['id'] ?? 0 );

        if ( $customer_id <= 0 && function_exists( 'wc_get_order' ) ) {
            $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
            $order_id      = absint( $order_payload['id'] ?? 0 );
            if ( $order_id > 0 ) {
                $order = wc_get_order( $order_id );
                if ( $order instanceof \WC_Order ) {
                    $customer_id = absint( $order->get_customer_id() );
                }
            }
        }

        if ( $customer_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta action could not resolve a registered customer id.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( ! function_exists( 'update_user_meta' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta action requires WordPress user meta functions.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        update_user_meta( $customer_id, $meta_key, $meta_value );

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: meta key */
                __( 'Customer meta updated: %s', 'codela-commerce-toolkit' ),
                $meta_key
            ),
            200
        );
    }

    public function handle_canvas_customer_meta_delete_action( array $node, string $event, array $payload ): void {
        $meta_key = sanitize_key( (string) ( $node['meta_key'] ?? '' ) );

        if ( $meta_key === '' ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta delete action is missing a meta key.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( self::is_protected_meta_key( $meta_key ) ) {
            $this->append_canvas_action_log( $node, $event, 'failed', __( 'Customer meta delete action blocked: the specified meta key is protected.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $event_payload    = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $customer_payload = is_array( $event_payload['customer'] ?? null ) ? $event_payload['customer'] : [];
        $customer_id      = absint( $customer_payload['id'] ?? 0 );

        if ( $customer_id <= 0 && function_exists( 'wc_get_order' ) ) {
            $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
            $order_id      = absint( $order_payload['id'] ?? 0 );
            if ( $order_id > 0 ) {
                $order = wc_get_order( $order_id );
                if ( $order instanceof \WC_Order ) {
                    $customer_id = absint( $order->get_customer_id() );
                }
            }
        }

        if ( $customer_id <= 0 ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta delete action could not resolve a registered customer id.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( ! function_exists( 'delete_user_meta' ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Customer meta delete action requires WordPress user meta functions.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        delete_user_meta( $customer_id, $meta_key );

        $this->append_canvas_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: meta key */
                __( 'Customer meta removed: %s', 'codela-commerce-toolkit' ),
                $meta_key
            ),
            200
        );
    }

    public function handle_canvas_wait_action( array $node, string $event, array $payload ): void {
        $delay_minutes = absint( $node['delay_minutes'] ?? 0 );
        $node_id       = sanitize_key( (string) ( $node['id'] ?? '' ) );

        if ( $delay_minutes <= 0 || $node_id === '' ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'failed',
                __( 'Wait action requires a delay greater than zero.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $timestamp = time() + ( $delay_minutes * MINUTE_IN_SECONDS );

        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( $timestamp, 'codela_canvas_resume_wait_action', [ $node_id, $event, $payload ], 'codela' );
        } else {
            wp_schedule_single_event( $timestamp, 'codela_canvas_resume_wait_action', [ $node_id, $event, $payload ] );
        }

        $this->append_delivery_log(
            [
                'node_id'    => $node_id,
                'event'      => $event,
                'channel'    => 'wait',
                'status'     => 'queued',
                'http_code'  => 202,
                'response_excerpt' => sprintf(
                    /* translators: %d: wait time in minutes */
                    __( 'Flow paused. Resume queued in %d minute(s).', 'codela-commerce-toolkit' ),
                    $delay_minutes
                ),
                'sent_at'    => current_time( 'mysql' ),
            ]
        );
    }

    public function resume_canvas_wait_action( string $node_id, string $event, array $payload ): void {
        $node_id = sanitize_key( $node_id );
        if ( $node_id === '' || $event === '' || empty( $payload ) ) {
            return;
        }

        $state = $this->apply_action_availability_to_state( $this->get_canvas_state() );
        $node  = $this->find_node_by_id( $state, $node_id );
        if ( is_array( $node ) ) {
            $this->append_canvas_action_log(
                $node,
                $event,
                'success',
                __( 'Wait finished. Continuing to the next connected nodes.', 'codela-commerce-toolkit' ),
                200
            );
        }
        $this->dispatch_descendants_from_node( $state, $node_id, $event, $payload );
    }

    private function deliver_internal( array $node, string $event, array $payload ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            CanvasDelivery::deliver_internal(
                $node,
                $event,
                $payload,
                fn( array $entry ) => $this->append_delivery_log( $entry )
            );
        }
    }

    private function dispatch_descendants_from_node( array $state, string $start_node_id, string $event, array $payload ): void {
        $node_map = [];
        $outgoing = [];

        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( is_array( $node ) ) {
                $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
            }
        }

        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            if ( ! is_array( $edge ) ) {
                continue;
            }

            $from          = (string) ( $edge['from'] ?? '' );
            $to            = (string) ( $edge['to'] ?? '' );
            $source_handle = sanitize_key( (string) ( $edge['source_handle'] ?? ( $edge['sourceHandle'] ?? '' ) ) );
            if ( $from !== '' && $to !== '' ) {
                $outgoing[ $from ][] = [
                    'to'            => $to,
                    'source_handle' => $source_handle,
                ];
            }
        }

        $queue   = $this->canvas_edge_target_ids( (array) ( $outgoing[ $start_node_id ] ?? [] ) );
        $visited = [];

        while ( ! empty( $queue ) ) {
            $current_id = (string) array_shift( $queue );
            if ( $current_id === '' || isset( $visited[ $current_id ] ) ) {
                continue;
            }

            $visited[ $current_id ] = true;
            $node = $node_map[ $current_id ] ?? null;
            if ( ! is_array( $node ) || empty( $node['enabled'] ) ) {
                continue;
            }

            $type = (string) ( $node['type'] ?? '' );

            if ( $type === 'filter' ) {
                if ( $this->canvas_filter_matches( $node, $payload ) ) {
                    array_push( $queue, ...$this->canvas_edge_target_ids( (array) ( $outgoing[ $current_id ] ?? [] ) ) );
                }
                continue;
            }

            if ( $type === 'condition' ) {
                $handle = $this->canvas_condition_matches( $node, $payload ) ? 'output-true' : 'output-false';
                array_push( $queue, ...$this->canvas_edge_target_ids_for_handle( (array) ( $outgoing[ $current_id ] ?? [] ), $handle ) );
                continue;
            }

            if ( ! $this->canvas_action_matches_transition( $node, $payload ) ) {
                continue;
            }

            if ( $type === 'action_internal' ) {
                $this->deliver_internal( $node, $event, $payload );
                continue;
            }

            if ( $type === 'action_external' ) {
                $this->queue_external_delivery( $current_id, $event, $payload );
                continue;
            }

            if ( $type === 'action_wait' ) {
                $this->dispatch_bridge_action( $node, $event, $payload );
                continue;
            }

            if ( in_array( $type, self::get_dispatchable_action_types(), true ) ) {
                $this->dispatch_bridge_action( $node, $event, $payload );
            }
        }
    }

    private function canvas_edge_target_id( $edge_entry ): string {
        if ( is_array( $edge_entry ) ) {
            return (string) ( $edge_entry['to'] ?? '' );
        }

        return (string) $edge_entry;
    }

    private function canvas_edge_source_handle( $edge_entry ): string {
        if ( is_array( $edge_entry ) ) {
            return sanitize_key( (string) ( $edge_entry['source_handle'] ?? ( $edge_entry['sourceHandle'] ?? '' ) ) );
        }

        return '';
    }

    private function canvas_edge_target_ids( array $edge_entries ): array {
        $targets = [];

        foreach ( $edge_entries as $edge_entry ) {
            $target_id = $this->canvas_edge_target_id( $edge_entry );
            if ( $target_id !== '' ) {
                $targets[] = $target_id;
            }
        }

        return $targets;
    }

    private function canvas_edge_target_ids_for_handle( array $edge_entries, string $handle ): array {
        $targets = [];

        foreach ( $edge_entries as $edge_entry ) {
            $target_id     = $this->canvas_edge_target_id( $edge_entry );
            $source_handle = $this->canvas_edge_source_handle( $edge_entry );

            if ( $target_id === '' ) {
                continue;
            }

            if ( $source_handle === $handle || ( $source_handle === '' && $handle === 'output-true' ) ) {
                $targets[] = $target_id;
            }
        }

        return $targets;
    }

    private function canvas_filter_matches( array $node, array $payload ): bool {
        $kind = (string) ( $node['kind'] ?? 'status_transition' );
        if ( $kind === 'field_match' ) {
            $field_path        = (string) ( $node['field_path'] ?? '' );
            $operator          = sanitize_key( (string) ( $node['operator'] ?? 'eq' ) );
            $comparison_value  = (string) ( $node['comparison_value'] ?? '' );
            $resolved_value    = $this->resolve_canvas_payload_value( $payload, $field_path );
            $resolved_string   = is_scalar( $resolved_value ) ? strtolower( trim( (string) $resolved_value ) ) : '';
            $comparison_string = strtolower( trim( $comparison_value ) );

            if ( $operator === 'exists' ) {
                return $resolved_value !== null && $resolved_string !== '';
            }

            if ( $operator === 'not_exists' ) {
                return $resolved_value === null || $resolved_string === '';
            }

            if ( $resolved_value === null ) {
                return false;
            }

            if ( in_array( $operator, [ 'gt', 'gte', 'lt', 'lte' ], true ) ) {
                if ( ! is_numeric( $resolved_string ) || ! is_numeric( $comparison_string ) ) {
                    return false;
                }

                $resolved_number   = (float) $resolved_string;
                $comparison_number = (float) $comparison_string;

                if ( $operator === 'gt' ) {
                    return $resolved_number > $comparison_number;
                }

                if ( $operator === 'gte' ) {
                    return $resolved_number >= $comparison_number;
                }

                if ( $operator === 'lt' ) {
                    return $resolved_number < $comparison_number;
                }

                return $resolved_number <= $comparison_number;
            }

            if ( $operator === 'neq' ) {
                return $resolved_string !== $comparison_string;
            }

            if ( $operator === 'contains' ) {
                return $comparison_string !== '' && strpos( $resolved_string, $comparison_string ) !== false;
            }

            if ( $operator === 'not_contains' ) {
                return $comparison_string === '' || strpos( $resolved_string, $comparison_string ) === false;
            }

            return $resolved_string === $comparison_string;
        }

        if ( $kind !== 'status_transition' ) {
            return true;
        }

        $order       = is_array( $payload['order'] ?? null ) ? $payload['order'] : [];
        $from_status = sanitize_key( (string) ( $order['status_from'] ?? '' ) );
        $to_status   = sanitize_key( (string) ( $order['status_to'] ?? '' ) );
        $filter_from = sanitize_key( (string) ( $node['from_status'] ?? '' ) );
        $filter_to   = sanitize_key( (string) ( $node['to_status'] ?? '' ) );

        if ( $filter_from !== '' && $filter_from !== $from_status ) {
            return false;
        }

        if (
            $filter_to !== '' &&
            $filter_to !== $to_status &&
            ! (
                in_array( $filter_to, [ 'shipped', 'kargoda' ], true ) &&
                in_array( $to_status, [ 'shipped', 'kargoda' ], true )
            )
        ) {
            return false;
        }

        return true;
    }

    private function canvas_condition_matches( array $node, array $payload ): bool {
        $condition = $node;
        $condition['kind'] = 'field_match';

        return $this->canvas_filter_matches( $condition, $payload );
    }

    private function canvas_action_matches_transition( array $node, array $payload ): bool {
        $filter_from = sanitize_key( (string) ( $node['from_status'] ?? '' ) );
        $filter_to   = sanitize_key( (string) ( $node['to_status'] ?? '' ) );
        $template_key = sanitize_key( (string) ( $node['template_key'] ?? '' ) );

        if ( $filter_to === '' ) {
            $template_targets = [
                'status_on-hold'    => 'on-hold',
                'status_processing' => 'processing',
                'status_shipped'    => 'shipped',
                'status_completed'  => 'completed',
                'status_cancelled'  => 'cancelled',
                'status_refunded'   => 'refunded',
            ];
            $filter_to    = (string) ( $template_targets[ $template_key ] ?? '' );
        }

        if ( $filter_from === '' && $filter_to === '' ) {
            return true;
        }

        $order       = is_array( $payload['order'] ?? null ) ? $payload['order'] : [];
        $from_status = sanitize_key( (string) ( $order['status_from'] ?? '' ) );
        $to_status   = sanitize_key( (string) ( $order['status_to'] ?? '' ) );

        if ( $filter_from !== '' && $filter_from !== $from_status ) {
            return false;
        }

        if (
            $filter_to !== '' &&
            $filter_to !== $to_status &&
            ! (
                $template_key === 'status_shipped' &&
                in_array( $filter_to, [ 'shipped', 'kargoda' ], true ) &&
                in_array( $to_status, [ 'shipped', 'kargoda' ], true )
            )
        ) {
            return false;
        }

        return true;
    }

    private function resolve_canvas_payload_value( array $payload, string $field_path ) {
        $segments = array_values( array_filter( array_map( 'trim', explode( '.', $field_path ) ) ) );
        if ( empty( $segments ) ) {
            return null;
        }

        $cursor = $payload;
        foreach ( $segments as $segment ) {
            if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
                return null;
            }

            $cursor = $cursor[ $segment ];
        }

        return $cursor;
    }

    private function build_envelope( string $event, array $payload ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            return CanvasDelivery::build_envelope( $event, $payload );
        }
        return [ 'event' => $event, 'payload' => $payload ];
    }

    private function build_sample_payload( string $event ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            return CanvasDelivery::build_sample_payload( $event );
        }
        return [ 'order' => [ 'id' => 1001 ], 'customer' => [ 'email' => 'demo@example.com', 'phone' => '+900000000000' ] ];
    }

    private function build_test_feedback( array $node, string $event, array $payload, array $envelope ): array {
        self::ensure_canvas_runtime_loaded();

        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) && method_exists( __NAMESPACE__ . '\\CanvasDelivery', 'build_test_feedback' ) ) {
            return CanvasDelivery::build_test_feedback( $node, $event, $payload, $envelope );
        }
        return [
            'route' => (string) ( $node['type'] ?? '' ),
            'recipient_type' => '',
            'recipient' => '',
            'warnings' => [],
            'payload_keys' => array_keys( $payload ),
        ];
    }

    public function deliver_internal_email( array $node, string $event, array $payload ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            CanvasDelivery::deliver_internal_email( $node, $event, $payload );
        }
    }

    public function deliver_external( string $node_id, string $event, array $payload ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasDelivery', 'class-canvas-delivery.php' ) ) {
            if ( $this->should_brain_pause_external_delivery( $payload ) ) {
                $this->record_brain_paused_external_delivery( $node_id, $event );
                return;
            }

            CanvasDelivery::deliver_external(
                $node_id,
                $event,
                $payload,
                fn(): array => $this->get_canvas_state(),
                fn( array $state, string $lookup_node_id ): ?array => $this->find_node_by_id( $state, $lookup_node_id ),
                fn( array $entry ) => $this->append_delivery_log( $entry )
            );
        }
    }

    private function should_brain_pause_external_delivery( array $payload ): bool {
        if ( ! class_exists( '\Codela\System\CodelaBrain\AutopilotEngine' ) ) {
            return false;
        }

        if ( class_exists( '\Codela\System\CodelaBrain\PolicyEngine' ) && ! \Codela\System\CodelaBrain\PolicyEngine::is_autonomy_enabled() ) {
            return false;
        }

        if ( $this->is_canvas_test_payload( $payload ) ) {
            return false;
        }

        return \Codela\System\CodelaBrain\AutopilotEngine::is_action_active( 'webhooks', 'pause_candidate', 'autopilot' );
    }

    private function is_canvas_test_payload( array $payload ): bool {
        if ( ! empty( $payload['_is_canvas_test'] ) || ! empty( $payload['payload']['_is_canvas_test'] ) ) {
            return true;
        }

        $original = is_array( $payload['__codela_original_payload'] ?? null ) ? $payload['__codela_original_payload'] : [];
        if ( ! empty( $original['_is_canvas_test'] ) || ! empty( $original['payload']['_is_canvas_test'] ) ) {
            return true;
        }

        return false;
    }

    private function record_brain_paused_external_delivery( string $node_id, string $event ): void {
        $node_id = sanitize_text_field( $node_id );
        if ( '' === $node_id ) {
            return;
        }

        $state = $this->get_canvas_state();
        $node  = $this->find_node_by_id( $state, $node_id );
        if ( ! is_array( $node ) || ( $node['type'] ?? '' ) !== 'action_external' || empty( $node['enabled'] ) ) {
            return;
        }

        $url     = esc_url_raw( (string) ( $node['url'] ?? '' ) );
        $message = __( 'Brain temporarily paused this external webhook delivery after repeated failures.', 'codela-commerce-toolkit' );

        $this->append_delivery_log(
            [
                'node_id'          => $node_id,
                'event'            => $event,
                'url'              => $url,
                'http_code'        => 0,
                'response_excerpt' => $message,
                'status'           => 'paused',
                'sent_at'          => current_time( 'mysql' ),
            ]
        );

        if ( class_exists( '\Codela\System\CodelaBrain\AutopilotEngine' ) && $this->should_record_brain_pause_runtime_event( $node_id, $event ) ) {
            \Codela\System\CodelaBrain\AutopilotEngine::record_runtime_event(
                [
                    'module'       => 'webhooks',
                    'module_label' => __( 'Flowboard', 'codela-commerce-toolkit' ),
                    'state'        => 'critical',
                    'policy_mode'  => 'autopilot',
                    'action'       => 'webhook_delivery_paused',
                    'severity'     => 'critical',
                    'summary'      => sanitize_text_field( $event . ' / ' . $node_id ),
                    'message'      => $message,
                    'applied'      => true,
                ]
            );
        }
    }

    private function should_record_brain_pause_runtime_event( string $node_id, string $event ): bool {
        $key = 'codela_brain_webhook_pause_' . md5( $event . '|' . $node_id );
        if ( get_transient( $key ) ) {
            return false;
        }

        set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
        return true;
    }

    private function find_node_by_id( array $state, string $node_id ): ?array {

        foreach ( $state['nodes'] as $node ) {
            if ( (string) ( $node['id'] ?? '' ) === $node_id ) {
                return $node;
            }
        }

        return null;
    }

    private function get_delivery_logs(): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasLogRepository', 'class-canvas-log-repository.php' ) ) {
            return CanvasLogRepository::get_logs( self::OPTION_LOGS );
        }
        $logs = get_option( self::OPTION_LOGS, [] );
        return is_array( $logs ) ? $logs : [];
    }

    /**
     * Public proxy for append_delivery_log used by CanvasDelivery::append_simulated_test_log.
     * Allows external callers (e.g. the static delivery helper) to write a log entry
     * via the module instance without exposing the full private method.
     */
    public function append_delivery_log_public( array $entry ): void {
        $this->append_delivery_log( $entry );
    }

    private function append_canvas_action_log( array $node, string $event, string $status, string $message, int $http_code = 200 ): void {
        $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
        if ( $type === '' ) {
            return;
        }

        $channel = '';
        if ( $type === 'action_wait' ) {
            $channel = 'wait';
        } elseif ( strpos( $type, 'action_' ) === 0 ) {
            $channel = str_replace( 'action_', '', $type );
        }

        $this->append_delivery_log(
            [
                'node_id'          => sanitize_text_field( (string) ( $node['id'] ?? '' ) ),
                'event'            => $event,
                'channel'          => $channel,
                'http_code'        => $http_code,
                'response_excerpt' => $message,
                'status'           => $status,
                'sent_at'          => current_time( 'mysql' ),
            ]
        );
    }

    /**
     * Static proxy for bridge modules that need to record a Canvas action log entry
     * without holding a reference to the Module instance. Called by helpdesk, fraud,
     * finance, marketplace-sync, and cart-recovery canvas action handlers.
     *
     * @param array  $node      The Canvas node that was processed.
     * @param string $event     The Canvas event key (e.g. 'support.ticket_created').
     * @param string $status    'success' | 'failed' | 'queued'.
     * @param string $message   Human-readable result description.
     * @param int    $http_code HTTP-style status code (200 = ok, 0 = not applicable).
     */
    public static function record_bridge_action_log( array $node, string $event, string $status, string $message, int $http_code = 200 ): void {
        self::instance()->append_canvas_action_log( $node, $event, $status, $message, $http_code );
    }

    /**
     * Used by modules that handle delivery themselves (system_managed nodes).
     * Writes a FlowBoard log entry with the real delivery result so the log
     * reflects what actually happened instead of the dispatcher's skipped state.
     */
    public static function record_managed_delivery_log( string $event, string $channel, string $status, string $message, int $http_code = 200 ): void {
        self::instance()->append_delivery_log_public( [
            'node_id'          => 'system_' . sanitize_key( $channel ),
            'event'            => $event,
            'channel'          => sanitize_key( $channel ),
            'http_code'        => $http_code,
            'response_excerpt' => $message,
            'status'           => $status,
            'sent_at'          => current_time( 'mysql' ),
        ] );
    }

    private function save_delivery_logs( array $logs ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasLogRepository', 'class-canvas-log-repository.php' ) ) {
            CanvasLogRepository::save_logs( self::OPTION_LOGS, $logs );
            return;
        }
        update_option( self::OPTION_LOGS, array_values( $logs ), false );
    }

    private function append_delivery_log( array $entry ): void {
        if ( self::ensure_canvas_helper_loaded( 'CanvasLogRepository', 'class-canvas-log-repository.php' ) ) {
            CanvasLogRepository::append_log( self::OPTION_LOGS, $entry, self::MAX_FREE_LOGS );
            return;
        }
        $logs = $this->get_delivery_logs();
        array_unshift( $logs, $entry );
        $this->save_delivery_logs( array_slice( $logs, 0, self::MAX_FREE_LOGS ) );
    }


    private function get_order_status_options(): array {
        $options = [];

        if ( function_exists( 'codela_get_selectable_wc_order_statuses_safe' ) ) {
            $order_statuses = codela_get_selectable_wc_order_statuses_safe();
        } elseif ( function_exists( 'codela_get_wc_order_statuses_safe' ) ) {
            $order_statuses = codela_get_wc_order_statuses_safe();
            unset( $order_statuses['wc-kargoda'] );
        } else {
            $order_statuses = [];
        }

        foreach ( $order_statuses as $status_key => $status_label ) {
            $options[] = [
                'value' => sanitize_key( str_replace( 'wc-', '', (string) $status_key ) ),
                'label' => wp_strip_all_tags( (string) $status_label ),
            ];
        }

        if ( empty( $options ) ) {
            $fallbacks = [
                'pending'    => __( 'Pending payment', 'codela-commerce-toolkit' ),
                'on-hold'    => __( 'On hold', 'codela-commerce-toolkit' ),
                'processing' => __( 'Processing', 'codela-commerce-toolkit' ),
                'completed'  => __( 'Completed', 'codela-commerce-toolkit' ),
                'cancelled'  => __( 'Cancelled', 'codela-commerce-toolkit' ),
                'refunded'   => __( 'Refunded', 'codela-commerce-toolkit' ),
                'failed'     => __( 'Failed', 'codela-commerce-toolkit' ),
            ];

            foreach ( $fallbacks as $status_key => $status_label ) {
                $options[] = [
                    'value' => sanitize_key( (string) $status_key ),
                    'label' => wp_strip_all_tags( (string) $status_label ),
                ];
            }
        }

        return $options;
    }


    public static function get_module_bridge_action_handlers(): array {
        $handlers = [];

        foreach ( self::get_module_bridge_definitions() as $bridge ) {
            foreach ( (array) ( $bridge['action_handlers'] ?? [] ) as $type => $handler ) {
                $handler_type = sanitize_key( (string) $type );
                if ( $handler_type === '' ) {
                    continue;
                }

                $handlers[ $handler_type ] = $handler;
            }
        }

        return $handlers;
    }


    public static function get_module_bridge_custom_actions(): array {
        $definitions = [];

        $module_registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
        $is_pro          = function_exists( 'codela_is_pro' ) && codela_is_pro();

        foreach ( self::get_module_bridge_definitions() as $bridge ) {
            $module_slug  = sanitize_key( (string) ( $bridge['module'] ?? '' ) );
            // Bridge-level flag is authoritative; fall back to module registry type.
            if ( ! empty( $bridge['requires_pro'] ) ) {
                $requires_pro = true;
            } else {
                $module_type  = sanitize_key( (string) ( $module_registry[ $module_slug ]['type'] ?? 'starter' ) );
                $requires_pro = in_array( $module_type, [ 'pro', 'business' ], true );
            }

            // In free builds, hide nodes that belong to pro modules entirely.
            if ( $requires_pro && ! $is_pro ) {
                continue;
            }

            $module_type = $requires_pro ? 'pro' : sanitize_key( (string) ( $module_registry[ $module_slug ]['type'] ?? 'starter' ) );

            foreach ( (array) ( $bridge['custom_actions'] ?? [] ) as $definition ) {
                if ( ! is_array( $definition ) ) {
                    continue;
                }

                $kind = sanitize_key( (string) ( $definition['kind'] ?? '' ) );
                if ( $kind === '' ) {
                    continue;
                }

                $definitions[ $kind ] = array_merge(
                    [
                        'module'          => $module_slug,
                        'module_type'     => $module_type,
                        'requires_pro'    => $requires_pro,
                        'kind'            => $kind,
                        'type'            => '',
                        'label'           => '',
                        'description'     => '',
                        'group'           => '',
                        'event_prefix'    => 'flow.',
                        'button_i18n_key' => '',
                        'section_i18n_key'=> '',
                        'requirements'    => [],
                        'summary'         => [],
                        'fields'          => [],
                    ],
                    $definition,
                    [ 'kind' => $kind ]
                );
            }
        }

        return array_values( $definitions );
    }


    public static function get_dispatchable_action_types(): array {
        $types = [
            'action_internal'             => true,
            'action_external'             => true,
            'action_wait'                 => true,
            'action_state_generic'        => true,
            'action_order_cart_status_generic' => true,
            'action_ticket_status_generic'     => true,
        ];

        foreach ( self::get_module_bridge_action_handlers() as $type => $handler ) {
            $action_type = sanitize_key( (string) $type );
            if ( strpos( $action_type, 'action_' ) === 0 ) {
                $types[ $action_type ] = true;
            }
        }

        return array_keys( $types );
    }


    public static function get_internal_notification_visibility_bucket_map(): array {
        $map = [];

        foreach ( self::get_internal_notification_registry() as $event => $entry ) {
            $bucket = sanitize_key( (string) ( $entry['visibility_bucket'] ?? '' ) );
            if ( $bucket !== '' ) {
                $map[ (string) $event ] = $bucket;
            }
        }

        return $map;
    }


    public static function get_supported_internal_events(): array {
        return array_keys( self::get_internal_notification_registry() );
    }


    public static function get_default_internal_recipient_map(): array {
        $map = [];

        foreach ( self::get_internal_notification_registry() as $event => $entry ) {
            $map[ (string) $event ] = sanitize_key( (string) ( $entry['recipient'] ?? '' ) );
        }

        return $map;
    }


    private static function get_seed_action_catalog(): array {
        return self::get_event_action_catalog();
    }

    public static function get_runtime_action_catalog(): array {
        $catalog = self::get_seed_action_catalog();

        if ( ! self::ensure_canvas_runtime_loaded() ) {
            $supported = array_fill_keys( self::get_supported_internal_events(), true );
            $runtime   = [];

            foreach ( $catalog as $event => $actions ) {
                $event_key = (string) $event;

                if ( ! isset( $supported[ $event_key ] ) ) {
                    $runtime[ $event_key ] = [];
                    continue;
                }

                $runtime[ $event_key ] = array_values(
                    array_filter(
                        (array) $actions,
                        static function ( $action ): bool {
                            return is_array( $action );
                        }
                    )
                );
            }

            return $runtime;
        }

        return CanvasRuntime::get_runtime_action_catalog(
            $catalog,
            self::get_supported_internal_events()
        );
    }


    public static function get_registered_events(): array {
        $default_events = [
            [
                'key'    => 'pre-purchase',
                'label'  => __( 'Pre-Purchase', 'codela-commerce-toolkit' ),
                'icon'   => 'cart',
                'events' => [
                    [ 'key' => 'cart.abandoned', 'label' => __( 'Cart became abandoned', 'codela-commerce-toolkit' ), 'description' => __( 'Runs after the configured delay when an open cart is confirmed as abandoned. Use this for customer recovery reminders.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'cart.recovered', 'label' => __( 'Abandoned cart was recovered', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a previously abandoned cart becomes an order. Use this for admin follow-up, reporting, or internal automation.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'orders',
                'label'  => __( 'Orders', 'codela-commerce-toolkit' ),
                'icon'   => 'package',
                'events' => [
                    [ 'key' => 'order.created', 'label' => __( 'Order was created', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when WooCommerce creates a new order. Use this for admin alerts, first order routing, or new order automations.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'order.status_changed', 'label' => __( 'Order status changed', 'codela-commerce-toolkit' ), 'description' => __( 'Runs whenever an order moves from one status to another. Use filters to target a specific new status.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'order.completed', 'label' => __( 'Order was completed', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when an order reaches the completed status. Use this for final customer updates or after-sale automations.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'order.cancelled', 'label' => __( 'Order was cancelled', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when an order is cancelled. Use this for customer updates, admin follow-up, or stock/payment cleanup.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'order.refunded', 'label' => __( 'Order was refunded', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when an order is refunded. Use this for finance follow-up, customer updates, or internal reporting.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'delivery',
                'label'  => __( 'Delivery', 'codela-commerce-toolkit' ),
                'icon'   => 'truck',
                'events' => [
                    [ 'key' => 'cargo.tracking_saved', 'label' => __( 'Tracking details were saved', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when cargo company or tracking details are saved to an order. Use this for internal follow-up, ERP/marketplace sync, or admin automation. Standard customer shipping notifications should be handled by the order status flow.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'delay.detected', 'label' => __( 'Delivery delay was detected', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when the delay monitor finds an order that appears late. Use this for admin review or customer delay updates.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'post-purchase',
                'label'  => __( 'Post-Purchase', 'codela-commerce-toolkit' ),
                'icon'   => 'star',
                'events' => [
                    [ 'key' => 'review.request_due', 'label' => __( 'Review request became due', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when the review reminder schedule says it is time to ask the customer for a review.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'finance',
                'label'  => __( 'Finance', 'codela-commerce-toolkit' ),
                'icon'   => 'receipt',
                'events' => [
                    [ 'key' => 'eft.request_created', 'label' => __( 'Bank transfer notice was submitted', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a customer submits a bank transfer notification form. Use this for admin payment review.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'eft.request_approved', 'label' => __( 'Bank transfer notice was approved', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a bank transfer notification is approved. Use this to continue payment or order automations.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'payment.overdue', 'label' => __( 'Payment reminder became due', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when an unpaid order reaches the configured payment reminder time.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'quote.created', 'label' => __( 'Quote request was created', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a new quote request or quote document is created. Use this for sales follow-up.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'support',
                'label'  => __( 'Support', 'codela-commerce-toolkit' ),
                'icon'   => 'life-buoy',
                'events' => [
                    [ 'key' => 'support.ticket_created', 'label' => __( 'Support ticket was opened', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a customer opens a new support request. Use this for admin alerts or ticket routing.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'support.ticket_replied', 'label' => __( 'Support ticket received a reply', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when the customer or team adds a reply to a support ticket. Use filters if only customer replies should trigger actions.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'support.ticket_status_changed', 'label' => __( 'Support ticket status changed', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a support ticket moves to another status. Use this for customer updates or internal follow-up.', 'codela-commerce-toolkit' ) ],
                ],
            ],
            [
                'key'    => 'risk-stock',
                'label'  => __( 'Risk & Stock', 'codela-commerce-toolkit' ),
                'icon'   => 'alert-triangle',
                'events' => [
                    [ 'key' => 'fraud.flagged', 'label' => __( 'Order was flagged as risky', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when fraud protection marks an order as risky. Use this for manual review or admin escalation.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'stock.low', 'label' => __( 'Product stock became low', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a product reaches the configured low stock threshold. Use this for purchasing or admin alerts.', 'codela-commerce-toolkit' ) ],
                    [ 'key' => 'stock.out', 'label' => __( 'Product went out of stock', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a product becomes unavailable. Use this for admin alerts or marketplace synchronization.', 'codela-commerce-toolkit' ) ],
                ],
            ],
        ];

        $default_events = self::merge_registered_event_groups(
            $default_events,
            self::get_bridge_registered_events()
        );

        return apply_filters( 'codela_canvas_registered_events', $default_events );
    }


    public static function get_flat_event_map(): array {
        $flat = [];

        foreach ( self::get_registered_events() as $group ) {
            foreach ( (array) ( $group['events'] ?? [] ) as $event ) {
                $event_key = (string) ( $event['key'] ?? '' );
                if ( $event_key === '' ) {
                    continue;
                }

                $flat[ $event_key ] = [
                    'label'       => (string) ( $event['label'] ?? $event_key ),
                    'description' => (string) ( $event['description'] ?? '' ),
                    'group'       => (string) ( $group['label'] ?? '' ),
                    'group_key'   => (string) ( $group['key'] ?? '' ),
                ];
            }
        }

        return $flat;
    }


    public function get_canvas_state(): array {
        $state = [ 'nodes' => [], 'edges' => [] ];
        $load_path = 'unknown';

        // Capture whether this is a first-load-after-upgrade BEFORE the helper
        // advances the version option. Used to one-shot clean stale layout
        // coordinates that pre-date the graph-integrity seed repair.
        $stored_state_version = (int) get_option( self::OPTION_STATE_VERSION, 0 );
        $state_upgraded       = ( $stored_state_version > 0 && $stored_state_version < self::STATE_VERSION );

        if ( self::ensure_canvas_helper_loaded( 'CanvasState', 'class-canvas-state.php' ) ) {
            $load_path = 'canvas_helper';
            $state = CanvasState::get_canvas_state(
                self::OPTION_STATE,
                self::OPTION_STATE_VERSION,
                self::STATE_VERSION,
                fn( array $payload ): array => $this->sanitize_canvas_state( $payload ),
                fn( array $payload ): array => $this->merge_seed_state( $payload ),
                fn( array $payload ): array => $this->save_canvas_state( $payload ),
                fn(): array => $this->maybe_migrate_legacy_flows(),
                fn(): array => $this->build_initial_canvas_state()
            );
        } else {
            $raw = get_option( self::OPTION_STATE, null );
            if ( is_string( $raw ) && $raw !== '' ) {
                $decoded = json_decode( $raw, true );
                if ( is_array( $decoded ) ) {
                    $load_path = 'option_json';
                    $state = $this->sanitize_canvas_state( $decoded );
                }
            } elseif ( is_array( $raw ) ) {
                $load_path = 'option_array';
                $state = $this->sanitize_canvas_state( $raw );
            }

            if ( empty( $state['nodes'] ) ) {
                $load_path = 'initial_seed';
                $state = $this->build_initial_canvas_state();
                $state = $this->save_canvas_state( $state );
            }
        }

        if ( $this->canvas_state_needs_seed_repair( $state ) ) {
            $repaired = $this->merge_seed_state( $state );
            if ( empty( $repaired['nodes'] ) || $this->canvas_state_needs_seed_repair( $repaired ) ) {
                $repaired = $this->build_initial_canvas_state();
            }
            // Graph-integrity repair just reshaped the flow. Any absolute x/y
            // persisted from the broken state is stale and will trick the
            // client's saved-layout probe into reusing the old positions.
            // Wipe positions so computeFallbackLayout runs on the next render.
            $repaired = $this->reset_node_positions_for_relayout( $repaired );
            $state    = $this->save_canvas_state( $repaired );
        } elseif ( $state_upgraded && ! empty( $state['nodes'] ) ) {
            // One-shot migration for installs that were already seed-repaired
            // before the layout reset shipped. Their state is graph-healthy
            // but still carries stale absolute positions from the broken
            // period. Wipe positions once so the client relays out cleanly.
            $state = $this->save_canvas_state(
                $this->reset_node_positions_for_relayout( $state )
            );
        }

        if ( ! $this->canvas_state_needs_seed_repair( $state ) && ! (bool) get_option( self::OPTION_SHIPPED_SEED_SYNCED, false ) ) {
            if ( $this->canvas_state_needs_shipped_seed_sync( $state ) ) {
                $synced = $this->merge_seed_state( $state );
                if ( ! $this->canvas_state_needs_shipped_seed_sync( $synced ) ) {
                    $state = $this->save_canvas_state( $synced );
                    update_option( self::OPTION_SHIPPED_SEED_SYNCED, 1, false );
                }
            } else {
                update_option( self::OPTION_SHIPPED_SEED_SYNCED, 1, false );
            }
        }

        if ( ! (bool) get_option( self::OPTION_SHIPPED_SEED_DEDUPED, false ) ) {
            $deduped = $this->normalize_shipped_seed_state( $state );
            if ( $deduped !== $state ) {
                $state = $this->save_canvas_state( $deduped );
            }
            update_option( self::OPTION_SHIPPED_SEED_DEDUPED, 1, false );
        }

        if ( ! (bool) get_option( self::OPTION_CARGO_TRACKING_CUSTOMER_SEED_REMOVED, false ) ) {
            $normalized = $this->normalize_cargo_tracking_customer_seed_state( $state );
            if ( $normalized !== $state ) {
                $state = $this->save_canvas_state( $normalized );
            }
            update_option( self::OPTION_CARGO_TRACKING_CUSTOMER_SEED_REMOVED, 1, false );
        }

        if ( ! $this->canvas_state_needs_seed_repair( $state ) && ! (bool) get_option( self::OPTION_SHIPPED_EMAIL_SEED_SYNCED, false ) ) {
            if ( $this->canvas_state_needs_shipped_email_seed_sync( $state ) ) {
                $synced = $this->merge_seed_state( $state );
                if ( ! $this->canvas_state_needs_shipped_email_seed_sync( $synced ) ) {
                    $state = $this->save_canvas_state( $synced );
                    update_option( self::OPTION_SHIPPED_EMAIL_SEED_SYNCED, 1, false );
                }
            } else {
                update_option( self::OPTION_SHIPPED_EMAIL_SEED_SYNCED, 1, false );
            }
        }

        if ( ! $this->canvas_state_needs_seed_repair( $state ) && (int) get_option( self::OPTION_SHIPPED_SEED_SCHEMA, 0 ) < self::SHIPPED_SEED_SCHEMA_VERSION ) {
            $needs_sync = $this->canvas_state_needs_shipped_seed_sync( $state ) || $this->canvas_state_needs_shipped_email_seed_sync( $state );
            if ( $needs_sync ) {
                $synced = $this->merge_seed_state( $state );
                if ( ! $this->canvas_state_needs_shipped_seed_sync( $synced ) && ! $this->canvas_state_needs_shipped_email_seed_sync( $synced ) ) {
                    $state = $this->save_canvas_state( $synced );
                    update_option( self::OPTION_SHIPPED_SEED_SYNCED, 1, false );
                    update_option( self::OPTION_SHIPPED_EMAIL_SEED_SYNCED, 1, false );
                }
            }
            update_option( self::OPTION_SHIPPED_SEED_SCHEMA, self::SHIPPED_SEED_SCHEMA_VERSION, false );
        }

        $this->log_canvas_state_transition( 'GET_CANVAS_STATE_RESULT', $this->capture_canvas_node_snapshot( $state ), [ 'path' => $load_path ] );

        return $state;
    }

    public function get_runtime_canvas_seed(): array {

        return $this->build_initial_canvas_state();
    }

    public function get_manage_view_data(): array {
        $state = $this->apply_action_availability_to_state( $this->get_canvas_state() );
        $events = self::get_registered_events();

        return [
            'state'            => $state,
            'seed'             => $this->get_runtime_canvas_seed(),
            'events'           => $events,
            'event_map'        => self::get_flat_event_map(),
            'action_catalog'   => self::get_runtime_action_catalog(),
            'logs'             => ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) ? codela_webhooks_get_logs() : [],
            'group_counts'     => $this->get_group_visible_action_counts( $state, $events ),
            'runtime_contract' => self::ensure_canvas_runtime_loaded()
                ? CanvasRuntime::get_internal_delivery_contract()
                : [
                    'native_channels' => [ 'email', 'whatsapp', 'sms' ],
                    'native_events' => self::get_supported_internal_events(),
                    'native_variant_count' => 0,
                    'native_event_summaries' => [],
                    'extension_hooks' => [ 'codela_canvas_deliver_internal', 'codela_canvas_deliver_internal_email' ],
                    'smoke_cases' => [],
                ],
        ];
    }

    private function apply_action_availability_to_state( array $state ): array {
        if ( empty( $state['nodes'] ) || ! self::ensure_canvas_helper_loaded( 'CanvasMergeHelper', 'class-canvas-merge-helper.php' ) ) {
            return $state;
        }

        $node_map  = [];
        $incoming  = [];
        $nodes     = array_values( array_filter( (array) ( $state['nodes'] ?? [] ), 'is_array' ) );
        $edges     = array_values( array_filter( (array) ( $state['edges'] ?? [] ), 'is_array' ) );

        foreach ( $nodes as $node ) {
            $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
        }

        foreach ( $edges as $edge ) {
            $from = (string) ( $edge['from'] ?? '' );
            $to   = (string) ( $edge['to'] ?? '' );
            if ( $from !== '' && $to !== '' ) {
                $incoming[ $to ][] = $from;
            }
        }

        foreach ( $nodes as &$node ) {
            $node_type = (string) ( $node['type'] ?? '' );
            $node_id   = (string) ( $node['id'] ?? '' );

        // Seed trigger nodelari (trigger_ on ekli ID): modulun event tanimindan gelir,
        // canvas'tan duzenlenemez; system_managed olarak isaretle.
            if ( $node_type === 'trigger' && str_starts_with( $node_id, 'trigger_' ) ) {
                $node['availability_source'] = 'settings';
                $node['system_managed']      = 1;
                continue;
            }

        // Seed filter nodelari: source='seed' ile isaretlenmis filtreler.
        // (Bridge'den gelen ve ileride seed builder'dan source='seed' alan nodelar icin)
            if ( $node_type === 'filter' && sanitize_key( (string) ( $node['source'] ?? '' ) ) === 'seed' ) {
                $node['availability_source'] = 'settings';
                $node['system_managed']      = 1;
                continue;
            }

        // action_internal: ayarlardan gelen kanallari kontrol et.
            if ( $node_type !== 'action_internal' ) {
                continue;
            }

            if ( sanitize_key( (string) ( $node['source'] ?? '' ) ) === 'canvas' ) {
                continue;
            }

            $context = CanvasMergeHelper::resolve_node_context( $node_id, $node_map, $incoming );
            $event   = (string) ( $context['event'] ?? '' );
            if ( $event === '' ) {
                continue;
            }

            $is_available = self::is_internal_action_available( $event, $node );
            $node['enabled']             = $is_available ? 1 : 0;
        // Frontend icin acik isaretleyici alanlar; yeni alanlar eski client'lari bozmaz.
            $node['availability_source'] = 'settings';
            $node['system_managed']      = 1;
            $node['locked_by_settings']  = $is_available ? 0 : 1;
            $node['locked_reason']       = $is_available ? '' : 'settings_disabled';

            // Events where the owning module handles delivery directly — canvas nodes
            // are display-only for these; dispatcher must skip them to avoid double-send.
            $module_delivery_events = apply_filters( 'codela_canvas_module_delivery_events', [ 'cargo.tracking_saved' ] );
            if ( in_array( $event, $module_delivery_events, true ) ) {
                $node['module_delivers'] = 1;
            }
        }
        unset( $node );

        $state['nodes'] = $nodes;
        return $state;
    }

    private function get_group_visible_action_counts( array $state, array $events ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasGraphHelper', 'class-canvas-graph-helper.php' ) ) {
            return CanvasGraphHelper::get_group_visible_action_counts( $state, $events, self::get_dispatchable_action_types() );
        }

        $action_types = self::get_dispatchable_action_types();
        $counts = [];
        foreach ( $events as $group ) {
            $group_key = sanitize_key( (string) ( $group['key'] ?? '' ) );
            if ( $group_key === '' ) {
                continue;
            }

            $group_events = (array) ( $group['events'] ?? [] );
            $event_keys   = array_values(
                array_filter(
                    array_map(
                        static fn( array $event ): string => (string) ( $event['key'] ?? '' ),
                        $group_events
                    )
                )
            );

            $visible = $this->collect_visible_ids_for_group( $state, $group_key, $event_keys );
            $count   = 0;

            foreach ( $visible as $visible_id ) {
                $node = $this->find_node_by_id( $state, (string) $visible_id );
                if ( is_array( $node ) && ( in_array( (string) ( $node['type'] ?? '' ), [ 'filter', 'condition' ], true ) || in_array( (string) ( $node['type'] ?? '' ), $action_types, true ) ) ) {
                    $count++;
                }
            }

            $counts[ $group_key ] = [
                'event_count'  => count( $group_events ),
                'action_count' => $count,
            ];
        }

        return $counts;
    }

    private function collect_visible_ids_for_group( array $state, string $group_key, array $event_keys ): array {
        if ( self::ensure_canvas_helper_loaded( 'CanvasGraphHelper', 'class-canvas-graph-helper.php' ) ) {
            return CanvasGraphHelper::collect_visible_ids_for_group( $state, $group_key, $event_keys );
        }

        $event_lookup = array_fill_keys( array_map( 'strval', $event_keys ), true );
        $node_map = [];
        $outgoing = [];
        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( is_array( $node ) ) {
                $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
            }
        }
        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            if ( ! is_array( $edge ) ) {
                continue;
            }
            $from = (string) ( $edge['from'] ?? '' );
            $to = (string) ( $edge['to'] ?? '' );
            if ( $from !== '' && $to !== '' ) {
                $outgoing[ $from ][] = $to;
            }
        }
        $visible = [];
        $queue = [];
        foreach ( $node_map as $node_id => $node ) {
            if ( (string) ( $node['type'] ?? '' ) === 'trigger' && isset( $event_lookup[ (string) ( $node['event'] ?? '' ) ] ) ) {
                $queue[] = $node_id;
            }
        }
        while ( ! empty( $queue ) ) {
            $current = array_shift( $queue );
            if ( isset( $visible[ $current ] ) ) {
                continue;
            }
            $visible[ $current ] = true;
            foreach ( (array) ( $outgoing[ $current ] ?? [] ) as $to_id ) {
                if ( ! isset( $visible[ $to_id ] ) ) {
                    $queue[] = (string) $to_id;
                }
            }
        }
        return array_keys( $visible );
    }

    public function save_canvas_state( array $state ): array {
        $frontend_snapshot = [];
        if (
            isset( $GLOBALS['codela_webhooks_canvas_diff_debug'] ) &&
            is_array( $GLOBALS['codela_webhooks_canvas_diff_debug'] ) &&
            isset( $GLOBALS['codela_webhooks_canvas_diff_debug']['frontend_snapshot'] ) &&
            is_array( $GLOBALS['codela_webhooks_canvas_diff_debug']['frontend_snapshot'] )
        ) {
            $frontend_snapshot = $GLOBALS['codela_webhooks_canvas_diff_debug']['frontend_snapshot'];
        }

        $incoming_snapshot = $this->capture_canvas_node_snapshot( $state );
        $this->log_canvas_state_transition( 'SAVE_CANVAS_STATE_INPUT', $incoming_snapshot );

        if ( self::ensure_canvas_helper_loaded( 'CanvasState', 'class-canvas-state.php' ) ) {
            $final_state = CanvasState::save_canvas_state(
                $state,
                self::OPTION_STATE,
                self::OPTION_STATE_VERSION,
                self::STATE_VERSION,
                fn( array $payload ): array => $this->sanitize_canvas_state( $payload )
            );
        } else {
            $final_state = $this->sanitize_canvas_state( $state );
            update_option( self::OPTION_STATE, wp_json_encode( $final_state ), false );
            update_option( self::OPTION_STATE_VERSION, self::STATE_VERSION, false );
        }

        $final_snapshot = $this->capture_canvas_node_snapshot( $final_state );
        $this->log_canvas_state_transition( 'SAVE_CANVAS_STATE_FINAL', $final_snapshot );

        $compare_from = ! empty( $frontend_snapshot ) ? $frontend_snapshot : $incoming_snapshot;
        $removed_ids  = array_values( array_diff( (array) ( $compare_from['ids'] ?? [] ), (array) ( $final_snapshot['ids'] ?? [] ) ) );
        $added_ids    = array_values( array_diff( (array) ( $final_snapshot['ids'] ?? [] ), (array) ( $compare_from['ids'] ?? [] ) ) );

        $moved_nodes = [];
        $before_positions = (array) ( $compare_from['positions'] ?? [] );
        $after_positions  = (array) ( $final_snapshot['positions'] ?? [] );
        foreach ( $after_positions as $node_id => $coords ) {
            $before_coords = $before_positions[ $node_id ] ?? null;
            if ( ! is_array( $before_coords ) || ! is_array( $coords ) ) {
                continue;
            }

            $before_x = isset( $before_coords['x'] ) ? (int) $before_coords['x'] : null;
            $before_y = isset( $before_coords['y'] ) ? (int) $before_coords['y'] : null;
            $after_x  = isset( $coords['x'] ) ? (int) $coords['x'] : null;
            $after_y  = isset( $coords['y'] ) ? (int) $coords['y'] : null;

            if ( $before_x !== $after_x || $before_y !== $after_y ) {
                $moved_nodes[] = [
                    'id'   => (string) $node_id,
                    'from' => [ 'x' => $before_x, 'y' => $before_y ],
                    'to'   => [ 'x' => $after_x, 'y' => $after_y ],
                ];
            }
        }

        $diff_payload = [
            'removed_ids' => $removed_ids,
            'added_ids'   => $added_ids,
            'moved_nodes' => $moved_nodes,
        ];

        if ( ! empty( $removed_ids ) || ! empty( $added_ids ) || ! empty( $moved_nodes ) ) {
            $this->log_canvas_state_transition( 'SAVE_CANVAS_STATE_DIFF', $diff_payload );
        } else {
            $this->log_canvas_state_transition( 'SAVE_CANVAS_STATE_DIFF', [ 'message' => 'no structural diff detected' ] );
        }

        return $final_state;
    }


    private function capture_canvas_node_snapshot( array $state ): array {
        $nodes     = array_values( array_filter( (array) ( $state['nodes'] ?? [] ), 'is_array' ) );
        $node_ids  = [];
        $positions = [];
        $types     = [];

        foreach ( $nodes as $node ) {
            $node_id = isset( $node['id'] ) ? (string) $node['id'] : '';
            if ( $node_id === '' ) {
                continue;
            }

            $node_ids[]           = $node_id;
            $types[ $node_id ]    = isset( $node['type'] ) ? (string) $node['type'] : '';
            $positions[ $node_id ] = [
                'x'               => isset( $node['x'] ) ? (int) $node['x'] : null,
                'y'               => isset( $node['y'] ) ? (int) $node['y'] : null,
                'manual_position' => ! empty( $node['manual_position'] ) ? 1 : 0,
            ];
        }

        $node_ids = array_values( array_unique( $node_ids ) );
        sort( $node_ids );

        return [
            'count'     => count( $node_ids ),
            'ids'       => $node_ids,
            'types'     => $types,
            'positions' => $positions,
        ];
    }

    private function log_canvas_state_transition( string $label, array $payload = [], array $context = [] ): void {
        if ( ! defined( 'CODELA_FLOWBOARD_STATE_DEBUG' ) || ! CODELA_FLOWBOARD_STATE_DEBUG ) {
            return;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'webhooks',
                'flowboard_debug',
                null,
                [
                    'title'   => 'Flowboard debug: ' . $label,
                    'payload' => array_merge( $payload, $context ),
                ]
            );
        }
    }

    private function get_canvas_debug_meta_from_request(): array {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Called only from nonce-verified AJAX handlers.
        $raw = isset( $_POST['debug_meta'] ) && ! is_array( $_POST['debug_meta'] )
            ? sanitize_textarea_field( wp_unslash( $_POST['debug_meta'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ( $raw === '' ) {
            return [];
        }

        $decoded = json_decode( $raw, true );
        return is_array( $decoded ) ? map_deep( $decoded, 'sanitize_text_field' ) : [];
    }


    private function log_canvas_debug( string $message, array $state = [], array $context = [] ): void {
        if ( ! function_exists( 'codela_debug' ) ) {
            return;
        }

        codela_debug(
            'flowboard',
            $message,
            array_merge(
                [
                    'summary' => $this->summarize_canvas_state( $state ),
                ],
                $context
            )
        );
    }


    public static function canvas_handles( string $event ): bool {
        if ( ! function_exists( 'codela_is_module_active' ) || ! codela_is_module_active( 'webhooks' ) ) {
            return false;
        }

        $state = self::instance()->get_canvas_state();
        $nodes = (array) ( $state['nodes'] ?? [] );
        $edges = (array) ( $state['edges'] ?? [] );

        // Trigger node'u bul
        $trigger_id = null;
        foreach ( $nodes as $node ) {
            if (
                is_array( $node ) &&
                'trigger' === ( $node['type'] ?? '' ) &&
                $event === ( $node['event'] ?? '' ) &&
                ! empty( $node['enabled'] )
            ) {
                $trigger_id = (string) ( $node['id'] ?? '' );
                break;
            }
        }

        if ( null === $trigger_id ) {
            return false;
        }

        // Trigger'dan çıkan bir edge ve bağlı gerçek action node'u var mı?
        $action_prefixes = [ 'action_', 'delay_', 'condition_' ];
        foreach ( $edges as $edge ) {
            if ( ! is_array( $edge ) || (string) ( $edge['from'] ?? '' ) !== $trigger_id ) {
                continue;
            }
            $target_id = (string) ( $edge['to'] ?? '' );
            foreach ( $nodes as $node ) {
                if ( ! is_array( $node ) || (string) ( $node['id'] ?? '' ) !== $target_id ) {
                    continue;
                }
                $node_type = (string) ( $node['type'] ?? '' );
                foreach ( $action_prefixes as $prefix ) {
                    if ( str_starts_with( $node_type, $prefix ) ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }


    public static function dispatch( string $event, array $payload ): void {
        if ( ! function_exists( 'codela_is_module_active' ) || ! codela_is_module_active( 'webhooks' ) ) {
            self::instance()->log_canvas_state_transition(
                'DISPATCH_SKIPPED_MODULE_INACTIVE',
                [
                    'event'    => $event,
                    'order_id' => (int) ( $payload['order']['id'] ?? 0 ),
                ]
            );
            return;
        }

        $module = self::instance();
        $state  = $module->apply_action_availability_to_state( $module->get_canvas_state() );

        $module->log_canvas_state_transition(
            'DISPATCH_START',
            [
                'event'    => $event,
                'order_id' => (int) ( $payload['order']['id'] ?? 0 ),
                'from'     => (string) ( $payload['order']['status_from'] ?? '' ),
                'to'       => (string) ( $payload['order']['status_to'] ?? '' ),
            ],
            [
                'nodes' => count( (array) ( $state['nodes'] ?? [] ) ),
                'edges' => count( (array) ( $state['edges'] ?? [] ) ),
            ]
        );

        if ( self::ensure_canvas_helper_loaded( 'CanvasDispatcher', 'class-canvas-dispatcher.php' ) ) {
            CanvasDispatcher::dispatch(
                $state,
                $event,
                $payload,
                function( array $node, string $dispatch_event, array $envelope ) use ( $module ): void {
                    $module->deliver_internal( $node, $dispatch_event, $envelope );
                },
                function( string $node_id, string $dispatch_event, array $envelope ) use ( $module ): void {
                    $module->queue_external_delivery( $node_id, $dispatch_event, $envelope );
                },
                fn( string $dispatch_event, array $dispatch_payload ): array => $module->build_envelope( $dispatch_event, $dispatch_payload ),
                function( array $node, string $dispatch_event, array $envelope ) use ( $module ): void {
                    $module->dispatch_bridge_action( $node, $dispatch_event, $envelope );
                },
                self::get_dispatchable_action_types()
            );
            return;
        }

        $node_map = [];
        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( is_array( $node ) ) {
                $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
            }
        }
        $outgoing = [];
        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            if ( is_array( $edge ) ) {
                $from = (string) ( $edge['from'] ?? '' );
                $to   = (string) ( $edge['to'] ?? '' );
                if ( $from !== '' && $to !== '' ) {
                    $outgoing[ $from ][] = [
                        'to'            => $to,
                        'source_handle' => sanitize_key( (string) ( $edge['source_handle'] ?? ( $edge['sourceHandle'] ?? '' ) ) ),
                    ];
                }
            }
        }
        foreach ( $node_map as $node_id => $node ) {
            if ( ( $node['type'] ?? '' ) !== 'trigger' || (string) ( $node['event'] ?? '' ) !== $event ) {
                continue;
            }
            $queue = $module->canvas_edge_target_ids( (array) ( $outgoing[ $node_id ] ?? [] ) );
            while ( ! empty( $queue ) ) {
                $current_id = array_shift( $queue );
                $current_node = $node_map[ $current_id ] ?? null;
                if ( ! is_array( $current_node ) ) {
                    continue;
                }
                $type = (string) ( $current_node['type'] ?? '' );
                if ( $type === 'filter' ) {
                    if ( $module->canvas_filter_matches( $current_node, $payload ) ) {
                        array_push( $queue, ...$module->canvas_edge_target_ids( (array) ( $outgoing[ $current_id ] ?? [] ) ) );
                    }
                    continue;
                }
                if ( $type === 'condition' ) {
                    $handle = $module->canvas_condition_matches( $current_node, $payload ) ? 'output-true' : 'output-false';
                    array_push( $queue, ...$module->canvas_edge_target_ids_for_handle( (array) ( $outgoing[ $current_id ] ?? [] ), $handle ) );
                    continue;
                }
                if ( ! $module->canvas_action_matches_transition( $current_node, $payload ) ) {
                    continue;
                }

                if ( $type === 'action_internal' ) {
                    $module->deliver_internal( $current_node, $event, $module->build_envelope( $event, $payload ) );
                } elseif ( $type === 'action_external' ) {
                    $module->queue_external_delivery( (string) ( $current_node['id'] ?? '' ), $event, $module->build_envelope( $event, $payload ) );
                } elseif ( in_array( $type, self::get_dispatchable_action_types(), true ) ) {
                    $module->dispatch_bridge_action( $current_node, $event, $module->build_envelope( $event, $payload ) );
                }
                array_push( $queue, ...$module->canvas_edge_target_ids( (array) ( $outgoing[ $current_id ] ?? [] ) ) );
            }
        }
    }


    public static function get_internal_notification_registry(): array {
        return self::merge_internal_notification_registry(
            self::get_core_internal_notification_registry(),
            self::get_bridge_internal_notification_registry()
        );
    }


    public static function get_module_bridge_definitions(): array {
        static $bridges = null;

        if ( is_array( $bridges ) ) {
            return $bridges;
        }

        $bridges = [];

        foreach ( self::discover_module_bridge_files() as $bridge_file ) {
            $definition = require $bridge_file;
            if ( ! is_array( $definition ) ) {
                continue;
            }

            $normalized = self::normalize_module_bridge_definition( $definition, $bridge_file );
            if ( is_array( $normalized ) ) {
                $bridges[] = $normalized;
            }
        }

        $bridges = array_values(
            array_filter(
                apply_filters( 'codela_canvas_bridges', $bridges ),
                static fn( $bridge ): bool => is_array( $bridge )
            )
        );

        return $bridges;
    }


    private static function get_bridge_registered_events(): array {
        $groups          = [];
        $module_registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
        $is_pro          = function_exists( 'codela_is_pro' ) && codela_is_pro();

        foreach ( self::get_module_bridge_definitions() as $bridge ) {
            $module_slug  = sanitize_key( (string) ( $bridge['module'] ?? '' ) );
            $module_type  = sanitize_key( (string) ( $module_registry[ $module_slug ]['type'] ?? 'starter' ) );
            $requires_pro = in_array( $module_type, [ 'pro', 'business' ], true );

            // In free builds, hide trigger events from pro modules.
            if ( $requires_pro && ! $is_pro ) {
                continue;
            }

            foreach ( (array) ( $bridge['registered_events'] ?? [] ) as $group ) {
                if ( is_array( $group ) ) {
                    $groups[] = $group;
                }
            }
        }

        return $groups;
    }


    private static function merge_registered_event_groups( array $base_groups, array $bridge_groups ): array {
        if ( empty( $bridge_groups ) ) {
            return $base_groups;
        }

        $indexed = [];

        foreach ( $base_groups as $group ) {
            $group_key = sanitize_key( (string) ( $group['key'] ?? '' ) );
            if ( $group_key === '' ) {
                continue;
            }

            $indexed[ $group_key ] = $group;
            $indexed[ $group_key ]['events'] = array_values(
                array_filter(
                    (array) ( $group['events'] ?? [] ),
                    static fn( $event ): bool => is_array( $event ) && ! empty( $event['key'] )
                )
            );
        }

        foreach ( $bridge_groups as $group ) {
            $group_key = sanitize_key( (string) ( $group['key'] ?? '' ) );
            if ( $group_key === '' ) {
                continue;
            }

            if ( ! isset( $indexed[ $group_key ] ) ) {
                $indexed[ $group_key ] = [
                    'key'    => $group_key,
                    'label'  => (string) ( $group['label'] ?? $group_key ),
                    'icon'   => (string) ( $group['icon'] ?? 'activity' ),
                    'events' => [],
                ];
            } else {
                if ( ! empty( $group['label'] ) ) {
                    $indexed[ $group_key ]['label'] = (string) $group['label'];
                }
                if ( ! empty( $group['icon'] ) ) {
                    $indexed[ $group_key ]['icon'] = (string) $group['icon'];
                }
            }

            $existing_events = [];
            foreach ( (array) ( $indexed[ $group_key ]['events'] ?? [] ) as $event ) {
                $event_key = sanitize_key( (string) ( $event['key'] ?? '' ) );
                if ( $event_key !== '' ) {
                    $existing_events[ $event_key ] = $event;
                }
            }

            foreach ( (array) ( $group['events'] ?? [] ) as $event ) {
                if ( ! is_array( $event ) ) {
                    continue;
                }

                $event_key = sanitize_key( (string) ( $event['key'] ?? '' ) );
                if ( $event_key === '' ) {
                    continue;
                }

                $existing_events[ $event_key ] = array_merge(
                    is_array( $existing_events[ $event_key ] ?? null ) ? $existing_events[ $event_key ] : [],
                    $event
                );
            }

            $indexed[ $group_key ]['events'] = array_values( $existing_events );
        }

        return array_values( $indexed );
    }


    private static function is_internal_action_available( string $event, array $action ): bool {
        $channel      = self::resolve_internal_action_channel( $action );
        $source       = sanitize_key( (string) ( $action['source'] ?? '' ) );
        $registry     = self::get_internal_notification_registry();
        $entry        = is_array( $registry[ $event ] ?? null ) ? $registry[ $event ] : [];
        $availability = is_array( $entry['availability'] ?? null ) ? $entry['availability'] : [];
        $type         = sanitize_key( (string) ( $availability['type'] ?? '' ) );

        if ( $channel === '' ) {
            return true;
        }

        if ( $channel === 'email' && $source === 'woocommerce' ) {
            return true;
        }

        if ( in_array( $type, [ 'order_created', 'order_status_update' ], true ) ) {
            if ( $channel === 'email' ) {
                return true;
            }

            if ( in_array( $channel, [ 'whatsapp', 'sms' ], true ) ) {
                return self::is_channel_module_ready( $channel );
            }

            return true;
        }

        if ( $type !== 'module_option' ) {
            return true;
        }

        $module_slug = sanitize_key( (string) ( $availability['module_slug'] ?? '' ) );
        if ( $module_slug !== '' && function_exists( 'codela_is_module_active' ) && ! codela_is_module_active( $module_slug ) ) {
            return false;
        }

        if ( in_array( $channel, [ 'whatsapp', 'sms' ], true ) && ! self::is_channel_module_ready( $channel ) ) {
            return false;
        }

        $settings = self::get_module_option_settings( (string) ( $availability['option_name'] ?? '' ) );
        if ( ! is_array( $settings ) ) {
            return true;
        }

        if ( ! empty( $availability['requires_enabled'] ) && array_key_exists( 'enabled', $settings ) && empty( $settings['enabled'] ) ) {
            return false;
        }

        $required_setting_flag = sanitize_key( (string) ( $availability['required_setting_flag'] ?? '' ) );
        if ( $required_setting_flag !== '' && array_key_exists( $required_setting_flag, $settings ) && empty( $settings[ $required_setting_flag ] ) ) {
            return false;
        }

        $flag_pattern = (string) ( $availability['setting_flag_pattern'] ?? '' );
        if ( $flag_pattern !== '' ) {
            $channel_flag = sanitize_key( sprintf( $flag_pattern, $channel ) );
            if ( $channel_flag !== '' && array_key_exists( $channel_flag, $settings ) ) {
                return ! empty( $settings[ $channel_flag ] );
            }
        }

        return true;
    }

    private static function resolve_internal_action_channel( array $action ): string {
        $channel = sanitize_key( (string) ( $action['channel'] ?? '' ) );
        if ( $channel !== '' ) {
            return $channel;
        }

        $template_key = sanitize_key( (string) ( $action['template_key'] ?? '' ) );
        if ( str_contains( $template_key, 'whatsapp' ) ) {
            return 'whatsapp';
        }
        if ( str_contains( $template_key, 'sms' ) ) {
            return 'sms';
        }
        if ( str_contains( $template_key, 'email' ) ) {
            return 'email';
        }

        $label = strtolower( sanitize_text_field( (string) ( $action['label'] ?? '' ) ) );
        if ( str_contains( $label, 'whatsapp' ) ) {
            return 'whatsapp';
        }
        if ( str_contains( $label, 'sms' ) ) {
            return 'sms';
        }
        if ( str_contains( $label, 'email' ) || str_contains( $label, 'e-mail' ) || str_contains( $label, 'mail' ) ) {
            return 'email';
        }

        return '';
    }

    private static function is_channel_module_ready( string $channel ): bool {
        if ( ! in_array( $channel, [ 'whatsapp', 'sms' ], true ) ) {
            return true;
        }

        return ! function_exists( 'codela_is_module_active' ) || codela_is_module_active( $channel );
    }

    private static function get_module_option_settings( string $option_name ): ?array {
        $option_name = sanitize_key( $option_name );
        if ( $option_name === '' ) {
            return null;
        }

        $raw = get_option( $option_name, null );
        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $decoded = codela_b64_unserialize( $raw );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }
        }

        if ( is_array( $raw ) ) {
            return $raw;
        }

        return null;
    }





    public static function get_event_action_catalog(): array {
        $catalog = [];

        foreach ( self::get_internal_notification_registry() as $event => $entry ) {
            $catalog[ (string) $event ] = array_values(
                array_filter(
                    (array) ( $entry['actions'] ?? [] ),
                    static fn( $action ): bool => is_array( $action )
                )
            );
        }

        return apply_filters( 'codela_canvas_event_action_catalog', $catalog );
    }


    private function summarize_canvas_state( array $state ): array {
        $summary = [
            'nodes' => count( (array) ( $state['nodes'] ?? [] ) ),
            'edges' => count( (array) ( $state['edges'] ?? [] ) ),
        ];

        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
            if ( $type === '' ) {
                continue;
            }

            $summary[ 'type_' . $type ] = (int) ( $summary[ 'type_' . $type ] ?? 0 ) + 1;
        }

        return $summary;
    }


    private static function get_core_internal_notification_registry(): array {
        return [
            'order.created' => [
                'recipient'    => 'admin',
                'payload'      => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
                'availability' => [ 'type' => 'order_created' ],
                'actions'      => [
                    [ 'label' => __( 'Admin Order Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'WhatsApp Admin Alert', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'SMS Admin Alert', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
            'order.status_changed' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'order.status_from', 'order.status_to', 'customer.email', 'customer.phone' ],
                'availability' => [ 'type' => 'order_status_update' ],
                'actions'      => [
                    [ 'label' => __( 'On Hold Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp On Hold Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS On Hold Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Processing Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_processing', 'to_status' => 'processing', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp Processing Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_processing', 'to_status' => 'processing', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS Processing Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_processing', 'to_status' => 'processing', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Shipped Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_shipped', 'to_status' => 'kargoda', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp Shipped Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_shipped', 'to_status' => 'kargoda', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS Shipped Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_shipped', 'to_status' => 'kargoda', 'recipient_type' => 'customer' ],
                ],
            ],
            'order.completed' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
                'availability' => [ 'type' => 'order_status_update' ],
                'actions'      => [
                    [ 'label' => __( 'Completed Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_completed', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp Completed Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_completed', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS Completed Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_completed', 'recipient_type' => 'customer' ],
                ],
            ],
            'order.cancelled' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
                'availability' => [ 'type' => 'order_status_update' ],
                'actions'      => [
                    [ 'label' => __( 'Cancelled Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_cancelled', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp Cancelled Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_cancelled', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS Cancelled Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_cancelled', 'recipient_type' => 'customer' ],
                ],
            ],
            'order.refunded' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
                'availability' => [ 'type' => 'order_status_update' ],
                'actions'      => [
                    [ 'label' => __( 'Refunded Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_refunded', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'WhatsApp Refunded Update', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'template_key' => 'status_refunded', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'SMS Refunded Update', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'template_key' => 'status_refunded', 'recipient_type' => 'customer' ],
                ],
            ],
            'cargo.tracking_saved' => [
                'recipient'    => 'admin',
                'payload'      => [ 'order.id', 'shipment.tracking_no' ],
                'availability' => [],
                'actions'      => [],
            ],
            'delay.detected' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'delay.days' ],
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'delay-monitor', 'option_name' => 'codela_delay_monitor_settings', 'setting_flag_pattern' => '%s_enabled' ],
                'actions'      => [
                    [ 'label' => __( 'Delay Alert Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Delay Alert WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Delay Alert SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'review.request_due' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'review.url' ],
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'review-request', 'option_name' => 'codela_review_request_settings', 'setting_flag_pattern' => '%s_enabled', 'requires_enabled' => true ],
                'actions'      => [
                    [ 'label' => __( 'Review Request Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Review Request WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Review Request SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'payment.overdue' => [
                'recipient'    => 'customer',
                'payload'      => [ 'order.id', 'reminder.days_overdue' ],
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'payment-reminder', 'option_name' => 'codela_payment_reminder_settings', 'setting_flag_pattern' => '%s_enabled', 'requires_enabled' => true ],
                'actions'      => [
                    [ 'label' => __( 'Payment Reminder Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Payment Reminder WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Payment Reminder SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'cart.abandoned' => [
                'recipient'    => 'customer',
                'payload'      => [ 'customer.email', 'customer.phone', 'cart.recovery_url' ],
                'visibility_bucket' => 'cart_customer_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'cart-recovery', 'option_name' => 'codela_cart_recovery_settings', 'setting_flag_pattern' => '%s_enabled', 'requires_enabled' => true ],
                'actions'      => [
                    [ 'label' => __( 'Cart Recovery Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Cart Recovery WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Cart Recovery SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'cart.recovered' => [
                'recipient'    => 'admin',
                'payload'      => [ 'customer.email', 'cart.id', 'cart.total' ],
                'visibility_bucket' => 'cart_customer_updates',
                'availability' => [],
                'actions'      => [],
            ],
            'support.ticket_created' => [
                'recipient'    => 'admin',
                'payload'      => [ 'ticket.id', 'ticket.subject', 'ticket.status' ],
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'helpdesk', 'option_name' => 'codela_helpdesk_settings', 'setting_flag_pattern' => 'notify_admin_%s' ],
                'actions'      => [
                    [ 'label' => __( 'Support Admin Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Support Admin WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Support Admin SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
            'support.ticket_replied' => [
                'recipient'    => 'customer',
                'payload'      => [ 'ticket.id', 'ticket.subject', 'ticket.reply_excerpt' ],
                'visibility_bucket' => 'support_customer_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'helpdesk', 'option_name' => 'codela_helpdesk_settings', 'setting_flag_pattern' => 'notify_customer_%s' ],
                'actions'      => [
                    [ 'label' => __( 'Support Reply Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Support Reply WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Support Reply SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'support.ticket_status_changed' => [
                'recipient'    => 'customer',
                'payload'      => [ 'ticket.id', 'ticket.status_from', 'ticket.status_to' ],
                'visibility_bucket' => 'support_customer_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'helpdesk', 'option_name' => 'codela_helpdesk_settings', 'setting_flag_pattern' => 'notify_customer_%s' ],
                'actions'      => [
                    [ 'label' => __( 'Support Status Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Support Status WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                    [ 'label' => __( 'Support Status SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
                ],
            ],
            'eft.request_created' => [
                'recipient'    => 'admin',
                'payload'      => [ 'eft.id', 'eft.amount', 'eft.currency' ],
                'visibility_bucket' => 'eft_admin_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'eft-notify', 'option_name' => 'codela_eft_notify_settings', 'setting_flag_pattern' => 'notify_admin_%s' ],
                'actions'      => [
                    [ 'label' => __( 'EFT Admin Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'EFT Admin WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'EFT Admin SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
            'eft.request_approved' => [
                'recipient'    => 'admin',
                'payload'      => [ 'eft.id', 'eft.amount', 'eft.currency' ],
                'visibility_bucket' => 'eft_admin_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'eft-notify', 'option_name' => 'codela_eft_notify_settings', 'setting_flag_pattern' => 'notify_admin_%s' ],
                'actions'      => [
                    [ 'label' => __( 'EFT Admin Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'EFT Admin WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'EFT Admin SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
            'stock.low' => [
                'recipient'    => 'admin',
                'payload'      => [ 'product.id', 'product.name', 'stock.quantity' ],
                'visibility_bucket' => 'stock_admin_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'stock-alert', 'option_name' => 'codela_stock_alert_settings', 'setting_flag_pattern' => '%s_enabled', 'required_setting_flag' => 'notify_low_stock' ],
                'actions'      => [
                    [ 'label' => __( 'Low Stock Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Low Stock WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Low Stock SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
            'stock.out' => [
                'recipient'    => 'admin',
                'payload'      => [ 'product.id', 'product.name', 'stock.quantity' ],
                'visibility_bucket' => 'stock_admin_updates',
                'availability' => [ 'type' => 'module_option', 'module_slug' => 'stock-alert', 'option_name' => 'codela_stock_alert_settings', 'setting_flag_pattern' => '%s_enabled', 'required_setting_flag' => 'notify_no_stock' ],
                'actions'      => [
                    [ 'label' => __( 'Out of Stock Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Out of Stock WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                    [ 'label' => __( 'Out of Stock SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
                ],
            ],
        ];
    }


    private static function normalize_module_bridge_definition( array $definition, string $bridge_file ): ?array {
        $module = sanitize_key( (string) ( $definition['module'] ?? '' ) );
        if ( $module === '' ) {
            return null;
        }

        return array_merge(
            self::get_empty_bridge_definition( $module, $bridge_file ),
            [
                'internal_notifications' => is_array( $definition['internal_notifications'] ?? null ) ? $definition['internal_notifications'] : [],
                'registered_events'      => is_array( $definition['registered_events'] ?? null ) ? $definition['registered_events'] : [],
                'custom_actions'         => is_array( $definition['custom_actions'] ?? null ) ? $definition['custom_actions'] : [],
                'action_handlers'        => is_array( $definition['action_handlers'] ?? null ) ? $definition['action_handlers'] : [],
            ]
        );
    }


    private static function discover_module_bridge_files(): array {
        $base_dir = trailingslashit( CODELA_PLUGIN_DIR . 'modules' );
        if ( ! is_dir( $base_dir ) ) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $base_dir, \FilesystemIterator::SKIP_DOTS )
        );

        $files = [];

        foreach ( $iterator as $file ) {
            if ( ! $file instanceof \SplFileInfo || ! $file->isFile() ) {
                continue;
            }

            if ( strtolower( $file->getFilename() ) !== 'bridge.php' ) {
                continue;
            }

            $files[] = $file->getPathname();
        }

        sort( $files );

        return $files;
    }


    private static function get_bridge_internal_notification_registry(): array {
        $registry = [];

        foreach ( self::get_module_bridge_definitions() as $bridge ) {
            foreach ( (array) ( $bridge['internal_notifications'] ?? [] ) as $event => $definition ) {
                if ( ! is_array( $definition ) ) {
                    continue;
                }

                $registry[ (string) $event ] = $definition;
            }
        }

        return $registry;
    }


    private static function merge_internal_notification_registry( array $base, array $bridge ): array {
        if ( empty( $bridge ) ) {
            return $base;
        }

        foreach ( $bridge as $event => $definition ) {
            $event_key = (string) $event;
            if ( ! is_array( $definition ) ) {
                continue;
            }

            $existing = is_array( $base[ $event_key ] ?? null ) ? $base[ $event_key ] : [];
            $base[ $event_key ] = array_merge( $existing, $definition );

            if ( isset( $definition['actions'] ) && is_array( $definition['actions'] ) ) {
                $base[ $event_key ]['actions'] = array_values(
                    array_filter(
                        $definition['actions'],
                        static fn( $action ): bool => is_array( $action )
                    )
                );
            }

            if ( isset( $definition['payload'] ) && is_array( $definition['payload'] ) ) {
                $base[ $event_key ]['payload'] = array_values(
                    array_filter(
                        array_map( 'strval', $definition['payload'] )
                    )
                );
            }

            if ( isset( $definition['availability'] ) && ! is_array( $definition['availability'] ) ) {
                $base[ $event_key ]['availability'] = [];
            }
        }

        return $base;
    }


    public static function get_empty_bridge_definition( string $module = '', string $bridge_file = '' ): array {
        return [
            'module'                 => sanitize_key( $module ),
            'source_file'            => $bridge_file,
            'internal_notifications' => [],
            'registered_events'      => [],
            'custom_actions'         => [],
            'action_handlers'        => [],
        ];
    }
}
