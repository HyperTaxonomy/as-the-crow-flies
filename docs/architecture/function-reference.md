---
title: Function Reference
parent: Architecture
nav_order: 2
---

# Function Reference
{: .no_toc }

Functions and methods of As the Crow Flies by file, with each one's docblock summary, chosen by one rule used across the suite's plugins. Listed: the public API (documented in the [Developer Reference](../developer-reference/)) and anything called from another file, which is what contributors reuse. Not listed: hook callbacks, of which the [Hook Reference](hook-reference.html) covers the registrations you can't guess from the code (search for the others by name); screen wiring (rendering, enqueueing, menu and column registration, constructors); overrides of a base class's method; and anything used only inside its own file or class, which is best read in the code. This page is generated from the code.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Includes

### Activation (`includes/class-activator.php`)

Plugin activation: table creation and initial data import.

**`ATCF_Activator`** — Plugin activation, database tables and postal centroid imports. Both centroid importers go through the private replace_centroids(), which deletes the country's rows and inserts the file's valid rows in batches of 500 inside one transaction. A failed write rolls back, and a file with no valid rows changes nothing.

- `ATCF_Activator::create_tables(): bool` — Create or update both tables with `dbDelta()` and add the default options. Records `atcf_db_version` only when both tables exist afterwards; returns whether they do.
- `ATCF_Activator::is_us_centroid_import_pending(): bool` — Whether the current site's US postal centroid import is waiting for cron.
- `ATCF_Activator::maybe_upgrade()` — `admin_init`: when `atcf_db_version` isn't the current plugin version (after an update, or when table creation failed on activation), runs `create_tables()` again and, if it succeeds, the bundled US centroid import (which skips itself when US rows exist).
- `ATCF_Activator::reimport_us_centroids()` — Re-import US centroids from the bundled CSV file, replacing existing rows. Returns the number of rows imported, or a WP_Error when the file is missing or the import fails.
- `ATCF_Activator::get_centroid_count( string $country )` — Return the count of rows in the centroids table for a given country.
- `ATCF_Activator::import_geonames_upload( string $country, string $path )` — Import an uploaded GeoNames file: the TSV itself, or the zip GeoNames distributes it in (`{COUNTRY}.zip` holding `{COUNTRY}.txt` and `readme.txt`). A zip, detected by its signature, is read with `ZipArchive`: the country's `.txt` is extracted to a temporary file and passed to `import_geonames_file()`.
- `ATCF_Activator::import_geonames_file( string $country, string $tmp_path )` — Import centroids from a GeoNames TSV file for a given country. Replaces all existing rows for that country.
- `ATCF_Activator::download_and_import_census_zcta()` — Download the Census ZCTA Gazetteer zip from census.gov, extract the TSV, and import into the centroids table.
- `ATCF_Activator::import_zcta_file( string $tmp_path, ?string $delimiter = null )` — Import US centroid data from a Zip code file: the bundled CSV, an uploaded CSV, or the Census Gazetteer (tab-delimited). With no delimiter given, it is detected from the first line. Replaces all existing US rows.

### Term edit panel and column (`includes/class-admin.php`)

Admin integration: term edit panel and term list column.

**`ATCF_Admin`**

- `ATCF_Admin::notice( string $html, string $type = 'success' ): void` — Show a dismissible admin notice through `wp_admin_notice()`. Every notice on the plugin's screens goes through it.
- `ATCF_Admin::query_arg( string $key, ?string $fallback = '' ): ?string` — A query-string value, unslashed and sanitized as text, or `$fallback` when the key is absent (pass `null` to tell absent from empty). Every admin screen and handler reads `$_GET` through it; callers narrow the value with `sanitize_key()` or `absint()`.
- `ATCF_Admin::flush_location_caches( string $taxonomy )` — Flush the per-taxonomy location caches on atcf_location_changed.
- `ATCF_Admin::can_edit_term( int $term_id ): bool` — Whether the user may change a term's locations: its taxonomy is enabled, and they have `manage_term_locations` and can edit the term. Used by every term-scoped handler and screen, and per row by the global CSV import.
- `ATCF_Admin::can_edit_location( int $location_id ): bool` — Whether the location exists and the user can edit its term.
- `ATCF_Admin::can_manage_locations( string $taxonomy = '' ): bool` — Whether the user may act on all of a taxonomy's locations at once (`manage_term_locations` and its `manage_terms` capability). With no taxonomy, every enabled or stored taxonomy that is still registered is checked.

