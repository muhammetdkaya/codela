<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HelpdeskAdvisoryProvider {

    public static function get_tasks( int $limit = 20 ): array {
        if ( ! Brain::can_use_manage_module( 'helpdesk' ) ) {
            return [];
        }

        $ticket_ids = self::get_active_ticket_ids();
        if ( empty( $ticket_ids ) ) {
            return [];
        }

        update_postmeta_cache( $ticket_ids );

        $groups = [];
        foreach ( $ticket_ids as $ticket_id ) {
            $ticket = self::get_ticket_data( (int) $ticket_id );
            if ( empty( $ticket ) ) {
                continue;
            }

            if ( self::is_customer_waiting_status( (string) ( $ticket['status'] ?? '' ) ) && (int) ( $ticket['age_hours'] ?? 0 ) < self::stale_hours_for_ticket( $ticket ) ) {
                continue;
            }

            $root_cause = self::normalize_group_root_cause( self::get_root_cause( $ticket ) );
            if ( ! isset( $groups[ $root_cause ] ) ) {
                $groups[ $root_cause ] = self::empty_group( $root_cause );
            }

            self::add_ticket_to_group( $groups[ $root_cause ], $ticket );
        }

        uasort(
            $groups,
            static function ( array $a, array $b ): int {
                return (int) ( $b['priority'] ?? 0 ) <=> (int) ( $a['priority'] ?? 0 );
            }
        );

        $tasks = [];
        foreach ( $groups as $group ) {
            $task = self::build_task( $group );
            if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
                continue;
            }

            $tasks[] = $task;
            if ( count( $tasks ) >= $limit ) {
                break;
            }
        }

        return $tasks;
    }

    private static function get_active_ticket_ids(): array {
        $query = new \WP_Query(
            [
                'post_type'              => 'codela_ticket',
                'post_status'            => 'publish',
                'posts_per_page'         => 100,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'orderby'                => 'meta_value_num',
                'meta_key'               => '_ticket_last_update',
                'order'                  => 'DESC',
                'meta_query'             => [
                    [
                        'key'     => '_ticket_status',
                        'value'   => self::active_statuses(),
                        'compare' => 'IN',
                    ],
                ],
            ]
        );

        return array_map( 'absint', (array) $query->posts );
    }

    private static function get_ticket_data( int $ticket_id ): array {
        $post = get_post( $ticket_id );
        if ( ! $post || 'codela_ticket' !== $post->post_type ) {
            return [];
        }

        $status      = sanitize_key( (string) get_post_meta( $ticket_id, '_ticket_status', true ) );
        $priority    = sanitize_key( (string) get_post_meta( $ticket_id, '_ticket_priority', true ) );
        $type        = sanitize_key( (string) get_post_meta( $ticket_id, '_ticket_type', true ) );
        $order_id    = absint( get_post_meta( $ticket_id, '_ticket_order_id', true ) );
        $last_update = absint( get_post_meta( $ticket_id, '_ticket_last_update', true ) );

        if ( '' === $status ) {
            $status = 'open';
        }

        if ( '' === $priority ) {
            $priority = 'normal';
        }

        if ( '' === $type ) {
            $type = 'support';
        }

        if ( $last_update <= 0 ) {
            $last_update = (int) get_post_time( 'U', true, $ticket_id );
        }

        return [
            'id'          => $ticket_id,
            'title'       => get_the_title( $ticket_id ),
            'status'      => $status,
            'priority'    => $priority,
            'type'        => $type,
            'order_id'    => $order_id,
            'last_update' => $last_update,
            'age_hours'   => self::get_age_hours( $last_update ),
        ];
    }

    private static function empty_group( string $root_cause ): array {
        $advice = self::get_advice( $root_cause );

        return [
            'root_cause'       => $root_cause,
            'tickets'          => [],
            'count'            => 0,
            'high_count'       => 0,
            'stale_count'      => 0,
            'customer_count'   => 0,
            'team_count'       => 0,
            'last_ts'          => 0,
            'oldest_age_hours' => 0,
            'status_counts'    => [],
            'type_counts'      => [],
            'priority'         => (int) ( $advice['priority'] ?? 50 ),
        ];
    }

    private static function add_ticket_to_group( array &$group, array $ticket ): void {
        $status   = sanitize_key( (string) ( $ticket['status'] ?? '' ) );
        $type     = sanitize_key( (string) ( $ticket['type'] ?? '' ) );
        $priority = sanitize_key( (string) ( $ticket['priority'] ?? '' ) );
        $age      = (int) ( $ticket['age_hours'] ?? 0 );

        $group['tickets'][] = $ticket;
        $group['count']++;
        $group['last_ts']          = max( (int) $group['last_ts'], (int) ( $ticket['last_update'] ?? 0 ) );
        $group['oldest_age_hours'] = max( (int) $group['oldest_age_hours'], $age );

        if ( 'high' === $priority ) {
            $group['high_count']++;
            $group['priority'] += 12;
        }

        if ( $age >= self::stale_hours_for_ticket( $ticket ) ) {
            $group['stale_count']++;
            $group['priority'] += 10;
        }

        if ( self::is_customer_waiting_status( $status ) ) {
            $group['customer_count']++;
        } else {
            $group['team_count']++;
        }

        if ( '' !== $status ) {
            $group['status_counts'][ $status ] = (int) ( $group['status_counts'][ $status ] ?? 0 ) + 1;
        }

        if ( '' !== $type ) {
            $group['type_counts'][ $type ] = (int) ( $group['type_counts'][ $type ] ?? 0 ) + 1;
        }
    }

    private static function build_task( array $group ): array {
        $root_cause = sanitize_key( (string) ( $group['root_cause'] ?? 'team_reply_needed' ) );
        $advice     = self::get_advice( $root_cause );
        $count      = max( 1, (int) ( $group['count'] ?? 0 ) );
        $ticket     = self::get_representative_ticket( $group );
        $ticket_id  = absint( $ticket['id'] ?? 0 );
        $status     = self::get_dominant_key( (array) ( $group['status_counts'] ?? [] ) );
        $type       = self::get_dominant_key( (array) ( $group['type_counts'] ?? [] ) );
        $key        = sanitize_key( 'brain_helpdesk_' . $root_cause . '_' . $status . '_' . $type );
        $list_url   = self::get_manage_url( self::get_status_filter( $status ) );
        $ticket_url = $ticket_id > 0 ? self::get_ticket_url( $ticket_id, self::get_status_filter( $status ) ) : $list_url;
        $severity   = self::get_severity( $root_cause, $group );
        $children   = self::build_child_tasks( $group, $advice, $list_url, $key );

        return [
            'id'           => $key,
            'module'       => 'helpdesk',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => sprintf(
                /* translators: 1: helpdesk diagnosis title, 2: ticket count. */
                __( '%1$s: %2$d ticket(s)', 'codela-commerce-toolkit' ),
                $advice['title'],
                $count
            ),
            'desc'         => self::format_description( $group, $advice ),
            'time'         => self::format_time( absint( $group['last_ts'] ?? 0 ) ),
            'last_seen_ts' => absint( $group['last_ts'] ?? 0 ),
            'color'        => 'critical' === $severity ? 'var(--cdl-red)' : 'var(--cdl-orange)',
            'icon'         => $advice['icon'],
            'reason'       => self::format_reason( $group, $advice ),
            'impact'       => self::format_impact( $group ),
            'suggestion'   => $advice['suggestion'],
            'confidence'   => self::get_confidence( $group ),
            'source'       => __( 'Helpdesk tickets', 'codela-commerce-toolkit' ),
            'severity'     => $severity,
            'category'     => 'support',
            'root_cause'   => $root_cause,
            'metrics'      => [
                'count'            => $count,
                'high_count'       => (int) ( $group['high_count'] ?? 0 ),
                'stale_count'      => (int) ( $group['stale_count'] ?? 0 ),
                'team_count'       => (int) ( $group['team_count'] ?? 0 ),
                'customer_count'   => (int) ( $group['customer_count'] ?? 0 ),
                'oldest_age_hours' => (int) ( $group['oldest_age_hours'] ?? 0 ),
                'last_seen_ts'     => absint( $group['last_ts'] ?? 0 ),
            ],
            'actions'      => [
                [
                    'type'    => 'primary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $ticket_url ) ],
                    'label'   => __( 'Open Ticket', 'codela-commerce-toolkit' ),
                    'icon'    => 'external-link',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $list_url ) ],
                    'label'   => __( 'View List', 'codela-commerce-toolkit' ),
                    'icon'    => 'list',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'resolve_log_item',
                    'payload' => [
                        'module'    => 'helpdesk',
                        'object_id' => $ticket_id,
                        'task_key'  => $key,
                        'title'     => $advice['title'],
                        'admin_url' => esc_url_raw( $list_url ),
                    ],
                    'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                    'icon'    => 'check',
                ],
            ],
            'children'     => $children,
        ];
    }

    private static function build_child_tasks( array $group, array $advice, string $list_url, string $parent_key ): array {
        $tickets = is_array( $group['tickets'] ?? null ) ? $group['tickets'] : [];
        $children = [];

        usort(
            $tickets,
            static function ( array $a, array $b ): int {
                return absint( $b['last_update'] ?? 0 ) <=> absint( $a['last_update'] ?? 0 );
            }
        );

        foreach ( array_slice( $tickets, 0, 20 ) as $ticket ) {
            if ( ! is_array( $ticket ) ) {
                continue;
            }

            $ticket_id = absint( $ticket['id'] ?? 0 );
            if ( $ticket_id <= 0 ) {
                continue;
            }

            $status = sanitize_key( (string) ( $ticket['status'] ?? '' ) );
            $type = sanitize_key( (string) ( $ticket['type'] ?? '' ) );
            $priority = sanitize_key( (string) ( $ticket['priority'] ?? '' ) );
            $status_filter = self::get_status_filter( $status );
            $ticket_url = self::get_ticket_url( $ticket_id, $status_filter );
            $task_key = sanitize_key( $parent_key . '_' . $ticket_id );
            $child_severity = 'high' === $priority && self::get_age_minutes( absint( $ticket['last_update'] ?? 0 ) ) >= 60
                ? 'critical'
                : 'warning';
            $title = sprintf(
                /* translators: 1: ticket id, 2: ticket status. */
                __( '#%1$d Ticket %2$s', 'codela-commerce-toolkit' ),
                $ticket_id,
                self::get_status_label( $status )
            );

            $desc_parts = array_filter(
                [
                    sprintf(
                        /* translators: %s: ticket type. */
                        __( 'Type: %s', 'codela-commerce-toolkit' ),
                        self::get_type_label( $type )
                    ),
                    'high' === $priority ? __( 'High priority', 'codela-commerce-toolkit' ) : '',
                    self::format_open_duration( absint( $ticket['last_update'] ?? 0 ) ),
                ]
            );

            $children[] = [
                'id'           => $task_key,
                'module'       => 'helpdesk',
                'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
                'title'        => $title,
                'desc'         => self::join_sentences( $desc_parts ),
                'time'         => self::format_time( absint( $ticket['last_update'] ?? 0 ) ),
                'last_seen_ts' => absint( $ticket['last_update'] ?? 0 ),
                'color'        => 'critical' === $child_severity ? 'var(--cdl-red)' : 'var(--cdl-orange)',
                'icon'         => (string) ( $advice['icon'] ?? 'inbox' ),
                'reason'       => (string) ( $advice['desc'] ?? '' ),
                'impact'       => self::format_impact( [ 'count' => 1, 'team_count' => self::is_customer_waiting_status( $status ) ? 0 : 1 ] ),
                'suggestion'   => (string) ( $advice['suggestion'] ?? '' ),
                'confidence'   => 0.78,
                'source'       => __( 'Helpdesk tickets', 'codela-commerce-toolkit' ),
                'severity'     => $child_severity,
                'category'     => 'support',
                'root_cause'   => sanitize_key( (string) ( $group['root_cause'] ?? 'team_reply_needed' ) ),
                'metrics'      => [
                    'status'       => $status,
                    'ticket_id'    => $ticket_id,
                    'last_seen_ts' => absint( $ticket['last_update'] ?? 0 ),
                ],
                'actions'      => [
                    [
                        'type'    => 'primary',
                        'action'  => 'open_url',
                        'payload' => [ 'url' => esc_url_raw( $ticket_url ) ],
                        'label'   => __( 'Open Ticket', 'codela-commerce-toolkit' ),
                        'icon'    => 'external-link',
                    ],
                    [
                        'type'    => 'secondary',
                        'action'  => 'open_url',
                        'payload' => [ 'url' => esc_url_raw( $list_url ) ],
                        'label'   => __( 'View List', 'codela-commerce-toolkit' ),
                        'icon'    => 'list',
                    ],
                    [
                        'type'    => 'secondary',
                        'action'  => 'resolve_log_item',
                        'payload' => [
                            'module'    => 'helpdesk',
                            'object_id' => $ticket_id,
                            'task_key'  => $task_key,
                            'title'     => $title,
                            'admin_url' => esc_url_raw( $list_url ),
                        ],
                        'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                        'icon'    => 'check',
                    ],
                ],
            ];
        }

        return $children;
    }

    private static function get_root_cause( array $ticket ): string {
        $priority = sanitize_key( (string) ( $ticket['priority'] ?? '' ) );
        $status   = sanitize_key( (string) ( $ticket['status'] ?? '' ) );
        $age      = (int) ( $ticket['age_hours'] ?? 0 );

        if ( 'high' === $priority && self::get_age_minutes( absint( $ticket['last_update'] ?? 0 ) ) >= 60 ) {
            return 'high_priority_ticket';
        }

        if ( $age >= self::stale_hours_for_ticket( $ticket ) ) {
            return self::is_customer_waiting_status( $status ) ? 'stale_customer_followup' : 'stale_team_reply';
        }

        return self::is_customer_waiting_status( $status ) ? 'customer_followup_pending' : 'team_reply_needed';
    }

    private static function normalize_group_root_cause( string $root_cause ): string {
        if ( in_array( $root_cause, [ 'stale_team_reply', 'team_reply_needed' ], true ) ) {
            return 'team_reply_needed';
        }

        if ( in_array( $root_cause, [ 'stale_customer_followup', 'customer_followup_pending' ], true ) ) {
            return 'customer_followup_pending';
        }

        return sanitize_key( $root_cause );
    }

    private static function get_advice( string $root_cause ): array {
        $map = [
            'high_priority_ticket' => [
                'title'      => __( 'High-priority support request is waiting', 'codela-commerce-toolkit' ),
                'desc'       => __( 'High-priority support requests need review.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Open the oldest high-priority request, clarify its status, and send a short interim reply if needed.', 'codela-commerce-toolkit' ),
                'icon'       => 'alert-triangle',
                'priority'   => 95,
            ],
            'stale_team_reply' => [
                'title'      => __( 'Some requests are overdue for a team reply', 'codela-commerce-toolkit' ),
                'desc'       => __( 'Some open support requests have been waiting too long for a team response.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Reply to the oldest pending requests first or move them into review.', 'codela-commerce-toolkit' ),
                'icon'       => 'clock',
                'priority'   => 88,
            ],
            'stale_customer_followup' => [
                'title'      => __( 'Some requests are waiting on customer follow-up', 'codela-commerce-toolkit' ),
                'desc'       => __( 'A reply was sent to the customer, but the request still appears to be open for too long.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Check the request details, send a reminder if needed, or close it if the issue is resolved.', 'codela-commerce-toolkit' ),
                'icon'       => 'hourglass',
                'priority'   => 72,
            ],
            'customer_followup_pending' => [
                'title'      => __( 'Requests are waiting on customer action', 'codela-commerce-toolkit' ),
                'desc'       => __( 'Answered or approved requests are waiting for the customer\'s next step.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Keep these requests on watch and close the ones that no longer need follow-up.', 'codela-commerce-toolkit' ),
                'icon'       => 'message-circle',
                'priority'   => 55,
            ],
            'team_reply_needed' => [
                'title'      => __( 'Support requests need a team response', 'codela-commerce-toolkit' ),
                'desc'       => __( 'Open or in-review requests should be handled by the team.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Open the request details, reply to the customer, or move the request to the correct status.', 'codela-commerce-toolkit' ),
                'icon'       => 'inbox',
                'priority'   => 65,
            ],
        ];

        return $map[ $root_cause ] ?? $map['team_reply_needed'];
    }
    private static function format_description( array $group, array $advice ): string {
        $parts   = [];
        $count   = (int) ( $group['count'] ?? 0 );
        $oldest  = (int) ( $group['oldest_age_hours'] ?? 0 );
        $high    = (int) ( $group['high_count'] ?? 0 );
        $stale   = (int) ( $group['stale_count'] ?? 0 );
        $summary = [];

        if ( $count > 0 ) {
            $summary[] = sprintf( _n( '%d active', '%d active', $count, 'codela-commerce-toolkit' ), $count );
        }

        if ( $high > 0 ) {
            $summary[] = sprintf( _n( '%d high priority', '%d high priority', $high, 'codela-commerce-toolkit' ), $high );
        }

        if ( $stale > 0 ) {
            $summary[] = sprintf( _n( '%d overdue', '%d overdue', $stale, 'codela-commerce-toolkit' ), $stale );
        }

        if ( $oldest > 0 ) {
            $summary[] = sprintf( __( 'oldest about %d hour(s)', 'codela-commerce-toolkit' ), $oldest );
        }

        if ( ! empty( $summary ) ) {
            $parts[] = implode( ', ', $summary );
        }

        return self::join_sentences( $parts );
    }
    private static function format_reason( array $group, array $advice ): string {
        $status = self::get_dominant_key( (array) ( $group['status_counts'] ?? [] ) );
        $type   = self::get_dominant_key( (array) ( $group['type_counts'] ?? [] ) );

        return sprintf(
            __( '%1$s Dominant status: %2$s. Dominant type: %3$s.', 'codela-commerce-toolkit' ),
            (string) $advice['desc'],
            self::get_status_label( $status ),
            self::get_type_label( $type )
        );
    }
    private static function format_impact( array $group ): string {
        $count = (int) ( $group['count'] ?? 0 );
        $team  = (int) ( $group['team_count'] ?? 0 );

        if ( $team > 0 ) {
            return sprintf(
                __( '%1$d/%2$d request(s) are waiting for a team response; customer satisfaction may drop if the reply is delayed.', 'codela-commerce-toolkit' ),
                $team,
                max( 1, $count )
            );
        }

        return __( 'Open customer-side actions may keep the support flow and closure reporting inflated.', 'codela-commerce-toolkit' );
    }
    private static function get_representative_ticket( array $group ): array {
        $tickets = (array) ( $group['tickets'] ?? [] );
        usort(
            $tickets,
            static function ( array $a, array $b ): int {
                $a_score = ( 'high' === (string) ( $a['priority'] ?? '' ) ? 1000 : 0 ) + (int) ( $a['age_hours'] ?? 0 );
                $b_score = ( 'high' === (string) ( $b['priority'] ?? '' ) ? 1000 : 0 ) + (int) ( $b['age_hours'] ?? 0 );
                return $b_score <=> $a_score;
            }
        );

        return is_array( $tickets[0] ?? null ) ? $tickets[0] : [];
    }

    private static function get_severity( string $root_cause, array $group ): string {
        if ( ( 'high_priority_ticket' === $root_cause && (int) ( $group['oldest_age_hours'] ?? 0 ) >= 1 ) || (int) ( $group['stale_count'] ?? 0 ) >= 3 || (int) ( $group['oldest_age_hours'] ?? 0 ) >= 48 ) {
            return 'critical';
        }

        return 'warning';
    }

    private static function get_confidence( array $group ): float {
        $count = (int) ( $group['count'] ?? 0 );
        if ( $count >= 5 ) {
            return 0.92;
        }

        if ( $count >= 2 ) {
            return 0.84;
        }

        return 0.74;
    }

    private static function get_age_hours( int $timestamp ): int {
        if ( $timestamp <= 0 ) {
            return 0;
        }

        return max( 0, (int) floor( ( time() - $timestamp ) / HOUR_IN_SECONDS ) );
    }

    private static function get_age_minutes( int $timestamp ): int {
        if ( $timestamp <= 0 ) {
            return 0;
        }

        return max( 0, (int) floor( ( time() - $timestamp ) / MINUTE_IN_SECONDS ) );
    }

    private static function format_open_duration( int $timestamp ): string {
        $minutes = self::get_age_minutes( $timestamp );

        if ( $minutes < 5 ) {
            return __( 'Opened just now', 'codela-commerce-toolkit' );
        }

        if ( $minutes < 60 ) {
            return sprintf(
                /* translators: %d: age in minutes. */
                _n( '%d minute open', '%d minutes open', $minutes, 'codela-commerce-toolkit' ),
                $minutes
            );
        }

        $hours = max( 1, (int) floor( $minutes / 60 ) );

        return sprintf(
            /* translators: %d: age in hours. */
            _n( '%d hour open', '%d hours open', $hours, 'codela-commerce-toolkit' ),
            $hours
        );
    }

    private static function join_sentences( array $parts ): string {
        $sentences = [];
        foreach ( $parts as $part ) {
            $part = trim( (string) $part );
            if ( '' === $part ) {
                continue;
            }

            $sentences[] = rtrim( $part, ". \t\n\r\0\x0B" );
        }

        return empty( $sentences ) ? '' : implode( '. ', $sentences ) . '.';
    }

    private static function stale_hours_for_ticket( array $ticket ): int {
        return 'high' === sanitize_key( (string) ( $ticket['priority'] ?? '' ) ) ? 4 : 24;
    }

    private static function is_customer_waiting_status( string $status ): bool {
        return in_array( sanitize_key( $status ), [ 'answered', 'approved', 'awaiting-customer-action' ], true );
    }

    private static function active_statuses(): array {
        return [ 'open', 'answered', 'in-review', 'approved', 'awaiting-customer-action' ];
    }

    private static function get_status_filter( string $status ): string {
        if ( 'answered' === $status ) {
            return 'answered';
        }

        return self::is_customer_waiting_status( $status ) ? 'open' : 'open';
    }

    private static function get_dominant_key( array $counts ): string {
        if ( empty( $counts ) ) {
            return '';
        }

        arsort( $counts );
        return sanitize_key( (string) key( $counts ) );
    }

    private static function get_status_label( string $status ): string {
        $labels = [
            'open'                     => __( 'Open', 'codela-commerce-toolkit' ),
            'answered'                 => __( 'Answered', 'codela-commerce-toolkit' ),
            'in-review'                => __( 'In Review', 'codela-commerce-toolkit' ),
            'approved'                 => __( 'Approved', 'codela-commerce-toolkit' ),
            'awaiting-customer-action' => __( 'Waiting for Customer Reply', 'codela-commerce-toolkit' ),
        ];

        return $labels[ $status ] ?? __( 'Unknown', 'codela-commerce-toolkit' );
    }
    private static function get_type_label( string $type ): string {
        $labels = [
            'support'  => __( 'Support', 'codela-commerce-toolkit' ),
            'return'   => __( 'Return', 'codela-commerce-toolkit' ),
            'exchange' => __( 'Exchange', 'codela-commerce-toolkit' ),
        ];

        return $labels[ $type ] ?? __( 'Support', 'codela-commerce-toolkit' );
    }
    private static function format_time( int $timestamp ): string {
        if ( $timestamp <= 0 ) {
            return '';
        }

        return function_exists( 'codela_get_brain_time_label' )
            ? codela_get_brain_time_label( gmdate( 'Y-m-d H:i:s', $timestamp ) )
            : human_time_diff( $timestamp, time() );
    }

    private static function get_manage_url( string $status = 'open' ): string {
        return \codela_get_brain_tab_url( 'helpdesk', [ 'status' => sanitize_key( $status ) ] );
    }

    private static function get_ticket_url( int $ticket_id, string $status = 'open' ): string {
        return add_query_arg(
            [
                'ticket_id' => $ticket_id,
            ],
            self::get_manage_url( $status )
        );
    }
}
