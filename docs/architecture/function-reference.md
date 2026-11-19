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

- `ATCF_Admin::get_uploaded_file( string $field, array $extensions ): string` — Temporary path of a file uploaded in this request through the given file input, or `''` unless the upload succeeded, `is_uploaded_file()` confirms it, and its name has one of the allowed extensions. Used by all four upload handlers (term and global location CSVs, ZCTA file, GeoNames file).
- `ATCF_Admin::flush_location_caches( string $taxonomy )` — Flush the per-taxonomy location caches on atcf_location_changed.
- `ATCF_Admin::can_edit_term( int $term_id ): bool` — Whether the user may change a term's locations: its taxonomy is enabled, and they have `manage_categories` and can edit the term. Used by every term-scoped handler and screen, and per row by the global CSV import.
- `ATCF_Admin::can_edit_location( int $location_id ): bool` — Whether the location exists and the user can edit its term.
- `ATCF_Admin::can_manage_locations( string $taxonomy = '' ): bool` — Whether the user may act on all of a taxonomy's locations at once (`manage_categories` and its `manage_terms` capability). With no taxonomy, every enabled or stored taxonomy that is still registered is checked.

### CSV import and export (`includes/class-csv.php`)

CSV import and export for location data.

**`ATCF_CSV`**

- `ATCF_CSV::safe_cell( $value )` — Stop a spreadsheet from treating an exported value as a formula.
- `ATCF_CSV::import_term_scoped( string $tmp_path, int $term_id, string $taxonomy, string $mode, array $conflict )` — Import a term-scoped CSV file.
- `ATCF_CSV::import_global( string $tmp_path, string $mode, array $conflict )` — Import a global CSV file (taxonomy + term_slug columns). Rows whose term doesn't exist, or that the user can't edit (`ATCF_Admin::can_edit_term()`), are skipped.
- `ATCF_CSV::import_summary( array $result ): string` — Translated summary of an import result, for the global screen's notice and the term screen's AJAX reply.
- `ATCF_CSV::non_us_without_coords_notice( int $count ): string` — Translated notice that some non-US locations have no coordinates.
- `ATCF_CSV::rewind_past_bom( $handle )` — Move a file handle to the start of its data, past a UTF-8 byte order mark. Used by both CSV importers and the ZCTA import.

### Visitor location (`includes/visitor-location.php`)

- `atcf_get_visitor_location( bool $include_request = true )` — Return the visitor's location for "near me" features — the one place the location chain is defined, used by As the Crow Flies' shortcodes, blocks and REST endpoint and by HyperTaxonomy's near:me searches.

### Distance and postal codes (`includes/class-distance.php`)

Distance calculation, centroid lookup and coordinate validation.


**`ATCF_Distance`**

- `ATCF_Distance::get_locations_within_radius( string $postal_code, float $radius, string $unit = 'miles', array $args = array() )` — Return full location rows within radius of a reference point.
- `ATCF_Distance::resolve_provider( string $pref = '' )` — Resolve a directions provider slug to a valid value.
- `ATCF_Distance::get_directions_url( $location, string $provider = 'google' )` — Return a directions URL for a location.
- `ATCF_Distance::the_distance( $location, string $unit = 'miles', string $less_than_one = '', string $one = '', string $more_than_one = '' )` — Return a human-readable distance string.
- `ATCF_Distance::valid_unit( $unit ): string` — `'miles'` or `'km'`; anything else gives the site's default unit.
- `ATCF_Distance::sub_unit_to_km( float $value, string $unit ): float` — Feet (miles) or meters (km) in km, for the matching and conflict radii.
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

### Shared option changes (`includes/class-options.php`)

**`ATCF_Options`** — Options read in several places, and changes to options that several requests may change at once.

- `ATCF_Options::enabled_taxonomies(): string[]` — The taxonomies enabled for locations in Settings&nbsp;→ General.
- `ATCF_Options::is_taxonomy_enabled( string $taxonomy ): bool` — Whether location features are enabled for a taxonomy: enabled in Settings, unless the `atcf_taxonomy_enabled` filter says otherwise. Used by the term edit panel and column, and by merges and conversions (whether the new term can take locations).
- `ATCF_Options::get_fresh( string $option, $default = false )` — An option's value in the database now, not the one `get_option()` cached at the start of the request.
- `ATCF_Options::update_locked( string $option, callable $change, $default = array() )` — Change an option under a MySQL user lock (one per option and site), from its current value; `$change` returns the new value, or null for no change. Without the lock (held elsewhere for 10 seconds), it goes ahead anyway. Used for the postal code country list (`atcf_country_centroids`), which the GeoNames import and the Postal Codes tab both change, and the US postal codes switch.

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

- `ATCF_Location_UI::us_states()` — US state codes and names.
- `ATCF_Location_UI::sortable_th( string $label, string $column, string $current, string $order, bool $hidden = false )` — Table header cell that sorts the table by its column.
- `ATCF_Location_UI::kses_th()` — HTML allowed in sortable header cells.
- `ATCF_Location_UI::kses_header_row()` — HTML allowed in a list table's header row: the sortable cells plus the select-all checkbox.
- `ATCF_Location_UI::render_location_cells( $loc, bool $multiple_countries, string $delete_url )` — The cells of one location row, with its inline edit fieldset.
- `ATCF_Location_UI::render_pagination( int $page, int $pages, int $total, string $form_id )` — Pagination links and the page-number field.
- `ATCF_Location_UI::render_import_options( string $template_url )` — The CSV import options (conflict criteria and mode).
- `ATCF_Location_UI::render_geocode_info()` — The note about how coordinates are found.
- `ATCF_Location_UI::print_inline_edit_fieldset( object $loc, string $save_term_id, string $save_taxonomy, bool $us_only, bool $multiple_countries, array $countries )` — The inline edit fieldset a location row's Edit link opens.
- `ATCF_Location_UI::posted_location( int $term_id, string $taxonomy ): array` — The sanitized location fields of the submitted add or inline-edit form.
- `ATCF_Location_UI::geocode_status_label( ?string $status )` — Label for a location's geocoding status.

