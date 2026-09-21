<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CanvasLogRepository {

    public static function get_logs( string $option_name ): array {
        $logs = get_option( $option_name, [] );
        if ( is_string( $logs ) && $logs !== '' ) {
            $decoded = json_decode( $logs, true );
            $logs    = is_array( $decoded ) ? $decoded : [];
        }

        return is_array( $logs ) ? array_values( $logs ) : [];
    }

    public static function save_logs( string $option_name, array $logs ): void {
        update_option( $option_name, wp_json_encode( array_values( $logs ) ), false );
    }

    public static function append_log( string $option_name, array $entry, int $max_logs ): void {
        $logs   = self::get_logs( $option_name );
        $logs[] = $entry;
        $logs   = array_slice( $logs, -absint( $max_logs ) );
        self::save_logs( $option_name, $logs );
    }
}
