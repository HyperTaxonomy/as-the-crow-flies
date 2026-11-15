<?php
/**
 * Writing to the PHP error log.
 *
 * @package AsCrowFlies
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one place As the Crow Flies writes to the PHP error log.
 *
 * @since 1.0.0
 */
class ATCF_Log {

	/**
	 * Log a failure (a write that didn't happen, an API error). Always logged.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message What failed.
	 */
	public static function error( string $message ): void {
		error_log( '[ATCF] ' . $message );
	}

	/**
	 * Log progress for debugging. Logged only when WP_DEBUG and WP_DEBUG_LOG are on.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message What happened.
	 */
	public static function debug( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			self::error( $message );
		}
	}
}
