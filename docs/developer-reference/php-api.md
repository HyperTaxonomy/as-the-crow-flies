---
title: PHP API
parent: Developer Reference
nav_order: 2
---

# PHP API
{: .no_toc }

Functions and class methods for reading and changing locations, radius searches, postal-code centroids, directions links and the visitor's location. The `atcf_*` functions are stable wrappers meant for themes and other plugins; the `ATCF_Locations` and `ATCF_Distance` methods are what they wrap.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Locations

```php
// All locations for a term.
$locations = ATCF_Locations::get_for_term( int $term_id, string $taxonomy, array $args = [] );
// $args: country (string, ISO code filter), limit (int, 0 = all).

// Locations for several terms in one taxonomy.
$locations = ATCF_Locations::get_for_terms( array $term_ids, string $taxonomy, array $args = [] );

// All locations for one term by ID; no taxonomy needed, since term IDs are unique across taxonomies.
$locations = ATCF_Locations::get_by_term_id( int $term_id );
// Same row shape as get_for_term(), ordered by location ID.

// Locations for a term and everything under it, in one query: the term, its descendants
// (get_term_children()), minus $exclude_ids, plus $additional_ids, deduplicated. The two lists let a
// caller widen or narrow the scope without ATCF knowing why; HyperTaxonomy passes hidden terms to
// exclude and included terms to add.
$locations = ATCF_Locations::get_aggregated( int $term_id, string $taxonomy, array $exclude_ids = [], array $additional_ids = [] );
// Same row shape as get_for_term().

// Create, change or delete a location. insert() and update() return a WP_Error on failure.
$id = ATCF_Locations::insert( array $data );
// $data: term_id, taxonomy, label, address_line, address_line2, locality, region, postal_code, country, lat, lng.
$result = ATCF_Locations::update( int $id, array $data );
$deleted = ATCF_Locations::delete( int $id );

// All term IDs in a taxonomy that have at least one ATCF location. Cached (object cache,
// invalidated on atcf_location_changed; see Actions & Filters).
$term_ids = ATCF_Locations::cached_term_ids_with_locations( string $taxonomy );

// The other terms with a location at the same address as each location: exact address only
// (equal normalized_address, both with coordinates), from taxonomies with locations enabled, visible to the current
// user. Keyed by location ID; locations with no other terms are left out.
$terms_by_location = ATCF_Locations::terms_at_same_location( array $locations ); // WP_Term[] per location, by name
// The same for all of one term's locations, merged.
$terms = ATCF_Locations::terms_sharing_a_location( int $term_id ); // WP_Term[], by name

// A term's address identities (country, postal_code, address, address2), from the stored
// normalized_address of its locations that have coordinates.
$addresses = ATCF_Locations::get_normalized_addresses( int $term_id );

// A term's locations as Schema.org Place objects: the format of HyperTaxonomy's htax_locations
// REST field. Cached for the request; null when the term has no locations.
$places = ATCF_REST_API::format_term_locations( int $term_id );

// Whether location data may leave the site (Settings → Advanced → Share location data).
// When it may not, the functions for publishing return nothing: get_shared_by_term_id(),
// get_normalized_addresses() and format_term_locations(). Location rows shown to visitors
// go through for_visitors(), which then blanks the street address, postal code and
// coordinates.
$shared = ATCF_Options::shares_locations();
// get_by_term_id() rows, or [] when not shared or the term's taxonomy isn't enabled.
$rows   = ATCF_Locations::get_shared_by_term_id( int $term_id );
```

## Radius searches

