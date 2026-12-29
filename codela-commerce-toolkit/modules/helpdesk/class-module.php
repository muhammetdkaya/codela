<?php
namespace Codela\Modules\Helpdesk;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'helpdesk';
    private bool $last_attachment_upload_had_error = false;

    protected function defaults(): array {
        return [
            'notify_admin_email'      => 1,
            'notify_admin_whatsapp'   => 0,
            'notify_admin_sms'        => 0,
            'notify_customer_email'   => 1,
            'notify_customer_whatsapp'=> 0,
            'notify_customer_sms'     => 0,
        ];
    }

    protected function panel_keys(): array {
        return [ 'notify_admin_email', 'notify_customer_email' ];
    }

    protected function clean( array $in ): array {
        return [
            'notify_admin_email'      => ! empty( $in['notify_admin_email'] ) ? 1 : 0,
            'notify_admin_whatsapp'   => ! empty( $in['notify_admin_whatsapp'] ) ? 1 : 0,
            'notify_admin_sms'        => ! empty( $in['notify_admin_sms'] ) ? 1 : 0,
            'notify_customer_email'   => ! empty( $in['notify_customer_email'] ) ? 1 : 0,
            'notify_customer_whatsapp'=> ! empty( $in['notify_customer_whatsapp'] ) ? 1 : 0,
            'notify_customer_sms'     => ! empty( $in['notify_customer_sms'] ) ? 1 : 0,
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-helpdesk', [ 'updated' => '1' ] );
    }

    public function init() {
        static $did_init = false;
        if ( $did_init ) return;
        $did_init = true;

        add_action( 'init',      [ $this, 'register_cpt' ] );
        add_action( 'wp_loaded', [ $this, 'register_frontend_hooks' ], 20 );

        // Customer
        add_action( 'admin_post_codela_helpdesk_create_ticket',        [ $this, 'handle_create_ticket' ] );
        add_action( 'admin_post_nopriv_codela_helpdesk_create_ticket', [ $this, 'deny_nopriv' ] );
        add_action( 'admin_post_codela_helpdesk_customer_reply',       [ $this, 'handle_customer_reply' ] );
        add_action( 'admin_post_nopriv_codela_helpdesk_customer_reply',[ $this, 'deny_nopriv' ] );
        add_action( 'admin_post_codela_helpdesk_customer_close',       [ $this, 'handle_customer_close' ] );
        add_action( 'admin_post_nopriv_codela_helpdesk_customer_close',[ $this, 'deny_nopriv' ] );
        add_action( 'admin_post_codela_helpdesk_attachment',           [ $this, 'handle_ticket_attachment_request' ] );
        add_action( 'admin_post_nopriv_codela_helpdesk_attachment',    [ $this, 'deny_nopriv' ] );
        add_action( 'wp_ajax_codela_helpdesk_mark_read',               [ $this, 'handle_mark_ticket_read' ] );

        // Admin
        add_action( 'admin_post_codela_helpdesk_reply_ticket',  [ $this, 'handle_reply_ticket' ] );
        add_action( 'admin_post_codela_helpdesk_update_status', [ $this, 'handle_update_ticket_status' ] );
        add_action( 'admin_post_codela_helpdesk_save_resolution_note', [ $this, 'handle_save_resolution_note' ] );
        add_action( 'admin_post_codela_helpdesk_close_ticket',  [ $this, 'handle_close_ticket' ] );
        add_action( 'admin_post_codela_helpdesk_delete_ticket',  [ $this, 'handle_delete_ticket' ] );
        add_action( 'admin_post_codela_helpdesk_restore_ticket', [ $this, 'handle_restore_ticket' ] );
        add_action( 'admin_post_codela_helpdesk_purge_ticket',   [ $this, 'handle_purge_ticket' ] );
        add_action( 'admin_post_codela_helpdesk_bulk_action',    [ $this, 'handle_bulk_action' ] );
        add_action( 'wp_ajax_codela_helpdesk_toggle_pin',        [ $this, 'handle_toggle_pin' ] );
        add_action( 'codela_canvas_action_helpdesk_ticket_status', [ $this, 'handle_canvas_ticket_status_action' ], 10, 5 );
        add_action( 'codela_canvas_action_helpdesk_resolution_note', [ $this, 'handle_canvas_resolution_note_action' ], 10, 5 );
        add_action( 'codela_canvas_action_helpdesk_admin_reply', [ $this, 'handle_canvas_admin_reply_action' ], 10, 5 );
    }

    public function register_frontend_hooks() {
        static $done = false;
        if ( $done || ( is_admin() && ! wp_doing_ajax() ) || ! function_exists( 'wc_get_order' ) ) return;
        $done = true;
        \Codela\Includes\OrderPanel::register_section(
            'helpdesk',
            static fn() => __( 'Order Support', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            40,
            [ $this, 'render_order_support_box' ],
            false,
            [ $this, 'get_trigger_badge' ]
        );
    }

    public function register_cpt() {
        register_post_type( 'codela_ticket', [
            'labels'              => [ 'name' => __( 'Codela Support', 'codela-commerce-toolkit' ), 'singular_name' => __( 'Support Ticket', 'codela-commerce-toolkit' ) ],
            'public'              => false, 'show_ui' => false, 'show_in_menu' => false,
            'supports'            => [ 'title', 'author' ],
            'capability_type'     => 'post', 'map_meta_cap' => true, 'exclude_from_search' => true,
        ] );
    }


    public function render_order_support_box( $order_or_id ) {
        static $rendered_for  = [];

        if ( ! is_user_logged_in() ) return;
        if ( ! function_exists( 'wc_get_order' ) ) return;

        $order = $this->normalize_order( $order_or_id );
        if ( ! $order || ! $this->current_user_owns_order( $order ) ) return;

        $order_id = $order->get_id();
        if ( isset( $rendered_for[ $order_id ] ) ) return;
        $rendered_for[ $order_id ] = true;

        $existing_ticket_id = $this->find_any_ticket_for_order( $order_id, get_current_user_id() );

        $has_unread = $existing_ticket_id
            ? (bool) get_post_meta( $existing_ticket_id, '_ticket_unread_customer', true )
            : false;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only frontend notice flag.
        $error_code = isset( $_GET['codela_helpdesk_error'] ) ? sanitize_key( wp_unslash( $_GET['codela_helpdesk_error'] ) ) : '';

        wp_register_style( 'codela-helpdesk-frontend', CODELA_PLUGIN_URL . 'modules/helpdesk/assets/helpdesk-frontend.css', [], CODELA_VERSION );
        wp_enqueue_style( 'codela-helpdesk-frontend' );
        wp_register_script( 'codela-helpdesk-read', CODELA_PLUGIN_URL . 'modules/helpdesk/assets/helpdesk-frontend.js', [], CODELA_VERSION, true );
        wp_enqueue_script( 'codela-helpdesk-read' );
        wp_localize_script(
            'codela-helpdesk-read',
            'CodelaHelpdeskFrontend',
            [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ]
        );

        $this->render_support_content( $order, (int) $existing_ticket_id, $has_unread, $error_code );
    }

    /** Pure presentation; live entry retains ownership and ticket lookup checks. */
    private function render_support_content( $order, int $existing_ticket_id, bool $has_unread, string $error_code ): void {
        $order_id = $order->get_id();
        echo '<div class="cdl-support-card' . esc_attr( $has_unread ? ' has-unread' : '' ) . '"'
            . ( $existing_ticket_id && $has_unread ? ' data-codela-ticket-read="' . esc_attr( $existing_ticket_id ) . '" data-codela-read-nonce="' . esc_attr( wp_create_nonce( 'codela_helpdesk_read' ) ) . '"' : '' )
            . '>';
        echo '<div class="cdl-support-head">';
        echo '<div class="cdl-support-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>';
        $title_suffix = $has_unread
            ? ' <span class="cdl-unread-dot">&#9679; ' . esc_html__( 'New Reply', 'codela-commerce-toolkit' ) . '</span>'
            : '';
        echo '<div><h3 class="cdl-support-title">' . esc_html__( 'Order Support', 'codela-commerce-toolkit' ) . wp_kses_post( $title_suffix ) . '</h3><p class="cdl-support-sub">' . esc_html__( 'Create a return, exchange or support request.', 'codela-commerce-toolkit' ) . '</p></div>';
        echo '</div>';

        if ( $error_code ) {
            echo '<div class="cdl-support-error">' . esc_html( $this->get_customer_error_message( $error_code ) ) . '</div>';
        }

        if ( $existing_ticket_id ) {
            $status    = (string) get_post_meta( $existing_ticket_id, '_ticket_status', true ) ?: 'open';
            $type      = (string) get_post_meta( $existing_ticket_id, '_ticket_type', true ) ?: 'support';
            $priority  = (string) get_post_meta( $existing_ticket_id, '_ticket_priority', true ) ?: 'normal';
            $can_reply = $this->customer_can_reply_to_status( $status );
            $status_note = $this->get_customer_status_notice( $status, $type );

            echo '<div class="cdl-support-ticket-meta">';
            echo '<span class="cdl-support-ticket-meta__item cdl-support-ticket-meta__item--status">' . esc_html( $this->format_status( $status ) ) . '</span>';
            echo '<span class="cdl-support-ticket-meta__item">' . esc_html( $this->format_priority( $priority ) ) . ' ' . esc_html__( 'Priority', 'codela-commerce-toolkit' ) . '</span>';
            echo '</div>';

            echo wp_kses_post( $this->render_customer_status_timeline( $status, $type ) );

            $attachment_ids = get_post_meta( $existing_ticket_id, '_ticket_attachments', true );
            if ( ! is_array( $attachment_ids ) ) {
                $attachment_ids = [];
            }
            echo wp_kses_post( $this->render_ticket_attachments( $attachment_ids ) );

            // iMessage Thread
            $comments = $this->get_ticket_messages( $existing_ticket_id );
            echo '<div class="cdl-chat">';
            if ( empty( $comments ) ) {
                echo '<p style="text-align:center; color:#9ca3af; margin:0; font-size:13px;">' . esc_html__( 'No messages yet.', 'codela-commerce-toolkit' ) . '</p>';
            } else {
                foreach ( $comments as $c ) {
                    $is_me = (int) $c->user_id === (int) get_current_user_id();
                    $cls   = $is_me ? 'me' : 'them';
                    $lbl   = $is_me ? __( 'You', 'codela-commerce-toolkit' ) : __( 'Customer Service', 'codela-commerce-toolkit' );
                    echo '<div class="cdl-msg ' . esc_attr( $cls ) . '">';
                    echo '<div class="cdl-bubble">' . wp_kses_post( make_clickable( wpautop( $c->comment_content ) ) ) . '</div>';
                    echo '<span class="cdl-msg-meta">' . esc_html( $lbl ) . ' &middot; ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( $c->comment_date_gmt . ' GMT' ) ) ) . '</span>';
                    echo '</div>';
                }
            }
            echo '</div>';

            $action = esc_url( admin_url( 'admin-post.php' ) );

            if ( '' !== trim( $status_note ) ) {
                echo '<div class="cdl-closed-notice" style="margin-bottom:' . esc_attr( $can_reply ? '16px' : '0' ) . ';">' . esc_html( $status_note ) . '</div>';
            }

            if ( $can_reply ) {
                $nonce_reply = wp_create_nonce( 'codela_helpdesk_reply' );
                $nonce_close = wp_create_nonce( 'codela_helpdesk_close' );
                
                $form_reply_id = 'cdl-reply-form-' . $existing_ticket_id;
                $form_close_id = 'cdl-close-form-' . $existing_ticket_id;

                // Reply form (separate container)
                echo '<form id="' . esc_attr($form_reply_id) . '" method="post" action="' . esc_url( $action ) . '" enctype="multipart/form-data">';
                echo '<input type="hidden" name="action" value="codela_helpdesk_customer_reply">';
                echo '<input type="hidden" name="ticket_id" value="' . esc_attr( $existing_ticket_id ) . '">';
                echo '<input type="hidden" name="order_id" value="' . esc_attr( $order_id ) . '">';
                echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce_reply ) . '">';
                echo '<div class="cdl-form-group"><label>' . esc_html__( 'Your Reply', 'codela-commerce-toolkit' ) . '</label><textarea required name="message" class="cdl-textarea" maxlength="5000" placeholder="' . esc_attr__( 'Write your message here...', 'codela-commerce-toolkit' ) . '"></textarea></div>';
                echo '<div class="cdl-form-group cdl-support-upload-group"><label class="cdl-support-upload-picker"><input type="file" name="ticket_attachments[]" accept=".jpg,.jpeg,.jpe,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" multiple aria-label="' . esc_attr__( 'Add photos', 'codela-commerce-toolkit' ) . '"><span class="cdl-support-upload-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg></span><span class="cdl-support-upload-copy"><span>' . esc_html__( 'Add photos', 'codela-commerce-toolkit' ) . '</span><small>' . esc_html__( 'Up to 3 images', 'codela-commerce-toolkit' ) . '</small></span></label></div>';
                echo '</form>';

                // Close form (separate container)
                echo '<form id="' . esc_attr($form_close_id) . '" method="post" action="' . esc_url( $action ) . '" data-codela-confirm="' . esc_attr__( 'Are you sure you want to close this ticket?', 'codela-commerce-toolkit' ) . '">';
                echo '<input type="hidden" name="action" value="codela_helpdesk_customer_close">';
                echo '<input type="hidden" name="ticket_id" value="' . esc_attr( $existing_ticket_id ) . '">';
                echo '<input type="hidden" name="order_id" value="' . esc_attr( $order_id ) . '">';
                echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce_close ) . '">';
                echo '</form>';

                // Place buttons side-by-side via the HTML5 form="" attribute
                echo '<div class="cdl-btn-group">';
                echo '<button type="submit" form="' . esc_attr($form_reply_id) . '" class="cdl-btn cdl-btn-primary">' . esc_html__( 'Send Reply', 'codela-commerce-toolkit' ) . '</button>';
                echo '<button type="submit" form="' . esc_attr($form_close_id) . '" class="cdl-btn cdl-btn-danger-ghost">' . esc_html__( 'Close Ticket', 'codela-commerce-toolkit' ) . '</button>';
                echo '</div>'; 
                // Note: form[data-codela-confirm] submit confirmation is handled
                // globally by admin.js — no duplicate inline handler needed.
            }

        } else {
            $action = esc_url( admin_url( 'admin-post.php' ) );
            $nonce  = wp_create_nonce( 'codela_helpdesk_create' );
            
            echo '<form method="post" action="' . esc_url( $action ) . '" enctype="multipart/form-data">';
            echo '<input type="hidden" name="action" value="codela_helpdesk_create_ticket">';
            echo '<input type="hidden" name="order_id" value="' . esc_attr( $order_id ) . '">';
            echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">';
            
            $ticket_type_options = $this->get_ticket_type_options_for_order( $order );
            $ticket_subject_map  = $this->get_ticket_subject_map_for_order( $order );
            $first_type          = (string) array_key_first( $ticket_type_options );
            $initial_subjects    = $ticket_subject_map[ $first_type ] ?? [];

            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Request Type', 'codela-commerce-toolkit' ) . '</label><select name="ticket_type" class="cdl-select" id="codela_ticket_type" data-subject-map="' . esc_attr( (string) wp_json_encode( $ticket_subject_map ) ) . '">';
            foreach ( $ticket_type_options as $option_value => $option_label ) {
                echo '<option value="' . esc_attr( $option_value ) . '">' . esc_html( $option_label ) . '</option>';
            }
            echo '</select></div>';

            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Topic', 'codela-commerce-toolkit' ) . '</label><select required name="ticket_subject" class="cdl-select" id="codela_ticket_subject">';
            foreach ( $initial_subjects as $option_value => $option_label ) {
                echo '<option value="' . esc_attr( $option_value ) . '">' . esc_html( $option_label ) . '</option>';
            }
            echo '</select></div>';

            echo '<div id="codela_rma_fields" style="display:none; background:var(--cdl-account-soft,#f7f7f7); padding:20px; border-radius:var(--cdl-sf-radius-surface,4px); border:1px solid var(--cdl-account-line,#dedede); margin-bottom:16px;">';
            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Return/Exchange Reason', 'codela-commerce-toolkit' ) . '</label><input type="text" name="rma_reason" class="cdl-input" maxlength="250" placeholder="' . esc_attr__( 'e.g. Product damaged / Size did not fit', 'codela-commerce-toolkit' ) . '"></div>';
            
            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Which products should be processed?', 'codela-commerce-toolkit' ) . '</label>';
            echo '<div style="display:flex;flex-direction:column;gap:12px; margin-top:10px;">';
            foreach ( $order->get_items('line_item') as $it_id => $it ) {
                $purchased = (int) $it->get_quantity();
                if ( $purchased <= 0 ) continue;
                echo '<div style="display:flex; gap:16px; align-items:center; flex-wrap:wrap; background:var(--cdl-account-surface,#fff); padding:12px; border-radius:var(--cdl-sf-radius-control,2px); border:1px solid var(--cdl-account-line,#dedede);">';
                echo '<label class="cdl-checkbox-wrap" style="margin:0; flex:1;"><input type="checkbox" name="rma_items[]" value="' . esc_attr( (int)$it_id ) . '"> <span>' . esc_html( $it->get_name() ) . '</span></label>';
                echo '<div style="display:flex; align-items:center; gap:8px;">';
                echo '<span style="color:var(--cdl-account-muted,#686868); font-size:13px;">' . esc_html( sprintf( /* translators: %d: maximum returnable item quantity. */ __( '(Max: %d)', 'codela-commerce-toolkit' ), $purchased ) ) . '</span>';
                echo '<input type="number" min="1" max="' . esc_attr( $purchased ) . '" name="rma_qty[' . esc_attr( (int)$it_id ) . ']" value="1" class="cdl-input" style="width:80px; height:40px; padding:0 10px; text-align:center;">';
                echo '</div></div>';
            }
            echo '</div></div>';
            echo '<div style="color:var(--cdl-account-muted,#686868); font-size:12px; margin-top:8px;">' . esc_html__( 'Note: You must select at least 1 product for a return or exchange.', 'codela-commerce-toolkit' ) . '</div>';
            echo '</div>';

            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Priority Status', 'codela-commerce-toolkit' ) . '</label><select name="priority" class="cdl-select"><option value="normal">' . esc_html__( 'Normal', 'codela-commerce-toolkit' ) . '</option><option value="low">' . esc_html__( 'Low (Not Urgent)', 'codela-commerce-toolkit' ) . '</option><option value="high">' . esc_html__( 'High (Urgent)', 'codela-commerce-toolkit' ) . '</option></select></div>';
            echo '<div class="cdl-form-group"><label>' . esc_html__( 'Your Message', 'codela-commerce-toolkit' ) . '</label><textarea required name="message" class="cdl-textarea" maxlength="5000" placeholder="' . esc_attr__( 'How can we help you? Please explain in detail...', 'codela-commerce-toolkit' ) . '"></textarea></div>';
            echo '<div class="cdl-form-group cdl-support-upload-group"><label class="cdl-support-upload-picker"><input type="file" name="ticket_attachments[]" accept=".jpg,.jpeg,.jpe,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" multiple aria-label="' . esc_attr__( 'Add photos', 'codela-commerce-toolkit' ) . '"><span class="cdl-support-upload-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg></span><span class="cdl-support-upload-copy"><span>' . esc_html__( 'Add photos', 'codela-commerce-toolkit' ) . '</span><small>' . esc_html__( 'Up to 3 images', 'codela-commerce-toolkit' ) . '</small></span></label></div>';
            
            echo '<button type="submit" class="cdl-btn cdl-btn-primary" style="width:100%;">' . esc_html__( 'Create Ticket', 'codela-commerce-toolkit' ) . '</button>';

            echo '</form>';
        }

        echo '</div>'; // box
    }


    /* ---- Store app: the same tickets, read and answered from the owner's panel ---- */

    /** Tickets waiting for the shop: the customer wrote last. */
    public static function waiting_count(): int {
        return self::app_query( [ 'open', 'in-review' ], 1, 1 )->found_posts;
    }

    private static function app_query( array $statuses, int $page, int $per_page ): \WP_Query {
        return new \WP_Query( [
            'post_type' => 'codela_ticket', 'post_status' => 'publish', 'fields' => 'ids',
            'posts_per_page' => $per_page, 'paged' => $page,
            'meta_key' => '_ticket_last_update', 'orderby' => [ 'meta_value_num' => 'DESC', 'ID' => 'DESC' ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_query' => [ [ 'key' => '_ticket_status', 'value' => $statuses, 'compare' => 'IN' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        ] );
    }

    /** @return array{ids: int[], more: bool} */
    public function app_list( bool $closed, int $page, int $per_page = 20 ): array {
        $query = self::app_query( $closed ? $this->get_terminal_statuses() : $this->get_active_statuses(), $page, $per_page );
        return [ 'ids' => array_map( 'intval', $query->posts ), 'more' => $query->max_num_pages > $page ];
    }

    /** Null when there is no such ticket. */
    public function app_ticket( int $id, bool $full = false ): ?array {
        $ticket = get_post( $id );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type || 'publish' !== $ticket->post_status ) {
            return null;
        }
        $customer = $ticket->post_author ? get_userdata( (int) $ticket->post_author ) : null;
        $customer = $customer instanceof \WP_User ? $customer : null;
        $order_id = (int) get_post_meta( $id, '_ticket_order_id', true );
        $order    = $this->get_ticket_order( $order_id );
        $status   = (string) get_post_meta( $id, '_ticket_status', true ) ?: 'open';
        $out      = [
            'id'      => $id,
            'name'    => $this->resolve_ticket_customer_name( $order_id, $customer ),
            'type'    => (string) get_post_meta( $id, '_ticket_type', true ) ?: 'support',
            'status'  => $status,
            'waiting' => in_array( $status, [ 'open', 'in-review' ], true ),
            'closed'  => in_array( $status, $this->get_terminal_statuses(), true ),
            'at'      => (int) get_post_meta( $id, '_ticket_last_update', true ) ?: (int) get_post_time( 'U', true, $ticket ),
            'order'   => $order instanceof \WC_Order ? [ 'id' => $order->get_id(), 'number' => $order->get_order_number() ] : null,
        ];
        if ( ! $full ) {
            return $out;
        }
        $messages = [];
        foreach ( $this->get_ticket_messages( $id ) as $row ) {
            $messages[] = [
                'mine' => (int) $row->user_id !== (int) $ticket->post_author,
                'by'   => (string) $row->comment_author,
                'text' => (string) $row->comment_content,
                'at'   => (int) mysql2date( 'U', $row->comment_date_gmt . ' +0000', false ),
            ];
        }
        $files = get_post_meta( $id, '_ticket_attachments', true );
        $files = array_filter( array_map( 'absint', is_array( $files ) ? $files : [] ), static fn( $file ) => 'attachment' === get_post_type( $file ) );
        return $out + [
            'subject'  => trim( (string) preg_replace( '/^#?\d+\s*[-:]\s*/', '', wp_strip_all_tags( get_the_title( $ticket ) ) ) ),
            'messages' => $messages,
            'files'    => array_values( array_map( fn( $file ) => $this->get_ticket_attachment_url( $id, $file ), $files ) ),
            'mail'     => ! empty( $this->get_settings()['notify_customer_email'] ) && codela_is_module_active( 'email' ) && '' !== $this->resolve_ticket_customer_email( $order_id, $customer ),
        ];
    }

    /** @return true|\WP_Error */
    public function app_reply( int $id, string $text ) {
        $approved = 'approved' === get_post_meta( $id, '_ticket_status', true );
        $done     = $this->send_admin_reply( $id, $this->trim_ticket_text( sanitize_textarea_field( $text ), 5000 ) );
        // Writing to someone whose return was approved does not take the approval back.
        if ( $approved && ! is_wp_error( $done ) ) {
            update_post_meta( $id, '_ticket_status', 'approved' );
        }
        return $done;
    }

    /** @return true|\WP_Error */
    public function app_status( int $id, string $status ) {
        $done = $this->apply_ticket_status_change( $id, $status, 'admin' );
        return is_wp_error( $done ) ? $done : true;
    }

    private function get_ticket_messages( int $ticket_id ) : array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only query for ticket comments stored in WordPress comments.
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT comment_ID, comment_post_ID, comment_author, comment_author_email,
                        comment_date, comment_date_gmt, comment_content, comment_approved,
                        comment_type, user_id
                 FROM {$wpdb->comments}
                 WHERE comment_post_ID = %d AND comment_type = %s
                 ORDER BY comment_date_gmt ASC LIMIT 200",
                $ticket_id,
                'wpc_ticket'
            )
        );
    }

    private function insert_ticket_message( int $ticket_id, string $content, string $author, string $email, int $user_id ) : bool {
        global $wpdb;
        $now     = current_time( 'mysql' );
        $now_gmt = current_time( 'mysql', true );
        $data = [
            'comment_post_ID'      => $ticket_id,
            'comment_author'       => $author,
            'comment_author_email' => $email,
            'comment_author_url'   => '',
            'comment_author_IP'    => '',
            'comment_date'         => $now,
            'comment_date_gmt'     => $now_gmt,
            'comment_content'      => $content,
            'comment_karma'        => 0,
            'comment_approved'     => '1',
            'comment_agent'        => '',
            'comment_type'         => 'wpc_ticket',
            'comment_parent'       => 0,
            'user_id'              => $user_id,
        ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Inserts a WordPress comment row for the plugin's ticket thread.
        $ok = $wpdb->insert( $wpdb->comments, $data, [ '%d','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s','%d','%d' ] );
        if ( $ok ) wp_update_comment_count( $ticket_id );
        return (bool) $ok;
    }

    private function delete_ticket( int $ticket_id ) : void { wp_trash_post( $ticket_id ); }

    private function get_admin_manage_url( array $args = [] ) : string {
        return add_query_arg(
            array_merge(
                [
                    'page' => 'codela-commerce-toolkit',
                    'view' => 'brain',
                    'tab'  => 'helpdesk',
                    '_wpnonce' => wp_create_nonce( 'codela_helpdesk_manage_view' ),
                ],
                $args
            ),
            admin_url( 'admin.php' )
        );
    }

    private function force_delete_ticket( int $ticket_id ) : void {
        global $wpdb;
        $attachment_ids = get_post_meta( $ticket_id, '_ticket_attachments', true );
        if ( is_array( $attachment_ids ) ) {
            foreach ( $attachment_ids as $attachment_id ) {
                $attachment_id = absint( $attachment_id );
                if ( $attachment_id ) {
                    wp_delete_attachment( $attachment_id, true );
                }
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes ticket-thread comments before deleting the custom ticket post.
        $wpdb->delete( $wpdb->comments, [ 'comment_post_ID' => $ticket_id ], [ '%d' ] );
        wp_delete_post( $ticket_id, true );
    }

    private function find_any_ticket_for_order( int $order_id, int $user_id ) : int {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Customer ticket lookup intentionally uses plugin-owned ticket meta to fetch the latest related ticket.
        $q = new \WP_Query([
            'post_type' => 'codela_ticket', 'post_status' => 'publish',
            'posts_per_page' => 1, 'author' => $user_id,
            'orderby' => 'meta_value_num', 'meta_key' => '_ticket_last_update', 'order' => 'DESC',
            'meta_query' => [ [ 'key' => '_ticket_order_id', 'value' => $order_id ] ],
            'fields' => 'ids',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
    }

    private function find_open_ticket_for_order( int $order_id, int $user_id ) : int {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Customer ticket lookup intentionally uses plugin-owned ticket meta to find an open support record.
        $q = new \WP_Query([
            'post_type' => 'codela_ticket', 'post_status' => 'publish',
            'posts_per_page' => 1, 'author' => $user_id,
            'meta_query' => [
                [ 'key' => '_ticket_order_id', 'value' => $order_id ],
                [ 'key' => '_ticket_status', 'value' => $this->get_active_statuses(), 'compare' => 'IN' ],
            ],
            'fields' => 'ids',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
    }

    private function normalize_order( $v ) {
        if ( $v instanceof \WC_Order ) return $v;
        if ( is_numeric( $v ) ) return wc_get_order( absint( $v ) );
        if ( is_array( $v ) && isset( $v['order_id'] ) ) return wc_get_order( absint( $v['order_id'] ) );
        return null;
    }

    private function current_user_owns_order( \WC_Order $order ) : bool {
        $uid = get_current_user_id();
        return $uid && (int) $order->get_user_id() === (int) $uid;
    }

    private function get_order_support_stage( \WC_Order $order ) : string {
        $status = sanitize_key( $order->get_status() );

        if ( in_array( $status, [ 'pending', 'on-hold', 'failed', 'cancelled', 'checkout-draft' ], true ) ) {
            return 'payment';
        }

        if ( in_array( $status, [ 'processing', 'preparing' ], true ) ) {
            return 'preparation';
        }

        if ( in_array( $status, [ 'shipped', 'kargoda' ], true ) ) {
            return 'shipping';
        }

        if ( in_array( $status, [ 'completed', 'delivered' ], true ) ) {
            return 'delivered';
        }

        return 'general';
    }

    private function get_ticket_type_options_for_order( \WC_Order $order ) : array {
        $stage = $this->get_order_support_stage( $order );

        $options = [
            'payment' => [
                'payment'      => __( 'Payment issue', 'codela-commerce-toolkit' ),
                'order_change' => __( 'Order change', 'codela-commerce-toolkit' ),
                'cancellation' => __( 'Cancel order', 'codela-commerce-toolkit' ),
                'invoice'      => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
                'support'      => __( 'General support', 'codela-commerce-toolkit' ),
            ],
            'preparation' => [
                'preparation'  => __( 'Preparation / order support', 'codela-commerce-toolkit' ),
                'order_change' => __( 'Order change', 'codela-commerce-toolkit' ),
                'cancellation' => __( 'Cancel order', 'codela-commerce-toolkit' ),
                'invoice'      => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
                'support'      => __( 'General support', 'codela-commerce-toolkit' ),
            ],
            'shipping' => [
                'shipping' => __( 'Shipping / delivery support', 'codela-commerce-toolkit' ),
                'invoice'  => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
                'support'  => __( 'General support', 'codela-commerce-toolkit' ),
            ],
            'delivered' => [
                'return'   => __( 'Return', 'codela-commerce-toolkit' ),
                'exchange' => __( 'Exchange', 'codela-commerce-toolkit' ),
                'shipping' => __( 'Shipping / delivery support', 'codela-commerce-toolkit' ),
                'damage'   => __( 'Damaged or missing product', 'codela-commerce-toolkit' ),
                'invoice'  => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
                'support'  => __( 'General support', 'codela-commerce-toolkit' ),
            ],
            'general' => [
                'support' => __( 'General support', 'codela-commerce-toolkit' ),
                'invoice' => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
            ],
        ];

        return $options[ $stage ] ?? $options['general'];
    }

    /**
     * Flat catalog of every possible ticket subject (value => label).
     */
    private function get_ticket_subject_catalog() : array {
        return [
            'payment_not_confirmed'    => __( 'Payment was not confirmed', 'codela-commerce-toolkit' ),
            'change_order_details'     => __( 'Change order details', 'codela-commerce-toolkit' ),
            'cancel_order'             => __( 'Cancel order', 'codela-commerce-toolkit' ),
            'preparation_delay'        => __( 'Preparation is taking too long', 'codela-commerce-toolkit' ),
            'shipping_delay'           => __( 'Shipping delay', 'codela-commerce-toolkit' ),
            'cargo_tracking'           => __( 'Cargo tracking question', 'codela-commerce-toolkit' ),
            'address_issue'            => __( 'Delivery address issue', 'codela-commerce-toolkit' ),
            'damaged_product'          => __( 'Product arrived damaged', 'codela-commerce-toolkit' ),
            'missing_or_wrong_product' => __( 'Missing or wrong product', 'codela-commerce-toolkit' ),
            'return_request'           => __( 'Return request', 'codela-commerce-toolkit' ),
            'exchange_request'         => __( 'Exchange request', 'codela-commerce-toolkit' ),
            'invoice_billing'          => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
            'order_question'           => __( 'Order question', 'codela-commerce-toolkit' ),
            'general_support'          => __( 'General support request', 'codela-commerce-toolkit' ),
        ];
    }

    /**
     * Which subjects logically belong to a given request type. Keeps the Topic
     * dropdown coherent with the selected Request Type.
     */
    private function get_subject_keys_for_type( string $type ) : array {
        $map = [
            'payment'      => [ 'payment_not_confirmed', 'invoice_billing', 'order_question' ],
            'order_change' => [ 'change_order_details', 'order_question' ],
            'cancellation' => [ 'cancel_order', 'order_question' ],
            'preparation'  => [ 'preparation_delay', 'order_question' ],
            'shipping'     => [ 'shipping_delay', 'cargo_tracking', 'address_issue', 'order_question' ],
            'return'       => [ 'return_request', 'order_question' ],
            'exchange'     => [ 'exchange_request', 'order_question' ],
            'damage'       => [ 'damaged_product', 'missing_or_wrong_product', 'order_question' ],
            'invoice'      => [ 'invoice_billing', 'order_question' ],
            'support'      => [ 'general_support', 'order_question' ],
        ];

        return $map[ $type ] ?? [ 'order_question' ];
    }

    /**
     * Build the request-type => subject-options map for an order. Request types
     * are already shaped by the order stage, so the subjects derived from them
     * are status-aware too.
     *
     * @return array<string, array<string, string>>
     */
    private function get_ticket_subject_map_for_order( \WC_Order $order ) : array {
        $catalog = $this->get_ticket_subject_catalog();
        $types   = $this->get_ticket_type_options_for_order( $order );
        $map     = [];

        foreach ( array_keys( $types ) as $type ) {
            $subjects = [];
            foreach ( $this->get_subject_keys_for_type( $type ) as $subject_key ) {
                if ( isset( $catalog[ $subject_key ] ) ) {
                    $subjects[ $subject_key ] = $catalog[ $subject_key ];
                }
            }
            if ( ! empty( $subjects ) ) {
                $map[ $type ] = $subjects;
            }
        }

        return $map;
    }

    /**
     * Flat union of every subject available for the order (used for validation
     * and as a back-compatible fallback list).
     */
    private function get_ticket_subject_options_for_order( \WC_Order $order ) : array {
        $union = [];
        foreach ( $this->get_ticket_subject_map_for_order( $order ) as $subjects ) {
            $union += $subjects;
        }

        if ( empty( $union ) ) {
            $catalog = $this->get_ticket_subject_catalog();
            $union   = [ 'order_question' => $catalog['order_question'] ];
        }

        return $union;
    }

    private function get_active_statuses() : array {
        return [ 'open', 'answered', 'in-review', 'approved', 'awaiting-customer-action' ];
    }

    private function get_terminal_statuses() : array {
        return [ 'rejected', 'resolved', 'closed' ];
    }

    private function get_initial_status_for_type( string $type ) : string {
        return in_array( $type, [ 'return', 'exchange' ], true ) ? 'in-review' : 'open';
    }

    private function customer_can_reply_to_status( string $status ) : bool {
        return ! in_array( $status, $this->get_terminal_statuses(), true );
    }

    private function get_customer_status_notice( string $status, string $type ) : string {
        $is_resolution = in_array( $type, [ 'return', 'exchange' ], true );

        if ( ! $is_resolution ) {
            return [
                'answered' => __( 'Our team replied to your request. You can send another message if you need more help.', 'codela-commerce-toolkit' ),
                'resolved' => __( 'This request has been marked as resolved. You can open a new request if the issue continues.', 'codela-commerce-toolkit' ),
                'closed'   => __( 'This support ticket has been closed. You can create a new ticket for a new issue.', 'codela-commerce-toolkit' ),
                'rejected' => __( 'This request was closed without further action. You can create a new request if needed.', 'codela-commerce-toolkit' ),
            ][ $status ] ?? '';
        }

        return [
            'in-review'                => '',
            'approved'                 => __( 'Your request was approved. We will continue with the next step shortly.', 'codela-commerce-toolkit' ),
            'awaiting-customer-action' => __( 'We replied with the next step. Please review the message and continue the process.', 'codela-commerce-toolkit' ),
            'resolved'                 => __( 'This request has been completed successfully.', 'codela-commerce-toolkit' ),
            'rejected'                 => __( 'This request could not be approved. Please review the latest reply for details.', 'codela-commerce-toolkit' ),
            'closed'                   => __( 'This request has been closed. You can create a new request if needed.', 'codela-commerce-toolkit' ),
        ][ $status ] ?? '';
    }

    private function build_customer_status_notification( int $ticket_id, int $order_id, string $status, string $type ) : array {
        $shop = get_bloginfo( 'name' );

        $subject = sprintf(
            /* translators: 1: shop name, 2: ticket ID, 3: status label. */
            __( '[%1$s] Your request #%2$d is now %3$s', 'codela-commerce-toolkit' ),
            $shop,
            $ticket_id,
            strtolower( $this->format_status( $status ) )
        );

        $message = sprintf(
            /* translators: 1: request type, 2: ticket ID, 3: order ID, 4: status label, 5: shop name. */
            __( "Your %1\$s request (#%2\$d) for order #%3\$d is now %4\$s.\n\nPlease check your order page for the latest update.\n\n%5\$s", 'codela-commerce-toolkit' ),
            strtolower( $this->format_ticket_type( $type ) ),
            $ticket_id,
            $order_id,
            strtolower( $this->format_status( $status ) ),
            $shop
        );

        $short = sprintf(
            /* translators: 1: ticket ID, 2: status label, 3: order ID. */
            __( 'Request #%1$d is now %2$s for order #%3$d.', 'codela-commerce-toolkit' ),
            $ticket_id,
            strtolower( $this->format_status( $status ) ),
            $order_id
        );

        return [
            'subject' => $subject,
            'message' => $message,
            'short'   => $short,
        ];
    }

    private function get_status_timeline_steps( string $type ) : array {
        if ( in_array( $type, [ 'return', 'exchange' ], true ) ) {
            return [
                'open'                     => __( 'Created', 'codela-commerce-toolkit' ),
                'in-review'                => __( 'Review', 'codela-commerce-toolkit' ),
                'approved'                 => __( 'Approved', 'codela-commerce-toolkit' ),
                'awaiting-customer-action' => __( 'Your Action', 'codela-commerce-toolkit' ),
                'resolved'                 => __( 'Resolved', 'codela-commerce-toolkit' ),
            ];
        }

        return [
            'open'     => __( 'Created', 'codela-commerce-toolkit' ),
            'answered' => __( 'Answered', 'codela-commerce-toolkit' ),
            'resolved' => __( 'Resolved', 'codela-commerce-toolkit' ),
        ];
    }

    private function render_customer_status_timeline( string $status, string $type ) : string {
        $steps = $this->get_status_timeline_steps( $type );
        $keys  = array_keys( $steps );
        $current_index = array_search( $status, $keys, true );

        if ( false === $current_index ) {
            if ( 'rejected' === $status ) {
                $current_index = max( 0, count( $keys ) - 2 );
            } elseif ( 'closed' === $status ) {
                $current_index = count( $keys ) - 1;
            } else {
                $current_index = 0;
            }
        }

        $html  = '<div class="cdl-support-timeline">';
        $html .= '<div class="cdl-support-timeline-track"></div><div class="cdl-support-timeline-steps">';
        foreach ( $steps as $step_key => $label ) {
            $step_index = array_search( $step_key, $keys, true );
            $class = $step_index < $current_index ? 'is-done' : ( $step_index === $current_index ? 'is-active' : '' );
            $html .= '<div class="cdl-support-step ' . esc_attr( $class ) . '">';
            $html .= '<span class="cdl-support-step-dot"></span>';
            $html .= '<span class="cdl-support-step-label">' . esc_html( $label ) . '</span>';
            $html .= '</div>';
        }
        $html .= '</div></div>';

        return $html;
    }

    private function handle_ticket_attachment_uploads( int $ticket_id, string $nonce_action ) : array {
        $this->last_attachment_upload_had_error = false;

        $nonce = isset( $_POST['_wpnonce'] )
            ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) )
            : '';
        if ( '' === $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
            $this->last_attachment_upload_had_error = true;
            return [];
        }

        $ticket = get_post( $ticket_id );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            $this->last_attachment_upload_had_error = true;
            return [];
        }

        $owns_ticket = (int) $ticket->post_author === get_current_user_id();
        if ( ! $owns_ticket && ! current_user_can( 'manage_options' ) ) {
            $this->last_attachment_upload_had_error = true;
            return [];
        }

        if ( empty( $_FILES['ticket_attachments'] ) || empty( $_FILES['ticket_attachments']['name'] ) || ! is_array( $_FILES['ticket_attachments']['name'] ) ) {
            return [];
        }

        // Front-end ticket uploads run outside wp-admin, so load only the core files
        // whose functions are used right below: file.php (wp_handle_upload) and
        // image.php (wp_generate_attachment_metadata). media.php is intentionally not
        // loaded here — no media.php function is used in this handler.
        if ( ! function_exists( 'wp_handle_upload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $uploaded_ids = [];
        $max_files    = min( 3, count( $_FILES['ticket_attachments']['name'] ) );
        $max_size     = 5 * MB_IN_BYTES;
        $allowed_mimes = [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'gif'          => 'image/gif',
            'webp'         => 'image/webp',
        ];

        for ( $index = 0; $index < $max_files; $index++ ) {
            if ( empty( $_FILES['ticket_attachments']['name'][ $index ] ) ) {
                continue;
            }

            $single_file = [
                'name'     => sanitize_file_name( wp_unslash( $_FILES['ticket_attachments']['name'][ $index ] ) ),
                'type'     => '',
                'tmp_name' => isset( $_FILES['ticket_attachments']['tmp_name'][ $index ] ) ? sanitize_text_field( wp_unslash( $_FILES['ticket_attachments']['tmp_name'][ $index ] ) ) : '',
                'error'    => isset( $_FILES['ticket_attachments']['error'][ $index ] ) ? absint( wp_unslash( $_FILES['ticket_attachments']['error'][ $index ] ) ) : 0,
                'size'     => isset( $_FILES['ticket_attachments']['size'][ $index ] ) ? absint( wp_unslash( $_FILES['ticket_attachments']['size'][ $index ] ) ) : 0,
            ];

            if ( ! empty( $single_file['error'] ) || empty( $single_file['tmp_name'] ) ) {
                $this->last_attachment_upload_had_error = true;
                continue;
            }

            if ( $single_file['size'] > $max_size ) {
                $this->last_attachment_upload_had_error = true;
                continue;
            }

            $file_check = wp_check_filetype_and_ext( $single_file['tmp_name'], $single_file['name'], $allowed_mimes );
            if ( empty( $file_check['ext'] ) || empty( $file_check['type'] ) || ! in_array( $file_check['type'], $allowed_mimes, true ) ) {
                $this->last_attachment_upload_had_error = true;
                continue;
            }
            $single_file['type'] = $file_check['type'];

            $upload = wp_handle_upload(
                $single_file,
                [
                    'test_form'                => false,
                    'test_type'                => false,
                    'mimes'                    => $allowed_mimes,
                    'unique_filename_callback' => static function( $dir, $name, $ext ) {
                        return 'codela-helpdesk-' . wp_generate_uuid4() . strtolower( $ext );
                    },
                ]
            );

            if ( empty( $upload['file'] ) || ! empty( $upload['error'] ) ) {
                $this->last_attachment_upload_had_error = true;
                continue;
            }

            $attachment_id = wp_insert_attachment(
                [
                    // WordPress leaves the type empty when its own test is off; the check above found it.
                    'post_mime_type' => $file_check['type'],
                    'post_title'     => sanitize_file_name( pathinfo( $single_file['name'], PATHINFO_FILENAME ) ),
                    'post_content'   => '',
                    'post_status'    => 'private',
                    'post_parent'    => $ticket_id,
                ],
                $upload['file'],
                $ticket_id
            );

            if ( ! is_wp_error( $attachment_id ) && $attachment_id ) {
                $metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
                if ( is_array( $metadata ) ) {
                    wp_update_attachment_metadata( $attachment_id, $metadata );
                }
                update_post_meta( $attachment_id, '_codela_helpdesk_attachment', 1 );
                $uploaded_ids[] = (int) $attachment_id;
            }
        }

        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $uploaded_ids;
    }

    private function get_ticket_attachment_url( int $ticket_id, int $attachment_id ) : string {
        return add_query_arg(
            [
                'action'        => 'codela_helpdesk_attachment',
                'ticket_id'     => $ticket_id,
                'attachment_id' => $attachment_id,
                '_wpnonce'      => wp_create_nonce( 'codela_helpdesk_attachment' ),
            ],
            admin_url( 'admin-post.php' )
        );
    }

    private function current_user_can_view_ticket_attachment( int $ticket_id, int $attachment_id ) : bool {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }

        if ( ! is_user_logged_in() ) {
            return false;
        }

        // The customer who wrote it, or whoever answers for the store; both only files that belong to this ticket.
        $ticket = get_post( $ticket_id );
        $owner  = \Codela\Includes\StoreApp::enabled() && ( current_user_can( \Codela\Includes\StorePanel::CAP ) || \Codela\Includes\StoreAppTeam::talks() );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type || ! $owner && (int) $ticket->post_author !== get_current_user_id() ) {
            return false;
        }

        $attachment_ids = get_post_meta( $ticket_id, '_ticket_attachments', true );
        return is_array( $attachment_ids ) && in_array( $attachment_id, array_map( 'absint', $attachment_ids ), true );
    }

    public function handle_ticket_attachment_request() : void {
        $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_helpdesk_attachment' ) ) {
            status_header( 403 );
            exit;
        }

        $ticket_id     = absint( wp_unslash( $_GET['ticket_id'] ?? 0 ) );
        $attachment_id = absint( wp_unslash( $_GET['attachment_id'] ?? 0 ) );

        if ( ! $ticket_id || ! $attachment_id || ! $this->current_user_can_view_ticket_attachment( $ticket_id, $attachment_id ) ) {
            status_header( 403 );
            exit;
        }

        $file = get_attached_file( $attachment_id );
        if ( ! $file || ! is_readable( $file ) || 'attachment' !== get_post_type( $attachment_id ) ) {
            status_header( 404 );
            exit;
        }

        // Photos stored before 27 December 2026 have no type of their own; the file's content tells it.
        $mime = (string) get_post_mime_type( $attachment_id ) ?: (string) wp_get_image_mime( $file );
        if ( ! in_array( $mime, [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ], true ) ) {
            status_header( 403 );
            exit;
        }

        nocache_headers();
        header( 'Content-Type: ' . $mime );
        header( 'Content-Length: ' . filesize( $file ) );
        header( 'Content-Disposition: inline; filename="' . rawurlencode( basename( $file ) ) . '"' );
        readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a permission-checked local attachment; MIME validated against allowlist, Content-Disposition set before output.
        exit;
    }

    public function handle_mark_ticket_read() : void {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_helpdesk_read' ) ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $ticket_id = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        $ticket    = $ticket_id ? get_post( $ticket_id ) : null;
        if ( ! $ticket_id || ! $ticket || 'codela_ticket' !== $ticket->post_type || (int) $ticket->post_author !== get_current_user_id() ) {
            wp_send_json_error( [ 'message' => __( 'Forbidden.', 'codela-commerce-toolkit' ) ], 403 );
        }

        delete_post_meta( $ticket_id, '_ticket_unread_customer' );
        wp_send_json_success();
    }

    private function render_ticket_attachments( array $attachment_ids ) : string {
        if ( empty( $attachment_ids ) ) {
            return '';
        }

        $html  = '<div class="cdl-support-attachments">';
        $html .= '<strong>' . esc_html__( 'Attachments', 'codela-commerce-toolkit' ) . '</strong>';
        $html .= '<div class="cdl-support-attachments-grid">';

        foreach ( $attachment_ids as $attachment_id ) {
            $attachment_id = absint( $attachment_id );
            if ( ! $attachment_id ) {
                continue;
            }
            $ticket_id = (int) wp_get_post_parent_id( $attachment_id );
            $full_url  = $ticket_id ? $this->get_ticket_attachment_url( $ticket_id, $attachment_id ) : '';
            if ( ! $full_url || ! get_attached_file( $attachment_id ) ) {
                continue;
            }

            $html .= '<a href="' . esc_url( $full_url ) . '" target="_blank" rel="noopener noreferrer" class="cdl-support-attachment">';
            $html .= '<img src="' . esc_url( $full_url ) . '" alt="' . esc_attr__( 'Ticket attachment', 'codela-commerce-toolkit' ) . '">';
            $html .= '</a>';
        }

        $html .= '</div></div>';
        return $html;
    }

    /**
     * Returns pre-sanitised badge HTML for the OrderPanel trigger row.
     * Called per-order at render time by OrderPanel::render_panel().
     */
    public function get_trigger_badge( $order ): string {
        if ( ! $order instanceof \WC_Order ) return '';
        $uid = get_current_user_id();
        if ( ! $uid ) return '';

        $tid = $this->find_any_ticket_for_order( $order->get_id(), $uid );
        if ( ! $tid ) return '';

        $has_unread = (bool)   get_post_meta( $tid, '_ticket_unread_customer', true );
        $label      = $has_unread
            ? __( 'New Reply', 'codela-commerce-toolkit' )
            : __( 'Order Support', 'codela-commerce-toolkit' );
        $class_name = 'cdl-ops__notification-icon' . ( $has_unread ? ' is-unread' : '' );

        return '<span class="' . esc_attr( $class_name ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>'
            . '</span>';
    }

    private function format_status( string $s ) : string {
        return [
            'open'                     => __( 'Open', 'codela-commerce-toolkit' ),
            'answered'                 => __( 'Answered', 'codela-commerce-toolkit' ),
            'in-review'                => __( 'In Review', 'codela-commerce-toolkit' ),
            'approved'                 => __( 'Approved', 'codela-commerce-toolkit' ),
            'awaiting-customer-action' => __( 'Awaiting Customer', 'codela-commerce-toolkit' ),
            'resolved'                 => __( 'Resolved', 'codela-commerce-toolkit' ),
            'rejected'                 => __( 'Rejected', 'codela-commerce-toolkit' ),
            'closed'                   => __( 'Closed', 'codela-commerce-toolkit' ),
        ][ $s ] ?? __( 'Open', 'codela-commerce-toolkit' );
    }
    private function format_priority( string $p ) : string { return [ 'high' => __( 'High', 'codela-commerce-toolkit' ), 'low' => __( 'Low', 'codela-commerce-toolkit' ), 'normal' => __( 'Normal', 'codela-commerce-toolkit' ) ][ $p ] ?? __( 'Normal', 'codela-commerce-toolkit' ); }
    private function format_ticket_type( string $t ) : string {
        return [
            'payment'      => __( 'Payment issue', 'codela-commerce-toolkit' ),
            'preparation'  => __( 'Preparation / order support', 'codela-commerce-toolkit' ),
            'shipping'     => __( 'Shipping / delivery support', 'codela-commerce-toolkit' ),
            'order_change' => __( 'Order change', 'codela-commerce-toolkit' ),
            'cancellation' => __( 'Cancel order', 'codela-commerce-toolkit' ),
            'invoice'      => __( 'Invoice / billing question', 'codela-commerce-toolkit' ),
            'damage'       => __( 'Damaged or missing product', 'codela-commerce-toolkit' ),
            'return'       => __( 'Return', 'codela-commerce-toolkit' ),
            'exchange'     => __( 'Exchange', 'codela-commerce-toolkit' ),
            'support'      => __( 'General support', 'codela-commerce-toolkit' ),
        ][ $t ] ?? __( 'General support', 'codela-commerce-toolkit' );
    }

    private function get_canvas_ticket_statuses() : array {
        return [ 'open', 'answered', 'in-review', 'approved', 'awaiting-customer-action', 'resolved', 'rejected', 'closed' ];
    }

    private function get_ticket_order( int $order_id ) {
        return $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
    }

    private function resolve_ticket_customer_email( int $order_id, ?\WP_User $customer ) : string {
        $order = $this->get_ticket_order( $order_id );
        if ( $order instanceof \WC_Order ) {
            $billing_email = sanitize_email( (string) $order->get_billing_email() );
            if ( is_email( $billing_email ) ) {
                return $billing_email;
            }
        }

        return $customer instanceof \WP_User && is_email( $customer->user_email ) ? sanitize_email( (string) $customer->user_email ) : '';
    }

    private function resolve_ticket_customer_name( int $order_id, ?\WP_User $customer ) : string {
        if ( $customer instanceof \WP_User ) {
            $profile_name = trim( (string) get_user_meta( $customer->ID, 'first_name', true ) . ' ' . (string) get_user_meta( $customer->ID, 'last_name', true ) );
            if ( '' !== $profile_name ) {
                return $profile_name;
            }
        }

        $order = $this->get_ticket_order( $order_id );
        if ( $order instanceof \WC_Order ) {
            $billing_name = trim( (string) $order->get_billing_first_name() . ' ' . (string) $order->get_billing_last_name() );
            if ( '' !== $billing_name ) {
                return $billing_name;
            }
        }

        if ( $customer instanceof \WP_User ) {
            return (string) $customer->display_name;
        }

        return '';
    }

    private function resolve_ticket_customer_phone( int $order_id ) : string {
        $order = $this->get_ticket_order( $order_id );
        return $order instanceof \WC_Order ? (string) $order->get_billing_phone() : '';
    }

    private function notify_customer_for_status_change( int $ticket_id, int $order_id, string $target_status, string $type, ?\WP_User $customer ) : void {
        $settings = $this->get_settings();

        if (
            empty( $settings['notify_customer_email'] )
            && empty( $settings['notify_customer_whatsapp'] )
            && empty( $settings['notify_customer_sms'] )
        ) {
            return;
        }

        $notification  = $this->build_customer_status_notification( $ticket_id, $order_id, $target_status, $type );
        $event_id      = 'support.ticket_status_changed:' . $ticket_id . ':' . $target_status . ':customer';
        $customer_name = $this->resolve_ticket_customer_name( $order_id, $customer );
        $email         = $this->resolve_ticket_customer_email( $order_id, $customer );

        if ( ! empty( $settings['notify_customer_email'] ) && is_email( $email ) ) {
            \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'email',
                'to'             => $email,
                'subject'        => $notification['subject'],
                'message'        => $notification['message'],
                'source'         => 'helpdesk / customer',
                'order_id'       => $order_id,
                'recipient_type' => 'customer',
                'recipient_name' => $customer_name,
                'event_id'       => $event_id,
            ] );
        }

        $phone = $this->resolve_ticket_customer_phone( $order_id );

        if ( ! empty( $settings['notify_customer_whatsapp'] ) && $phone && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'whatsapp',
                'to'             => $phone,
                'message'        => $notification['short'],
                'source'         => 'helpdesk / customer',
                'order_id'       => $order_id,
                'recipient_type' => 'customer',
                'recipient_name' => $customer_name,
                'event_id'       => $event_id,
            ] );
        }

        if ( ! empty( $settings['notify_customer_sms'] ) && $phone && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'sms',
                'to'             => $phone,
                'message'        => $notification['short'],
                'source'         => 'helpdesk / customer',
                'order_id'       => $order_id,
                'recipient_type' => 'customer',
                'recipient_name' => $customer_name,
                'event_id'       => $event_id,
            ] );
        }
    }

    private function apply_ticket_status_change( int $ticket_id, string $target_status, string $source = 'admin', bool $send_customer_notifications = true ) {
        $target_status = sanitize_key( $target_status );
        if ( $ticket_id <= 0 || ! in_array( $target_status, $this->get_canvas_ticket_statuses(), true ) ) {
            return new \WP_Error( 'invalid_status', __( 'Helpdesk status action is missing a valid ticket or target status.', 'codela-commerce-toolkit' ) );
        }

        $ticket = get_post( $ticket_id );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            return new \WP_Error( 'invalid_ticket', __( 'Support ticket could not be found for this automation.', 'codela-commerce-toolkit' ) );
        }

        $previous_status = (string) get_post_meta( $ticket_id, '_ticket_status', true );
        $type            = (string) get_post_meta( $ticket_id, '_ticket_type', true ) ?: 'support';
        $order_id        = (int) get_post_meta( $ticket_id, '_ticket_order_id', true );
        $customer_id     = (int) $ticket->post_author;
        $customer        = $customer_id ? get_userdata( $customer_id ) : null;
        $customer_email  = $this->resolve_ticket_customer_email( $order_id, $customer instanceof \WP_User ? $customer : null );
        $customer_name   = $this->resolve_ticket_customer_name( $order_id, $customer instanceof \WP_User ? $customer : null );
        $customer_phone  = $this->resolve_ticket_customer_phone( $order_id );

        update_post_meta( $ticket_id, '_ticket_status', $target_status );
        update_post_meta( $ticket_id, '_ticket_last_update', time() );

        if ( in_array( $target_status, [ 'answered', 'approved', 'awaiting-customer-action', 'resolved', 'rejected' ], true ) ) {
            update_post_meta( $ticket_id, '_ticket_unread_customer', 1 );
        }

        $status_titles = [
            'open'                     => __( 'Request reopened', 'codela-commerce-toolkit' ),
            'answered'                 => __( 'Request answered', 'codela-commerce-toolkit' ),
            'in-review'                => __( 'Request moved to review', 'codela-commerce-toolkit' ),
            'approved'                 => __( 'Request approved', 'codela-commerce-toolkit' ),
            'awaiting-customer-action' => __( 'Waiting for customer action', 'codela-commerce-toolkit' ),
            'resolved'                 => __( 'Request resolved', 'codela-commerce-toolkit' ),
            'rejected'                 => __( 'Request rejected', 'codela-commerce-toolkit' ),
            'closed'                   => __( 'Request closed', 'codela-commerce-toolkit' ),
        ];

        $message_template = $source === 'automation'
        /* translators: %s: human-readable target ticket status. */
            ? __( 'The request status was updated to %s by canvas automation.', 'codela-commerce-toolkit' )
        /* translators: %s: human-readable target ticket status. */
            : __( 'The request status was updated to %s by the admin.', 'codela-commerce-toolkit' );

        $this->log_ticket_event( $ticket_id, 'ticket_status_updated', [
            'title'        => $status_titles[ $target_status ] ?? __( 'Request updated', 'codela-commerce-toolkit' ),
            'message'      => sprintf( $message_template, strtolower( $this->format_status( $target_status ) ) ),
            'severity'     => in_array( $target_status, [ 'rejected', 'closed' ], true ) ? 'warning' : 'info',
            'needs_action' => in_array( $target_status, [ 'answered', 'approved', 'awaiting-customer-action' ], true ),
            'status'       => $target_status,
        ] );

        codela_webhooks_dispatch( 'support.ticket_status_changed', [
            'ticket' => [
                'id'          => $ticket_id,
                'status'      => $target_status,
                'status_from' => $previous_status,
                'status_to'   => $target_status,
                'type'        => $type,
            ],
            'order' => [
                'id' => $order_id,
            ],
            'customer' => [
                'id'           => $customer_id,
                'email'        => $customer_email,
                'phone'        => $customer_phone,
                'name'         => $customer_name,
                'display_name' => $customer_name,
            ],
        ] );

        if ( $send_customer_notifications ) {
            $this->notify_customer_for_status_change( $ticket_id, $order_id, $target_status, $type, $customer instanceof \WP_User ? $customer : null );
        }

        return [
            'ticket_id'       => $ticket_id,
            'status'          => $target_status,
            'previous_status' => $previous_status,
            'order_id'        => $order_id,
        ];
    }

    private function apply_resolution_note_update( int $ticket_id, string $note, string $result = '', string $reference = '', string $source = 'admin' ) {
        $note      = sanitize_textarea_field( $note );
        $result    = sanitize_key( $result );
        $reference = sanitize_text_field( $reference );

        if ( $ticket_id <= 0 || '' === trim( $note ) ) {
            return new \WP_Error( 'invalid_resolution_note', __( 'Resolution note action requires a ticket and note content.', 'codela-commerce-toolkit' ) );
        }

        $ticket = get_post( $ticket_id );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            return new \WP_Error( 'invalid_ticket', __( 'Support ticket could not be found for this automation.', 'codela-commerce-toolkit' ) );
        }

        if ( ! in_array( $result, [ '', 'refund', 'exchange', 'store-credit', 'manual' ], true ) ) {
            $result = '';
        }

        update_post_meta( $ticket_id, '_ticket_resolution_note', $note );

        if ( '' === $result ) {
            delete_post_meta( $ticket_id, '_ticket_resolution_result' );
        } else {
            update_post_meta( $ticket_id, '_ticket_resolution_result', $result );
        }

        if ( '' === trim( $reference ) ) {
            delete_post_meta( $ticket_id, '_ticket_resolution_reference' );
        } else {
            update_post_meta( $ticket_id, '_ticket_resolution_reference', $reference );
        }

        update_post_meta( $ticket_id, '_ticket_last_update', time() );

        $message = $source === 'automation'
            ? __( 'The resolution note was updated by canvas automation.', 'codela-commerce-toolkit' )
            : __( 'The resolution note was updated by the admin.', 'codela-commerce-toolkit' );

        $this->log_ticket_event( $ticket_id, 'resolution_note_saved', [
            'title'    => __( 'Resolution note updated', 'codela-commerce-toolkit' ),
            'message'  => $message,
            'severity' => 'info',
            'status'   => (string) get_post_meta( $ticket_id, '_ticket_status', true ),
        ] );

        return [
            'ticket_id' => $ticket_id,
            'note'      => $note,
            'result'    => $result,
        ];
    }

    private function apply_admin_reply_update( int $ticket_id, string $message, string $source = 'automation' ) {
        $message = sanitize_textarea_field( $message );

        if ( $ticket_id <= 0 || '' === trim( $message ) ) {
            return new \WP_Error( 'invalid_ticket_reply', __( 'Helpdesk reply action requires both a ticket payload and reply content.', 'codela-commerce-toolkit' ) );
        }

        $ticket = get_post( $ticket_id );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            return new \WP_Error( 'invalid_ticket', __( 'Helpdesk reply action could not resolve the linked ticket.', 'codela-commerce-toolkit' ) );
        }

        $current_status = (string) get_post_meta( $ticket_id, '_ticket_status', true );
        if ( in_array( $current_status, $this->get_terminal_statuses(), true ) ) {
            return new \WP_Error( 'terminal_ticket_status', __( 'Helpdesk reply action cannot post a reply to a closed or terminal ticket.', 'codela-commerce-toolkit' ) );
        }

        $type        = (string) get_post_meta( $ticket_id, '_ticket_type', true ) ?: 'support';
        $next_status = 'awaiting-customer-action';
        $author_name = 'automation' === $source ? __( 'Automation', 'codela-commerce-toolkit' ) : __( 'Admin', 'codela-commerce-toolkit' );
        $author_mail = sanitize_email( get_option( 'admin_email', '' ) );

        if ( ! $this->insert_ticket_message( $ticket_id, $message, $author_name, $author_mail, 0 ) ) {
            return new \WP_Error( 'ticket_reply_insert_failed', __( 'Helpdesk reply action could not save the ticket reply.', 'codela-commerce-toolkit' ) );
        }

        update_post_meta( $ticket_id, '_ticket_status', $next_status );
        update_post_meta( $ticket_id, '_ticket_last_update', time() );
        update_post_meta( $ticket_id, '_ticket_unread_customer', 1 );

        $this->log_ticket_event( $ticket_id, 'admin_replied', [
            'title'        => __( 'Admin replied to the ticket', 'codela-commerce-toolkit' ),
            'message'      => __( 'A support reply was added by automation.', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
            'needs_action' => false,
            'status'       => $next_status,
        ] );

        $order_id = (int) get_post_meta( $ticket_id, '_ticket_order_id', true );
        $order    = $order_id ? wc_get_order( $order_id ) : null;
        $uid      = (int) $ticket->post_author;
        $customer = $uid ? get_userdata( $uid ) : null;
        $customer_email = $this->resolve_ticket_customer_email( $order_id, $customer instanceof \WP_User ? $customer : null );
        $customer_name  = $this->resolve_ticket_customer_name( $order_id, $customer instanceof \WP_User ? $customer : null );
        $customer_phone = $this->resolve_ticket_customer_phone( $order_id );

        codela_webhooks_dispatch(
            'support.ticket_replied',
            [
                'ticket'   => [
                    'id'             => $ticket_id,
                    'order_id'       => $order_id,
                    'status'         => $next_status,
                    'author_type'    => 'admin',
                    'reply_excerpt'  => wp_html_excerpt( $message, 120, '...' ),
                    'attachment_ids' => [],
                ],
                'customer' => [
                    'id'           => $customer instanceof \WP_User ? (int) $customer->ID : 0,
                    'email'        => $customer_email,
                    'phone'        => $customer_phone,
                    'name'         => $customer_name,
                    'display_name' => $customer_name,
                ],
                'order'    => [
                    'id'            => $order_id,
                    'status'        => $order ? (string) $order->get_status() : '',
                    'currency'      => $order ? (string) $order->get_currency() : '',
                    'total'         => $order ? (float) $order->get_total() : 0,
                    'billing_email' => $order ? (string) $order->get_billing_email() : '',
                    'billing_phone' => $order ? (string) $order->get_billing_phone() : '',
                    'customer_id'   => $order ? (int) $order->get_customer_id() : 0,
                ],
            ]
        );

        return [
            'ticket_id' => $ticket_id,
            'status'    => $next_status,
        ];
    }

    private function log_ticket_event( int $ticket_id, string $event, array $data = [] ) : void {
        if ( ! function_exists( 'codela_log' ) ) {
            return;
        }

        $order_id = absint( get_post_meta( $ticket_id, '_ticket_order_id', true ) );
        $payload  = array_merge(
            [
                'object_type' => 'ticket',
                'ticket_id'   => $ticket_id,
                'order_id'    => $order_id,
                'category'    => 'support',
                'admin_url'   => codela_get_brain_tab_url( 'helpdesk' ),
                'status'      => (string) get_post_meta( $ticket_id, '_ticket_status', true ),
                'priority'    => (string) get_post_meta( $ticket_id, '_ticket_priority', true ),
                'ticket_type' => (string) get_post_meta( $ticket_id, '_ticket_type', true ),
            ],
            $data
        );

        codela_log( 'helpdesk', $event, $ticket_id, $payload );
    }


    public function deny_nopriv() { wp_safe_redirect( wp_login_url() ); exit; }

    private function trim_ticket_text( string $value, int $max_length ) : string {
        $value = trim( $value );
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $max_length );
        }
        return substr( $value, 0, $max_length );
    }

    private function is_customer_rate_limited( string $bucket, int $seconds ) : bool {
        $uid = get_current_user_id();
        if ( ! $uid ) {
            return true;
        }

        $key = 'codela_hd_rate_' . md5( $bucket . ':' . $uid );
        if ( get_transient( $key ) ) {
            return true;
        }

        set_transient( $key, 1, $seconds );
        return false;
    }

    private function get_customer_error_message( string $code ) : string {
        return [
            'invalid_request' => __( 'We could not process this request. Please check the form and try again.', 'codela-commerce-toolkit' ),
            'invalid_nonce'   => __( 'Your session expired. Please refresh the page and try again.', 'codela-commerce-toolkit' ),
            'rate_limited'    => __( 'Please wait a moment before sending another support request.', 'codela-commerce-toolkit' ),
            'missing_fields'  => __( 'Please fill in all required support fields before submitting.', 'codela-commerce-toolkit' ),
            'open_ticket'     => __( 'There is already an active support request for this order.', 'codela-commerce-toolkit' ),
            'closed_ticket'   => __( 'This support request is closed and cannot receive new replies.', 'codela-commerce-toolkit' ),
            'save_failed'     => __( 'The support request could not be saved. Please try again.', 'codela-commerce-toolkit' ),
            'attachment_ignored' => __( 'Your message was saved, but one or more attachments could not be uploaded. Please use JPG, PNG, GIF, or WebP images under 5 MB.', 'codela-commerce-toolkit' ),
        ][ $code ] ?? __( 'We could not process this support action. Please try again.', 'codela-commerce-toolkit' );
    }

    private function redirect_with_customer_error( string $url, string $code ) : void {
        wp_safe_redirect( add_query_arg( 'codela_helpdesk_error', sanitize_key( $code ), $url ) );
        exit;
    }

    private function redirect_with_admin_notice( string $url, string $code ) : void {
        wp_safe_redirect( add_query_arg( 'codela_helpdesk_admin_notice', sanitize_key( $code ), $url ) );
        exit;
    }

    public function handle_create_ticket() {
        if ( ! is_user_logged_in() ) $this->deny_nopriv();
        $back     = wp_get_referer() ?: home_url('/');
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_create' ) ) { $this->redirect_with_customer_error( $back, 'invalid_nonce' ); }
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        $order = wc_get_order( $order_id );
        if ( ! $order || ! $this->current_user_owns_order( $order ) ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( $this->is_customer_rate_limited( 'create:' . $order_id, MINUTE_IN_SECONDS ) ) { $this->redirect_with_customer_error( $back, 'rate_limited' ); }

        $type = sanitize_key( wp_unslash( $_POST['ticket_type'] ?? 'support' ) );
        $allowed_ticket_types = array_keys( $this->get_ticket_type_options_for_order( $order ) );
        if ( ! in_array( $type, $allowed_ticket_types, true ) ) {
            $type = $allowed_ticket_types[0] ?? 'support';
        }

        // Resolve the subject from the chosen type's own list so the saved pair
        // is always coherent (Request Type <-> Topic), shaped by the order stage.
        $subject_key   = sanitize_key( wp_unslash( $_POST['ticket_subject'] ?? '' ) );
        $subject_map   = $this->get_ticket_subject_map_for_order( $order );
        $type_subjects = $subject_map[ $type ] ?? $this->get_ticket_subject_options_for_order( $order );
        $subject       = isset( $type_subjects[ $subject_key ] )
            ? $type_subjects[ $subject_key ]
            : $this->trim_ticket_text( sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ), 160 );
        $message  = $this->trim_ticket_text( sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ), 5000 );
        $priority = sanitize_key( wp_unslash( $_POST['priority'] ?? 'normal' ) );

        $rma_reason = '';
        $rma_items  = [];
        if ( in_array( $type, [ 'return', 'exchange' ], true ) ) {
            $rma_reason = $this->trim_ticket_text( sanitize_text_field( wp_unslash( $_POST['rma_reason'] ?? '' ) ), 250 );
            $sel = array_map( 'absint', (array) wp_unslash( $_POST['rma_items'] ?? [] ) );
            $qtys = array_map( 'absint', (array) wp_unslash( $_POST['rma_qty'] ?? [] ) );

            $order_items = $order->get_items( 'line_item' );
            $by_id = [];
            foreach ( $order_items as $it_id => $it ) { $by_id[ (int) $it_id ] = $it; }

            if ( is_array( $sel ) ) {
                foreach ( $sel as $raw_id ) {
                    $it_id = absint( $raw_id );
                    if ( ! $it_id || empty( $by_id[ $it_id ] ) ) continue;
                    $it = $by_id[ $it_id ];
                    $purchased = (int) $it->get_quantity();
                    $rq = 1;
                    if ( is_array( $qtys ) && isset( $qtys[ (string) $it_id ] ) ) {
                        $rq = absint( $qtys[ (string) $it_id ] );
                    }
                    $rq = max( 1, min( $purchased, $rq ) );
                    $prod_id = method_exists($it,'get_product_id') ? (int) $it->get_product_id() : 0;
                    $rma_items[] = [ 'item_id' => $it_id, 'product_id' => $prod_id, 'name' => $it->get_name(), 'qty' => $rq ];
                }
            }

            if ( ! $subject || ! $message || $rma_reason === '' || empty( $rma_items ) ) {
                $this->redirect_with_customer_error( $back, 'missing_fields' );
            }

            $items_str = '';
            foreach ( $rma_items as $ri ) { $items_str .= sprintf( "- %s (x%d)\n", (string)($ri['name'] ?? ''), (int)($ri['qty'] ?? 1) ); }
            $message = sprintf(
                /* translators: 1: request type, 2: reason, 3: product list, 4: message body. */
                __( "Request Type: %1\$s\nReason: %2\$s\nProducts:\n%3\$s\nMessage:\n%4\$s", 'codela-commerce-toolkit' ),
                $this->format_ticket_type( $type ),
                $rma_reason,
                $items_str,
                $message
            );
            $message = $this->trim_ticket_text( $message, 6000 );
        }

        if ( ! $subject || ! $message ) { $this->redirect_with_customer_error( $back, 'missing_fields' ); }
        if ( $this->find_open_ticket_for_order( $order_id, get_current_user_id() ) ) { $this->redirect_with_customer_error( $back, 'open_ticket' ); }

        $tid = wp_insert_post([ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'post_title' => $subject, 'post_author' => get_current_user_id() ]);
        if ( is_wp_error( $tid ) || ! $tid ) { $this->redirect_with_customer_error( $back, 'save_failed' ); }

        update_post_meta( $tid, '_ticket_order_id', $order_id );
        update_post_meta( $tid, '_ticket_user_id', get_current_user_id() );
        $initial_status = $this->get_initial_status_for_type( $type );
        update_post_meta( $tid, '_ticket_status', $initial_status );
        update_post_meta( $tid, '_ticket_priority', in_array( $priority, ['low','normal','high'], true ) ? $priority : 'normal' );
        update_post_meta( $tid, '_ticket_last_update', time() );
        update_post_meta( $tid, '_ticket_type', $type );
        update_post_meta( $tid, '_ticket_order_stage', $this->get_order_support_stage( $order ) );
        
        if ( ! empty( $rma_reason ) ) update_post_meta( $tid, '_rma_reason', $rma_reason );
        if ( ! empty( $rma_items ) ) update_post_meta( $tid, '_rma_items', $rma_items );
        $attachment_ids = $this->handle_ticket_attachment_uploads( $tid, 'codela_helpdesk_create' );
        if ( ! empty( $attachment_ids ) ) {
            update_post_meta( $tid, '_ticket_attachments', $attachment_ids );
        }

        $cu = wp_get_current_user();
        $customer_name  = $this->resolve_ticket_customer_name( $order_id, $cu instanceof \WP_User ? $cu : null );
        $customer_email = $this->resolve_ticket_customer_email( $order_id, $cu instanceof \WP_User ? $cu : null );
        $customer_phone = $this->resolve_ticket_customer_phone( $order_id );
        $this->insert_ticket_message( $tid, $message, $customer_name, $cu->user_email, get_current_user_id() );

        $this->log_ticket_event( $tid, 'ticket_created', [
            'title'        => __( 'New support request', 'codela-commerce-toolkit' ),
            /* translators: 1: order ID, 2: request type. */
            'message'      => sprintf( __( 'A new %2$s request was created for order #%1$d.', 'codela-commerce-toolkit' ), $order_id, strtolower( $this->format_ticket_type( $type ) ) ),
            'severity'     => $priority === 'high' ? 'warning' : 'info',
            'needs_action' => true,
            'status'       => $initial_status,
        ] );

        /** The store app tells the owner's phone. */
        do_action( 'codela_store_app_news', 'message', $tid );
        codela_webhooks_dispatch( 'support.ticket_created', [
            'ticket' => [
                'id'       => $tid,
                'type'     => $type,
                'status'   => $initial_status,
                'priority' => $priority,
                'subject'  => $subject,
            ],
            'order' => [
                'id' => $order_id,
            ],
            'customer' => [
                'id'           => get_current_user_id(),
                'name'         => $customer_name,
                'email'        => $customer_email,
                'phone'        => $customer_phone,
                'display_name' => $customer_name,
            ],
        ] );

        $s          = $this->get_settings();
        $ticket_url = function_exists( 'codela_get_brain_tab_url' )
            ? codela_get_brain_tab_url( 'helpdesk', [ 'ticket_id' => $tid ] )
            : add_query_arg(
                [
                    'page'      => 'codela-commerce-toolkit',
                    'view'      => 'brain',
                    'tab'       => 'helpdesk',
                    'ticket_id' => $tid,
                    '_wpnonce'  => wp_create_nonce( 'codela_helpdesk_manage_view' ),
                ],
                admin_url( 'admin.php' )
            );
        $type_label = strtolower( $this->format_ticket_type( $type ) );
        $notify_event_id = 'support.ticket_created:' . $tid;

        if ( ! empty( $s['notify_admin_email'] ) ) {
            $email_module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'email' ) : null;
            $email_s      = $email_module ? $email_module->get_settings() : [];
            $to           = ! empty( $email_s['admin_email'] ) ? $email_s['admin_email'] : get_option( 'admin_email' );
            $admin_subject = sprintf(
                /* translators: 1: site name, 2: ticket ID, 3: customer display name. */
                __( '[%1$s] New Support Request #%2$d - %3$s', 'codela-commerce-toolkit' ),
                get_bloginfo( 'name' ),
                $tid,
                $customer_name
            );
            $body    = sprintf(
                __( "A new support request has been created for order #%1\$d.\n\nCustomer : %2\$s (%3\$s)\nType     : %4\$s\nSubject  : %5\$s\n\nMessage:\n%6\$s\n\nView request:\n%7\$s", 'codela-commerce-toolkit' ),
                $order_id, $customer_name, $customer_email, $type_label, $subject, $message, $ticket_url
            );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                \Codela\Modules\Notifications\Module::notify(
                    [
                        'channel'         => 'email',
                        'to'              => $to,
                        'subject'         => $admin_subject,
                        'message'         => $body,
                        'source'          => 'helpdesk / admin',
                        'order_id'        => $order_id,
                        'recipient_type'  => 'admin',
                        'recipient_name'  => __( 'Admin', 'codela-commerce-toolkit' ),
                        'event_id'        => $notify_event_id,
                    ]
                );
            } else {
                wp_mail( $to, $admin_subject, $body );
            }
        }

        if ( ! empty( $s['notify_admin_whatsapp'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $wa_settings = function_exists( 'codela_b64_unserialize' )
                ? function_exists( 'codela_get_whatsapp_settings' ) ? codela_get_whatsapp_settings( [] ) : []
                : [];
            $admin_wa = $wa_settings['admin_phone'] ?? '';
            if ( $admin_wa ) {
                $msg = sprintf(
                    "*New Support Request #%d*\nCustomer: %s\nOrder: #%d\nType: %s\nSubject: %s",
                    $tid, $customer_name, $order_id, $type_label, $subject
                );
                \Codela\Modules\Notifications\Module::notify(
                    [
                        'channel'         => 'whatsapp',
                        'to'              => $admin_wa,
                        'message'         => $msg,
                        'source'          => 'helpdesk / admin',
                        'order_id'        => $order_id,
                        'recipient_type'  => 'admin',
                        'recipient_name'  => __( 'Admin', 'codela-commerce-toolkit' ),
                        'event_id'        => $notify_event_id,
                    ]
                );
            }
        }

        if ( ! empty( $s['notify_admin_sms'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $sms_settings = function_exists( 'codela_b64_unserialize' )
                ? codela_b64_unserialize( get_option( 'codela_sms_settings', null ) )
                : [];
            $admin_sms = \Codela\Includes\SharedFields::read( 'sms', (array) $sms_settings )['admin_phone'] ?? '';
            if ( $admin_sms ) {
                $msg = sprintf(
                    "New support request #%d - %s, Order #%d, Type: %s",
                    $tid, $customer_name, $order_id, $type_label
                );
                \Codela\Modules\Notifications\Module::notify(
                    [
                        'channel'         => 'sms',
                        'to'              => $admin_sms,
                        'message'         => $msg,
                        'source'          => 'helpdesk / admin',
                        'order_id'        => $order_id,
                        'recipient_type'  => 'admin',
                        'recipient_name'  => __( 'Admin', 'codela-commerce-toolkit' ),
                        'event_id'        => $notify_event_id,
                    ]
                );
            }
        }

        if ( $this->last_attachment_upload_had_error ) {
            $this->redirect_with_customer_error( wp_get_referer() ?: wc_get_account_endpoint_url( 'view-order' ), 'attachment_ignored' );
        }
        wp_safe_redirect( wp_get_referer() ?: wc_get_account_endpoint_url( 'view-order' ) ); exit;
    }

    public function handle_customer_reply() {
        if ( ! is_user_logged_in() ) $this->deny_nopriv();
        $back     = wp_get_referer() ?: home_url('/');
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_reply' ) ) { $this->redirect_with_customer_error( $back, 'invalid_nonce' ); }
        $tid      = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $message  = $this->trim_ticket_text( sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ), 5000 );

        if ( ! $tid || ! $order_id || ! $message ) { $this->redirect_with_customer_error( $back, 'missing_fields' ); }

        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( (int) $ticket->post_author !== get_current_user_id() ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( (int) get_post_meta( $tid, '_ticket_order_id', true ) !== $order_id ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( $this->is_customer_rate_limited( 'reply:' . $tid, 10 ) ) { $this->redirect_with_customer_error( $back, 'rate_limited' ); }

        $status = (string) get_post_meta( $tid, '_ticket_status', true );
        if ( ! $this->customer_can_reply_to_status( $status ) ) { $this->redirect_with_customer_error( $back, 'closed_ticket' ); }

        $type       = (string) get_post_meta( $tid, '_ticket_type', true ) ?: 'support';
        $next_status = in_array( $type, [ 'return', 'exchange' ], true ) ? 'in-review' : 'open';

        $cu = wp_get_current_user();
        $customer_name  = $this->resolve_ticket_customer_name( $order_id, $cu instanceof \WP_User ? $cu : null );
        $customer_email = $this->resolve_ticket_customer_email( $order_id, $cu instanceof \WP_User ? $cu : null );
        $customer_phone = $this->resolve_ticket_customer_phone( $order_id );
        $this->insert_ticket_message( $tid, $message, $customer_name, $cu->user_email, get_current_user_id() );
        $attachment_ids = $this->handle_ticket_attachment_uploads( $tid, 'codela_helpdesk_reply' );
        if ( ! empty( $attachment_ids ) ) {
            $existing_attachments = get_post_meta( $tid, '_ticket_attachments', true );
            if ( ! is_array( $existing_attachments ) ) {
                $existing_attachments = [];
            }
            update_post_meta( $tid, '_ticket_attachments', array_values( array_unique( array_map( 'absint', array_merge( $existing_attachments, $attachment_ids ) ) ) ) );
        }
        update_post_meta( $tid, '_ticket_last_update', time() );
        update_post_meta( $tid, '_ticket_status', $next_status );
        $this->log_ticket_event( $tid, 'customer_replied', [
            'title'        => __( 'Customer replied to the ticket', 'codela-commerce-toolkit' ),
            'message'      => sprintf(
                /* translators: %d: order ID. */
                __( 'The customer left a new message for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            ),
            'severity'     => 'warning',
            'needs_action' => true,
            'status'       => $next_status,
        ] );

        if ( ! empty( $attachment_ids ) ) {
            $this->log_ticket_event( $tid, 'customer_uploaded_attachments', [
                'title'        => __( 'Customer added new attachments', 'codela-commerce-toolkit' ),
                'message'      => __( 'The customer uploaded additional evidence files to this request.', 'codela-commerce-toolkit' ),
                'severity'     => 'info',
                'needs_action' => true,
                'status'       => $next_status,
            ] );
        }

        /** The store app tells the owner's phone. */
        do_action( 'codela_store_app_news', 'message', $tid );
        codela_webhooks_dispatch(
            'support.ticket_replied',
            [
                'ticket' => [
                    'id'             => $tid,
                    'order_id'       => $order_id,
                    'status'         => $next_status,
                    'author_type'    => 'customer',
                    'attachment_ids' => $attachment_ids,
                ],
                'customer' => [
                    'id'           => get_current_user_id(),
                    'email'        => $customer_email,
                    'phone'        => $customer_phone,
                    'name'         => $customer_name,
                    'display_name' => $customer_name,
                ],
            ]
        );

        if ( $this->last_attachment_upload_had_error ) {
            $this->redirect_with_customer_error( $back, 'attachment_ignored' );
        }
        wp_safe_redirect( $back ); exit;
    }

    public function handle_customer_close() {
        if ( ! is_user_logged_in() ) $this->deny_nopriv();
        $back     = wp_get_referer() ?: home_url('/');
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_close' ) ) { $this->redirect_with_customer_error( $back, 'invalid_nonce' ); }
        $tid      = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if ( ! $tid || ! $order_id ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( (int) $ticket->post_author !== get_current_user_id() ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        if ( (int) get_post_meta( $tid, '_ticket_order_id', true ) !== $order_id ) { $this->redirect_with_customer_error( $back, 'invalid_request' ); }
        update_post_meta( $tid, '_ticket_status', 'closed' );
        update_post_meta( $tid, '_ticket_last_update', time() );
        $this->log_ticket_event( $tid, 'ticket_closed', [
            'title'        => __( 'Customer closed the ticket', 'codela-commerce-toolkit' ),
            'message'      => sprintf(
                /* translators: %d: order ID. */
                __( 'The support record for order #%d was closed by the customer.', 'codela-commerce-toolkit' ),
                $order_id
            ),
            'severity'     => 'success',
            'needs_action' => false,
            'status'       => 'closed',
        ] );
        wp_safe_redirect( $back ); exit;
    }

    /**
     * The shop's answer to a customer: saved, logged, passed on to automations and
     * announced to the customer as the module's settings say. The settings screen's
     * form and the store app both end here; each has checked its own permission.
     *
     * @return true|\WP_Error
     */
    private function send_admin_reply( int $tid, string $message, ?callable $attach = null ) {
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { return new \WP_Error( 'invalid_request', 'invalid_request' ); }
        $current_status = (string) get_post_meta( $tid, '_ticket_status', true );
        if ( in_array( $current_status, $this->get_terminal_statuses(), true ) ) { return new \WP_Error( 'closed_ticket', 'closed_ticket' ); }
        $type = (string) get_post_meta( $tid, '_ticket_type', true ) ?: 'support';
        $next_status = 'awaiting-customer-action';
        $cu = wp_get_current_user();
        if ( ! $this->insert_ticket_message( $tid, $message, $cu ? $cu->display_name : __( 'Admin', 'codela-commerce-toolkit' ), $cu ? $cu->user_email : '', get_current_user_id() ) ) { return new \WP_Error( 'save_failed', 'save_failed' ); }
        $attachment_ids = $attach ? $attach( $tid ) : [];
        if ( ! empty( $attachment_ids ) ) {
            $existing_attachments = get_post_meta( $tid, '_ticket_attachments', true );
            if ( ! is_array( $existing_attachments ) ) {
                $existing_attachments = [];
            }
            update_post_meta( $tid, '_ticket_attachments', array_values( array_unique( array_map( 'absint', array_merge( $existing_attachments, $attachment_ids ) ) ) ) );
        }
        update_post_meta( $tid, '_ticket_status', $next_status );
        update_post_meta( $tid, '_ticket_last_update', time() );
        update_post_meta( $tid, '_ticket_unread_customer', 1 );
        $this->log_ticket_event( $tid, 'admin_replied', [
            'title'        => __( 'Admin replied to the ticket', 'codela-commerce-toolkit' ),
            'message'      => __( 'An admin reply was added to the support request.', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
            'needs_action' => false,
            'status'       => $next_status,
        ] );
        if ( ! empty( $attachment_ids ) ) {
            $this->log_ticket_event( $tid, 'admin_uploaded_attachments', [
                'title'        => __( 'Admin added attachments', 'codela-commerce-toolkit' ),
                'message'      => __( 'The support team attached additional files to this request.', 'codela-commerce-toolkit' ),
                'severity'     => 'info',
                'needs_action' => false,
                'status'       => $next_status,
            ] );
        }

        $order_id       = (int) get_post_meta( $tid, '_ticket_order_id', true );
        $uid            = (int) $ticket->post_author;
        $customer       = $uid ? get_userdata( $uid ) : null;
        $customer_name  = $this->resolve_ticket_customer_name( $order_id, $customer instanceof \WP_User ? $customer : null );
        $customer_email = $this->resolve_ticket_customer_email( $order_id, $customer instanceof \WP_User ? $customer : null );

        codela_webhooks_dispatch(
            'support.ticket_replied',
            [
                'ticket' => [
                    'id'             => $tid,
                    'order_id'       => $order_id,
                    'status'         => $next_status,
                    'author_type'    => 'admin',
                    'attachment_ids' => $attachment_ids,
                ],
                'customer' => [
                    'id'           => $uid,
                    'email'        => $customer_email,
                    'phone'        => $this->resolve_ticket_customer_phone( $order_id ),
                    'name'         => $customer_name,
                    'display_name' => $customer_name,
                ],
            ]
        );

        $s        = $this->get_settings();

        if ( ! empty( $s['notify_customer_email'] ) || ! empty( $s['notify_customer_whatsapp'] ) || ! empty( $s['notify_customer_sms'] ) ) {
            $shop   = get_bloginfo( 'name' );
            $notification = $this->build_customer_status_notification( $tid, $order_id, $next_status, $type );
            $notify_event_id = 'helpdesk_customer_reply_' . (int) $tid . '_' . time();
            $cu_msg = sprintf(
                /* translators: 1: customer display name, 2: message body. */
                __( "Hello %1\$s,\n\n%2\$s", 'codela-commerce-toolkit' ),
                $customer_name,
                $notification['message']
            );

            if ( ! empty( $s['notify_customer_email'] ) && is_email( $customer_email ) ) {
                \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'email',
                    'to'             => $customer_email,
                    'subject'        => $notification['subject'],
                    'message'        => $cu_msg,
                    'source'         => 'helpdesk / customer',
                    'order_id'       => $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $customer_name,
                    'event_id'       => $notify_event_id,
                ] );
            }

            if ( ! empty( $s['notify_customer_whatsapp'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $order = $order_id ? wc_get_order( $order_id ) : null;
                $phone = $order ? $order->get_billing_phone() : '';
                if ( $phone ) {
                    \Codela\Modules\Notifications\Module::notify( [
                        'channel'        => 'whatsapp',
                        'to'             => $phone,
                        'message'        => $notification['short'],
                        'source'         => 'helpdesk / customer',
                        'order_id'       => $order_id,
                        'recipient_type' => 'customer',
                        'recipient_name' => $customer_name,
                        'event_id'       => $notify_event_id,
                    ] );
                }
            }

            if ( ! empty( $s['notify_customer_sms'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $order = $order_id ? ( isset( $order ) ? $order : wc_get_order( $order_id ) ) : null;
                $phone = $order ? $order->get_billing_phone() : '';
                if ( $phone ) {
                    \Codela\Modules\Notifications\Module::notify( [
                        'channel'        => 'sms',
                        'to'             => $phone,
                        'message'        => $notification['short'],
                        'source'         => 'helpdesk / customer',
                        'order_id'       => $order_id,
                        'recipient_type' => 'customer',
                        'recipient_name' => $customer_name,
                        'event_id'       => $notify_event_id,
                    ] );
                }
            }
        }
        return true;
    }

    public function handle_reply_ticket() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back    = wp_get_referer() ?: admin_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_admin_reply' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid     = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        $message = $this->trim_ticket_text( sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ), 5000 );
        if ( ! $tid || ! trim( $message ) ) { $this->redirect_with_admin_notice( $back, 'missing_fields' ); }
        $sent = $this->send_admin_reply( $tid, $message, fn( int $id ): array => $this->handle_ticket_attachment_uploads( $id, 'codela_helpdesk_admin_reply' ) );
        if ( is_wp_error( $sent ) ) { $this->redirect_with_admin_notice( $back, (string) $sent->get_error_code() ); }
        if ( $this->last_attachment_upload_had_error ) {
            $this->redirect_with_admin_notice( $back, 'attachment_ignored' );
        }
        wp_safe_redirect( $back ); exit;
    }

    public function handle_update_ticket_status() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back          = wp_get_referer() ?: admin_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_status' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid           = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        $target_status = sanitize_key( wp_unslash( $_POST['target_status'] ?? '' ) );

        $allowed_statuses = $this->get_canvas_ticket_statuses();
        if ( ! $tid || ! in_array( $target_status, $allowed_statuses, true ) ) { $this->redirect_with_admin_notice( $back, 'invalid_status' ); }
        $result = $this->apply_ticket_status_change( $tid, $target_status, 'admin' );
        if ( is_wp_error( $result ) ) { $this->redirect_with_admin_notice( $back, $result->get_error_code() ?: 'save_failed' ); }

        wp_safe_redirect( $back ); exit;
    }

    public function handle_canvas_ticket_status_action( array $node, string $event, array $payload ): void {
        $target_status = sanitize_key( (string) ( $node['target_status'] ?? '' ) );
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $ticket_payload = is_array( $event_payload['ticket'] ?? null ) ? $event_payload['ticket'] : [];
        $ticket_id      = absint( $ticket_payload['id'] ?? 0 );

        if ( $ticket_id <= 0 || $target_status === '' ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Helpdesk action requires both a ticket payload and a target status.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_ticket_status_change( $ticket_id, $target_status, 'automation', false );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: support status label */
                __( 'Ticket status updated: %s', 'codela-commerce-toolkit' ),
                $this->format_status( $target_status )
            ),
            200
        );
    }

    public function handle_canvas_resolution_note_action( array $node, string $event, array $payload ): void {
        $event_payload   = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $ticket_payload  = is_array( $event_payload['ticket'] ?? null ) ? $event_payload['ticket'] : [];
        $ticket_id       = absint( $ticket_payload['id'] ?? 0 );
        $resolution_note = (string) ( $node['resolution_note'] ?? '' );
        $result          = (string) ( $node['resolution_result'] ?? '' );
        $reference       = (string) ( $node['resolution_reference'] ?? '' );

        if ( $ticket_id <= 0 || '' === trim( $resolution_note ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Resolution note action requires both a ticket payload and note content.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result_data = $this->apply_resolution_note_update( $ticket_id, $resolution_note, $result, $reference, 'automation' );

        if ( is_wp_error( $result_data ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result_data->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            __( 'Resolution note saved on the support ticket.', 'codela-commerce-toolkit' ),
            200
        );
    }

    public function handle_canvas_admin_reply_action( array $node, string $event, array $payload ): void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $ticket_payload = is_array( $event_payload['ticket'] ?? null ) ? $event_payload['ticket'] : [];
        $ticket_id      = absint( $ticket_payload['id'] ?? 0 );
        $reply_message  = (string) ( $node['reply_message'] ?? '' );

        if ( $ticket_id <= 0 || '' === trim( $reply_message ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Helpdesk reply action requires both a ticket payload and reply content.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_admin_reply_update( $ticket_id, $reply_message, 'automation' );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            __( 'Support reply posted on the ticket thread.', 'codela-commerce-toolkit' ),
            200
        );
    }

    public function handle_save_resolution_note() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: admin_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_note' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid  = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }

        $ticket = get_post( $tid );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }

        $note = sanitize_textarea_field( wp_unslash( $_POST['resolution_note'] ?? '' ) );
        $result = sanitize_key( wp_unslash( $_POST['resolution_result'] ?? '' ) );
        $reference = sanitize_text_field( wp_unslash( $_POST['resolution_reference'] ?? '' ) );
        $update_result = $this->apply_resolution_note_update( $tid, $note, $result, $reference, 'admin' );
        if ( is_wp_error( $update_result ) ) { $this->redirect_with_admin_notice( $back, $update_result->get_error_code() ?: 'save_failed' ); }

        wp_safe_redirect( $back ); exit;
    }

    public function handle_close_ticket() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: admin_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_admin_close' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid  = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        update_post_meta( $tid, '_ticket_status', 'closed' );
        update_post_meta( $tid, '_ticket_last_update', time() );
        $this->log_ticket_event( $tid, 'ticket_closed', [
            'title'        => __( 'Admin closed the ticket', 'codela-commerce-toolkit' ),
            'message'      => __( 'The support request was closed by the admin.', 'codela-commerce-toolkit' ),
            'severity'     => 'success',
            'needs_action' => false,
            'status'       => 'closed',
        ] );
        wp_safe_redirect( $back ); exit;
    }

    public function handle_delete_ticket() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: $this->get_admin_manage_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_delete' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $this->log_ticket_event( $tid, 'ticket_deleted', [
            'title'        => __( 'Support request moved to trash', 'codela-commerce-toolkit' ),
            'message'      => __( 'The support record was moved to trash by the admin.', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
            'needs_action' => false,
        ] );
        $this->delete_ticket( $tid );
        wp_safe_redirect( $this->get_admin_manage_url( [ 'deleted' => '1' ] ) ); exit;
    }

    public function handle_toggle_pin(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );

        if ( ! wp_verify_nonce( $nonce, 'codela_helpdesk_pin' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid request.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $tid = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) {
            wp_send_json_error( [ 'message' => __( 'Invalid request.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $ticket = get_post( $tid );
        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            wp_send_json_error( [ 'message' => __( 'Ticket not found.', 'codela-commerce-toolkit' ) ], 404 );
        }

        $pinned = (bool) get_post_meta( $tid, '_ticket_pinned', true );
        if ( $pinned ) {
            delete_post_meta( $tid, '_ticket_pinned' );
            $new_state = false;
        } else {
            update_post_meta( $tid, '_ticket_pinned', 1 );
            $new_state = true;
        }

        wp_send_json_success( [
            'pinned'  => $new_state,
            'message' => $new_state
                ? __( 'Pinned.', 'codela-commerce-toolkit' )
                : __( 'Unpinned.', 'codela-commerce-toolkit' ),
        ] );
    }

    public function handle_restore_ticket() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: $this->get_admin_manage_url( [ 'status' => 'trash' ] );
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_restore' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        wp_untrash_post( $tid );
        // wp_untrash_post can restore to 'draft' when the previous-status meta is
        // missing, which would hide the ticket from every list (queries use
        // post_status=publish) and make a restore look like a permanent delete.
        // Force the ticket back to 'publish' so it reliably reappears.
        $restored = get_post( $tid );
        if ( $restored && 'publish' !== $restored->post_status ) {
            wp_update_post( [ 'ID' => $tid, 'post_status' => 'publish' ] );
        }
        $this->log_ticket_event( $tid, 'ticket_restored', [
            'title'        => __( 'Support request restored', 'codela-commerce-toolkit' ),
            'message'      => __( 'The support record in trash was restored.', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
            'needs_action' => false,
        ] );
        // Redirect to the active list (not trash) so the admin SEES the restored
        // ticket instead of an empty trash view that reads as "deleted".
        wp_safe_redirect( $this->get_admin_manage_url( [ 'status' => 'all', 'restored' => '1' ] ) ); exit;
    }

    public function handle_purge_ticket() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: $this->get_admin_manage_url( [ 'status' => 'trash' ] );
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_purge' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }
        $tid = absint( wp_unslash( $_POST['ticket_id'] ?? 0 ) );
        if ( ! $tid ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $ticket = get_post( $tid );
        if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) { $this->redirect_with_admin_notice( $back, 'invalid_request' ); }
        $this->log_ticket_event( $tid, 'ticket_purged', [
            'title'        => __( 'Support request permanently deleted', 'codela-commerce-toolkit' ),
            'message'      => __( 'The support record was permanently removed from the system.', 'codela-commerce-toolkit' ),
            'severity'     => 'danger',
            'needs_action' => false,
        ] );
        $this->force_delete_ticket( $tid );
        wp_safe_redirect( $this->get_admin_manage_url( [ 'status' => 'trash', 'purged' => '1' ] ) ); exit;
    }

    public function handle_bulk_action() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_safe_redirect( admin_url() ); exit; }
        $back = wp_get_referer() ?: $this->get_admin_manage_url();
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_helpdesk_bulk' ) ) { $this->redirect_with_admin_notice( $back, 'invalid_nonce' ); }

        $action = sanitize_key( wp_unslash( $_POST['bulk_action'] ?? '' ) );
        $sf     = sanitize_key( wp_unslash( $_POST['status_filter'] ?? 'all' ) );

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Values are unslashed and normalized in the next step before use.
        $raw_ids = array_map( 'absint', array_map( 'wp_unslash', (array) ( $_POST['ticket_ids'] ?? [] ) ) );
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        if ( ! is_array( $raw_ids ) ) $raw_ids = [ $raw_ids ];
        $ids = array_values( array_filter( array_map( 'absint', $raw_ids ) ) );

        if ( empty( $ids ) || ! in_array( $action, [ 'delete', 'close', 'restore', 'purge' ], true ) ) {
            $this->redirect_with_admin_notice( $back, 'missing_fields' );
        }

        $done = 0;
        foreach ( $ids as $tid ) {
            $ticket = get_post( $tid );
            if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) continue;
            if ( $action === 'delete' )  {
                $this->log_ticket_event( $tid, 'ticket_deleted', [
                    'title'        => __( 'Support request moved to trash via bulk action', 'codela-commerce-toolkit' ),
                    'message'      => __( 'The support record was moved to trash from the bulk actions screen.', 'codela-commerce-toolkit' ),
                    'severity'     => 'warning',
                    'needs_action' => false,
                ] );
                $this->delete_ticket( $tid );
                $done++;
            }
            if ( $action === 'restore' ) {
                wp_untrash_post( $tid );
                $this->log_ticket_event( $tid, 'ticket_restored', [
                    'title'        => __( 'Support request restored via bulk action', 'codela-commerce-toolkit' ),
                    'message'      => __( 'The support record was restored from trash by a bulk action.', 'codela-commerce-toolkit' ),
                    'severity'     => 'info',
                    'needs_action' => false,
                ] );
                $done++;
            }
            if ( $action === 'purge' )   {
                $this->log_ticket_event( $tid, 'ticket_purged', [
                    'title'        => __( 'Support request permanently deleted via bulk action', 'codela-commerce-toolkit' ),
                    'message'      => __( 'The support record was permanently removed from the bulk actions screen.', 'codela-commerce-toolkit' ),
                    'severity'     => 'danger',
                    'needs_action' => false,
                ] );
                $this->force_delete_ticket( $tid );
                $done++;
            }
            if ( $action === 'close' )   {
                update_post_meta( $tid, '_ticket_status', 'closed' );
                update_post_meta( $tid, '_ticket_last_update', time() );
                $this->log_ticket_event( $tid, 'ticket_closed', [
                    'title'        => __( 'Ticket closed via bulk action', 'codela-commerce-toolkit' ),
                    'message'      => __( 'The support request was closed from the bulk actions screen.', 'codela-commerce-toolkit' ),
                    'severity'     => 'success',
                    'needs_action' => false,
                    'status'       => 'closed',
                ] );
                $done++;
            }
        }

        $redirect_args = [ 'bulk_done' => $done ];
        if ( $sf !== 'all' ) {
            $redirect_args['status'] = $sf;
        }
        wp_safe_redirect( $this->get_admin_manage_url( $redirect_args ) );
        exit;
    }

    /** New-request form, using sample data and without querying customer tickets. */
    public function preview_markup( $order ): string {
        return codela_capture_output( function() use ( $order ) {
            $this->render_support_content( $order, 0, false, '' );
        } );
    }

}
