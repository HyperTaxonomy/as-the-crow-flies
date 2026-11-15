<?php
/**
 * The built-in Location taxonomy (atcf_location): a flat, tag-like taxonomy for posts, with
 * archives at /location/{term}/ and the REST base "location". Each Location term can have
 * locations like a term of any other enabled taxonomy.
 *
 * It is registered while it is enabled in Settings → General (Enabled Taxonomies), which it is
 * on a new install; disabling it unregisters it and keeps its terms, their posts and their
 * locations.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Location_Taxonomy {

	/** Option: the post types the Location taxonomy is used for. */
	const POST_TYPES_OPTION = 'atcf_location_post_types';

	/** Post types on a new install. */
	const DEFAULT_POST_TYPES = array( 'post' );

	/**
	 * Hook the taxonomy's registration, and the rewrite rule refresh when it is enabled or
	 * disabled.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_taxonomy' ) );
		add_action( 'add_option_atcf_enabled_taxonomies', array( __CLASS__, 'refresh_rewrite_rules_on_add' ), 10, 0 );
		add_action( 'update_option_atcf_enabled_taxonomies', array( __CLASS__, 'refresh_rewrite_rules_on_update' ), 10, 2 );
	}

	/**
	 * Whether the Location taxonomy is enabled (and so registered).
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return ATCF_Options::is_taxonomy_enabled( ATCF_LOCATION_TAXONOMY );
	}

	/**
	 * The post types the Location taxonomy is used for: the setting, filtered.
	 *
	 * @since 1.0.0
	 * @return string[]
	 */
	public static function post_types(): array {
		$post_types = array_values( array_filter( (array) get_option( self::POST_TYPES_OPTION, self::DEFAULT_POST_TYPES ), 'is_string' ) );

		/**
		 * Filters the post types the built-in Location taxonomy is used for.
		 *
		 * @since 1.0.0
		 * @param string[] $post_types Post types chosen in Settings → General (default: post).
		 */
		return array_values( array_filter( (array) apply_filters( 'atcf_location_post_types', $post_types ), 'is_string' ) );
	}

	/**
	 * The archive URL base: "location", filtered.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function rewrite_slug(): string {
		/**
		 * Filters the URL base of Location archives (default "location", as in
		 * /location/main-office/). Rewrite rules are refreshed when the Location taxonomy is
		 * enabled or disabled; after changing this filter, save Settings → Permalinks.
		 *
		 * @since 1.0.0
		 * @param string $slug URL base.
		 */
		$slug = sanitize_title( (string) apply_filters( 'atcf_location_rewrite_slug', 'location' ) );
		return '' !== $slug ? $slug : 'location';
	}

	/**
	 * Where Location archives are, as shown in the settings: the archive URL base after the
	 * permalink front (e.g. /location/, or /blog/location/ on a network's main site), or the
	 * query string when the site uses plain permalinks.
	 *
	 * @since 1.0.0
	 * @return string Path relative to the site's home URL.
	 */
	public static function archive_base(): string {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() ) {
			return '/?' . ATCF_LOCATION_TAXONOMY . '=';
		}
		return $wp_rewrite->front . self::rewrite_slug() . '/';
	}

	/**
	 * The taxonomy's labels. They carry the context "Location taxonomy", so that a translation
	 * can name the taxonomy differently from the locations (addresses) the plugin attaches
	 * to terms.
	 *
	 * @since 1.0.0
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'name'                       => _x( 'Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'singular_name'              => _x( 'Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'menu_name'                  => _x( 'Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'name_admin_bar'             => _x( 'Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'search_items'               => _x( 'Search Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'popular_items'              => _x( 'Popular Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'all_items'                  => _x( 'All Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'edit_item'                  => _x( 'Edit Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'view_item'                  => _x( 'View Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'update_item'                => _x( 'Update Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'add_new_item'               => _x( 'Add New Location', 'Location taxonomy', 'as-the-crow-flies' ),
			'new_item_name'              => _x( 'New Location Name', 'Location taxonomy', 'as-the-crow-flies' ),
			'separate_items_with_commas' => _x( 'Separate locations with commas', 'Location taxonomy', 'as-the-crow-flies' ),
			'add_or_remove_items'        => _x( 'Add or remove locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'choose_from_most_used'      => _x( 'Choose from the most used locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'not_found'                  => _x( 'No locations found.', 'Location taxonomy', 'as-the-crow-flies' ),
			'no_terms'                   => _x( 'No locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'items_list_navigation'      => _x( 'Locations list navigation', 'Location taxonomy', 'as-the-crow-flies' ),
			'items_list'                 => _x( 'Locations list', 'Location taxonomy', 'as-the-crow-flies' ),
			'most_used'                  => _x( 'Most Used', 'Location taxonomy', 'as-the-crow-flies' ),
			'back_to_items'              => _x( '&larr; Go to Locations', 'Location taxonomy', 'as-the-crow-flies' ),
			'item_link'                  => _x( 'Location Link', 'Location taxonomy', 'as-the-crow-flies' ),
			'item_link_description'      => _x( 'A link to a location archive.', 'Location taxonomy', 'as-the-crow-flies' ),
		);
	}

	/**
	 * Register the Location taxonomy when it is enabled.
	 *
	 * Hook: init.
	 *
	 * @since 1.0.0
	 */
	public static function register_taxonomy(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		register_taxonomy(
			ATCF_LOCATION_TAXONOMY,
			self::post_types(),
			array(
				'labels'            => self::labels(),
				'description'       => __( 'Places that posts are tagged with. Each Location term can have one or more locations (addresses or coordinates).', 'as-the-crow-flies' ),
				'public'            => true,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_nav_menus' => true,
				'show_tagcloud'     => false,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rest_base'         => 'location',
				'query_var'         => ATCF_LOCATION_TAXONOMY,
				'rewrite'           => array( 'slug' => self::rewrite_slug() ),
			)
		);
	}

	/**
	 * Refresh the rewrite rules when the enabled taxonomies are saved through add_option().
	 * That happens on the first save, and also whenever the stored value equals the registered
	 * default (the Location taxonomy alone): update_option() then saves through add_option(),
	 * so unchecking Location from that state arrives here, not at the update hook. The
	 * previous value is not known here, so the rules are always refreshed.
	 *
	 * Hook: add_option_atcf_enabled_taxonomies.
	 *
	 * @since 1.0.0
	 */
	public static function refresh_rewrite_rules_on_add(): void {
		self::refresh_rewrite_rules();
	}

	/**
	 * Refresh the rewrite rules when the Location taxonomy is enabled or disabled.
	 *
	 * Hook: update_option_atcf_enabled_taxonomies.
	 *
	 * @since 1.0.0
	 * @param mixed $old_value Previous value.
	 * @param mixed $value     New value.
	 */
	public static function refresh_rewrite_rules_on_update( $old_value, $value ): void {
		if ( in_array( ATCF_LOCATION_TAXONOMY, (array) $old_value, true ) !== in_array( ATCF_LOCATION_TAXONOMY, (array) $value, true ) ) {
			self::refresh_rewrite_rules();
		}
	}

	/**
	 * Register or unregister the Location taxonomy to match the setting, then delete the
	 * rewrite rules so that WordPress rebuilds them. WordPress rebuilds missing rules on the
	 * next call that needs them, which can come later in the same request, so the
	 * registration has to match first.
	 *
	 * @since 1.0.0
	 * @param bool $deactivating Whether the plugin is being deactivated: the taxonomy is then
	 *                           unregistered whatever the setting.
	 */
	public static function refresh_rewrite_rules( bool $deactivating = false ): void {
		if ( ! $deactivating && self::is_enabled() ) {
			self::register_taxonomy();
		} elseif ( taxonomy_exists( ATCF_LOCATION_TAXONOMY ) ) {
			unregister_taxonomy( ATCF_LOCATION_TAXONOMY );
		}
		delete_option( 'rewrite_rules' );
	}
}
