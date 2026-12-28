<?php
/** "Kârlılık", switched on. The sums are in class-ledger.php; this keeps what the owner says about the costs. */

namespace Codela\Modules\Profit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'profit';

	public function init() {}
}
