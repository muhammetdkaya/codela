<?php
/** Public business identity; never derive it from private billing or admin records. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function codela_public_contact_phone( $value ): string {
    if ( ! is_string( $value ) ) { return ''; }
    $value = preg_replace( '/[\s().-]+/', '', trim( $value ) );
    return preg_match( '/^\+[1-9][0-9]{7,14}$/D', $value ) ? $value : '';
}
function codela_public_contact_defaults(): array {
    if ( 'codela.dev' !== strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ) { return []; }
    return [ 'phone' => '+905324026953', 'whatsapp' => '+905324026953',
        'email' => 'info@codela.dev', 'street' => '',
        'district' => 'Başakşehir', 'region' => 'İstanbul', 'country' => 'TR',
        'area_lat' => '41.08489433856382', 'area_lon' => '28.81107501137467' ];
}
function codela_public_contact_clean( $value ): array {
    $value = is_array( $value ) ? $value : [];
    $out = [];
    foreach ( [ 'phone', 'whatsapp' ] as $key ) { $out[ $key ] = codela_public_contact_phone( $value[ $key ] ?? '' ); }
    $out['email'] = sanitize_email( $value['email'] ?? '' );
    foreach ( [ 'street', 'district', 'region', 'country' ] as $key ) {
        $out[ $key ] = sanitize_text_field( is_string( $value[ $key ] ?? null ) ? $value[ $key ] : '' );
    }
    $out['country'] = preg_match( '/^[A-Z]{2}$/D', strtoupper( $out['country'] ) ) ? strtoupper( $out['country'] ) : '';
    foreach ( [ 'area_lat' => 85, 'area_lon' => 180 ] as $key => $limit ) {
        $raw = $value[ $key ] ?? '';
        $out[ $key ] = is_numeric( $raw ) && abs( (float) $raw ) <= $limit ? (string) (float) $raw : '';
    }
    return $out;
}
function codela_public_contact(): array {
    $saved = get_option( 'codela_public_contact', null );
    $contact = codela_public_contact_clean( is_array( $saved ) ? $saved : codela_public_contact_defaults() );
    // Replace only Codela's previously supplied street-center pair, not a
    // custom office coordinate or another installation's business identity.
    if ( 'codela.dev' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) )
        && $contact['area_lat'] === '41.098034' && $contact['area_lon'] === '28.812259' ) {
        $defaults = codela_public_contact_defaults();
        $contact['area_lat'] = $defaults['area_lat'];
        $contact['area_lon'] = $defaults['area_lon'];
    }
    return $contact;
}
add_action( 'admin_init', static function() {
    register_setting( 'general', 'codela_public_contact', [ 'type' => 'array', 'sanitize_callback' => 'codela_public_contact_clean' ] );
    add_settings_section( 'codela_public_contact', 'Codela — İletişim', static function() {
        echo '<p>Yalnızca herkese açık işletme bilgileri. Konum haritada gösterilir; sokak ve kapı numarası ziyaretçilere veya arama motorlarına aktarılmaz.</p>';
    }, 'general' );
    foreach ( [ 'phone' => 'Telefon (+ülke kodu)', 'whatsapp' => 'WhatsApp (+ülke kodu)', 'email' => 'E-posta',
        'street' => 'Mahalle, cadde ve kapı numarası', 'district' => 'İlçe', 'region' => 'İl', 'country' => 'Ülke kodu',
        'area_lat' => 'Harita merkez enlemi', 'area_lon' => 'Harita merkez boylamı' ] as $key => $label ) {
        add_settings_field( 'codela_public_' . $key, $label, static function() use ( $key ) {
            $value = codela_public_contact();
            echo '<input class="regular-text" id="codela-public-' . esc_attr( $key ) . '" name="codela_public_contact[' . esc_attr( $key ) . ']" value="' . esc_attr( $value[ $key ] ) . '">';
        }, 'general', 'codela_public_contact', [ 'label_for' => 'codela-public-' . $key ] );
    }
} );
