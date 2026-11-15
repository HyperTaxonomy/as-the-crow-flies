<?php
/**
 * As the Crow Flies
 *
 * @package AsCrowFlies
 * @author  Eugene Weinstein
 * @license GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name: As the Crow Flies
 * Plugin URI:  https://github.com/HyperTaxonomy/as-the-crow-flies
 * Description: Proximity-based filtering of taxonomy-tagged content. Attach physical locations to taxonomy terms and let visitors filter by distance.
 * Version:     1.0.0
 * Author:      Eugene Weinstein
 * Author URI:  https://hypertaxonomy.org
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: as-the-crow-flies
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ATCF_VERSION', '1.0.0' );
define( 'ATCF_PLUGIN_FILE', __FILE__ );
define( 'ATCF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ATCF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ATCF_LOCATION_TAXONOMY', 'atcf_location' ); // The built-in Locations taxonomy; its URLs use /location/

// Load translations. Hooked on init (not plugins_loaded) per WordPress 6.7+ guidance.
add_action( 'init', static function () {
	load_plugin_textdomain( 'as-the-crow-flies', false, dirname( plugin_basename( ATCF_PLUGIN_FILE ) ) . '/languages' );
} );

require_once ATCF_PLUGIN_DIR . 'includes/class-log.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-options.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-location-taxonomy.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-activator.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-locations.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-distance.php';
require_once ATCF_PLUGIN_DIR . 'includes/visitor-location.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-geocoder.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-wp-query.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-upload.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-admin.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-location-ui.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-locations-page.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-settings-page.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-csv.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-blocks.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-locations-global.php';
require_once ATCF_PLUGIN_DIR . 'includes/class-ht-integration.php';

register_activation_hook( __FILE__, array( 'ATCF_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ATCF_Activator', 'deactivate' ) );
add_action( 'wp_initialize_site', array( 'ATCF_Activator', 'initialize_new_site' ), 20 );
add_action( ATCF_Activator::IMPORT_US_HOOK, array( 'ATCF_Activator', 'import_us_centroids' ) );

add_action( 'plugins_loaded', 'atcf_init' );

/**
 * Register the plugin's components.
 *
 * @since 1.0.0
 */
function atcf_init(): void {
	ATCF_Location_Taxonomy::register();
	ATCF_WP_Query::register();
	ATCF_REST_API::register();
	ATCF_Shortcodes::register();
	ATCF_Blocks::register();
	ATCF_HT_Integration::register();

	add_action( 'atcf_location_changed', array( 'ATCF_Admin', 'flush_location_caches' ) );
	add_action( 'add_option_atcf_share_locations', array( 'ATCF_Options', 'on_share_locations_added' ), 10, 2 );
	add_action( 'update_option_atcf_share_locations', array( 'ATCF_Options', 'on_share_locations_updated' ), 10, 2 );

	if ( is_admin() ) {
		add_action( 'admin_init', array( 'ATCF_Activator', 'maybe_upgrade' ) );
		ATCF_Admin::register();
		ATCF_Location_UI::register();
		ATCF_Locations_Page::register();
		ATCF_Settings_Page::register();
		ATCF_Locations_Global::register();
	}

	ATCF_Geocoder::register_cron();

	// Delete location rows when a term is permanently deleted.
	add_action( 'deleted_term', static function ( int $term_id, int $tt_id, string $taxonomy ): void {
		ATCF_Locations::delete_for_term( $term_id, $taxonomy );
	}, 10, 3 );

	// delete_term / deleted_term do not fire during bulk taxonomy operations.
	// delete_term_taxonomy fires before the term_taxonomy row is removed, so the
	// term still exists and term_id / taxonomy can be resolved from $tt_id.
	add_action( 'delete_term_taxonomy', static function ( int $tt_id ): void {
		$term = get_term_by( 'term_taxonomy_id', $tt_id );
		if ( $term instanceof WP_Term ) {
			ATCF_Locations::delete_for_term( $term->term_id, $term->taxonomy );
		}
	}, 10, 1 );
}
