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
		add_action( 'admin_post_atcf_delete_location', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_atcf_download_term_template', array( __CLASS__, 'handle_template_download' ) );
		add_action( 'admin_post_atcf_export_term_csv', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_atcf_bulk_locations', array( __CLASS__, 'handle_bulk' ) );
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
			'manage_categories',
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
		self::register_screen_options();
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
		if ( ! current_user_can( 'manage_categories' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$term_id = absint( $_GET['term_id'] ?? 0 );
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
		$orderby = sanitize_key( $_GET['orderby'] ?? 'id' );
		$order   = strtoupper( sanitize_key( $_GET['order'] ?? 'asc' ) ) === 'DESC' ? 'DESC' : 'ASC';

		// Pagination.
		$per_page = 25;
		$page     = max( 1, absint( $_GET['paged'] ?? 1 ) );

		// Filters.
		$filter_country        = strtoupper( sanitize_text_field( wp_unslash( $_GET['filter_country'] ?? '' ) ) );
		$filter_coords         = sanitize_key( wp_unslash( $_GET['filter_coords'] ?? '' ) );
		$filter_geocode_status = sanitize_key( $_GET['filter_geocode_status'] ?? '' );
		$query_args            = array(
			'term_id'         => $term_id,
			'taxonomy'        => $taxonomy,
			'country'         => $filter_country,
			'locality'        => sanitize_text_field( wp_unslash( $_GET['filter_locality'] ?? '' ) ),
			'region'          => sanitize_text_field( wp_unslash( $_GET['filter_region'] ?? '' ) ),
			'postal_code'     => sanitize_text_field( wp_unslash( $_GET['filter_postal_code'] ?? '' ) ),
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

		// Distinct countries and geocode statuses across ALL locations for this term.
		$term_countries     = ATCF_Locations::distinct_values( 'country', $taxonomy, $term_id );
		$term_statuses      = ATCF_Locations::distinct_values( 'geocode_status', $taxonomy, $term_id );
		$multiple_countries = count( $term_countries ) > 1;
		$us_only            = ! $multiple_countries && ( empty( $term_countries ) || $term_countries[0] === 'US' );

		// Hidden columns (Screen Options).
		$hidden_cols = array_values( get_hidden_columns( get_current_screen() ) );
		$h           = static function ( string $col ) use ( &$hidden_cols ): string {
			return in_array( $col, $hidden_cols, true ) ? ' hidden' : '';
		};

		// Success/error messages.
		$message = sanitize_key( $_GET['atcf_msg'] ?? '' );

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
				<?php esc_html_e( 'All Locations', 'as-the-crow-flies' ); ?> →
			</a>
			<hr class="wp-header-end" />

			<?php if ( 'saved' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Location saved.', 'as-the-crow-flies' ); ?></p></div>
			<?php elseif ( 'deleted' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Location deleted.', 'as-the-crow-flies' ); ?></p></div>
			<?php elseif ( 'error' === $message ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['atcf_err'] ?? '' ) ) ); ?></p></div>
			<?php endif; ?>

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
								<?php if ( $multiple_countries ) : ?>
								<select name="filter_country">
									<option value=""><?php esc_html_e( 'All countries', 'as-the-crow-flies' ); ?></option>
									<?php foreach ( $term_countries as $code ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $filter_country, $code ); ?>><?php echo esc_html( $code ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php endif; ?>
								<input type="text" name="filter_locality"    class="atcf-filter-input atcf-filter-locality" data-atcf-filter-col="locality" value="<?php echo esc_attr( $query_args['locality'] ); ?>"    placeholder="<?php echo esc_attr( $us_only ? __( 'City', 'as-the-crow-flies' ) : __( 'Locality', 'as-the-crow-flies' ) ); ?>" />
								<input type="text" name="filter_region"      class="atcf-filter-input atcf-filter-region"   data-atcf-filter-col="region"   value="<?php echo esc_attr( $query_args['region'] ); ?>"      placeholder="<?php echo esc_attr( $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ) ); ?>" />
								<input type="text" name="filter_postal_code" class="atcf-filter-input atcf-filter-postal"   data-atcf-filter-col="postal_code"   value="<?php echo esc_attr( $query_args['postal_code'] ); ?>" placeholder="<?php echo esc_attr( $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal', 'as-the-crow-flies' ) ); ?>" />
								<select name="filter_coords" data-atcf-filter-col="coords">
									<option value=""><?php esc_html_e( 'Coordinates', 'as-the-crow-flies' ); ?></option>
									<option value="yes" <?php selected( $filter_coords, 'yes' ); ?>><?php esc_html_e( 'Has coords', 'as-the-crow-flies' ); ?></option>
									<option value="no" <?php selected( $filter_coords, 'no' ); ?>><?php esc_html_e( 'No coords', 'as-the-crow-flies' ); ?></option>
								</select>
								<?php if ( ! empty( $term_statuses ) ) : ?>
									<select name="filter_geocode_status">
										<option value=""><?php esc_html_e( 'Status', 'as-the-crow-flies' ); ?></option>
										<?php
										foreach ( $term_statuses as $s ) :
											$key   = null === $s ? 'user_provided' : $s;
											$label = ATCF_Location_UI::geocode_status_label( $s );
											?>
											<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filter_geocode_status, $key ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
								<button type="submit" class="button"><?php esc_html_e( 'Filter', 'as-the-crow-flies' ); ?></button>
								<a href="<?php echo esc_url( $base_url ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'as-the-crow-flies' ); ?></a>
							</div>
						</form>

						<?php if ( $total > 0 ) : ?>
							<p class="atcf-count" style="margin:6px 0;">
								<?php
								/* translators: %d: total number of locations */
								printf( esc_html( _n( '%d location', '%d locations', $total, 'as-the-crow-flies' ) ), (int) $total );
								?>
							</p>
						<?php endif; ?>

						<?php
						$bulk_action_url = add_query_arg( array(
							'paged'   => $page,
							'orderby' => $orderby,
							'order'   => strtolower( $order ),
						), $base_url );
						?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="atcf-locations-form">
							<?php wp_nonce_field( 'atcf_bulk_locations_' . $term_id, 'atcf_bulk_nonce' ); ?>
							<input type="hidden" name="action" value="atcf_bulk_locations" />
							<input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>" />
							<input type="hidden" name="redirect_url" value="<?php echo esc_url( $bulk_action_url ); ?>" />

							<!-- Top tablenav: Bulk Actions -->
							<div class="tablenav top">
								<div class="alignleft actions bulkactions">
									<select name="bulk_action">
										<option value="-1"><?php esc_html_e( 'Bulk actions', 'as-the-crow-flies' ); ?></option>
										<option value="geocode"><?php esc_html_e( 'Geocode', 'as-the-crow-flies' ); ?></option>
										<option value="clear_coords"><?php esc_html_e( 'Clear coords', 'as-the-crow-flies' ); ?></option>
										<option value="delete"><?php esc_html_e( 'Delete', 'as-the-crow-flies' ); ?></option>
									</select>
									<input type="submit" id="atcf-doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'as-the-crow-flies' ); ?>"
											onclick="if(this.closest('.bulkactions').querySelector('select').value==='-1'){return false;}" />
								</div>
								<?php if ( $pages > 1 ) : ?>
									<?php ATCF_Location_UI::render_pagination( $page, $pages, $total, 'atcf-pagination-form-top' ); ?>
								<?php endif; ?>
								<br class="clear" />
							</div>

							<?php
							// Capture the header row once; used in both <thead> and <tfoot>.
							ob_start();
							?>
								<td class="manage-column column-cb check-column">
									<input id="cb-select-all-1" type="checkbox" />
								</td>
								<?php echo wp_kses( ATCF_Location_UI::sortable_th( __( 'Label', 'as-the-crow-flies' ), 'label', $orderby, $order, $h('label') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<th class="column-address<?php echo esc_attr( $h( 'address' ) ); ?>"><?php esc_html_e( 'Address', 'as-the-crow-flies' ); ?></th>
								<?php echo wp_kses( ATCF_Location_UI::sortable_th( $us_only ? __( 'City', 'as-the-crow-flies' ) : __( 'Locality', 'as-the-crow-flies' ), 'locality', $orderby, $order, $h('locality') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<?php echo wp_kses( ATCF_Location_UI::sortable_th( $us_only ? __( 'State', 'as-the-crow-flies' ) : __( 'Region', 'as-the-crow-flies' ), 'region', $orderby, $order, $h('region') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<?php echo wp_kses( ATCF_Location_UI::sortable_th( $us_only ? __( 'Zip', 'as-the-crow-flies' ) : __( 'Postal', 'as-the-crow-flies' ), 'postal_code', $orderby, $order, $h('postal_code') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<?php if ( $multiple_countries ) : ?>
									<?php echo wp_kses( ATCF_Location_UI::sortable_th( __( 'Country', 'as-the-crow-flies' ), 'country', $orderby, $order, $h('country') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<?php endif; ?>
								<th class="column-coords<?php echo esc_attr( $h( 'coords' ) ); ?>"><?php esc_html_e( 'Coords', 'as-the-crow-flies' ); ?></th>
								<?php echo wp_kses( ATCF_Location_UI::sortable_th( __( 'Status', 'as-the-crow-flies' ), 'geocode_status', $orderby, $order, $h('geocode_status') !== '' ), ATCF_Location_UI::kses_th() ); ?>
								<th class="column-actions<?php echo esc_attr( $h( 'actions' ) ); ?>"><?php esc_html_e( 'Actions', 'as-the-crow-flies' ); ?></th>
							<?php $header_row = ob_get_clean(); ?>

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
										<?php ATCF_Location_UI::render_location_cells( $loc, $multiple_countries, self::delete_url( $loc->id, $term_id ) ); ?>
									</tr>
									<tr id="atcf-inline-<?php echo esc_attr( $loc->id ); ?>" class="atcf-inline-edit-row" style="display:none">
										<td colspan="<?php echo esc_attr( 9 + ( $multiple_countries ? 1 : 0 ) ); ?>" style="padding:8px 10px;background:#f9f9f9;border-top:1px solid #e0e0e0;">
											<?php
											ATCF_Location_UI::print_inline_edit_fieldset( $loc, (string) $term_id, $taxonomy, $us_only, $multiple_countries, $term_countries );
											?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
								<tfoot><tr><?php echo wp_kses( $header_row, ATCF_Location_UI::kses_header_row() ); ?></tr></tfoot>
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
								$val = sanitize_text_field( wp_unslash( $_GET[ $key ] ?? '' ) );
								if ( '' !== $val ) :
									?>
									<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $val ); ?>" />
								<?php endif; ?>
							<?php endforeach; ?>
						</form>
						<form id="atcf-pagination-form-top" method="get" action="" style="display:none;">
							<?php
							foreach ( array( 'page', 'term_id', 'orderby', 'order', 'filter_country', 'filter_locality', 'filter_region', 'filter_postal_code', 'filter_coords', 'filter_geocode_status' ) as $key ) :
								$val = sanitize_text_field( wp_unslash( $_GET[ $key ] ?? '' ) );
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
	 * Apply a bulk action to a term's selected locations.
	 *
	 * @since 1.0.0
	 */
	public static function handle_bulk(): void {
		$term_id = absint( $_POST['term_id'] ?? 0 );
		check_admin_referer( 'atcf_bulk_locations_' . $term_id, 'atcf_bulk_nonce' );

		if ( ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$action       = sanitize_key( $_POST['bulk_action'] ?? '-1' );
		$location_ids = array_map( 'absint', (array) ( $_POST['location_ids'] ?? array() ) );
		$location_ids = array_values( array_filter(
			$location_ids,
			static function ( int $id ) use ( $term_id ): bool {
				$loc = ATCF_Locations::get( $id );
				return null !== $loc && (int) $loc->term_id === $term_id;
			}
		) );
		$redirect     = esc_url_raw( wp_unslash( $_POST['redirect_url'] ?? admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id ) ) );

		if ( 'delete' === $action && ! empty( $location_ids ) ) {
			foreach ( $location_ids as $id ) {
				ATCF_Locations::delete( $id );
			}
		} elseif ( 'geocode' === $action && ! empty( $location_ids ) ) {
			ATCF_Geocoder::run_for_ids( $location_ids );
		} elseif ( 'clear_coords' === $action && ! empty( $location_ids ) ) {
			ATCF_Locations::bulk_clear_coords( $location_ids );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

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
		$result = ATCF_Locations::insert( ATCF_Location_UI::posted_location( $term_id, $term->taxonomy ) );

		$redirect = admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( add_query_arg( array(
				'atcf_msg' => 'error',
				'atcf_err' => rawurlencode( $result->get_error_message() ),
			), $redirect ) );
		} else {
			wp_safe_redirect( add_query_arg( 'atcf_msg', 'saved', $redirect ) );
		}
		exit;
	}

	/**
	 * Delete a location from a term's locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function handle_delete(): void {
		$term_id     = absint( $_GET['term_id'] ?? 0 );
		$location_id = absint( $_GET['location_id'] ?? 0 );
		check_admin_referer( 'atcf_delete_location_' . $location_id );

		if ( ! ATCF_Admin::can_edit_term( $term_id ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$existing = ATCF_Locations::get( $location_id );
		if ( ! $existing || (int) $existing->term_id !== $term_id ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		ATCF_Locations::delete( $location_id );

		wp_safe_redirect( add_query_arg( 'atcf_msg', 'deleted', admin_url( 'admin.php?page=atcf-locations&term_id=' . $term_id ) ) );
		exit;
	}

	/**
	 * Download a CSV template for a term.
	 *
	 * @since 1.0.0
	 */
	public static function handle_template_download(): void {
		$term_id = absint( $_GET['term_id'] ?? 0 );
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
		$term_id  = absint( $_GET['term_id'] ?? 0 );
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

	/**
	 * Nonced URL that deletes a location from a term's Locations screen.
	 *
	 * @since 1.0.0
	 * @param int $location_id Location ID.
	 * @param int $term_id     Term ID.
	 * @return string
	 */
	private static function delete_url( int $location_id, int $term_id ): string {
		return wp_nonce_url(
			add_query_arg( array(
				'action'      => 'atcf_delete_location',
				'location_id' => $location_id,
				'term_id'     => $term_id,
			), admin_url( 'admin-post.php' ) ),
			'atcf_delete_location_' . $location_id
		);
	}

	/**
	 * Column definitions shared by the per-term and global All Locations pages.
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