### CSV import and export (`includes/class-csv.php`)

CSV import and export for location data.

**`ATCF_CSV`**

- `ATCF_CSV::safe_cell( $value )` — Stop a spreadsheet from treating an exported value as a formula.
- `ATCF_CSV::send_download( string $filename, array $columns, iterable $locations = array() ): void` — Send a CSV download and end the request: a header row of the given columns, then one row per location. Text cells go through safe_cell(); coordinates and the taxonomy are written as they are.
- `ATCF_CSV::import_term_scoped( string $tmp_path, int $term_id, string $taxonomy, string $mode, array $conflict )` — Import a term-scoped CSV file.
- `ATCF_CSV::import_global( string $tmp_path, string $mode, array $conflict )` — Import a global CSV file (taxonomy + term_slug columns). Rows whose term doesn't exist, or that the user can't edit (`ATCF_Admin::can_edit_term()`), are skipped.
- `ATCF_CSV::conflict_criteria( array $input ): array` — The conflict criteria chosen in an import form, sanitized (see find_conflict()). The caller passes the submitted fields after verifying the request's nonce.
- `ATCF_CSV::import_summary( array $result ): string` — Translated summary of an import result, for the global screen's notice and the term screen's AJAX reply.
- `ATCF_CSV::non_us_without_coords_notice( int $count ): string` — Translated notice that some non-US locations have no coordinates.
- `ATCF_CSV::rewind_past_bom( $handle )` — Move a file handle to the start of its data, past a UTF-8 byte order mark. Used by both CSV importers and the ZCTA import.

### Visitor location (`includes/visitor-location.php`)

- `atcf_get_cdn_location(): ?array` — Return the visitor's location as reported by the site's CDN in request headers.
- `atcf_get_visitor_location( bool $include_request = true )` — Return the visitor's location for "near me" features — the one place the location chain is defined, used by As the Crow Flies' shortcodes, blocks and REST endpoint and by HyperTaxonomy's near:me searches.
- `atcf_get_ip_location(): ?array` — Return the visitor's approximate location from their IP address.

### Distance and postal codes (`includes/class-distance.php`)

Distance calculation, centroid lookup and coordinate validation.


**`ATCF_Distance`**

