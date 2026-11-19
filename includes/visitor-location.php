<?php
/**
 * The visitor's location: from the site's CDN, IP geolocation, or the fallback location.
 *
 * @package AsCrowFlies
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the visitor's location as reported by the site's CDN in request headers.
 *
 * Cloudflare adds CF-IPLatitude / CF-IPLongitude (plus CF-IPCountry and
 * CF-Postal-Code) when its "Add visitor location headers" managed transform is on.
 * No third party is contacted, so this is used even when IP geolocation is disabled.
 * Other CDNs can be mapped with the atcf_cdn_location filter.
 *
 * @since 1.0.0
 * @return array{lat: float, lng: float, country: string, postal_code: string}|null
 */
function atcf_get_cdn_location(): ?array {
	$location = null;
	$lat      = isset( $_SERVER['HTTP_CF_IPLATITUDE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPLATITUDE'] ) ) : '';
	$lng      = isset( $_SERVER['HTTP_CF_IPLONGITUDE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPLONGITUDE'] ) ) : '';
	if ( is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180 ) {
		$location = array(
			'lat'         => (float) $lat,
			'lng'         => (float) $lng,
			'country'     => strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '' ) ) ),
			'postal_code' => sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_POSTAL_CODE'] ?? '' ) ),
		);
	}

	/**
	 * Filter the visitor location taken from CDN request headers.
	 *
	 * @since 1.0.0
	 * @param array|null $location { lat, lng, country, postal_code } or null.
	 */
	$location = apply_filters( 'atcf_cdn_location', $location );
	return is_array( $location ) && isset( $location['lat'], $location['lng'] ) ? $location : null;
}

/**
 * Return the visitor's location for "near me" features — the one place the location
 * chain is defined, used by As the Crow Flies' shortcodes, blocks and REST endpoint and by
 * HyperTaxonomy's near:me searches.
 *
 * Order (most precise / most explicitly given first):
 *   1. 'browser'  — coordinates the page's script sent with the request
 *                   (_atcf_lat / _atcf_lng; see atcfGeo.getBrowserLocation()),
 *   2. 'cdn'      — the site's CDN location headers (no third party involved),
 *   3. 'ip'       — the IP geolocation provider (when enabled in settings),
 *   4. 'fallback' — the "Fallback location" setting.
 * A place the visitor typed (postal code, term) is not part of the chain: callers use it
 * instead of calling this. The 'source' key tells callers which step answered, e.g. to
 * tell the visitor that results are near the fallback location.
 *
 * @since 1.0.0
 * @param bool $include_request Whether to consider coordinates sent with the request.
 * @return array{lat: float, lng: float, country: string, postal_code: string, source: string}|null
 *         null when no step answers.
 */
function atcf_get_visitor_location( bool $include_request = true ): ?array {
	if ( $include_request && isset( $_REQUEST['_atcf_lat'], $_REQUEST['_atcf_lng'] )
		&& is_numeric( $_REQUEST['_atcf_lat'] ) && is_numeric( $_REQUEST['_atcf_lng'] )
		&& ATCF_Distance::is_valid_coordinate( (float) $_REQUEST['_atcf_lat'], (float) $_REQUEST['_atcf_lng'] ) ) {
		return array(
			'lat'         => (float) $_REQUEST['_atcf_lat'],
			'lng'         => (float) $_REQUEST['_atcf_lng'],
			'country'     => '',
			'postal_code' => '',
			'source'      => 'browser',
		);
	}
	$cdn = atcf_get_cdn_location();
	if ( $cdn ) {
		return $cdn + array( 'source' => 'cdn' );
	}
	$ip = atcf_get_ip_location();
	if ( $ip ) {
		return $ip + array( 'source' => 'ip' );
	}
	$fallback = get_option( 'atcf_fallback_location', array() );
	if ( is_array( $fallback ) && isset( $fallback['lat'], $fallback['lng'] ) ) {
		return array(
			'lat'         => (float) $fallback['lat'],
			'lng'         => (float) $fallback['lng'],
			'country'     => '',
			'postal_code' => '',
			'source'      => 'fallback',
		);
	}
	return null;
}

