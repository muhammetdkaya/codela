<?php
/** P1-8. Only display-safe differences reach the panel log. Never save a request or an option dump. */
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppChanges {
	private static ?array $panel = null;
	private static bool $busy = false;
	private const NAMES = [
		'codela_settings' => 'Genel', 'codela_theme_settings' => 'Tema', 'codela_public_contact' => 'İletişim',
		'codela_active_modules' => 'Özellikler', 'codela_disabled_modules' => 'Kapalı özellikler',
		'codela_store_appearance_settings' => 'Görünüm', 'codela_sms_netgsm' => 'SMS',
		'codela_kvkk_settings' => 'Satıcı bilgileri', 'codela_quote_pdf_settings' => 'Teklif',
		'codela_whatsapp_settings' => 'WhatsApp', 'codela_sms_settings' => 'SMS',
		'codela_whatsapp_button_settings' => 'WhatsApp düğmesi', 'codela_store_pickup_settings' => 'Mağazadan teslim',
		'blogname' => 'Mağaza', 'admin_email' => 'Mağaza', 'woocommerce_store_address' => 'Mağaza',
		'woocommerce_store_city' => 'Mağaza', 'woocommerce_store_postcode' => 'Mağaza',
		'woocommerce_default_country' => 'Mağaza', 'woocommerce_stock_email_recipient' => 'Bildirimler',
		'woocommerce_hide_out_of_stock_items' => 'Ürünler',
	];
	private const LABELS = [
		'api_key' => 'API anahtarı', 'access_token' => 'Erişim anahtarı', 'password' => 'Parola',
		'encryption_key' => 'Şifreleme anahtarı', 'webhook_secret' => 'Bildirim anahtarı',
		'background_color' => 'Arka plan', 'text_color' => 'Metin rengi',
		'quiet_hours_start' => 'Sessiz saat başlangıcı', 'quiet_hours_end' => 'Sessiz saat bitişi',
		'limit' => 'Sınır', 'days' => 'Gün', 'enabled' => 'Durum', 'on' => 'Durum', 'active' => 'Durum', 'store_app_enabled' => 'Mağaza paneli',
		'admin_phone' => 'Bildirim telefonu', 'whatsapp' => 'WhatsApp', 'phone' => 'Telefon',
		'email' => 'E-posta', 'admin_email' => 'E-posta', 'blogname' => 'Mağaza adı',
		'address' => 'Adres', 'seller_address' => 'Adres', 'seller_phone' => 'Telefon',
		'seller_email' => 'E-posta', 'seller_legal_name' => 'Satıcı adı', 'seller_tax_number' => 'Vergi numarası',
		'seller_tax_office' => 'Vergi dairesi', 'company_tax' => 'Vergi numarası', 'company_name' => 'Unvan',
		'woocommerce_store_address' => 'Adres', 'woocommerce_store_city' => 'İlçe',
		'woocommerce_store_postcode' => 'Posta kodu', 'woocommerce_default_country' => 'Şehir',
		'woocommerce_stock_email_recipient' => 'Stok bildirimi', 'woocommerce_hide_out_of_stock_items' => 'Stoksuzları gizle',
		'accent_color' => 'Vurgu rengi', 'primary_color' => 'Ana renk', 'menu_design' => 'Menü görünümü',
		'account_design' => 'Hesap görünümü', 'site_experience' => 'Site türü', 'templates' => 'Şablonlar',
		'quiet_hours_enabled' => 'Sessiz saatler', 'valid_days' => 'Geçerlilik süresi',
		'catalog_mode' => 'Katalog', 'show_product' => 'Üründe göster', 'show_floating' => 'Sabit düğme',
		'hide_price' => 'Fiyatı gizle', 'account_projects_enabled' => 'Projeler', 'notify_customer' => 'Müşteriye haber ver',
	];
	private const SECRET = '/pass|pwd|secret|token|key|auth|credential|salt|signature|bearer|private|parola|sifre|password|twilio_sid|encrypt|webhook|client_id|merchant_id|username/i';
	private const PERSONAL = '/phone|mobile|tel|email|mail|address|street|district|region|country|city|postcode|tax|tckn|vkn|mersis|whatsapp|iban|identity|recipient|company|seller|blogname|contact|area_lat|area_lon/i';

	public static function boot(): void {
		add_action( 'updated_option', [ self::class, 'changed' ], 10, 3 );
		add_action( 'added_option', static function ( $name, $value ) { self::changed( $name, null, $value ); }, 10, 2 );
		add_action( 'admin_menu', static function () {
			add_management_page( 'Ayar geçmişi', 'Codela ayar geçmişi', 'manage_options', 'codela-setting-history', [ self::class, 'page' ] );
		} );
	}

	/** Join the existing panel entry and avoid a second entry when the same request changes several settings. */
	public static function begin(): ?array {
		$previous = self::$panel;
		self::$panel = [];
		return $previous;
	}

	public static function finish( ?array $previous ): array {
		$changes = self::$panel ?? [];
		self::$panel = $previous;
		return $changes;
	}

	private static function words( string $name ): string {
		return ucfirst( str_replace( [ '_', '-' ], ' ', $name ) );
	}

	private static function group( string $name ): string {
		if ( isset( self::NAMES[ $name ] ) ) {
			return self::NAMES[ $name ];
		}
		if ( preg_match( '/^codela_([a-z][a-z0-9_]{0,60})_settings$/D', $name, $found ) ) {
			$slug = str_replace( '_', '-', $found[1] );
			$module = \Codela\Core\ModuleRegistry::instance()->get( $slug );
			return $module ? wp_strip_all_tags( (string) ( $module['name'] ?? self::words( $slug ) ) ) : 'Özellik';
		}
		return '';
	}

	private static function unpack( string $name, $value ): array {
		if ( null === $value || false === $value ) {
			return [];
		}
		if ( in_array( $name, [ 'codela_active_modules', 'codela_disabled_modules' ], true ) ) {
			$modules = [];
			foreach ( (array) $value as $slug ) {
				if ( is_string( $slug ) && \Codela\Core\ModuleRegistry::instance()->get( $slug ) ) {
					$modules[ $slug ] = true;
				}
			}
			return $modules;
		}
		if ( is_string( $value ) && str_starts_with( $value, 'b64:' ) ) {
			return codela_b64_unserialize( $value );
		}
		return is_array( $value ) ? $value : [ $name => $value ];
	}

	/** Positive list only. A new field, free text, nested object or unknown string has no stored value. */
	private static function safe( string $key, $value ): ?string {
		if ( preg_match( self::SECRET, $key ) ) {
			return null;
		}
		if ( null === $value || '' === $value ) {
			return 'Boş';
		}
		if ( preg_match( self::PERSONAL, $key ) ) {
			return '•••';
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$text = (string) $value;
		if ( is_bool( $value ) || preg_match( '/^(enabled|active|on|show_[a-z_]+|hide_[a-z_]+|[a-z_]+_enabled|notify_customer|catalog_mode|woocommerce_hide_out_of_stock_items)$/D', $key ) ) {
			return match ( $text ) {
				'yes', 'on', '1' => 'Açık',
				'no', 'off', '0', '' => 'Kapalı',
				default => null,
			};
		}
		if ( in_array( $key, [ 'accent_color', 'primary_color', 'background_color', 'text_color' ], true ) && preg_match( '/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/iD', $text ) ) {
			return $text;
		}
		if ( in_array( $key, [ 'quiet_hours_start', 'quiet_hours_end', 'valid_days', 'limit', 'days' ], true ) && preg_match( '/^[0-9]{1,4}$/D', $text ) ) {
			return $text;
		}
		if ( in_array( $key, [ 'menu_design', 'account_design', 'site_experience' ], true ) ) {
			return [ 'standard' => 'Standart', 'editorial' => 'Editoryal', 'agency' => 'Ajans', 'commerce' => 'Mağaza' ][ $text ] ?? null;
		}
		return null;
	}

	public static function changed( $name, $old, $new ): void {
		if ( self::$busy || ! is_string( $name ) || ( null === self::$panel && ! is_admin() ) || ! did_action( 'wp_loaded' ) || wp_doing_cron() ) {
			return;
		}
		self::$busy = true;
		try {
			if ( ! get_current_user_id() || ( null === self::$panel && ! current_user_can( 'manage_options' ) ) ) {
				return;
			}
			$group = self::group( $name );
			if ( '' === $group ) {
				return;
			}
			$before = self::unpack( $name, $old );
			$after  = self::unpack( $name, $new );
			$changes = [];
			foreach ( array_keys( $before + $after ) as $key ) {
				$a = $before[ $key ] ?? null;
				$b = $after[ $key ] ?? null;
				if ( $a === $b ) {
					continue;
				}
				// Never expose arbitrary array indexes as labels.
				$key = is_string( $key ) && preg_match( '/^[a-z][a-z_-]{0,59}$/D', $key ) ? $key : 'other';
				$label = self::LABELS[ $key ] ?? ( preg_match( self::SECRET, $key ) ? 'Gizli bilgi' : 'Diğer' );
				if ( in_array( $name, [ 'codela_active_modules', 'codela_disabled_modules' ], true ) ) {
					$module = \Codela\Core\ModuleRegistry::instance()->get( $key );
					$label = wp_strip_all_tags( (string) ( $module['name'] ?? 'Özellik' ) );
				}
				$left  = self::safe( $key, $a );
				$right = self::safe( $key, $b );
				$change = [ 'group' => $group, 'label' => $label ];
				$changes[] = null === $left || null === $right
					? $change + [ 'status' => 'Değişti' ]
					: $change + [ 'before' => $left, 'after' => $right ];
			}
			if ( ! $changes ) {
				return;
			}
			if ( null !== self::$panel ) {
				self::$panel = array_merge( self::$panel, $changes );
			} else {
				StoreAppHistory::write( get_current_user_id(), 'setting', 0, [ 'changes' => $changes ] );
			}
		} catch ( \Throwable $problem ) {
			// Logging must neither stop the save nor send option values to the error log.
		} finally {
			self::$busy = false;
		}
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$rows = StoreAppHistory::rows( 'at > %d AND info LIKE %s', [ time() - StoreAppHistory::DAYS * DAY_IN_SECONDS, '%"changes":%' ], '*', 'ORDER BY id DESC LIMIT 31 OFFSET ' . ( 30 * ( $page - 1 ) ) );
		echo '<div class="wrap"><h1>Codela ayar geçmişi</h1><p>Son 90 gün içindeki ayar değişiklikleri. Geçmişte en çok 5.000 işlem tutulur.</p>';
		if ( ! $rows ) {
			echo '<p>Henüz bir ayar değişikliği yok.</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Zaman ve kişi</th><th>Ayar</th><th>Değişiklik</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, 30 ) as $row ) {
			$person = get_userdata( (int) $row->who );
			foreach ( json_decode( (string) $row->info, true )['changes'] ?? [] as $change ) {
				$words = $change['status'] ?? ( $change['before'] . ' → ' . $change['after'] );
				echo '<tr><td>' . esc_html( wp_date( 'd.m.Y H:i', (int) $row->at ) ) . '<br>' . esc_html( $person->display_name ?? 'Eski ekip üyesi' ) . '</td>';
				echo '<td>' . esc_html( $change['group'] . ' · ' . $change['label'] ) . '</td><td>' . esc_html( $words ) . '</td></tr>';
			}
		}
		echo '</tbody></table><p>';
		foreach ( [ -1 => 'Daha yeni', 1 => 'Daha eski' ] as $step => $label ) {
			if ( $page + $step > 0 && ( $step < 0 || count( $rows ) > 30 ) ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( [ 'page' => 'codela-setting-history', 'paged' => $page + $step ], admin_url( 'tools.php' ) ) ) . '">' . esc_html( $label ) . '</a> ';
			}
		}
		echo '</p></div>';
	}
}
