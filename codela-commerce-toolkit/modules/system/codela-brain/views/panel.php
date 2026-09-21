<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view template variables are local to this include.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$brain_summary  = isset( $brain_summary ) && is_array( $brain_summary ) ? $brain_summary : [];
$brain_cards    = isset( $brain_summary['cards'] ) && is_array( $brain_summary['cards'] ) ? $brain_summary['cards'] : [];
$brain_findings = isset( $brain_summary['findings'] ) && is_array( $brain_summary['findings'] ) ? array_values( $brain_summary['findings'] ) : [];

$is_generic_failed_count = static function( string $finding ): bool {
    $finding = strtolower( trim( $finding ) );

    return (bool) preg_match( '/^\d+\s+(failed operations? needs review|başarısız işlem incelenmeli)\.?$/u', $finding )
        || (bool) preg_match( '/^.+\s+has\s+\d+\s+active signal\(s\)\.?$/u', $finding )
        || (bool) preg_match( '/^.+\s+\d+\s+aktif sinyal/i', $finding )
        || (bool) preg_match( '/^\d+\s+modules?\s+needs?\s+configuration\s+or\s+runtime\s+review\.?$/u', $finding )
        || (bool) preg_match( '/^\d+\s+active\s+modules?\s+is\s+still\s+unverified\s+because\s+no\s+recent\s+runtime\s+evidence\s+was\s+found\.?$/u', $finding )
        || (bool) preg_match( '/^\d+\s+active\s+modules?\s+are\s+still\s+unverified\s+because\s+no\s+recent\s+runtime\s+evidence\s+was\s+found\.?$/u', $finding )
        || (bool) preg_match( '/^\d+\s+modules?\s+failed\s+the\s+latest\s+health\s+verification\.?$/u', $finding )
        || (bool) preg_match( '/^\d+\s+modül\s+(yapılandırma|konfigürasyon|çalışma|son sağlık|hala doğrulanmadı)/u', $finding );
};

$primary_finding = '';
foreach ( $brain_findings as $finding ) {
    $finding = trim( (string) $finding );
    if ( '' !== $finding && ! $is_generic_failed_count( $finding ) ) {
        $primary_finding = $finding;
        break;
    }
}
if ( '' === $primary_finding ) {
    $primary_finding = __( 'Review the task list below for the next operational action.', 'codela-commerce-toolkit' );
}

$critical_issues = 0;

foreach ( $brain_cards as $index => $card ) {
    if ( ! is_array( $card ) ) {
        continue;
    }

    $label = (string) ( $card['label'] ?? '' );
    if ( 0 === $index || 'Critical Issues' === $label ) {
        $critical_issues = absint( $card['value'] ?? 0 );
    }
}

?>

<section class="cdl-brain-panel">
    <div class="cdl-brain-panel__main">
        <div class="cdl-brain-panel__mark">
            <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'brain' ) : '' ); ?>
            <span class="cdl-brain-panel__pulse"></span>
        </div>
        <div class="cdl-brain-panel__copy">
            <div class="cdl-brain-panel__eyebrow"><?php esc_html_e( 'Codela Brain', 'codela-commerce-toolkit' ); ?></div>
            <h2><?php echo esc_html( $critical_issues > 0 ? __( 'Review critical signals first.', 'codela-commerce-toolkit' ) : __( "Review today's priority signals.", 'codela-commerce-toolkit' ) ); ?></h2>
            <p class="cdl-brain-panel__hero-line"><?php echo esc_html( $primary_finding ); ?></p>
        </div>
    </div>
</section>
