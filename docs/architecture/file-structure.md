---
title: File Structure & Loading
parent: Architecture
nav_order: 1
---

# File Structure & Loading
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## File Structure

```
as-the-crow-flies/
├── as-the-crow-flies.php                       # Main plugin file: header, constants and bootstrap
├── LICENSE                                     # GPLv2
├── README.md                                   # Overview and documentation links
├── readme.txt                                  # WordPress.org readme
├── uninstall.php                               # Uninstall handler
├── assets/
│   ├── admin.css                               # As the Crow Flies — Admin styles
│   ├── admin.js                                # As the Crow Flies — Admin JS; warns before leaving forms marked data-atcf-unsaved-guard (settings tabs, location form) with unsaved changes
│   ├── editor.css                              # As the Crow Flies — Block editor styles
│   ├── frontend.css                            # As the Crow Flies — Frontend styles
│   └── frontend.js                             # As the Crow Flies — Frontend JS
├── blocks/
│   ├── location-finder/
│   │   ├── block.json                          # Block metadata: attributes, scripts and styles
│   │   ├── index.js                            # Block editor script (source, compiled into build/)
│   │   └── build/                              # Compiled block assets (committed; the plugin works without npm)
│   ├── nearest-location/
│   │   ├── block.json                          # Block metadata: attributes, scripts and styles
│   │   ├── index.js                            # Block editor script (source, compiled into build/)
│   │   └── build/                              # Compiled block assets (committed; the plugin works without npm)
│   ├── shared/
│   │   └── controls.js                         # Inspector controls the blocks share (source, compiled into each block's build/)
│   └── term-locations/
│       ├── block.json                          # Block metadata: attributes, scripts and styles
│       ├── index.js                            # Block editor script (source, compiled into build/)
│       └── build/                              # Compiled block assets (committed; the plugin works without npm)
├── data/
│   └── postal-centroids.csv                    # Bundled US postal code centroids, imported on activation
├── includes/
│   ├── class-activator.php                     # Plugin activation: table creation and initial data import.
│   ├── class-admin.php                         # Admin integration: term edit panel and term list column.
│   ├── class-blocks.php                        # Gutenberg block registration.
│   ├── class-csv.php                           # CSV import and export for location data.
│   ├── class-distance.php                      # Distance calculation, centroid lookup, coordinate validation, and public API.
│   ├── class-geocoder.php                      # US Census Geocoder batch integration and cron scheduling.
│   ├── class-ht-integration.php                # HyperTaxonomy integration — term merges and conversions, and group expansion.
│   ├── class-location-taxonomy.php             # The built-in Location taxonomy (atcf_location).
│   ├── class-locations-global.php              # Global Locations admin page — shown under Terms menu.
│   ├── class-location-ui.php                   # Parts shared by the two location screens: delete and bulk actions, table, forms, pagination.
│   ├── class-locations-page.php                # Per-term locations management page.
│   ├── class-locations.php                     # CRUD operations for term locations.
│   ├── class-log.php                           # Writes messages to the PHP error log.
│   ├── class-options.php                       # Safe changes to options that several requests may change at once.
│   ├── class-rest-api.php                      # REST API endpoints.
│   ├── class-settings-page.php                 # Plugin settings page — three tabs: General, Postal Codes, Advanced.
│   ├── class-shortcodes.php                    # Frontend shortcodes.
│   ├── class-upload.php                        # Checks file uploads; the one place $_FILES is read.
│   ├── class-wp-query.php                      # WP_Query integration — nested atcf_query parameter support.
│   └── visitor-location.php                    # The visitor's location: CDN headers, IP geolocation, fallback location.
└── languages/                                  # Translation template and translations; .mo and .json are build output
```

## Loading Sequence

### 1. Main file (`as-the-crow-flies.php`)

1. Define `ATCF_VERSION`, `ATCF_PLUGIN_FILE`, `ATCF_PLUGIN_DIR`, `ATCF_PLUGIN_URL` and `ATCF_LOCATION_TAXONOMY` (`atcf_location`, the built-in Location taxonomy's name; code uses the constant, not the name).
2. Load translations on `init`.
3. Require every class in `includes/`.
4. Register the activation and deactivation hooks.
5. Call `atcf_init()` on `plugins_loaded`.

### 2. `atcf_init()`

1. Register `ATCF_Location_Taxonomy` (the built-in Location taxonomy, registered on `init` while it is enabled), then `ATCF_WP_Query`, `ATCF_REST_API`, `ATCF_Shortcodes`, `ATCF_Blocks` and `ATCF_HT_Integration`.
2. Hook `atcf_location_changed`, so cached location data is cleared whenever locations change.
3. In admin requests, hook `ATCF_Activator::maybe_upgrade()` on `admin_init`, and register `ATCF_Admin` (which also adds the Settings link on the Plugins screen), `ATCF_Location_UI` (the delete and bulk actions both location screens send), `ATCF_Locations_Page`, `ATCF_Settings_Page` and `ATCF_Locations_Global`.
4. Register the geocoding cron callback (`ATCF_Geocoder::register_cron()`).
5. Hook `deleted_term` and `delete_term_taxonomy`, so a term's locations are removed when the term is.

### Activation and deactivation

- **Activation** (`ATCF_Activator::activate()`) gives administrators and editors the plugin's capability to change term locations, creates or updates both tables with `dbDelta()`, adds the default options (among them the enabled taxonomies, the Location taxonomy alone on a new install, and the post types it is used for), imports the bundled US postal code centroids, schedules `atcf_geocode_pending`, deletes locations whose terms no longer exist, and refreshes the rewrite rules for the Location taxonomy. On network activation it does this on every site of the network, except that each site imports its own copy of the centroids in the background (a one-off `atcf_import_us_centroids` cron event; the Postal Codes tab shows the import as pending until it has run), so activation takes the same time however many sites there are. `ATCF_Activator::initialize_new_site()` (`wp_initialize_site`) does the same for sites created while the plugin is network-active.
- **Deactivation** (`ATCF_Activator::deactivate()`) removes that capability, unschedules `atcf_geocode_pending` and a pending `atcf_import_us_centroids` import, and unregisters the Location taxonomy and refreshes the rewrite rules, so `/location/…` addresses stop working; tables and data are kept.
