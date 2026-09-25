<?php
class CodelaTestMasterChild {
    public function __construct($loader) {}
    public function init() { $GLOBALS['child_init']++; }
}
