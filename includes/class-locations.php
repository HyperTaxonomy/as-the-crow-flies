<?php
/**
 * CRUD operations for term locations.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Locations {

	// --------------------------------------------------------------------------
	// Retrieval
	// --------------------------------------------------------------------------

	/**
	 * Get all locations for a single term.
	 *
	 * @since 1.0.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @param array  $args     Optional: country, limit.
	 * @return object[]
	 */
	public static function get_for_term( int $term_id, string $taxonomy, array $args = array() ): array {
		if ( ! get_term( $term_id ) instanceof WP_Term ) {
			return array(); // A row without a term is an orphan.
		}
		if ( empty( $args ) ) {
			return static::get_by_term_id( $term_id );
		}
		$rows = static::get_by_term_id( $term_id );
		if ( ! empty( $args['country'] ) ) {
			$country = strtoupper( $args['country'] );
			$rows    = array_values( array_filter( $rows, static fn( $r ) => strtoupper( $r->country ?? '' ) === $country ) );
		}
		if ( ! empty( $args['limit'] ) ) {
			$rows = array_slice( $rows, 0, max( 1, (int) $args['limit'] ) );
		}
		return $rows;
	}

	/**
	 * A term's locations for publishing outside the site: its rows when location data is
	 * shared (ATCF_Options::shares_locations()) and location features are enabled for
	 * the term's taxonomy, otherwise none. Every API that hands locations to other
	 * plugins for publishing reads through this.
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 * @return object[] Same rows as get_by_term_id().
	 */
	public static function get_shared_by_term_id( int $term_id ): array {
		if ( ! ATCF_Options::shares_locations() ) {
			return array();
		}
		return array_values( array_filter(
			self::get_by_term_id( $term_id ),
			static fn( object $row ): bool => ATCF_Options::is_taxonomy_enabled( (string) $row->taxonomy )
		) );
	}

	/**
	 * Get locations for a single term by ID only, without requiring the taxonomy.
	 *
	 * WordPress term IDs are globally unique across all taxonomies, so the taxonomy
	 * is not needed for a single-term ID lookup.
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 * @return object[]
	 */
	public static function get_by_term_id( int $term_id ): array {
		$cached = get_transient( 'atcf_locs_' . $term_id );
		if ( false !== $cached ) {
			return $cached;
		}
		global $wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.* FROM {$wpdb->prefix}atcf_locations l WHERE l.term_id = %d ORDER BY l.id ASC",
				$term_id
			)
		);
		// An expiry keeps the transient out of autoloaded options; changes clear it sooner.
		set_transient( 'atcf_locs_' . $term_id, $rows, WEEK_IN_SECONDS );
		return $rows;
	}

	/**
	 * Normalized address identities for a term's locations.
	 *
	 * Read from each location's stored normalized_address (see
	 * build_normalized_address()): country, postal code, the normalized address line,
	 * and the normalized second line (suite, unit), since different suites are
	 * different places. Locations whose address is incomplete or that have no
	 * coordinates (has_coordinates()) are skipped. Two locations, on one site or on
	 * two, produce the same parts only when they are the same confirmed address, which
	 * lets callers match terms by shared location without exposing coordinates.
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 * @return array[] List of [ 'country' => string, 'postal_code' => string, 'address' => string,
	 *                 'address2' => string ('' when there is no second line) ], de-duplicated.
	 */
	public static function get_normalized_addresses( int $term_id ): array {
		$keys = array_unique( array_filter( array_map(
			static fn( object $loc ): string => self::has_coordinates( $loc ) ? (string) ( $loc->normalized_address ?? '' ) : '',
			self::get_shared_by_term_id( $term_id )
		) ) );
		return array_values( array_map( array( __CLASS__, 'address_parts' ), $keys ) );
	}

	/**
	 * The parts of a stored normalized_address.
	 *
	 * @since 1.0.0
	 * @param string $key Normalized address (build_normalized_address()).
	 * @return array{country: string, postal_code: string, address: string, address2: string}
	 */
	public static function address_parts( string $key ): array {
		$parts = explode( self::ADDRESS_SEPARATOR, $key );
		return array(
			'country'     => $parts[0],
			'postal_code' => $parts[1] ?? '',
			'address'     => $parts[2] ?? '',
			'address2'    => $parts[3] ?? '',
		);
	}

	/**
	 * Whether a location has coordinates, from geocoding or entered by hand. Only such
	 * locations count as confirmed addresses when terms are matched by address.
	 *
	 * @since 1.0.0
	 * @param array|object $loc Location row.
	 * @return bool
	 */
	public static function has_coordinates( $loc ): bool {
		$loc = (array) $loc;
		return is_numeric( $loc['lat'] ?? null ) && is_numeric( $loc['lng'] ?? null );
	}

	/**
	 * Separates the parts of a stored normalized_address.
	 */
	private const ADDRESS_SEPARATOR = '|';

	/**
	 * The normalized address that identifies a location: country, postal code,
	 * normalized address line and normalized second line (normalize_address()), joined
	 * by "|". It is the only stored normalized form of an address: two locations are at
	 * the same address when their keys are equal.
	 *
	 * Empty unless the address is complete (country, postal code and address line).
	 * Whether the address is confirmed is a separate question, answered by its
	 * coordinates (has_coordinates()).
	 *
	 * @since 1.0.0
	 * @param array|object $loc    Location row, with the address as entered.
	 * @param string|null  $street Street to use in place of the entered line 1's, such as
	 *                             the geocoder's standard form.
	 * @return string
	 */
	public static function build_normalized_address( $loc, ?string $street = null ): string {
		$loc                   = (array) $loc;
		list( $typed, $suite ) = self::normalize_address( (string) ( $loc['address_line'] ?? '' ), (string) ( $loc['address_line2'] ?? '' ) );
		$clean                 = static fn( string $part ): string => trim( str_replace( self::ADDRESS_SEPARATOR, ' ', $part ) );
		$parts                 = array(
			strtoupper( $clean( (string) ( $loc['country'] ?? '' ) ) ),
			$clean( (string) ( $loc['postal_code'] ?? '' ) ),
			$clean( null === $street ? $typed : self::normalize_address_line1( $street ) ),
			$clean( $suite ),
		);
		if ( '' === $parts[0] || '' === $parts[1] || '' === $parts[2] ) {
			return '';
		}
		if ( '' === $parts[3] ) {
			array_pop( $parts );
		}
		return implode( self::ADDRESS_SEPARATOR, $parts );
	}

	/**
	 * Whether two locations are at the same address: a normalized address of one equals
	 * one of the other's. A stored row has two, its normalized_address (which may hold
	 * the geocoder's street form) and the one built from its address as entered
	 * (build_normalized_address()), so a geocoded location still matches the same
	 * address entered again; incoming data has the latter only.
	 *
	 * @since 1.0.0
	 * @param array|object $a Location row or incoming data (country upper case, postal code normalized).
	 * @param array|object $b Location row or incoming data.
	 * @return bool
	 */
	public static function same_address( $a, $b ): bool {
		$keys = static fn( $loc ): array => array_filter( array(
			(string) ( ( (array) $loc )['normalized_address'] ?? '' ),
			self::build_normalized_address( $loc ),
		) );
		return (bool) array_intersect( $keys( $a ), $keys( $b ) );
	}

	/**
	 * The other terms with a location at the same address as each given location.
	 *
	 * Same address only: two locations are at the same address when their stored
	 * normalized_address is equal (see build_normalized_address()) and both have
	 * coordinates (has_coordinates()), so incomplete or unconfirmed addresses match
	 * nothing. Returns terms from every taxonomy As the
	 * Crow Flies is enabled for that the current user may see (filter_public()). A
	 * term never matches itself.
	 *
	 * @since 1.0.0
	 * @param object[] $locations Location rows with id, term_id, lat, lng and normalized_address.
	 * @return array<int, WP_Term[]> Location ID => the other terms there, by name. Locations
	 *                               with none are left out.
	 */
	public static function terms_at_same_location( array $locations ): array {
		global $wpdb;
		$locations = array_filter( $locations, array( __CLASS__, 'has_coordinates' ) );
		$keys      = array_values( array_unique( array_filter( array_map(
			static fn( $loc ): string => (string) ( ( (object) $loc )->normalized_address ?? '' ),
			$locations
		) ) ) );
		if ( empty( $keys ) ) {
			return array();
		}

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT normalized_address, term_id, taxonomy FROM {$wpdb->prefix}atcf_locations
			 WHERE lat IS NOT NULL AND lng IS NOT NULL AND normalized_address IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')',
			$keys
		) );
		$rows = array_filter(
			self::filter_public( (array) $rows ),
			static fn( object $row ): bool => ATCF_Options::is_taxonomy_enabled( (string) $row->taxonomy )
		);
		_prime_term_caches( array_unique( array_map( static fn( object $row ): int => (int) $row->term_id, $rows ) ) );

		$terms_by_key = array(); // normalized_address => term ID => WP_Term
		foreach ( $rows as $row ) {
			$term = get_term( (int) $row->term_id );
			if ( $term instanceof WP_Term && $term->taxonomy === $row->taxonomy ) {
				$terms_by_key[ $row->normalized_address ][ $term->term_id ] = $term;
			}
		}

		$out = array();
		foreach ( $locations as $loc ) {
			$loc   = (object) $loc;
			$terms = $terms_by_key[ (string) ( $loc->normalized_address ?? '' ) ] ?? array();
			unset( $terms[ (int) $loc->term_id ] );
			if ( empty( $terms ) ) {
				continue;
			}
			$out[ (int) $loc->id ] = self::sort_terms_by_name( $terms );
		}
		return $out;
	}

	/**
	 * The other terms that share at least one location with a term, from any of its
	 * locations; see terms_at_same_location().
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 * @return WP_Term[] By name.
	 */
	public static function terms_sharing_a_location( int $term_id ): array {
		$terms = array();
		foreach ( self::terms_at_same_location( self::get_by_term_id( $term_id ) ) as $at_location ) {
			foreach ( $at_location as $term ) {
				$terms[ $term->term_id ] = $term;
			}
		}
		return self::sort_terms_by_name( $terms );
	}

	/**
	 * Terms sorted by name, case-insensitively and with numbers in natural order.
	 *
	 * @since 1.0.0
	 * @param WP_Term[] $terms Terms.
	 * @return WP_Term[] Re-indexed.
	 */
	private static function sort_terms_by_name( array $terms ): array {
		usort( $terms, static fn( WP_Term $a, WP_Term $b ): int => strnatcasecmp( $a->name, $b->name ) );
		return $terms;
	}

	/**
	 * IDs of the terms that have locations, optionally only in one taxonomy or country.
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy, or '' for all.
	 * @param string $country  Two-letter country code, or '' for all.
	 * @return int[]
	 */
	public static function term_ids_with_locations( string $taxonomy = '', string $country = '' ): array {
		global $wpdb;
		// An empty filter matches every row ('' = '' is true).
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT term_id FROM {$wpdb->prefix}atcf_locations
			 WHERE ( %s = '' OR taxonomy = %s ) AND ( %s = '' OR country = %s )",
			$taxonomy,
			$taxonomy,
			$country,
			$country
		) ) );
	}

	/**
	 * IDs of the terms in a taxonomy that have locations, from the object cache when
	 * possible: for front-end rendering. The cache is cleared on atcf_location_changed
	 * (ATCF_Admin::flush_location_caches()), including the unscoped form bulk operations
	 * fire; its 5-minute expiry is only a safety net. Admin actions that must see the
	 * current rows use term_ids_with_locations().
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy slug.
	 * @return int[]
	 */
	public static function cached_term_ids_with_locations( string $taxonomy ): array {
		$cache_key = 'term_ids_with_locations_' . $taxonomy;
		$cached    = wp_cache_get( $cache_key, 'atcf' );
		if ( false !== $cached ) {
			return $cached;
		}
		$result = self::term_ids_with_locations( $taxonomy );
		wp_cache_set( $cache_key, $result, 'atcf', 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * The distinct values of a location column, sorted, optionally only for one taxonomy
	 * or term: the countries or geocoding statuses present, for the admin filters.
	 *
	 * @since 1.0.0
	 * @param string $column   'country' or 'geocode_status'.
	 * @param string $taxonomy Taxonomy, or '' for all.
	 * @param int    $term_id  Term ID, or 0 for all.
	 * @return array Values (geocode_status can include null).
	 */
	public static function distinct_values( string $column, string $taxonomy = '', int $term_id = 0 ): array {
		if ( ! in_array( $column, array( 'country', 'geocode_status' ), true ) ) {
			return array();
		}
		global $wpdb;
		// An empty filter matches every row ('' = '' and 0 = 0 are true).
		if ( 'country' === $column ) {
			return (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT country FROM {$wpdb->prefix}atcf_locations
				 WHERE ( %s = '' OR taxonomy = %s ) AND ( %d = 0 OR term_id = %d ) ORDER BY country",
				$taxonomy,
				$taxonomy,
				$term_id,
				$term_id
			) );
		}
		return (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT geocode_status FROM {$wpdb->prefix}atcf_locations
			 WHERE ( %s = '' OR taxonomy = %s ) AND ( %d = 0 OR term_id = %d ) ORDER BY geocode_status",
			$taxonomy,
			$taxonomy,
			$term_id,
			$term_id
		) );
	}

	/**
	 * Whether a term's locations may be shown to the current visitor: its taxonomy is
	 * publicly viewable (or the visitor can manage its terms), and the term isn't one
	 * HyperTaxonomy hides from the visitor. Used by the public REST route, shortcodes
	 * and blocks alike.
	 *
	 * @since 1.0.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy The term's taxonomy.
	 * @return bool
	 */
	public static function is_term_public( int $term_id, string $taxonomy ): bool {
		$tax_obj = get_taxonomy( $taxonomy );
		if ( ! $tax_obj || ( ! is_taxonomy_viewable( $tax_obj ) && ! current_user_can( $tax_obj->cap->manage_terms ) ) ) {
			return false;
		}
		if ( function_exists( 'htax_is_term_hidden' ) && function_exists( 'htax_can_see_hidden_terms' )
			&& htax_is_term_hidden( $term_id ) && ! htax_can_see_hidden_terms() ) {
			return false;
		}
		return true;
	}

	/**
	 * Location rows (arrays or objects with term_id and taxonomy) whose terms may be shown
	 * to the current visitor; see is_term_public().
	 *
	 * @since 1.0.0
	 * @param array $locations Location rows.
	 * @return array Re-indexed.
	 */
	public static function filter_public( array $locations ): array {
		return array_values( array_filter(
			$locations,
			static function ( $loc ): bool {
				$loc = (array) $loc;
				return self::is_term_public( (int) ( $loc['term_id'] ?? 0 ), (string) ( $loc['taxonomy'] ?? '' ) );
			}
		) );
	}

	/**
	 * Location rows as the current visitor may see them, for output (REST, shortcodes,
	 * blocks): filter_public(), and, unless location data is shared
	 * (ATCF_Options::shares_locations()), without the fields that give the address away.
	 * Run on rows after any distance filtering or sorting.
	 *
	 * @since 1.0.0
	 * @param array $locations Location rows.
	 * @return array Re-indexed, each row in its original form (array or object).
	 */
	public static function for_visitors( array $locations ): array {
		$public = self::filter_public( $locations );
		return ATCF_Options::shares_locations() ? $public : array_map( array( __CLASS__, 'without_address' ), $public );
	}

	/**
	 * Fields of a location row that give its address away. Label, city, region, country
	 * and distance stay.
	 */
	private const ADDRESS_FIELDS = array( 'address_line', 'address_line2', 'street_address', 'postal_code', 'normalized_address' );

	/**
	 * A location row without its street address, postal code and coordinates.
	 *
	 * @since 1.0.0
	 * @param array|object $loc Location row.
	 * @return array|object The row, in the same form.
	 */
	private static function without_address( $loc ) {
		$is_object = is_object( $loc );
		$row       = (array) $loc;
		foreach ( self::ADDRESS_FIELDS as $field ) {
			if ( array_key_exists( $field, $row ) ) {
				$row[ $field ] = '';
			}
		}
		$row['lat'] = null;
		$row['lng'] = null;
		return $is_object ? (object) $row : $row;
	}

	/**
	 * Invalidate the cached locations for a single term.
	 *
	 * @since 1.0.0
	 * @param int $term_id Term ID.
	 */
	public static function flush_term_cache( int $term_id ): void {
		delete_transient( 'atcf_locs_' . $term_id );
		do_action( 'atcf_term_location_changed', $term_id );
	}

	/**
	 * Get locations for a set of terms in one query.
	 *
	 * @since 1.0.0
	 * @param int[]  $term_ids Term IDs.
	 * @param string $taxonomy Taxonomy slug.
	 * @param array  $args     Optional: country, orderby ('label'|'locality'|'id'), limit.
	 * @return object[]
	 */
	public static function get_for_terms( array $term_ids, string $taxonomy, array $args = array() ): array {
		_prime_term_caches( array_unique( array_map( 'intval', $term_ids ) ) );
		$term_ids = array_values( array_filter( $term_ids, static fn( $id ) => get_term( (int) $id ) instanceof WP_Term ) );
		if ( empty( $term_ids ) ) {
			return array();
		}
		global $wpdb;

		$country_sql = empty( $args['country'] ) ? '' : $wpdb->prepare( ' AND l.country = %s', $args['country'] );

		$limit   = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 0;
		$orderby = $args['orderby'] ?? 'id';
		switch ( $orderby ) {
			case 'label':
				$order_sql = 'l.label ASC, l.id ASC';
				break;
			case 'locality':
				$order_sql = 'l.locality ASC, l.id ASC';
				break;
			default:
				$order_sql = 'l.id ASC';
				break;
		}

		$limit_sql = $limit < 1 ? '' : $wpdb->prepare( ' LIMIT %d', $limit );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.* FROM {$wpdb->prefix}atcf_locations l WHERE l.term_id IN (" . implode( ',', array_fill( 0, count( $term_ids ), '%d' ) ) . ') AND l.taxonomy = %s',
				array_merge( $term_ids, array( $taxonomy ) )
			) . $country_sql . ' ORDER BY ' . $order_sql . $limit_sql
		);
	}

	/**
	 * Get locations for a term and its full descendant/inclusion scope.
	 *
	 * Expands the term set to include all WP taxonomy descendants (via
	 * get_term_children), applies caller-supplied exclusion and addition lists,
	 * then returns locations for the resulting set in one query.
	 *
	 * $exclude_ids and $additional_ids are intentionally separate so callers
	 * (e.g. HT) can pass HT-hidden term IDs and HT inclusion term IDs without
	 * ATCF needing to know anything about either concept.
	 *
	 * @since 1.0.0
	 * @param int    $term_id        Root term ID.
	 * @param string $taxonomy       Taxonomy slug.
	 * @param int[]  $exclude_ids    Term IDs to remove from the scope (e.g. hidden terms).
	 * @param int[]  $additional_ids Extra term IDs to add to the scope (e.g. HT inclusions).
	 * @return object[]
	 */
	public static function get_aggregated(
		int $term_id,
		string $taxonomy,
		array $exclude_ids = array(),
		array $additional_ids = array()
	): array {
		$children = get_term_children( $term_id, $taxonomy );
		$ids      = array_merge(
			array( $term_id ),
			is_array( $children ) ? $children : array()
		);
		$ids      = array_values(
			array_unique(
				array_map( 'intval', array_merge( array_diff( $ids, $exclude_ids ), $additional_ids ) )
			)
		);
		return self::get_for_terms( $ids, $taxonomy );
	}

	/**
	 * Get a single location by ID.
	 *
	 * @since 1.0.0
	 * @param int $id Location ID.
	 * @return object|null
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}atcf_locations WHERE id = %d", $id )
		) ?: null;
	}

	/**
	 * Count locations for a term.
	 *
	 * @since 1.0.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return int
	 */
	public static function count_for_term( int $term_id, string $taxonomy ): int {
		$locations = static::get_by_term_id( $term_id );
		return count( array_filter( $locations, fn( $l ) => $l->taxonomy === $taxonomy ) );
	}

	/**
	 * Get paginated locations across all terms/taxonomies.
	 *
	 * @since 1.0.0
	 * @param array $args taxonomy, term_id, country, locality, region, postal_code,
	 *                    has_coordinates (true|false|null), geocode_status,
	 *                    page, per_page, orderby (label, locality, region, postal_code,
	 *                    country, geocode_status, also_here or id), order.
	 * @return array{rows: object[], total: int}
	 */
	public static function get_all( array $args = array() ): array {
		global $wpdb;

		$where = array();

		if ( ! empty( $args['taxonomy'] ) ) {
			$where[] = $wpdb->prepare( 'taxonomy = %s', $args['taxonomy'] );
		}
		if ( ! empty( $args['term_id'] ) ) {
			$where[] = $wpdb->prepare( 'term_id = %d', (int) $args['term_id'] );
		}
		if ( ! empty( $args['country'] ) ) {
			$where[] = $wpdb->prepare( 'country = %s', $args['country'] );
		}
		if ( ! empty( $args['locality'] ) ) {
			$where[] = $wpdb->prepare( 'locality LIKE %s', '%' . $wpdb->esc_like( $args['locality'] ) . '%' );
		}
		if ( ! empty( $args['region'] ) ) {
			$where[] = $wpdb->prepare( 'region = %s', $args['region'] );
		}
		if ( ! empty( $args['postal_code'] ) ) {
			$where[] = $wpdb->prepare( 'postal_code = %s', $args['postal_code'] );
		}
		if ( isset( $args['has_coordinates'] ) && null !== $args['has_coordinates'] ) {
			$where[] = $args['has_coordinates'] ? '(lat IS NOT NULL AND lng IS NOT NULL)' : '(lat IS NULL OR lng IS NULL)';
		}
		if ( isset( $args['geocode_status'] ) && '' !== $args['geocode_status'] ) {
			if ( 'user_provided' === $args['geocode_status'] ) {
				$where[] = 'geocode_status IS NULL';
			} else {
				$where[] = $wpdb->prepare( 'geocode_status = %s', $args['geocode_status'] );
			}
		}

		$where_sql = $where ? ' WHERE ' . implode( ' AND ', $where ) : '';
		$per_page  = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset    = ( $page - 1 ) * $per_page;
		$orderby   = $args['orderby'] ?? 'id';
		$dir       = strtoupper( $args['order'] ?? 'ASC' ) === 'DESC' ? 'DESC' : 'ASC';
		switch ( $orderby ) {
			case 'label':
				$order_sql = "label {$dir}, id {$dir}";
				break;
			case 'locality':
				$order_sql = "locality {$dir}, id {$dir}";
				break;
			case 'region':
				$order_sql = "region {$dir}, id {$dir}";
				break;
			case 'postal_code':
				$order_sql = "postal_code {$dir}, id {$dir}";
				break;
			case 'country':
				$order_sql = "country {$dir}, id {$dir}";
				break;
			case 'geocode_status':
				$order_sql = "geocode_status {$dir}, id {$dir}";
				break;
			case 'also_here':
				// How many other terms have a location at the same address, counted as the
				// Also here column lists them (terms_at_same_location()); rows at one
				// address stay together.
				$enabled   = array_values( array_filter(
					$wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT taxonomy FROM %i', $wpdb->prefix . 'atcf_locations' ) ),
					array( 'ATCF_Options', 'is_taxonomy_enabled' )
				) );
				$order_sql = $enabled
					? $wpdb->prepare(
						"( SELECT COUNT( DISTINCT o.term_id ) FROM %i o WHERE l.normalized_address <> '' AND l.lat IS NOT NULL AND l.lng IS NOT NULL AND o.normalized_address = l.normalized_address AND o.lat IS NOT NULL AND o.lng IS NOT NULL AND o.term_id <> l.term_id AND o.taxonomy IN (" . implode( ',', array_fill( 0, count( $enabled ), '%s' ) ) . ') )',
						array_merge( array( $wpdb->prefix . 'atcf_locations' ), $enabled )
					) . " {$dir}, normalized_address {$dir}, id {$dir}"
					: "id {$dir}";
				break;
			default:
				$order_sql = "id {$dir}";
				break;
		}

		$table = $wpdb->prefix . 'atcf_locations';
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) . $where_sql );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT l.* FROM %i l', $table ) . $where_sql . ' ORDER BY ' . $order_sql . $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, $offset )
		);

		return array(
			'rows' => $rows,
			'total' => $total,
		);
	}

	// --------------------------------------------------------------------------
	// Write
	// --------------------------------------------------------------------------

	/**
	 * Insert a new location. Returns the new ID or WP_Error.
	 *
	 * @since 1.0.0
	 * @param array $data Location data (term_id, taxonomy, and field values).
	 * @return int|WP_Error New location ID.
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$prepared = self::prepare_data( $data );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$prepared['normalized_address'] = self::build_normalized_address( $prepared );

		$result = $wpdb->insert( $wpdb->prefix . 'atcf_locations', $prepared );
		if ( false === $result ) {
			return new WP_Error( 'atcf_db_error', __( 'Could not save location.', 'as-the-crow-flies' ) );
		}

		$id = (int) $wpdb->insert_id;

		do_action( 'atcf_location_changed', $prepared['taxonomy'] ?? '' );

		// Queue before flushing the cache so the cache reflects the new geocode_status.
		if ( 'US' === ( $prepared['country'] ?? 'US' )
			&& null === ( $prepared['lat'] ?? null )
			&& ! empty( $prepared['postal_code'] ) ) {
			self::queue_for_geocoding( $id );
		}

		static::flush_term_cache( (int) ( $prepared['term_id'] ?? 0 ) );

		return $id;
	}

	/**
	 * Update an existing location. Returns true or WP_Error.
	 *
	 * @since 1.0.0
	 * @param int   $id   Location ID.
	 * @param array $data Field values to update.
	 * @return true|WP_Error
	 */
	public static function update( int $id, array $data ) {
		global $wpdb;

		$existing          = $wpdb->get_row(
			$wpdb->prepare( "SELECT term_id, taxonomy, country, address_line, address_line2, postal_code, normalized_address FROM {$wpdb->prefix}atcf_locations WHERE id = %d", $id )
		);
		$existing_taxonomy = (string) ( $existing->taxonomy ?? '' );
		$existing_term_id  = (int) ( $existing->term_id ?? 0 );

		$prepared = self::prepare_data( $data, $id );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		// A key from the geocoder stays until the address itself changes.
		$prepared['normalized_address'] = $existing && self::build_normalized_address( $existing ) === self::build_normalized_address( $prepared )
			? (string) $existing->normalized_address
			: self::build_normalized_address( $prepared );

		$result = $wpdb->update(
			$wpdb->prefix . 'atcf_locations',
			$prepared,
			array( 'id' => $id )
		);

		if ( false === $result ) {
			return new WP_Error( 'atcf_db_error', __( 'Could not update location.', 'as-the-crow-flies' ) );
		}

		do_action( 'atcf_location_changed', $existing_taxonomy ?: ( $prepared['taxonomy'] ?? '' ) );

		// Re-queue before flushing the cache so the cache reflects the new geocode_status.
		if ( 'US' === ( $prepared['country'] ?? 'US' )
			&& null === ( $prepared['lat'] ?? null )
			&& ( isset( $prepared['address_line'] ) || isset( $prepared['postal_code'] ) ) ) {
			self::queue_for_geocoding( $id );
		}

		if ( $existing_term_id > 0 ) {
			static::flush_term_cache( $existing_term_id );
		}

		return true;
	}

	/**
	 * Clear coordinates and re-queue geocoding for a batch of location IDs.
	 *
	 * @since 1.0.0
	 * @param int[] $ids Location IDs.
	 */
	public static function bulk_clear_coords( array $ids ): void {
		if ( ! empty( $ids ) ) {
			self::clear_coords( array( 'ids' => $ids ) );
		}
	}

	/**
	 * Clear the coordinates of locations in one UPDATE: the given IDs, or all of a
	 * taxonomy's or a term's; US locations go back to pending geocoding. Each affected
	 * term's cache is cleared (which fires atcf_term_location_changed), then
	 * atcf_location_changed fires.
	 *
	 * @since 1.0.0
	 * @param array $where Either 'ids' (int[]), or optional 'taxonomy' (string) and
	 *                     'term_id' (int). Empty clears every location's coordinates.
	 */
	public static function clear_coords( array $where = array() ): void {
		global $wpdb;
		if ( isset( $where['ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'intval', (array) $where['ids'] ) ) );
			if ( empty( $ids ) ) {
				return;
			}
			$term_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT term_id FROM {$wpdb->prefix}atcf_locations WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				$ids
			) );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}atcf_locations
				 SET lat = NULL, lng = NULL,
				     geocode_status = CASE WHEN country = 'US' THEN 'pending' ELSE NULL END
				 WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				$ids
			) );
		} else {
			// An empty filter matches every row ('' = '' and 0 = 0 are true).
			$taxonomy = (string) ( $where['taxonomy'] ?? '' );
			$term_id  = (int) ( $where['term_id'] ?? 0 );
			$term_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT term_id FROM {$wpdb->prefix}atcf_locations
				 WHERE ( %s = '' OR taxonomy = %s ) AND ( %d = 0 OR term_id = %d )",
				$taxonomy,
				$taxonomy,
				$term_id,
				$term_id
			) );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}atcf_locations
				 SET lat = NULL, lng = NULL,
				     geocode_status = CASE WHEN country = 'US' THEN 'pending' ELSE NULL END
				 WHERE ( %s = '' OR taxonomy = %s ) AND ( %d = 0 OR term_id = %d )",
				$taxonomy,
				$taxonomy,
				$term_id,
				$term_id
			) );
		}
		// Delete each term's cache by key (a SQL pattern delete misses a persistent object cache).
		foreach ( array_map( 'intval', (array) $term_ids ) as $tid ) {
			static::flush_term_cache( $tid );
		}
		do_action( 'atcf_location_changed', (string) ( $where['taxonomy'] ?? '' ) );
	}

	/**
	 * Delete a single location by ID.
	 *
	 * @since 1.0.0
	 * @param int $id Location ID.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		$existing = $wpdb->get_row(
			$wpdb->prepare( "SELECT term_id, taxonomy FROM {$wpdb->prefix}atcf_locations WHERE id = %d", $id )
		);
		$taxonomy = (string) ( $existing->taxonomy ?? '' );
		$term_id  = (int) ( $existing->term_id ?? 0 );
		$deleted  = (bool) $wpdb->delete( $wpdb->prefix . 'atcf_locations', array( 'id' => $id ), array( '%d' ) );
		if ( $deleted ) {
			if ( $taxonomy ) {
				do_action( 'atcf_location_changed', $taxonomy );
			}
			if ( $term_id > 0 ) {
				static::flush_term_cache( $term_id );
			}
		}
		return $deleted;
	}

	/**
	 * Delete all locations for a term.
	 *
	 * @since 1.0.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return int Number of rows deleted.
	 */
	public static function delete_for_term( int $term_id, string $taxonomy ): int {
		global $wpdb;
		$deleted = (int) $wpdb->delete(
			$wpdb->prefix . 'atcf_locations',
			array(
				'term_id' => $term_id,
				'taxonomy' => $taxonomy,
			),
			array( '%d', '%s' )
		);
		if ( $deleted > 0 ) {
			do_action( 'atcf_location_changed', $taxonomy );
			static::flush_term_cache( $term_id );
		}
		return $deleted;
	}

	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------

	/**
	 * Sanitize, normalize, and auto-split address fields for a location row.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $data Raw input data.
	 * @param int|null $id   Existing location ID (for updates; null for inserts).
	 * @return array|WP_Error Prepared data array.
	 */
	private static function prepare_data( array $data, ?int $id = null ) {
		$required = array( 'term_id', 'taxonomy' );
		if ( null === $id ) {
			foreach ( $required as $field ) {
				if ( empty( $data[ $field ] ) ) {
					return new WP_Error(
						'atcf_missing_field',
						/* translators: %s: field name */
						sprintf( __( 'Missing required field: %s', 'as-the-crow-flies' ), $field )
					);
				}
			}
		}

		$out = array();

		if ( isset( $data['term_id'] ) ) {
			$out['term_id'] = (int) $data['term_id'];
		}
		if ( isset( $data['taxonomy'] ) ) {
			$out['taxonomy'] = sanitize_key( $data['taxonomy'] );
		}

		$country = strtoupper( sanitize_text_field( $data['country'] ?? 'US' ) );
		if ( '' === $country ) {
			$country = 'US';
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			return new WP_Error( 'atcf_invalid_country', __( 'Country must be a two-letter ISO 3166-1 code, such as US.', 'as-the-crow-flies' ) );
		}
		$out['country'] = $country;

		$out['label'] = sanitize_text_field( $data['label'] ?? '' );

		// Auto-split: move secondary component from address_line to address_line2.
		$address_line  = sanitize_text_field( $data['address_line'] ?? '' );
		$address_line2 = sanitize_text_field( $data['address_line2'] ?? '' );

		if ( '' === $address_line2 && '' !== $address_line ) {
			list( $address_line, $address_line2 ) = self::split_secondary_address( $address_line );
		}

		$out['address_line']  = $address_line;
		$out['address_line2'] = $address_line2;

		$out['locality']    = sanitize_text_field( $data['locality'] ?? '' );
		$out['region']      = sanitize_text_field( $data['region'] ?? '' );
		$out['postal_code'] = ATCF_Distance::normalize_postal_code(
			sanitize_text_field( $data['postal_code'] ?? '' ),
			$country
		);
		if ( strlen( $out['postal_code'] ) > 10 ) { // The column is VARCHAR(10).
			return new WP_Error( 'atcf_invalid_postal_code', __( 'Postal code is too long.', 'as-the-crow-flies' ) );
		}

		// Coordinates.
		$lat = isset( $data['lat'] ) && '' !== (string) $data['lat'] ? (float) $data['lat'] : null;
		$lng = isset( $data['lng'] ) && '' !== (string) $data['lng'] ? (float) $data['lng'] : null;

		if ( ( null !== $lat ) !== ( null !== $lng ) ) {
			return new WP_Error( 'atcf_partial_coords', __( 'Both latitude and longitude are required.', 'as-the-crow-flies' ) );
		}

		if ( null !== $lat && null !== $lng ) {
			if ( ! ATCF_Distance::is_valid_coordinate( $lat, $lng ) ) {
				return new WP_Error( 'atcf_invalid_coords', __( 'Invalid coordinates.', 'as-the-crow-flies' ) );
			}
			$out['lat'] = $lat;
			$out['lng'] = $lng;
			// Honor explicit geocode_status from caller; otherwise mark as user-provided (null).
			$out['geocode_status'] = array_key_exists( 'geocode_status', $data ) ? $data['geocode_status'] : null;
		} else {
			$out['lat'] = null;
			$out['lng'] = null;
		}

		return $out;
	}

	/**
	 * Secondary unit designators from USPS Publication 28, Appendix C2, that take an
	 * identifier ("Suite 200"), at the unit level, as a regex alternation.
	 */
	private const UNIT_DESIGNATORS = 'apartment|apt|department|dept|hangar|hngr|key|lot|pier|room|rm|slip|space|spc|stop|suite|ste|trailer|trlr|unit';

	/**
	 * Publication 28 designators that need no identifier ("Rear", "Penthouse"), mapped
	 * to its abbreviation.
	 */
	private const STANDALONE_DESIGNATORS = array(
		'basement'  => 'bsmt',
		'bsmt'      => 'bsmt',
		'front'     => 'frnt',
		'frnt'      => 'frnt',
		'lobby'     => 'lbby',
		'lbby'      => 'lbby',
		'lower'     => 'lowr',
		'lowr'      => 'lowr',
		'office'    => 'ofc',
		'ofc'       => 'ofc',
		'penthouse' => 'ph',
		'ph'        => 'ph',
		'rear'      => 'rear',
		'side'      => 'side',
		'upper'     => 'uppr',
		'uppr'      => 'uppr',
	);

	/** A unit identifier: a token with a digit ("200", "4B", "A-1"), or a single letter. */
	private const UNIT_ID = '(?:(?=[a-z0-9-]*\d)[a-z0-9]+(?:-[a-z0-9]+)*|[a-z](?![a-z0-9]))';

	/** A floor identifier: up to three digits with an optional letter, or a single letter. */
	private const FLOOR_ID = '(?:\d{1,3}[a-z]?|[a-z])(?![a-z0-9])';

	/**
	 * Split the secondary part (suite, unit, floor, building, "#4B", "Rear") off the end
	 * of address line 1.
	 *
	 * Returns [ address_line, address_line2 ]; address_line2 is empty when line 1 has no
	 * secondary part. A designator counts only when followed by an identifier ("Ste 200",
	 * "Bldg C", "3rd Floor"), so street and building names such as "Lot Road" or "Empire
	 * State Building" stay whole. Designators that need no identifier ("Rear", "Lobby")
	 * count only after a comma at the end of the line, so "Front Street" stays whole too.
	 *
	 * @since 1.0.0
	 *
	 * @param string $address_line Raw address_line value.
	 * @return string[] [ $address_line, $address_line2 ]
	 */
	public static function split_secondary_address( string $address_line ): array {
		$pattern = '/(?:,\s*|\s+)(?:\d{1,3}(?:st|nd|rd|th)\s+(?:floor|fl)\b'
			. '|(?:floor|fl)\b\.?\s*#?\s*' . self::FLOOR_ID
			. '|(?:building|bldg|' . self::UNIT_DESIGNATORS . ')\b\.?\s*#?\s*' . self::UNIT_ID
			. '|#\s*' . self::UNIT_ID . ')'
			. '|,\s*(?:' . implode( '|', array_keys( self::STANDALONE_DESIGNATORS ) ) . ')\b\.?(?:\s*#?\s*' . self::UNIT_ID . ')?\s*$/i';

		if ( preg_match( $pattern, $address_line, $matches, PREG_OFFSET_CAPTURE ) && $matches[0][1] > 0 ) {
			$offset = $matches[0][1];
			return array(
				trim( substr( $address_line, 0, $offset ) ),
				trim( substr( $address_line, $offset ), " \t," ),
			);
		}

		return array( $address_line, '' );
	}

	/**
	 * An address's normalized street and secondary key, wherever the secondary part was
	 * typed: split off the end of line 1, on line 2, or both (line 1's part comes first).
	 *
	 * @since 1.0.0
	 *
	 * @param string $line1 Address line 1.
	 * @param string $line2 Address line 2.
	 * @return string[] Normalized street (normalize_address_line1()) and secondary key (secondary_key()).
	 */
	public static function normalize_address( string $line1, string $line2 = '' ): array {
		list( $street, $secondary ) = self::split_secondary_address( $line1 );
		return array(
			self::normalize_address_line1( $street ),
			self::secondary_key( trim( $secondary . ' ' . $line2 ) ),
		);
	}

	/**
	 * The canonical identity of an address's secondary part, for comparing addresses.
	 *
	 * Follows USPS Publication 28: the designator word only labels the identifier, so
	 * "Suite 200", "Ste. 200", "Apt 200" and "#200" all give "unit 200". A building keeps
	 * its own level ("bldg c unit 200"), since unit numbers repeat across the buildings
	 * of a complex. A floor counts only when there is no unit ("fl 3"), since a unit
	 * already names its floor. Designators that need no identifier keep their
	 * abbreviation ("rear", "ph 2"). Text with no designator at all is a bare identifier
	 * ("200" gives "unit 200") or else is kept as lowercase text, so unknown forms still
	 * only match themselves.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Secondary address text (line 2, or the part split off line 1).
	 * @return string Secondary key, or '' when there is none.
	 */
	private static function secondary_key( string $text ): string {
		$text = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[.,;]/', ' ', strtolower( $text ) ) ) );
		if ( '' === $text ) {
			return '';
		}

		$pattern = '/(?<ord>\d{1,3})(?:st|nd|rd|th)\s+(?:floor|fl)\b'
			. '|\b(?:building|bldg)\b\s*#?\s*(?<bid>' . self::UNIT_ID . ')'
			. '|\b(?:floor|fl)\b\s*#?\s*(?<fid>' . self::FLOOR_ID . ')'
			. '|(?:\b(?:' . self::UNIT_DESIGNATORS . ')\b\s*#?\s*|#\s*)(?<uid>' . self::UNIT_ID . ')'
			. '|\b(?<std>' . implode( '|', array_keys( self::STANDALONE_DESIGNATORS ) ) . ')\b(?:\s*#?\s*(?<sid>' . self::UNIT_ID . '))?/';

		$building = '';
		$floor    = '';
		$units    = array();
		if ( preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( '' !== ( $m['bid'] ?? '' ) ) {
					$building = str_replace( '-', '', $m['bid'] );
				} elseif ( '' !== ( $m['ord'] ?? '' ) ) {
					$floor = $m['ord'];
				} elseif ( '' !== ( $m['fid'] ?? '' ) ) {
					$floor = $m['fid'];
				} elseif ( '' !== ( $m['uid'] ?? '' ) ) {
					$units[] = 'unit ' . str_replace( '-', '', $m['uid'] );
				} elseif ( '' !== ( $m['std'] ?? '' ) ) {
					$units[] = trim( self::STANDALONE_DESIGNATORS[ $m['std'] ] . ' ' . str_replace( '-', '', $m['sid'] ?? '' ) );
				}
			}
		} elseif ( preg_match( '/^#?\s*(' . self::UNIT_ID . ')$/', $text, $m ) ) {
			return 'unit ' . str_replace( '-', '', $m[1] );
		} else {
			return $text;
		}

		$parts = array();
		if ( '' !== $building ) {
			$parts[] = 'bldg ' . $building;
		}
		if ( $units ) {
			$parts = array_merge( $parts, $units );
		} elseif ( '' !== $floor ) {
			$parts[] = 'fl ' . $floor;
		}
		return implode( ' ', $parts );
	}

	/**
	 * DIY normalization for address_line (line 1): lowercase, drop apostrophes, periods and
	 * commas, turn other punctuation except hyphens and slashes into spaces, expand common
	 * street abbreviations. Used when the Census-returned form is not yet available.
	 *
	 * @since 1.0.0
	 *
	 * @param string $line Raw address line 1.
	 * @return string
	 */
	public static function normalize_address_line1( string $line ): string {
		if ( '' === $line ) {
			return '';
		}
		$abbrevs = array(
			'st'   => 'street',
			'ave'  => 'avenue',
			'blvd' => 'boulevard',
			'dr'   => 'drive',
			'rd'   => 'road',
			'ln'   => 'lane',
			'ct'   => 'court',
			'pl'   => 'place',
			'pkwy' => 'parkway',
			'hwy'  => 'highway',
			'n'    => 'north',
			's'    => 'south',
			'e'    => 'east',
			'w'    => 'west',
			'nw'   => 'northwest',
			'ne'   => 'northeast',
			'sw'   => 'southwest',
			'se'   => 'southeast',
		);

		// As in USPS addresses: apostrophes, periods and commas go ("Fisherman's" and
		// "Fishermans" are one word), other punctuation separates words, and hyphens and
		// slashes stay ("123-45", "1/2"). Abbreviations are whole words only.
		$line  = preg_replace( "/['\u{2018}\u{2019}.,]/u", '', strtolower( $line ) );
		$line  = trim( preg_replace( '/[^\p{L}\p{N}\/-]+/u', ' ', $line ) );
		$words = explode( ' ', $line );
		foreach ( $words as $i => $word ) {
			if ( isset( $abbrevs[ $word ] ) ) {
				$words[ $i ] = $abbrevs[ $word ];
			}
		}
		$line = implode( ' ', $words );
		return trim( $line );
	}

	/**
	 * Use a standard street form, such as the geocoder's, in a location's normalized
	 * address in place of the entered one (see build_normalized_address()).
	 *
	 * Called by the geocoder after a successful match, and when a location is copied
	 * to another term.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $id                Location ID.
	 * @param string $normalized_street Street portion (e.g. the Census-returned "350 5TH AVE").
	 */
	public static function set_normalized_address( int $id, string $normalized_street ): void {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT term_id, country, address_line, address_line2, postal_code FROM {$wpdb->prefix}atcf_locations WHERE id = %d", $id )
		);
		if ( ! $row ) {
			return;
		}
		$wpdb->update(
			$wpdb->prefix . 'atcf_locations',
			array( 'normalized_address' => self::build_normalized_address( $row, $normalized_street ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		static::flush_term_cache( (int) $row->term_id );
	}

	/**
	 * Mark a location's geocode_status and optionally set coordinates.
	 *
	 * @since 1.0.0
	 *
	 * @param int        $id     Location ID.
	 * @param string     $status New geocode_status value.
	 * @param float|null $lat    Latitude (null to leave unchanged).
	 * @param float|null $lng    Longitude (null to leave unchanged).
	 */
	public static function set_geocode_result( int $id, string $status, ?float $lat = null, ?float $lng = null ): void {
		global $wpdb;

		$term_id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT term_id FROM {$wpdb->prefix}atcf_locations WHERE id = %d", $id )
		);

		$data   = array( 'geocode_status' => $status );
		$format = array( '%s' );

		if ( null !== $lat && null !== $lng ) {
			$data['lat'] = $lat;
			$data['lng'] = $lng;
			$format[]    = '%.7f';
			$format[]    = '%.7f';
		}

		$wpdb->update(
			$wpdb->prefix . 'atcf_locations',
			$data,
			array( 'id' => $id ),
			$format,
			array( '%d' )
		);

		if ( $term_id > 0 ) {
			static::flush_term_cache( $term_id );
		}
	}

	/**
	 * Queue a location for Census geocoding.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Location ID.
	 */
	public static function queue_for_geocoding( int $id ): void {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'atcf_locations',
			array( 'geocode_status' => 'pending' ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Return IDs of pending US locations (no lat/lng, geocode_status = 'pending').
	 *
	 * @since 1.0.0
	 *
	 * @param int $limit Max rows to return.
	 * @return int[]
	 */
	public static function get_pending_geocode_ids( int $limit = 9999 ): array {
		global $wpdb;
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}atcf_locations
				 WHERE country = 'US' AND geocode_status = 'pending' AND lat IS NULL
				 LIMIT %d",
				$limit
			)
		);
		return array_map( 'intval', $rows );
	}

	/**
	 * Count non-US locations that have no coordinates.
	 * Used to generate the post-import admin notice.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function count_non_us_without_coords(): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}atcf_locations
				 WHERE country != %s AND lat IS NULL",
				'US'
			)
		);
	}

	// --------------------------------------------------------------------------
	// Term lifecycle
	// --------------------------------------------------------------------------

	/**
	 * Compare two location rows and determine whether they represent the same place.
	 *
	 * Uses the site's Location Matching settings (Settings → General → Location Matching):
	 *   - atcf_location_match_mode:          'address' | 'coords' | 'either' | 'both'
	 *   - atcf_location_match_radius:        numeric radius, in feet (miles mode) or meters (km mode)
	 *   - atcf_match_require_label_address:  if true, labels must also agree for an address hit
	 *   - atcf_match_require_label_coords:   if true, labels must also agree for a coordinate hit
	 *
	 * Address match: same_address().
	 * Coordinate match: both rows have coordinates and they fall within the configured radius.
	 *
	 * @since 1.0.0
	 * @param object $a First location row.
	 * @param object $b Second location row.
	 * @return bool
	 */
	public static function locations_match( object $a, object $b ): bool {
		$mode                = (string) get_option( 'atcf_location_match_mode', 'either' );
		$radius              = (float) get_option( 'atcf_location_match_radius', 82.0 );
		$unit                = (string) get_option( 'atcf_distance_units', 'miles' );
		$require_label_addr  = (bool) get_option( 'atcf_match_require_label_address', false );
		$require_label_coord = (bool) get_option( 'atcf_match_require_label_coords', false );

		$addr_match = false;
		if ( 'coords' !== $mode ) {
			$addr_match = self::same_address( $a, $b );

			if ( $addr_match && $require_label_addr ) {
				$addr_match = ( $a->label ?? '' ) === ( $b->label ?? '' );
			}
		}

		$coord_match = false;
		if ( 'address' !== $mode ) {
			$a_lat = isset( $a->lat ) && null !== $a->lat ? (float) $a->lat : null;
			$a_lng = isset( $a->lng ) && null !== $a->lng ? (float) $a->lng : null;
			$b_lat = isset( $b->lat ) && null !== $b->lat ? (float) $b->lat : null;
			$b_lng = isset( $b->lng ) && null !== $b->lng ? (float) $b->lng : null;

			// Units of one building, and the building itself, share coordinates but are
			// different places.
			if ( null !== $a_lat && null !== $a_lng && null !== $b_lat && null !== $b_lng
				&& ! self::different_secondary_units( $a, $b ) ) {
				$dist_km     = ATCF_Distance::great_circle_distance( $a_lat, $a_lng, $b_lat, $b_lng );
				$limit_km    = ATCF_Distance::sub_unit_to_km( (float) $radius, 'miles' === $unit ? 'miles' : 'km' );
				$coord_match = $dist_km <= $limit_km;

				if ( $coord_match && $require_label_coord ) {
					$coord_match = ( $a->label ?? '' ) === ( $b->label ?? '' );
				}
			}
		}

		switch ( $mode ) {
			case 'address':
				return $addr_match;
			case 'coords':
				return $coord_match;
			case 'both':
				return $addr_match && $coord_match;
			default:
				return $addr_match || $coord_match;
		}
	}

	/**
	 * Whether two addresses name different secondary units (USPS Publication 28: suite,
	 * apartment, unit, room, building, floor, or a designator such as Rear or Penthouse):
	 * both have a street and their secondary keys differ, one and none included. Such
	 * locations are never the same place, even at the same coordinates. A location
	 * without a street (coordinates only) names no unit to compare, so it doesn't
	 * conflict.
	 *
	 * Read from the address lines as entered (normalize_address()): a geocoder's
	 * standard street form never includes the secondary unit.
	 *
	 * @since 1.0.0
	 * @param array|object $a Location row or incoming data, with address_line and address_line2.
	 * @param array|object $b Location row or incoming data.
	 * @return bool
	 */
	public static function different_secondary_units( $a, $b ): bool {
		$a                          = (array) $a;
		$b                          = (array) $b;
		list( $a_street, $a_suite ) = self::normalize_address( (string) ( $a['address_line'] ?? '' ), (string) ( $a['address_line2'] ?? '' ) );
		list( $b_street, $b_suite ) = self::normalize_address( (string) ( $b['address_line'] ?? '' ), (string) ( $b['address_line2'] ?? '' ) );
		return '' !== $a_street && '' !== $b_street && $a_suite !== $b_suite;
	}

	/**
	 * Delete location rows whose term_id no longer corresponds to a WordPress term.
	 *
	 * Intended to run on plugin activation to remove rows left behind by term
	 * deletions that occurred before this integration was in place.
	 *
	 * @since 1.0.0
	 * @return int Total number of rows deleted.
	 */
	public static function delete_orphans(): int {
		global $wpdb;

		$term_ids = self::term_ids_with_locations();

		if ( empty( $term_ids ) ) {
			return 0;
		}

		// Resolve which of these term IDs still exist in a single query; the rest are
		// orphans. Avoids one get_term() per distinct term_id.
		$existing = array_map(
			'intval',
			(array) get_terms(
				array(
					'include'    => $term_ids,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			)
		);
		$orphans  = array_values( array_diff( $term_ids, $existing ) );
		if ( empty( $orphans ) ) {
			return 0;
		}

		// Delete all orphan rows in one statement.
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}atcf_locations WHERE term_id IN (" . implode( ',', array_fill( 0, count( $orphans ), '%d' ) ) . ')',
				$orphans
			)
		);

		// Spans multiple (possibly all) taxonomies, so signal unscoped, same as
		// bulk_clear_coords(), so taxonomy-level caches are flushed too.
		do_action( 'atcf_location_changed', '' );
		foreach ( $orphans as $term_id ) {
			static::flush_term_cache( $term_id );
		}

		return $deleted;
	}
}