- `ATCF_Distance::get_locations_within_radius( string $postal_code, float $radius, string $unit = 'miles', array $args = array() )` — Return full location rows within radius of a reference point.
- `ATCF_Distance::is_within_radius( $location, float $ref_lat, float $ref_lng, float $radius, string $unit = 'miles' ): bool` — Check whether a single location row is within radius of a coordinate pair.
- `ATCF_Distance::bounding_box( float $lat, float $lng, float $radius_km ): array` — Build a coordinate box that contains every point within a radius, for pre-filtering.
- `ATCF_Distance::resolve_provider( string $pref = '' )` — Resolve a directions provider slug to a valid value.
- `ATCF_Distance::get_directions_url( $location, string $provider = 'google' )` — Return a directions URL for a location; empty when location data isn't shared.
- `ATCF_Distance::get_the_distance( $location, string $unit = 'miles' ): ?float` — Return numeric distance from a location row (must have distance_km or distance_miles set).
- `ATCF_Distance::the_distance( $location, string $unit = 'miles', string $less_than_one = '', string $one = '', string $more_than_one = '' )` — Return a human-readable distance string.
- `ATCF_Distance::valid_unit( $unit ): string` — `'miles'` or `'km'`; anything else gives the site's default unit.
- `ATCF_Distance::sub_unit_to_km( float $value, string $unit ): float` — Feet (miles) or meters (km) in km, for the matching and conflict radii.
- `ATCF_Distance::get_term_ids_within_radius( string $postal_code, float $radius, string $unit = 'miles', string $taxonomy = '', string $country = 'US' ): array` — Return term IDs that have at least one location within radius of a postal code.
- `ATCF_Distance::postal_code_format( string $country ): ?string` — Regex pattern for a country's postal codes, or null when none is known.
- `ATCF_Distance::get_nearest_postal_code( float $lat, float $lng, string $country = 'US', float $max_km = 0.0 )` — Find the nearest postal code to a coordinate pair. Searches boxes of about 110 km and 550 km around the point first, and the whole country only when they hold no match that is certainly nearest. Returns null for countries whose centroids are disabled.
- `ATCF_Distance::normalize_postal_code( string $postal_code, string $country = 'US' )` — Normalize a postal code for a given country.
- `ATCF_Distance::is_valid_coordinate( float $lat, float $lng )` — Check that lat/lng values are within valid ranges.
- `ATCF_Distance::get_centroid( string $postal_code, string $country )` — Look up a centroid by postal code and country.
- `ATCF_Distance::great_circle_distance( float $lat1, float $lng1, float $lat2, float $lng2 )` — Spherical law of cosines — great-circle distance in km between two coordinates.

### Geocoding (`includes/class-geocoder.php`)

US Census Geocoder batch integration and cron scheduling.

**`ATCF_Geocoder`**

- `ATCF_Geocoder::run_for_ids( array $ids )` — Geocode a specific set of location IDs immediately. Used by per-row, bulk, and per-term geocode actions. Only US locations are sent to the Census API, in chunks of `BATCH_SIZE`; others are marked no_match. Locations with user-provided coordinates are skipped.
- `ATCF_Geocoder::retry_and_run()` — Re-queue API failures and run geocoding immediately.

### HyperTaxonomy integration (`includes/class-ht-integration.php`)

HyperTaxonomy integration — term merges and conversions, and group expansion.

- `ATCF_HT_Integration::expand_groups( array $group_ids, string $taxonomy = '' ): array` — Expand HyperTaxonomy group IDs to member term IDs (empty when HyperTaxonomy is inactive).

**`ATCF_HT_Integration`**

- `ATCF_HT_Integration::merge_check()`, `convert_check()`, `messages()` — The Merge Terms and Convert Terms check step's choice of where locations go (HyperTaxonomy's `htax_carry_field()`: `stub`, `move`, `copy`, `drop`, under the `as-the-crow-flies` section), and the result message.
- `ATCF_HT_Integration::snapshot_before_merge()`, `sync_after_merge()` — Keep the source terms' locations before a merge and put them on the stubs and/or the target afterwards, as `htax_carry_choice()` resolves the choice for each source.
- `ATCF_HT_Integration::before_convert()`, `before_convert_term( $term_id )`, `after_convert_term()`, `after_convert()` — The same for conversions: the options, the term's locations (on `htax_before_convert_term`, for a conversion that deletes the term), and where they go once `htax_after_convert_term` reports the new term. A term converted back to its stub moves its locations back.
- `ATCF_HT_Integration::merge_group_terms_into_string( string $group_attr, string $term_attr, string $taxonomy )` — Merge a shortcode `group` attribute's expanded members into a `term` string.
- `ATCF_HT_Integration::merge_group_term_ids( array $term_ids, array $group_ids, string $taxonomy )` — Merge expanded HyperTaxonomy group members into a list of term IDs.
- `ATCF_HT_Integration::terms_menu_slug()` — Return the shared "Terms" top-level menu slug if one is already registered by a suite plugin (HyperTaxonomy's htax-terms or TermConnect's tconn-terms), else null.

