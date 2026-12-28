<?php
/** "Stok gelince haber", switched on. The work is in class-waiting.php; the panel asks it for numbers also when this is off. */

namespace Codela\Modules\BackInStock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'back-in-stock';

	public function init() {
		Waiting::offer();
	}

	public function preview_markup(): string {
		return Waiting::box( 0, true );
	}
}
