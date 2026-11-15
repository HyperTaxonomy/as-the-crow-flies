<?php
/**
 * Global Locations admin page — shown under Terms menu.
 *
 * Displays all locations for a single taxonomy at a time, with a taxonomy
 * selector. Import CSV supports multiple taxonomies in one file.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Locations_Global {

	const PAGE_SLUG = 'atcf-locations-global';

	/**
	 * Hook the Term Locations screen and its export, import, template, geocode and delete handlers.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		// Priority 15 so we run after HT's admin_menu at priority 10.
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 15 );

		add_action( 'admin_post_atcf_export_all_csv', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_atcf_import_global_csv', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_atcf_download_global_template', array( __CLASS__, 'handle_template' ) );
		add_action( 'admin_post_atcf_geocode_now', array( __CLASS__, 'handle_geocode' ) );
	}

	// --------------------------------------------------------------------------
	// Menu registration
	// --------------------------------------------------------------------------

	/**
	 * Add the Term Locations screen, under the shared Terms menu when it exists.
	 *
	 * @since 1.0.0
	 */
	public static function add_menu(): void {
		// Reuse HyperTaxonomy's shared Terms top-level menu when present.
		$parent = ATCF_HT_Integration::terms_menu_slug();

		// No Terms menu found — create our own with the same appearance. The parent
		// capability is standardized across the suite (HT, TC, ATCF) at manage_options;
		// the Term Locations submenu keeps its own manage_term_locations cap, and WordPress
		// still surfaces the parent for any user who can reach an accessible submenu.
		if ( null === $parent ) {
			$parent = 'atcf-terms';
			add_menu_page(
				__( 'Terms', 'as-the-crow-flies' ),
				__( 'Terms', 'as-the-crow-flies' ),
				'manage_options',
				'atcf-terms',
				'__return_empty_string',
				'dashicons-tag',
				self::terms_menu_position()
			);
			remove_submenu_page( 'atcf-terms', 'atcf-terms' );
		}

		$hookname = add_submenu_page(
			$parent,
			__( 'Term Locations', 'as-the-crow-flies' ),
			__( 'Term Locations', 'as-the-crow-flies' ),
			ATCF_Activator::CAPABILITY,
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( "load-{$hookname}", array( 'ATCF_Location_UI', 'register_screen_options' ) );
	}

	/**
	 * Position of the Terms menu when As the Crow Flies adds it: below Posts when the
	 * Advanced setting asks for it, otherwise none, so WordPress adds it after the core WordPress menus.
	 *
	 * @since 1.0.0
	 * @return int|null Menu position, or null for the default place.
	 */
	private static function terms_menu_position(): ?int {
		$position = get_option( 'atcf_menu_below_posts', false ) ? 6 : null;

		/**
		 * Filters the position of the Terms admin menu when As the Crow Flies adds it.
		 *
		 * @since 1.0.0
		 * @param int|null $position Menu position (6 is directly below Posts), or null for the
		 *                           default place after the core WordPress menus.
		 */
		$position = apply_filters( 'atcf_admin_menu_position', $position );
		return is_numeric( $position ) ? (int) $position : null;
	}

	// --------------------------------------------------------------------------
	// Page render
	// --------------------------------------------------------------------------

	/**
	 * Render the Term Locations screen.
	 *
	 * @since 1.0.0
	 */
	public static function render(): void {
		// ── State ──────────────────────────────────────────────────────────────
		$per_page = 50;
		$page     = max( 1, absint( ATCF_Admin::query_arg( 'paged' ) ) );
		$orderby  = sanitize_key( ATCF_Admin::query_arg( 'orderby', 'id' ) );
		$order    = strtoupper( sanitize_key( ATCF_Admin::query_arg( 'order', 'asc' ) ) ) === 'DESC' ? 'DESC' : 'ASC';

		$filter_taxonomy       = sanitize_key( ATCF_Admin::query_arg( 'filter_taxonomy' ) );
		$filter_coords         = sanitize_key( ATCF_Admin::query_arg( 'filter_coords' ) );
		$filter_geocode_status = sanitize_key( ATCF_Admin::query_arg( 'filter_geocode_status' ) );
		$filter_locality       = ATCF_Admin::query_arg( 'filter_locality' );
		$filter_region         = ATCF_Admin::query_arg( 'filter_region' );
		$filter_postal_code    = ATCF_Admin::query_arg( 'filter_postal_code' );
		$filter_country        = strtoupper( ATCF_Admin::query_arg( 'filter_country' ) );

		$enabled_taxonomies = ATCF_Options::enabled_taxonomies();

		// Default to first enabled taxonomy only on initial page load (no explicit taxonomy selection).
		// When the user explicitly selects "All taxonomies", filter_taxonomy is '' but is present in GET.
		if ( '' === $filter_taxonomy && null === ATCF_Admin::query_arg( 'filter_taxonomy', null ) && ! empty( $enabled_taxonomies ) ) {
			$filter_taxonomy = $enabled_taxonomies[0];
		}
		// The screen lists and acts on every location of the selected taxonomy (or of all).
		if ( ! ATCF_Admin::can_manage_locations( $filter_taxonomy ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		// US-only detection for the currently filtered taxonomy.
		$countries_in_tax   = ATCF_Locations::distinct_values( 'country', $filter_taxonomy );
		$multiple_countries = count( $countries_in_tax ) > 1;
		$us_only            = ! $multiple_countries && ( empty( $countries_in_tax ) || 'US' === $countries_in_tax[0] );

		$statuses_in_view = ATCF_Locations::distinct_values( 'geocode_status', $filter_taxonomy );

		$query_args = array(
			'taxonomy'        => $filter_taxonomy,
			'country'         => $filter_country,
			'locality'        => $filter_locality,
			'region'          => $filter_region,
			'postal_code'     => $filter_postal_code,
			'has_coordinates' => '' !== $filter_coords ? ( 'yes' === $filter_coords ) : null,
			'orderby'         => $orderby,
			'order'           => $order,
			'per_page'        => $per_page,
			'page'            => $page,
		);

		$result = ATCF_Locations::get_all( $query_args );
		$rows   = $result['rows'];
		$total  = $result['total'];

		if ( ! empty( $rows ) ) {
			_prime_term_caches( array_unique( array_column( (array) $rows, 'term_id' ) ) );
		}

		// Other terms at each listed location's address, in one query for the page.
		$also_here = ATCF_Locations::terms_at_same_location( $rows );

		$pages = (int) ceil( $total / $per_page );

		$message = sanitize_key( ATCF_Admin::query_arg( 'atcf_msg' ) );
		$info    = ATCF_Admin::query_arg( 'atcf_info' );
		if ( 'error' === $message ) {
			// The import error text can be long (one line per bad row), so it is passed in a
			// short-lived per-user transient rather than in the redirect URL.
			$error_key = 'atcf_import_error_' . get_current_user_id();
			$info      = (string) get_transient( $error_key );
			delete_transient( $error_key );
		}

		$base_url = add_query_arg( array( 'page' => self::PAGE_SLUG ), admin_url( 'admin.php' ) );

		$template_url = add_query_arg( array(
			'action'   => 'atcf_download_global_template',
			'_wpnonce' => wp_create_nonce( 'atcf_global_template' ),
		), admin_url( 'admin-post.php' ) );

		$geocode_url = wp_nonce_url( admin_url( 'admin-post.php?action=atcf_geocode_now' ), 'atcf_geocode_now' );

		// Hidden columns (Screen Options).
		$hidden_cols = array_values( get_hidden_columns( get_current_screen() ) );
		$h           = static function ( string $col ) use ( &$hidden_cols ): string {
			return in_array( $col, $hidden_cols, true ) ? ' hidden' : '';
		};

		?>
		<div class="wrap atcf-locations-page atcf-global-locations-page">
			<h1><?php esc_html_e( 'Term Locations', 'as-the-crow-flies' ); ?></h1>
			<hr class="wp-header-end" />

			<?php self::render_message( $message, $info ); ?>
			<?php
			$non_us = absint( ATCF_Admin::query_arg( 'atcf_non_us' ) );
			if ( $non_us > 0 ) :
				ATCF_Admin::notice( esc_html( ATCF_CSV::non_us_without_coords_notice( $non_us ) ), 'warning' );
			endif;
			?>

			<div id="col-container" class="wp-clearfix">

				<!-- Left column: Import -->
				<div id="col-left">
					<div class="col-wrap">
						<div class="form-wrap">
							<h2><?php esc_html_e( 'Bulk Import CSV', 'as-the-crow-flies' ); ?></h2>
							<p class="description"><?php esc_html_e( 'The global CSV format includes taxonomy and term slug columns so a single file can contain locations for multiple taxonomies and terms.', 'as-the-crow-flies' ); ?></p>

							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
								<?php wp_nonce_field( 'atcf_import_global' ); ?>
								<input type="hidden" name="action" value="atcf_import_global_csv" />
								<?php ATCF_Location_UI::render_import_options( $template_url ); ?>
								<p class="submit">
									<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'as-the-crow-flies' ); ?></button>
								</p>
								<div class="atcf-upload-result" style="display:none;"></div>
							</form>
						</div>
					</div>
				</div><!-- #col-left -->

				<!-- Right column: Locations table -->
				<div id="col-right">
					<div class="col-wrap">

						<!-- Taxonomy selector + filters -->
						<form method="get" class="atcf-filters" style="margin-top:8px;">
							<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />

							<!-- Taxonomy selector (determines which table to show) -->
							<select name="filter_taxonomy" style="font-weight:600;">
								<option value=""><?php esc_html_e( 'All taxonomies', 'as-the-crow-flies' ); ?></option>
								<?php
								foreach ( $enabled_taxonomies as $slug ) :
									$tax_obj = get_taxonomy( $slug );
									$label   = $tax_obj ? $tax_obj->labels->name . ' (' . $slug . ')' : $slug;
									?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $filter_taxonomy, $slug ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>

							<?php
							ATCF_Location_UI::render_filter_controls( array(
								'countries' => $countries_in_tax,
								'statuses'  => $statuses_in_view,
								'us_only'   => $us_only,
								'values'    => array(
									'country'        => $filter_country,
									'locality'       => $filter_locality,
									'region'         => $filter_region,
									'postal_code'    => $filter_postal_code,
									'coords'         => $filter_coords,
									'geocode_status' => $filter_geocode_status,
								),
								'reset_url' => $base_url,
							) );
							?>
						</form>

						<?php ATCF_Location_UI::render_count( $total ); ?>

						<?php if ( $us_only ) : ?>
					<datalist id="atcf_us_states">
							<?php foreach ( ATCF_Location_UI::us_states() as $abbr => $name ) : ?>
							<option value="<?php echo esc_attr( $abbr ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</datalist>
					<?php endif; ?>
					<div class="tablenav top">
						<?php ATCF_Location_UI::render_bulk_actions( 'atcf-gl-bulk-form' ); ?>
						<?php if ( $pages > 1 ) : ?>
							<?php ATCF_Location_UI::render_pagination( $page, $pages, $total, 'atcf-gl-pager-top' ); ?>
						<?php endif; ?>
						<br class="clear" />
					</div>
					<?php if ( $pages > 1 ) : ?>
					<form id="atcf-gl-pager-top" method="get" action="" style="display:none;">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
						<?php
						foreach ( array( 'filter_taxonomy', 'filter_country', 'filter_locality', 'filter_region', 'filter_postal_code', 'filter_coords', 'filter_geocode_status', 'orderby', 'order' ) as $k ) :
							$v = ATCF_Admin::query_arg( $k );
							if ( '' !== $v ) :
								?>
								<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
								<?php
						endif;
endforeach;
						?>
					</form>
					<?php endif; ?>
					<table class="wp-list-table widefat fixed atcf-locations-table">
							<?php
							$header_args = array(
								'select_all_id'      => 'cb-gl-select-all',
								'show_term'          => true,
								'us_only'            => $us_only,
								'multiple_countries' => $multiple_countries,
								'orderby'            => $orderby,
								'order'              => $order,
								'hidden'             => $h,
							);
							$header_row  = ATCF_Location_UI::header_row( $header_args );
							$footer_row  = ATCF_Location_UI::header_row( $header_args, true );
							?>

							<thead><tr><?php echo wp_kses( $header_row, ATCF_Location_UI::kses_header_row() ); ?></tr></thead>
							<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr class="no-items">
									<td class="colspanchange" colspan="<?php echo esc_attr( 11 + ( $multiple_countries ? 1 : 0 ) ); ?>">
										<?php esc_html_e( 'No locations found.', 'as-the-crow-flies' ); ?>
									</td>
								</tr>
							<?php endif; ?>
							<?php $row_alt = 0; ?>
								<?php
								foreach ( $rows as $loc ) :
									$term      = get_term( $loc->term_id );
									$term_name = ( $term && ! is_wp_error( $term ) ) ? $term->name : '#' . $loc->term_id;
									$term_url  = admin_url( 'admin.php?page=atcf-locations&term_id=' . $loc->term_id );
									++$row_alt;
									?>
								<tr id="atcf-loc-<?php echo esc_attr( $loc->id ); ?>"<?php echo 1 === $row_alt % 2 ? ' class="alternate"' : ''; ?>>
									<th scope="row" class="check-column">
										<input type="checkbox" name="location_ids[]" value="<?php echo esc_attr( $loc->id ); ?>" form="atcf-gl-bulk-form" />
									</th>
									<td>
										<a href="<?php echo esc_url( $term_url ); ?>"><?php echo esc_html( $term_name ); ?></a>
										<?php if ( ! $filter_taxonomy ) : ?>
											<br><small class="atcf-taxonomy"><?php echo esc_html( $loc->taxonomy ); ?></small>
										<?php endif; ?>
									</td>
									<?php ATCF_Location_UI::render_location_cells( $loc, $multiple_countries, ATCF_Location_UI::delete_url( $loc->id ), $also_here[ (int) $loc->id ] ?? array() ); ?>
								</tr>
								<tr id="atcf-inline-<?php echo esc_attr( $loc->id ); ?>" class="atcf-inline-edit-row" style="display:none">
									<td colspan="<?php echo esc_attr( 11 + ( $multiple_countries ? 1 : 0 ) ); ?>" style="padding:8px 10px;background:#f9f9f9;border-top:1px solid #e0e0e0;">
										<?php
										ATCF_Location_UI::print_inline_edit_fieldset( $loc, (string) $loc->term_id, $loc->taxonomy, $us_only, $multiple_countries, $countries_in_tax );
										?>
									</td>
								</tr>
							<?php endforeach; ?>

							</tbody>
							<tfoot><tr><?php echo wp_kses( $footer_row, ATCF_Location_UI::kses_header_row() ); ?></tr></tfoot>
						</table>

						<!-- Bulk actions form -->
						<form id="atcf-gl-bulk-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'atcf_bulk_locations' ); ?>
							<input type="hidden" name="action" value="atcf_bulk_locations" />
						</form>

						<?php if ( $pages > 1 ) : ?>
						<div class="tablenav bottom">
							<?php ATCF_Location_UI::render_pagination( $page, $pages, $total, 'atcf-gl-pager' ); ?>
							<br class="clear" />
						</div>
						<form id="atcf-gl-pager" method="get" action="" style="display:none;">
							<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
							<?php
							foreach ( array( 'filter_taxonomy', 'filter_country', 'filter_locality', 'filter_region', 'filter_postal_code', 'filter_coords', 'filter_geocode_status', 'orderby', 'order' ) as $k ) :
								$v = ATCF_Admin::query_arg( $k );
								if ( '' !== $v ) :
									?>
									<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>" />
									<?php
							endif;
endforeach;
							?>
						</form>
						<?php endif; ?>

						<!-- Action buttons -->
						<?php
						$export_url = add_query_arg( array(
							'action'          => 'atcf_export_all_csv',
							'filter_taxonomy' => $filter_taxonomy,
							'_wpnonce'        => wp_create_nonce( 'atcf_export_all' ),
						), admin_url( 'admin-post.php' ) );
						?>
						<div style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
							<a href="<?php echo esc_url( $geocode_url ); ?>" class="button">
								<?php esc_html_e( 'Geocode all', 'as-the-crow-flies' ); ?>
							</a>
							<button type="button"
								class="button atcf-gl-clear-all-coords"
								data-taxonomy="<?php echo esc_attr( $filter_taxonomy ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'atcf_admin' ) ); ?>">
								<?php esc_html_e( 'Clear all coords', 'as-the-crow-flies' ); ?>
							</button>
							<button type="button"
								class="button atcf-gl-delete-all"
								data-taxonomy="<?php echo esc_attr( $filter_taxonomy ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce( 'atcf_admin' ) ); ?>">
								<?php esc_html_e( 'Delete all locations', 'as-the-crow-flies' ); ?>
							</button>
							<a href="<?php echo esc_url( $export_url ); ?>" class="button">
								<?php esc_html_e( '↓ Export CSV', 'as-the-crow-flies' ); ?>
							</a>
							<span class="atcf-gl-action-status" style="color:#444;font-size:13px;"></span>
						</div>

					<?php ATCF_Location_UI::render_geocode_info(); ?>

					</div>
				</div><!-- #col-right -->

			</div><!-- #col-container -->
		</div>
		<?php
	}

	// --------------------------------------------------------------------------
	// Handlers
	// --------------------------------------------------------------------------

	/**
	 * Download all locations, or one taxonomy's, as CSV.
	 *
	 * @since 1.0.0
	 */
	public static function handle_export(): void {
		check_admin_referer( 'atcf_export_all' );
		$filter_taxonomy = sanitize_key( ATCF_Admin::query_arg( 'filter_taxonomy' ) );
		if ( ! ATCF_Admin::can_manage_locations( $filter_taxonomy ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		ATCF_CSV::send_download( 'atcf-locations-' . gmdate( 'Y-m-d' ) . '.csv', ATCF_CSV::GLOBAL_COLUMNS, self::export_rows( $filter_taxonomy ) );
	}

	/**
	 * All locations, or one taxonomy's, 500 rows at a time, each with its term's slug.
	 *
	 * @since 1.0.0
	 * @param string $taxonomy Taxonomy, or '' for all.
	 * @return Generator Location row objects.
	 */
	private static function export_rows( string $taxonomy ): Generator {
		$page = 1;
		do {
			$result = ATCF_Locations::get_all( array(
				'taxonomy' => $taxonomy,
				'per_page' => 500,
				'page'     => $page,
			) );
			if ( ! empty( $result['rows'] ) ) {
				_prime_term_caches( array_unique( array_column( (array) $result['rows'], 'term_id' ) ) );
			}
			foreach ( $result['rows'] as $loc ) {
				$term           = get_term( $loc->term_id );
				$loc->term_slug = ( $term && ! is_wp_error( $term ) ) ? $term->slug : '';
				yield $loc;
			}
			++$page;
			$row_count = count( $result['rows'] );
		} while ( 500 === $row_count );
	}

	/**
	 * Import locations from an uploaded CSV file.
	 *
	 * @since 1.0.0
	 */
	public static function handle_import(): void {
		check_admin_referer( 'atcf_import_global' );
		// Rows can name any enabled taxonomy; import_global() also checks each row's term.
		if ( ! ATCF_Admin::can_manage_locations() ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$csv_path = ATCF_Upload::get_path( 'atcf_csv', array( 'csv' ) );
		if ( '' === $csv_path ) {
			wp_die( esc_html__( 'Invalid file upload.', 'as-the-crow-flies' ) );
		}
		$upload_mode = sanitize_key( $_POST['upload_mode'] ?? 'update' );
		$conflicts   = ATCF_CSV::conflict_criteria( wp_unslash( $_POST ) );
		update_option( 'atcf_conflict_address', $conflicts['address'] );
		update_option( 'atcf_conflict_label', $conflicts['label'] );
		update_option( 'atcf_conflict_coords', $conflicts['coords'] );
		$result = ATCF_CSV::import_global( $csv_path, $upload_mode, $conflicts );
		$args   = array(
			'page'     => self::PAGE_SLUG,
			'atcf_msg' => is_wp_error( $result ) ? 'error' : 'imported',
		);
		if ( is_wp_error( $result ) ) {
			set_transient( 'atcf_import_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
		} else {
			$args['atcf_info'] = implode( ':', array_values( $result ) );

			$non_us = ATCF_Locations::count_non_us_without_coords();
			if ( $non_us > 0 ) {
				$args['atcf_non_us'] = $non_us;
			}
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Download a blank CSV template.
	 *
	 * @since 1.0.0
	 */
	public static function handle_template(): void {
		check_admin_referer( 'atcf_global_template' );
		if ( ! current_user_can( ATCF_Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		ATCF_CSV::send_download( 'atcf-global-template.csv', ATCF_CSV::GLOBAL_COLUMNS );
	}

	/**
	 * Geocode pending locations now.
	 *
	 * @since 1.0.0
	 */
	public static function handle_geocode(): void {
		check_admin_referer( 'atcf_geocode_now' );
		// Retries and sends every pending location, across taxonomies.
		if ( ! ATCF_Admin::can_manage_locations() ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$result = ATCF_Geocoder::retry_and_run();
		wp_safe_redirect( add_query_arg( array(
			'page'      => self::PAGE_SLUG,
			'atcf_msg'  => 'geocoded',
			'atcf_info' => $result['requeued'] . ':' . $result['processed'],
		), admin_url( 'admin.php' ) ) );
		exit;
	}

	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------

	/**
	 * Return the parent menu slug (htax-terms if HyperTaxonomy is active, atcf-terms otherwise).
	 * Safe to call after admin_menu has fired.
	 *
	 * @since 1.0.0
	 */
	public static function get_parent_slug(): string {
		return ATCF_HT_Integration::terms_menu_slug() ?? 'atcf-terms';
	}

	/**
	 * Show the notice a redirect asked for with atcf_msg: import and geocoding results,
	 * a deleted location, or an error.
	 *
	 * @since 1.0.0
	 * @param string $msg  Message key.
	 * @param string $info Counts for the message, or the error text.
	 */
	private static function render_message( string $msg, string $info ): void {
		if ( '' === $msg ) {
			return;
		}
		$geo_count     = (int) ( explode( ':', $info )[1] ?? 0 );
		$import_parts  = array_map( 'intval', explode( ':', $info ) );
		$import_errors = $import_parts[3] ?? 0;
		$map           = array(
			'imported' => ATCF_CSV::import_summary( array(
				'inserted'        => $import_parts[0] ?? 0,
				'updated'         => $import_parts[1] ?? 0,
				'skipped'         => $import_parts[2] ?? 0,
				'errors'          => $import_errors,
				'unknown_skipped' => $import_parts[4] ?? 0,
			) ),
			/* translators: %s: number of locations processed */
			'geocoded' => sprintf( _n( 'Geocoding complete: %s location processed.', 'Geocoding complete: %s locations processed.', $geo_count, 'as-the-crow-flies' ), number_format_i18n( $geo_count ) ),
			'deleted'  => __( 'Location deleted.', 'as-the-crow-flies' ),
		);
		if ( 'error' === $msg ) {
			ATCF_Admin::notice( esc_html( $info ), 'error' );
		} elseif ( isset( $map[ $msg ] ) ) {
			// A successful import that still had per-row validation failures is a
			// warning, not a plain success, so the admin notices something needs attention.
			$type = ( 'imported' === $msg && $import_errors > 0 ) ? 'warning' : 'success';
			ATCF_Admin::notice( $map[ $msg ], $type );
		}
	}
}