```php
// Locations within a radius of a point.
$locations = ATCF_Distance::get_locations_within_radius(
    string $postal_code,   // or '' when lat/lng are in $args
    float  $radius,
    string $unit,          // 'miles' or 'km'
    array  $args           // taxonomy, term_id, term_ids[], country, lat, lng, limit, orderby
);
// Omit limit (or pass 0) for every location in the radius. orderby: 'distance', 'label', 'term_name'.

// Term IDs with a location within $radius of a postal code.
$term_ids = ATCF_Distance::get_term_ids_within_radius( string $postal_code, float $radius, string $unit = 'miles', string $taxonomy = '', string $country = 'US' );

// Is one location within $radius of a coordinate pair?
$near = ATCF_Distance::is_within_radius( $location, float $lat, float $lng, float $radius, string $unit = 'miles' );

// Distance of a row returned by a radius query (has distance_km / distance_miles).
$miles = ATCF_Distance::get_the_distance( $location, string $unit = 'miles' );     // float or null
echo esc_html( ATCF_Distance::the_distance( $location, string $unit = 'miles', string $less_than_one = '', string $one = '', string $more_than_one = '' ) );
// A human-readable distance ("less than a mile away", "about a mile away", "About 12 miles away"); pass the three
// strings to override the wording ($more_than_one is a sprintf pattern).
```

## Postal codes

```php
// Single centroid lookup.
$centroid = ATCF_Distance::get_centroid( string $postal_code, string $country );
// Returns ['lat' => float, 'lng' => float] or null.

// The nearest postal code to a coordinate pair.
$nearest = ATCF_Distance::get_nearest_postal_code( float $lat, float $lng, string $country = 'US', float $max_km = 0.0 );
// Returns ['postal_code', 'country', 'distance_km'] or null.

// Regex that validates a country's postal codes, anchored with ^ and $; null for countries without
// a known format. Match it against the uppercase input.
$pattern = ATCF_Distance::postal_code_format( string $country );   // e.g. 'CA' → '/^[A-Z]\d[A-Z]\s?\d[A-Z]\d$/'
if ( $pattern && preg_match( $pattern, strtoupper( $input ) ) ) { /* valid */ }
```

## Directions

```php
// Resolve the configured directions provider.
$provider = ATCF_Distance::resolve_provider( string $pref = '' );
// Returns 'google' | 'apple' | 'waze' | 'osm' | 'geo'.

// Build a directions URL for a location.
$url = ATCF_Distance::get_directions_url( object $location, string $provider );
```

## Visitor location

```php
// Visitor location for "near me" features — the single location chain:
// browser coordinates sent with the request (_atcf_lat / _atcf_lng) → CDN headers →
// IP geolocation → the Settings → Advanced "Fallback location". 'source' says which
// step answered; pass false to ignore request coordinates.
$loc = atcf_get_visitor_location( bool $include_request = true );
// Returns [..., 'source' => 'browser' | 'cdn' | 'ip' | 'fallback'] or null.
// Show a note when source is 'fallback' — the shortcodes and blocks do.

// IP geolocation for the current visitor: CDN location headers when present
// (atcf_get_cdn_location()), otherwise the configured provider (cached per IP).
$loc = atcf_get_ip_location();
// Returns ['lat' => float, 'lng' => float, 'country' => string, 'postal_code' => string] or null.

// Visitor location from CDN headers only (Cloudflare's CF-IPLatitude / CF-IPLongitude,
// or whatever the atcf_cdn_location filter supplies). No third party is contacted, so it
// is used even when IP geolocation is disabled.
$loc = atcf_get_cdn_location();
```

## HyperTaxonomy term groups

Expands HyperTaxonomy [term groups](https://hypertaxonomy.org/hypertaxonomy/user-guide/term-groups.html) into their member terms.

```php
// Expand HyperTaxonomy group IDs to member term IDs (returns [] when HyperTaxonomy is not active).
$term_ids = ATCF_HT_Integration::expand_groups( array $group_ids, string $taxonomy = '' );
// Pass '' for $taxonomy to expand across all location-enabled taxonomies.
```

## Return shapes

Lookups skip locations whose term can't be resolved with `get_term()`.

`get_for_term` returns an array of **row objects** (as queried with `$wpdb->get_results` in OBJECT mode) holding every column of the [locations table](../architecture/data-storage.html#prefixatcf_locations): `id`, `term_id`, `taxonomy`, `label`, `address_line`, `address_line2`, `locality`, `region`, `postal_code`, `country`, `lat`, `lng`, plus `normalized_address` and `geocode_status`. These rows do **not** carry distance fields.

`get_locations_within_radius` returns an array of **associative arrays** with the same location keys plus the computed fields `street_address`, `distance_km`, and `distance_miles`.
