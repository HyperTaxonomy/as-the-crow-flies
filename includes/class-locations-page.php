<?php
/**
 * Per-term locations management page.
 *
 * Accessed via admin.php?page=atcf-locations&term_id=N
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Locations_Page {

	/**
	 * Hook the per-term locations screen and its form handlers.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
		add_action( 'load-admin_page_atcf-locations', array( __CLASS__, 'set_menu_state' ) );
		add_action( 'admin_post_atcf_save_location', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_atcf_download_term_template', array( __CLASS__, 'handle_template_download' ) );
		add_action( 'admin_post_atcf_export_term_csv', array( __CLASS__, 'handle_export' ) );
	}

	/**
	 * Add the per-term locations screen, which has no menu entry.
	 *
	 * @since 1.0.0
	 */
	public static function register_page(): void {
		// Null parent gives hookname admin_page_atcf-locations, which is what WP looks for
		// when the user browses admin.php?page=atcf-locations. Any non-null parent changes
		// the hookname to {parent}_page_atcf-locations, which WP can't find and blocks access.
		add_submenu_page(
			null,
			__( 'Locations', 'as-the-crow-flies' ),
			__( 'Locations', 'as-the-crow-flies' ),
			ATCF_Activator::CAPABILITY,
			'atcf-locations',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Keep the Terms top-level menu expanded and the Locations submenu item highlighted
	 * while viewing an individual term's locations page.
	 *
	 * The page is registered with parent=null so its hookname stays admin_page_atcf-locations
	 * (a non-null parent would change the hookname and block capability checks). WordPress
	 * stores it in $submenu[''], and get_admin_page_parent() would normally find it there
	 * and set $parent_file = ''. We override that by returning the correct parent from
	 * parent_file filter — WordPress then sets $parent_file to our value, and any subsequent
	 * get_admin_page_parent() call short-circuits on the non-empty $parent_file before it
	 * searches $submenu. We leave $submenu[''] untouched so get_admin_page_title() can
	 * still find the page and set $title correctly (avoids strip_tags(null) deprecation).
	 *
	 * @since 1.0.0
	 */
	public static function set_menu_state(): void {
		global $title;
		// get_admin_page_title() (called from admin-header.php) short-circuits when
		// $title is already set. Without this, it calls get_admin_page_parent() which
		// returns '' for our null-parent page, then searches $menu (not $submenu) and
		// finds nothing, leaving $title null — causing strip_tags(null) deprecation.
		if ( empty( $title ) ) {
			$title = __( 'Locations', 'as-the-crow-flies' );
		}
		add_filter( 'parent_file', fn() => ATCF_Locations_Global::get_parent_slug(), 999 );
		add_filter( 'submenu_file', fn() => ATCF_Locations_Global::PAGE_SLUG, 999 );
		ATCF_Location_UI::register_screen_options();
	}

	// --------------------------------------------------------------------------
	// Page render
	// --------------------------------------------------------------------------

	/**
	 * Render a term's locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function render(): void {
		// ATCF_Admin::can_edit_term() below checks the user's rights over the term.
		$term_id = absint( ATCF_Admin::query_arg( 'term_id' ) );
		if ( ! $term_id ) {
			wp_die( esc_html__( 'No term specified.', 'as-the-crow-flies' ) );
		}

		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			wp_die( esc_html__( 'Term not found.', 'as-the-crow-flies' ) );
		}
		if ( ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$taxonomy     = $term->taxonomy;
		$taxonomy_obj = get_taxonomy( $taxonomy );
		$edit_url     = get_edit_term_link( $term_id, $taxonomy );

		// Sorting.
		$orderby = sanitize_key( ATCF_Admin::query_arg( 'orderby', 'id' ) );
		$order   = strtoupper( sanitize_key( ATCF_Admin::query_arg( 'order', 'asc' ) ) ) === 'DESC' ? 'DESC' : 'ASC';

		// Pagination.
		$per_page = 25;
		$page     = max( 1, absint( ATCF_Admin::query_arg( 'paged' ) ) );

		// Filters.
		$filter_country        = strtoupper( ATCF_Admin::query_arg( 'filter_country' ) );
		$filter_coords         = sanitize_key( ATCF_Admin::query_arg( 'filter_coords' ) );
		$filter_geocode_status = sanitize_key( ATCF_Admin::query_arg( 'filter_geocode_status' ) );
		$query_args            = array(
			'term_id'         => $term_id,
			'taxonomy'        => $taxonomy,
			'country'         => $filter_country,
			'locality'        => ATCF_Admin::query_arg( 'filter_locality' ),
			'region'          => ATCF_Admin::query_arg( 'filter_region' ),
			'postal_code'     => ATCF_Admin::query_arg( 'filter_postal_code' ),
			'has_coordinates' => '' !== $filter_coords ? ( 'yes' === $filter_coords ) : null,
			'geocode_status'  => '' !== $filter_geocode_status ? $filter_geocode_status : null,
			'orderby'         => $orderby,
			'order'           => $order,
			'per_page'        => $per_page,
			'page'            => $page,
		);

		$result = ATCF_Locations::get_all( $query_args );
		$rows   = $result['rows'];
		$total  = $result['total'];
		$pages  = (int) ceil( $total / $per_page );

		// Other terms at each listed location's address, in one query for the page.
		$also_here = ATCF_Locations::terms_at_same_location( $rows );

		// Distinct countries and geocode statuses across ALL locations for this term.
		$term_countries     = ATCF_Locations::distinct_values( 'country', $taxonomy, $term_id );
		$term_statuses      = ATCF_Locations::distinct_values( 'geocode_status', $taxonomy, $term_id );
		$multiple_countries = count( $term_countries ) > 1;
		$us_only            = ! $multiple_countries && ( empty( $term_countries ) || 'US' === $term_countries[0] );

		// Hidden columns (Screen Options).
		$hidden_cols = array_values( get_hidden_columns( get_current_screen() ) );
		$h           = static function ( string $col ) use ( &$hidden_cols ): string {
			return in_array( $col, $hidden_cols, true ) ? ' hidden' : '';
		};

		// Success/error messages.
		$message = sanitize_key( ATCF_Admin::query_arg( 'atcf_msg' ) );

		$term_label = $taxonomy_obj ? $taxonomy_obj->labels->singular_name : $taxonomy;
		$back_url   = $edit_url ?: admin_url( "edit-tags.php?taxonomy={$taxonomy}" );

		$base_url = admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id );
		?>
		<div class="wrap atcf-locations-page">
			<h1 class="wp-heading-inline">
				<?php
				/* translators: 1: term name, 2: taxonomy label */
				printf( esc_html__( 'Locations: %1$s (%2$s)', 'as-the-crow-flies' ), esc_html( $term->name ), esc_html( $term_label ) );
				?>
			</h1>
			<a href="<?php echo esc_url( $back_url ); ?>" class="atcf-back-link">
				← <?php esc_html_e( 'Back to term', 'as-the-crow-flies' ); ?>
			</a>
			<a href="<?php echo esc_url( add_query_arg( 'page', ATCF_Locations_Global::PAGE_SLUG, admin_url( 'admin.php' ) ) ); ?>" class="atcf-back-link" style="margin-left:14px;">
				<?php esc_html_e( 'Term Locations', 'as-the-crow-flies' ); ?> →
			</a>
			<hr class="wp-header-end" />

			<?php
			if ( 'saved' === $message ) {
				ATCF_Admin::notice( esc_html__( 'Location saved.', 'as-the-crow-flies' ) );
			} elseif ( 'deleted' === $message ) {
				/* translators: %s: term name */
				ATCF_Admin::notice( esc_html( sprintf( __( 'Location deleted from %s.', 'as-the-crow-flies' ), $term->name ) ) );
			} elseif ( 'error' === $message ) {
				ATCF_Admin::notice( esc_html( ATCF_Admin::query_arg( 'atcf_info' ) ), 'error' );
			}
			?>

			<div id="col-container" class="wp-clearfix">

				<!-- Left column: Add Location form -->
				<div id="col-left">
					<div class="col-wrap">
						<div class="form-wrap">
							<h2><?php esc_html_e( 'Add Location', 'as-the-crow-flies' ); ?></h2>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-atcf-unsaved-guard>
								<?php wp_nonce_field( 'atcf_save_location_' . $term_id, 'atcf_nonce' ); ?>
								<input type="hidden" name="action" value="atcf_save_location" />
								<input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>" />
								<input type="hidden" name="taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>" />

								<div class="form-field">
									<input type="text" id="atcf_label" name="label" value="" placeholder="<?php esc_attr_e( 'Label (optional)', 'as-the-crow-flies' ); ?>" />
								</div>
								<div class="form-field">
									<input type="text" id="atcf_address_line" name="address_line" value="" placeholder="<?php esc_attr_e( 'Address line 1', 'as-the-crow-flies' ); ?>" />
								</div>
								<div class="form-field">
									<input type="text" id="atcf_address_line2" name="address_line2" value="" placeholder="<?php esc_attr_e( 'Address line 2 (optional) — suite, apt, floor, etc.', 'as-the-crow-flies' ); ?>" />
								</div>
								<div class="form-field">
									<div style="display:flex;gap:6px;width:95%;">
										<input type="text" id="atcf_locality" name="locality" value="" placeholder="<?php echo esc_attr( $us_only ? __( 'City', 'as-the-crow-flies' ) : __( 'City / Locality', 'as-the-crow-flies' ) ); ?>" style="flex:3;" />
										<input type="text" id="atcf_region" name="region" value="" placeholder="<?php echo esc_attr( $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ) ); ?>" style="flex:1;min-width:0;" <?php echo $us_only ? 'list="atcf_us_states"' : ''; ?> />
										<?php if ( $us_only ) : ?>
										<datalist id="atcf_us_states">
											<?php foreach ( ATCF_Location_UI::us_states() as $abbr => $name ) : ?>
												<option value="<?php echo esc_attr( $abbr ); ?>"><?php echo esc_html( $name ); ?></option>
											<?php endforeach; ?>
										</datalist>
										<?php endif; ?>
										<input type="text" id="atcf_postal_code" name="postal_code" value="" placeholder="<?php echo esc_attr( $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal', 'as-the-crow-flies' ) ); ?>" style="width:80px;flex-shrink:0;" />
										<?php if ( $multiple_countries ) : ?>
											<select id="atcf_country" name="country" style="width:72px;flex-shrink:0;">
												<?php foreach ( $term_countries as $code ) : ?>
													<option value="<?php echo esc_attr( $code ); ?>" <?php selected( 'US', $code ); ?>><?php echo esc_html( $code ); ?></option>
												<?php endforeach; ?>
											</select>
										<?php elseif ( ! $us_only ) : ?>
											<input type="text" id="atcf_country" name="country" value="US" maxlength="2" placeholder="<?php esc_attr_e( 'CC', 'as-the-crow-flies' ); ?>" title="<?php esc_attr_e( 'ISO country code (US, CA, GB, etc.)', 'as-the-crow-flies' ); ?>" style="width:46px;flex-shrink:0;" />
										<?php endif; ?>
									</div>
								</div>
								<div class="form-field">
									<div style="display:flex;gap:6px;align-items:center;width:95%;">
										<input type="number" id="atcf_lat" name="lat" step="any" value="" placeholder="<?php esc_attr_e( 'Latitude', 'as-the-crow-flies' ); ?>" style="flex:1;min-width:0;" />
										<input type="number" id="atcf_lng" name="lng" step="any" value="" placeholder="<?php esc_attr_e( 'Longitude', 'as-the-crow-flies' ); ?>" style="flex:1;min-width:0;" />
									</div>
									<p style="font-size:11px;color:#646970;margin:3px 0 0;"><?php esc_html_e( 'Optional. When blank, the address is automatically converted to coordinates. If that fails, the postal code centroid is used.', 'as-the-crow-flies' ); ?></p>
								</div>

								<p class="submit">
									<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Add Location', 'as-the-crow-flies' ); ?>" />
								</p>
							</form>

							<?php
							$template_url = add_query_arg( array(
								'action'   => 'atcf_download_term_template',
								'term_id'  => $term_id,
								'taxonomy' => $taxonomy,
								'_wpnonce' => wp_create_nonce( 'atcf_template_' . $term_id ),
							), admin_url( 'admin-post.php' ) );
							?>
							<hr style="margin:10px 0 6px;" />
							<h2><?php esc_html_e( 'Bulk Import CSV', 'as-the-crow-flies' ); ?></h2>
							<form class="atcf-upload-form" data-term-id="<?php echo esc_attr( $term_id ); ?>" data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
								<?php wp_nonce_field( 'atcf_upload_term_' . $term_id, 'atcf_nonce' ); ?>
								<?php ATCF_Location_UI::render_import_options( $template_url ); ?>
								<p class="submit">
									<button type="submit" class="button"><?php esc_html_e( 'Import', 'as-the-crow-flies' ); ?></button>
								</p>
								<div class="atcf-upload-result" style="display:none;"></div>
							</form>
						</div>
					</div>
				</div><!-- #col-left -->

				<!-- Right column: Locations table with filters -->
				<div id="col-right">
					<div class="col-wrap">

						<!-- Filter form — plain form so it left-aligns with the table -->
						<form method="get">
							<input type="hidden" name="page" value="atcf-locations" />
							<input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>" />
							<div class="atcf-filters" style="margin-top:8px;">
								<?php
								ATCF_Location_UI::render_filter_controls( array(
									'countries' => $term_countries,
									'statuses'  => $term_statuses,
									'us_only'   => $us_only,
									'values'    => array(
										'country'        => $filter_country,
										'locality'       => $query_args['locality'],
										'region'         => $query_args['region'],
										'postal_code'    => $query_args['postal_code'],
										'coords'         => $filter_coords,
										'geocode_status' => $filter_geocode_status,
									),
									'reset_url' => $base_url,
								) );
								?>
							</div>
						</form>

						<?php ATCF_Location_UI::render_count( $total ); ?>

						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="atcf-locations-form">
							<?php wp_nonce_field( 'atcf_bulk_locations' ); ?>
							<input type="hidden" name="action" value="atcf_bulk_locations" />

							<!-- Top tablenav: Bulk Actions -->
							<div class="tablenav top">
								<?php ATCF_Location_UI::render_bulk_actions(); ?>
								<?php if ( $pages > 1 ) : ?>
									<?php ATCF_Location_UI::render_pagination( $page, $pages, $total, 'atcf-pagination-form-top' ); ?>
								<?php endif; ?>
								<br class="clear" />
							</div>

							<?php
							$header_args = array(
								'select_all_id'      => 'cb-select-all-1',
								'show_term'          => false,
								'us_only'            => $us_only,
								'multiple_countries' => $multiple_countries,
								'orderby'            => $orderby,
								'order'              => $order,
								'hidden'             => $h,
							);
							$header_row  = ATCF_Location_UI::header_row( $header_args );
							$footer_row  = ATCF_Location_UI::header_row( $header_args, true );
							?>

							<table class="wp-list-table widefat fixed atcf-locations-table">
								<thead><tr><?php echo wp_kses( $header_row, ATCF_Location_UI::kses_header_row() ); ?></tr></thead>
								<tbody>
								<?php $row_alt = 0; ?>
								<?php
								foreach ( $rows as $loc ) :
									++$row_alt;
									?>
									<tr id="atcf-loc-<?php echo esc_attr( $loc->id ); ?>"<?php echo 1 === $row_alt % 2 ? ' class="alternate"' : ''; ?>>
										<th scope="row" class="check-column">
											<input type="checkbox" name="location_ids[]" value="<?php echo esc_attr( $loc->id ); ?>" />
										</th>
										<?php ATCF_Location_UI::render_location_cells( $loc, $multiple_countries, ATCF_Location_UI::delete_url( $loc->id ), $also_here[ (int) $loc->id ] ?? array() ); ?>
									</tr>
									<tr id="atcf-inline-<?php echo esc_attr( $loc->id ); ?>" class="atcf-inline-edit-row" style="display:none">
										<td colspan="<?php echo esc_attr( 10 + ( $multiple_countries ? 1 : 0 ) ); ?>" style="padding:8px 10px;background:#f9f9f9;border-top:1px solid #e0e0e0;">
											<?php
											ATCF_Location_UI::print_inline_edit_fieldset( $loc, (string) $term_id, $taxonomy, $us_only, $multiple_countries, $term_countries );
											?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
								<tfoot><tr><?php echo wp_kses( $footer_row, ATCF_Location_UI::kses_header_row() ); ?></tr></tfoot>
							</table>

							<?php if ( $pages > 1 ) : ?>
							<div class="tablenav bottom">
								<?php ATCF_Location_UI::render_pagination( $page, $pages, $total, 'atcf-pagination-form' ); ?>
								<br class="clear" />
							</div>
							<?php endif; ?>

						</form><!-- #atcf-locations-form -->
						<?php if ( $pages > 1 ) : ?>
							<?php /* Hidden forms so page-number inputs submit on Enter, preserving all filters. */ ?>
						<form id="atcf-pagination-form" method="get" action="" style="display:none;">
							<?php
							foreach ( array( 'page', 'term_id', 'orderby', 'order', 'filter_country', 'filter_locality', 'filter_region', 'filter_postal_code', 'filter_coords', 'filter_geocode_status' ) as $key ) :
								$val = ATCF_Admin::query_arg( $key );
								if ( '' !== $val ) :
									?>
									<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $val ); ?>" />
								<?php endif; ?>
							<?php endforeach; ?>
						</form>
						<form id="atcf-pagination-form-top" method="get" action="" style="display:none;">
							<?php
							foreach ( array( 'page', 'term_id', 'orderby', 'order', 'filter_country', 'filter_locality', 'filter_region', 'filter_postal_code', 'filter_coords', 'filter_geocode_status' ) as $key ) :
								$val = ATCF_Admin::query_arg( $key );
								if ( '' !== $val ) :
									?>
									<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $val ); ?>" />
								<?php endif; ?>
							<?php endforeach; ?>
						</form>
						<?php endif; ?>

					<?php
					$export_url = add_query_arg( array(
						'action'   => 'atcf_export_term_csv',
						'term_id'  => $term_id,
						'taxonomy' => $taxonomy,
						'_wpnonce' => wp_create_nonce( 'atcf_export_term_' . $term_id ),
					), admin_url( 'admin-post.php' ) );
					?>
					<div style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
						<button type="button" class="button atcf-geocode-term-btn"
								data-term-id="<?php echo esc_attr( $term_id ); ?>"
								data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'atcf_admin' ) ); ?>">
							<?php esc_html_e( 'Geocode all', 'as-the-crow-flies' ); ?>
						</button>
						<button type="button"
							class="button atcf-clear-locations"
							data-term-id="<?php echo esc_attr( $term_id ); ?>"
							data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
							<?php esc_html_e( 'Clear all coords', 'as-the-crow-flies' ); ?>
						</button>
						<button type="button"
							class="button atcf-delete-all-locations"
							data-term-id="<?php echo esc_attr( $term_id ); ?>"
							data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
							<?php esc_html_e( 'Delete all locations', 'as-the-crow-flies' ); ?>
						</button>
						<a href="<?php echo esc_url( $export_url ); ?>" class="button">
							<?php esc_html_e( '↓ Export CSV', 'as-the-crow-flies' ); ?>
						</a>
						<span class="atcf-geocode-term-status" style="color:#444;font-size:13px;"></span>
					</div>

				<?php ATCF_Location_UI::render_geocode_info(); ?>

				</div>
			</div><!-- #col-right -->

			</div><!-- #col-container -->
		</div>
		<?php
	}

	// --------------------------------------------------------------------------
	// Form handlers
	// --------------------------------------------------------------------------

	/**
	 * Save a location added or edited on a term's locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function handle_save(): void {
		$term_id = absint( $_POST['term_id'] ?? 0 );
		check_admin_referer( 'atcf_save_location_' . $term_id, 'atcf_nonce' );

		$term = get_term( $term_id );
		if ( ! ( $term instanceof WP_Term ) || ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		// The term's own taxonomy, not one the form could send.
		$result = ATCF_Locations::insert( ATCF_Location_UI::posted_location( $term_id, $term->taxonomy, wp_unslash( $_POST ) ) );

		$redirect = admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( array(
				'atcf_msg' => 'error',
				'atcf_info' => rawurlencode( $result->get_error_message() ),
			), $redirect ) );
		} else {
			wp_safe_redirect( add_query_arg( 'atcf_msg', 'saved', $redirect ) );
		}
		exit;
	}

	/**
	 * Download a CSV template for a term.
	 *
	 * @since 1.0.0
	 */
	public static function handle_template_download(): void {
		$term_id = absint( ATCF_Admin::query_arg( 'term_id' ) );
		check_admin_referer( 'atcf_template_' . $term_id );

		if ( ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$term = get_term( $term_id );
		$slug = ( $term && ! is_wp_error( $term ) ) ? $term->slug : 'locations';
		ATCF_CSV::send_download( 'atcf-' . $slug . '-template.csv', ATCF_CSV::TERM_COLUMNS );
	}

	/**
	 * Download a term's locations as CSV.
	 *
	 * @since 1.0.0
	 */
	public static function handle_export(): void {
		$term_id = absint( ATCF_Admin::query_arg( 'term_id' ) );
		check_admin_referer( 'atcf_export_term_' . $term_id );

		$term = get_term( $term_id );
		if ( ! ( $term instanceof WP_Term ) || ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		ATCF_CSV::send_download(
			'atcf-' . $term->slug . '.csv',
			ATCF_CSV::TERM_COLUMNS,
			ATCF_Locations::get_for_term( $term_id, $term->taxonomy )
		);
	}

	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------
}