### Location storage (`includes/class-locations.php`)

CRUD operations for term locations.

**`ATCF_Locations`**

- `ATCF_Locations::get_for_term( int $term_id, string $taxonomy, array $args = array() )` — Get all locations for a single term.
- `ATCF_Locations::get_by_term_id( int $term_id )` — Get locations for a single term by ID only, without requiring the taxonomy.
- `ATCF_Locations::flush_term_cache( int $term_id )` — Invalidate the cached locations for a single term, and fire `atcf_term_location_changed`. Bulk operations call it for each affected term.
- `ATCF_Locations::distinct_values( string $column, string $taxonomy = '', int $term_id = 0 ): array` — The countries or geocoding statuses present, for the admin filters.
- `ATCF_Locations::clear_coords( array $where = array() )` — Clear the coordinates of the locations matching a taxonomy, term or ID list in one UPDATE, re-queue US ones, and clear each affected term's cache. `bulk_clear_coords()` and the clear-coordinates actions use it.
- `ATCF_Locations::term_ids_with_locations( string $taxonomy = '', string $country = '' ): array` — IDs of the terms that have locations, optionally only in one taxonomy or country.
- `ATCF_Locations::cached_term_ids_with_locations( string $taxonomy ): array` — The same for one taxonomy, from the object cache (cleared on `atcf_location_changed`); used for front-end rendering.
- `ATCF_Locations::is_term_public( int $term_id, string $taxonomy ): bool` — Whether a term's locations may be shown to the visitor: its taxonomy is publicly viewable (or the visitor can manage its terms), and HyperTaxonomy doesn't hide the term from them. Applied by the REST route, shortcodes and blocks.
- `ATCF_Locations::filter_public( array $locations ): array` — Location rows whose terms pass `is_term_public()`.
- `ATCF_Locations::get( int $id )` — Get a single location by ID.
- `ATCF_Locations::count_for_term( int $term_id, string $taxonomy )` — Count locations for a term.
- `ATCF_Locations::get_all( array $args = array() )` — Get paginated locations across all terms/taxonomies.
- `ATCF_Locations::insert( array $data )` — Insert a new location. Returns the new ID or WP_Error.
- `ATCF_Locations::update( int $id, array $data )` — Update an existing location. Returns true or WP_Error.
- `ATCF_Locations::bulk_clear_coords( array $ids )` — Clear coordinates and re-queue geocoding for a batch of location IDs. Runs a single UPDATE instead of per-row queries.
- `ATCF_Locations::delete( int $id )` — Delete a single location by ID.
- `ATCF_Locations::delete_for_term( int $term_id, string $taxonomy )` — Delete all locations for a term.
- `ATCF_Locations::normalize_address_line1( string $line )` — DIY normalization for address_line (line 1). Used when the Census-returned form is not yet available.
- `ATCF_Locations::normalize_address_line2( string $line )` — DIY normalization for address_line2 (line 2): expands secondary-unit abbreviations such as Apt and Ste.
- `ATCF_Locations::set_normalized_address( int $id, string $normalized_street )` — Update a location's normalized address_line from the Census-returned street form.
- `ATCF_Locations::set_geocode_result( int $id, string $status, ?float $lat = null, ?float $lng = null )` — Mark a location's geocode_status and optionally set coordinates.
- `ATCF_Locations::get_pending_geocode_ids( int $limit = 9999 )` — Return IDs of pending US locations (no lat/lng, geocode_status = 'pending').
- `ATCF_Locations::count_non_us_without_coords()` — Count non-US locations that have no coordinates. Used to generate the post-import admin notice.
- `ATCF_Locations::locations_match( object $a, object $b )` — Compare two location rows and determine whether they represent the same place. Address matching includes the normalized second line; locations naming different suites never match by coordinates.
- `ATCF_Locations::find_terms_by_location( array $schema_locations ): array` — Local terms with a location matching any of the given Schema.org Place objects (from HyperTaxonomy's `htax_locations` REST field), by the Location Matching settings.
- `ATCF_Locations::different_suites( string $a, string $b ): bool` — Whether two normalized second address lines are both given and differ.
- `ATCF_Locations::delete_orphans()` — Delete location rows whose term_id no longer corresponds to a WordPress term.

### REST API (`includes/class-rest-api.php`)

REST API endpoints.

**`ATCF_REST_API`**

- `ATCF_REST_API::get_nearest_postal_code( WP_REST_Request $request )` — GET /atcf/v1/nearest-postal-code
- `ATCF_REST_API::format_term_locations( int $term_id )` — Return locations for a term formatted as Schema.org Place objects, ready for the htax_locations REST field on HyperTaxonomy term responses.

### Shortcodes (`includes/class-shortcodes.php`)

Frontend shortcodes.

**`ATCF_Shortcodes`**

- `ATCF_Shortcodes::apply_location_template( string $tpl, array $loc, string $unit, string $provider = '' )` — Substitute {placeholder} tokens in a location item template.
