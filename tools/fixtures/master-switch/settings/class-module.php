<?php
class CodelaTestMasterSettings {
    public function __construct($loader) {}
    public function init() { $GLOBALS['settings_init']++; }
}
