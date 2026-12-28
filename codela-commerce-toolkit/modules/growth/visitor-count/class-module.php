<?php
/** "Ziyaretçi sayacı", switched on. The counting is in class-steps.php; the panel asks it for numbers. */

namespace Codela\Modules\VisitorCount;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	protected $slug = 'visitor-count';

	public function init() {
		Steps::watch();
	}
}
