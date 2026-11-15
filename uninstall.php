<?php
/**
 * Uninstall script for As the Crow Flies.
 *
 * Runs when the plugin is deleted via the WordPress admin. Plugin settings are
 * always removed. The location tables, centroid data and Location terms are only
 * deleted when the user has explicitly enabled "Delete data on uninstall" in
 * Settings → As the Crow Flies → Advanced.
 *
 * @package AsCrowFlies
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's settings, caches and cron event, and its tables and Location terms when Delete data on uninstall is on.
 *
 * @since 1.0.0
 */
function atcf_uninstall_cleanup() {
	global $wpdb;

	$delete_data = (bool) get_option( 'atcf_delete_on_uninstall', false );

	// Always remove the capability from every role. Deactivation removes it from
	// administrators and editors; another role may have been given it since.
	foreach ( wp_roles()->role_objects as $atcf_role ) {
		if ( $atcf_role->has_cap( 'manage_term_locations' ) ) {
			$atcf_role->remove_cap( 'manage_term_locations' );
		}
	}

	// Always remove plugin settings and version.
	$options = array(
		'atcf_db_version',
		'atcf_distance_units',
		'atcf_location_match_radius',
		'atcf_location_match_mode',
		'atcf_match_require_label_address',
		'atcf_match_require_label_coords',
		'atcf_ip_geo_provider',
		'atcf_ip_geo_enabled',
		'atcf_ip_geo_ttl',
		'atcf_fallback_location',
		'atcf_conflict_address',
		'atcf_conflict_label',
		'atcf_conflict_coords',
		'atcf_share_locations',
		'atcf_directions_provider',
		'atcf_delete_on_uninstall',
		'atcf_menu_below_posts',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Always clear the cron events: geocoding, and a background US centroid import that
	// hasn't run yet.
	wp_clear_scheduled_hook( 'atcf_geocode_pending' );
	wp_clear_scheduled_hook( 'atcf_import_us_centroids' );

	// Always remove all ATCF transients (IP geolocation cache, country list cache).
	$t  = $wpdb->esc_like( '_transient_atcf_' ) . '%';
	$tt = $wpdb->esc_like( '_transient_timeout_atcf_' ) . '%';
	$wpdb->query( $wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$t, $tt
	) );

	// Only drop tables and centroid data, with the options that describe them, if the
	// user opted in.
	if ( $delete_data ) {
		delete_option( 'atcf_us_centroids_imported' );
		delete_option( 'atcf_us_centroids_enabled' );
		delete_option( 'atcf_country_centroids' );
		delete_option( 'atcf_enabled_taxonomies' );
		delete_option( 'atcf_location_post_types' );

		// The built-in Location taxonomy's terms. The plugin isn't loaded here, so the
		// taxonomy is registered just long enough for wp_delete_term(), which also removes
		// the terms' assignments to posts. Its name is ATCF_LOCATION_TAXONOMY in the main
		// plugin file, which isn't loaded either.
		$location_taxonomy = 'atcf_location';
		register_taxonomy( $location_taxonomy, array() );
		$location_terms = get_terms( array(
			'taxonomy'   => $location_taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		) );
		if ( is_array( $location_terms ) ) {
			foreach ( $location_terms as $location_term_id ) {
				wp_delete_term( (int) $location_term_id, $location_taxonomy );
			}
		}
		unregister_taxonomy( $location_taxonomy );

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'atcf_locations' ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'atcf_postal_centroids' ) );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array(
		'number' => 0,
		'fields' => 'ids',
	) ) as $atcf_site_id ) {
		switch_to_blog( $atcf_site_id );
		atcf_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	atcf_uninstall_cleanup();
}

// uninstall.php is included inside a function, so $wpdb needs declaring here too.
global $wpdb;

// Screen Options choices WordPress saved for the plugin's two location screens (user
// meta is shared by every site of a network, so this runs once).
$wpdb->query( $wpdb->prepare(
	"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
	'manage%' . $wpdb->esc_like( 'atcf-locations' ) . '%' . $wpdb->esc_like( 'columnshidden' )
) );

// Once, after all sites: on a network, flushing per site would empty a shared object
// cache again and again.
wp_cache_flush();
