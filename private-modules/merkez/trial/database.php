<?php
/** What Merkez and the door both read: a store's record and the site's database constants. */

if ( ! defined( 'ABSPATH' ) && ! defined( 'CODELA_TRIAL_DOOR' ) ) {
	exit;
}

/** The database constants of the site, read from its wp-config.php without running it. */
function codela_trial_database( string $root ): array {
	$file = is_file( $root . '/wp-config.php' ) ? $root . '/wp-config.php' : dirname( $root ) . '/wp-config.php';
	$all  = is_readable( $file ) ? token_get_all( (string) file_get_contents( $file ) ) : [];
	$all  = array_values( array_filter( $all, static fn( $t ) => ! is_array( $t ) || ! in_array( $t[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) );
	$read = static function ( $token ): ?string {
		if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
			return null;
		}
		$text = substr( $token[1], 1, -1 );
		return "'" === $token[1][0] ? strtr( $text, [ '\\\\' => '\\', "\\'" => "'" ] ) : ( strpbrk( $text, '\\$' ) ? null : $text );
	};
	$found = [];
	foreach ( $all as $i => $token ) {
		if ( ! is_array( $token ) || 'define' !== strtolower( ltrim( $token[1], '\\' ) ) || '(' !== ( $all[ $i + 1 ] ?? '' ) || ',' !== ( $all[ $i + 3 ] ?? '' ) || ')' !== ( $all[ $i + 5 ] ?? '' ) ) {
			continue;
		}
		$name = $read( $all[ $i + 2 ] );
		if ( in_array( $name, [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'DB_CHARSET', 'DB_COLLATE' ], true ) && ! isset( $found[ $name ] ) ) {
			$found[ $name ] = $read( $all[ $i + 4 ] );
		}
	}
	return $found;
}

const CODELA_TRIAL_GUARD = "<?php exit; ?>\n";

/** A store's own record. Read as text, never run: a change holds from the next request, whatever PHP keeps in memory. */
function codela_trial_record( string $file ): ?array {
	$text  = is_file( $file ) ? (string) file_get_contents( $file ) : '';
	$store = str_starts_with( $text, CODELA_TRIAL_GUARD ) ? json_decode( substr( $text, strlen( CODELA_TRIAL_GUARD ) ), true ) : null;
	return is_array( $store ) && isset( $store['id'], $store['prefix'], $store['state'], $store['site'], $store['key'], $store['ends'] ) ? $store : null;
}
