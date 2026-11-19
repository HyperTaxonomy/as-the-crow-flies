<?php
/**
 * Parts shared by the two location screens (a term's Locations screen and Term
 * Locations): table headers and cells, pagination, the inline edit fieldset, import
 * options, geocoding status labels, and the submitted location fields.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Location_UI {

	/**
	 * Render a location row's cells from the label to the row actions: address parts,
	 * coordinates, geocode status, and the Edit, Geocode, Clear and Delete links.
	 *
	 * Shared by the term's Locations page and the All Locations page.
	 *
	 * @since 1.0.0
	 * @param object $loc                Location row.
	 * @param bool   $multiple_countries Whether to include the Country column.
	 * @param string $delete_url         URL of the Delete link.
	 * @return void
	 */
	public static function render_location_cells( $loc, bool $multiple_countries, string $delete_url ): void {
		$nonce = wp_create_nonce( 'atcf_admin' );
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
				onclick="return confirm('<?php echo esc_js( __( 'Delete this location?', 'as-the-crow-flies' ) ); ?>')">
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
	 * @since 1.0.0
	 */
	public static function sortable_th( string $label, string $column, string $current, string $order, bool $hidden = false ): string {
		$is_current = $current === $column;
		$next_order = ( $is_current && $order === 'ASC' ) ? 'desc' : 'asc';
		// Use 'sorted' (not 'sortable') for the active column — WP's CSS shows the
		// filled directional arrow only on 'sorted' columns.
		$class = $is_current
			? 'manage-column column-' . $column . ' sorted ' . strtolower( $order )
			: 'manage-column column-' . $column . ' sortable asc';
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
			'<th class="%s"><a href="%s"><span>%s</span>'
			. '<span class="sorting-indicators">'
			. '<span class="sorting-indicator asc" aria-hidden="true"></span>'
			. '<span class="sorting-indicator desc" aria-hidden="true"></span>'
			. '</span></a></th>',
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
	 * @return array
	 */
	public static function posted_location( int $term_id, string $taxonomy ): array {
		$data = array(
			'term_id'  => $term_id,
			'taxonomy' => $taxonomy,
		);
		// Callers verify the request's nonce first.
		foreach ( array( 'label', 'address_line', 'address_line2', 'locality', 'region', 'postal_code' ) as $field ) {
			$data[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) );
		}
		$data['country'] = strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ?? 'US' ) ) );
		foreach ( array( 'lat', 'lng' ) as $field ) {
			$raw            = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) );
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
			'th'   => array( 'class' => true ),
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
}
