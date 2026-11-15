<?php
/**
 * Distance calculation, centroid lookup and coordinate validation.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Distance {

	const EARTH_RADIUS_KM = 6371.0;
	const KM_PER_MILE     = 1.60934;

	/** Feet in a kilometer. */
	const FEET_PER_KM = 3280.84;

	/**
	 * A distance unit, 'miles' or 'km'; anything else gives the site's default unit.
	 *
	 * @since 1.0.0
	 * @param mixed $unit Requested unit.
	 * @return string
	 */
	public static function valid_unit( $unit ): string {
		return in_array( $unit, array( 'miles', 'km' ), true ) ? $unit : (string) get_option( 'atcf_distance_units', 'miles' );
	}

	/**
	 * A short distance in the unit's small sub-unit (feet for miles, meters for km), in km.
	 * Used for the location-matching and import-conflict radii.
	 *
	 * @since 1.0.0
	 * @param float  $value Distance in feet or meters.
	 * @param string $unit  'miles' (feet) or 'km' (meters).
	 * @return float
	 */
	public static function sub_unit_to_km( float $value, string $unit ): float {
		return 'km' === $unit ? $value / 1000.0 : $value / self::FEET_PER_KM;
	}

	// --------------------------------------------------------------------------
	// Public API
	// --------------------------------------------------------------------------

	/**
	 * Return term IDs that have at least one location within radius of a postal code.
	 *
	 * This is the primary detection function — HT and other plugins call this.
	 *
	 * @since 1.0.0
	 * @param string $postal_code Reference postal code.
	 * @param float  $radius      Search radius.
	 * @param string $unit        'miles' or 'km'.
	 * @param string $taxonomy    Taxonomy slug to limit results; empty = all taxonomies.
	 * @param string $country     ISO 3166-1 alpha-2 country code. Default 'US'.
	 * @return int[]
	 */
	public static function get_term_ids_within_radius(
		string $postal_code,
		float $radius,
		string $unit = 'miles',
		string $taxonomy = '',
		string $country = 'US'
	): array {
		$postal_code = self::normalize_postal_code( $postal_code, $country );
		if ( '' === $postal_code ) {
			return array();
		}

		$centroid = self::get_centroid( $postal_code, $country );
		if ( null === $centroid ) {
			return array();
		}

		$locations = self::query_locations_near(
			$centroid['lat'],
			$centroid['lng'],
			$radius,
			$unit,
			array(
				'taxonomy' => $taxonomy,
				'country' => $country,
			)
		);

		$term_ids = array_values(
			array_unique( array_map( 'intval', array_column( $locations, 'term_id' ) ) )
		);

		/**
		 * Filters the resolved term ID list.
		 *
		 * @since 1.0.0
		 * @param int[]  $term_ids    Resolved term IDs.
		 * @param string $postal_code Reference postal code.
		 * @param float  $radius      Search radius.
		 * @param string $unit        Unit of measurement.
		 * @param string $taxonomy    Taxonomy slug or empty.
		 * @param string $country     Country code.
		 */
		return apply_filters( 'atcf_term_ids_within_radius', $term_ids, $postal_code, $radius, $unit, $taxonomy, $country );
	}

	/**
	 * Return full location rows within radius of a reference point.
	 *
	 * @since 1.0.0
	 * @param string $postal_code Reference postal code (ignored when lat/lng provided).
	 * @param float  $radius      Search radius.
	 * @param string $unit        'miles' or 'km'.
	 * @param array  $args {
	 *   Query arguments.
	 *
	 *   @type string  $taxonomy  Limit to this taxonomy slug.
	 *   @type int     $term_id   Limit to a single term ID.
	 *   @type int[]   $term_ids  Limit to these term IDs (takes precedence over term_id when non-empty).
	 *   @type string  $country   Country scope for centroid lookup.
	 *   @type int     $limit     Max rows to return. Default 20.
	 *   @type string  $orderby   'distance' (default), 'label', 'term_name'.
	 *   @type float   $lat       Reference latitude (bypasses centroid lookup).
	 *   @type float   $lng       Reference longitude (bypasses centroid lookup).
	 * }
	 * @return array[] Location rows with distance_km and distance_miles appended.
	 */
	public static function get_locations_within_radius(
		string $postal_code,
		float $radius,
		string $unit = 'miles',
		array $args = array()
	): array {
		$lat = $args['lat'] ?? null;
		$lng = $args['lng'] ?? null;

		if ( null !== $lat && null !== $lng && self::is_valid_coordinate( (float) $lat, (float) $lng ) ) {
			$ref_lat = (float) $lat;
			$ref_lng = (float) $lng;
		} else {
			$country     = $args['country'] ?? 'US';
			$postal_code = self::normalize_postal_code( $postal_code, $country );
			if ( '' === $postal_code ) {
				return array();
			}
			$centroid = self::get_centroid( $postal_code, $country );
			if ( null === $centroid ) {
				return array();
			}
			$ref_lat = $centroid['lat'];
			$ref_lng = $centroid['lng'];
		}

		return self::query_locations_near( $ref_lat, $ref_lng, $radius, $unit, $args );
	}

	/**
	 * Decimal places of the location coordinates that distances are measured from: all
	 * seven stored when location data is shared (ATCF_Options::shares_locations()),
	 * otherwise two (about 1 km), so that distances from reference points of the caller's
	 * choosing can't pinpoint a location whose coordinates aren't shared.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public static function coordinate_decimals(): int {
		return ATCF_Options::shares_locations() ? 7 : 2;
	}

	/**
	 * A location coordinate as distances are measured from it; see coordinate_decimals().
	 *
	 * @since 1.0.0
	 * @param float $coordinate Latitude or longitude.
	 * @return float
	 */
	public static function measured_coordinate( float $coordinate ): float {
		return round( $coordinate, self::coordinate_decimals() );
	}

	/**
	 * Build a coordinate box that contains every point within a radius, for pre-filtering.
	 *
	 * The latitude box is always safe. The longitude box is only safe when it cannot wrap the
	 * antimeridian or span a pole, where it could wrongly exclude points in range, so the
	 * longitude bounds are null in those cases. Callers must still check the precise distance.
	 *
	 * @since 1.0.0
	 * @param float $lat       Center latitude.
	 * @param float $lng       Center longitude.
	 * @param float $radius_km Radius in kilometers.
	 * @return array { lat_min: float, lat_max: float, lng_min: ?float, lng_max: ?float }
	 */
	public static function bounding_box( float $lat, float $lng, float $radius_km ): array {
		$lat_delta = $radius_km / 110.574;
		$box       = array(
			'lat_min' => $lat - $lat_delta,
			'lat_max' => $lat + $lat_delta,
			'lng_min' => null,
			'lng_max' => null,
		);

		$cos = cos( deg2rad( $lat ) );
		if ( $cos > 0.0001 ) {
			$lng_delta = $radius_km / ( 111.320 * $cos );
			if ( $lng_delta < 180.0
				&& $box['lat_max'] < 90.0 && $box['lat_min'] > -90.0
				&& ( $lng - $lng_delta ) >= -180.0 && ( $lng + $lng_delta ) <= 180.0 ) {
				$box['lng_min'] = $lng - $lng_delta;
				$box['lng_max'] = $lng + $lng_delta;
			}
		}
		return $box;
	}

	/**
	 * Check whether a single location row is within radius of a coordinate pair.
	 *
	 * @since 1.0.0
	 * @param object|array $location Location row with lat/lng or postal_code/country fields.
	 * @param float        $ref_lat  Reference latitude.
	 * @param float        $ref_lng  Reference longitude.
	 * @param float        $radius   Search radius.
	 * @param string       $unit     'miles' or 'km'.
	 * @return bool
	 */
	public static function is_within_radius( $location, float $ref_lat, float $ref_lng, float $radius, string $unit = 'miles' ): bool {
		$location = (object) $location;
		$loc_lat  = null;
		$loc_lng  = null;

		if ( isset( $location->lat ) && null !== $location->lat && null !== $location->lng ) {
			$loc_lat = (float) $location->lat;
			$loc_lng = (float) $location->lng;
		} elseif ( isset( $location->postal_code ) && isset( $location->country ) ) {
			$centroid = self::get_centroid( $location->postal_code, $location->country );
			if ( $centroid ) {
				$loc_lat = $centroid['lat'];
				$loc_lng = $centroid['lng'];
			}
		}

		if ( null === $loc_lat ) {
			return false;
		}

		$distance_km = self::great_circle_distance( $ref_lat, $ref_lng, self::measured_coordinate( $loc_lat ), self::measured_coordinate( $loc_lng ) );
		$limit_km    = 'miles' === $unit ? $radius * self::KM_PER_MILE : $radius;

		return $distance_km <= $limit_km;
	}

	/**
	 * Resolve a directions provider slug to a valid value.
	 *
	 * Accepts an explicit provider slug or empty string. Empty string (or any
	 * unrecognized value) falls back to the site-level atcf_directions_provider
	 * setting, which itself defaults to 'google'.
	 *
	 * @since 1.0.0
	 * @param string $pref Explicit provider slug, or '' to use the site setting.
	 * @return string One of: 'google', 'apple', 'waze', 'osm', 'geo'.
	 */
	public static function resolve_provider( string $pref = '' ): string {
		$valid = array( 'google', 'apple', 'waze', 'osm', 'geo' );
		if ( in_array( $pref, $valid, true ) ) {
			return $pref;
		}
		$site = (string) get_option( 'atcf_directions_provider', 'google' );
		return in_array( $site, $valid, true ) ? $site : 'google';
	}

	/**
	 * Return a directions URL for a location.
	 *
	 * @since 1.0.0
	 * @param object|array $location Location row.
	 * @param string       $provider 'google' (default), 'apple', 'osm', 'waze', 'geo'.
	 * @return string URL, or empty string if no usable coordinates or address, or location
	 *                data isn't shared.
	 */
	public static function get_directions_url( $location, string $provider = 'google' ): string {
		// Directions lead to the address, so there are none when it isn't shared.
		if ( ! ATCF_Options::shares_locations() ) {
			return '';
		}
		$location = (object) $location;

		$has_coords = isset( $location->lat ) && null !== $location->lat
			&& isset( $location->lng ) && null !== $location->lng;

		$lat = $has_coords ? (float) $location->lat : null;
		$lng = $has_coords ? (float) $location->lng : null;

		// The street as entered: the normalized form is a comparison key ("St. John's Pl"
		// gives "street johns place"), not something to search a map for.
		$address_parts = array_filter( array(
			$location->address_line ?? '',
			$location->locality ?? '',
			$location->region ?? '',
			$location->postal_code ?? '',
		) );
		$address_str   = implode( ', ', $address_parts );

		switch ( $provider ) {
			case 'apple':
				if ( $has_coords ) {
					return "https://maps.apple.com/?daddr={$lat},{$lng}";
				}
				return 'https://maps.apple.com/?daddr=' . rawurlencode( $address_str );

			case 'osm':
				if ( $has_coords ) {
					return "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lng}";
				}
				return '';

			case 'waze':
				if ( $has_coords ) {
					return "https://waze.com/ul?ll={$lat},{$lng}&navigate=yes";
				}
				return '';

			case 'geo':
				if ( $has_coords ) {
					$label = rawurlencode( $location->label ?? '' );
					return "geo:{$lat},{$lng}?q={$label}";
				}
				return '';

			case 'google':
			default:
				if ( $has_coords ) {
					return "https://www.google.com/maps/dir/?api=1&destination={$lat},{$lng}";
				}
				return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $address_str );
		}
	}

	/**
	 * Return numeric distance from a location row (must have distance_km or distance_miles set).
	 *
	 * @since 1.0.0
	 * @param object|array $location Location row returned by get_locations_within_radius().
	 * @param string       $unit     'miles' or 'km'.
	 * @return float|null
	 */
	public static function get_the_distance( $location, string $unit = 'miles' ): ?float {
		$location = (object) $location;
		if ( 'km' === $unit ) {
			return isset( $location->distance_km ) ? (float) $location->distance_km : null;
		}
		return isset( $location->distance_miles ) ? (float) $location->distance_miles : null;
	}

	/**
	 * Return a human-readable distance string.
	 *
	 * @since 1.0.0
	 * @param object|array $location       Location row with distance_km/distance_miles.
	 * @param string       $unit           'miles' or 'km'.
	 * @param string       $less_than_one  String for < 1 unit. Default 'less than a mile away'.
	 * @param string       $one            String for ~1 unit (1 to 1.5 units). Default 'about a mile away'.
	 * @param string       $more_than_one  sprintf format for > 1. Default 'About %s miles away'.
	 * @return string
	 */
	public static function the_distance(
		$location,
		string $unit = 'miles',
		string $less_than_one = '',
		string $one = '',
		string $more_than_one = ''
	): string {
		if ( '' === $less_than_one ) {
			$less_than_one = 'km' === $unit
				? __( 'less than a kilometer away', 'as-the-crow-flies' )
				: __( 'less than a mile away', 'as-the-crow-flies' );
		}
		if ( '' === $one ) {
			$one = 'km' === $unit
				? __( 'about a kilometer away', 'as-the-crow-flies' )
				: __( 'about a mile away', 'as-the-crow-flies' );
		}
		if ( '' === $more_than_one ) {
			$more_than_one = 'km' === $unit
				/* translators: %s: distance in km */
				? __( 'About %s km away', 'as-the-crow-flies' )
				/* translators: %s: distance in miles */
				: __( 'About %s miles away', 'as-the-crow-flies' );
		}

		$distance = self::get_the_distance( $location, $unit );
		if ( null === $distance ) {
			return '';
		}

		if ( $distance < 1 ) {
			return $less_than_one;
		}
		if ( $distance < 1.5 ) {
			return $one;
		}
		return sprintf( $more_than_one, number_format( $distance, 0 ) );
	}

	/**
	 * Find the nearest postal code to a coordinate pair.
	 *
	 * Returns the single closest centroid in the country. There is no implicit
	 * distance limit; the returned `distance_km` lets callers judge proximity, and
	 * the optional `$max_km` bound makes the method return null when the nearest
	 * centroid is farther than that. Countries whose centroids are disabled have none.
	 *
	 * The route that calls this is public, so the search first looks inside small
	 * bounding boxes around the point (cheap comparisons, distance computed only for the
	 * rows inside) and scans the whole country only when they hold no close enough match.
	 *
	 * @since 1.0.0
	 * @param float  $lat     Latitude.
	 * @param float  $lng     Longitude.
	 * @param string $country Country code. Default 'US'.
	 * @param float  $max_km  Optional maximum distance in km; 0 (default) = no limit.
	 * @return array|null Array with postal_code, country, distance_km; or null if not found
	 *                    (or beyond $max_km).
	 */
	public static function get_nearest_postal_code( float $lat, float $lng, string $country = 'US', float $max_km = 0.0 ): ?array {
		$country = strtoupper( $country );
		if ( ! self::is_valid_coordinate( $lat, $lng ) || in_array( $country, self::get_disabled_countries(), true ) ) {
			return null;
		}

		$row = null;
		foreach ( array( 110.0, 550.0, 0.0 ) as $box_km ) {
			$row = self::nearest_centroid( $lat, $lng, $country, $box_km );
			// The box holds every point within about $box_km of the center (bounding_box()
			// sizes longitude at the center's latitude, so keep a margin): a match closer
			// than that is the nearest overall, and nothing outside it is within a $max_km
			// that small.
			$inner_km = 0.9 * $box_km;
			if ( 0.0 === $box_km || ( $row && (float) $row->distance_km <= $inner_km ) || ( $max_km > 0 && $max_km <= $inner_km ) ) {
				break;
			}
		}

		if ( ! $row || ( $max_km > 0 && (float) $row->distance_km > $max_km ) ) {
			return null;
		}

		return array(
			'postal_code' => $row->postal_code,
			'country'     => $row->country,
			'distance_km' => (float) $row->distance_km,
		);
	}

	/**
	 * The centroid nearest a point within a box around it, or in the whole country.
	 *
	 * @since 1.0.0
	 * @param float  $lat       Latitude.
	 * @param float  $lng       Longitude.
	 * @param string $country   Country code.
	 * @param float  $radius_km Box half-size in km (see bounding_box()); 0 for the whole country.
	 * @return object|null Row with postal_code, country, distance_km.
	 */
	private static function nearest_centroid( float $lat, float $lng, string $country, float $radius_km ): ?object {
		global $wpdb;

		$box = $radius_km > 0
			? self::bounding_box( $lat, $lng, $radius_km )
			: array(
				'lat_min' => -90.0,
				'lat_max' => 90.0,
			);

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT postal_code, country,
				 ( %f * acos( LEAST( 1, GREATEST( -1,
				     cos(radians(%f)) * cos(radians(lat)) *
				     cos(radians(lng) - radians(%f)) +
				     sin(radians(%f)) * sin(radians(lat))
				 ) ) ) ) AS distance_km
				 FROM {$wpdb->prefix}atcf_postal_centroids
				 WHERE country = %s AND lat BETWEEN %f AND %f AND lng BETWEEN %f AND %f
				 ORDER BY distance_km ASC
				 LIMIT 1",
				self::EARTH_RADIUS_KM,
				$lat, $lng, $lat,
				$country,
				$box['lat_min'], $box['lat_max'],
				$box['lng_min'] ?? -180.0, $box['lng_max'] ?? 180.0
			)
		);
		return $row ? $row : null;
	}

	// --------------------------------------------------------------------------
	// Normalization
	// --------------------------------------------------------------------------

	/**
	 * Normalize a postal code for a given country.
	 *
	 * @since 1.0.0
	 * @param string $postal_code Raw postal code.
	 * @param string $country     ISO 3166-1 alpha-2 country code.
	 * @return string Normalized postal code, or empty string if invalid.
	 */
	public static function normalize_postal_code( string $postal_code, string $country = 'US' ): string {
		$postal_code = trim( $postal_code );

		switch ( strtoupper( $country ) ) {
			case 'US':
				// Strip Zip+4 suffix.
				$postal_code = preg_replace( '/^(\d{5})-?\d{4}$/', '$1', $postal_code );
				if ( ! preg_match( '/^\d{5}$/', $postal_code ) ) {
					return '';
				}
				return $postal_code;

			case 'CA':
				// Uppercase, strip space, keep first 3 chars (FSA) or full 6.
				$postal_code = strtoupper( str_replace( ' ', '', $postal_code ) );
				if ( preg_match( '/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $postal_code ) ) {
					return substr( $postal_code, 0, 3 ) . ' ' . substr( $postal_code, 3 );
				}
				if ( preg_match( '/^[A-Z]\d[A-Z]$/', $postal_code ) ) {
					return $postal_code;
				}
				return '';

			case 'GB':
				$postal_code = strtoupper( preg_replace( '/\s+/', '', $postal_code ) );
				$pattern     = self::postal_code_format( 'GB' );
				return ( $pattern && preg_match( $pattern, $postal_code ) ) ? $postal_code : '';

			default:
				return $postal_code;
		}
	}

	// --------------------------------------------------------------------------
	// Coordinate validation
	// --------------------------------------------------------------------------

	/**
	 * Check that lat/lng values are within valid ranges.
	 *
	 * @since 1.0.0
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return bool
	 */
	public static function is_valid_coordinate( float $lat, float $lng ): bool {
		return $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0
			&& ! ( 0.0 === $lat && 0.0 === $lng ); // Null Island guard.
	}

	// --------------------------------------------------------------------------
	// Internal helpers
	// --------------------------------------------------------------------------

	/**
	 * Look up a centroid by postal code and country.
	 *
	 * @since 1.0.0
	 *
	 * @param string $postal_code Normalized postal code.
	 * @param string $country     Country code.
	 * @return array{lat: float, lng: float}|null
	 */
	public static function get_centroid( string $postal_code, string $country ): ?array {
		global $wpdb;

		static $cache = array();
		$key          = $country . ':' . $postal_code;

		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}

		if ( count( $cache ) >= 1000 ) {
			$cache = array_slice( $cache, 500, null, true );
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT lat, lng FROM {$wpdb->prefix}atcf_postal_centroids WHERE country = %s AND postal_code = %s LIMIT 1",
				$country,
				$postal_code
			)
		);

		$cache[ $key ] = $row ? array(
			'lat' => (float) $row->lat,
			'lng' => (float) $row->lng,
		) : null;
		return $cache[ $key ];
	}

	/**
	 * Run the core distance query and return augmented location rows.
	 *
	 * @since 1.0.0
	 *
	 * @param float  $ref_lat Reference latitude.
	 * @param float  $ref_lng Reference longitude.
	 * @param float  $radius  Search radius.
	 * @param string $unit    'miles' or 'km'.
	 * @param array  $args    taxonomy, term_id, term_ids, country, limit (omit or 0 for every
	 *                        location in the radius), orderby.
	 * @return array[]
	 */
	private static function query_locations_near(
		float $ref_lat,
		float $ref_lng,
		float $radius,
		string $unit,
		array $args
	): array {
		global $wpdb;

		$radius_km = 'miles' === $unit ? $radius * self::KM_PER_MILE : $radius;
		$limit     = isset( $args['limit'] ) ? max( 0, (int) $args['limit'] ) : 0;
		$orderby   = $args['orderby'] ?? 'distance';

		$where = array();

		if ( ! empty( $args['taxonomy'] ) ) {
			$where[] = $wpdb->prepare( 'l.taxonomy = %s', $args['taxonomy'] );
		}

		$term_ids_filter = array_values( array_filter( array_map( 'intval', (array) ( $args['term_ids'] ?? array() ) ) ) );
		if ( ! empty( $term_ids_filter ) ) {
			$where[] = $wpdb->prepare( 'l.term_id IN (' . implode( ',', array_fill( 0, count( $term_ids_filter ), '%d' ) ) . ')', $term_ids_filter );
		} elseif ( ! empty( $args['term_id'] ) ) {
			$where[] = $wpdb->prepare( 'l.term_id = %d', (int) $args['term_id'] );
		}

		if ( ! empty( $args['country'] ) ) {
			$where[] = $wpdb->prepare( 'l.country = %s', $args['country'] );
		}

		// Disabled countries excluded.
		$disabled_countries = self::get_disabled_countries();
		if ( ! empty( $disabled_countries ) ) {
			$where[] = $wpdb->prepare( 'l.country NOT IN (' . implode( ',', array_fill( 0, count( $disabled_countries ), '%s' ) ) . ')', $disabled_countries );
		}

		// Distances are measured from the coordinates rounded to coordinate_decimals().
		$decimals = self::coordinate_decimals();

		// Bounding-box pre-filter: skip the expensive haversine for rows clearly
		// outside the radius (the HAVING still filters precisely). Applied to the
		// coalesced, rounded coords so centroid-fallback rows are preserved.
		$box     = self::bounding_box( $ref_lat, $ref_lng, $radius_km );
		$where[] = $wpdb->prepare( 'ROUND(COALESCE(l.lat, c.lat), %d) BETWEEN %f AND %f', $decimals, $box['lat_min'], $box['lat_max'] );
		if ( null !== $box['lng_min'] ) {
			$where[] = $wpdb->prepare( 'ROUND(COALESCE(l.lng, c.lng), %d) BETWEEN %f AND %f', $decimals, $box['lng_min'], $box['lng_max'] );
		}

		switch ( $orderby ) {
			case 'label':
				$order_sql = 'l.label ASC';
				break;
			case 'term_name':
				$order_sql = 't.name ASC, l.label ASC';
				break;
			default:
				$order_sql = 'distance_km ASC';
				break;
		}

		$term_join = 'term_name' !== $orderby ? '' : " LEFT JOIN {$wpdb->terms} t ON t.term_id = l.term_id";
		$limit_sql = $limit < 1 ? '' : $wpdb->prepare( ' LIMIT %d', $limit );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*,
				 ( %f * acos( LEAST( 1, GREATEST( -1,
				     cos(radians(%f)) * cos(radians(ROUND(COALESCE(l.lat, c.lat), %d))) *
				     cos(radians(ROUND(COALESCE(l.lng, c.lng), %d)) - radians(%f)) +
				     sin(radians(%f)) * sin(radians(ROUND(COALESCE(l.lat, c.lat), %d)))
				 ) ) ) ) AS distance_km
				 FROM {$wpdb->prefix}atcf_locations l
				 LEFT JOIN {$wpdb->prefix}atcf_postal_centroids c
				        ON c.country = l.country AND c.postal_code = l.postal_code",
				self::EARTH_RADIUS_KM,
				$ref_lat,
				$decimals,
				$decimals,
				$ref_lng,
				$ref_lat,
				$decimals
			) . $term_join
			. ' WHERE ' . implode( ' AND ', $where )
			. $wpdb->prepare( ' HAVING distance_km <= %f AND distance_km IS NOT NULL', $radius_km )
			. ' ORDER BY ' . $order_sql . $limit_sql,
			ARRAY_A
		);

		// A row without a term is an orphan. Load the rows' terms in one query first.
		if ( $rows ) {
			_prime_term_caches( array_unique( array_map( 'intval', array_column( $rows, 'term_id' ) ) ) );
		}
		$rows = array_values( array_filter( $rows, static fn( $row ) => get_term( (int) $row['term_id'] ) instanceof WP_Term ) );

		// Append computed fields to each row.
		foreach ( $rows as &$row ) {
			$row['distance_km']    = round( (float) $row['distance_km'], 2 );
			$row['distance_miles'] = round( (float) $row['distance_km'] / self::KM_PER_MILE, 2 );
			$parts                 = array_filter( array( $row['address_line'] ?? '', $row['address_line2'] ?? '' ) );
			$row['street_address'] = implode( ', ', $parts );
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Spherical law of cosines — great-circle distance in km between two coordinates.
	 *
	 * @since 1.0.0
	 *
	 * @param float $lat1 Latitude 1.
	 * @param float $lng1 Longitude 1.
	 * @param float $lat2 Latitude 2.
	 * @param float $lng2 Longitude 2.
	 * @return float Distance in km.
	 */
	public static function great_circle_distance( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$lat1_r = deg2rad( $lat1 );
		$lat2_r = deg2rad( $lat2 );
		$dlng_r = deg2rad( $lng2 - $lng1 );

		// Clamp to [-1, 1] before acos() to guard against floating-point
		// rounding that produces values like 1.0000000000000002 on identical
		// coordinates, which would make acos() return NaN.
		$cos_val = cos( $lat1_r ) * cos( $lat2_r ) * cos( $dlng_r )
			+ sin( $lat1_r ) * sin( $lat2_r );
		$cos_val = max( -1.0, min( 1.0, $cos_val ) );

		return self::EARTH_RADIUS_KM * acos( $cos_val );
	}

	/**
	 * Return country codes for which centroid data is disabled.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private static function get_disabled_countries(): array {
		return array_keys( array_filter( ATCF_Options::postal_code_countries(), static fn( bool $on ): bool => ! $on ) );
	}

	/**
	 * Return a regex pattern that validates postal codes for a given country.
	 *
	 * Used by callers (e.g. HyperTaxonomy's geo search field) to validate user
	 * input before submission and to distinguish postal codes from term slugs in
	 * queries like `near:X`. Returns null for countries without a known format —
	 * callers should treat that as "no validation possible."
	 *
	 * Patterns are intentionally permissive (they signal the correct format, not
	 * exhaustively validate every edge case) and match against the uppercase form
	 * of the input.
	 *
	 * @since 1.0.0
	 * @param string $country ISO 3166-1 alpha-2 country code (e.g. 'US', 'CA').
	 * @return string|null PCRE pattern anchored with ^ and $, or null.
	 */
	public static function postal_code_format( string $country ): ?string {
		$formats = array(
			'US' => '/^\d{5}(-\d{4})?$/',
			'CA' => '/^[A-Z]\d[A-Z]\s?\d[A-Z]\d$/',
			'GB' => '/^[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}$/',
			'AU' => '/^\d{4}$/',
			'NZ' => '/^\d{4}$/',
			'DE' => '/^\d{5}$/',
			'FR' => '/^\d{5}$/',
			'IT' => '/^\d{5}$/',
			'ES' => '/^\d{5}$/',
			'NL' => '/^\d{4}\s?[A-Z]{2}$/',
			'BE' => '/^\d{4}$/',
			'CH' => '/^\d{4}$/',
			'AT' => '/^\d{4}$/',
			'SE' => '/^\d{3}\s?\d{2}$/',
			'NO' => '/^\d{4}$/',
			'DK' => '/^\d{4}$/',
			'FI' => '/^\d{5}$/',
			'PT' => '/^\d{4}(-\d{3})?$/',
			'PL' => '/^\d{2}-\d{3}$/',
			'CZ' => '/^\d{3}\s?\d{2}$/',
			'SK' => '/^\d{3}\s?\d{2}$/',
			'HU' => '/^\d{4}$/',
			'RO' => '/^\d{6}$/',
			'BG' => '/^\d{4}$/',
			'HR' => '/^\d{5}$/',
			'RS' => '/^\d{5}$/',
			'GR' => '/^\d{3}\s?\d{2}$/',
			'TR' => '/^\d{5}$/',
			'JP' => '/^\d{3}-\d{4}$/',
			'CN' => '/^\d{6}$/',
			'IN' => '/^\d{6}$/',
			'BR' => '/^\d{5}-?\d{3}$/',
			'MX' => '/^\d{5}$/',
			'AR' => '/^[A-Z]\d{4}[A-Z]{3}$/',
			'ZA' => '/^\d{4}$/',
			'SG' => '/^\d{6}$/',
			'MY' => '/^\d{5}$/',
			'ID' => '/^\d{5}$/',
			'PH' => '/^\d{4}$/',
			'TH' => '/^\d{5}$/',
			'KR' => '/^\d{5}$/',
			'TW' => '/^\d{3}(\d{2})?$/',
			'HK' => null, // No postal codes.
			'IE' => '/^[A-Z\d]{3}\s?[A-Z\d]{4}$/',
			'IL' => '/^\d{7}$/',
			'RU' => '/^\d{6}$/',
			'UA' => '/^\d{5}$/',
			'SA' => '/^\d{5}(-\d{4})?$/',
			'AE' => null, // No postal codes.
		);

		return $formats[ strtoupper( $country ) ] ?? null;
	}
}
