<?php
class CodelaTestMasterParent {
    public function __construct($loader) {}
    public function init() { $GLOBALS['parent_init']++; }
    public static function defaults() { return ['template' => 'saved template']; }
}
