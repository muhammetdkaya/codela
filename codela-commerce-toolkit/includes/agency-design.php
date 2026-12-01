<?php
/** Approved Agency visual assets. Shared by the site, portal and management shell. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_agency_materials_enqueue( array $dependencies = [] ): void {
    $file = 'assets/css/codela-agency-materials.css';
    wp_enqueue_style( 'codela-agency-materials', CODELA_PLUGIN_URL . $file, $dependencies, (string) filemtime( CODELA_PLUGIN_DIR . $file ) );
}

/** Allow only bundled, known SVGs; version follows the actual file. */
function codela_agency_icon_url( string $name ): string {
    if ( ! in_array( $name, [ 'codela-brand-mark', 'agency-menu', 'agency-search' ], true ) ) { return ''; }
    $file = 'assets/icons/' . $name . '.svg';
    return CODELA_PLUGIN_URL . $file . '?ver=' . hash_file( 'crc32b', CODELA_PLUGIN_DIR . $file );
}
function codela_agency_account_icon(): string {
    return '<svg class="sf-icon sf-agency-account-icon cdl-agency-icon" aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="6.9" r="4"/><path d="M3.5 20.5V19c0-3.5 3.8-6 8.5-6s8.5 2.5 8.5 6v1.5"/></svg>';
}
