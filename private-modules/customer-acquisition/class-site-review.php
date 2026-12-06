<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

final class SiteReview {
    public static function url( string $raw ): string {
        $url = esc_url_raw( trim( $raw ), [ 'https' ] );
        $p = wp_parse_url( $url );
        if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['port'] ) || isset( $p['fragment'] ) || filter_var( $p['host'], FILTER_VALIDATE_IP ) || ! wp_http_validate_url( $url ) ) { return ''; }
        return $url;
    }

    public static function host( string $url ): string {
        return preg_replace( '/^www\./', '', strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ) );
    }

    public static function corporate_email( string $email, string $website ): bool {
        if ( ! is_email( $email ) || strlen( $email ) > 190 || ! self::url( $website ) ) { return false; }
        $parts = explode( '@', strtolower( $email ) );
        if ( 2 !== count( $parts ) || self::host( $website ) !== $parts[1] ) { return false; }
        if ( in_array( $parts[1], [ 'gmail.com', 'outlook.com', 'hotmail.com', 'yahoo.com', 'icloud.com', 'yandex.com', 'proton.me', 'example.com' ], true ) ) { return false; }
        return in_array( $parts[0], [ 'info', 'iletisim', 'contact', 'kurumsal', 'bilgi', 'office', 'hello', 'merhaba' ], true );
    }

}
