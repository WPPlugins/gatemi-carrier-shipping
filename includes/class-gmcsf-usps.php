<?php
/**
 * The USPS rate engine.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'ABSPATH' ) || exit;

/**
 * Quotes a WooCommerce package against USPS Shipping Options v3
 * (apis.usps.com), and answers with the single cheapest service that can
 * carry the whole order.
 *
 * Packing is deliberately per item: every unit of every cart line is its
 * own parcel — no box catalog, no combining (the full edition's packing
 * strategies). A mail class only counts when USPS priced it for every
 * parcel, otherwise the shopper would be quoted a price that cannot
 * carry their whole order. USPS quotes in USD, so a store selling in any
 * other currency gets no rate rather than a number in the wrong
 * currency. Successful quotes are cached for ten minutes; failures are
 * never cached.
 */
class GMCSF_Usps {

	const OPTION    = 'gmcsf_settings';
	const RATES_URL = 'https://apis.usps.com/shipments/v3/options/search';
	const CACHE_TTL = 600;

	/**
	 * Token provider.
	 *
	 * @var GMCSF_Token
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param GMCSF_Token|null $tokens Token provider.
	 */
	public function __construct( $tokens = null ) {
		$this->tokens = $tokens instanceof GMCSF_Token ? $tokens : new GMCSF_Token();
	}

	/**
	 * A stored setting.
	 *
	 * @param string $key     Setting key.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public function setting( $key, $fallback = '' ) {
		$settings = get_option( self::OPTION, array() );
		return is_array( $settings ) && isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Whether the plugin is configured enough to quote at all.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->setting( 'client_id' ) && '' !== $this->setting( 'client_secret' ) && '' !== $this->origin_zip();
	}

	/**
	 * The five-digit ship-from ZIP: the plugin's own setting, or the
	 * store address WooCommerce already knows.
	 *
	 * @return string
	 */
	public function origin_zip() {
		$zip = $this->setting( 'origin_zip' );
		if ( '' === $zip ) {
			$zip = (string) get_option( 'woocommerce_store_postcode', '' );
		}
		return substr( (string) preg_replace( '/[^0-9]/', '', $zip ), 0, 5 );
	}

