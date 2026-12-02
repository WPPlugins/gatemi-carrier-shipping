=== Live Shipping Rates for WooCommerce – Gatemi ===
Contributors: gatemi
Tags: usps, shipping, shipping rates, live rates, woocommerce
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live USPS shipping rates at checkout with your own USPS account — the cheapest service for the order, quoted straight from apis.usps.com.

== Description ==

Real USPS prices at checkout, from your own USPS account:

* **Your account, your rates.** Create a free app in the [USPS Developer
  Portal](https://developer.usps.com/), paste its consumer key and
  secret once, and every shipping zone can quote USPS — no third-party
  proxy, no shared vendor key, no markup you didn't set.
* **The modern USPS API only** (OAuth2 + Shipping Options v3 on
  apis.usps.com) — not the retired Web Tools XML stack.
* **The cheapest service that can carry the whole order.** Every unit
  ships as its own parcel, a service only counts when USPS priced it
  for every parcel, and the shopper sees one honest price. Domestic and
  international.
* **Never a made-up number.** A store not selling in USD, an
  unconfigured account or an unpriceable order — including one holding
  a product with no weight — gets no rate rather than a guess. Successful quotes are cached for ten minutes; failures never
  are.
* Add the **USPS (Gatemi)** method to any WooCommerce shipping zone;
  the zone instance is asked for one thing — its title.

= Looking for more? =

[Gatemi Carrier Shipping for
WooCommerce](https://gatemi.com/plugins/carrier-shipping-for-woocommerce/)
is a separate plugin, sold on gatemi.com, that adds UPS, FedEx, Australia
Post and Canada Post beside USPS, offers every quoted service with a
per-service catalog, box packing with your own box catalog, markups,
insurance and signature services, retail pricing, and a log of every
carrier request.

== External services ==

This plugin connects to the USPS APIs (https://apis.usps.com) to fetch
an access token and live shipping prices. On each rate calculation it
sends your USPS API credentials, your ship-from ZIP code, the
shopper's destination ZIP/postal code and country, and each parcel's
weight, dimensions and declared value. No other data is sent, and
nothing is sent anywhere else — this plugin never contacts gatemi.com
or any other service. USPS's terms:
https://www.usps.com/business/web-tools-apis/ and privacy policy:
https://about.usps.com/who/legal/privacy-policy/.

== Frequently Asked Questions ==

= Where do I get credentials? =

Create a (free) app at https://developer.usps.com/ and copy its
consumer key and secret into WooCommerce → Carrier Shipping.

= Why is there no rate at checkout? =

The store must sell in USD from a US ship-from ZIP, the credentials
must be valid, and USPS must price every parcel in the order. When any
of those fails the method stays quiet rather than guessing.

== Screenshots ==

1. The settings screen: your USPS credentials and ship-from ZIP, entered once for every shipping zone.

== Changelog ==

= 1.0.0 =
* First release: live USPS rates on the modern REST API (OAuth2 and Shipping Options v3) with your own developer-portal credentials, every unit its own parcel, one offer — the cheapest service priced for every parcel — domestic and international, no rate at all rather than a wrong one when a parcel cannot be priced or the store is not in US dollars, quotes cached for ten minutes and failures never.