### Logging (`includes/class-log.php`)

- `ATCF_Log::error( string $message ): void` — Write a message to the PHP error log, prefixed with `[ATCF] `. Every log message goes through it.
- `ATCF_Log::debug( string $message ): void` — The same, but only when `WP_DEBUG` and `WP_DEBUG_LOG` are both on.

### Uploads (`includes/class-upload.php`)

- `ATCF_Upload::get_path( string $field, array $extensions ): string` — Temporary path of a file uploaded in this request through the given file input, or `''` unless the upload succeeded, `is_uploaded_file()` confirms it, and its name has one of the allowed extensions. The plugin's only `$_FILES` read; used by all four upload handlers (term and global location CSVs, ZCTA file, GeoNames file), which verify their nonce first.

### Shared option changes (`includes/class-options.php`)

**`ATCF_Options`** — Options read in several places, and changes to options that several requests may change at once.

- `ATCF_Options::enabled_taxonomies(): string[]` — The taxonomies enabled for locations in Settings&nbsp;→ General.
- `ATCF_Options::shares_locations(): bool` — Whether location data may leave the site (**Share location data**).
- `ATCF_Options::on_share_locations_added( $option, $value )` / `on_share_locations_updated( $old_value, $value )` — Fire `atcf_location_sharing_changed` when the setting changes.
- `ATCF_Options::is_taxonomy_enabled( string $taxonomy ): bool` — Whether location features are enabled for a taxonomy: enabled in Settings, unless the `atcf_taxonomy_enabled` filter says otherwise. Used by the term edit panel and column, and by merges and conversions (whether the new term can take locations).
- `ATCF_Options::postal_code_countries(): array` — Country code => whether its postal code data is turned on (Settings&nbsp;→ Postal Codes): the bundled US data first, then imported countries. The blocks' country list and the distance queries both read it.
- `ATCF_Options::get_fresh( string $option, $default_value = false )` — An option's value in the database now, not the one `get_option()` cached at the start of the request.
- `ATCF_Options::update_locked( string $option, callable $change, $default_value = array() )` — Change an option under a MySQL user lock (one per option and site), from its current value; `$change` returns the new value, or null for no change. Without the lock (held elsewhere for 10 seconds), it goes ahead anyway. Used for the postal code country list (`atcf_country_centroids`), which the GeoNames import and the Postal Codes tab both change, and the US postal codes switch.

### Location taxonomy (`includes/class-location-taxonomy.php`)

**`ATCF_Location_Taxonomy`** — The built-in Location taxonomy, `atcf_location`: flat, public, REST base `location`, archives at `/location/{term}/`. Registered on `init` while it is enabled.

