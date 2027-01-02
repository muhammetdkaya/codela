<?php
/**
 * Templates that another plugin of this site brings, through the filter `codela_site_templates`.
 *
 * Such a template draws the front page itself, over the one of the theme. Choosing it changes no page and no menu, so
 * choosing another one brings back what was there. Each is slug => [
 *   'name' => '…', 'text' => 'one line', 'note' => 'what to know now', 'image' => url, 'preview' => url,
 *   'on' => bool (in use), 'set' => callable( bool ) (puts it there, or takes it away),
 * ]. Without such a plugin nothing here has any effect.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** @return array<string,array> */
function codela_site_templates(): array {
    $found = [];
    foreach ( (array) apply_filters( 'codela_site_templates', [] ) as $slug => $template ) {
        if ( ! is_string( $slug ) || $slug !== sanitize_key( $slug ) || in_array( $slug, [ '', 'agency', 'commerce' ], true )
            || ! is_array( $template ) || empty( $template['name'] ) || ! is_callable( $template['set'] ?? null ) ) { continue; }
        $found[ $slug ] = $template + [ 'text' => '', 'note' => '', 'image' => '', 'preview' => '', 'on' => false ];
    }
    return $found;
}

/** The one that stands over the theme's front page now; '' when the theme's own is shown. */
function codela_site_template(): string {
    foreach ( codela_site_templates() as $slug => $template ) {
        if ( $template['on'] ) { return $slug; }
    }
    return '';
}

/** Where the administrator looks at the site: such a template may take who is signed in elsewhere, its preview never does. */
function codela_site_look(): string {
    $over = codela_site_template();
    $link = '' !== $over && current_user_can( 'manage_options' ) ? (string) codela_site_templates()[ $over ]['preview'] : '';
    return '' !== $link ? $link : home_url( '/' );
}

/** Puts this one there and takes the others away; '' brings back the theme's front page. */
function codela_site_template_use( string $slug ): void {
    foreach ( codela_site_templates() as $key => $template ) {
        if ( $key === $slug || $template['on'] ) { call_user_func( $template['set'], $key === $slug ); }
    }
}
