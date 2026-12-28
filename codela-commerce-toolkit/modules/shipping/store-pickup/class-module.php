<?php
/** Store pickup, switched on. The work is in class-pickup.php; it is there without the module too, for orders that already have it. */

namespace Codela\Modules\StorePickup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'store-pickup';

	public function init() {
		Pickup::offer();
	}

	/** The same two answers as on the panel's page. */
	public function handle_save_settings(): void {
		check_admin_referer( 'codela_save_module_settings' );
		$this->verify_save_request();
		Pickup::keep( sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['hours'] ?? '' ) ) );
		$this->redirect_back( 'codela-store-pickup', [ 'updated' => '1' ] );
	}
}
