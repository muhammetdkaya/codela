<?php
/**
 * Codela orders card layout.
 *
 * Replaces WooCommerce's default orders table with product-image cards.
 *
 * @package CodelaCommerceToolkit
 * @version 9.5.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables.

do_action( 'woocommerce_before_account_orders', $has_orders );

if ( $has_orders ) : ?>

<div class="cdl-orders-cards">
<?php
foreach ( $customer_orders->orders as $customer_order ) :
	$order = wc_get_order( $customer_order );
	if ( ! $order instanceof WC_Order ) {
		continue;
	}

	$order_url    = $order->get_view_order_url();
	$items        = $order->get_items();
	$item_count   = count( $items );
	$date         = $order->get_date_created();
	$status       = sanitize_key( (string) $order->get_status() );
	$status_label = wc_get_order_status_name( $status );
	$total        = $order->get_formatted_order_total();
	$actions      = function_exists( 'wc_get_account_orders_actions' )
		? wc_get_account_orders_actions( $order )
		: [];
	$actions      = is_array( $actions ) ? $actions : [];
	// The whole card already provides the standard view-order route.
	unset( $actions['view'] );

	$date_text      = '';
	$date_attribute = '';
	if ( $date ) {
		$date_text      = wp_date( 'j F Y', $date->getTimestamp() );
		$date_attribute = gmdate( 'c', $date->getTimestamp() );
	}

	$visible_items = array_slice( array_values( $items ), 0, 2 );
	$remaining     = max( 0, $item_count - 2 );
?>
	<article class="cdl-orders-card-shell">
	<a class="cdl-orders-card" href="<?php echo esc_url( $order_url ); ?>"
	   aria-label="<?php echo esc_attr( $date_text . ' — ' . $status_label . ' — ' . wp_strip_all_tags( $total ) ); ?>">

		<div class="cdl-orders-card__header">
			<?php if ( '' !== $date_text ) : ?>
				<time class="cdl-orders-card__date" datetime="<?php echo esc_attr( $date_attribute ); ?>"><?php echo esc_html( $date_text ); ?></time>
			<?php endif; ?>
			<span class="cdl-account-status cdl-account-status--<?php echo esc_attr( sanitize_html_class( $status ) ); ?>">
				<?php echo esc_html( $status_label ); ?>
			</span>
			<span class="cdl-orders-card__total"><?php echo wp_kses_post( $total ); ?></span>
			<span class="cdl-orders-card__chevron" aria-hidden="true">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
			</span>
		</div>

		<?php if ( $item_count > 0 ) : ?>
		<div class="cdl-orders-card__products">
			<?php foreach ( $visible_items as $item ) :
				$product = $item->get_product();
				$qty     = $item->get_quantity();
				$name    = $item->get_name();
				$image   = \Codela\Includes\MyAccountLayout::get_order_item_thumbnail( $item );
			?>
			<div class="cdl-orders-card__product-row">
				<span class="cdl-orders-card__product-image" aria-hidden="true">
					<?php echo wp_kses_post( $image ); ?>
					<?php if ( $qty > 1 ) : ?>
						<span class="cdl-orders-card__qty-badge">&times;<?php echo (int) $qty; ?></span>
					<?php endif; ?>
				</span>
				<span class="cdl-orders-card__product-info">
					<span class="cdl-orders-card__product-name"><?php echo esc_html( $name ); ?></span>
					<?php // translators: %d: number of pieces/quantity of the product. ?>
					<span class="cdl-orders-card__product-qty"><?php echo esc_html( sprintf( _n( '%d piece', '%d pieces', $qty, 'codela-commerce-toolkit' ), $qty ) ); ?></span>
				</span>
			</div>
			<?php endforeach; ?>

			<?php if ( $remaining > 0 ) : ?>
			<span class="cdl-orders-card__more">
				<?php
				printf(
					/* translators: %d: number of additional products. */
					esc_html__( '+%d more products', 'codela-commerce-toolkit' ),
					(int) $remaining
				);
				?>
			</span>
			<?php endif; ?>
		</div>
		<?php endif; ?>

	</a>
	<?php if ( $actions ) : ?>
		<div class="cdl-orders-card__actions" role="group" aria-label="<?php esc_attr_e( 'Order Actions', 'codela-commerce-toolkit' ); ?>">
			<?php foreach ( $actions as $action_key => $action ) :
				$action_url   = isset( $action['url'] ) ? (string) $action['url'] : '';
				$action_name  = isset( $action['name'] ) ? (string) $action['name'] : '';
				$action_label = isset( $action['aria-label'] ) ? (string) $action['aria-label'] : $action_name;
				if ( '' === $action_url || '' === $action_name ) {
					continue;
				}
				?>
				<a
					class="woocommerce-button button <?php echo esc_attr( sanitize_html_class( (string) $action_key ) ); ?>"
					href="<?php echo esc_url( $action_url ); ?>"
					aria-label="<?php echo esc_attr( $action_label ); ?>"
				><?php echo esc_html( $action_name ); ?></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	</article>
<?php endforeach; ?>
</div>

<?php do_action( 'woocommerce_before_account_orders_pagination' ); ?>

<?php if ( 1 < $customer_orders->max_num_pages ) : ?>
	<div class="woocommerce-pagination woocommerce-pagination--without-numbers woocommerce-Pagination">
		<?php if ( 1 !== $current_page ) : ?>
			<a class="woocommerce-button woocommerce-button--previous woocommerce-Button woocommerce-Button--previous button" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page - 1 ) ); ?>"><?php esc_html_e( 'Previous', 'codela-commerce-toolkit' ); ?></a>
		<?php endif; ?>

		<?php if ( intval( $customer_orders->max_num_pages ) !== $current_page ) : ?>
			<a class="woocommerce-button woocommerce-button--next woocommerce-Button woocommerce-Button--next button" href="<?php echo esc_url( wc_get_endpoint_url( 'orders', $current_page + 1 ) ); ?>"><?php esc_html_e( 'Next', 'codela-commerce-toolkit' ); ?></a>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php else :
	wc_print_notice(
		esc_html__( 'No order has been made yet.', 'codela-commerce-toolkit' ) .
		' <a class="woocommerce-Button wc-forward button" href="' .
		esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ) .
		'">' . esc_html__( 'Browse products', 'codela-commerce-toolkit' ) . '</a>',
		'notice'
	);
endif;

do_action( 'woocommerce_after_account_orders', $has_orders );
