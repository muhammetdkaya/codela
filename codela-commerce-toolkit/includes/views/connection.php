<?php
/**
 * The settings page of a module that works through an outside firm.
 *
 * @var string $slug Module.
 * @var array  $list Its firms, from connection.php.
 * @var array  $link The connection as it stands.
 * @var string $said What the last form answered.
 * @var string $back The page Bağlantılar in the store app, '' while the app is off.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$form = static function ( string $firm, string $step, string $inside, string $button, string $kind = 'primary' ) use ( $slug ): void {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-connection-form">
		<input type="hidden" name="action" value="codela_connection">
		<input type="hidden" name="module" value="<?php echo esc_attr( $slug ); ?>">
		<input type="hidden" name="firm" value="<?php echo esc_attr( $firm ); ?>">
		<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>">
		<?php
		wp_nonce_field( 'codela_connection' );
		echo $inside; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped where it is made, below.
		?>
		<button type="submit" class="codela-btn<?php echo esc_attr( 'primary' === $kind ? ' codela-btn--primary' : '' ); ?>"><?php echo esc_html( $button ); ?></button>
	</form>
	<?php
};
?>
<div class="cdl-flex-col cdl-gap-4 cdl-connections">
	<style>.cdl-connection-form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding:14px 18px}.cdl-connection-form label{display:grid;gap:5px;flex:1 1 200px;font-weight:500}.cdl-connection-form input[type=text],.cdl-connection-form input[type=password],.cdl-connection-form select{width:100%;max-width:none;min-height:38px}.cdl-connection-form label.cdl-check{display:flex;align-items:center;gap:8px}.cdl-connections code{word-break:break-all}.cdl-connections .cdl-connection-note{margin:0;padding:12px 18px}</style>
	<?php if ( '' !== $said ) : ?>
		<div class="notice notice-<?php echo 'ok' === $said ? 'success' : 'error'; ?> inline" role="status"><p><?php echo esc_html( StoreAppConnections::words( $said ) ); ?></p></div>
	<?php endif; ?>
	<?php if ( ! StoreAppConnections::allowed() ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'A trial store cannot be connected.', 'codela-commerce-toolkit' ); ?></p></div>
	<?php endif; ?>
	<?php foreach ( $list as $firm => $one ) : ?>
		<?php
		$state = $one['state']( $link );
		$on    = null !== $state;
		$note  = isset( $one['note'] ) ? $one['note']( $link ) : '';
		?>
		<div class="codela-card">
			<div class="codela-card-head">
				<div class="cdl-card-head-row">
					<div class="cdl-card-head-text">
						<h3><?php echo esc_html( $one['name'] ); ?></h3>
						<span class="cdl-sub"><?php echo esc_html( ! $on ? __( 'Not connected', 'codela-commerce-toolkit' ) : ( $state ? __( 'Check the connection', 'codela-commerce-toolkit' ) : __( 'Connected', 'codela-commerce-toolkit' ) ) ); ?></span>
					</div>
				</div>
			</div>
			<div class="codela-card-body cdl-p-0">
				<?php if ( $note ) : ?>
					<p class="cdl-connection-note"><?php echo isset( $one['say'] ) ? esc_html( $one['say'] ) . '<br>' : ''; ?><code><?php echo esc_html( $note ); ?></code></p>
				<?php endif; ?>
				<?php
				foreach ( $on || array_filter( array_column( $one['settings'] ?? [], 'always' ) ) ? $one['settings'] ?? [] : [] as $step => $more ) {
					$now = $more['now']( $link );
					if ( isset( $more['choices'] ) ) {
						$list = '';
						foreach ( StoreAppConnections::choices( $more, $link ) as $value => $text ) {
							$list .= '<option value="' . esc_attr( $value ) . '"' . selected( $now, $value, false ) . '>' . esc_html( $text ) . '</option>';
						}
						$inside = '<label>' . esc_html( $more['label'] ) . '<select name="value">' . $list . '</select></label>';
					} else {
						$inside = '<label class="cdl-check"><input type="checkbox" name="value" value="1"' . checked( $now, true, false ) . '>' . esc_html( $more['label'] ) . '</label>';
					}
					$form( $firm, $step, $inside, __( 'Save', 'codela-commerce-toolkit' ), 'secondary' );
				}
				if ( $on && $one['remove'] ) {
					$form( $firm, 'remove', '', __( 'Disconnect', 'codela-commerce-toolkit' ), 'secondary' );
				}
				if ( ! $on && $one['fields'] ) {
					$inside = '';
					foreach ( $one['fields'] as $name => $label ) {
						$inside .= '<label>' . esc_html( $label ) . '<input type="' . ( in_array( $name, [ 'key', 'secret' ], true ) ? 'password' : 'text' ) . '" name="' . esc_attr( $name ) . '" autocomplete="off" spellcheck="false" required></label>';
					}
					$form( $firm, 'connect', $inside, __( 'Connect', 'codela-commerce-toolkit' ) );
				} elseif ( ! $on && ! $one['connect'] && ! array_filter( array_column( $one['settings'] ?? [], 'always' ) ) ) {
					?>
					<p class="cdl-connection-note">
						<?php if ( $back ) : ?>
							<a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Connect it in the store app', 'codela-commerce-toolkit' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'This firm is connected in the store app. Turn the app on under Codela › General first.', 'codela-commerce-toolkit' ); ?>
						<?php endif; ?>
					</p>
					<?php
				}
				?>
				<?php if ( ! $on && ! empty( $one['url'] ) ) : ?>
					<p class="cdl-connection-note"><a href="<?php echo esc_url( $one['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Where to find these details', 'codela-commerce-toolkit' ); ?></a></p>
				<?php endif; ?>
			</div>
		</div>
	<?php endforeach; ?>
</div>
