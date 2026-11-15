---
title: Data Storage
parent: Architecture
nav_order: 4
---

# Data Storage
{: .no_toc }

As the Crow Flies keeps locations in two custom tables, and its settings and caches in options and transients. It uses no term, post or user meta. For what uninstalling removes, see [Locations & Settings](../user-guide/locations-settings.html#uninstalling).

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Tables

### `{prefix}atcf_locations`

One row per location. A term can have any number of locations. The [PHP API](../developer-reference/php-api.html#locations) reads and writes these rows; its [Return shapes](../developer-reference/php-api.html#return-shapes) say which columns callers get.

| Column | Type | Notes |
|---|---|---|
| `id` | `BIGINT UNSIGNED` | Primary key. |
| `term_id` | `BIGINT UNSIGNED` | The term the location belongs to. |
| `taxonomy` | `VARCHAR(32)` | The term's taxonomy. |
| `country` | `CHAR(2)` | ISO 3166-1 alpha-2 code. Defaults to `US`. |
| `label` | `VARCHAR(200)` | Optional name, such as a branch name. |
| `address_line` | `VARCHAR(255)` | Street address. |
| `address_line2` | `VARCHAR(255)` | Suite, apartment or floor. |
| `locality` | `VARCHAR(100)` | City or town. |
| `region` | `VARCHAR(50)` | State, province or region. |
| `postal_code` | `VARCHAR(10)` | Postal code. |
| `lat`, `lng` | `DECIMAL(10,7)` | Coordinates, or `NULL` when not known yet. |
| `geocode_status` | `VARCHAR(20)` | Where the coordinates came from: `NULL` when the user entered them, `pending` while waiting for geocoding, `matched` from the Census geocoder, `matched_nominatim` from OpenStreetMap, or `no_match` and `failed` when geocoding didn't succeed. |
| `normalized_address` | `VARCHAR(600)` | The address that identifies the location, and its only normalized form: country, postal code, normalized street and secondary key, joined by `\|` (`US\|62701\|77 oak avenue\|unit 200`). The street has no suite, and becomes the geocoder's standard form once geocoded. The secondary key is the identifier without its designator, wherever it was typed, such as `unit 200` for “Suite 200” or “#200”, with a building's level kept (`bldg c unit 200`). Empty when the country, postal code or street is missing. Two locations are at the same address when it is equal; matching terms by address also needs coordinates on both (`ATCF_Locations::build_normalized_address()`, `has_coordinates()`). |

Indexes: primary key on `id`; `term_taxonomy (term_id, taxonomy)`; `country_postal (country, postal_code)`; `normalized_address` (first 191 characters).

### `{prefix}atcf_postal_centroids`

The center point of each postal code, used to measure distance from a postal code.

| Column | Type | Notes |
|---|---|---|
| `country` | `CHAR(2)` | ISO 3166-1 alpha-2 code. |
| `postal_code` | `VARCHAR(10)` | Postal code. |
| `lat`, `lng` | `DECIMAL(10,7)` | Coordinates of the center point. |

Primary key: `(country, postal_code)`. US rows come from the bundled `data/postal-centroids.csv` or the Census ZCTA file. Other countries come from uploaded GeoNames files.

## Options

Settings, saved by Settings&nbsp;→ As the Crow Flies and described in [Locations & Settings](../user-guide/locations-settings.html#settings):

| Option | Type | Default |
|---|---|---|
| `atcf_enabled_taxonomies` | array | `['atcf_location']` |
| `atcf_location_post_types` | array | `['post']` |
| `atcf_distance_units` | string | `miles` |
| `atcf_location_match_mode` | string | `either` |
| `atcf_match_require_label_address` | boolean | `false` |
| `atcf_match_require_label_coords` | boolean | `false` |
| `atcf_location_match_radius` | number | `82` |
| `atcf_directions_provider` | string | `google` |
| `atcf_ip_geo_enabled` | boolean | `false` (off until an administrator enables it, since it sends visitor IP addresses to a third-party service) |
| `atcf_ip_geo_provider` | string | `freeipapi` |
| `atcf_ip_geo_ttl` | integer | `86400` |
| `atcf_fallback_location` | array | none |
| `atcf_share_locations` | boolean | `true` |
| `atcf_delete_on_uninstall` | boolean | `false` |

Kept by the plugin:

| Option | Value |
|---|---|
| `atcf_db_version` | Plugin version that last created or updated the tables; recorded only once both tables exist, so `ATCF_Activator::maybe_upgrade()` retries a failed creation. |
| `atcf_us_centroids_imported` | When the US centroids were last imported. |
| `atcf_us_centroids_enabled` | Whether US postal codes are used. |
| `atcf_country_centroids` | For each other country: its row count, import time and whether it's enabled. |
| `atcf_conflict_address`, `atcf_conflict_label`, `atcf_conflict_coords` | The last "Match existing rows by" choices for CSV import. |

## Transients

| Key | Holds | Expires |
|---|---|---|
| `atcf_locs_{term_id}` | A term's location rows. | A week; cleared when its locations change. |
| `atcf_countries_{md5(taxonomy)}` | Countries that have locations in a taxonomy, for the admin country filter. | A week; cleared when locations change. |
| `atcf_ip_{wp_hash(provider + ip)}` | An IP geolocation result. The key is a keyed hash, so the IP address can't be read back from it. | After `atcf_ip_geo_ttl` seconds, or 5 minutes when the lookup failed. |

## Cron event

| Event | Schedule | Runs |
|---|---|---|
| `atcf_geocode_pending` | Hourly | Sends locations with `pending` status to the Census geocoder in batches, then to OpenStreetMap Nominatim for any it can't match. |
| `atcf_import_us_centroids` | Once | Scheduled on network activation (and for sites created while the plugin is network-active): imports the bundled US postal centroids into that site's table. |
