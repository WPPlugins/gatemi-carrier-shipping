<?php
/**
 * The settings screen.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'ABSPATH' ) || exit;

/**
 * One screen under WooCommerce → Carrier Shipping: the USPS credentials
 * and ship-from ZIP, entered once and used by every shipping zone.
 *
 * Every field on this screen is a real, editable setting of this
 * plugin's own. A separate plugin — Gatemi Carrier Shipping for
 * WooCommerce, sold on gatemi.com — carries more carriers and more
 * options; it is described at the foot of the screen in plain text, with
 * a link.
 *
 * The client secret is never rendered: a mask stands in, and a
 * submitted mask (or an empty field) means "unchanged".
 */
class GMCSF_Admin {

	const SCREEN_SLUG = 'gmcsf-settings';
	const NONCE       = 'gmcsf_save_settings';
	const SECRET_MASK = '••••••••••••';
	const UPGRADE_URL = 'https://gatemi.com/plugins/carrier-shipping-for-woocommerce/';

	/**
	 * Wire the screen.
	 */
	public function register_hooks() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_screen_style' ) );
		add_action( 'admin_init', array( $this, 'maybe_save' ) );
	}

	/**
	 * Register the submenu screen.
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Carrier Shipping', 'gatemi-carrier-shipping' ),
			__( 'Carrier Shipping', 'gatemi-carrier-shipping' ),
			'manage_woocommerce',
			self::SCREEN_SLUG,
			array( $this, 'render_screen' )
		);
	}

	/**
	 * Persist the form (POST → redirect → GET).
	 */
	public function maybe_save() {
		// The saved notice renders on this plugin's own screen only. The flag
		// is set by our own redirect, which always lands on this screen, so a
		// request carrying it anywhere else in wp-admin was not one of ours —
		// a notice that could be summoned onto any admin page by a query
		// string is the site-wide shape Guideline 11 is about.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display flags set by our own redirect; nothing is changed by them.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::SCREEN_SLUG === $page && isset( $_GET['gmcsf-saved'] ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-success is-dismissible"><p>';
					esc_html_e( 'Settings saved.', 'gatemi-carrier-shipping' );
					echo '</p></div>';
				}
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_POST['gmcsf_form'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}

		$stored = get_option( GMCSF_Usps::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		// The secret is kept as typed apart from markup and surrounding
		// whitespace, which no secret contains; it is never output.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified just above.
		$client_id  = isset( $_POST['gmcsf_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['gmcsf_client_id'] ) ) : '';
		$secret     = isset( $_POST['gmcsf_client_secret'] ) ? trim( wp_strip_all_tags( wp_unslash( $_POST['gmcsf_client_secret'] ) ) ) : '';
		$origin_zip = isset( $_POST['gmcsf_origin_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['gmcsf_origin_zip'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$settings = array(
			'client_id'     => $client_id,
			// The mask (or nothing) means "keep the stored secret".
			'client_secret' => ( '' === $secret || self::SECRET_MASK === $secret ) ? (string) ( $stored['client_secret'] ?? '' ) : $secret,
			'origin_zip'    => substr( (string) preg_replace( '/[^0-9]/', '', $origin_zip ), 0, 5 ),
		);

		update_option( GMCSF_Usps::OPTION, $settings );

		wp_safe_redirect( add_query_arg( 'gmcsf-saved', '1', admin_url( 'admin.php?page=' . self::SCREEN_SLUG ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public function render_screen() {
		$usps = new GMCSF_Usps();
		?>
		<div class="wrap gmcsf-settings">
			<h1><?php esc_html_e( 'Carrier Shipping', 'gatemi-carrier-shipping' ); ?></h1>
			<p>
				<?php esc_html_e( 'Live USPS rates with your own USPS account: create a free app in the USPS Developer Portal (developer.usps.com), paste its credentials here once, then add the "USPS (Gatemi)" method to any shipping zone. Shoppers see the cheapest USPS service that can carry their order.', 'gatemi-carrier-shipping' ); ?>
			</p>

			<form method="post">
				<?php wp_nonce_field( self::NONCE ); ?>
				<input type="hidden" name="gmcsf_form" value="1" />
				<table class="form-table"><tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'USPS consumer key', 'gatemi-carrier-shipping' ); ?></th>
						<td><input type="text" name="gmcsf_client_id" value="<?php echo esc_attr( $usps->setting( 'client_id' ) ); ?>" class="regular-text" autocomplete="off" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'USPS consumer secret', 'gatemi-carrier-shipping' ); ?></th>
						<td>
							<input type="password" name="gmcsf_client_secret" value="<?php echo esc_attr( '' === $usps->setting( 'client_secret' ) ? '' : self::SECRET_MASK ); ?>" class="regular-text" autocomplete="new-password" />
							<p class="description"><?php esc_html_e( 'Never shown again after saving. Leave the mask in place to keep the stored secret.', 'gatemi-carrier-shipping' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ship-from ZIP code', 'gatemi-carrier-shipping' ); ?></th>
						<td>
							<input type="text" name="gmcsf_origin_zip" value="<?php echo esc_attr( $usps->setting( 'origin_zip' ) ); ?>" placeholder="<?php echo esc_attr( $usps->origin_zip() ); ?>" maxlength="5" class="gmcsf-zip" />
							<p class="description"><?php esc_html_e( 'Five digits. Left empty, the store address is used.', 'gatemi-carrier-shipping' ); ?></p>
						</td>
					</tr>
				</tbody></table>
				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'gatemi-carrier-shipping' ); ?></button></p>
			</form>
			<div class="card gmcsf-more">
				<h2><?php esc_html_e( 'Shipping with more than USPS', 'gatemi-carrier-shipping' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Gatemi Carrier Shipping for WooCommerce is a separate plugin, sold on gatemi.com, for shops that quote more than one carrier. It adds:', 'gatemi-carrier-shipping' ); ?></p>
				<ul class="gmcsf-more-list">
					<li class="gmcsf-more-row"><?php esc_html_e( 'UPS, FedEx, Australia Post and Canada Post beside USPS, each on your own carrier account', 'gatemi-carrier-shipping' ); ?></li>
					<li class="gmcsf-more-row"><?php esc_html_e( 'A full ship-from address rather than a ZIP code alone', 'gatemi-carrier-shipping' ); ?></li>
					<li class="gmcsf-more-row"><?php esc_html_e( 'Every quoted service offered, with a catalog to rename them and add markups', 'gatemi-carrier-shipping' ); ?></li>
					<li class="gmcsf-more-row"><?php esc_html_e( 'Combined-weight packing and a box catalog in your own units', 'gatemi-carrier-shipping' ); ?></li>
					<li class="gmcsf-more-row"><?php esc_html_e( 'Retail counter pricing, insurance and signature confirmation', 'gatemi-carrier-shipping' ); ?></li>
					<li class="gmcsf-more-row"><?php esc_html_e( 'A log of every carrier request', 'gatemi-carrier-shipping' ); ?></li>
				</ul>
				<p><a class="button" href="<?php echo esc_url( self::UPGRADE_URL ); ?>"><?php esc_html_e( 'See Gatemi Carrier Shipping for WooCommerce', 'gatemi-carrier-shipping' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Enqueue the settings screen's stylesheet, on this screen only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_screen_style( $hook_suffix = '' ) {
		if ( false === strpos( (string) $hook_suffix, 'gmcsf-settings' ) ) {
			return;
		}
		wp_enqueue_style( 'gmcsf-admin', plugins_url( 'assets/css/admin.css', GMCSF_PLUGIN_FILE ), array(), GMCSF_VERSION );
	}
}
