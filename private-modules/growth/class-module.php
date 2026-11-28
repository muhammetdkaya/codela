<?php
namespace Codela\Modules\Growth;

defined( 'ABSPATH' ) || exit;

final class Module extends \Codela\Core\ModuleBase {
    protected $slug = 'growth';

    public function init() {
        // Experimental registration only. No external API calls, cron or mail
        // until discovery, eligibility and manual approval are implemented.
    }
}
