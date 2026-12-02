<?php
/**
 * The USPS OAuth token.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'ABSPATH' ) || exit;

/**
 * A cached OAuth2 client-credentials token for apis.usps.com.
 *
 * The transient key includes a hash of the credentials, so changing the
 * client secret invalidates its token by construction rather than by
 * remembering to clear a cache. Tokens are stored a minute short of
 * their stated lifetime — enough slack for a request already in flight.
 * A failed token request is never cached.
 */
class GMCSF_Token {

	const TOKEN_URL = 'https://apis.usps.com/oauth2/v3/token';

	/**
	 * Fetch (or reuse) an access token.
	 *
	 * @param string $client_id     OAuth client id.
	 * @param string $client_secret OAuth client secret.
	 * @param bool   $force_refresh Bypass the cache and mint a new token.
	 * @return string The access token, or an empty string when authentication failed.
	 */
	public function token( $client_id, $client_secret, $force_refresh = false ) {
		if ( '' === $client_id || '' === $client_secret ) {
			return '';
		}

		$key = 'gmcsf_token_' . md5( $client_id . '|' . $client_secret );

		if ( $force_refresh ) {
			delete_transient( $key );
		} else {
			$cached = get_transient( $key );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array(
					'grant_type'    => 'client_credentials',
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$json  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$token = is_array( $json ) && isset( $json['access_token'] ) && is_string( $json['access_token'] ) ? $json['access_token'] : '';
		if ( '' === $token ) {
			return '';
		}

		$lifetime = is_array( $json ) && isset( $json['expires_in'] ) ? (int) $json['expires_in'] : 3600;
		set_transient( $key, $token, max( 60, $lifetime - 60 ) );

		return $token;
	}
}
