<?php
namespace Codela\Modules\AccountingExport;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'accounting-export';

    public function init() {
        add_action( 'admin_post_codela_accounting_export', [ $this, 'handle_export' ] );
        add_action( 'codela_canvas_action_finance_accounting_export_state', [ $this, 'handle_canvas_accounting_export_state_action' ], 10, 3 );
        add_action( 'codela_canvas_action_finance_accounting_export_shipping_row', [ $this, 'handle_canvas_accounting_export_shipping_row_action' ], 10, 3 );
    }

    protected function defaults(): array {
        return [
            'enabled'          => 1,
            'statuses'         => [ 'wc-processing', 'wc-completed' ],
            'include_shipping' => 1,
        ];
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean validates each status.
        $this->save_settings( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-accounting-export', [ 'updated' => '1' ] );
    }

    protected function panel_keys(): array {
        return [ 'statuses', 'include_shipping' ];
    }

    protected function clean( array $in ): array {
        $statuses = [];
        if ( ! empty( $in['statuses'] ) && is_array( $in['statuses'] ) ) {
            foreach ( $in['statuses'] as $st ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value normalized/validated via normalize_status() below.
                if ( ! is_scalar( $st ) ) { continue; }
                $st = $this->normalize_status( (string) $st );
                if ( '' !== $st ) {
                    $statuses[] = $st;
                }
            }
        }
        if ( empty( $statuses ) ) {
            $statuses = [ 'wc-processing', 'wc-completed' ];
        }

        return [
            'enabled'          => 1,
            'statuses'         => array_values( array_unique( $statuses ) ),
            'include_shipping' => codela_checkbox_value( sanitize_text_field( $in['include_shipping'] ?? '' ) ),
        ];

    }

    private function apply_canvas_accounting_export_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_accounting_export_state',
                __( 'Accounting export state action requires a valid target state.', 'codela-commerce-toolkit' )
            );
        }

        $settings            = $this->get_settings();
        $settings['enabled'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'accounting-export', 'canvas_accounting_export_state_changed', 0, [
                'title'    => sprintf(
                    /* translators: %s: target accounting export state. */
                    __( 'Accounting export state changed to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_state
                ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => 'updated',
            ] );
        }

        return true;
    }

    private function apply_canvas_accounting_export_shipping_row( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_accounting_export_shipping_row_state',
                __( 'Accounting export shipping row action requires a valid target state.', 'codela-commerce-toolkit' )
            );
        }

        $settings = $this->get_settings();
        $settings['include_shipping'] = 'active' === $target_state ? 1 : 0;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'accounting-export', 'canvas_accounting_export_shipping_row_changed', 0, [
                'title'    => sprintf(
                    /* translators: %s: target shipping row state. */
                    __( 'Accounting export shipping row changed to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_state
                ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => 'updated',
            ] );
        }

        return true;
    }

    public function handle_canvas_accounting_export_shipping_row_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Accounting export shipping row action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_accounting_export_shipping_row( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target shipping row state. */
                __( 'Accounting export shipping row changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_canvas_accounting_export_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Accounting export state action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_accounting_export_state( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target state. */
                __( 'Accounting export state changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_export() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_accounting_export' ) ) {
            wp_die( esc_html__( 'Security verification failed.', 'codela-commerce-toolkit' ) );
        }

        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) {
            wp_die( esc_html__( 'Module is inactive.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_orders' ) ) {
            wp_die( esc_html__( 'WooCommerce could not be found.', 'codela-commerce-toolkit' ) );
        }

        $from = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) );
        $to   = sanitize_text_field( wp_unslash( $_POST['date_to'] ?? '' ) );
        $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? 'summary' ) );
        if ( ! in_array( $mode, [ 'summary', 'detail' ], true ) ) {
            $mode = 'summary';
        }

        $from_ts = $this->parse_report_date( $from, false );
        $to_ts   = $this->parse_report_date( $to, true );
        if ( ! $from_ts || ! $to_ts || $from_ts > $to_ts ) {
            wp_die( esc_html__( 'Invalid date range.', 'codela-commerce-toolkit' ) );
        }

        $statuses = $this->normalize_statuses( $s['statuses'] ?? [ 'wc-processing', 'wc-completed' ] );
        $filename = sprintf(
            'codela-accounting-csv-%s-%s.csv',
            wp_date( 'Ymd', $from_ts ),
            wp_date( 'Ymd', $to_ts )
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );

        $out = fopen( 'php://output', 'w' );
        if ( ! $out ) {
            exit;
        }

        fprintf( $out, "\xEF\xBB\xBF" );

        if ( 'detail' === $mode ) {
            $this->stream_detail_export( $out, $statuses, $from_ts, $to_ts, ! empty( $s['include_shipping'] ) );
        } else {
            $this->stream_summary_export( $out, $statuses, $from_ts, $to_ts, ! empty( $s['include_shipping'] ) );
        }

        exit;
    }

    private function neutralize_csv_formula( $value ): string {
        $value = (string) $value;
        if ( preg_match( '/^[=+\-@\t\r]/u', $value ) ) {
            return "'" . $value;
        }

        return $value;
    }

    private function write_csv_row( $out, array $row ): void {
        fputcsv( $out, array_map( [ $this, 'neutralize_csv_formula' ], $row ), ';' );
    }

    private function detail_export_header(): array {
        return [
            'order_id',
            'order_date',
            'customer',
            'email',
            'payment_method',
            'status',
            'line_type',
            'sku',
            'description',
            'qty',
            'net_amount_excl_tax',
            'tax_rate_id',
            'tax_name',
            'tax_rate',
            'tax_amount',
            'gross_amount',
            'currency',
        ];
    }

    /** Detail rows for one order (products, then shipping when included). */
    private function write_detail_order_rows( $out, $order, bool $include_shipping ): void {
        $meta = $this->order_export_meta( $order );

        foreach ( $order->get_items( 'line_item' ) as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) {
                continue;
            }

            $product = $item->get_product();
            $this->write_tax_split_rows( $out, $meta, [
                'line_type' => 'product',
                'sku'       => $product ? $product->get_sku() : '',
                'name'      => $item->get_name(),
                'qty'       => max( 1, (int) $item->get_quantity() ),
                'net'       => (float) $item->get_total(),
            ], $this->get_line_tax_rows( $item ) );
        }

        if ( $include_shipping ) {
            foreach ( $order->get_items( 'shipping' ) as $ship ) {
                $this->write_tax_split_rows( $out, $meta, [
                    'line_type' => 'shipping',
                    'sku'       => '',
                    'name'      => $ship->get_name(),
                    'qty'       => 1,
                    'net'       => (float) $ship->get_total(),
                ], $this->get_line_tax_rows( $ship ) );
            }
        }
    }

    private function stream_detail_export( $out, array $statuses, int $from_ts, int $to_ts, bool $include_shipping ): void {
        $this->write_csv_row( $out, $this->detail_export_header() );
        $this->each_order( $statuses, $from_ts, $to_ts, function( $order ) use ( $out, $include_shipping ) {
            $this->write_detail_order_rows( $out, $order, $include_shipping );
        } );
    }

    /**
     * Module preview: the exact CSV the detail export writes for one order,
     * as a table. Written to memory only.
     */
    public function preview_markup( $order ): string {
        $out = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream required by the shared CSV writer; no filesystem access.
        if ( ! $out ) {
            return '';
        }
        $this->write_csv_row( $out, $this->detail_export_header() );
        $this->write_detail_order_rows( $out, $order, true );
        rewind( $out );
        $rows = [];
        while ( false !== ( $row = fgetcsv( $out, 0, ';' ) ) ) {
            $rows[] = $row;
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- memory stream.
        // The sample order has no database ID; show its display number instead of 0.
        foreach ( $rows as $i => $row ) {
            if ( $i > 0 && isset( $row[0] ) && '0' === (string) $row[0] ) {
                $rows[ $i ][0] = (string) $order->get_order_number();
            }
        }
        if ( count( $rows ) < 2 ) {
            return '';
        }
        $html = '<div class="pv-csv"><table><thead><tr>';
        foreach ( $rows[0] as $cell ) {
            $html .= '<th>' . esc_html( (string) $cell ) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ( array_slice( $rows, 1 ) as $row ) {
            $html .= '<tr>';
            foreach ( $row as $cell ) {
                $html .= '<td>' . esc_html( (string) $cell ) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private function stream_summary_export( $out, array $statuses, int $from_ts, int $to_ts, bool $include_shipping ): void {
        $this->write_csv_row( $out, [
            'date',
            'order_count',
            'currency',
            'payment_method',
            'tax_rate_id',
            'tax_name',
            'tax_rate',
            'net_total_excl_tax',
            'tax_total',
            'gross_total_incl_tax',
        ] );

        $agg = [];
        $this->each_order( $statuses, $from_ts, $to_ts, function( $order ) use ( &$agg, $include_shipping ) {
            $meta = $this->order_export_meta( $order );

            foreach ( $order->get_items( 'line_item' ) as $item ) {
                if ( ! $item instanceof \WC_Order_Item_Product ) {
                    continue;
                }
                $this->collect_summary_rows( $agg, $meta, (float) $item->get_total(), $this->get_line_tax_rows( $item ) );
            }

            if ( $include_shipping ) {
                foreach ( $order->get_items( 'shipping' ) as $ship ) {
                    $this->collect_summary_rows( $agg, $meta, (float) $ship->get_total(), $this->get_line_tax_rows( $ship ) );
                }
            }
        } );

        ksort( $agg );
        foreach ( $agg as $row ) {
            $net   = (float) $row['net'];
            $tax   = (float) $row['tax'];
            $gross = $net + $tax;
            $this->write_csv_row( $out, [
                $row['day'],
                count( $row['orders'] ),
                $row['cur'],
                $row['pm'],
                $row['tax_rate_id'],
                $row['tax_name'],
                $row['tax_rate'],
                $this->fmt( $net ),
                $this->fmt( $tax ),
                $this->fmt( $gross ),
            ] );
        }
    }

    private function each_order( array $statuses, int $from_ts, int $to_ts, callable $callback ): void {
        $page  = 1;
        $limit = 100;

        do {
            $ids = wc_get_orders( [
                'limit'        => $limit,
                'page'         => $page,
                'status'       => $statuses,
                'date_created' => $from_ts . '...' . $to_ts,
                'orderby'      => 'date',
                'order'        => 'ASC',
                'return'       => 'ids',
            ] );

            foreach ( $ids as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( $order ) {
                    $callback( $order );
                }
                unset( $order );
            }

            $page++;
        } while ( is_array( $ids ) && count( $ids ) === $limit );
    }

    private function order_export_meta( $order ): array {
        $date = $order->get_date_created();
        return [
            'order_id' => $order->get_id(),
            'date'     => $date ? $date->date_i18n( 'Y-m-d H:i' ) : '',
            'day'      => $date ? $date->date_i18n( 'Y-m-d' ) : '',
            'customer' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'email'    => $order->get_billing_email(),
            'pm'       => $order->get_payment_method_title(),
            'status'   => function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $order->get_status() ) : $order->get_status(),
            'cur'      => $order->get_currency(),
        ];
    }

    private function write_tax_split_rows( $out, array $meta, array $line, array $tax_rows ): void {
        foreach ( $tax_rows as $index => $tax ) {
            $net = 0 === $index ? (float) $line['net'] : 0.0;
            $tax_amount = (float) $tax['amount'];
            $this->write_csv_row( $out, [
                $meta['order_id'],
                $meta['date'],
                $meta['customer'],
                $meta['email'],
                $meta['pm'],
                $meta['status'],
                $line['line_type'],
                $line['sku'],
                $line['name'],
                $line['qty'],
                $this->fmt( $net ),
                $tax['rate_id'],
                $tax['name'],
                $tax['rate'],
                $this->fmt( $tax_amount ),
                $this->fmt( $net + $tax_amount ),
                $meta['cur'],
            ] );
        }
    }

    private function collect_summary_rows( array &$agg, array $meta, float $net_total, array $tax_rows ): void {
        foreach ( $tax_rows as $index => $tax ) {
            $net = 0 === $index ? $net_total : 0.0;
            $key = implode( '|', [
                $meta['day'],
                $meta['cur'],
                $meta['pm'],
                $tax['rate_id'],
                $tax['name'],
                $tax['rate'],
            ] );

            if ( ! isset( $agg[ $key ] ) ) {
                $agg[ $key ] = [
                    'day'         => $meta['day'],
                    'cur'         => $meta['cur'],
                    'pm'          => $meta['pm'],
                    'tax_rate_id' => $tax['rate_id'],
                    'tax_name'    => $tax['name'],
                    'tax_rate'    => $tax['rate'],
                    'orders'      => [],
                    'net'         => 0.0,
                    'tax'         => 0.0,
                ];
            }

            $agg[ $key ]['orders'][ $meta['order_id'] ] = 1;
            $agg[ $key ]['net'] += $net;
            $agg[ $key ]['tax'] += (float) $tax['amount'];
        }
    }

    private function get_line_tax_rows( $line ): array {
        $rows  = [];
        $taxes = method_exists( $line, 'get_taxes' ) ? $line->get_taxes() : [];
        $total = is_array( $taxes ) && isset( $taxes['total'] ) && is_array( $taxes['total'] ) ? $taxes['total'] : [];

        foreach ( $total as $rate_id => $amount ) {
            $rate_id = (string) $rate_id;
            if ( '' === $rate_id ) {
                continue;
            }

            $rows[] = [
                'rate_id' => $rate_id,
                'name'    => $this->get_tax_rate_label( $rate_id ),
                'rate'    => $this->get_tax_rate_percent( $rate_id ),
                'amount'  => (float) $amount,
            ];
        }

        if ( empty( $rows ) ) {
            $rows[] = [
                'rate_id' => '0',
                'name'    => __( 'No tax', 'codela-commerce-toolkit' ),
                'rate'    => '0',
                'amount'  => 0.0,
            ];
        }

        return $rows;
    }

    private function get_tax_rate_label( string $rate_id ): string {
        if ( '0' !== $rate_id && class_exists( '\WC_Tax' ) ) {
            $label = \WC_Tax::get_rate_label( $rate_id );
            if ( '' !== (string) $label ) {
                return (string) $label;
            }
        }
        return __( 'No tax', 'codela-commerce-toolkit' );
    }

    private function get_tax_rate_percent( string $rate_id ): string {
        if ( '0' !== $rate_id && class_exists( '\WC_Tax' ) ) {
            $rate = \WC_Tax::get_rate_percent( $rate_id );
            if ( '' !== (string) $rate ) {
                return $this->format_rate( (string) $rate );
            }
        }
        return '0';
    }

    private function format_rate( string $rate ): string {
        $rate = str_replace( [ '%', ' ' ], '', $rate );
        $rate = str_replace( ',', '.', $rate );
        $rate = preg_replace( '/[^0-9.\-]/', '', $rate );
        if ( '' === $rate || '-' === $rate ) {
            return '0';
        }
        return rtrim( rtrim( number_format( (float) $rate, 2, '.', '' ), '0' ), '.' );
    }

    private function parse_report_date( string $value, bool $end_of_day ): int {
        $timezone = wp_timezone();
        $value    = trim( $value );

        if ( '' === $value ) {
            $date = new \DateTimeImmutable( 'now', $timezone );
            $date = $end_of_day ? $date : $date->modify( '-30 days' );
            $date = $end_of_day ? $date->setTime( 23, 59, 59 ) : $date->setTime( 0, 0, 0 );
            return $date->getTimestamp();
        }

        $time    = $end_of_day ? '23:59:59' : '00:00:00';
        $formats = [ '!Y-m-d H:i:s', '!d.m.Y H:i:s', '!d/m/Y H:i:s' ];

        foreach ( $formats as $format ) {
            $date   = \DateTimeImmutable::createFromFormat( $format, $value . ' ' . $time, $timezone );
            $errors = \DateTimeImmutable::getLastErrors();
            $valid  = false === $errors || ( empty( $errors['warning_count'] ) && empty( $errors['error_count'] ) );
            if ( $date instanceof \DateTimeImmutable && $valid ) {
                return $date->getTimestamp();
            }
        }

        return 0;
    }

    private function normalize_statuses( $statuses ): array {
        $clean = [];
        foreach ( (array) $statuses as $status ) {
            $status = $this->normalize_status( (string) $status );
            if ( '' !== $status ) {
                $clean[] = $status;
            }
        }

        return ! empty( $clean ) ? array_values( array_unique( $clean ) ) : [ 'wc-processing', 'wc-completed' ];
    }

    private function normalize_status( string $status ): string {
        if ( function_exists( 'codela_normalize_wc_order_status_slug' ) ) {
            $status = codela_normalize_wc_order_status_slug( $status );
        } else {
            $status = sanitize_key( $status );
            $status = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
            $status = 'kargoda' === $status ? 'shipped' : $status;
        }

        if ( '' === $status ) {
            return '';
        }

        return 'wc-' . $status;
    }

    private function fmt( float $n ) : string {
        return number_format( $n, 2, ',', '.' );
    }
}