/**
 * Return the visitor's approximate location from their IP address.
 *
 * Uses the site's CDN location headers when present (atcf_get_cdn_location()), otherwise
 * the configured provider (FreeIPAPI by default — free, no key required). Provider
 * results are cached in a WordPress transient keyed by the visitor's IP. Returns null
 * when neither is available: IP geolocation disabled in settings, the IP cannot be
 * determined (e.g. a private address), or the API call fails.
 *
 * @since 1.0.0
 * @return array{lat: float, lng: float, country: string, postal_code: string}|null
 */
function atcf_get_ip_location(): ?array {
	$cdn = atcf_get_cdn_location();
	if ( $cdn ) {
		return $cdn;
	}
	if ( ! get_option( 'atcf_ip_geo_enabled', false ) ) {
		return null;
	}

	$ip_headers = apply_filters( 'atcf_ip_headers', array( 'REMOTE_ADDR' ) );
	$ip         = '';
	foreach ( $ip_headers as $header ) {
		$val = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ?? '' ) );
		if ( '' !== $val && filter_var( $val, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			$ip = $val;
			break;
		}
	}
	if ( '' === $ip ) {
		return null;
	}

	$provider = (string) get_option( 'atcf_ip_geo_provider', 'freeipapi' );
	// An IPv6 visitor is cached by their /64 network: one client can use any address in
	// it, and without this each one would cost a provider call and a cache row.
	$cache_ip = $ip;
	$packed   = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
	if ( false !== $packed ) {
		$cache_ip = (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );
	}
	// A keyed hash: a plain hash of an IPv4 address is easy to reverse, and the key is
	// stored in wp_options for the cache lifetime.
	$cache_key = 'atcf_ip_' . wp_hash( $provider . '|' . $cache_ip );
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached ?: null;
	}

	switch ( $provider ) {
		case 'ipapi':
			$url = 'https://ipapi.co/' . rawurlencode( $ip ) . '/json/';
			break;
		case 'ipwho':
			$url = 'https://ipwho.is/' . rawurlencode( $ip );
			break;
		default:
			$url = 'https://freeipapi.com/api/json/' . rawurlencode( $ip );
			break;
	}

	$response = wp_remote_get( $url, array( 'timeout' => 3 ) );

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		set_transient( $cache_key, array(), 300 );
		return null;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );

	// Provider-specific error signals.
	if ( ! empty( $body['error'] ) || ( isset( $body['success'] ) && ! $body['success'] ) ) {
		set_transient( $cache_key, array(), 300 );
		return null;
	}

	if ( ! isset( $body['latitude'], $body['longitude'] )
		|| ! is_numeric( $body['latitude'] ) || ! is_numeric( $body['longitude'] )
		|| ! ATCF_Distance::is_valid_coordinate( (float) $body['latitude'], (float) $body['longitude'] ) ) {
		set_transient( $cache_key, array(), 300 );
		return null;
	}

	// FreeIPAPI uses 'countryCode'/'zipCode'; ipapi.co and ipwho.is use 'country_code'/'postal'.
	$country     = 'freeipapi' === $provider ? ( $body['countryCode'] ?? 'US' ) : ( $body['country_code'] ?? 'US' );
	$postal_code = 'freeipapi' === $provider ? ( $body['zipCode'] ?? '' ) : ( $body['postal'] ?? '' );

	$result = array(
		'lat'         => (float) $body['latitude'],
		'lng'         => (float) $body['longitude'],
		'country'     => strtoupper( sanitize_text_field( $country ) ),
		'postal_code' => sanitize_text_field( $postal_code ),
	);

	$ttl = (int) get_option( 'atcf_ip_geo_ttl', 86400 );
	set_transient( $cache_key, $result, $ttl );
	return $result;
}
