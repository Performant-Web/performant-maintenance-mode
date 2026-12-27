<?php
/**
 * The one settings option: defaults, sanitisation and validation (SPEC §9, F3, §13).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Error;

/**
 * Reads and writes perfmaint_settings. Mode and switched_on_at are written only through Mode.
 */
final class Settings {

	public const OPTION = 'perfmaint_settings';

	public const MAX_HEADING    = 200;
	public const MAX_TEXT       = 2000;
	public const MAX_PATHS      = 50;
	public const MAX_PATH_CHARS = 200;
	public const MAX_BYTES      = 4096;

	/**
	 * Keys that must be written by their own component, never through update().
	 */
	private const RESERVED = array( 'mode', 'switched_on_at' );

	/**
	 * Tags allowed in the page text (SPEC F3): bold, links and line breaks.
	 */
	public const TEXT_TAGS = array(
		'strong' => array(),
		'b'      => array(),
		'a'      => array( 'href' => true ),
		'br'     => array(),
	);

	/**
	 * Every stored key with its default. Keep this the only list of keys.
	 */
	public const DEFAULTS = array(
		'mode'              => 'live',
		'switched_on_at'    => 0,
		'heading'           => '',
		'text'              => '',
		'logo_id'           => 0,
		'background_id'     => 0,
		'background_color'  => '',
		'accent_color'      => '',
		'sign_in_link'      => false,
		'login_form'        => false,
		'roles'             => array(),
		'token'             => '',
		'paths'             => array(),
		'retry_after_hours' => 1,
		'keep_data'         => false,
		'window_start'      => 0,
		'window_end'        => 0,
	);

