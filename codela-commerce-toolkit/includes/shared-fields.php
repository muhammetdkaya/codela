<?php
/** P1-7. Only the registered fields are shared. Credentials and the public/private numbers stay separate. */
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SharedFields {
	private const STATE = 'codela_shared_fields';
	// Main option, field, old option, field, name in the administrator's question.
	private const MAP = [
		'notify'  => [ 'whatsapp', 'admin_phone', 'sms', 'admin_phone', 'Bildirim telefonu' ],
		'chat'    => [ 'contact', 'whatsapp', 'whatsapp_button', 'phone', 'Mağazanın WhatsApp numarası' ],
		'seller'  => [ 'kvkk', 'seller_legal_name', 'quote_pdf', 'company_name', 'Satıcı adı veya unvanı' ],
		'address' => [ 'kvkk', 'seller_address', 'quote_pdf', 'company_address', 'Satıcı adresi' ],
		'tax'     => [ 'kvkk', 'seller_tax_number', 'quote_pdf', 'company_tax', 'Vergi numarası' ],
	];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'migrate' ], 18 );
		add_action( 'admin_notices', [ self::class, 'notice' ] );
		add_action( 'admin_post_codela_shared_choice', [ self::class, 'choose' ] );
	}

	private static function raw( string $slug ): array {
		return 'contact' === $slug ? codela_public_contact() : codela_b64_unserialize( get_option( "codela_{$slug}_settings", null ) );
	}

	private static function pair( string $id ): array {
		[ $main, $key, $old, $field ] = self::MAP[ $id ];
		return [ trim( (string) ( self::raw( $main )[ $key ] ?? '' ) ), trim( (string) ( self::raw( $old )[ $field ] ?? '' ) ) ];
	}

	/** A quote's former free-form tax line cannot be guessed into a tax number. */
	private static function value( string $id, string $value ): ?string {
		if ( '' === $value ) {
			return '';
		}
		if ( 'chat' === $id ) {
			$number = codela_public_contact_phone( '+' . ltrim( $value, '+' ) );
			return '' !== $number ? $number : null;
		}
		if ( 'tax' === $id && ! preg_match( '/^[0-9]{1,20}$/D', $value ) ) {
			return null;
		}
		return 'address' === $id ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/** Keep the legal module's own versioning. Never edit an old order's snapshot. */
	private static function put( string $id, string $value ): bool {
		[ $main, $key ] = self::MAP[ $id ];
		$values = self::raw( $main );
		if ( ( $values[ $key ] ?? '' ) === $value ) {
			return true;
		}
		if ( 'kvkk' === $main ) {
			require_once CODELA_PLUGIN_DIR . 'modules/kvkk/class-module.php';
			$module = new \Codela\Modules\Kvkk\Module( null );
			$module->save_seller_details( [ substr( $key, 7 ) => $value ] );
		} elseif ( 'contact' === $main ) {
			$values[ $key ] = $value;
			update_option( 'codela_public_contact', $values );
		} else {
			$values[ $key ] = $value;
			update_option( "codela_{$main}_settings", codela_b64_serialize( $values ), false );
		}
		return ( self::raw( $main )[ $key ] ?? '' ) === $value;
	}

	private static function retire( string $id ): bool {
		[ , , $old, $field ] = self::MAP[ $id ];
		$values = self::raw( $old );
		if ( array_key_exists( $field, $values ) ) {
			unset( $values[ $field ] );
			update_option( "codela_{$old}_settings", codela_b64_serialize( $values ), false );
		}
		return ! array_key_exists( $field, self::raw( $old ) );
	}

	/** The marker carries only field codes. Repeating an interrupted copy is safe. */
	public static function migrate(): void {
		if ( false !== get_option( self::STATE, false ) ) {
			return;
		}
		$pending = [];
		foreach ( array_keys( self::MAP ) as $id ) {
			[ $now, $previous ] = self::pair( $id );
			$next = self::value( $id, $previous );
			if ( null === $next || ( '' !== $previous && '' !== $now && $now !== $next )
				|| ( '' === $now && '' !== $previous && ! self::put( $id, $next ) ) || ! self::retire( $id ) ) {
				$pending[] = $id;
			}
		}
		add_option( self::STATE, $pending, '', true );
	}

	/** The second screen reads through to the first. Pending pairs keep their original behaviour. */
	public static function read( string $slug, array $values ): array {
		$pending = get_option( self::STATE, false );
		foreach ( self::MAP as $id => [ $main, $key, $old, $field ] ) {
			if ( $old !== $slug || ! is_array( $pending ) || in_array( $id, $pending, true ) ) {
				continue;
			}
			$current = self::raw( $main );
			if ( array_key_exists( $key, $current ) ) {
				$value = (string) $current[ $key ];
				$values[ $field ] = 'chat' === $id ? ltrim( $value, '+' ) : $value;
			}
		}
		return $values;
	}

	/** Only the checked WordPress form can change a shared field from its secondary screen. */
	public static function take( string $slug, array $values, bool $form = false ): array {
		$pending = get_option( self::STATE, false );
		$changes = [];
		foreach ( self::MAP as $id => [ $main, $key, $old, $field ] ) {
			if ( $old !== $slug || ! array_key_exists( $field, $values ) || ! is_array( $pending ) || in_array( $id, $pending, true ) ) {
				continue;
			}
			if ( $form && current_user_can( 'manage_options' ) ) {
				$value = self::value( $id, trim( (string) $values[ $field ] ) );
				if ( null === $value ) {
					wp_die( esc_html( self::MAP[ $id ][4] . ' geçersiz. Bilgiyi kontrol edip tekrar deneyin.' ) );
				}
				$changes[ $id ] = $value;
			}
			unset( $values[ $field ] );
		}
		foreach ( $changes as $id => $value ) {
			if ( ! self::put( $id, $value ) ) {
				wp_die( esc_html( self::MAP[ $id ][4] . ' kaydedilemedi. Bilgiyi kontrol edip tekrar deneyin.' ) );
			}
		}
		return $values;
	}

	public static function resolve( string $id, string $slug ): bool {
		$pending = get_option( self::STATE, [] );
		if ( ! current_user_can( 'manage_options' ) || ! isset( self::MAP[ $id ] ) || ! in_array( $id, (array) $pending, true ) ) {
			return false;
		}
		[ $main, , $old ] = self::MAP[ $id ];
		if ( $old === $slug ) {
			$choice = self::value( $id, self::pair( $id )[1] );
			if ( null === $choice || ! self::put( $id, $choice ) ) {
				return false;
			}
		} elseif ( $main !== $slug ) {
			return false;
		}
		return self::retire( $id ) && update_option( self::STATE, array_values( array_diff( $pending, [ $id ] ) ) );
	}

	/** Tie each choice to the two values the administrator actually saw. */
	private static function action( string $id ): string {
		return 'codela_shared_' . $id . wp_json_encode( self::pair( $id ) );
	}

	public static function choose(): void {
		$id = sanitize_key( wp_unslash( $_POST['field'] ?? '' ) );
		if ( ! current_user_can( 'manage_options' ) || ! isset( self::MAP[ $id ] ) ) {
			wp_die( 'Bu işlemi yalnızca site yöneticisi yapabilir.', '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::action( $id ) );
		if ( ! self::resolve( $id, sanitize_key( wp_unslash( $_POST['choice'] ?? '' ) ) ) ) {
			wp_die( 'Seçim kaydedilemedi. Sayfayı yenileyip tekrar deneyin.' );
		}
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}

	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( 'dashboard' !== $screen->id && ! str_contains( $screen->id, 'codela' ) ) ) {
			return;
		}
		$labels = [ 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'contact' => 'İletişim', 'whatsapp_button' => 'WhatsApp düğmesi', 'kvkk' => 'Satıcı bilgileri', 'quote_pdf' => 'Teklif' ];
		foreach ( (array) get_option( self::STATE, [] ) as $id ) {
			if ( ! isset( self::MAP[ $id ] ) ) {
				continue;
			}
			[ $main, , $old, , $name ] = self::MAP[ $id ];
			[ $a, $b ] = self::pair( $id );
			echo '<div class="notice notice-warning"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="codela_shared_choice"><input type="hidden" name="field" value="' . esc_attr( $id ) . '">';
			wp_nonce_field( self::action( $id ), '_wpnonce', false );
			echo '<p><strong>' . esc_html( $name ) . '</strong> iki yerde farklı. Hangisi kalsın?</p>';
			foreach ( [ $main => $a, $old => $b ] as $slug => $value ) {
				echo '<p><button class="button" name="choice" value="' . esc_attr( $slug ) . '"' . disabled( $slug === $old && null === self::value( $id, $value ), true, false ) . '>' . esc_html( $labels[ $slug ] ) . '</button> ' . esc_html( '' === $value ? 'Boş' : $value ) . '</p>';
			}
			if ( null === self::value( $id, $b ) ) {
				echo '<p>' . esc_html( $labels[ $old ] ) . ' alanını yalnızca numara olacak şekilde düzenleyin.</p>';
			}
			echo '</form></div>';
			break;
		}
	}
}
