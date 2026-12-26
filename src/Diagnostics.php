<?php
/**
 * The Copy diagnostics block: plain text for a support request, on the screen and in Site Health (CORE C8, SPEC F9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

/**
 * Builds the block. Nothing leaves the site; the user pastes it. No tokens, page text, paths, emails or user names.
 */
final class Diagnostics {

	public const SECTION = 'performant-maintenance-mode';

	/**
	 * Add the Site Health section. Admin requests only, so a front-end load does nothing (SPEC §6.8).
	 */
	public static function register(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'debug_information', array( self::class, 'site_health' ) );
	}

	/**
	 * Add our section to Tools → Site Health → Info.
	 *
	 * @param array<string, mixed> $info Core's sections.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( self::lines() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Maintenance Mode', 'performant-maintenance-mode' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The whole block, one "Label: value" per line.
	 *
	 * @return string
	 */
	public static function text(): string {
		$out = array();
		foreach ( self::lines() as $label => $value ) {
			$out[] = $label . ': ' . $value;
		}
		return implode( "\n", $out );
	}

	/**
	 * Label => value, in the order of the block.
	 *
	 * @return array<string, string>
	 */
	public static function lines(): array {
		$s    = Settings::get();
		$mode = Mode::current();

		return array_merge(
			self::environment(),
			array(
				'Mode'                    => $mode,
				'Switched on'             => $s['switched_on_at'] ? gmdate( 'Y-m-d H:i', (int) $s['switched_on_at'] ) . ' UTC' : '-',
				'Retry-After hours'       => (string) (int) $s['retry_after_hours'],
				'Roles let through'       => $s['roles'] ? implode( ', ', array_map( 'sanitize_key', (array) $s['roles'] ) ) : 'administrator only',
				'Private link'            => $s['token'] ? 'set' : 'not set',
				'Open paths'              => (string) count( (array) $s['paths'] ),
				'Heading'                 => $s['heading'] ? 'set' : 'default',
				'Text'                    => $s['text'] ? 'set' : 'default',
				'Logo'                    => $s['logo_id'] ? 'set' : 'default',
				'Background image'        => $s['background_id'] ? 'set' : 'default',
				'Background colour'       => self::colour_or_default( $s['background_color'] ),
				'Accent colour'           => self::colour_or_default( $s['accent_color'] ),
				'Sign in link'            => $s['sign_in_link'] ? 'yes' : 'no',
				'Keep data'               => $s['keep_data'] ? 'yes' : 'no',
				'Caches found'            => self::list_or_none( CachePurge::active() ),
				'WooCommerce Coming soon' => self::woo_state(),
				'Last check'              => self::last_check(),
				'Problems'                => self::problems(),
			)
		);
	}

	/**
	 * A saved colour as its hex value, or 'default' when nothing valid is saved.
	 *
	 * Empty input gives '' rather than null, so the test is on truthiness.
	 *
	 * @param mixed $value The stored colour.
	 * @return string
	 */
	private static function colour_or_default( $value ): string {
		$hex = sanitize_hex_color( (string) $value );
		return $hex ? $hex : 'default';
	}

	/**
	 * WordPress, server, plugin, theme and active plugins.
	 *
	 * @return array<string, string>
	 */
	private static function environment(): array {
		global $wpdb, $wp_version;

		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$theme  = wp_get_theme();

		return array(
			'WordPress version' => (string) $wp_version,
			'PHP version'       => PHP_VERSION,
			'Database server'   => (string) $wpdb->db_server_info(),
			'Web server'        => '' !== $server ? $server : 'unknown',
			'Multisite'         => is_multisite() ? 'yes' : 'no',
			'Home URL'          => self::origin( home_url() ),
			'Plugin version'    => PERFMAINT_VERSION,
			'Theme'             => trim( (string) $theme->get( 'Name' ) . ' ' . (string) $theme->get( 'Version' ) ),
			'Active plugins'    => self::active_plugins(),
		);
	}

	/**
	 * A comma-separated list, or "none" when empty.
	 *
	 * @param string[] $items Names.
	 * @return string
	 */
	private static function list_or_none( array $items ): string {
		return $items ? implode( ', ', $items ) : 'none';
	}

	/**
	 * Scheme and host of a URL.
	 *
	 * @param string $url Any URL.
	 * @return string
	 */
	private static function origin( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		return $parts['scheme'] . '://' . $parts['host'];
	}

	/**
	 * Active plugins with versions, network-active ones included on multisite.
	 *
	 * @return string
	 */
	private static function active_plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$names = array();
		foreach ( array_unique( $files ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$names[] = trim( $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] );
			}
		}
		return self::list_or_none( $names );
	}

	/**
	 * Whether WooCommerce's Coming soon mode is on (the screen's test).
	 *
	 * @return bool|null Null when WooCommerce is not active.
	 */
	private static function woo_on(): ?bool {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}
		return 'yes' === get_option( 'woocommerce_coming_soon' );
	}

	/**
	 * WooCommerce Coming soon as on, off or not active.
	 *
	 * @return string
	 */
	private static function woo_state(): string {
		$on = self::woo_on();
		if ( null === $on ) {
			return 'WooCommerce not active';
		}
		return $on ? 'on' : 'off';
	}

	/**
	 * The last stored check, with URLs in the cause cut to scheme and host.
	 *
	 * @return string
	 */
	private static function last_check(): string {
		$last = VisitorCheck::last();
		if ( ! $last ) {
			return 'none yet';
		}
		$cause = preg_replace_callback(
			'#https?://[^\s"\'<>]+#i',
			static fn( array $m ): string => self::origin( $m[0] ),
			(string) ( $last['cause'] ?? '' )
		);
		$bits  = array(
			'result ' . sanitize_key( (string) ( $last['result'] ?? '' ) ),
			'status ' . (int) ( $last['status'] ?? 0 ),
			'found page ' . ( ! empty( $last['found_page'] ) ? 'yes' : 'no' ),
			'caches ' . self::list_or_none( array_filter( (array) ( $last['caches'] ?? array() ), 'is_string' ) ),
			'checked ' . gmdate( 'Y-m-d H:i', (int) ( $last['checked_at'] ?? 0 ) ) . ' UTC',
		);
		if ( '' !== $cause ) {
			$bits[] = 'cause ' . sanitize_text_field( (string) $cause );
		}
		return implode( '; ', $bits );
	}

	/**
	 * What the plugin already detects, one line each with cause and fix.
	 *
	 * @return string
	 */
	private static function problems(): string {
		$found = array();
		if ( Mode::maintenance_overdue() ) {
			$found[] = 'Maintenance has been on for more than 48 hours. Google advises a 503 for a day or two at most. If the site will stay closed longer, switch to Coming soon.';
		}
		if ( true === self::woo_on() ) {
			$found[] = "WooCommerce's Coming soon mode is also on. While this plugin shows its page, visitors see ours.";
		}
		$last = VisitorCheck::last();
		if ( $last && VisitorCheck::WORKING !== ( $last['result'] ?? '' ) ) {
			$message = VisitorCheck::message( $last );
			$found[] = trim( $message['title'] . ' ' . $message['help'] );
		}
		return $found ? implode( ' | ', $found ) : 'none';
	}
}
