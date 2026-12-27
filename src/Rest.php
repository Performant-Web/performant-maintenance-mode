<?php
/**
 * The REST routes the admin screen uses: mode, private link and settings (SPEC §9, flow 7, CORE C4).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers performant-maintenance/v1. Every route needs manage_options; cookie auth checks the wp_rest nonce.
 */
final class Rest {

	public const NAMESPACE = 'performant-maintenance/v1';

	/**
	 * Hook the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Add the routes.
	 */
	public static function routes(): void {
		$can = array( self::class, 'can_manage' );

		register_rest_route(
			self::NAMESPACE,
			'/mode',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'set_mode' ),
				'permission_callback' => $can,
				'args'                => array(
					'mode' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'check' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'replace_token' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_settings' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save_settings' ),
					'permission_callback' => $can,
					'args'                => self::settings_args(),
				),
			)
		);
	}

	/**
	 * Only people who manage the site.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /mode.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_mode( WP_REST_Request $request ) {
		$result = Mode::set( (string) $request['mode'] );
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		return rest_ensure_response(
			array(
				'mode'                => Mode::current(),
				'switched_on_at'      => Mode::switched_on_at(),
				'maintenance_overdue' => Mode::maintenance_overdue(),
			)
		);
	}

	/**
	 * POST /check: always 200; "couldn't check" is a result, not an error.
	 *
	 * @return WP_REST_Response
	 */
	public static function check(): WP_REST_Response {
		$result            = VisitorCheck::run();
		$result['message'] = VisitorCheck::message( $result );
		return rest_ensure_response( $result );
	}

	/**
	 * POST /token.
	 *
	 * @return WP_REST_Response
	 */
	public static function replace_token(): WP_REST_Response {
		return rest_ensure_response( array( 'link' => Bypass::replace_token() ) );
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings(): WP_REST_Response {
		return rest_ensure_response( self::public_settings( Settings::get() ) );
	}

	/**
	 * POST /settings: a partial object; nothing is saved if any field is invalid.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$partial = array_intersect_key( $request->get_params(), self::settings_args() );
		$saved   = Settings::update( $partial );
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
		return rest_ensure_response( self::public_settings( $saved ) );
	}

	/**
	 * Settings as the screen sees them: no mode state, plus the private link.
	 *
	 * @param array<string, mixed> $settings From Settings.
	 * @return array<string, mixed>
	 */
	private static function public_settings( array $settings ): array {
		unset( $settings['mode'], $settings['switched_on_at'] );
		$settings['window_start'] = Schedule::format( (int) $settings['window_start'] );
		$settings['window_end']   = Schedule::format( (int) $settings['window_end'] );
		$settings['link']         = Bypass::link();
		return $settings;
	}

	/**
	 * Every writable key with its type, so WordPress validates before the callback (C4).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function settings_args(): array {
		$text  = array( 'type' => 'string' );
		$int   = array( 'type' => 'integer' );
		$bool  = array( 'type' => 'boolean' );
		$items = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		return array(
			'heading'           => $text,
			'text'              => $text,
			'logo_id'           => $int,
			'background_id'     => $int,
			'background_color'  => $text,
			'accent_color'      => $text,
			'sign_in_link'      => $bool,
			'login_form'        => $bool,
			'roles'             => $items,
			'token'             => $text,
			'paths'             => $items,
			'retry_after_hours' => $int,
			'keep_data'         => $bool,
			'window_start'      => $text,
			'window_end'        => $text,
		);
	}
}
