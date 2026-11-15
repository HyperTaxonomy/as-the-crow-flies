<?php
/**
 * Admin integration: term edit panel and term list column.
 *
 * Hooks at priority 99 so ATCF's additions appear last, after any other
 * plugin's additions, without requiring awareness of other plugins.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Admin {

	/**
	 * A value from the page's query string, unslashed and sanitized as text.
	 *
	 * The admin screens read their state through this: screen, tab, filters, sorting,
	 * paging, and the notices a redirect passes on. Callers narrow the value further, with
	 * sanitize_key() or absint(). Handlers that change data verify their nonce before
	 * acting on what they read.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $key      Query-string key.
	 * @param string|null $fallback Returned when the key is absent; pass null to tell an
	 *                              absent key from an empty one.
	 * @return string|null
	 */
	public static function query_arg( string $key, ?string $fallback = '' ): ?string {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * Show a dismissible admin notice, through WordPress's wp_admin_notice().
	 *
	 * @since 1.0.0
	 * @param string $html Message HTML, already escaped (wp_admin_notice() also runs it
	 *                     through wp_kses_post()).
	 * @param string $type 'success', 'warning' or 'error'.
	 */
	public static function notice( string $html, string $type = 'success' ): void {
		wp_admin_notice( $html, array(
			'type'        => $type,
			'dismissible' => true,
		) );
	}

	/**
	 * Hook the admin assets, term edit panel, term list columns and AJAX handlers.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		// Term edit panel (Edit Term only, not Add Term).
		add_action( 'registered_taxonomy', array( __CLASS__, 'hook_term_edit' ), 10, 1 );

		// Term list column, filter, and sortable — hooked per-taxonomy after registration.
		add_action( 'registered_taxonomy', array( __CLASS__, 'hook_term_list' ), 10, 1 );

		// Single terms_clauses hook handles all taxonomies for location-count sorting.
		add_filter( 'terms_clauses', array( __CLASS__, 'sort_terms_by_locations' ), 10, 3 );

		// AJAX handlers.
		add_action( 'wp_ajax_atcf_clear_term_locations', array( __CLASS__, 'ajax_clear_term_locations' ) );
		add_action( 'wp_ajax_atcf_upload_term_csv', array( __CLASS__, 'ajax_upload_term_csv' ) );
		add_action( 'wp_ajax_atcf_geocode_location', array( __CLASS__, 'ajax_geocode_location' ) );
		add_action( 'wp_ajax_atcf_geocode_term', array( __CLASS__, 'ajax_geocode_term' ) );
		add_action( 'wp_ajax_atcf_save_location_inline', array( __CLASS__, 'ajax_save_location_inline' ) );
		add_action( 'wp_ajax_atcf_clear_location_coords', array( __CLASS__, 'ajax_clear_location_coords' ) );
		add_action( 'wp_ajax_atcf_clear_term_coords', array( __CLASS__, 'ajax_clear_term_coords' ) );
		add_action( 'wp_ajax_atcf_gl_clear_all_coords', array( __CLASS__, 'ajax_gl_clear_all_coords' ) );
		add_action( 'wp_ajax_atcf_gl_delete_all', array( __CLASS__, 'ajax_gl_delete_all' ) );

		// Suggested text for Settings → Privacy.
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( ATCF_PLUGIN_FILE ), array( __CLASS__, 'plugin_action_links' ) );
		add_action( 'admin_head', array( __CLASS__, 'justify_help_text' ) );
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @since 1.0.0
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function plugin_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=as-the-crow-flies' ) ) . '">'
			. esc_html__( 'Settings', 'as-the-crow-flies' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Justify the help text on this plugin's admin pages, such as the paragraphs above tables and
	 * forms (including those in a table cell directly above a nested table), without splitting words.
	 * Other field descriptions in table cells, and notices, are left as they are.
	 *
	 * @since 1.0.0
	 */
	public static function justify_help_text(): void {
		$page = sanitize_key( self::query_arg( 'page' ) );
		if ( in_array( $page, array( 'atcf-locations-global', 'atcf-locations', 'as-the-crow-flies' ), true ) ) {
			wp_register_style( 'atcf-admin-help-text', false, array(), ATCF_VERSION );
			wp_add_inline_style( 'atcf-admin-help-text', '.wrap p:not(td p):not(th p):not(.notice p), .wrap p:has(+ table) { text-align: justify; hyphens: none; }' );
			wp_print_styles( 'atcf-admin-help-text' );
		}
	}

	/**
	 * Suggest privacy policy text about visitor locations (Settings → Privacy → Policy Guide).
	 *
	 * @since 1.0.0
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'Some pages on this site can show places near you. When a page asks to use your location, your browser asks for your permission first. Your approximate coordinates are then sent to this site to find nearby places, and to OpenStreetMap Nominatim to find the nearest city or postal code. This site does not store them; your browser keeps them for up to seven days, so other pages can use them without asking again.', 'as-the-crow-flies' ),
			__( 'If IP geolocation is turned on, this site sends your IP address to an IP geolocation service to estimate your location when a page needs it (for example, to fill in your postal code in a location search form) and your browser does not provide one. The estimate is kept on this site for up to one day by default, under a code derived from your IP address; your IP address itself is not stored.', 'as-the-crow-flies' ),
		);
		wp_add_privacy_policy_content(
			__( 'As the Crow Flies', 'as-the-crow-flies' ),
			'<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>'
		);
	}

	// --------------------------------------------------------------------------
	// Assets
	// --------------------------------------------------------------------------

	/**
	 * Load the admin scripts and styles on the screens that need them.
	 *
	 * @since 1.0.0
	 */
	public static function enqueue_assets( string $hook ): void {
		$screens = array( 'edit-tags.php', 'term.php', 'admin_page_atcf-locations', 'settings_page_as-the-crow-flies' );
		if ( ! in_array( $hook, $screens, true ) && false === strpos( $hook, '_page_atcf-locations' ) ) {
			return;
		}

		wp_enqueue_style(
			'atcf-admin',
			ATCF_PLUGIN_URL . 'assets/admin.css',
			array(),
			ATCF_VERSION
		);

		wp_enqueue_script(
			'atcf-admin',
			ATCF_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery' ),
			ATCF_VERSION,
			true
		);

		$screen = get_current_screen();

		// Build location filter config — includes country breakdown if locations span
		// multiple countries. Only computed on a TC-enabled taxonomy term list screen.
		$location_filter_config = null;
		if ( $screen && 'edit-tags' === $screen->base && ATCF_Options::is_taxonomy_enabled( $screen->taxonomy ) ) {
			$atcf_taxonomy          = $screen->taxonomy;
			$countries              = self::get_distinct_countries( $atcf_taxonomy );
			$location_filter_config = array(
				'current'   => self::query_arg( 'atcf_has_locations' ),
				'all'       => __( 'All Locations', 'as-the-crow-flies' ),
				'yes'       => __( 'Has Locations', 'as-the-crow-flies' ),
				'no'        => __( 'No Locations', 'as-the-crow-flies' ),
				'countries' => count( $countries ) > 1 ? array_values( $countries ) : array(),
				'byCountry' => __( 'By Country', 'as-the-crow-flies' ),
			);
		}

		wp_localize_script( 'atcf-admin', 'atcfAdmin', array(
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			'nonce'          => wp_create_nonce( 'atcf_admin' ),
			'confirmClearCoords'  => __( 'Clear all coordinates for this term? Locations will be re-queued for geocoding.', 'as-the-crow-flies' ),
			'confirmDeleteAll'       => __( 'Delete all locations for this term? This cannot be undone.', 'as-the-crow-flies' ),
			'confirmGlClearCoords'   => __( 'Clear all coordinates? Locations will be re-queued for geocoding.', 'as-the-crow-flies' ),
			'confirmGlDeleteAll'     => __( 'Delete all locations? This cannot be undone.', 'as-the-crow-flies' ),
			'i18n'           => array(
				'saving'      => __( 'Saving…', 'as-the-crow-flies' ),
				'deleting'      => __( 'Deleting…', 'as-the-crow-flies' ),
				'clearingCoords' => __( 'Clearing…', 'as-the-crow-flies' ),
				'import'      => __( 'Import', 'as-the-crow-flies' ),
				'clearCoords' => __( 'Clear', 'as-the-crow-flies' ),
				'error'       => __( 'An error occurred. Please try again.', 'as-the-crow-flies' ),
			),
			'geocodeLabels'  => array(
				'geocoding'         => __( 'Geocoding…', 'as-the-crow-flies' ),
				'user_provided'     => __( 'User-provided', 'as-the-crow-flies' ),
				'pending'           => __( 'Pending', 'as-the-crow-flies' ),
				'matched'           => __( 'Census', 'as-the-crow-flies' ),
				'matched_nominatim' => __( 'OpenStreetMap', 'as-the-crow-flies' ),
				'no_match'          => __( 'No match', 'as-the-crow-flies' ),
				'failed'            => __( 'Failed', 'as-the-crow-flies' ),
			),
			'locationFilter'      => $location_filter_config,
			'hiddenColumns'       => array_values( get_hidden_columns( get_current_screen() ) ),
			'locationMatchRadius' => (float) get_option( 'atcf_location_match_radius', 82.0 ),
			'distanceSubUnit'     => 'km' === get_option( 'atcf_distance_units', 'miles' )
				? __( 'meters', 'as-the-crow-flies' )
				: __( 'feet', 'as-the-crow-flies' ),
		) );
	}

	// --------------------------------------------------------------------------
	// Term edit panel
	// --------------------------------------------------------------------------

	/**
	 * Hook the term edit section for a taxonomy when it is registered.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function hook_term_edit( string $taxonomy ): void {
		add_action( "{$taxonomy}_edit_form_fields", array( __CLASS__, 'render_term_edit_panel' ), 99, 1 );
	}

	/**
	 * Render the ATCF section on the Edit Term screen.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Term $term Current term.
	 */
	public static function render_term_edit_panel( WP_Term $term ): void {
		// The panel leads to the term's Locations screen: only for users who may use it.
		if ( ! self::can_edit_term( $term->term_id ) ) {
			return;
		}

		$count    = ATCF_Locations::count_for_term( $term->term_id, $term->taxonomy );
		$page_url = admin_url( 'admin.php?page=atcf-locations&term_id=' . $term->term_id );

		?>
		<tr class="form-field atcf-term-locations-row">
			<th scope="row"><?php esc_html_e( 'Locations', 'as-the-crow-flies' ); ?></th>
			<td>
				<a href="<?php echo esc_url( $page_url ); ?>">
					<?php
					if ( $count > 0 ) {
						/* translators: %d: number of locations */
						echo esc_html( sprintf( _n( 'Manage %d location →', 'Manage %d locations →', $count, 'as-the-crow-flies' ), $count ) );
					} else {
						esc_html_e( 'Add locations →', 'as-the-crow-flies' );
					}
					?>
				</a>
				<?php
				$also_here = ATCF_Locations::terms_sharing_a_location( $term->term_id );
				if ( ! empty( $also_here ) ) :
					?>
					<div class="atcf-term-also-here">
						<?php esc_html_e( 'Same location as:', 'as-the-crow-flies' ); ?>
						<?php echo wp_kses_post( ATCF_Location_UI::also_here_html( $also_here ) ); ?>
					</div>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	// --------------------------------------------------------------------------
	// Term list column + filter
	// --------------------------------------------------------------------------

	/**
	 * Hook the term list column, sortable registration, and filter for a taxonomy.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function hook_term_list( string $taxonomy ): void {
		add_filter( "manage_edit-{$taxonomy}_columns", array( __CLASS__, 'add_locations_column' ), 99 );
		add_filter( "manage_{$taxonomy}_custom_column", array( __CLASS__, 'render_locations_column' ), 99, 3 );
		add_filter( "manage_edit-{$taxonomy}_sortable_columns", array( __CLASS__, 'make_locations_column_sortable' ), 99 );

		// Hide Locations column by default.
		add_filter( 'default_hidden_columns', static function ( $hidden, $screen ) use ( $taxonomy ) {
			if ( $screen && "edit-{$taxonomy}" === $screen->id ) {
				$hidden[] = 'atcf_locations';
			}
			return $hidden;
		}, 10, 2 );
		if ( ! has_action( 'parse_term_query', array( __CLASS__, 'apply_locations_filter' ) ) ) {
			add_action( 'parse_term_query', array( __CLASS__, 'apply_locations_filter' ) );
		}
	}

	/**
	 * Add the Locations column to term lists for enabled taxonomies.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $columns Existing columns.
	 * @return string[]
	 */
	public static function add_locations_column( array $columns ): array {
		// Only for enabled taxonomies.
		$screen = get_current_screen();
		if ( ! $screen || ! ATCF_Options::is_taxonomy_enabled( str_replace( 'edit-', '', $screen->id ) ) ) {
			return $columns;
		}

		return ATCF_HT_Integration::position_term_column( $columns, 'atcf_locations', __( 'Locations', 'as-the-crow-flies' ) );
	}

	/**
	 * Register the Locations column as sortable.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $sortable Existing sortable columns.
	 * @return string[]
	 */
	public static function make_locations_column_sortable( array $sortable ): array {
		$sortable['atcf_locations'] = 'atcf_locations';
		return $sortable;
	}

	/**
	 * Inject an ORDER BY subquery when the Locations column is sorted.
	 *
	 * WordPress's WP_Term_Query does not natively support unknown orderby values,
	 * so we check the raw query parameter and override the clause directly.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $clauses    SQL clause parts (fields, join, where, orderby, ...).
	 * @param string[] $taxonomies Taxonomies being queried.
	 * @param array    $args       Parsed query args.
	 * @return array
	 */
	public static function sort_terms_by_locations( array $clauses, array $taxonomies, array $args ): array {
		if ( ! is_admin() ) {
			return $clauses;
		}

		if ( ( $args['orderby'] ?? '' ) !== 'atcf_locations' ) {
			return $clauses;
		}

		$order = strtoupper( $args['order'] ?? 'ASC' );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'ASC';
		}

		global $wpdb;
		$taxonomy = ! empty( $taxonomies[0] ) ? $taxonomies[0] : '';

		$clauses['orderby'] = $wpdb->prepare(
			"ORDER BY (
				SELECT COUNT(*)
				FROM {$wpdb->prefix}atcf_locations al
				WHERE al.term_id = t.term_id
				AND al.taxonomy = %s
			)",
			$taxonomy
		) . ' ' . $order;

		$clauses['order'] = ''; // Direction already embedded above; prevent WordPress appending it again.

		return $clauses;
	}

	/**
	 * Render the Locations column cell for a term.
	 *
	 * @since 1.0.0
	 *
	 * @param string $output   Current output.
	 * @param string $column   Column name.
	 * @param int    $term_id  Term ID.
	 * @return string
	 */
	public static function render_locations_column( string $output, string $column, int $term_id ): string {
		if ( 'atcf_locations' !== $column ) {
			return $output;
		}

		$screen   = get_current_screen();
		$taxonomy = $screen ? str_replace( 'edit-', '', $screen->id ) : '';

		if ( ! ATCF_Options::is_taxonomy_enabled( $taxonomy ) ) {
			return '—';
		}

		$count = ATCF_Locations::count_for_term( $term_id, $taxonomy );
		// Users who can't change the term's locations see the count without a link.
		if ( ! self::can_edit_term( $term_id ) ) {
			return $count > 0 ? esc_html( number_format_i18n( $count ) ) : '—';
		}
		$page_url = admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id );

		if ( $count > 0 ) {
			return '<a href="' . esc_url( $page_url ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a>';
		}

		return '<a href="' . esc_url( $page_url ) . '" class="atcf-add-link">+</a>';
	}

	/**
	 * Filter terms by location presence when the dropdown filter is applied.
	 *
	 * Only the term list's own queries are changed: the rows query (the list table passes
	 * a 'page' argument) and the count query for its pagination. Other term queries on
	 * the screen, such as the Parent dropdown, are left alone.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Term_Query $query Term query object.
	 */
	public static function apply_locations_filter( WP_Term_Query $query ): void {
		if ( ! is_admin() ) {
			return;
		}

		$filter = self::query_arg( 'atcf_has_locations' );
		if ( '' === $filter ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-tags' !== $screen->base ) {
			return;
		}
		$taxonomy_var = $query->query_vars['taxonomy'] ?? '';
		$taxonomy     = is_array( $taxonomy_var ) ? ( $taxonomy_var[0] ?? '' ) : (string) $taxonomy_var;
		$is_list      = isset( $query->query_vars['page'] );
		$is_count     = 'count' === ( $query->query_vars['fields'] ?? '' );
		if ( $taxonomy !== $screen->taxonomy || ( ! $is_list && ! $is_count ) ) {
			return;
		}

		if ( 'yes' === $filter ) {
			$query->query_vars['include'] = ATCF_Locations::term_ids_with_locations( $taxonomy ) ?: array( 0 );
		} elseif ( 'no' === $filter ) {
			$query->query_vars['exclude'] = ATCF_Locations::term_ids_with_locations( $taxonomy ) ?: array( 0 );
		} elseif ( 0 === strpos( $filter, 'country:' ) ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', substr( $filter, 8 ) ) );
			if ( 2 === strlen( $code ) ) {
				$query->query_vars['include'] = ATCF_Locations::term_ids_with_locations( $taxonomy, $code ) ?: array( 0 );
			}
		}
	}

	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------

	/**
	 * Flush the per-taxonomy location caches on atcf_location_changed.
	 *
	 * Hooked in every request context (not only admin): location changes also come
	 * from WP-Cron geocoding, REST, and activation. An empty taxonomy means the change
	 * spans taxonomies (bulk operations), so every taxonomy's caches are flushed.
	 * Deleting per key, not by SQL pattern, also clears copies held in a persistent
	 * object cache.
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Changed taxonomy, or '' for all.
	 */
	public static function flush_location_caches( string $taxonomy ): void {
		$taxonomies = '' !== $taxonomy ? array( $taxonomy ) : get_taxonomies();
		foreach ( $taxonomies as $tax ) {
			delete_transient( 'atcf_countries_' . md5( $tax ) );
			wp_cache_delete( 'term_ids_with_locations_' . $tax, 'atcf' );
		}
	}

	/**
	 * Return distinct country codes that have locations for a given taxonomy.
	 * Cached for a week; location changes clear it sooner.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return string[] Sorted array of ISO 3166-1 alpha-2 country codes.
	 */
	private static function get_distinct_countries( string $taxonomy ): array {
		$cache_key = 'atcf_countries_' . md5( $taxonomy );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (array) $cached;
		}
		$countries = ATCF_Locations::distinct_values( 'country', $taxonomy );
		set_transient( $cache_key, $countries, WEEK_IN_SECONDS ); // Not autoloaded.
		return $countries;
	}

	// --------------------------------------------------------------------------
	// AJAX handlers. Each checks the atcf_admin nonce first, then the user's rights
	// over what it changes: term_request(), can_edit_location() or can_manage_locations().
	// --------------------------------------------------------------------------

	/**
	 * The term an admin AJAX request names, and its taxonomy; stops the request if the
	 * term doesn't exist or the user can't edit it. The taxonomy is the term's own, never
	 * the one the request sends.
	 *
	 * @since 1.0.0
	 * @param int $term_id The term ID the request sends.
	 * @return array{0: int, 1: string}
	 */
	private static function term_request( int $term_id ): array {
		$term = get_term( $term_id );
		if ( ! ( $term instanceof WP_Term ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'as-the-crow-flies' ) ), 400 );
		}
		if ( ! self::can_edit_term( $term->term_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}
		return array( $term->term_id, $term->taxonomy );
	}

	/**
	 * Whether the user may change a term's locations: the term's taxonomy is enabled, and
	 * they have manage_term_locations and can edit the term itself.
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 * @return bool
	 */
	public static function can_edit_term( int $term_id ): bool {
		$term = $term_id > 0 ? get_term( $term_id ) : null;
		return $term instanceof WP_Term
			&& ATCF_Options::is_taxonomy_enabled( $term->taxonomy )
			&& current_user_can( ATCF_Activator::CAPABILITY )
			&& current_user_can( 'edit_term', $term_id );
	}

	/**
	 * Whether the user may change a location: it exists and they can edit its term.
	 *
	 * @since 1.0.0
	 * @param int $location_id Location ID.
	 * @return bool
	 */
	public static function can_edit_location( int $location_id ): bool {
		$loc = ATCF_Locations::get( $location_id );
		return null !== $loc && self::can_edit_term( (int) $loc->term_id );
	}

	/**
	 * Whether the user may change all of a taxonomy's locations at once: they have
	 * manage_term_locations and can manage its terms. With no taxonomy, the check
	 * covers every taxonomy that is enabled or has locations stored; a taxonomy that is no
	 * longer registered has no capability to check, so it doesn't block the others.
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy, or '' for all.
	 * @return bool
	 */
	public static function can_manage_locations( string $taxonomy = '' ): bool {
		if ( ! current_user_can( ATCF_Activator::CAPABILITY ) ) {
			return false;
		}
		if ( '' !== $taxonomy ) {
			$object = get_taxonomy( $taxonomy );
			return $object && current_user_can( $object->cap->manage_terms );
		}
		global $wpdb;
		$stored = (array) $wpdb->get_col( "SELECT DISTINCT taxonomy FROM {$wpdb->prefix}atcf_locations" );
		foreach ( array_unique( array_merge( ATCF_Options::enabled_taxonomies(), $stored ) ) as $tax ) {
			$object = get_taxonomy( $tax );
			if ( $object && ! current_user_can( $object->cap->manage_terms ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * AJAX: clear all locations for a term.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_clear_term_locations(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		[ $term_id, $taxonomy ] = self::term_request( absint( $_POST['term_id'] ?? 0 ) );

		$deleted = ATCF_Locations::delete_for_term( $term_id, $taxonomy );
		wp_send_json_success( array( 'deleted' => $deleted ) );
	}

	/**
	 * AJAX: upload a term-scoped CSV.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_upload_term_csv(): void {
		$term_id = absint( $_POST['term_id'] ?? 0 );
		check_ajax_referer( 'atcf_upload_term_' . $term_id, 'atcf_nonce' );

		$term = get_term( $term_id );
		if ( ! ( $term instanceof WP_Term ) ) {
			wp_send_json_error( array( 'message' => __( 'Term not found.', 'as-the-crow-flies' ) ), 400 );
		}
		if ( ! self::can_edit_term( $term_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}

		$taxonomy    = $term->taxonomy;
		$upload_mode = sanitize_key( $_POST['upload_mode'] ?? 'update' );
		$conflicts   = ATCF_CSV::conflict_criteria( wp_unslash( $_POST ) );

		$csv_path = ATCF_Upload::get_path( 'atcf_csv', array( 'csv' ) );
		if ( '' === $csv_path ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file upload.', 'as-the-crow-flies' ) ) );
		}

		$result = ATCF_CSV::import_term_scoped(
			$csv_path,
			$term_id,
			$taxonomy,
			$upload_mode,
			$conflicts
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$message = ATCF_CSV::import_summary( $result );
		$non_us  = ATCF_Locations::count_non_us_without_coords();
		if ( $non_us > 0 ) {
			$message .= ' ' . ATCF_CSV::non_us_without_coords_notice( $non_us );
		}
		$result['message'] = $message;
		wp_send_json_success( $result );
	}

	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------

	// --------------------------------------------------------------------------
	// AJAX — geocode single location
	// --------------------------------------------------------------------------

	/**
	 * AJAX: geocode one location.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_geocode_location(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		$id = absint( $_POST['location_id'] ?? 0 );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid ID.', 'as-the-crow-flies' ) ) );
		}
		if ( ! self::can_edit_location( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}
		ATCF_Geocoder::run_for_ids( array( $id ) );
		$loc = ATCF_Locations::get( $id );
		if ( ! $loc ) {
			wp_send_json_error( array( 'message' => __( 'Not found.', 'as-the-crow-flies' ) ) );
		}
		wp_send_json_success( array(
			'geocode_status' => $loc->geocode_status,
			'lat'            => $loc->lat,
			'lng'            => $loc->lng,
			'also_here'      => ATCF_Location_UI::also_here_for_location( $id ),
		) );
	}

	// --------------------------------------------------------------------------
	// AJAX — clear coordinates for one location
	// --------------------------------------------------------------------------

	/**
	 * AJAX: clear one location's coordinates.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_clear_location_coords(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		$id = absint( $_POST['location_id'] ?? 0 );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid ID.', 'as-the-crow-flies' ) ) );
		}
		if ( ! self::can_edit_location( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}
		ATCF_Locations::bulk_clear_coords( array( $id ) );
		wp_send_json_success( array(
			'geocode_status' => 'pending',
			'also_here'      => ATCF_Location_UI::also_here_for_location( $id ),
		) );
	}

	// --------------------------------------------------------------------------
	// AJAX — global page: clear all coords (optionally filtered by taxonomy)
	// --------------------------------------------------------------------------

	/**
	 * AJAX: clear the coordinates of all locations, or one taxonomy's, from the Term Locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_gl_clear_all_coords(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		$taxonomy = sanitize_key( $_POST['taxonomy'] ?? '' );
		if ( ! self::can_manage_locations( $taxonomy ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}
		ATCF_Locations::clear_coords( array( 'taxonomy' => $taxonomy ) );
		wp_send_json_success();
	}

	// --------------------------------------------------------------------------
	// AJAX — global page: delete all locations (optionally filtered by taxonomy)
	// --------------------------------------------------------------------------

	/**
	 * AJAX: delete all locations, or one taxonomy's, from the Term Locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_gl_delete_all(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		$taxonomy = sanitize_key( $_POST['taxonomy'] ?? '' );
		if ( ! self::can_manage_locations( $taxonomy ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'as-the-crow-flies' ) ), 403 );
		}
		global $wpdb;
		// Collect affected terms before the delete so their caches can be cleared and
		// per-term listeners (e.g. TC's normalized-address URI index) can refresh.
		$affected = ATCF_Locations::term_ids_with_locations( $taxonomy );
		if ( $taxonomy ) {
			$deleted = $wpdb->delete( $wpdb->prefix . 'atcf_locations', array( 'taxonomy' => $taxonomy ), array( '%s' ) );
		} else {
			$deleted = $wpdb->query( "DELETE FROM {$wpdb->prefix}atcf_locations" );
		}
		// Delete each term's cache by key (a SQL pattern delete misses a persistent object
		// cache); flush_term_cache() also fires atcf_term_location_changed.
		foreach ( $affected as $tid ) {
			ATCF_Locations::flush_term_cache( (int) $tid );
		}
		do_action( 'atcf_location_changed', $taxonomy );
		wp_send_json_success( array( 'deleted' => (int) $deleted ) );
	}

	// --------------------------------------------------------------------------
	// AJAX — clear coordinates for all locations of a term
	// --------------------------------------------------------------------------

	/**
	 * AJAX: clear the coordinates of a term's locations.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_clear_term_coords(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		[ $term_id, $taxonomy ] = self::term_request( absint( $_POST['term_id'] ?? 0 ) );
		ATCF_Locations::clear_coords( array(
			'term_id'  => $term_id,
			'taxonomy' => $taxonomy,
		) );
		wp_send_json_success();
	}

	// --------------------------------------------------------------------------
	// AJAX — geocode all locations for a term
	// --------------------------------------------------------------------------

	/**
	 * AJAX: geocode a term's locations.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_geocode_term(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		[ $term_id, $taxonomy ] = self::term_request( absint( $_POST['term_id'] ?? 0 ) );
		global $wpdb;
		// The term's US locations; run_for_ids() skips those with user-provided coordinates.
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}atcf_locations
			 WHERE term_id = %d AND taxonomy = %s AND country = 'US'",
			$term_id, $taxonomy
		) ) );
		if ( empty( $ids ) ) {
			wp_send_json_success( array(
				'processed' => 0,
				'message'   => __( 'No locations to geocode.', 'as-the-crow-flies' ),
			) );
		}
		$processed = ATCF_Geocoder::run_for_ids( $ids );
		wp_send_json_success( array(
			'processed' => $processed,
			'message'   => $processed > 0
				/* translators: %s: number of locations processed */
				? sprintf( _n( 'Geocoding complete: %s location processed.', 'Geocoding complete: %s locations processed.', $processed, 'as-the-crow-flies' ), number_format_i18n( $processed ) )
				: __( 'No locations to geocode.', 'as-the-crow-flies' ),
		) );
	}

	// --------------------------------------------------------------------------
	// AJAX — inline save a location
	// --------------------------------------------------------------------------

	/**
	 * AJAX: save a location edited inline.
	 *
	 * @since 1.0.0
	 */
	public static function ajax_save_location_inline(): void {
		check_ajax_referer( 'atcf_admin', 'nonce' );
		$id = absint( $_POST['location_id'] ?? 0 );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'as-the-crow-flies' ) ), 400 );
		}
		[ $term_id, $taxonomy ] = self::term_request( absint( $_POST['term_id'] ?? 0 ) );
		$existing               = ATCF_Locations::get( $id );
		if ( ! $existing || (int) $existing->term_id !== $term_id ) {
			wp_send_json_error( array( 'message' => __( 'Location not found or does not belong to this term.', 'as-the-crow-flies' ) ), 403 );
		}
		$data = ATCF_Location_UI::posted_location( $term_id, $taxonomy, wp_unslash( $_POST ) );

		// If coordinates are unchanged, preserve the existing geocode_status rather than
		// resetting it to null (user-provided). Coords are considered unchanged when both
		// submitted values match the stored values within floating-point precision.
		$existing_lat = null !== $existing->lat ? (float) $existing->lat : null;
		$existing_lng = null !== $existing->lng ? (float) $existing->lng : null;
		if ( $data['lat'] === $existing_lat && $data['lng'] === $existing_lng ) {
			$data['geocode_status'] = $existing->geocode_status;
		}

		$result = ATCF_Locations::update( $id, $data );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$loc = ATCF_Locations::get( $id );
		wp_send_json_success( array(
			'label'          => $loc->label,
			'address_line'   => $loc->address_line,
			'address_line2'  => $loc->address_line2,
			'locality'       => $loc->locality,
			'region'         => $loc->region,
			'postal_code'    => $loc->postal_code,
			'country'        => $loc->country,
			'lat'            => $loc->lat,
			'lng'            => $loc->lng,
			'geocode_status' => $loc->geocode_status,
			'also_here'      => ATCF_Location_UI::also_here_for_location( $id ),
		) );
	}
}