	/**
	 * The cheapest USPS rate for a package, or null.
	 *
	 * @param array $package WooCommerce shipping package.
	 * @return array{label:string,cost:float}|null
	 */
	public function cheapest( array $package ) {
		if ( ! $this->is_configured() ) {
			return null;
		}
		if ( 'USD' !== get_woocommerce_currency() ) {
			return null; // USPS prices in USD; a converted guess is a lie.
		}

		$destination = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
		$country     = strtoupper( (string) ( $destination['country'] ?? '' ) );
		$postcode    = (string) ( $destination['postcode'] ?? '' );
		if ( '' === $country || ( 'US' === $country && '' === $postcode ) ) {
			return null;
		}

		$parcels = $this->pack( $package );
		if ( array() === $parcels ) {
			return null;
		}

		$cache_key = 'gmcsf_rates_' . md5( wp_json_encode( array( $this->origin_zip(), $country, $postcode, $parcels ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['label'], $cached['cost'] ) ) {
			return $cached;
		}

		$totals = $this->quote_parcels( $parcels, $country, $postcode );
		if ( array() === $totals ) {
			return null; // Failures are never cached.
		}

		asort( $totals );
		$mail_class = (string) array_key_first( $totals );
		$rate       = array(
			'label' => $this->service_label( $mail_class ),
			'cost'  => round( (float) $totals[ $mail_class ], 2 ),
		);

		set_transient( $cache_key, $rate, self::CACHE_TTL );

		return $rate;
	}

	/**
	 * Per-item packing: every unit of every line is one parcel.
	 *
	 * A product with no weight makes the whole package unquotable — no
	 * parcels, so no rate — because USPS prices by weight and flooring an
	 * unweighed product to a tenth of a pound quotes it as a feather. Missing
	 * dimensions are floored instead: they do not drive the price the way a
	 * weight does.
	 *
	 * @param array $package WooCommerce shipping package.
	 * @return array<int,array{weight:float,length:float,width:float,height:float,value:float}>
	 */
	public function pack( array $package ) {
		$parcels  = array();
		$contents = isset( $package['contents'] ) && is_array( $package['contents'] ) ? $package['contents'] : array();

		foreach ( $contents as $item ) {
			$product = is_array( $item ) ? ( $item['data'] ?? null ) : null;
			if ( ! is_object( $product ) || ( method_exists( $product, 'needs_shipping' ) && ! $product->needs_shipping() ) ) {
				continue;
			}
			if ( (float) $product->get_weight() <= 0 ) {
				return array();
			}
			$quantity = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$parcel   = array(
				'weight' => max( 0.1, $this->to_pounds( (float) $product->get_weight() ) ),
				'length' => max( 1.0, $this->to_inches( (float) $product->get_length() ) ),
				'width'  => max( 1.0, $this->to_inches( (float) $product->get_width() ) ),
				'height' => max( 1.0, $this->to_inches( (float) $product->get_height() ) ),
				'value'  => round( (float) $product->get_price(), 2 ),
			);
			for ( $i = 0; $i < $quantity; $i++ ) {
				$parcels[] = $parcel;
			}
		}

		return $parcels;
	}

	/**
	 * Quote every parcel, keeping only mail classes priced for all of them.
	 *
	 * @param array  $parcels  Parcels from pack().
	 * @param string $country  Destination country code.
	 * @param string $postcode Destination postcode.
	 * @return array<string,float> mailClass => summed cost.
	 */
	private function quote_parcels( array $parcels, $country, $postcode ) {
		$token = $this->tokens->token( $this->setting( 'client_id' ), $this->setting( 'client_secret' ) );
		if ( '' === $token ) {
			return array();
		}

		$totals = array();
		$seen   = array();

		foreach ( $parcels as $parcel ) {
			$payload  = $this->build_payload( $parcel, $country, $postcode );
			$response = $this->post_rates( $payload, $token );

			if ( 401 === $response['code'] ) {
				$token    = $this->tokens->token( $this->setting( 'client_id' ), $this->setting( 'client_secret' ), true );
				$response = '' === $token ? $response : $this->post_rates( $payload, $token );
			}
			if ( 200 !== $response['code'] ) {
				return array();
			}

			foreach ( $this->prices_from( $response['json'] ) as $mail_class => $price ) {
				$totals[ $mail_class ] = ( $totals[ $mail_class ] ?? 0.0 ) + $price;
				$seen[ $mail_class ]   = ( $seen[ $mail_class ] ?? 0 ) + 1;
			}
		}

		$count = count( $parcels );
		foreach ( array_keys( $totals ) as $mail_class ) {
			if ( ( $seen[ $mail_class ] ?? 0 ) < $count ) {
				unset( $totals[ $mail_class ] ); // Not priced for every parcel.
			}
		}

		return $totals;
	}

	/**
	 * One Shipping Options request.
	 *
	 * @param array  $payload Request payload.
	 * @param string $token   Bearer token.
	 * @return array{code:int,json:array}
	 */
	private function post_rates( array $payload, $token ) {
		$response = wp_remote_post(
			self::RATES_URL,
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'code' => 0,
				'json' => array(),
			);
		}

		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'json' => is_array( $json ) ? $json : array(),
		);
	}

	/**
	 * The Shipping Options request for one parcel.
	 *
	 * @param array  $parcel   One parcel from pack().
	 * @param string $country  Destination country code.
	 * @param string $postcode Destination postcode.
	 * @return array<string,mixed>
	 */
	public function build_payload( array $parcel, $country, $postcode ) {
		$payload = array(
			'pricingOptions'     => array(
				// Commercial pricing is what a store actually pays buying
				// postage online; the retail counter price is the paid
				// edition's option.
				array( 'priceType' => 'COMMERCIAL' ),
			),
			'originZIPCode'      => $this->origin_zip(),
			'packageDescription' => array(
				'weight'       => $parcel['weight'],
				'length'       => $parcel['length'],
				'width'        => $parcel['width'],
				'height'       => $parcel['height'],
				'packageValue' => $parcel['value'],
				'mailClass'    => 'ALL',
				// USPS prices from the mailing date; quoting for tomorrow
				// avoids a cutoff-time flip changing the price mid-checkout.
				'mailingDate'  => gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ),
			),
		);

		if ( 'US' === $country ) {
			$payload['destinationZIPCode'] = substr( (string) preg_replace( '/[^0-9]/', '', $postcode ), 0, 5 );
		} else {
			$payload['foreignPostalCode']      = $postcode;
			$payload['destinationCountryCode'] = $country;
		}

		return $payload;
	}

	/**
	 * Pull `mailClass => cheapest buyable price` out of a Shipping
	 * Options response. Bulk Open & Distribute and destination-entry
	 * rates — which require dropping a pallet at a USPS facility — are
	 * skipped rather than quoted and then not honoured.
	 *
	 * @param array $body Decoded response.
	 * @return array<string,float>
	 */
	public function prices_from( array $body ) {
		$prices = array();

		$shipping_options = $body['pricingOptions'][0]['shippingOptions'] ?? array();
		if ( ! is_array( $shipping_options ) ) {
			return $prices;
		}

		foreach ( $shipping_options as $shipping_option ) {
			$rate_options = is_array( $shipping_option ) ? ( $shipping_option['rateOptions'] ?? array() ) : array();
			if ( ! is_array( $rate_options ) ) {
				continue;
			}
			foreach ( $rate_options as $rate_option ) {
				if ( ! is_array( $rate_option ) ) {
					continue;
				}
				$rate = $rate_option['rates'][0] ?? null;
				if ( ! is_array( $rate ) ) {
					continue;
				}
				$mail_class = (string) ( $rate['mailClass'] ?? '' );
				if ( '' === $mail_class ) {
					continue;
				}
				if ( 'OPEN_AND_DISTRIBUTE' === (string) ( $rate['processingCategory'] ?? '' ) ) {
					continue;
				}
				if ( 'NONE' !== (string) ( $rate['destinationEntryFacilityType'] ?? 'NONE' ) ) {
					continue;
				}
				$price = (float) ( $rate_option['totalBasePrice'] ?? 0 );
				if ( $price <= 0 ) {
					continue;
				}
				if ( ! isset( $prices[ $mail_class ] ) || $price < $prices[ $mail_class ] ) {
					$prices[ $mail_class ] = $price;
				}
			}
		}

		return $prices;
	}

	/**
	 * A shopper-readable label for a mail class.
	 *
	 * @param string $mail_class USPS mail class.
	 * @return string
	 */
	public function service_label( $mail_class ) {
		$labels = array(
			'USPS_GROUND_ADVANTAGE'                     => __( 'USPS Ground Advantage', 'gatemi-carrier-shipping' ),
			'PRIORITY_MAIL'                             => __( 'USPS Priority Mail', 'gatemi-carrier-shipping' ),
			'PRIORITY_MAIL_EXPRESS'                     => __( 'USPS Priority Mail Express', 'gatemi-carrier-shipping' ),
			'MEDIA_MAIL'                                => __( 'USPS Media Mail', 'gatemi-carrier-shipping' ),
			'PARCEL_SELECT'                             => __( 'USPS Parcel Select', 'gatemi-carrier-shipping' ),
			'PRIORITY_MAIL_INTERNATIONAL'               => __( 'USPS Priority Mail International', 'gatemi-carrier-shipping' ),
			'PRIORITY_MAIL_EXPRESS_INTERNATIONAL'       => __( 'USPS Priority Mail Express International', 'gatemi-carrier-shipping' ),
			'FIRST-CLASS_PACKAGE_INTERNATIONAL_SERVICE' => __( 'USPS First-Class Package International', 'gatemi-carrier-shipping' ),
		);
		return isset( $labels[ $mail_class ] ) ? $labels[ $mail_class ] : 'USPS ' . ucwords( strtolower( str_replace( '_', ' ', $mail_class ) ) );
	}

	/**
	 * Store weight → pounds.
	 *
	 * @param float $weight Weight in the store's unit.
	 * @return float
	 */
	public function to_pounds( $weight ) {
		$factors = array(
			'kg'  => 2.20462,
			'g'   => 0.00220462,
			'lbs' => 1.0,
			'oz'  => 0.0625,
		);
		$unit    = (string) get_option( 'woocommerce_weight_unit', 'lbs' );
		return round( $weight * ( $factors[ $unit ] ?? 1.0 ), 3 );
	}

	/**
	 * Store dimension → inches.
	 *
	 * @param float $dimension Dimension in the store's unit.
	 * @return float
	 */
	public function to_inches( $dimension ) {
		$factors = array(
			'cm' => 0.393701,
			'm'  => 39.3701,
			'mm' => 0.0393701,
			'in' => 1.0,
			'yd' => 36.0,
		);
		$unit    = (string) get_option( 'woocommerce_dimension_unit', 'in' );
		return round( $dimension * ( $factors[ $unit ] ?? 1.0 ), 2 );
	}
}
