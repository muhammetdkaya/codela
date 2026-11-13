<?php
/** Generic renderer for the installed theme's declarative settings. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function codela_theme_render_fields( array $fields, array $values, string $prefix = 'theme_values', string $scope = '' ): void {
    foreach ( $fields as $field ) {
        $key = $field['id']; $type = $field['type'];
        $value = $values[ $key ] ?? $field['default'];
        $name = $prefix . '[' . $key . ']';
        $id = 'codela-theme-' . $scope . $key;
        if ( 'repeater' === $type ) {
            $rows = is_array( $value ) ? array_slice( $value, 0, $field['max_items'] ) : [];
            echo '<fieldset class="cdl-theme-repeater" data-max="' . esc_attr( $field['max_items'] ) . '" data-name="' . esc_attr( $name ) . '"><legend>' . esc_html( __( $field['label'], 'codela-storefront' ) ) . '</legend><div data-rows>';
            foreach ( $rows as $index => $row ) { codela_theme_render_row( $field, $row, $name, (string) $index ); }
            echo '</div><template>';
            codela_theme_render_row( $field, [], $name, '__INDEX__' );
            echo '</template><button type="button" class="cdl-btn-secondary" data-add>Satır ekle</button><p class="description">En fazla ' . esc_html( $field['max_items'] ) . ' satır. Tutamaktan sürükleyin veya yukarı/aşağı düğmelerini kullanın.</p><span class="screen-reader-text" aria-live="polite" data-row-status></span></fieldset>';
            continue;
        }
        // Theme rows must not inherit the generic module list's centering,
        // spacing and control sizes. Repeater subfields retain those styles.
        $compact = '' === $scope && 'theme_values' === $prefix;
        $compact_labels = [
            'site_font'                 => 'Yazı tipi',
            'footer_text'               => 'Footer notu',
            'mobile_dock_enabled'       => 'Mobil alt menü',
            'product_gallery_thumbnails'=> 'Galeri küçük görsellerini göster',
            'account_downloads_enabled' => 'Hesabımda indirmeleri göster',
            'mobile_footer_hidden'      => 'Footer’ı mobilde gizle',
        ];
        $label = $compact && isset( $compact_labels[ $key ] ) ? $compact_labels[ $key ] : __( $field['label'], 'codela-storefront' );
        $row_class = $compact ? 'cdl-theme-field' : 'cdl-list-item cdl-theme-field';
        $copy_class = $compact ? 'cdl-theme-field-copy' : 'cdl-list-info cdl-theme-field-copy';
        echo '<div class="' . esc_attr( $row_class ) . ' cdl-theme-field--' . esc_attr( $type ) . '"><div class="' . esc_attr( $copy_class ) . '"><label for="' . esc_attr( $id ) . '"' . ( $compact && $field['description'] ? ' title="' . esc_attr( __( $field['description'], 'codela-storefront' ) ) . '"' : '' ) . '>' . esc_html( $label ) . '</label>';
        if ( $field['description'] ) {
            if ( '' === $scope ) {
                // A single-line control stays visually calm while retaining a
                // browser tooltip and its full screen-reader description.
                echo '<span class="screen-reader-text cdl-theme-help" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( __( $field['description'], 'codela-storefront' ) ) . '</span>';
            } else {
                echo '<details class="cdl-theme-help"><summary aria-label="' . esc_attr( sprintf( 'Açıklama: %s', __( $field['label'], 'codela-storefront' ) ) ) . '"></summary><p class="description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( __( $field['description'], 'codela-storefront' ) ) . '</p></details>';
            }
        }
        echo '</div><div class="cdl-theme-control">';
        $attrs = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
        if ( $field['description'] ) { $attrs .= ' aria-describedby="' . esc_attr( $id . '-description' ) . '"'; }
        if ( 'checkbox' === $type ) {
            echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><span class="codela-switch"><input type="checkbox" role="switch"' . $attrs . ' value="1"';
            checked( in_array( $value, [ true, 1, '1' ], true ) ); echo '><span class="codela-slider" aria-hidden="true"></span></span>';
        } elseif ( in_array( $type, [ 'select', 'category', 'menu' ], true ) ) {
            $options = $field['options'] ?? [];
            if ( 'category' === $type ) {
                $options = [ '0' => 'Tüm kategoriler / Seçilmedi' ];
                $terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 500 ] );
                foreach ( is_wp_error( $terms ) ? [] : $terms as $term ) { $options[ $term->term_id ] = $term->name; }
            } elseif ( 'menu' === $type ) {
                $options = [ '0' => __( 'Automatic product categories', 'codela-commerce-toolkit' ) ];
                foreach ( wp_get_nav_menus() as $menu ) { $options[ $menu->term_id ] = $menu->name; }
            }
            echo '<select' . $attrs . '>';
            foreach ( $options as $option => $label ) { if ( 'select' === $type ) { $label = __( $label, 'codela-storefront' ); } echo '<option value="' . esc_attr( $option ) . '"'; selected( (string) $value, (string) $option ); echo '>' . esc_html( $label ) . '</option>'; }
            echo '</select>';
        } elseif ( 'image' === $type ) {
            echo '<div class="cdl-theme-image"><input type="hidden"' . $attrs . ' value="' . esc_attr( $value ) . '"><img alt=""' . ( empty( $value ) ? ' hidden' : ' src="' . esc_url( wp_get_attachment_image_url( absint( $value ), 'thumbnail' ) ?: '' ) . '"' ) . '><button type="button" class="cdl-btn-secondary" data-media>Görsel seç</button> <button type="button" class="button-link" data-media-clear>Görseli kaldır</button></div>';
        } elseif ( 'color' === $type ) {
            echo '<input type="color"' . $attrs . ' value="' . esc_attr( $value ) . '">';
        } elseif ( 'textarea' === $type ) {
            echo '<textarea rows="3"' . $attrs . ' maxlength="' . esc_attr( $field['maxlength'] ) . '">' . esc_html( $value ) . '</textarea>';
        } else {
            $input_type = 'product' === $type ? 'number' : ( 'url' === $type ? 'text' : 'text' );
            echo '<input class="regular-text" type="' . esc_attr( $input_type ) . '"' . $attrs . ' value="' . esc_attr( $value ) . '" maxlength="' . esc_attr( 'url' === $type ? 2048 : $field['maxlength'] ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '"' . ( 'product' === $type ? ' min="0" step="1"' : '' ) . '>';
        }
        echo '</div></div>';
    }
}
function codela_theme_render_row( array $field, array $row, string $name, string $index ): void {
    echo '<div class="cdl-theme-row"><div class="cdl-theme-row-tools"><button type="button" class="cdl-btn-secondary" draggable="true" data-drag aria-label="Satırı sürükle">↕</button><strong data-row-number></strong><button type="button" class="cdl-btn-secondary" data-up aria-label="Yukarı taşı">↑</button><button type="button" class="cdl-btn-secondary" data-down aria-label="Aşağı taşı">↓</button><button type="button" class="button-link-delete" data-remove>Sil</button></div><input type="hidden" data-row-id name="' . esc_attr( $name . '[' . $index . '][_id]' ) . '" value="' . esc_attr( $row['_id'] ?? '' ) . '">';
    codela_theme_render_fields( $field['fields'], $row, $name . '[' . $index . ']', $field['id'] . '-' . $index . '-' );
    echo '</div>';
}


