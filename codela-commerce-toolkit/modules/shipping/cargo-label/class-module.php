<?php
namespace Codela\Modules\CargoLabel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

/** The work is in this folder's own class; connection.php says which (includes/store-app-connections.php). */
class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'cargo-label';

	public function init() {
		\Codela\Includes\StoreAppConnections::start( $this->slug );
	}
}
