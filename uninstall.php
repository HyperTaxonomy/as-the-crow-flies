<?php
/**
 * Uninstall script for As the Crow Flies.
 *
 * Runs when the plugin is deleted via the WordPress admin. Plugin settings are
 * always removed. The location tables and centroid data are only dropped when
 * the user has explicitly enabled "Delete all data on uninstall" in Settings →
 * As the Crow Flies → Advanced.
 *
 * @package AsCrowFlies
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's settings, caches and cron event, and its tables when Delete data on uninstall is on.
 *
 * @since 1.0.0
 */
function atcf_uninstall_cleanup() {
	global $wpdb;

	$delete_data = (bool) get_option( 'atcf_delete_on_uninstall', false );

	// Always remove plugin settings and version.
	$options = array(
		'atcf_db_version',
		'atcf_distance_units',
		'atcf_location_match_radius',
		'atcf_find_terms_radius',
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
		'atcf_expose_locations_api',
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
