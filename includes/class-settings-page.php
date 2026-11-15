<?php
/**
 * Plugin settings page — three tabs: General, Postal Codes, Advanced.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ATCF_Settings_Page {

	/**
	 * Hook the settings page and its form handlers.
	 *
	 * @since 1.0.0
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_atcf_reimport_us', array( __CLASS__, 'handle_reimport_us' ) );
		add_action( 'admin_post_atcf_download_census', array( __CLASS__, 'handle_download_census' ) );
		add_action( 'admin_post_atcf_upload_zcta', array( __CLASS__, 'handle_upload_zcta' ) );
		add_action( 'admin_post_atcf_upload_geonames', array( __CLASS__, 'handle_upload_geonames' ) );
		add_action( 'admin_post_atcf_delete_country', array( __CLASS__, 'handle_delete_country' ) );
		add_action( 'admin_post_atcf_toggle_country', array( __CLASS__, 'handle_toggle_country' ) );
		add_action( 'admin_post_atcf_toggle_us', array( __CLASS__, 'handle_toggle_us' ) );
		// Note: atcf_geocode_now, export_all_csv, import_global_csv, download_global_template
		// are handled by ATCF_Locations_Global::register().
	}

	/**
	 * Add Settings → As the Crow Flies.
	 *
	 * @since 1.0.0
	 */
	public static function add_menu(): void {
		add_options_page(
			__( 'As the Crow Flies', 'as-the-crow-flies' ),
			__( 'As the Crow Flies', 'as-the-crow-flies' ),
			'manage_options',
			'as-the-crow-flies',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Sanitize a setting that takes one of a fixed set of values.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $value   Submitted value.
	 * @param string[] $choices Allowed values.
	 * @param string   $default_value Value used when the submitted one isn't allowed.
	 * @return string
	 */
	public static function sanitize_choice( $value, array $choices, string $default_value ): string {
		$value = sanitize_key( (string) $value );
		return in_array( $value, $choices, true ) ? $value : $default_value;
	}

	/**
	 * The taxonomies offered under Enabled Taxonomies after the built-in Location taxonomy
	 * (which is listed first, registered or not): public ones with an admin UI that are
	 * registered for at least one post type, since locations serve to find content.
	 * Tags first, then Categories, then the others by name.
	 *
	 * @since 1.0.0
	 * @return WP_Taxonomy[] Keyed by taxonomy name.
	 */
	public static function selectable_taxonomies(): array {
		$taxonomies = get_taxonomies( array(
			'public'  => true,
			'show_ui' => true,
		), 'objects' );
		unset( $taxonomies[ ATCF_LOCATION_TAXONOMY ] );
		$taxonomies = array_filter( $taxonomies, static fn( WP_Taxonomy $tax ): bool => ! empty( $tax->object_type ) );

		$first = array();
		foreach ( array( 'post_tag', 'category' ) as $name ) {
			if ( isset( $taxonomies[ $name ] ) ) {
				$first[ $name ] = $taxonomies[ $name ];
				unset( $taxonomies[ $name ] );
			}
		}
		uasort( $taxonomies, static fn( WP_Taxonomy $a, WP_Taxonomy $b ): int => strnatcasecmp( $a->labels->name, $b->labels->name ) );
		return array_merge( $first, $taxonomies );
	}

	/**
	 * The post types offered for the Location taxonomy: public ones, except media.
	 *
	 * @since 1.0.0
	 * @return WP_Post_Type[] Keyed by post type name.
	 */
	public static function selectable_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );
		return $post_types;
	}

	/**
	 * Sanitize the enabled taxonomies setting: names of selectable taxonomies only.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize_taxonomy_list( $value ): array {
		$value   = is_array( $value ) ? array_map( 'sanitize_key', array_map( 'strval', $value ) ) : array();
		$allowed = array_merge( array( ATCF_LOCATION_TAXONOMY ), array_keys( self::selectable_taxonomies() ) );
		return array_values( array_unique( array_intersect( $value, $allowed ) ) );
	}

	/**
	 * Sanitize the Location taxonomy's post types: names of selectable post types only.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Submitted value.
	 * @return string[]
	 */
	public static function sanitize_post_type_list( $value ): array {
		$value = is_array( $value ) ? array_map( 'sanitize_key', array_map( 'strval', $value ) ) : array();
		return array_values( array_unique( array_intersect( $value, array_keys( self::selectable_post_types() ) ) ) );
	}

	/**
	 * Sanitize the fallback location: "lat, lng" text → { lat, lng }, or empty.
	 *
	 * @since 1.0.0
	 * @param mixed $value Submitted value.
	 * @return array
	 */
	public static function sanitize_fallback_location( $value ): array {
		if ( is_array( $value ) ) {
			if ( ! isset( $value['lat'], $value['lng'] ) || ! is_numeric( $value['lat'] ) || ! is_numeric( $value['lng'] )
				|| ! ATCF_Distance::is_valid_coordinate( (float) $value['lat'], (float) $value['lng'] ) ) {
				return array();
			}
			return array(
				'lat' => (float) $value['lat'],
				'lng' => (float) $value['lng'],
			);
		}
		$parts = array_map( 'trim', explode( ',', (string) $value ) );
		if ( 2 !== count( $parts ) || ! is_numeric( $parts[0] ) || ! is_numeric( $parts[1] )
			|| abs( (float) $parts[0] ) > 90 || abs( (float) $parts[1] ) > 180 ) {
			if ( '' !== trim( (string) $value ) ) {
				add_settings_error( 'atcf_fallback_location', 'atcf_fallback_location', __( 'Fallback location must be "latitude, longitude" (e.g. 40.7128, -74.0060).', 'as-the-crow-flies' ) );
				// Keep the saved location rather than clearing it over a typo.
				return (array) get_option( 'atcf_fallback_location', array() );
			}
			return array();
		}
		return array(
			'lat' => (float) $parts[0],
			'lng' => (float) $parts[1],
		);
	}

	/**
	 * Register the options saved by each settings tab.
	 *
	 * @since 1.0.0
	 */
	public static function register_settings(): void {
		// General tab — only these options are processed when the General tab is saved.
		register_setting( 'atcf_settings_general', 'atcf_enabled_taxonomies', array(
			'type' => 'array',
			'default' => array( ATCF_LOCATION_TAXONOMY ),
			'sanitize_callback' => array( __CLASS__, 'sanitize_taxonomy_list' ),
		) );
		register_setting( 'atcf_settings_general', ATCF_Location_Taxonomy::POST_TYPES_OPTION, array(
			'type' => 'array',
			'default' => ATCF_Location_Taxonomy::DEFAULT_POST_TYPES,
			'sanitize_callback' => array( __CLASS__, 'sanitize_post_type_list' ),
		) );
		register_setting( 'atcf_settings_general', 'atcf_distance_units', array(
			'type' => 'string',
			'default' => 'miles',
			'sanitize_callback' => static fn( $val ) => self::sanitize_choice( $val, array( 'miles', 'km' ), 'miles' ),
		) );
		register_setting( 'atcf_settings_general', 'atcf_location_match_radius', array(
			'type' => 'number',
			'default' => 82.0,
			'sanitize_callback' => static function ( $val ) {
						$val = (float) $val;
						return $val >= 0.0 ? $val : 0.0;
			},
		) );
		register_setting( 'atcf_settings_general', 'atcf_location_match_mode', array(
			'type' => 'string',
			'default' => 'either',
			'sanitize_callback' => static fn( $val ) => self::sanitize_choice( $val, array( 'address', 'coords', 'either', 'both' ), 'either' ),
		) );
		register_setting( 'atcf_settings_general', 'atcf_match_require_label_address', array(
			'type' => 'boolean',
			'default' => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );
		register_setting( 'atcf_settings_general', 'atcf_match_require_label_coords', array(
			'type' => 'boolean',
			'default' => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );

		// Advanced tab — only these options are processed when the Advanced tab is saved.
		// atcf_conflict_address/label/coords are import-form preferences; keep them outside
		// any settings group so options.php never forces them to false.
		register_setting( 'atcf_settings_advanced', 'atcf_directions_provider', array(
			'type' => 'string',
			'default' => 'google',
			'sanitize_callback' => static fn( $val ) => self::sanitize_choice( $val, array( 'google', 'apple', 'waze', 'osm', 'geo' ), 'google' ),
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_ip_geo_enabled', array(
			'type' => 'boolean',
			'default' => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_ip_geo_provider', array(
			'type' => 'string',
			'default' => 'freeipapi',
			'sanitize_callback' => static fn( $val ) => self::sanitize_choice( $val, array( 'freeipapi', 'ipapi', 'ipwho' ), 'freeipapi' ),
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_fallback_location', array(
			'type' => 'array',
			'default' => array(),
			'sanitize_callback' => array( __CLASS__, 'sanitize_fallback_location' ),
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_ip_geo_ttl', array(
			'type' => 'integer',
			'default' => 86400,
			'sanitize_callback' => static function ( $val ) {
							$val = (int) $val;
							return $val >= 60 ? $val : 86400;
			},
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_share_locations', array(
			'type' => 'boolean',
			'default' => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_menu_below_posts', array(
			'type' => 'boolean',
			'default' => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );
		register_setting( 'atcf_settings_advanced', 'atcf_delete_on_uninstall', array(
			'type' => 'boolean',
			'default' => false,
			'sanitize_callback' => 'rest_sanitize_boolean',
		) );
	}

	// --------------------------------------------------------------------------
	// Page render
	// --------------------------------------------------------------------------

	/**
	 * Render the settings page and its tabs.
	 *
	 * @since 1.0.0
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}

		$active_tab = sanitize_key( ATCF_Admin::query_arg( 'tab', 'general' ) );
		$message    = sanitize_key( ATCF_Admin::query_arg( 'atcf_msg' ) );
		$tabs       = array(
			'general'      => __( 'General', 'as-the-crow-flies' ),
			'postal-codes' => __( 'Postal Codes', 'as-the-crow-flies' ),
			'advanced'     => __( 'Advanced', 'as-the-crow-flies' ),
		);

		?>
		<div class="wrap atcf-settings-page">
			<h1><?php esc_html_e( 'As the Crow Flies', 'as-the-crow-flies' ); ?></h1>

			<?php self::render_message( $message, ATCF_Admin::query_arg( 'atcf_info' ) ); ?>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $slug, remove_query_arg( array( 'atcf_msg', 'atcf_info' ) ) ) ); ?>"
						class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="tab-content">
				<?php
				switch ( $active_tab ) {
					case 'advanced':
						self::render_tab_advanced();
						break;
					case 'postal-codes':
						self::render_tab_postal_codes();
						break;
					default:
						self::render_tab_general();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}


	// --------------------------------------------------------------------------
	// General tab
	// --------------------------------------------------------------------------

	/**
	 * Render the General tab: enabled taxonomies, units and location matching.
	 *
	 * @since 1.0.0
	 */
	private static function render_tab_general(): void {
		$enabled_taxonomies = ATCF_Options::enabled_taxonomies();
		$distance_units     = (string) get_option( 'atcf_distance_units', 'miles' );
		if ( ! in_array( $distance_units, array( 'miles', 'km' ), true ) ) {
			$distance_units = 'miles';
		}
		$location_match_radius = (float) get_option( 'atcf_location_match_radius', 82.0 );
		$radius_unit_label     = 'km' === $distance_units
			? __( 'meters', 'as-the-crow-flies' )
			: __( 'feet', 'as-the-crow-flies' );
		$location_match_mode   = (string) get_option( 'atcf_location_match_mode', 'either' );
		if ( ! in_array( $location_match_mode, array( 'address', 'coords', 'either', 'both' ), true ) ) {
			$location_match_mode = 'either';
		}
		$require_label_address = (bool) get_option( 'atcf_match_require_label_address', false );
		$require_label_coords  = (bool) get_option( 'atcf_match_require_label_coords', false );

		$taxonomies          = self::selectable_taxonomies();
		$location_enabled    = in_array( ATCF_LOCATION_TAXONOMY, $enabled_taxonomies, true );
		$location_post_types = (array) get_option( ATCF_Location_Taxonomy::POST_TYPES_OPTION, ATCF_Location_Taxonomy::DEFAULT_POST_TYPES );
		?>
		<form method="post" action="options.php" data-atcf-unsaved-guard>
			<?php settings_fields( 'atcf_settings_general' ); ?>

			<h2><?php esc_html_e( 'Enabled Taxonomies', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Taxonomies', 'as-the-crow-flies' ); ?></th>
					<td>
						<fieldset>
							<label class="atcf-location-taxonomy-toggle" style="display:block; margin-bottom:4px;">
								<input type="checkbox"
										name="atcf_enabled_taxonomies[]"
										value="<?php echo esc_attr( ATCF_LOCATION_TAXONOMY ); ?>"
										<?php checked( $location_enabled ); ?> />
								<?php echo esc_html( ATCF_Location_Taxonomy::labels()['name'] ); ?>
								<small class="atcf-taxonomy-slug">(<?php echo esc_html( ATCF_LOCATION_TAXONOMY ); ?>)</small>
								&mdash;
								<?php
								/* translators: %s: URL base of Location archives, such as /location/ */
								printf( esc_html__( 'built in, archives at %s…', 'as-the-crow-flies' ), '<code>' . esc_html( ATCF_Location_Taxonomy::archive_base() ) . '</code>' );
								?>
							</label>
							<div class="atcf-location-post-types">
								<?php esc_html_e( 'Used for:', 'as-the-crow-flies' ); ?>
								<?php foreach ( self::selectable_post_types() as $pt_slug => $pt_obj ) : ?>
									<label>
										<input type="checkbox"
												name="<?php echo esc_attr( ATCF_Location_Taxonomy::POST_TYPES_OPTION ); ?>[]"
												value="<?php echo esc_attr( $pt_slug ); ?>"
												<?php checked( in_array( $pt_slug, $location_post_types, true ) ); ?> />
										<?php echo esc_html( $pt_obj->labels->name ); ?>
									</label>
								<?php endforeach; ?>
							</div>
							<?php foreach ( $taxonomies as $slug => $tax_obj ) : ?>
								<label style="display:block; margin-bottom:4px;">
									<input type="checkbox"
											name="atcf_enabled_taxonomies[]"
											value="<?php echo esc_attr( $slug ); ?>"
											<?php checked( in_array( $slug, $enabled_taxonomies, true ) ); ?> />
									<?php echo esc_html( $tax_obj->labels->name ); ?>
									<small class="atcf-taxonomy-slug">(<?php echo esc_html( $slug ); ?>)</small>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Enabling a taxonomy shows the Locations panel on term edit screens, the Locations column in term lists, and the taxonomy in Gutenberg block dropdowns.', 'as-the-crow-flies' ); ?></p>
						<p class="description"><?php esc_html_e( 'The built-in Location taxonomy works like tags: tag a post with a Location term, such as Main Office, and it appears in that term\'s archive. Disabling it removes the taxonomy from the site but keeps its terms, their posts and their locations, which return when you enable it again.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'Units', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Default units', 'as-the-crow-flies' ); ?></th>
					<td>
						<fieldset>
							<label style="margin-right:16px;">
								<input type="radio" name="atcf_distance_units" value="miles" <?php checked( $distance_units, 'miles' ); ?> />
								<?php esc_html_e( 'Miles', 'as-the-crow-flies' ); ?>
							</label>
							<label>
								<input type="radio" name="atcf_distance_units" value="km" <?php checked( $distance_units, 'km' ); ?> />
								<?php esc_html_e( 'Kilometers', 'as-the-crow-flies' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'Location Matching', 'as-the-crow-flies' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Used when HyperTaxonomy merges or converts terms, to skip copying a location the other term already has. Lists of terms at the same address, and matching terms across sites, use the address alone: the same street, unit, postal code and country, however they are written.', 'as-the-crow-flies' ); ?></p>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Match locations by', 'as-the-crow-flies' ); ?></th>
					<td>
						<fieldset id="atcf-location-match-mode">
							<label style="display:block;margin-bottom:4px;">
								<input type="radio" name="atcf_location_match_mode" value="address"
										<?php checked( $location_match_mode, 'address' ); ?> />
								<?php esc_html_e( 'Address (incl. postal code)', 'as-the-crow-flies' ); ?>
							</label>
							<label style="display:block;margin-bottom:4px;">
								<input type="radio" name="atcf_location_match_mode" value="coords"
										<?php checked( $location_match_mode, 'coords' ); ?> />
								<?php esc_html_e( 'Coordinates', 'as-the-crow-flies' ); ?>
							</label>
							<label style="display:block;margin-bottom:4px;">
								<input type="radio" name="atcf_location_match_mode" value="either"
										<?php checked( $location_match_mode, 'either' ); ?> />
								<?php esc_html_e( 'Address OR Coordinates', 'as-the-crow-flies' ); ?>
							</label>
							<label style="display:block;margin-bottom:4px;">
								<input type="radio" name="atcf_location_match_mode" value="both"
										<?php checked( $location_match_mode, 'both' ); ?> />
								<?php esc_html_e( 'Address AND Coordinates', 'as-the-crow-flies' ); ?>
							</label>
						</fieldset>
						<p style="margin-top:8px;">
							<label>
								<input type="hidden" name="atcf_match_require_label_address" value="0" />
							<input type="checkbox" id="atcf_require_label_address"
									name="atcf_match_require_label_address"
									value="1" <?php checked( $require_label_address ); ?> />
								<?php esc_html_e( 'Require labels to match when comparing addresses', 'as-the-crow-flies' ); ?>
							</label>
						</p>
						<p style="margin-top:4px;">
							<label>
								<input type="hidden" name="atcf_match_require_label_coords" value="0" />
							<input type="checkbox" id="atcf_require_label_coords"
									name="atcf_match_require_label_coords"
									value="1" <?php checked( $require_label_coords ); ?> />
								<?php esc_html_e( 'Require labels to match when comparing coordinates', 'as-the-crow-flies' ); ?>
							</label>
						</p>
					</td>
				</tr>
				<tr>
					<th><label for="atcf_location_match_radius"><?php esc_html_e( 'Location match radius', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<input type="number" id="atcf_location_match_radius" name="atcf_location_match_radius"
								value="<?php echo esc_attr( (string) $location_match_radius ); ?>"
								min="0" step="1" class="small-text" />
						<span id="atcf_radius_unit_label"><?php echo esc_html( $radius_unit_label ); ?></span>
						<p class="description"><?php esc_html_e( 'Two locations whose coordinates fall within this distance of each other will be treated as the same location.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
		<?php ob_start(); ?>
		(function($) {
			var FT_PER_M = 3.28084;
			var unitLabels = {
				miles: <?php echo wp_json_encode( __( 'feet', 'as-the-crow-flies' ) ); ?>,
				km:    <?php echo wp_json_encode( __( 'meters', 'as-the-crow-flies' ) ); ?>
			};
			$('input[name="atcf_distance_units"]').on('change', function() {
				var newUnit = $(this).val();
				var $r      = $('#atcf_location_match_radius');
				var val     = parseFloat($r.val()) || 0;
				if (newUnit === 'km') {
					$r.val(Math.round(val / FT_PER_M));
				} else {
					$r.val(Math.round(val * FT_PER_M));
				}
				$('#atcf_radius_unit_label').text(unitLabels[newUnit] || '');
			});

			function syncLocationMatchOptions() {
				var mode = $('input[name="atcf_location_match_mode"]:checked').val() || 'either';
				var hasAddr   = mode === 'address' || mode === 'either' || mode === 'both';
				var hasCoords = mode === 'coords'  || mode === 'either' || mode === 'both';
				var $addrCb   = $('#atcf_require_label_address');
				var $coordsCb = $('#atcf_require_label_coords');
				$addrCb.prop('disabled', !hasAddr);
				$coordsCb.prop('disabled', !hasCoords);
				// Sync hidden inputs so the checked state is preserved on save even
				// when the checkbox is disabled (disabled fields are not submitted).
				$addrCb.prev('input[type="hidden"]').val($addrCb.prop('checked') ? '1' : '0');
				$coordsCb.prev('input[type="hidden"]').val($coordsCb.prop('checked') ? '1' : '0');
			}
			$('input[name="atcf_location_match_mode"]').on('change', syncLocationMatchOptions);
			// Also resync on the checkboxes' own change — otherwise toggling one
			// without also touching the mode radio leaves its hidden fallback
			// stuck at whatever value the last mode change synced, silently
			// reverting the save to that stale state.
			$('#atcf_require_label_address, #atcf_require_label_coords').on('change', syncLocationMatchOptions);
			syncLocationMatchOptions();
		})(jQuery);
		<?php self::add_inline_script( 'atcf-settings', ob_get_clean() ); ?>
		<?php
	}

	// --------------------------------------------------------------------------
	// Postal Codes tab
	// --------------------------------------------------------------------------

	/**
	 * Render the Postal Codes tab: US ZIP code data and other countries from GeoNames.
	 *
	 * @since 1.0.0
	 */
	private static function render_tab_postal_codes(): void {
		$us_count    = ATCF_Activator::get_centroid_count( 'US' );
		$us_imported = get_option( 'atcf_us_centroids_imported', '' );
		$countries   = get_option( 'atcf_country_centroids', array() );

		$us_enabled    = (bool) get_option( 'atcf_us_centroids_enabled', 1 );
		$reimport_url  = wp_nonce_url( admin_url( 'admin-post.php?action=atcf_reimport_us' ), 'atcf_reimport_us' );
		$download_url  = wp_nonce_url( admin_url( 'admin-post.php?action=atcf_download_census' ), 'atcf_download_census' );
		$toggle_us_url = wp_nonce_url( admin_url( 'admin-post.php?action=atcf_toggle_us' ), 'atcf_toggle_us' );
		?>
		<h2><?php esc_html_e( 'US Zip Code Data', 'as-the-crow-flies' ); ?></h2>

		<table class="atcf-stats-table">
			<tr>
				<th><?php esc_html_e( 'Rows', 'as-the-crow-flies' ); ?></th>
				<td>
					<?php echo esc_html( number_format_i18n( $us_count ) ); ?>
					<?php if ( 0 === $us_count && ATCF_Activator::is_us_centroid_import_pending() ) : ?>
						— <?php esc_html_e( 'Import pending: the bundled Zip code data is being loaded in the background and will appear within a few minutes.', 'as-the-crow-flies' ); ?>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( $us_imported ) : ?>
			<tr>
				<th><?php esc_html_e( 'Last imported', 'as-the-crow-flies' ); ?></th>
				<td><?php echo esc_html( $us_imported ); ?></td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( 'Status', 'as-the-crow-flies' ); ?></th>
				<td>
					<?php if ( $us_enabled ) : ?>
						<?php esc_html_e( 'Enabled', 'as-the-crow-flies' ); ?>
						— <a href="<?php echo esc_url( $toggle_us_url ); ?>"><?php esc_html_e( 'Disable', 'as-the-crow-flies' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Disabled', 'as-the-crow-flies' ); ?>
						— <a href="<?php echo esc_url( $toggle_us_url ); ?>"><?php esc_html_e( 'Enable', 'as-the-crow-flies' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<p class="description" style="margin-bottom:8px;"><?php esc_html_e( 'US distances are calculated from Zip code centroid coordinates. Use any one option to populate or refresh this data.', 'as-the-crow-flies' ); ?></p>
		<div class="atcf-centroid-options">

			<div class="atcf-centroid-option">
				<strong><?php esc_html_e( 'Download directly from Census Bureau', 'as-the-crow-flies' ); ?></strong>
				<p><?php esc_html_e( 'Fetches the Census ZCTA dataset (~33,000 Zip codes) and imports it immediately, or save the original zip file to your computer.', 'as-the-crow-flies' ); ?></p>
				<div style="display:flex;gap:6px;flex-wrap:wrap;">
					<a href="<?php echo esc_url( $download_url ); ?>" class="button button-primary"
						onclick="return confirm('<?php echo esc_js( __( 'Download from census.gov and replace existing US centroid data?', 'as-the-crow-flies' ) ); ?>')">
						<?php esc_html_e( 'Download and Install', 'as-the-crow-flies' ); ?>
					</a>
					<a href="https://www2.census.gov/geo/docs/maps-data/data/gazetteer/2020_Gazetteer/2020_Gaz_zcta_national.zip"
						class="button" target="_blank" rel="noopener">
						<?php esc_html_e( 'Download Only (.zip)', 'as-the-crow-flies' ); ?>
					</a>
				</div>
			</div>

			<div class="atcf-centroid-option">
				<strong><?php esc_html_e( 'Upload a file', 'as-the-crow-flies' ); ?></strong>
				<p><?php esc_html_e( 'Upload a Census ZCTA CSV/TSV you downloaded separately.', 'as-the-crow-flies' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="atcf-inline-form">
					<?php wp_nonce_field( 'atcf_upload_zcta' ); ?>
					<input type="hidden" name="action" value="atcf_upload_zcta" />
					<input type="file" name="zcta_file" accept=".csv,.txt" required />
					<button type="submit" class="button"
							onclick="return confirm('<?php echo esc_js( __( 'Replace US centroid data with the uploaded file?', 'as-the-crow-flies' ) ); ?>')"><?php esc_html_e( 'Upload', 'as-the-crow-flies' ); ?></button>
				</form>
			</div>

			<div class="atcf-centroid-option">
				<strong><?php esc_html_e( 'Restore bundled data', 'as-the-crow-flies' ); ?></strong>
				<p><?php esc_html_e( 'Restores the ~33,000-row Census ZCTA dataset bundled with this plugin version.', 'as-the-crow-flies' ); ?></p>
				<a href="<?php echo esc_url( $reimport_url ); ?>" class="button"
					onclick="return confirm('<?php echo esc_js( __( 'Replace US centroid data with the bundled dataset?', 'as-the-crow-flies' ) ); ?>')">
					<?php esc_html_e( 'Restore', 'as-the-crow-flies' ); ?>
				</a>
			</div>

		</div>

		<hr/>

		<h2><?php esc_html_e( 'Other Countries', 'as-the-crow-flies' ); ?></h2>

		<?php if ( ! empty( $countries ) ) : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Country', 'as-the-crow-flies' ); ?></th>
					<th><?php esc_html_e( 'Rows', 'as-the-crow-flies' ); ?></th>
					<th><?php esc_html_e( 'Imported', 'as-the-crow-flies' ); ?></th>
					<th><?php esc_html_e( 'Enabled', 'as-the-crow-flies' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'as-the-crow-flies' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $countries as $code => $data ) :
				$enabled    = ! empty( $data['enabled'] );
				$toggle_url = wp_nonce_url( add_query_arg( array(
					'action' => 'atcf_toggle_country',
					'country' => $code,
				), admin_url( 'admin-post.php' ) ), 'atcf_toggle_country_' . $code );
				$delete_url = wp_nonce_url( add_query_arg( array(
					'action' => 'atcf_delete_country',
					'country' => $code,
				), admin_url( 'admin-post.php' ) ), 'atcf_delete_country_' . $code );
				?>
				<tr>
					<td><?php echo esc_html( $code ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $data['count'] ?? 0 ) ); ?></td>
					<td><?php echo esc_html( $data['imported'] ?? '' ); ?></td>
					<td>
						<a href="<?php echo esc_url( $toggle_url ); ?>">
							<?php if ( $enabled ) : ?>
								<span class="dashicons dashicons-yes" title="<?php esc_attr_e( 'Enabled — click to disable', 'as-the-crow-flies' ); ?>"></span>
							<?php else : ?>
								<span class="dashicons dashicons-no-alt" title="<?php esc_attr_e( 'Disabled — click to enable', 'as-the-crow-flies' ); ?>"></span>
							<?php endif; ?>
						</a>
					</td>
					<td>
						<a href="<?php echo esc_url( $delete_url ); ?>"
							onclick="return confirm('<?php echo esc_js( __( 'Delete centroid data for this country?', 'as-the-crow-flies' ) ); ?>')">
							<?php esc_html_e( 'Delete', 'as-the-crow-flies' ); ?>
						</a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Add country (GeoNames TSV)', 'as-the-crow-flies' ); ?></h3>
		<p class="description">
			<?php
			printf(
				/* translators: URL to GeoNames */
				esc_html__( 'Download a per-country postal code file from %s (free). Enter the corresponding country code and upload the downloaded .zip file, or the .txt file inside it.', 'as-the-crow-flies' ),
				'<a href="https://download.geonames.org/export/zip/" target="_blank" rel="noopener">geonames.org</a>'
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<?php wp_nonce_field( 'atcf_upload_geonames' ); ?>
			<input type="hidden" name="action" value="atcf_upload_geonames" />
			<table class="form-table">
				<tr>
					<th><label for="atcf_geonames_country"><?php esc_html_e( 'Country code', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<input type="text" id="atcf_geonames_country" name="country" maxlength="2" class="small-text" placeholder="GB" required />
						<p class="description"><?php esc_html_e( 'ISO 3166-1 alpha-2 code (e.g. GB, DE, AU)', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="atcf_geonames_file"><?php esc_html_e( 'Postal code file', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<div class="atcf-inline-form">
							<input type="file" id="atcf_geonames_file" name="geonames_file" accept=".txt,.tsv,.zip" required />
							<button type="submit" class="button"><?php esc_html_e( 'Upload', 'as-the-crow-flies' ); ?></button>
						</div>
					</td>
				</tr>
			</table>
		</form>
		<?php
	}

	// --------------------------------------------------------------------------
	// Advanced tab
	// --------------------------------------------------------------------------

	/**
	 * Render the Advanced tab: directions, visitor location, location data sharing, the Terms menu position
	 * and uninstall.
	 *
	 * @since 1.0.0
	 */
	private static function render_tab_advanced(): void {
		$directions_provider = ATCF_Distance::resolve_provider();
		$share_locations     = ATCF_Options::shares_locations();
		$ip_geo_enabled      = (bool) get_option( 'atcf_ip_geo_enabled', false );
		$ip_geo_provider     = (string) get_option( 'atcf_ip_geo_provider', 'freeipapi' );
		$ip_geo_ttl          = (int) get_option( 'atcf_ip_geo_ttl', 86400 );
		$fallback_location   = (array) get_option( 'atcf_fallback_location', array() );
		$fallback_value      = isset( $fallback_location['lat'], $fallback_location['lng'] ) ? $fallback_location['lat'] . ', ' . $fallback_location['lng'] : '';
		?>
		<form method="post" action="options.php" data-atcf-unsaved-guard>
			<?php settings_fields( 'atcf_settings_advanced' ); ?>

			<h2><?php esc_html_e( 'Directions', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="atcf_directions_provider"><?php esc_html_e( 'Directions provider', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<select id="atcf_directions_provider" name="atcf_directions_provider">
							<option value="google" <?php selected( $directions_provider, 'google' ); ?>><?php esc_html_e( 'Google Maps', 'as-the-crow-flies' ); ?></option>
							<option value="apple"  <?php selected( $directions_provider, 'apple' ); ?>><?php esc_html_e( 'Apple Maps', 'as-the-crow-flies' ); ?></option>
							<option value="waze"   <?php selected( $directions_provider, 'waze' ); ?>><?php esc_html_e( 'Waze', 'as-the-crow-flies' ); ?></option>
							<option value="osm"    <?php selected( $directions_provider, 'osm' ); ?>><?php esc_html_e( 'OpenStreetMap', 'as-the-crow-flies' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Provider used for the {directions}, {directions_url}, and {directions_link_start} template placeholders, for the default "Directions" link in shortcode and block output, and as the default for the Location Finder and Nearest Location blocks. Per-provider placeholders ({directions_url_google}, {directions_url_apple}, etc.) are always available regardless of this setting.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'IP Geolocation', 'as-the-crow-flies' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'When browser geolocation is unavailable or declined, the visitor\'s approximate location is estimated from their IP address. No API key is required for any provider. The visitor\'s IP address is sent to the selected provider\'s servers.', 'as-the-crow-flies' ); ?>
			</p>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Enable IP geolocation', 'as-the-crow-flies' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="atcf_ip_geo_enabled" value="0" />
							<input type="checkbox" name="atcf_ip_geo_enabled" value="1" <?php checked( $ip_geo_enabled ); ?> />
							<?php esc_html_e( 'Use IP geolocation as fallback when browser geolocation is unavailable', 'as-the-crow-flies' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><label for="atcf_ip_geo_provider"><?php esc_html_e( 'Provider', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<select id="atcf_ip_geo_provider" name="atcf_ip_geo_provider">
							<option value="freeipapi" <?php selected( $ip_geo_provider, 'freeipapi' ); ?>><?php esc_html_e( 'FreeIPAPI', 'as-the-crow-flies' ); ?></option>
							<option value="ipapi"     <?php selected( $ip_geo_provider, 'ipapi' ); ?>><?php esc_html_e( 'ipapi.co', 'as-the-crow-flies' ); ?></option>
							<option value="ipwho"     <?php selected( $ip_geo_provider, 'ipwho' ); ?>><?php esc_html_e( 'ipwho.is', 'as-the-crow-flies' ); ?></option>
						</select>
						<p class="description">
							<?php esc_html_e( 'FreeIPAPI: no stated rate limit. ipapi.co: 1,000 requests/day free. ipwho.is: 60 requests/minute free. All lookups are cached server-side per the TTL below, so most sites stay well within free limits.', 'as-the-crow-flies' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th><label for="atcf_ip_geo_ttl"><?php esc_html_e( 'Cache TTL', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<input type="number" id="atcf_ip_geo_ttl" name="atcf_ip_geo_ttl" value="<?php echo esc_attr( $ip_geo_ttl ); ?>" min="60" step="60" class="small-text" />
						<?php esc_html_e( 'seconds', 'as-the-crow-flies' ); ?>
						<p class="description"><?php esc_html_e( 'IP-to-location mappings change infrequently. Default: 86400 (24 hours).', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="atcf_fallback_location"><?php esc_html_e( 'Fallback location', 'as-the-crow-flies' ); ?></label></th>
					<td>
						<input type="text" id="atcf_fallback_location" name="atcf_fallback_location" value="<?php echo esc_attr( $fallback_value ); ?>" class="regular-text" placeholder="40.7128, -74.0060" />
						<p class="description"><?php esc_html_e( 'Latitude and longitude used by "near me" features — this plugin\'s shortcodes and blocks, and HyperTaxonomy PowerSearch "near:me" searches — when the visitor\'s location can\'t be determined from the browser, the CDN or their IP address; for example, your business location. Visitors are told when results are based on it. Leave empty to use no location in that case.', 'as-the-crow-flies' ); ?></p>
						<p class="description"><?php esc_html_e( 'Behind Cloudflare, turn on the "Add visitor location headers" managed transform: the visitor\'s location then comes from Cloudflare, with no lookup service involved.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'Location Data', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Share location data', 'as-the-crow-flies' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="atcf_share_locations" value="0" />
							<input type="checkbox" name="atcf_share_locations" value="1" <?php checked( $share_locations ); ?> />
							<?php esc_html_e( 'Show addresses and coordinates to visitors and other sites', 'as-the-crow-flies' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When unchecked, locations are still used to find, filter and sort by distance, but no one outside the admin screens gets a street address, postal code, coordinates or directions link. Shortcodes, blocks and the /atcf/v1/locations REST route show the term, label, city and approximate distance (accurate to about 1 km) only, and other plugins get no locations to publish or to match terms across sites by address.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'Admin Menu', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Terms menu position', 'as-the-crow-flies' ); ?></th>
					<td>
						<label>
							<?php // Disabled fields aren't submitted: with HyperTaxonomy active, the hidden field keeps the saved value. ?>
							<input type="hidden" name="atcf_menu_below_posts" value="<?php echo ( defined( 'HTAX_VERSION' ) && get_option( 'atcf_menu_below_posts', false ) ) ? '1' : '0'; ?>" />
							<input type="checkbox" name="atcf_menu_below_posts" value="1" <?php checked( (bool) get_option( 'atcf_menu_below_posts', false ) ); ?> <?php disabled( defined( 'HTAX_VERSION' ) ); ?> />
							<?php esc_html_e( 'Show the Terms menu directly below Posts', 'as-the-crow-flies' ); ?>
						</label>
						<p class="description">
							<?php
							if ( defined( 'HTAX_VERSION' ) ) {
								esc_html_e( 'HyperTaxonomy is active and adds the Terms menu, so its own Advanced setting decides where the menu appears.', 'as-the-crow-flies' );
							} else {
								esc_html_e( 'By default the Terms menu appears after the core WordPress menus, with other plugins. This setting applies when As the Crow Flies adds the menu, that is when HyperTaxonomy is not active.', 'as-the-crow-flies' );
							}
							?>
						</p>
					</td>
				</tr>
			</table>

			<hr/>

			<h2><?php esc_html_e( 'Uninstall', 'as-the-crow-flies' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Delete data on uninstall', 'as-the-crow-flies' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="atcf_delete_on_uninstall" value="0" />
							<input type="checkbox" name="atcf_delete_on_uninstall" value="1" <?php checked( (bool) get_option( 'atcf_delete_on_uninstall', false ) ); ?> />
							<?php esc_html_e( 'Delete all location data, Location terms, centroid tables, enabled taxonomies and the country list when the plugin is deleted', 'as-the-crow-flies' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When unchecked (default), all of these are preserved if you reinstall. Other plugin settings are always removed on uninstall regardless of this option.', 'as-the-crow-flies' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<?php
	}

	// --------------------------------------------------------------------------
	// Action handlers
	// --------------------------------------------------------------------------

	/**
	 * Download and import the Census ZCTA file.
	 *
	 * @since 1.0.0
	 */
	public static function handle_download_census(): void {
		check_admin_referer( 'atcf_download_census' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$result = ATCF_Activator::download_and_import_census_zcta();
		if ( is_wp_error( $result ) ) {
			self::redirect_tab( 'postal-codes', 'error', $result->get_error_message() );
		} else {
			self::redirect_tab( 'postal-codes', 'census_imported', (string) $result );
		}
	}

	/**
	 * Re-import the bundled US postal code centroids.
	 *
	 * @since 1.0.0
	 */
	public static function handle_reimport_us(): void {
		check_admin_referer( 'atcf_reimport_us' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$result = ATCF_Activator::reimport_us_centroids();
		if ( is_wp_error( $result ) ) {
			self::redirect_tab( 'postal-codes', 'error', $result->get_error_message() );
		}
		self::redirect_tab( 'postal-codes', 'reimported' );
	}

	/**
	 * Import an uploaded ZCTA file.
	 *
	 * @since 1.0.0
	 */
	public static function handle_upload_zcta(): void {
		global $wpdb;
		check_admin_referer( 'atcf_upload_zcta' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$zcta_path = ATCF_Upload::get_path( 'zcta_file', array( 'csv', 'txt' ) );
		if ( '' === $zcta_path ) {
			self::redirect_tab( 'postal-codes', 'error', __( 'Invalid file upload.', 'as-the-crow-flies' ) );
			return;
		}
		$previous = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}atcf_postal_centroids WHERE country = %s", 'US' ) );
		$result   = ATCF_Activator::import_zcta_file( $zcta_path );
		if ( is_wp_error( $result ) ) {
			self::redirect_tab( 'postal-codes', 'error', $result->get_error_message() );
		} else {
			self::redirect_tab( 'postal-codes', 'zcta_imported', $previous . ':' . (string) $result );
		}
	}

	/**
	 * Import an uploaded GeoNames postal code file for a country.
	 *
	 * @since 1.0.0
	 */
	public static function handle_upload_geonames(): void {
		check_admin_referer( 'atcf_upload_geonames' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		$country       = strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ?? '' ) ) );
		$geonames_path = ATCF_Upload::get_path( 'geonames_file', array( 'txt', 'tsv', 'zip' ) );
		// An ISO 3166-1 alpha-2 code: it names an option and fills a CHAR(2) column.
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) || '' === $geonames_path ) {
			self::redirect_tab( 'postal-codes', 'error', __( 'Country code and file are required.', 'as-the-crow-flies' ) );
			return;
		}
		$result = ATCF_Activator::import_geonames_upload( $country, $geonames_path );
		if ( is_wp_error( $result ) ) {
			self::redirect_tab( 'postal-codes', 'error', $result->get_error_message() );
		} else {
			self::redirect_tab( 'postal-codes', 'geonames_imported', $country . ':' . $result );
		}
	}

	/**
	 * Turn the US postal code centroids on or off.
	 *
	 * @since 1.0.0
	 */
	public static function handle_toggle_us(): void {
		check_admin_referer( 'atcf_toggle_us' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		ATCF_Options::update_locked( 'atcf_us_centroids_enabled', static fn( $enabled ) => $enabled ? 0 : 1, 1 );
		self::redirect_tab( 'postal-codes', 'saved' );
	}

	/**
	 * Turn a country's postal code centroids on or off.
	 *
	 * @since 1.0.0
	 */
	public static function handle_toggle_country(): void {
		$country = strtoupper( ATCF_Admin::query_arg( 'country' ) );
		check_admin_referer( 'atcf_toggle_country_' . $country );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		ATCF_Options::update_locked( 'atcf_country_centroids', static function ( $meta ) use ( $country ): ?array {
			$meta = (array) $meta;
			if ( ! isset( $meta[ $country ] ) ) {
				return null;
			}
			$meta[ $country ]['enabled'] = empty( $meta[ $country ]['enabled'] );
			return $meta;
		} );
		self::redirect_tab( 'postal-codes', 'saved' );
	}

	/**
	 * Delete a country's postal code centroids.
	 *
	 * @since 1.0.0
	 */
	public static function handle_delete_country(): void {
		$country = strtoupper( ATCF_Admin::query_arg( 'country' ) );
		check_admin_referer( 'atcf_delete_country_' . $country );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'as-the-crow-flies' ) );
		}
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'atcf_postal_centroids', array( 'country' => $country ) );
		ATCF_Options::update_locked( 'atcf_country_centroids', static function ( $meta ) use ( $country ): array {
			$meta = (array) $meta;
			unset( $meta[ $country ] );
			return $meta;
		} );
		self::redirect_tab( 'postal-codes', 'country_deleted' );
	}


	// --------------------------------------------------------------------------
	// Helpers
	// --------------------------------------------------------------------------

	/**
	 * Redirect to a settings tab with a notice, and end the request.
	 *
	 * @since 1.0.0
	 * @param string $tab  Tab slug.
	 * @param string $msg  Notice code.
	 * @param string $info Extra notice text.
	 */
	private static function redirect_tab( string $tab, string $msg, string $info = '' ): void {
		$url = add_query_arg( array_filter( array(
			'page'      => 'as-the-crow-flies',
			'tab'       => $tab,
			'atcf_msg'  => $msg,
			'atcf_info' => rawurlencode( $info ),
		) ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Show the notice a redirect asked for with atcf_msg: postal code imports, deletions,
	 * saved settings, or an error.
	 *
	 * @since 1.0.0
	 * @param string $msg  Message key.
	 * @param string $info Counts for the message, or the error text.
	 */
	private static function render_message( string $msg, string $info ): void {
		if ( '' === $msg ) {
			return;
		}
		$map = array(
			'census_imported'   => sprintf( /* translators: %s: row count */ _n( 'Census data imported: %s Zip code.', 'Census data imported: %s Zip codes.', (int) $info, 'as-the-crow-flies' ), esc_html( number_format_i18n( (int) $info ) ) ),
			'reimported'        => __( 'US centroids reimported.', 'as-the-crow-flies' ),
			'zcta_imported'     => sprintf(
					/* translators: 1: new row count, 2: previous row count */
					_n( 'ZCTA data imported: %1$s row (replaced %2$s).', 'ZCTA data imported: %1$s rows (replaced %2$s).', (int) ( explode( ':', $info )[1] ?? $info ), 'as-the-crow-flies' ),
					esc_html( number_format_i18n( (int) ( explode( ':', $info )[1] ?? $info ) ) ),
					esc_html( number_format_i18n( (int) ( explode( ':', $info )[0] ?? 0 ) ) )
				),
			'geonames_imported' => sprintf( /* translators: %s: row count */ _n( 'GeoNames data imported (%s row).', 'GeoNames data imported (%s rows).', (int) ( explode( ':', $info )[1] ?? $info ), 'as-the-crow-flies' ), esc_html( number_format_i18n( (int) ( explode( ':', $info )[1] ?? $info ) ) ) ),
			'country_deleted'   => __( 'Country data deleted.', 'as-the-crow-flies' ),
			'saved'             => __( 'Settings saved.', 'as-the-crow-flies' ),
		);

		if ( 'error' === $msg ) {
			ATCF_Admin::notice( esc_html( $info ), 'error' );
		} elseif ( isset( $map[ $msg ] ) ) {
			ATCF_Admin::notice( $map[ $msg ] );
		}
	}

	/**
	 * Add a page-specific inline script through the script API: registers a source-less
	 * footer script handle and attaches $js to it. Call it while rendering the screen,
	 * before the footer scripts are printed.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $handle Script handle.
	 * @param string   $js     JavaScript code, without the script element tags.
	 * @param string[] $deps   Script dependencies.
	 */
	private static function add_inline_script( string $handle, string $js, array $deps = array( 'jquery' ) ): void {
		wp_register_script( $handle, false, $deps, ATCF_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, $js );
	}
}