	/**
	 * The stored settings, with defaults for anything missing.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? array_intersect_key( $stored, self::DEFAULTS ) : array();

		return array_merge( self::DEFAULTS, $stored );
	}

	/**
	 * Sanitise and save the given keys. Nothing is saved if any value is invalid.
	 *
	 * @param array<string, mixed> $partial Keys to change; unknown and reserved keys are ignored.
	 * @return array<string, mixed>|WP_Error The full settings after saving, or the first invalid field.
	 */
	public static function update( array $partial ) {
		$clean = array();
		foreach ( $partial as $key => $value ) {
			if ( ! array_key_exists( $key, self::DEFAULTS ) || in_array( $key, self::RESERVED, true ) ) {
				continue;
			}
			$result = self::sanitize_field( (string) $key, $value );
			if ( $result instanceof WP_Error ) {
				return $result;
			}
			$clean[ $key ] = $result;
		}

		$merged = array_merge( self::get(), $clean );
		if ( $merged['window_start'] > 0 && $merged['window_end'] > 0 && $merged['window_end'] <= $merged['window_start'] ) {
			return Schedule::end_before_start();
		}
		$size = strlen( serialize( $merged ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Measuring the stored size.
		if ( $size > self::MAX_BYTES ) {
			return self::too_large( $size );
		}
		update_option( self::OPTION, $merged, true );
		if ( array_key_exists( 'window_start', $clean ) || array_key_exists( 'window_end', $clean ) ) {
			Schedule::reschedule();
		}

		return $merged;
	}

	/**
	 * Save the reserved keys (mode and switched-on time). Only Mode calls this; update() never writes them.
	 *
	 * @param array<string, mixed> $values Keys 'mode' and 'switched_on_at'; anything else is ignored.
	 */
	public static function write_reserved( array $values ): void {
		$state = array_intersect_key( $values, array_flip( self::RESERVED ) );
		update_option( self::OPTION, array_merge( self::get(), $state ), true );
	}

	/**
	 * Clean one value, or return the error for it.
	 *
	 * @param string $key   The setting's key.
	 * @param mixed  $value The submitted value.
	 * @return mixed|WP_Error
	 */
	private static function sanitize_field( string $key, $value ) {
		return match ( $key ) {
			'heading'           => self::clean_heading( $value ),
			'text'              => self::clean_text( $value ),
			'logo_id', 'background_id' => absint( $value ),
			'background_color', 'accent_color' => self::clean_colour( $key, $value ),
			'sign_in_link', 'login_form', 'keep_data' => filter_var( $value, FILTER_VALIDATE_BOOLEAN ),
			'roles'             => self::clean_roles( $value ),
			'token'             => self::clean_token( $value ),
			'paths'             => self::clean_paths( $value ),
			'retry_after_hours' => self::clean_retry_hours( $value ),
			'window_start', 'window_end' => Schedule::parse( $key, $value ),
			default             => $value,
		};
	}

	/**
	 * Plain text, no tags, at most 200 characters.
	 *
	 * @param mixed $value Submitted heading.
	 * @return string|WP_Error
	 */
	private static function clean_heading( $value ) {
		if ( ! is_string( $value ) ) {
			return self::invalid( 'heading', __( 'The heading must be text.', 'performant-maintenance-mode' ) );
		}
		$heading = sanitize_text_field( $value );
		if ( mb_strlen( $heading ) > self::MAX_HEADING ) {
			/* translators: %d: maximum number of characters. */
			return self::invalid( 'heading', sprintf( __( 'The heading can be at most %d characters.', 'performant-maintenance-mode' ), self::MAX_HEADING ) );
		}
		return $heading;
	}

	/**
	 * Keeps only the allowed tags; line breaks are kept as newlines.
	 *
	 * @param mixed $value Submitted text.
	 * @return string|WP_Error
	 */
	private static function clean_text( $value ) {
		if ( ! is_string( $value ) ) {
			return self::invalid( 'text', __( 'The text must be text.', 'performant-maintenance-mode' ) );
		}
		$text = wp_kses( str_replace( "\r\n", "\n", $value ), self::TEXT_TAGS );
		if ( mb_strlen( $text ) > self::MAX_TEXT ) {
			/* translators: %d: maximum number of characters. */
			return self::invalid( 'text', sprintf( __( 'The text can be at most %d characters.', 'performant-maintenance-mode' ), self::MAX_TEXT ) );
		}
		return $text;
	}

	/**
	 * A hex colour, or empty for the theme's default.
	 *
	 * @param string $key   Field name, for the error.
	 * @param mixed  $value Submitted colour: '' or a hex colour.
	 * @return string|WP_Error
	 */
	private static function clean_colour( string $key, $value ) {
		if ( '' === $value ) {
			return '';
		}
		$colour = is_string( $value ) ? sanitize_hex_color( $value ) : null;
		if ( null === $colour ) {
			return self::invalid( $key, __( 'Use a hex colour such as #1a2b3c, or leave it empty.', 'performant-maintenance-mode' ) );
		}
		return $colour;
	}

	/**
	 * Role slugs other than administrator that exist on this site; anything else is dropped.
	 *
	 * @param mixed $value Submitted role slugs.
	 * @return string[]|WP_Error
	 */
	private static function clean_roles( $value ) {
		if ( ! is_array( $value ) ) {
			return self::invalid( 'roles', __( 'The roles must be a list.', 'performant-maintenance-mode' ) );
		}
		$roles = array();
		foreach ( $value as $role ) {
			$slug = is_string( $role ) ? sanitize_key( $role ) : '';
			if ( 'administrator' !== $slug && '' !== $slug && wp_roles()->is_role( $slug ) ) {
				$roles[] = $slug;
			}
		}
		return array_values( array_unique( $roles ) );
	}

	/**
	 * Empty, or exactly 32 letters and digits.
	 *
	 * @param mixed $value Submitted token.
	 * @return string|WP_Error
	 */
	private static function clean_token( $value ) {
		if ( '' === $value || ( is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $value ) ) ) {
			return $value;
		}
		return self::invalid( 'token', __( 'The private link token must be 32 letters and digits.', 'performant-maintenance-mode' ) );
	}

	/**
	 * Up to 50 non-empty path strings, matched as text.
	 *
	 * @param mixed $value Submitted paths.
	 * @return string[]|WP_Error
	 */
	private static function clean_paths( $value ) {
		if ( ! is_array( $value ) || count( $value ) > self::MAX_PATHS ) {
			/* translators: %d: maximum number of paths. */
			return self::invalid( 'paths', sprintf( __( 'Use a list of at most %d paths.', 'performant-maintenance-mode' ), self::MAX_PATHS ) );
		}
		$paths = array();
		foreach ( $value as $path ) {
			$path = is_string( $path ) ? trim( sanitize_text_field( $path ) ) : '';
			if ( '' === $path ) {
				continue;
			}
			if ( mb_strlen( $path ) > self::MAX_PATH_CHARS ) {
				/* translators: %d: maximum number of characters per path. */
				return self::invalid( 'paths', sprintf( __( 'Each path can be at most %d characters.', 'performant-maintenance-mode' ), self::MAX_PATH_CHARS ) );
			}
			$paths[] = $path;
		}
		return array_values( array_unique( $paths ) );
	}

	/**
	 * Whole hours from 1 to 48 (SPEC F2: 48 hours is the warning point).
	 *
	 * @param mixed $value Submitted hours.
	 * @return int|WP_Error
	 */
	private static function clean_retry_hours( $value ) {
		$range = array(
			'options' => array(
				'min_range' => 1,
				'max_range' => 48,
			),
		);
		$hours = filter_var( $value, FILTER_VALIDATE_INT, $range );
		if ( false === $hours ) {
			return self::invalid( 'retry_after_hours', __( 'Retry-After must be between 1 and 48 hours.', 'performant-maintenance-mode' ) );
		}
		return $hours;
	}

	/**
	 * The error shape the REST and CLI layers return (CORE C4).
	 *
	 * @param string $field   The field that failed.
	 * @param string $message A message for the person who submitted it.
	 * @return WP_Error
	 */
	private static function invalid( string $field, string $message ): WP_Error {
		return new WP_Error(
			'perfmaint_invalid',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}

	/**
	 * The error for a save that would break the SPEC §9 storage budget.
	 *
	 * @param int $size Bytes the option would take.
	 * @return WP_Error
	 */
	private static function too_large( int $size ): WP_Error {
		return new WP_Error(
			'perfmaint_too_large',
			sprintf(
				/* translators: 1: size in bytes, 2: maximum size in bytes. */
				__( 'These settings take %1$d bytes and the limit is %2$d. Shorten the page text or the list of open paths.', 'performant-maintenance-mode' ),
				$size,
				self::MAX_BYTES
			),
			array(
				'status' => 400,
				'size'   => $size,
				'limit'  => self::MAX_BYTES,
			)
		);
	}
}
