<?php
namespace Codela\Modules\CustomerAcquisition;
defined( 'ABSPATH' ) || exit;

/** Service targeting is independent of provider and never asserts an unverified need. */
final class Targets {
    public static function catalog(): array {
        return [
            'commerce' => [ 'label' => 'E-Ticaret' ],
            'web' => [ 'label' => 'Web Tasarım' ],
            'support' => [ 'label' => 'Bakım ve Geliştirme' ],
            'software' => [ 'label' => 'Özel Yazılım' ],
        ];
    }

    public static function label( string $key ): string {
        return self::catalog()[$key]['label'] ?? 'Genel / eski kayıt';
    }

    /** Explicit exclusions from the agency's target market, not a size estimate. */
    public static function excluded_domain( string $domain ): bool {
        $domain = strtolower( rtrim( $domain, '.' ) );
        foreach ( [ 'metro-tr.com', 'occasion.com.tr' ] as $excluded ) {
            if ( $domain === $excluded || str_ends_with( $domain, '.' . $excluded ) ) { return true; }
        }
        return false;
    }

}
