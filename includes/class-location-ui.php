<?php
/**
 * Parts shared by the two location screens (a term's Locations screen and Term
 * Locations): the delete and bulk actions, table columns, Screen Options and Help,
 * headers and cells, pagination, the inline edit fieldset, import options, geocoding
 * status labels, and the submitted location fields.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Location_UI {

	/**
	 * Hook the actions both location screens send: deleting one location, and the bulk
	 * actions on selected locations.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		add_action( 'admin_post_atcf_delete_location', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_atcf_bulk_locations', array( __CLASS__, 'handle_bulk' ) );
	}

	/**
	 * Nonced URL of a location's Delete link. The request returns to the screen it came from.
	 *
	 * @since 1.0.0
	 * @param int $location_id Location ID.
	 * @return string
	 */
	public static function delete_url( int $location_id ): string {
		return wp_nonce_url(
			add_query_arg( array(
				'action'      => 'atcf_delete_location',
				'location_id' => $location_id,
			), admin_url( 'admin-post.php' ) ),
			'atcf_delete_location_' . $location_id
		);
	}

	/**
	 * Delete one location, if the user can edit its term.
	 *
	 * @since 1.0.0
	 */
	public static function handle_delete(): void {
		$location_id = absint( ATCF_Admin::query_arg( 'location_id' ) );
		check_admin_referer( 'atcf_delete_location_' . $location_id );
		if ( ! ATCF_Admin::can_edit_location( $location_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		ATCF_Locations::delete( $location_id );
		self::redirect_back( 'deleted' );
	}

	/**
	 * Apply a bulk action (delete, geocode, clear coordinates) to the selected locations the
	 * user can edit; the others are left alone.
	 *
	 * @since 1.0.0
	 */
	public static function handle_bulk(): void {
		check_admin_referer( 'atcf_bulk_locations' );
		$action       = sanitize_key( $_POST['bulk_action'] ?? '-1' );
		$location_ids = array_map( 'absint', (array) ( $_POST['location_ids'] ?? array() ) );
		$location_ids = array_values( array_filter( $location_ids, array( 'ATCF_Admin', 'can_edit_location' ) ) );
		if ( ! empty( $location_ids ) ) {
			if ( 'delete' === $action ) {
				foreach ( $location_ids as $id ) {
					ATCF_Locations::delete( $id );
				}
			} elseif ( 'geocode' === $action ) {
				ATCF_Geocoder::run_for_ids( $location_ids );
			} elseif ( 'clear_coords' === $action ) {
				ATCF_Locations::bulk_clear_coords( $location_ids );
			}
		}
		self::redirect_back();
	}

	/**
	 * Return to the location screen the request came from, keeping its filters, sorting
	 * and page, with a new message (or none) in place of the previous one.
	 *
	 * @since 1.0.0
	 * @param string $message Value for atcf_msg, or '' for none.
	 */
	private static function redirect_back( string $message = '' ): void {
		$url = (string) wp_get_referer();
		if ( '' === $url ) {
			$url = add_query_arg( 'page', ATCF_Locations_Global::PAGE_SLUG, admin_url( 'admin.php' ) );
		}
		$url = remove_query_arg( array( 'atcf_msg', 'atcf_info', 'atcf_non_us' ), $url );
		if ( '' !== $message ) {
			$url = add_query_arg( 'atcf_msg', $message, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}


	/**
	 * Render a location row's cells from the label to the row actions: address parts,
	 * coordinates, geocode status, the other terms at the same address, and the Edit,
	 * Geocode, Clear and Delete links.
	 *
	 * Shared by the term's Locations page and the All Locations page.
	 *
	 * @since 1.0.0
	 * @param object    $loc                Location row.
	 * @param bool      $multiple_countries Whether to include the Country column.
	 * @param string    $delete_url         URL of the Delete link.
	 * @param WP_Term[] $also_here          Other terms at the same address, from
	 *                                      ATCF_Locations::terms_at_same_location().
	 * @return void
	 */
	public static function render_location_cells( $loc, bool $multiple_countries, string $delete_url, array $also_here ): void {
		$nonce          = wp_create_nonce( 'atcf_admin' );
		$loc_term       = get_term( (int) $loc->term_id );
		$confirm_delete = __( 'Delete this location?', 'as-the-crow-flies' );
		if ( $loc_term instanceof WP_Term ) {
			/* translators: %s: term name */
			$confirm_template = __( 'Delete this location from %s?', 'as-the-crow-flies' );
			$confirm_delete   = sprintf( $confirm_template, $loc_term->name );
		}
		?>
		<td class="atcf-col-label"><?php echo esc_html( $loc->label ); ?></td>
		<td class="atcf-col-address">
			<?php echo esc_html( $loc->address_line ); ?>
			<?php
			if ( $loc->address_line2 ) :
				?>
				<br><small><?php echo esc_html( $loc->address_line2 ); ?></small><?php endif; ?>
		</td>
		<td class="atcf-col-locality"><?php echo esc_html( $loc->locality ); ?></td>
		<td class="atcf-col-region"><?php echo esc_html( $loc->region ); ?></td>
		<td class="atcf-col-postal"><?php echo esc_html( $loc->postal_code ); ?></td>
		<?php
		if ( $multiple_countries ) :
			?>
			<td class="atcf-col-country"><?php echo esc_html( $loc->country ); ?></td><?php endif; ?>
		<td class="atcf-col-coords"><?php echo null !== $loc->lat ? '<span class="dashicons dashicons-yes-alt" title="' . esc_attr( $loc->lat . ',' . $loc->lng ) . '"></span>' : '—'; ?></td>
		<td class="atcf-col-geocode"><?php echo esc_html( self::geocode_status_label( $loc->geocode_status ) ); ?></td>
		<td class="atcf-col-also-here"><?php echo wp_kses_post( self::also_here_html( $also_here ) ); ?></td>
		<td>
			<a href="#" class="atcf-quick-edit-link"
				data-id="<?php echo esc_attr( $loc->id ); ?>"
				data-label="<?php echo esc_attr( $loc->label ); ?>"
				data-address="<?php echo esc_attr( $loc->address_line ); ?>"
				data-address2="<?php echo esc_attr( $loc->address_line2 ); ?>"
				data-locality="<?php echo esc_attr( $loc->locality ); ?>"
				data-region="<?php echo esc_attr( $loc->region ); ?>"
				data-postal="<?php echo esc_attr( $loc->postal_code ); ?>"
				data-country="<?php echo esc_attr( $loc->country ?: 'US' ); ?>"
				data-lat="<?php echo esc_attr( $loc->lat ?? '' ); ?>"
				data-lng="<?php echo esc_attr( $loc->lng ?? '' ); ?>"
			><?php esc_html_e( 'Edit', 'as-the-crow-flies' ); ?></a>
			|
			<a href="#" class="atcf-geocode-link"
				data-id="<?php echo esc_attr( $loc->id ); ?>"
				data-nonce="<?php echo esc_attr( $nonce ); ?>"
			><?php esc_html_e( 'Geocode', 'as-the-crow-flies' ); ?></a>
			|
			<a href="#" class="atcf-clear-coords-link"
				data-id="<?php echo esc_attr( $loc->id ); ?>"
				data-nonce="<?php echo esc_attr( $nonce ); ?>"
			><?php esc_html_e( 'Clear', 'as-the-crow-flies' ); ?></a>
			|
			<a href="<?php echo esc_url( $delete_url ); ?>"
				onclick="return confirm('<?php echo esc_js( $confirm_delete ); ?>')">
				<?php esc_html_e( 'Delete', 'as-the-crow-flies' ); ?>
			</a>
		</td>
		<?php
	}

	/**
	 * US state codes and names.
	 *
	 * @since 1.0.0
	 */
	public static function us_states(): array {
		return array(
			'AL' => 'Alabama',
			'AK' => 'Alaska',
			'AZ' => 'Arizona',
			'AR' => 'Arkansas',
			'CA' => 'California',
			'CO' => 'Colorado',
			'CT' => 'Connecticut',
			'DE' => 'Delaware',
			'DC' => 'District of Columbia',
			'FL' => 'Florida',
			'GA' => 'Georgia',
			'HI' => 'Hawaii',
			'ID' => 'Idaho',
			'IL' => 'Illinois',
			'IN' => 'Indiana',
			'IA' => 'Iowa',
			'KS' => 'Kansas',
			'KY' => 'Kentucky',
			'LA' => 'Louisiana',
			'ME' => 'Maine',
			'MD' => 'Maryland',
			'MA' => 'Massachusetts',
			'MI' => 'Michigan',
			'MN' => 'Minnesota',
			'MS' => 'Mississippi',
			'MO' => 'Missouri',
			'MT' => 'Montana',
			'NE' => 'Nebraska',
			'NV' => 'Nevada',
			'NH' => 'New Hampshire',
			'NJ' => 'New Jersey',
			'NM' => 'New Mexico',
			'NY' => 'New York',
			'NC' => 'North Carolina',
			'ND' => 'North Dakota',
			'OH' => 'Ohio',
			'OK' => 'Oklahoma',
			'OR' => 'Oregon',
			'PA' => 'Pennsylvania',
			'RI' => 'Rhode Island',
			'SC' => 'South Carolina',
			'SD' => 'South Dakota',
			'TN' => 'Tennessee',
			'TX' => 'Texas',
			'UT' => 'Utah',
			'VT' => 'Vermont',
			'VA' => 'Virginia',
			'WA' => 'Washington',
			'WV' => 'West Virginia',
			'WI' => 'Wisconsin',
			'WY' => 'Wyoming',
			'AS' => 'American Samoa',
			'GU' => 'Guam',
			'MP' => 'Northern Mariana Islands',
			'PR' => 'Puerto Rico',
			'VI' => 'U.S. Virgin Islands',
			'AA' => 'Armed Forces Americas',
			'AE' => 'Armed Forces Europe',
			'AP' => 'Armed Forces Pacific',
		);
	}

	/**
	 * Table header cell that sorts the table by its column.
	 *
	 * The thead's cell carries the column key as its id: WordPress saves the columns
	 * hidden in Screen Options from the ids of hidden header cells.
	 *
	 * @since 1.0.0
	 * @param string $label       Header text.
	 * @param string $column      Column key, the orderby value.
	 * @param string $current     Current orderby.
	 * @param string $order       Current order, ASC or DESC.
	 * @param bool   $hidden      Whether the user hid the column in Screen Options.
	 * @param bool   $footer      Whether the cell is for the tfoot.
	 * @param string $first_order Order of the first click on the column: 'asc' or 'desc'.
	 * @return string
	 */
	public static function sortable_th( string $label, string $column, string $current, string $order, bool $hidden = false, bool $footer = false, string $first_order = 'asc' ): string {
		$is_current = $current === $column;
		$first      = 'desc' === $first_order ? 'desc' : 'asc';
		$next_order = $is_current ? ( 'ASC' === $order ? 'desc' : 'asc' ) : $first;
		// Use 'sorted' (not 'sortable') for the active column — WP's CSS shows the
		// filled directional arrow only on 'sorted' columns.
		$class = $is_current
			? 'manage-column column-' . $column . ' sorted ' . strtolower( $order )
			: 'manage-column column-' . $column . ' sortable ' . $first;
		if ( $hidden ) {
			$class .= ' hidden';
		}
		$url = add_query_arg( array(
			'orderby' => $column,
			'order' => $next_order,
		) );
		// WP uses two spans inside .sorting-indicators — one .asc and one .desc.
		// The active direction is highlighted via th.sorted.asc/.desc CSS rules.
		return sprintf(
			'<th scope="col"%s class="%s"><a href="%s"><span>%s</span>'
			. '<span class="sorting-indicators">'
			. '<span class="sorting-indicator asc" aria-hidden="true"></span>'
			. '<span class="sorting-indicator desc" aria-hidden="true"></span>'
			. '</span></a></th>',
			$footer ? '' : ' id="' . esc_attr( $column ) . '"',
			esc_attr( $class ),
			esc_url( $url ),
			esc_html( $label )
		);
	}

	/**
	 * A location's fields from the submitted add or inline-edit form, sanitized, for
	 * ATCF_Locations::insert() or update(); blank coordinates are null.
	 *
	 * @since 1.0.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy The term's taxonomy.
	 * @param array  $posted   The submitted form fields, unslashed: wp_unslash( $_POST ),
	 *                         after the caller has verified the request's nonce.
	 * @return array
	 */
	public static function posted_location( int $term_id, string $taxonomy, array $posted ): array {
		$data = array(
			'term_id'  => $term_id,
			'taxonomy' => $taxonomy,
		);
		foreach ( array( 'label', 'address_line', 'address_line2', 'locality', 'region', 'postal_code' ) as $field ) {
			$data[ $field ] = sanitize_text_field( (string) ( $posted[ $field ] ?? '' ) );
		}
		$data['country'] = strtoupper( sanitize_text_field( (string) ( $posted['country'] ?? 'US' ) ) );
		foreach ( array( 'lat', 'lng' ) as $field ) {
			$raw            = sanitize_text_field( (string) ( $posted[ $field ] ?? '' ) );
			$data[ $field ] = '' !== $raw ? (float) $raw : null;
		}
		return $data;
	}

	/**
	 * HTML allowed in sortable header cells.
	 *
	 * @since 1.0.0
	 */
	public static function kses_th(): array {
		return array(
			'th'   => array(
				'id'    => true,
				'class' => true,
				'scope' => true,
			),
			'a'    => array( 'href' => true ),
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	/**
	 * HTML allowed in a list table's header row: the sortable header cells plus the
	 * select-all checkbox cell (wp_kses_post() would strip the checkbox).
	 *
	 * @since 1.0.0
	 */
	public static function kses_header_row(): array {
		return array_merge(
			self::kses_th(),
			array(
				'td'    => array( 'class' => true ),
				'input' => array(
					'id'   => true,
					'type' => true,
				),
			)
		);
	}

	/**
	 * Label for a location's geocoding status.
	 *
	 * @since 1.0.0
	 */
	public static function geocode_status_label( ?string $status ): string {
		if ( null === $status ) {
			return __( 'User-provided', 'as-the-crow-flies' );
		}
		switch ( $status ) {
			case 'pending':
				return __( 'Pending', 'as-the-crow-flies' );
			case 'matched':
				return __( 'Census', 'as-the-crow-flies' );
			case 'matched_nominatim':
				return __( 'OpenStreetMap', 'as-the-crow-flies' );
			case 'no_match':
				return __( 'No match', 'as-the-crow-flies' );
			case 'failed':
				return __( 'Failed', 'as-the-crow-flies' );
			default:
				return $status;
		}
	}

	/**
	 * Print the inline-edit fieldset for one location row.
	 * Used by both the per-term page and the global All Locations page.
	 *
	 * @since 1.0.0
	 * @param object   $loc                Location row object.
	 * @param string   $save_term_id       Value for Save button data-term-id.
	 * @param string   $save_taxonomy      Value for Save button data-taxonomy.
	 * @param bool     $us_only            Whether all locations in this context are US-only.
	 * @param bool     $multiple_countries Whether multiple countries are present.
	 * @param string[] $countries          Available country codes for the dropdown.
	 */
	public static function print_inline_edit_fieldset(
		object $loc,
		string $save_term_id,
		string $save_taxonomy,
		bool $us_only,
		bool $multiple_countries,
		array $countries
	): void {
		?>
		<fieldset style="margin:0;padding:0;border:none;display:flex;flex-wrap:wrap;gap:8px 16px;align-items:flex-end;">
			<label style="flex:1 1 140px">
				<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Label', 'as-the-crow-flies' ); ?></span>
				<input type="text" class="atcf-ie-label regular-text" style="width:100%" />
			</label>
			<label style="flex:2 1 200px">
				<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Street', 'as-the-crow-flies' ); ?></span>
				<input type="text" class="atcf-ie-address regular-text" style="width:100%" />
			</label>
			<label style="flex:1 1 140px">
				<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Unit / Suite', 'as-the-crow-flies' ); ?></span>
				<input type="text" class="atcf-ie-address2 regular-text" style="width:100%" />
			</label>
			<div style="flex:3 1 280px;display:flex;gap:6px;align-items:flex-end;min-width:0;">
				<label style="flex:3;min-width:0;">
					<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'City', 'as-the-crow-flies' ); ?></span>
					<input type="text" class="atcf-ie-locality" style="width:100%" />
				</label>
				<label style="flex:1;min-width:0;">
					<span style="display:block;font-weight:600;margin-bottom:3px"><?php echo esc_html( $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ) ); ?></span>
					<input type="text" class="atcf-ie-region" style="width:100%"<?php echo $us_only ? ' list="atcf_us_states"' : ''; ?> />
				</label>
				<label style="flex:0 0 65px">
					<span style="display:block;font-weight:600;margin-bottom:3px"><?php echo esc_html( $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal', 'as-the-crow-flies' ) ); ?></span>
					<input type="text" class="atcf-ie-postal" style="width:65px" />
				</label>
				<?php if ( $us_only ) : ?>
					<input type="hidden" class="atcf-ie-country" value="US" />
				<?php elseif ( $multiple_countries ) : ?>
					<label style="flex:0 0 auto">
						<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Country', 'as-the-crow-flies' ); ?></span>
						<select class="atcf-ie-country">
							<?php foreach ( $countries as $code ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $code ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php else : ?>
					<label style="flex:0 0 46px">
						<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'CC', 'as-the-crow-flies' ); ?></span>
						<input type="text" class="atcf-ie-country" maxlength="2" style="width:46px" />
					</label>
				<?php endif; ?>
			</div>
			<label style="flex:0 1 90px">
				<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Lat', 'as-the-crow-flies' ); ?></span>
				<input type="number" step="any" class="atcf-ie-lat" style="width:100%" />
			</label>
			<label style="flex:0 1 90px">
				<span style="display:block;font-weight:600;margin-bottom:3px"><?php esc_html_e( 'Lng', 'as-the-crow-flies' ); ?></span>
				<input type="number" step="any" class="atcf-ie-lng" style="width:100%" />
			</label>
			<div style="margin-left:auto;display:flex;gap:8px;align-items:flex-end;">
				<button type="button" class="button button-primary atcf-ie-save"
						data-id="<?php echo esc_attr( $loc->id ); ?>"
						data-term-id="<?php echo esc_attr( $save_term_id ); ?>"
						data-taxonomy="<?php echo esc_attr( $save_taxonomy ); ?>"
						data-nonce="<?php echo esc_attr( wp_create_nonce( 'atcf_admin' ) ); ?>"
				><?php esc_html_e( 'Save', 'as-the-crow-flies' ); ?></button>
				<button type="button" class="button atcf-ie-cancel"
						data-id="<?php echo esc_attr( $loc->id ); ?>"
				><?php esc_html_e( 'Cancel', 'as-the-crow-flies' ); ?></button>
				<span class="atcf-ie-status" style="color:#444;font-size:13px"></span>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Render the "About coordinates" informational block.
	 * Used by both the per-term page and the global All Locations page.
	 *
	 * @since 1.0.0
	 */
	public static function render_geocode_info(): void {
		?>
		<div class="atcf-geocode-info" style="margin-top:16px;padding:12px 14px;background:#f9f9f9;border:1px solid #dcdcde;border-radius:3px;font-size:13px;">
			<strong><?php esc_html_e( 'About coordinates', 'as-the-crow-flies' ); ?></strong>
			<p style="margin:6px 0 0;"><?php esc_html_e( 'Distance calculations between locations with known coordinates are supported worldwide. When coordinates are not available, the centroid of the postal code area is used instead. Entered US addresses are automatically geocoded via the Census Geocoder or OpenStreetMap — this runs in the background hourly after import.', 'as-the-crow-flies' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the CSV import options shared by the per-term and global import forms:
	 * the file field, the "Match existing rows by" choices and the conflict mode.
	 *
	 * @since 1.0.0
	 * @param string $template_url URL of the CSV template download.
	 */
	public static function render_import_options( string $template_url ): void {
		?>
		<div class="form-field">
			<label><input type="file" name="atcf_csv" accept=".csv" required /></label>
			<p><a href="<?php echo esc_url( $template_url ); ?>"><?php esc_html_e( '↓ Download CSV template', 'as-the-crow-flies' ); ?></a></p>
		</div>
		<fieldset class="atcf-conflict-detection">
			<legend><?php esc_html_e( 'Match existing rows by:', 'as-the-crow-flies' ); ?></legend>
			<label><input type="checkbox" name="conflict_address" value="1" class="atcf-conflict-address" <?php checked( (bool) get_option( 'atcf_conflict_address', true ) ); ?> /> <?php esc_html_e( 'Address + postal code', 'as-the-crow-flies' ); ?></label>
			<label><input type="checkbox" name="conflict_label" value="1" <?php checked( (bool) get_option( 'atcf_conflict_label', false ) ); ?> /> <?php esc_html_e( 'Label', 'as-the-crow-flies' ); ?></label>
			<label><input type="checkbox" name="conflict_coords" value="1" class="atcf-conflict-coords" <?php checked( (bool) get_option( 'atcf_conflict_coords', false ) ); ?> /> <?php esc_html_e( 'Coordinates', 'as-the-crow-flies' ); ?></label>
		<div class="atcf-coords-proximity-row" style="display:none;margin-left:22px;margin-top:2px;">
			<label><input type="radio" name="conflict_coords_mode" value="exact" class="atcf-coords-mode" checked /> <?php esc_html_e( 'Exact match', 'as-the-crow-flies' ); ?></label>
			<label>
				<input type="radio" name="conflict_coords_mode" value="within" class="atcf-coords-mode" />
				<?php esc_html_e( 'Within', 'as-the-crow-flies' ); ?>
				<input type="number" name="conflict_coords_radius" class="atcf-coords-radius-input small-text" step="1" min="0" disabled />
				<span class="atcf-coords-subunit"></span>
				<?php esc_html_e( 'of each other', 'as-the-crow-flies' ); ?>
			</label>
		</div>
		</fieldset>
		<fieldset class="atcf-upload-mode">
			<legend><?php esc_html_e( 'On conflict:', 'as-the-crow-flies' ); ?></legend>
			<label><input type="radio" name="upload_mode" value="update" checked /> <?php esc_html_e( 'Update', 'as-the-crow-flies' ); ?></label>
			<label><input type="radio" name="upload_mode" value="skip" /> <?php esc_html_e( 'Skip', 'as-the-crow-flies' ); ?></label>
			<label><input type="radio" name="upload_mode" value="reject" /> <?php esc_html_e( 'Reject all', 'as-the-crow-flies' ); ?></label>
		</fieldset>
		<?php
	}

	/**
	 * Render the list table's page links, as WordPress list tables do.
	 *
	 * @since 1.0.0
	 * @param int    $page    Current page.
	 * @param int    $pages   Number of pages.
	 * @param int    $total   Number of items.
	 * @param string $form_id ID of the hidden GET form the page number input submits.
	 */
	public static function render_pagination( int $page, int $pages, int $total, string $form_id ): void {
		$input_id = $form_id . '-page';
		?>
		<div class="tablenav-pages">
			<span class="displaying-num">
				<?php
				/* translators: %d: total number of locations */
				printf( esc_html( _n( '%d item', '%d items', $total, 'as-the-crow-flies' ) ), (int) $total );
				?>
			</span>
			<span class="pagination-links">
				<?php if ( $page > 1 ) : ?>
					<a class="first-page button" href="<?php echo esc_url( add_query_arg( 'paged', 1 ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'First page', 'as-the-crow-flies' ); ?></span>
						<span aria-hidden="true">«</span>
					</a>
					<a class="prev-page button" href="<?php echo esc_url( add_query_arg( 'paged', $page - 1 ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Previous page', 'as-the-crow-flies' ); ?></span>
						<span aria-hidden="true">‹</span>
					</a>
				<?php else : ?>
					<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>
					<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>
				<?php endif; ?>
				<span class="paging-input">
					<label for="<?php echo esc_attr( $input_id ); ?>" class="screen-reader-text"><?php esc_html_e( 'Current page', 'as-the-crow-flies' ); ?></label>
					<input class="current-page" id="<?php echo esc_attr( $input_id ); ?>" type="text"
							name="paged" value="<?php echo esc_attr( $page ); ?>" size="<?php echo esc_attr( strlen( (string) $pages ) ); ?>"
							form="<?php echo esc_attr( $form_id ); ?>" />
					<span class="tablenav-paging-text"> <?php esc_html_e( 'of', 'as-the-crow-flies' ); ?>
						<span class="total-pages"><?php echo (int) $pages; ?></span>
					</span>
				</span>
				<?php if ( $page < $pages ) : ?>
					<a class="next-page button" href="<?php echo esc_url( add_query_arg( 'paged', $page + 1 ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Next page', 'as-the-crow-flies' ); ?></span>
						<span aria-hidden="true">›</span>
					</a>
					<a class="last-page button" href="<?php echo esc_url( add_query_arg( 'paged', $pages ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Last page', 'as-the-crow-flies' ); ?></span>
						<span aria-hidden="true">»</span>
					</a>
				<?php else : ?>
					<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>
					<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>
				<?php endif; ?>
			</span>
		</div>
		<?php
	}

	/**
	 * Render the filter controls both location screens share, from the country to the
	 * Reset link. Each control carries data-atcf-filter-col, so it hides with its column.
	 *
	 * @since 1.0.0
	 * @param array $args {
	 *     Filter settings.
	 *
	 *     @type string[]           $countries Countries present; the country filter shows only when there is more than one.
	 *     @type array<string|null> $statuses  Geocoding statuses present (null for user-provided coordinates).
	 *     @type bool               $us_only   Whether every location is in the US, for US address terms.
	 *     @type array              $values    Current values, keyed country, locality, region, postal_code, coords and geocode_status.
	 *     @type string             $reset_url URL of the Reset link.
	 * }
	 */
	public static function render_filter_controls( array $args ): void {
		$us_only = ! empty( $args['us_only'] );
		$values  = $args['values'];
		$inputs  = array(
			'locality'    => array( 'atcf-filter-locality', $us_only ? __( 'City', 'as-the-crow-flies' ) : __( 'Locality', 'as-the-crow-flies' ) ),
			'region'      => array( 'atcf-filter-region', $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ) ),
			'postal_code' => array( 'atcf-filter-postal', $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal code', 'as-the-crow-flies' ) ),
		);
		if ( count( $args['countries'] ) > 1 ) :
			?>
			<select name="filter_country" data-atcf-filter-col="country">
				<option value=""><?php esc_html_e( 'All countries', 'as-the-crow-flies' ); ?></option>
				<?php foreach ( $args['countries'] as $code ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $values['country'], $code ); ?>><?php echo esc_html( $code ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
		endif;
		foreach ( $inputs as $col => list( $class, $placeholder ) ) :
			?>
			<input type="text" name="<?php echo esc_attr( 'filter_' . $col ); ?>" class="atcf-filter-input <?php echo esc_attr( $class ); ?>" data-atcf-filter-col="<?php echo esc_attr( $col ); ?>" value="<?php echo esc_attr( $values[ $col ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" />
		<?php endforeach; ?>
		<select name="filter_coords" data-atcf-filter-col="coords">
			<option value=""><?php esc_html_e( 'Coordinates', 'as-the-crow-flies' ); ?></option>
			<option value="yes" <?php selected( $values['coords'], 'yes' ); ?>><?php esc_html_e( 'Has coords', 'as-the-crow-flies' ); ?></option>
			<option value="no" <?php selected( $values['coords'], 'no' ); ?>><?php esc_html_e( 'No coords', 'as-the-crow-flies' ); ?></option>
		</select>
		<?php if ( ! empty( $args['statuses'] ) ) : ?>
			<select name="filter_geocode_status" data-atcf-filter-col="geocode_status">
				<option value=""><?php esc_html_e( 'Status', 'as-the-crow-flies' ); ?></option>
				<?php
				foreach ( $args['statuses'] as $status ) :
					$key = null === $status ? 'user_provided' : $status;
					?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $values['geocode_status'], $key ); ?>><?php echo esc_html( self::geocode_status_label( $status ) ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'as-the-crow-flies' ); ?></button>
		<a href="<?php echo esc_url( $args['reset_url'] ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'as-the-crow-flies' ); ?></a>
		<?php
	}

	/**
	 * Render the number of locations the filters found, when there are any.
	 *
	 * @since 1.0.0
	 * @param int $total Number of locations.
	 */
	public static function render_count( int $total ): void {
		if ( $total <= 0 ) {
			return;
		}
		?>
		<p class="atcf-count" style="margin:6px 0;">
			<?php
			/* translators: %d: number of locations */
			printf( esc_html( _n( '%d location', '%d locations', $total, 'as-the-crow-flies' ) ), (int) $total );
			?>
		</p>
		<?php
	}

	/**
	 * Render the Bulk actions dropdown and its Apply button.
	 *
	 * @since 1.0.0
	 * @param string $form_id ID of the bulk form when the controls sit outside it, else ''.
	 */
	public static function render_bulk_actions( string $form_id = '' ): void {
		?>
		<div class="alignleft actions bulkactions">
			<select name="bulk_action"
				<?php if ( '' !== $form_id ) : ?>
					form="<?php echo esc_attr( $form_id ); ?>"
				<?php endif; ?>
			>
				<option value="-1"><?php esc_html_e( 'Bulk actions', 'as-the-crow-flies' ); ?></option>
				<option value="geocode"><?php esc_html_e( 'Geocode', 'as-the-crow-flies' ); ?></option>
				<option value="clear_coords"><?php esc_html_e( 'Clear coords', 'as-the-crow-flies' ); ?></option>
				<option value="delete"><?php esc_html_e( 'Delete', 'as-the-crow-flies' ); ?></option>
			</select>
			<input type="submit" class="button action"
				<?php if ( '' !== $form_id ) : ?>
					form="<?php echo esc_attr( $form_id ); ?>"
				<?php endif; ?>
					value="<?php esc_attr_e( 'Apply', 'as-the-crow-flies' ); ?>"
					onclick="if(this.closest('.bulkactions').querySelector('select').value==='-1'){return false;}" />
		</div>
		<?php
	}

	/**
	 * The locations table's header cells, for its thead or tfoot. Only the thead's cells
	 * carry ids: the column keys, from which WordPress saves the columns hidden in
	 * Screen Options.
	 *
	 * @since 1.0.0
	 * @param array $args {
	 *     Table settings.
	 *
	 *     @type string   $select_all_id      ID of the thead's select-all checkbox; the tfoot's adds "-2".
	 *     @type bool     $show_term          Whether the table has a Term column (the all-terms screen).
	 *     @type bool     $us_only            Whether every location is in the US, for US address terms.
	 *     @type bool     $multiple_countries Whether to show the Country column.
	 *     @type string   $orderby            Current sort column.
	 *     @type string   $order              Current sort order.
	 *     @type callable $hidden             Returns ' hidden' for a column the user hid in Screen Options, else ''.
	 * }
	 * @param bool  $footer Whether the cells are for the tfoot.
	 * @return string Header cells, to print with wp_kses( ..., kses_header_row() ).
	 */
	public static function header_row( array $args, bool $footer = false ): string {
		$h        = $args['hidden'];
		$us_only  = ! empty( $args['us_only'] );
		$sortable = static function ( string $label, string $column, string $first_order = 'asc' ) use ( $args, $h, $footer ): string {
			return self::sortable_th( $label, $column, $args['orderby'], $args['order'], '' !== $h( $column ), $footer, $first_order );
		};
		$plain    = static function ( string $label, string $column ) use ( $h, $footer ): string {
			return '<th scope="col"' . ( $footer ? '' : ' id="' . esc_attr( $column ) . '"' )
				. ' class="manage-column column-' . esc_attr( $column . $h( $column ) ) . '">' . esc_html( $label ) . '</th>';
		};
		$cells    = '<td class="manage-column column-cb check-column"><input id="' . esc_attr( $args['select_all_id'] . ( $footer ? '-2' : '' ) ) . '" type="checkbox" /></td>';
		if ( ! empty( $args['show_term'] ) ) {
			$cells .= '<th class="column-term">' . esc_html__( 'Term', 'as-the-crow-flies' ) . '</th>';
		}
		$cells .= $sortable( __( 'Label', 'as-the-crow-flies' ), 'label' );
		$cells .= $plain( __( 'Address', 'as-the-crow-flies' ), 'address' );
		$cells .= $sortable( $us_only ? __( 'City', 'as-the-crow-flies' ) : __( 'Locality', 'as-the-crow-flies' ), 'locality' );
		$cells .= $sortable( $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ), 'region' );
		$cells .= $sortable( $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal', 'as-the-crow-flies' ), 'postal_code' );
		if ( ! empty( $args['multiple_countries'] ) ) {
			$cells .= $sortable( __( 'Country', 'as-the-crow-flies' ), 'country' );
		}
		$cells .= $plain( __( 'Coords', 'as-the-crow-flies' ), 'coords' );
		$cells .= $sortable( __( 'Status', 'as-the-crow-flies' ), 'geocode_status' );
		$cells .= $sortable( __( 'Also here', 'as-the-crow-flies' ), 'also_here', 'desc' );
		$cells .= $plain( __( 'Actions', 'as-the-crow-flies' ), 'actions' );
		return $cells;
	}

	/**
	 * How many of the other terms at a location are listed before the rest are
	 * folded under "N more".
	 */
	private const ALSO_HERE_SHOWN = 3;

	/**
	 * A list of the other terms at the same address, for the Also here column and the
	 * term edit form: each term's name with its taxonomy, linked to the term's
	 * Locations screen when the user may edit it. The first three are listed; the rest
	 * are folded under a "N more" toggle that expands in place.
	 *
	 * @since 1.0.0
	 * @param WP_Term[] $terms Terms, in display order.
	 * @return string HTML, to print with wp_kses_post(); an em dash when empty.
	 */
	public static function also_here_html( array $terms ): string {
		if ( empty( $terms ) ) {
			return '&mdash;';
		}
		$items = array();
		foreach ( $terms as $term ) {
			$name     = ATCF_Admin::can_edit_term( $term->term_id )
				? '<a href="' . esc_url( admin_url( 'admin.php?page=atcf-locations&term_id=' . $term->term_id ) ) . '">' . esc_html( $term->name ) . '</a>'
				: esc_html( $term->name );
			$tax_obj  = get_taxonomy( $term->taxonomy );
			$tax_name = $tax_obj ? $tax_obj->labels->singular_name : $term->taxonomy;
			$items[]  = '<li>' . sprintf(
				/* translators: 1: term name, 2: taxonomy name, singular */
				esc_html_x( '%1$s (%2$s)', 'term at the same address', 'as-the-crow-flies' ),
				$name,
				esc_html( $tax_name )
			) . '</li>';
		}
		$html = '<ul class="atcf-also-here">' . implode( '', array_slice( $items, 0, self::ALSO_HERE_SHOWN ) ) . '</ul>';
		$more = count( $items ) - self::ALSO_HERE_SHOWN;
		if ( $more > 0 ) {
			/* translators: %d: number of further terms */
			$summary = sprintf( _n( '%d more', '%d more', $more, 'as-the-crow-flies' ), $more );
			$html   .= '<details class="atcf-also-here-more"><summary>' . esc_html( $summary ) . '</summary>'
				. '<ul class="atcf-also-here">' . implode( '', array_slice( $items, self::ALSO_HERE_SHOWN ) ) . '</ul></details>';
		}
		return $html;
	}

	/**
	 * The Also here cell's content for one location, for AJAX responses that change
	 * a location's address or coordinates.
	 *
	 * @since 1.0.0
	 * @param int $location_id Location ID.
	 * @return string HTML; see also_here_html().
	 */
	public static function also_here_for_location( int $location_id ): string {
		$loc = ATCF_Locations::get( $location_id );
		if ( ! $loc ) {
			return self::also_here_html( array() );
		}
		return self::also_here_html( ATCF_Locations::terms_at_same_location( array( $loc ) )[ $location_id ] ?? array() );
	}

	/**
	 * The columns of both location screens' tables.
	 * Used to register Screen Options and to determine which columns can be hidden.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string> Column key → label.
	 */
	public static function screen_columns(): array {
		return array(
			'label'          => __( 'Label', 'as-the-crow-flies' ),
			'address'        => __( 'Address', 'as-the-crow-flies' ),
			'locality'       => __( 'City / Locality', 'as-the-crow-flies' ),
			'region'         => __( 'State / Region', 'as-the-crow-flies' ),
			'postal_code'    => __( 'Zip / Postal', 'as-the-crow-flies' ),
			'country'        => __( 'Country', 'as-the-crow-flies' ),
			'coords'         => __( 'Coords', 'as-the-crow-flies' ),
			'geocode_status' => __( 'Status', 'as-the-crow-flies' ),
			'also_here'      => __( 'Also here', 'as-the-crow-flies' ),
			'actions'        => __( 'Actions', 'as-the-crow-flies' ),
		);
	}

	/**
	 * Register Screen Options (column checkboxes) and the Help tab for a
	 * locations screen. Call from the load-{hookname} action.
	 *
	 * @since 1.0.0
	 */
	public static function register_screen_options(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		add_filter( "manage_{$screen->id}_columns", array( __CLASS__, 'screen_columns' ) );

		$screen->add_help_tab( array(
			'id'      => 'atcf-locations-help',
			'title'   => __( 'Locations', 'as-the-crow-flies' ),
			'content' =>
				'<p>' . esc_html__( 'Each location row stores a physical address that can be used for distance-based filtering and proximity search.', 'as-the-crow-flies' ) . '</p>' .
				'<p>' . esc_html__( 'Click Edit to open an inline form and update the fields without leaving the page. Press Escape to cancel.', 'as-the-crow-flies' ) . '</p>' .
				'<h3>' . esc_html__( 'Status values', 'as-the-crow-flies' ) . '</h3>' .
				'<ul>' .
				'<li><strong>' . esc_html__( 'Pending', 'as-the-crow-flies' ) . '</strong> — ' . esc_html__( 'Queued for automatic geocoding on the next hourly run.', 'as-the-crow-flies' ) . '</li>' .
				'<li><strong>' . esc_html__( 'Census', 'as-the-crow-flies' ) . '</strong> — ' . esc_html__( 'Coordinates resolved via the US Census Geocoder.', 'as-the-crow-flies' ) . '</li>' .
				'<li><strong>' . esc_html__( 'OpenStreetMap', 'as-the-crow-flies' ) . '</strong> — ' . esc_html__( 'Coordinates resolved via Nominatim (Census could not match the address).', 'as-the-crow-flies' ) . '</li>' .
				'<li><strong>' . esc_html__( 'No match', 'as-the-crow-flies' ) . '</strong> — ' . esc_html__( 'Neither geocoder could resolve the address. Edit the address or enter coordinates manually.', 'as-the-crow-flies' ) . '</li>' .
				'<li><strong>' . esc_html__( 'User-provided', 'as-the-crow-flies' ) . '</strong> — ' . esc_html__( 'Coordinates were entered manually and will not be overwritten by geocoding.', 'as-the-crow-flies' ) . '</li>' .
				'</ul>',
		) );
	}
}
