<?php
/** Bounded, versioned section contract, independent of a particular theme. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function codela_sections_is_list( array $value ): bool { return [] === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ); }
function codela_sections_variants(): array {
    static $registry = null;
    if ( null !== $registry ) { return $registry; }
    $defaults = [ 'hero' => [ 'showcase' => 'Vitrin' ], 'categories' => [ 'grid' => 'Izgara' ], 'products' => [ 'grid' => 'Ürünler' ], 'promo' => [ 'split' => 'Metin + görsel' ], 'story' => [ 'image-left' => 'Görsel solda', 'image-right' => 'Görsel sağda' ], 'info' => [ 'grid' => 'Kartlar' ], 'contact' => [ 'grid' => 'İletişim bilgileri' ], 'agency-cards' => [ 'cardswap' => 'Kartlı Vitrin' ], 'agency-scroll' => [ 'scroll3d' => 'Minimal Karşılama' ], 'agency-studio' => [ 'studio' => 'Studio Karşılama' ], 'agency-bento' => [ 'bento' => 'Bento Hizmetler' ], 'agency-about' => [ 'compact' => 'Hakkımızda · Kısa' ], 'agency-contact-bento' => [ 'bento' => 'İletişim Bento' ], 'agency-project' => [ 'flow' => 'İki Adımlı Proje Başlat' ], 'agency-detail' => [ 'web' => 'Web Tasarım', 'commerce' => 'E-Ticaret', 'software' => 'Özel Yazılım', 'support' => 'Optimizasyon / Destek' ], 'agency-services' => [ 'carousel' => 'Hizmet Vitrini' ], 'agency-process' => [ 'steps' => 'Çalışma Süreci' ] ];
    $declared = apply_filters( 'codela_page_section_variants', $defaults );
    $registry = $defaults;
    foreach ( $defaults as $type => $fallback ) {
        $options = is_array( $declared[ $type ] ?? null ) ? $declared[ $type ] : [];
        $clean = [];
        foreach ( array_slice( $options, 0, 12, true ) as $key => $label ) {
            if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $key ) && is_string( $label ) && mb_strlen( $label ) <= 80 ) { $clean[ $key ] = sanitize_text_field( $label ); }
        }
        if ( $clean ) { $registry[ $type ] = $clean; }
    }
    return $registry;
}
function codela_sections_error( string $message ): WP_Error { return new WP_Error( 'codela_layout_invalid', $message, [ 'status' => 400 ] ); }
function codela_sections_text( $value, int $limit, bool $multiline = false ) {
    if ( ! is_string( $value ) || mb_strlen( $value ) > $limit ) { return codela_sections_error( 'Metin alanının türünü veya uzunluğunu kontrol edin.' ); }
    return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
}
function codela_sections_url( $value ) {
    if ( ! is_string( $value ) || strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\\\\]/', $value ) ) { return codela_sections_error( 'Geçersiz bağlantı.' ); }
    if ( '' === $value ) { return ''; }
    if ( 0 === strpos( $value, '/' ) && 0 !== strpos( $value, '//' ) ) { return esc_url_raw( $value ); }
    if ( ! preg_match( '~^https?://[^/]+~i', $value ) || ! wp_http_validate_url( $value ) ) { return codela_sections_error( 'HTTP(S) veya site içi bağlantı kullanın.' ); }
    return esc_url_raw( $value, [ 'http', 'https' ] );
}
/** Missing/deleted media and terms remain editable by ID; renderer fails closed for those items. */
function codela_sections_clean( string $type, $raw ) {
    $variants = codela_sections_variants();
    if ( ! isset( $variants[ $type ] ) || ! is_array( $raw ) || ( $raw && codela_sections_is_list( $raw ) ) ) { return codela_sections_error( 'Bölüm türü veya verisi geçersiz.' ); }
    if ( 1 !== ( $raw['schemaVersion'] ?? 1 ) ) { return codela_sections_error( 'Bu bölüm daha yeni bir Codela sürümü gerektiriyor. İçerik korunuyor.' ); }
    $data = [ 'schemaVersion' => 1, 'id' => $raw['id'] ?? '', 'enabled' => $raw['enabled'] ?? true, 'variant' => $raw['variant'] ?? array_key_first( $variants[ $type ] ) ];
    if ( ! is_string( $data['id'] ) || ! preg_match( '/^[a-zA-Z0-9-]{1,64}$/D', $data['id'] ) || ! is_bool( $data['enabled'] ) || ! is_string( $data['variant'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $data['variant'] ) || ( ( ! function_exists( 'current_theme_supports' ) || current_theme_supports( 'codela-page-sections' ) ) && ! isset( $variants[ $type ][ $data['variant'] ] ) ) ) { return codela_sections_error( 'Bölüm kimliği, görünürlüğü veya görünümü geçersiz.' ); }
    foreach ( [ 'title' => 100, 'description' => 300 ] as $key => $max ) {
        $data[ $key ] = codela_sections_text( $raw[ $key ] ?? '', $max, 'description' === $key );
        if ( is_wp_error( $data[ $key ] ) ) { return $data[ $key ]; }
    }
    // The About screen is one composite, editor-owned section. Extra copy
    // is validated by the same bounded text contract as all other sections.
    if ( 'agency-about' === $type ) {
        foreach ( [ 'approach_title' => 100, 'approach_description' => 300,
                    'contact_title' => 100, 'contact_description' => 300 ] as $key => $limit ) {
            $data[ $key ] = codela_sections_text( $raw[ $key ] ?? '', $limit, str_contains( $key, 'description' ) );
            if ( is_wp_error( $data[ $key ] ) ) { return $data[ $key ]; }
        }
    }
    if ( 'agency-project' === $type ) {
        $data['items'] = [];
        return $data;
    }
    if ( 'agency-contact-bento' === $type ) {
        foreach ( [ 'public_email' => 254, 'whatsapp_phone' => 30,
                    'studio_name' => 100, 'studio_hours' => 120, 'contact_phone' => 30, 'map_coordinates' => 80 ] as $key => $limit ) {
            $data[ $key ] = codela_sections_text( $raw[ $key ] ?? '', $limit );
            if ( is_wp_error( $data[ $key ] ) ) { return $data[ $key ]; }
        }
        if ( '' !== $data['public_email'] && ! is_email( $data['public_email'] ) ) {
            return codela_sections_error( 'Geçerli bir kamuya açık e-posta adresi girin.' );
        }
        if ( '' !== $data['contact_phone'] && ! preg_match( '/^\\+[1-9][0-9]{7,14}$/D', preg_replace( '/[\\s().-]+/', '', $data['contact_phone'] ) ) ) {
            return codela_sections_error( 'Telefon için ülke koduyla geçerli numara girin.' );
        }
        if ( '' !== $data['map_coordinates'] ) {
            $point = array_map( 'trim', explode( ',', $data['map_coordinates'] ) );
            if ( 2 !== count( $point ) || ! is_numeric( $point[0] ) || ! is_numeric( $point[1] ) || abs( (float) $point[0] ) > 85 || abs( (float) $point[1] ) > 180 ) {
                return codela_sections_error( 'Harita için geçerli enlem ve boylam girin.' );
            }
        }
        if ( '' !== $data['whatsapp_phone'] ) {
            $digits = preg_replace( '/\D+/', '', $data['whatsapp_phone'] );
            if ( ! preg_match( '/^\+?[0-9 ()-]{10,30}$/D', $data['whatsapp_phone'] )
                || strlen( $digits ) < 10 || strlen( $digits ) > 15 ) {
                return codela_sections_error( 'WhatsApp için geçerli uluslararası telefon numarası girin.' );
            }
        }
        $data['items'] = [];
        return $data;
    }
    if ( 'products' === $type ) {
        $data['source'] = $raw['source'] ?? 'new'; $data['limit'] = $raw['limit'] ?? 4; $data['category_id'] = $raw['category_id'] ?? 0; $data['show_all'] = $raw['show_all'] ?? true;
        if ( ! in_array( $data['source'], [ 'new', 'best_sellers' ], true ) || ! in_array( $data['limit'], [ 4, 8, 12 ], true ) || ! is_int( $data['category_id'] ) || $data['category_id'] < 0 || ! is_bool( $data['show_all'] ) ) { return codela_sections_error( 'Ürün filtresini ve ürün adedini kontrol edin.' ); }
        return $data;
    }
    if ( 'contact' === $type ) {
        foreach ( [ 'phone' => 40, 'email' => 254, 'address' => 500, 'hours' => 300 ] as $key => $max ) {
            $data[ $key ] = codela_sections_text( $raw[ $key ] ?? '', $max, in_array( $key, [ 'address', 'hours' ], true ) );
            if ( is_wp_error( $data[ $key ] ) ) { return $data[ $key ]; }
        }
        if ( $data['phone'] && ( ! preg_match( '/^\+?[0-9 ().-]+$/D', $data['phone'] ) || ! preg_match( '/[0-9]/', $data['phone'] ) ) ) { return codela_sections_error( 'Telefon için rakam, boşluk ve + ( ) - . kullanın.' ); }
        if ( $data['email'] && ! is_email( $data['email'] ) ) { return codela_sections_error( 'Geçerli bir e-posta adresi girin.' ); }
        $data['directions_url'] = codela_sections_url( $raw['directions_url'] ?? '' );
        return is_wp_error( $data['directions_url'] ) ? $data['directions_url'] : $data;
    }
    $items = $raw['items'] ?? []; $max = 'categories' === $type ? 12 : ( 'story' === $type ? 1 : ( in_array( $type, [ 'agency-services', 'agency-bento', 'agency-detail' ], true ) ? 4 : ( in_array( $type, [ 'agency-cards', 'agency-scroll', 'agency-process', 'agency-about' ], true ) ? 3 : 8 ) ) );
    if ( ! is_array( $items ) || ! codela_sections_is_list( $items ) || count( $items ) > $max ) { return codela_sections_error( 'Bu bölümün öğe sınırı aşıldı.' ); }
    $data['items'] = []; $ids = [];
    foreach ( $items as $item ) {
        if ( ! is_array( $item ) ) { return codela_sections_error( 'Öğe verisi geçersiz.' ); }
        $clean = [ 'id' => $item['id'] ?? '', 'enabled' => $item['enabled'] ?? true ];
        if ( ! is_string( $clean['id'] ) || ! preg_match( '/^[a-zA-Z0-9-]{1,64}$/D', $clean['id'] ) || isset( $ids[ $clean['id'] ] ) || ! is_bool( $clean['enabled'] ) ) { return codela_sections_error( 'Öğe kimliklerini kontrol edin.' ); }
        $ids[ $clean['id'] ] = true;
        if ( in_array( $type, [ 'story', 'info', 'agency-cards', 'agency-scroll', 'agency-services', 'agency-bento', 'agency-detail', 'agency-process', 'agency-about' ], true ) ) {
            foreach ( [ 'title' => 100, 'body' => 'story' === $type ? 2000 : 500 ] as $key => $max_length ) {
                $clean[ $key ] = codela_sections_text( $item[ $key ] ?? '', $max_length, 'body' === $key );
                if ( is_wp_error( $clean[ $key ] ) ) { return $clean[ $key ]; }
            }
            if ( 'info' === $type && ( isset( $item['button_label'] ) || isset( $item['button_url'] ) ) ) {
                $clean['button_label'] = codela_sections_text( $item['button_label'] ?? '', 40 );
                $clean['button_url'] = codela_sections_url( $item['button_url'] ?? '' );
                if ( is_wp_error( $clean['button_label'] ) ) { return $clean['button_label']; }
                if ( is_wp_error( $clean['button_url'] ) ) { return $clean['button_url']; }
            }
            if ( in_array( $type, [ 'info', 'agency-cards', 'agency-scroll', 'agency-services', 'agency-bento', 'agency-detail', 'agency-process', 'agency-about' ], true ) ) { $data['items'][] = $clean; continue; }
        }
        foreach ( [ 'image_id', 'mobile_image_id', 'term_id' ] as $key ) {
            $clean[ $key ] = $item[ $key ] ?? 0;
            if ( ! is_int( $clean[ $key ] ) || $clean[ $key ] < 0 ) { return codela_sections_error( 'Görsel veya kategori kimliği geçersiz.' ); }
            // Existing non-image attachments are rejected; deleted IDs are preserved for repair.
            if ( 'term_id' !== $key && $clean[ $key ] && get_post( $clean[ $key ] ) && ! wp_attachment_is_image( $clean[ $key ] ) ) { return codela_sections_error( 'Bir görsel dosyası seçin.' ); }
        }
        foreach ( [ 'title' => 100, 'subtitle' => 300, 'button_label' => 40 ] as $key => $max_length ) {
            $clean[ $key ] = codela_sections_text( $item[ $key ] ?? '', $max_length, 'subtitle' === $key );
            if ( is_wp_error( $clean[ $key ] ) ) { return $clean[ $key ]; }
        }
        $clean['button_url'] = codela_sections_url( $item['button_url'] ?? '' ); if ( is_wp_error( $clean['button_url'] ) ) { return $clean['button_url']; }
        foreach ( [ 'focal_x', 'focal_y' ] as $key ) { $clean[ $key ] = $item[ $key ] ?? 50; if ( ! is_numeric( $clean[ $key ] ) || $clean[ $key ] < 0 || $clean[ $key ] > 100 ) { return codela_sections_error( 'Görsel odak noktası 0–100 arasında olmalı.' ); } $clean[ $key ] = (float) $clean[ $key ]; }
        $data['items'][] = $clean;
    }
    return $data;
}
function codela_sections_validate_root( array $block ) {
    if ( 1 !== ( $block['attrs']['schemaVersion'] ?? 1 ) ) { return codela_sections_error( 'Sayfa düzeni sürümü desteklenmiyor.' ); }
    $children = $block['innerBlocks'] ?? [];
    if ( count( $children ) > 10 ) { return codela_sections_error( 'Bir sayfaya en fazla 10 bölüm eklenebilir.' ); }
    $ids = []; $products = 0; $hero = false;
    foreach ( $children as $index => $child ) {
        $name = $child['blockName'] ?? ''; $type = substr( $name, strlen( 'codela/section-' ) );
        if ( 0 !== strpos( $name, 'codela/section-' ) || ! empty( $child['innerBlocks'] ) ) { return codela_sections_error( 'Düzen içine yalnız Codela bölümleri eklenebilir.' ); }
        $data = codela_sections_clean( $type, $child['attrs']['data'] ?? [] ); if ( is_wp_error( $data ) ) { return $data; }
        if ( isset( $ids[ $data['id'] ] ) ) { return codela_sections_error( 'Bölüm kimlikleri benzersiz olmalı.' ); } $ids[ $data['id'] ] = true;
        if ( 'hero' === $type ) { if ( $hero || 0 !== $index ) { return codela_sections_error( 'Tek vitrin kullanılabilir ve ilk sırada olmalıdır.' ); } $hero = true; }
        if ( 'products' === $type && $data['enabled'] ) { $products += $data['limit']; }
    }
    return $products > 48 ? codela_sections_error( 'Hız bütçesi: bir sayfada en fazla 48 ürün gösterilebilir.' ) : true;
}
function codela_sections_validate_content( string $content ) {
    if ( false === strpos( $content, 'wp:codela/' ) ) { return true; }
    if ( strlen( $content ) > 1048576 ) { return codela_sections_error( 'Sayfa verisi boyut sınırını aştı.' ); }
    $roots = 0; $nodes = 0;
    $walk = static function( $blocks, $depth = 0 ) use ( &$walk, &$roots, &$nodes ) {
        if ( $depth > 20 ) { return codela_sections_error( 'İç içe blok sınırı aşıldı.' ); }
        foreach ( $blocks as $block ) {
            if ( ++$nodes > 500 ) { return codela_sections_error( 'Blok sınırı aşıldı.' ); }
            $name = $block['blockName'] ?? '';
            if ( 'codela/page-layout' === $name ) {
                if ( ++$roots > 1 || 0 !== $depth ) { return codela_sections_error( 'Sayfada tek bir üst seviye Codela düzeni kullanılabilir.' ); }
                $result = codela_sections_validate_root( $block ); if ( is_wp_error( $result ) ) { return $result; }
                continue;
            }
            if ( 0 === strpos( $name, 'codela/section-' ) ) { return codela_sections_error( 'Bölümler Codela Sayfa Düzeni içinde olmalı.' ); }
            $result = $walk( $block['innerBlocks'] ?? [], $depth + 1 ); if ( is_wp_error( $result ) ) { return $result; }
        }
        return true;
    };
    return $walk( parse_blocks( $content ) );
}



function codela_sections_root_block( array $children ): array {
    return [ 'blockName' => 'codela/page-layout', 'attrs' => [ 'schemaVersion' => 1 ], 'innerBlocks' => $children, 'innerHTML' => '', 'innerContent' => array_fill( 0, count( $children ), null ) ];
}
