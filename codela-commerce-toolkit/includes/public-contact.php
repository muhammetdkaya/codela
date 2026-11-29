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
    $out['email'] = sanitize_email( is_string( $value['email'] ?? null ) ? $value['email'] : '' );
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
