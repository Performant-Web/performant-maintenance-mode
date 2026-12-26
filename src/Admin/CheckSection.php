<?php
/**
 * The "What visitors see" box on Settings → Maintenance Mode: the last check's result and its Learn more link (SPEC F5, F2, §9).
 *
 * @package Performant\MaintenanceMode
 */

namespace Performant\MaintenanceMode\Admin;

use Performant\MaintenanceMode\VisitorCheck;

/**
 * Draws the check box; assets/settings-screen.js fills it in after a fresh check.
 */
final class CheckSection {

	/**
	 * The last result and the check button.
	 */
	public static function render(): void {
		$last  = VisitorCheck::last();
		$class = 'perfmaint-result';
		$inner = '<p>' . esc_html__( 'Not checked yet.', 'performant-maintenance-mode' ) . '</p>';

		if ( $last ) {
			$message = VisitorCheck::message( $last );
			$class  .= ' notice inline notice-' . self::notice_type( (string) ( $last['result'] ?? '' ) );
			$inner   = '<p><strong>' . esc_html( $message['title'] ) . '</strong></p>';
			if ( '' !== $message['help'] ) {
				$inner .= '<p>' . esc_html( $message['help'] ) . '</p>';
			}
			if ( '' !== $message['learn'] ) {
				$inner .= '<p>' . self::learn_link( $message['learn'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- learn_link() escapes.
			}
			/* translators: %s: how long ago, like "5 minutes". */
			$inner .= '<p class="description">' . esc_html( sprintf( __( 'Checked %s ago.', 'performant-maintenance-mode' ), human_time_diff( (int) ( $last['checked_at'] ?? time() ) ) ) ) . '</p>';
		}

		echo '<div id="perfmaint-check"><h2>' . esc_html__( 'What visitors see', 'performant-maintenance-mode' ) . '</h2>';
		echo '<div class="' . esc_attr( $class ) . '" role="status" aria-live="polite">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from escaped parts.
		echo '<p><button type="button" class="button" id="perfmaint-check-button">' . esc_html__( 'Check what visitors see', 'performant-maintenance-mode' ) . '</button><span class="spinner"></span></p></div>';
	}

	/**
	 * A "Learn more" link to a guide anchor; opens in a new tab without giving the guide a handle on this page.
	 *
	 * @param string $url The guide address with its anchor.
	 * @return string
	 */
	public static function learn_link( string $url ): string {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Learn more', 'performant-maintenance-mode' ) . '</a>';
	}

	/**
	 * The notice colour for a result.
	 *
	 * @param string $result One of the VisitorCheck results.
	 * @return string
	 */
	private static function notice_type( string $result ): string {
		if ( VisitorCheck::WORKING === $result ) {
			return 'success';
		}
		return VisitorCheck::COULD_NOT_CHECK === $result ? 'error' : 'warning';
	}
}
