<?php
/**
 * CSV import and export for location data.
 *
 * Handles both formats:
 * - Term-scoped: no taxonomy/slug columns; term identified by context.
 * - Global: taxonomy + term_slug columns to identify the target term.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_CSV {

	/**
	 * Stop a spreadsheet from treating an exported value as a formula.
	 *
	 * @since 1.0.0
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function safe_cell( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	// Column names recognized in CSV headers (lowercase).
	/** Columns of a term's location CSV (export and template). */
	const TERM_COLUMNS = array( 'label', 'address_line', 'address_line2', 'locality', 'region', 'postal_code', 'country', 'lat', 'lng' );

	/** Columns of the all-locations CSV (export and template): each row names its term. */
	const GLOBAL_COLUMNS = array( 'taxonomy', 'term_slug', 'country', 'label', 'address_line', 'address_line2', 'locality', 'region', 'postal_code', 'lat', 'lng' );

	/**
	 * Send a CSV download and end the request: a header row of the given columns, then
	 * one row per location. Text cells go through safe_cell(); coordinates and the
	 * taxonomy are written as they are.
	 *
	 * @since 1.0.0
	 * @param string   $filename  Download file name.
	 * @param string[] $columns   TERM_COLUMNS or GLOBAL_COLUMNS.
	 * @param iterable $locations Location rows (objects); for GLOBAL_COLUMNS each also
	 *                            has term_slug. Empty for a template.
	 */
	public static function send_download( string $filename, array $columns, iterable $locations = array() ): void {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Pragma: no-cache' );

		$out = new SplFileObject( 'php://output', 'w' );
		$out->fputcsv( $columns, ',', '"', '' );
		foreach ( $locations as $loc ) {
			$row = array();
			foreach ( $columns as $column ) {
				$value = $loc->$column ?? '';
				$row[] = in_array( $column, array( 'lat', 'lng', 'taxonomy' ), true ) ? (string) $value : self::safe_cell( $value );
			}
			$out->fputcsv( $row, ',', '"', '' );
		}
		exit;
	}

	const KNOWN_COLUMNS = array(
		'taxonomy',
		'term_slug',
		'country',
		'label',
		'address_line',
		'address_line2',
		'locality',
		'region',
		'postal_code',
		'lat',
		'lng',
	);

	// --------------------------------------------------------------------------
	// Term-scoped import
	// --------------------------------------------------------------------------

	/**
	 * Import a term-scoped CSV file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tmp_path    Path to the uploaded file.
	 * @param int    $term_id     Term ID (from context; CSV may optionally include term_slug).
	 * @param string $taxonomy    Taxonomy slug.
	 * @param string $mode        'update', 'skip', or 'reject'.
	 * @param array  $conflict    Which criteria to check: address, label, coords.
	 * @return array|WP_Error     Array with inserted, updated, skipped counts.
	 */
	public static function import_term_scoped( string $tmp_path, int $term_id, string $taxonomy, string $mode, array $conflict ) {
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'atcf_invalid_term', __( 'Term not found.', 'as-the-crow-flies' ) );
		}

		$file = self::open_file( $tmp_path );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		list( $header_map, $first_data_row ) = self::detect_header( $file );

		$rows   = array();
		$errors = array();

		foreach ( self::data_rows( $file, $first_data_row, $header_map ? 2 : 1 ) as $row_num => $raw ) {
			$data = self::map_row( $raw, $header_map, false );

			// Validate term_slug if present.
			if ( ! empty( $data['term_slug'] ) && $data['term_slug'] !== $term->slug ) {
				$errors[] = sprintf(
					/* translators: 1: row number, 2: slug in CSV, 3: expected slug */
					__( 'Row %1$d: term_slug "%2$s" does not match current term "%3$s".', 'as-the-crow-flies' ),
					$row_num, $data['term_slug'], $term->slug
				);
			}

			$data['term_id']  = $term_id;
			$data['taxonomy'] = $taxonomy;
			$rows[]           = array(
				'row_num' => $row_num,
				'data' => $data,
			);
		}

		unset( $file ); // Closes the file.

		if ( ! empty( $errors ) ) {
			return new WP_Error( 'atcf_csv_errors', implode( "\n", $errors ) );
		}

		return self::process_rows( $rows, $mode, $conflict );
	}

	// --------------------------------------------------------------------------
	// Global import
	// --------------------------------------------------------------------------

	/**
	 * Import a global CSV file (taxonomy + term_slug columns).
	 *
	 * @since 1.0.0
	 *
	 * @param string $tmp_path Path to the uploaded file.
	 * @param string $mode     'update', 'skip', or 'reject'.
	 * @param array  $conflict Which criteria to check.
	 * @return array|WP_Error  Array with inserted, updated, skipped counts; or WP_Error.
	 */
	public static function import_global( string $tmp_path, string $mode, array $conflict ) {
		$file = self::open_file( $tmp_path );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		list( $header_map, $first_data_row ) = self::detect_header( $file );

		$rows            = array();
		$errors          = array();
		$unknown_skipped = 0;

		foreach ( self::data_rows( $file, $first_data_row, $header_map ? 2 : 1 ) as $row_num => $raw ) {
			$data = self::map_row( $raw, $header_map, true );

			$taxonomy  = sanitize_key( $data['taxonomy'] ?? '' );
			$term_slug = sanitize_title( $data['term_slug'] ?? '' );

			if ( '' === $taxonomy || '' === $term_slug ) {
				$errors[] = sprintf(
					/* translators: %d: row number */
					__( 'Row %d: taxonomy and term_slug are required.', 'as-the-crow-flies' ),
					$row_num
				);
				continue;
			}

			$term = get_term_by( 'slug', $term_slug, $taxonomy );
			if ( ! $term || ! ATCF_Admin::can_edit_term( $term->term_id ) ) {
				// Skip rows for terms that don't exist on this site, are in a taxonomy not
				// enabled for locations, or the user can't edit; count as skipped.
				++$unknown_skipped;
				continue;
			}

			$data['term_id']  = $term->term_id;
			$data['taxonomy'] = $term->taxonomy;
			$rows[]           = array(
				'row_num' => $row_num,
				'data' => $data,
			);
		}

		unset( $file ); // Closes the file.

		if ( ! empty( $errors ) ) {
			return new WP_Error( 'atcf_csv_errors', implode( "\n", $errors ) );
		}

		$result = self::process_rows( $rows, $mode, $conflict );
		if ( ! is_wp_error( $result ) ) {
			$result['unknown_skipped'] = $unknown_skipped;
		}
		return $result;
	}

	/**
	 * The non-blank data rows of an open CSV file, keyed by line number.
	 *
	 * @since 1.0.0
	 *
	 * @param SplFileObject $file      Open file, positioned after the first row.
	 * @param array|null    $first_row The first row, when it holds data rather than a header.
	 * @param int           $row_num   Line number of the first data row.
	 * @return Generator Line number => row.
	 */
	private static function data_rows( SplFileObject $file, ?array $first_row, int $row_num ): Generator {
		for ( $raw = $first_row ?? $file->fgetcsv( ',', '"', '' ); false !== $raw; $raw = $file->fgetcsv( ',', '"', '' ) ) {
			if ( ! empty( array_filter( $raw ) ) ) {
				yield $row_num => $raw;
			}
			++$row_num;
		}
	}

	// --------------------------------------------------------------------------
	// Internal: process validated rows
	// --------------------------------------------------------------------------

	/**
	 * Insert/update/skip rows based on conflict detection mode.
	 *
	 * @since 1.0.0
	 *
	 * @param array[] $rows     Each element: [ row_num => int, data => array ].
	 * @param string  $mode     'update', 'skip', or 'reject'.
	 * @param array   $conflict Which criteria to check.
	 * @return array|WP_Error   inserted, updated, skipped counts.
	 */
	private static function process_rows( array $rows, string $mode, array $conflict ) {
		$inserted = 0;
		$updated  = 0;
		$skipped  = 0;
		$errors   = 0;

		// Note: the conflict check below is a read-then-write pattern (TOCTOU). A concurrent
		// import that runs between find_conflict() and the subsequent insert/update could
		// produce duplicate rows. This is acceptable because the import UI is single-user
		// and concurrent CSV imports are not a supported use case.

		// In reject mode: scan all rows for conflicts before touching the DB.
		if ( 'reject' === $mode ) {
			$conflicts_found = array();
			foreach ( $rows as $entry ) {
				$data     = $entry['data'];
				$term_id  = (int) $data['term_id'];
				$existing = self::find_conflict( $term_id, $data['taxonomy'], $data, $conflict );
				if ( null !== $existing ) {
					$conflicts_found[] = $entry['row_num'];
				}
			}
			if ( ! empty( $conflicts_found ) ) {
				return new WP_Error(
					'atcf_conflicts',
					sprintf(
						/* translators: %s: comma-separated row numbers */
						__( 'Conflicts found on rows: %s. Upload rejected.', 'as-the-crow-flies' ),
						implode( ', ', $conflicts_found )
					)
				);
			}
		}

		foreach ( $rows as $entry ) {
			$data     = $entry['data'];
			$term_id  = (int) $data['term_id'];
			$taxonomy = $data['taxonomy'];

			$existing = self::find_conflict( $term_id, $taxonomy, $data, $conflict );

			if ( null !== $existing ) {
				if ( 'skip' === $mode ) {
					++$skipped;
					continue;
				}
				// 'update'. A row with no coordinates keeps the existing ones while the address
				// is unchanged (non-US coordinates can't be geocoded again).
				if ( '' === trim( (string) ( $data['lat'] ?? '' ) ) && '' === trim( (string) ( $data['lng'] ?? '' ) )
					&& null !== $existing->lat && self::same_address( $data, $existing ) ) {
					$data['lat']            = $existing->lat;
					$data['lng']            = $existing->lng;
					$data['geocode_status'] = $existing->geocode_status;
				}
				$result = ATCF_Locations::update( (int) $existing->id, $data );
				if ( is_wp_error( $result ) ) {
					++$errors;
				} else {
					++$updated;
				}
			} else {
				$result = ATCF_Locations::insert( $data );
				if ( is_wp_error( $result ) ) {
					++$errors;
				} else {
					++$inserted;
				}
			}
		}

		return array(
			'inserted' => $inserted,
			'updated'  => $updated,
			'skipped'  => $skipped,
			'errors'   => $errors,
		);
	}

	/**
	 * Whether an incoming row has the same address identity as a stored location
	 * (ATCF_Locations::same_address(): country, postal code, street and secondary unit,
	 * normalized), its postal code normalized as when saving. An address without a
	 * street or postal code matches nothing; different units of one building are
	 * different places.
	 *
	 * @since 1.0.0
	 * @param array  $data Incoming row data.
	 * @param object $loc  Stored location row.
	 * @return bool
	 */
	private static function same_address( array $data, object $loc ): bool {
		$country = strtoupper( (string) ( $data['country'] ?? 'US' ) );
		return ATCF_Locations::same_address( array(
			'country'       => $country,
			'postal_code'   => ATCF_Distance::normalize_postal_code( (string) ( $data['postal_code'] ?? '' ), $country ),
			'address_line'  => (string) ( $data['address_line'] ?? '' ),
			'address_line2' => (string) ( $data['address_line2'] ?? '' ),
		), $loc );
	}

	/**
	 * The conflict criteria chosen in an import form, sanitized (see find_conflict()).
	 * The caller passes the submitted fields after verifying the request's nonce.
	 *
	 * @since 1.0.0
	 * @param array $input Submitted form fields, unslashed.
	 * @return array Criteria flags: address, label, coords (bool), coords_mode ('exact' or
	 *               'within'), coords_radius (float, feet or meters).
	 */
	public static function conflict_criteria( array $input ): array {
		$mode = sanitize_key( (string) ( $input['conflict_coords_mode'] ?? 'exact' ) );
		return array(
			'address'       => ! empty( $input['conflict_address'] ),
			'label'         => ! empty( $input['conflict_label'] ),
			'coords'        => ! empty( $input['conflict_coords'] ),
			'coords_mode'   => 'within' === $mode ? 'within' : 'exact',
			'coords_radius' => max( 0.0, (float) ( $input['conflict_coords_radius'] ?? 0 ) ),
		);
	}

	/**
	 * A translated summary of an import result, for the admin notice or AJAX reply.
	 *
	 * @since 1.0.0
	 * @param array $result Counts: inserted, updated, skipped, errors, and (global import)
	 *                      unknown_skipped.
	 * @return string
	 */
	public static function import_summary( array $result ): string {
		$text = sprintf(
			/* translators: 1: inserted count, 2: updated count, 3: skipped (conflict) count */
			__( 'Import complete: %1$d inserted, %2$d updated, %3$d skipped.', 'as-the-crow-flies' ),
			(int) ( $result['inserted'] ?? 0 ),
			(int) ( $result['updated'] ?? 0 ),
			(int) ( $result['skipped'] ?? 0 )
		);
		$errors = (int) ( $result['errors'] ?? 0 );
		if ( $errors > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %d: number of rows that failed to save due to a validation error */
				_n( '%d row failed due to a validation error.', '%d rows failed due to validation errors.', $errors, 'as-the-crow-flies' ),
				$errors
			);
		}
		$unknown = (int) ( $result['unknown_skipped'] ?? 0 );
		if ( $unknown > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %d: number of rows skipped because their term doesn't exist, or its taxonomy isn't enabled for locations or can't be edited by the user */
				_n( '%d row skipped (unknown term, or one you can\'t add locations to).', '%d rows skipped (unknown terms, or ones you can\'t add locations to).', $unknown, 'as-the-crow-flies' ),
				$unknown
			);
		}
		return $text;
	}

	/**
	 * A translated notice that some non-US locations have no coordinates (they can't be
	 * geocoded automatically), with what to do about it.
	 *
	 * @since 1.0.0
	 * @param int $count Number of such locations.
	 * @return string
	 */
	public static function non_us_without_coords_notice( int $count ): string {
		/* translators: %d: number of locations */
		return sprintf( _n( '%d non-US address has no coordinates.', '%d non-US addresses have no coordinates.', $count, 'as-the-crow-flies' ), $count )
			. ' ' . __( 'Export them, add coordinates via Geocodio or OpenCage, and re-import with lat/lng filled in.', 'as-the-crow-flies' );
	}

	/**
	 * Find an existing location that conflicts with a given data row.
	 *
	 * OR logic: any checked criterion matching triggers a conflict.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $data     Incoming row data.
	 * @param array  $conflict Criteria flags: address, label, coords, coords_mode ('exact'|'within'), coords_radius (feet when units=miles, meters when units=km).
	 * @return object|null Existing location row, or null if no conflict.
	 */
	private static function find_conflict( int $term_id, string $taxonomy, array $data, array $conflict ): ?object {
		$existing = ATCF_Locations::get_for_term( $term_id, $taxonomy );

		foreach ( $existing as $loc ) {
			// Address conflict: same normalized address_line + postal_code + country.
			if ( ! empty( $conflict['address'] ) && self::same_address( $data, $loc ) ) {
				return $loc;
			}

			// Label conflict.
			if ( ! empty( $conflict['label'] ) && ! empty( $data['label'] ) ) {
				if ( $data['label'] === $loc->label ) {
					return $loc;
				}
			}

			// Coordinate conflict: both sides must have non-null lat/lng, and not name
			// different secondary units (they share a building's coordinates), one and none included.
			$data_lat = $data['lat'] ?? null;
			$data_lng = $data['lng'] ?? null;
			if ( ! empty( $conflict['coords'] )
				&& null !== $loc->lat && null !== $loc->lng
				&& null !== $data_lat && '' !== $data_lat && null !== $data_lng && '' !== $data_lng
				&& ! ATCF_Locations::different_secondary_units( $data, $loc ) ) {
				if ( 'within' === ( $conflict['coords_mode'] ?? 'exact' ) && ! empty( $conflict['coords_radius'] ) ) {
					$dist_km = ATCF_Distance::great_circle_distance(
						(float) $data['lat'], (float) $data['lng'],
						(float) $loc->lat, (float) $loc->lng
					);
					// coords_radius is in feet (miles mode) or meters (km mode).
					$radius_km = ATCF_Distance::sub_unit_to_km( (float) $conflict['coords_radius'], (string) get_option( 'atcf_distance_units', 'miles' ) );
					if ( $dist_km <= $radius_km ) {
						return $loc;
					}
				} elseif ( abs( round( (float) $data['lat'], 7 ) - round( (float) $loc->lat, 7 ) ) < 1e-7
					&& abs( round( (float) $data['lng'], 7 ) - round( (float) $loc->lng, 7 ) ) < 1e-7 ) {
					return $loc;
				}
			}
		}

		return null;
	}

	// --------------------------------------------------------------------------
	// Header detection and row mapping
	// --------------------------------------------------------------------------

	/**
	 * Detect whether the first row is a header by matching column names.
	 *
	 * @since 1.0.0
	 *
	 * @param SplFileObject $file Open file, positioned at the start.
	 * @return array [ header_map (array|null), first_data_row (array|null) ]
	 */
	private static function detect_header( SplFileObject $file ): array {
		$first_row = $file->fgetcsv( ',', '"', '' );
		if ( false === $first_row ) {
			return array( null, null );
		}

		$lower   = array_map( static fn( $cell ) => strtolower( trim( (string) $cell ) ), $first_row );
		$matches = array_intersect( $lower, self::KNOWN_COLUMNS );

		if ( count( $matches ) >= 2 ) {
			// Looks like a header row — build column name → index map.
			$map = array();
			foreach ( $lower as $i => $col ) {
				if ( in_array( $col, self::KNOWN_COLUMNS, true ) ) {
					$map[ $col ] = $i;
				}
			}
			return array( $map, null );
		}

		// No header: the columns follow the export order (TERM_COLUMNS or GLOBAL_COLUMNS).
		return array( null, $first_row );
	}

	/**
	 * Map a CSV row to a data array using header map or fixed column order.
	 *
	 * @since 1.0.0
	 *
	 * @param string[]   $raw        Raw CSV columns.
	 * @param array|null $header_map Column name → index map; null = fixed order.
	 * @param bool       $is_global     True if global format (includes taxonomy + term_slug).
	 * @return array
	 */
	private static function map_row( array $raw, ?array $header_map, bool $is_global ): array {
		// Without a header row, columns follow the export order.
		$header_map = $header_map ?? array_flip( $is_global ? self::GLOBAL_COLUMNS : self::TERM_COLUMNS );
		$get        = fn( string $col ) => isset( $header_map[ $col ] ) ? trim( $raw[ $header_map[ $col ] ] ?? '' ) : '';

		$data = array(
			'label'         => sanitize_text_field( wp_unslash( $get( 'label' ) ) ),
			'address_line'  => sanitize_text_field( wp_unslash( $get( 'address_line' ) ) ),
			'address_line2' => sanitize_text_field( wp_unslash( $get( 'address_line2' ) ) ),
			'locality'      => sanitize_text_field( wp_unslash( $get( 'locality' ) ) ),
			'region'        => sanitize_text_field( wp_unslash( $get( 'region' ) ) ),
			'postal_code'   => sanitize_text_field( wp_unslash( $get( 'postal_code' ) ) ),
			'country'       => strtoupper( sanitize_text_field( $get( 'country' ) ) ) ?: 'US',
			'lat'           => '' !== $get( 'lat' ) ? (float) $get( 'lat' ) : null,
			'lng'           => '' !== $get( 'lng' ) ? (float) $get( 'lng' ) : null,
		);

		// Always extract term_slug so import_term_scoped() can validate it when present in the header.
		$data['term_slug'] = sanitize_title( $get( 'term_slug' ) );

		if ( $is_global ) {
			$data['taxonomy'] = sanitize_key( $get( 'taxonomy' ) );
		}

		return $data;
	}

	// --------------------------------------------------------------------------
	// Utilities
	// --------------------------------------------------------------------------

	/**
	 * Open an uploaded or downloaded file for reading, positioned at the start of its data.
	 * The file closes when the returned object is released.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path File path.
	 * @return SplFileObject|WP_Error
	 */
	public static function open_file( string $path ) {
		try {
			$file = new SplFileObject( $path, 'r' );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'atcf_file_open', __( 'Could not open file for reading.', 'as-the-crow-flies' ) );
		}
		self::rewind_past_bom( $file );
		return $file;
	}

	/**
	 * Move a file to the start of its data: past the UTF-8 byte order mark that Excel's
	 * "CSV UTF-8" writes, so the first header cell still matches by name.
	 *
	 * @since 1.0.0
	 * @param SplFileObject $file Open file.
	 */
	public static function rewind_past_bom( SplFileObject $file ): void {
		$file->fseek( 0 );
		$file->fseek( 0 === strncmp( (string) $file->fgets(), "\xEF\xBB\xBF", 3 ) ? 3 : 0 );
	}
}
