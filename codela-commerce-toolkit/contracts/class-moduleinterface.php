<?php
namespace Codela\Contracts;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

interface ModuleInterface {
    /**
     * Register hooks/filters and boot module functionality.
     */
    public function init();
}
