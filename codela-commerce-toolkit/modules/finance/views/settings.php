<?php if ( ! defined( 'ABSPATH' ) ) exit;
// Group parent without shared settings -> first active sub-module.
codela_redirect_to_group_child( 'finance', [ 'invoice-pdf', 'accounting-export', 'quote-pdf' ] );
