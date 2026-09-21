<?php
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TaskPrioritizer {

    public static function sort( array $tasks ): array {
        $indexed = [];

        foreach ( array_values( $tasks ) as $index => $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $indexed[] = [
                'score' => self::score( $task ),
                'index' => $index,
                'task'  => $task,
            ];
        }

        usort(
            $indexed,
            static function ( array $a, array $b ): int {
                if ( $a['score'] === $b['score'] ) {
                    return $a['index'] <=> $b['index'];
                }

                return $b['score'] <=> $a['score'];
            }
        );

        return array_values(
            array_map(
                static function ( array $row ): array {
                    return $row['task'];
                },
                $indexed
            )
        );
    }

    private static function score( array $task ): int {
        $module   = sanitize_key( (string) ( $task['module'] ?? '' ) );
        $severity = sanitize_key( (string) ( $task['severity'] ?? '' ) );
        $category = sanitize_key( (string) ( $task['category'] ?? '' ) );
        $title    = strtolower( (string) ( $task['title'] ?? '' ) );
        $desc     = strtolower( (string) ( $task['desc'] ?? '' ) );
        $color    = strtolower( (string) ( $task['color'] ?? '' ) );
        $score    = 10;

        if ( 'critical' === $severity ) {
            $score += 95;
        } elseif ( 'warning' === $severity ) {
            $score += 60;
        } elseif ( 'info' === $severity ) {
            $score += 20;
        }

        if ( false !== strpos( $color, '--cdl-red' ) || false !== strpos( $color, 'red' ) || false !== strpos( $color, 'danger' ) ) {
            $score += 80;
        } elseif ( false !== strpos( $color, '--cdl-orange' ) || false !== strpos( $color, 'orange' ) || false !== strpos( $color, 'warning' ) ) {
            $score += 55;
        } elseif ( false !== strpos( $color, '--cdl-blue' ) || false !== strpos( $color, 'blue' ) ) {
            $score += 25;
        }

        $module_weights = [
            'webhooks'         => 30,
            'notifications'    => 28,
            'fraud'            => 26,
            'helpdesk'         => 24,
            'quote-pdf'        => 20,
            'eft-notify'       => 18,
            'payment-reminder' => 16,
            'cart-recovery'    => 14,
            'cargo-tracking'   => 8,
            'delay-monitor'    => 8,
        ];

        $category_weights = [
            'delivery'    => 24,
            'risk'        => 22,
            'finance'     => 18,
            'support'     => 16,
            'operations'  => 12,
            'fulfillment' => 8,
        ];

        $score += (int) ( $module_weights[ $module ] ?? 0 );
        $score += (int) ( $category_weights[ $category ] ?? 0 );

        foreach ( [ 'failed', 'review', 'risk', 'critical', '500', 'error' ] as $needle ) {
            if ( false !== strpos( $title, $needle ) || false !== strpos( $desc, $needle ) ) {
                $score += 20;
                break;
            }
        }

        foreach ( [ 'waiting', 'review', 'filtered' ] as $needle ) {
            if ( false !== strpos( $title, $needle ) || false !== strpos( $desc, $needle ) ) {
                $score += 8;
                break;
            }
        }

        return $score;
    }
}
