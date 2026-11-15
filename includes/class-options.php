<?php
/**
 * Options read in several places, and safe changes to options that several requests may
 * change at once.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Options {

	/**
	 * The taxonomies enabled for locations in Settings → General.
	 *
	 * @since 1.0.0
	 * @return string[]
	 */
	public static function enabled_taxonomies(): array {
		return array_values( array_filter( (array) get_option( 'atcf_enabled_taxonomies', array( ATCF_LOCATION_TAXONOMY ) ), 'is_string' ) );
	}

	/**
	 * Whether As the Crow Flies' location features are enabled for a taxonomy: enabled in
	 * Settings, unless the atcf_taxonomy_enabled filter says otherwise.
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public static function is_taxonomy_enabled( string $taxonomy ): bool {
		if ( '' === $taxonomy ) {
			return false;
		}

		/**
		 * Filters whether As the Crow Flies' location features are enabled for a taxonomy.
		 *
		 * @since 1.0.0
		 * @param bool   $enabled  Whether the taxonomy is enabled in Settings.
		 * @param string $taxonomy Taxonomy slug.
		 */
		return (bool) apply_filters( 'atcf_taxonomy_enabled', in_array( $taxonomy, self::enabled_taxonomies(), true ), $taxonomy );
	}

	/**
	 * Whether locations may leave the site: addresses and coordinates in visitor output
	 * (REST, shortcodes, blocks) and in the data other plugins publish (HyperTaxonomy's
	 * REST field and term meta, TermConnect's address identifiers, WP-SKOS). When off,
	 * locations are still used to filter and sort by distance; visitors see the terms,
	 * labels, cities and distances, without street addresses, postal codes, coordinates
	 * or directions links (Settings → As the Crow Flies → Advanced → Share location data).
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function shares_locations(): bool {
		return (bool) get_option( 'atcf_share_locations', true );
	}

	/**
	 * The first save of Share location data: fires atcf_location_sharing_changed when it
	 * turns sharing off (sharing is on until the option exists).
	 *
	 * @since 1.0.0
	 * @param string $option Option name.
	 * @param mixed  $value  Saved value.
	 */
	public static function on_share_locations_added( $option, $value ): void {
		self::on_share_locations_updated( true, $value );
	}

	/**
	 * Fire atcf_location_sharing_changed when Share location data changes.
	 *
	 * @since 1.0.0
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public static function on_share_locations_updated( $old_value, $value ): void {
		if ( (bool) $old_value === (bool) $value ) {
			return;
		}
		/**
		 * Fires when Share location data is turned on or off, so that plugins publishing
		 * locations or address identifiers can add or withdraw them.
		 *
		 * @since 1.0.0
		 * @param bool $shared Whether location data is now shared.
		 */
		do_action( 'atcf_location_sharing_changed', (bool) $value );
	}

	/**
	 * The countries with postal code data, and whether each is turned on (Settings →
	 * Postal Codes): the bundled US data first, then imported countries in import order.
	 *
	 * @since 1.0.0
	 * @return array<string, bool> Uppercase ISO 3166-1 alpha-2 code => turned on.
	 */
	public static function postal_code_countries(): array {
		$countries = array( 'US' => (bool) get_option( 'atcf_us_centroids_enabled', 1 ) );
		foreach ( (array) get_option( 'atcf_country_centroids', array() ) as $code => $data ) {
			$countries[ strtoupper( (string) $code ) ] = ! empty( $data['enabled'] );
		}
		return $countries;
	}

	/**
	 * An option's current value in the database. get_option() serves the value cached when the
	 * request first read it (all autoloaded options load at its start), which another request
	 * may have changed since; a change based on that value would undo theirs.
	 *
	 * @since 1.0.0
	 * @param string $option  Option name.
	 * @param mixed  $default_value Value when the option doesn't exist.
	 * @return mixed
	 */
	public static function get_fresh( string $option, $default_value = false ) {
		wp_cache_delete( $option, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $option ] ) ) {
			unset( $notoptions[ $option ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
		if ( array_key_exists( $option, wp_load_alloptions() ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
		return get_option( $option, $default_value );
	}

	/**
	 * Change an option safely when other requests may change it too: under a lock (a MySQL
	 * user lock, one per option and site), read its current value, apply $change, and save
	 * the result. Without the lock (another request kept it for 10 seconds), it goes ahead
	 * anyway, from the current value.
	 *
	 * @since 1.0.0
	 * @param string   $option  Option name.
	 * @param callable $change  Receives the current value; returns the new value, or null to
	 *                          leave the option as it is.
	 * @param mixed    $default_value Value when the option doesn't exist.
	 */
	public static function update_locked( string $option, callable $change, $default_value = array() ): void {
		global $wpdb;
		$lock   = substr( 'atcf_' . md5( DB_NAME . '|' . $wpdb->prefix ) . '_' . $option, 0, 64 );
		$locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 10 ) );
		try {
			$value = $change( self::get_fresh( $option, $default_value ) );
			if ( null !== $value ) {
				update_option( $option, $value );
			}
		} finally {
			if ( $locked ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}
	}
}
