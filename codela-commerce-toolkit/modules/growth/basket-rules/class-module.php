<?php
/** "Sepet kuralları", switched on. The work is in class-rules.php. */

namespace Codela\Modules\BasketRules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'basket-rules';

	public function init() {
		Rules::work();
	}

	public function preview_markup(): string {
		return Rules::line( __( 'Buy 3 pay 2', 'codela-commerce-toolkit' ), __( 'The cheapest one is free. No code needed.', 'codela-commerce-toolkit' ) );
	}
}