- `ATCF_Location_Taxonomy::is_enabled(): bool` — Whether it is enabled, and so registered: `ATCF_Options::is_taxonomy_enabled( ATCF_LOCATION_TAXONOMY )`.
- `ATCF_Location_Taxonomy::post_types(): string[]` — The post types it is used for: the **Used for** setting (`atcf_location_post_types`), through the `atcf_location_post_types` filter.
- `ATCF_Location_Taxonomy::rewrite_slug(): string` — The archive URL base, `location`, through the `atcf_location_rewrite_slug` filter.
- `ATCF_Location_Taxonomy::archive_base(): string` — Where Location archives are, as the settings show it: the permalink front plus the URL base (`/location/`, or `/blog/location/` on a network's main site), or `/?atcf_location=` with plain permalinks.
- `ATCF_Location_Taxonomy::labels(): array` — Its labels, translated with the context "Location taxonomy" so a translation can name the taxonomy apart from the locations (addresses) attached to terms.
- `ATCF_Location_Taxonomy::refresh_rewrite_rules( bool $deactivating = false ): void` — Register or unregister the taxonomy to match the setting (always unregister when `$deactivating`), then delete the rewrite rules so WordPress rebuilds them. Called on activation and deactivation, and when the taxonomy is enabled or disabled.

### Locations page (all terms) (`includes/class-locations-global.php`)

Global Locations admin page — shown under Terms menu.

**`ATCF_Locations_Global`**

- `ATCF_Locations_Global::get_parent_slug()` — Return the parent menu slug (htax-terms if HyperTaxonomy is active, atcf-terms otherwise). Safe to call after admin_menu has fired.

### Locations page (one term) (`includes/class-locations-page.php`)

Per-term locations management page.

The screen's location table, forms and pagination come from `ATCF_Location_UI`, shared with the Term Locations screen.

### Shared location screen parts (`includes/class-location-ui.php`)

Parts shared by a term's Locations screen and Term Locations.

**`ATCF_Location_UI`**

- `ATCF_Location_UI::register(): void` — Hook the two actions both screens send: `admin_post_atcf_delete_location` and `admin_post_atcf_bulk_locations`.
- `ATCF_Location_UI::delete_url( int $location_id ): string` — Nonced URL of a location's Delete link.
- `ATCF_Location_UI::handle_delete(): void` — Delete one location if the user can edit its term (`ATCF_Admin::can_edit_location()`), then return to the screen the request came from, keeping its filters, sorting and page.
- `ATCF_Location_UI::handle_bulk(): void` — Delete, geocode or clear the coordinates of the selected locations the user can edit, then return to the screen the request came from.
- `ATCF_Location_UI::screen_columns(): array` — The columns of both screens' tables, for Screen Options.
- `ATCF_Location_UI::register_screen_options(): void` — Register the column checkboxes and the Help tab; hooked on each screen's `load-` action.
- `ATCF_Location_UI::us_states()` — US state codes and names.
- `ATCF_Location_UI::sortable_th( string $label, string $column, string $current, string $order, bool $hidden = false, bool $footer = false, string $first_order = 'asc' )` — Table header cell that sorts the table by its column; the thead's cell has the column key as its id, which Screen Options needs to save hidden columns.
- `ATCF_Location_UI::kses_th()` — HTML allowed in sortable header cells.
- `ATCF_Location_UI::kses_header_row()` — HTML allowed in a list table's header row: the sortable cells plus the select-all checkbox.
- `ATCF_Location_UI::render_location_cells( $loc, bool $multiple_countries, string $delete_url )` — The cells of one location row, with its inline edit fieldset.
- `ATCF_Location_UI::render_pagination( int $page, int $pages, int $total, string $form_id )` — Pagination links and the page-number field.
- `ATCF_Location_UI::render_import_options( string $template_url )` — The CSV import options (conflict criteria and mode).
- `ATCF_Location_UI::render_geocode_info()` — The note about how coordinates are found.
- `ATCF_Location_UI::print_inline_edit_fieldset( object $loc, string $save_term_id, string $save_taxonomy, bool $us_only, bool $multiple_countries, array $countries )` — The inline edit fieldset a location row's Edit link opens.
- `ATCF_Location_UI::posted_location( int $term_id, string $taxonomy, array $posted ): array` — The sanitized location fields of the submitted add or inline-edit form; callers verify the nonce and pass `wp_unslash( $_POST )`.
- `ATCF_Location_UI::geocode_status_label( ?string $status )` — Label for a location's geocoding status.

### Location storage (`includes/class-locations.php`)

CRUD operations for term locations.

**`ATCF_Locations`**

- `ATCF_Locations::get_for_term( int $term_id, string $taxonomy, array $args = array() )` — Get all locations for a single term.
- `ATCF_Locations::get_by_term_id( int $term_id )` — Get locations for a single term by ID only, without requiring the taxonomy.
- `ATCF_Locations::get_shared_by_term_id( int $term_id ): array` — The same rows when location data is shared (`ATCF_Options::shares_locations()`) and location features are enabled for the term's taxonomy, otherwise none. What other plugins publish reads through it: `format_term_locations()`, `get_normalized_addresses()` and HyperTaxonomy's location provider.
- `ATCF_Locations::get_normalized_addresses( int $term_id ): array` — Normalized address identities for a term's locations with coordinates (country, postal code, normalized street and secondary key), read from the stored `normalized_address`. HyperTaxonomy's ATCF integration uses them to match terms across sites by shared address.
- `ATCF_Locations::build_normalized_address( array|object $loc, ?string $street = null ): string` — The `normalized_address` of a location row, from the address as entered: country, postal code, normalized street (or the given standard street form) and secondary key joined by `|`; empty unless the country, postal code and street are all there.
- `ATCF_Locations::same_address( array|object $a, array|object $b ): bool` — Whether two locations are at the same address: a normalized address of one equals one of the other's (a stored row's `normalized_address`, which may hold the geocoder's street, or the one built from its address as entered). Used by `locations_match()` and CSV import.
- `ATCF_Locations::address_parts( string $key ): array` — The parts of a stored `normalized_address`: `country`, `postal_code`, `address`, `address2`.
- `ATCF_Locations::has_coordinates( array|object $loc ): bool` — Whether a location has coordinates; only such locations count as confirmed addresses when terms are matched by address.
- `ATCF_Locations::terms_at_same_location( array $locations ): array` — The other terms with a location at the same address as each given location (equal `normalized_address`), from enabled taxonomies the user may see, keyed by location ID. One query for a page of locations.
- `ATCF_Locations::terms_sharing_a_location( int $term_id ): array` — The other terms that share any of a term's locations, by name.
- `ATCF_Locations::flush_term_cache( int $term_id )` — Invalidate the cached locations for a single term, and fire `atcf_term_location_changed`. Bulk operations call it for each affected term.
- `ATCF_Locations::get_aggregated( int $term_id, string $taxonomy, array $exclude_ids = array(), array $additional_ids = array() ): array` — Get locations for a term and its full descendant/inclusion scope.
- `ATCF_Locations::get_for_terms( array $term_ids, string $taxonomy, array $args = array() ): array` — Get locations for a set of terms in one query.
- `ATCF_Locations::distinct_values( string $column, string $taxonomy = '', int $term_id = 0 ): array` — The countries or geocoding statuses present, for the admin filters.
- `ATCF_Locations::clear_coords( array $where = array() )` — Clear the coordinates of the locations matching a taxonomy, term or ID list in one UPDATE, re-queue US ones, and clear each affected term's cache. `bulk_clear_coords()` and the clear-coordinates actions use it.
- `ATCF_Locations::term_ids_with_locations( string $taxonomy = '', string $country = '' ): array` — IDs of the terms that have locations, optionally only in one taxonomy or country.
- `ATCF_Locations::cached_term_ids_with_locations( string $taxonomy ): array` — The same for one taxonomy, from the object cache (cleared on `atcf_location_changed`); used for front-end rendering.
- `ATCF_Locations::is_term_public( int $term_id, string $taxonomy ): bool` — Whether a term's locations may be shown to the visitor: its taxonomy is publicly viewable (or the visitor can manage its terms), and HyperTaxonomy doesn't hide the term from them. Applied by the REST route, shortcodes and blocks.
- `ATCF_Locations::filter_public( array $locations ): array` — Location rows whose terms pass `is_term_public()`.
- `ATCF_Locations::for_visitors( array $locations ): array` — Location rows as the visitor may see them, for output: `filter_public()`, and without street address, postal code and coordinates unless location data is shared. The REST route, shortcodes and blocks run it on rows after distance filtering and sorting.
- `ATCF_Locations::get( int $id )` — Get a single location by ID.
- `ATCF_Locations::count_for_term( int $term_id, string $taxonomy )` — Count locations for a term.
- `ATCF_Locations::get_all( array $args = array() )` — Get paginated locations across all terms/taxonomies.
- `ATCF_Locations::insert( array $data )` — Insert a new location. Returns the new ID or WP_Error.
- `ATCF_Locations::update( int $id, array $data )` — Update an existing location. Returns true or WP_Error.
- `ATCF_Locations::bulk_clear_coords( array $ids )` — Clear coordinates and re-queue geocoding for a batch of location IDs. Runs a single UPDATE instead of per-row queries.
- `ATCF_Locations::delete( int $id )` — Delete a single location by ID.
- `ATCF_Locations::delete_for_term( int $term_id, string $taxonomy )` — Delete all locations for a term.
- `ATCF_Locations::split_secondary_address( string $address_line ): array` — Split the secondary part (suite, unit, floor, building, “#4B”, “Rear”) off the end of address line 1. A designator counts only when followed by an identifier, so street and building names stay whole.
- `ATCF_Locations::normalize_address( string $line1, string $line2 = '' ): array` — Normalized street and secondary key of an address, wherever the secondary part was typed (end of line 1, line 2, or both). The key follows USPS Publication 28: the designator only labels the identifier, so “Suite 200”, “Apt 200” and “#200” all give `unit 200`; a building keeps its own level (`bldg c unit 200`); a floor counts only without a unit (`fl 3`). Every address comparison uses it: the stored `normalized_address`, and `different_secondary_units()`.
- `ATCF_Locations::normalize_address_line1( string $line )` — DIY normalization for address_line (line 1). Used when the Census-returned form is not yet available.
- `ATCF_Locations::set_normalized_address( int $id, string $normalized_street )` — Use a standard street form, such as the Census-returned one, in a location's `normalized_address`; also used when a location is copied to another term.
- `ATCF_Locations::set_geocode_result( int $id, string $status, ?float $lat = null, ?float $lng = null )` — Mark a location's geocode_status and optionally set coordinates.
- `ATCF_Locations::get_pending_geocode_ids( int $limit = 9999 )` — Return IDs of pending US locations (no lat/lng, geocode_status = 'pending').
- `ATCF_Locations::count_non_us_without_coords()` — Count non-US locations that have no coordinates. Used to generate the post-import admin notice.
- `ATCF_Locations::locations_match( object $a, object $b )` — Compare two location rows and determine whether they represent the same place, by the Location Matching settings; used when HyperTaxonomy merges or converts terms. Address matching includes the normalized second line; locations with different suites (a suite and none included) never match by coordinates.
- `ATCF_Locations::different_secondary_units( array|object $a, array|object $b ): bool` — Whether two locations (rows or incoming data, read from their address lines as entered with `normalize_address()`) both have a street and differ in secondary unit (suite, apartment, unit, room, building, floor, Rear and the like), one and none included.
- `ATCF_Locations::delete_orphans()` — Delete location rows whose term_id no longer corresponds to a WordPress term.

### REST API (`includes/class-rest-api.php`)

REST API endpoints.

**`ATCF_REST_API`**

- `ATCF_REST_API::get_nearest_postal_code( WP_REST_Request $request )` — GET /atcf/v1/nearest-postal-code
- `ATCF_REST_API::format_term_locations( int $term_id )` — Return locations for a term formatted as Schema.org Place objects, ready for the htax_locations REST field on HyperTaxonomy term responses; null when location data isn't shared.

### Shortcodes (`includes/class-shortcodes.php`)

Frontend shortcodes.

**`ATCF_Shortcodes`**

- `ATCF_Shortcodes::address_lines( array|object $loc, array $show = array() ): array` — A location's street line and city line ("Portland, OR 97201", then the country when shown). `$show` toggles address, locality, region, postal_code (default on) and country (default off). Used by the shortcodes and the Term Locations block.
- `ATCF_Shortcodes::sanitize_classes( string $classes ): string` — Space-separated CSS class names from a shortcode or block attribute, each sanitized.
- `ATCF_Shortcodes::apply_location_template( string $tpl, array $loc, string $unit, string $provider = '' )` — Substitute {placeholder} tokens in a location item template.
