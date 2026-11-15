---
title: REST API
parent: Developer Reference
nav_order: 4
---

# REST API
{: .no_toc }

Three read-only endpoints under `atcf/v1`. None of them needs authentication.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## `GET /wp-json/atcf/v1/visitor-location`

The visitor's location from the server side of the chain — CDN headers, IP geolocation, fallback location (`atcf_get_visitor_location( false )`). Response: `{ "location": { "lat", "lng", "country", "postal_code", "source" } | null }`, sent with `Cache-Control: private, no-store`. Used by `atcfGeo.getServerLocation()`.

## `GET /wp-json/atcf/v1/locations`

Location rows (addresses and coordinates) near a point. Not to be confused with `/wp-json/wp/v2/location`, the core REST route of the built-in Location taxonomy, which lists and edits Location terms like `/wp/v2/tags` does tags; posts carry their Location terms in a `location` field.

| Parameter | Type | Description |
|-----------|------|-------------|
| `postal_code` | string | Reference postal code. |
| `lat` / `lng` | float | Reference coordinates (alternative to postal code). |
| `country` | string | ISO country code; limits results to this country. Postal codes default to `US`. Coordinates aren't limited unless this is set. |
| `radius` | float | Search radius (default 10, up to 500). |
| `unit` | string | `miles` or `km` (default: the site's distance unit setting). |
| `term` | integer | Single term ID. |
| `term_ids[]` | integer[] | Multiple term IDs (e.g. `term_ids[]=1&term_ids[]=2`). Supersedes `term` when provided. |
| `taxonomy` | string | Taxonomy slug. |
| `limit` | integer | Maximum results (default 20, up to 100). |
| `orderby` | string | `distance`, `label`, or `term_name`. |
| `directions_provider` | string | `google` (default), `apple`, `osm`, `waze`, or `geo`. Provider used to build the `directions_url` in each result row; see [Directions](../user-guide/shortcodes-blocks.html#directions). |

## `GET /wp-json/atcf/v1/nearest-postal-code`

| Parameter | Type | Description |
|-----------|------|-------------|
| `lat` | float | Latitude. |
| `lng` | float | Longitude. |
| `country` | string | ISO country code (default `US`). |
| `max_km` | float | Optional. Return 404 when the nearest centroid is farther than this (km). `0`/omitted = no limit. |

Returns `{ "postal_code", "country", "distance_km" }` with the nearest centroid in the country (use `distance_km` to judge proximity), or a 404 when no centroids exist for that country or the nearest exceeds `max_km`.

## Privacy

`/atcf/v1/locations` leaves out locations of terms in taxonomies that aren't publicly viewable (unless the caller can manage that taxonomy's terms), and of terms HyperTaxonomy hides from the caller.

Settings&nbsp;→ Advanced&nbsp;→ **Share location data** decides whether the rows carry addresses. When it is off, `/atcf/v1/locations` still finds, filters and sorts locations by distance, but each row comes without its street address, postal code and coordinates (`address_line`, `address_line2` and `postal_code` are empty, `lat` and `lng` are `null`) and without directions links; the term, label, city, region, country and distance remain. The [Location Finder and Nearest Location blocks](../user-guide/shortcodes-blocks.html#blocks), shortcodes and the [Term Locations block](../user-guide/shortcodes-blocks.html#term-locations-block) show the same. Distances are then measured from each location's coordinates rounded to two decimal places (about 1&nbsp;km), so searching from several reference points can't narrow a location down further than that; results near the edge of the radius can differ by up to about 1&nbsp;km. `/atcf/v1/nearest-postal-code` never returns locations, only a postal code centroid near the coordinates given.
