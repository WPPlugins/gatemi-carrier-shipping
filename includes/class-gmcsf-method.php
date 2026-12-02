<?php
/**
 * The shipping method.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'ABSPATH' ) || exit;

/**
 * The "USPS (Gatemi)" zone method. A zone instance is asked for exactly
 * one thing — its title. Credentials and the ship-from ZIP live once, on
 * the plugin's settings screen, and are used by every zone; putting them
 * on the instance is the configuration sprawl the full edition exists
 * to avoid, and the free edition follows the same rule.
 */
class GMCSF_Method extends WC_Shipping_Method {

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Instance id.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'gmcsf_usps';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'USPS (Gatemi)', 'gatemi-carrier-shipping' );
		$this->method_description = __( 'Live USPS rates with your own USPS account — the cheapest service that can carry the order. Credentials live under WooCommerce → Carrier Shipping.', 'gatemi-carrier-shipping' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

		$this->instance_form_fields = array(
			'title' => array(
				'title'   => __( 'Method title', 'gatemi-carrier-shipping' ),
				'type'    => 'text',
				'default' => __( 'USPS', 'gatemi-carrier-shipping' ),
			),
		);
		$this->title                = (string) $this->get_option( 'title', __( 'USPS', 'gatemi-carrier-shipping' ) );
	}

	/**
	 * Quote the package.
	 *
	 * @param array $package WooCommerce shipping package.
	 */
	public function calculate_shipping( $package = array() ) {
		$rate = ( new GMCSF_Usps() )->cheapest( (array) $package );
		if ( null === $rate ) {
			return; // No configured account, no priceable service — no rate, no guess.
		}

		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => '' !== $this->title ? $this->title . ' — ' . $rate['label'] : $rate['label'],
				'cost'    => $rate['cost'],
				'package' => $package,
			)
		);
	}
}
