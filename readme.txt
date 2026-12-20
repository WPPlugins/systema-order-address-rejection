=== Systema Order Address Rejection ===
Contributors: systemaobscura
Tags: woocommerce, orders, address, fraud, rejection
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 01.00.008
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically reject WooCommerce orders at checkout when the billing or shipping address matches a rejection list you control. Free, with no limits.

== Description ==

Systema Order Address Rejection blocks orders from addresses you never want to fulfil. When a customer places an order, their billing and shipping addresses are checked against your rejection list. If either matches, the order is created with a Rejected status, payment is not processed, and the customer is returned to the cart with your configured message.

You decide what goes on the list. Two common cases: the addresses of repeat chargeback customers, and freight-forwarder depots people use to reship regulated items overseas.

* Reject orders at checkout on a billing or shipping address match
* Unlimited addresses on the rejection list
* Add an address to the list in one click from any order screen
* Address matching that normalises lines and postcodes, so small formatting differences still match
* Configurable rejection reasons for the order screen
* A custom message shown to the customer on the cart page
* A full audit log of every rejection event
* Compatible with WooCommerce High-Performance Order Storage (HPOS)

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` and activate it, or install it from the Plugins screen.
2. Ensure WooCommerce is active.
3. Open **Systema > Address Rejection** to build your rejection list and set your customer message.

== Frequently Asked Questions ==

= Does this cost anything? =

No. The plugin is free, with every feature included and no cap on the number of rejection addresses.

= What happens to a matched order? =

It is created with a Rejected status, payment is not taken, and the customer is redirected to the cart with your configured message. The event is written to the audit log.

== Screenshots ==

1. Overview of the plugin and how address rejection works.
2. The rejection list of billing and shipping addresses that block checkout.
3. Audit log of every rejection and change to the list.
4. Settings for rejection reasons and the customer-facing message.

== Changelog ==


= 01.00.008 =
* Compliance: moved the shared Systema admin styles and scripts to properly enqueued asset files, normalised translation text domains, and the bug report form now states up front which site details it includes.

= 01.00.007 =
* Declared compatibility with the current WooCommerce version.

= 01.00.006 =
* Corrected on-screen and readme copy that referred to adding addresses manually in the Rejection List tab. Addresses are added from the order screen card; the Rejection List tab is where you review, search, and remove existing entries.

= 01.00.003 =
* Updated to current Systema plugin standards: WooCommerce HPOS and Cart/Checkout Blocks compatibility declared. Retired the unused licensing machinery (the plugin is free, with no gating).

= 01.00.002 =
* Released as a free plugin: address rejection now runs for every install with no licence requirement and no address limit.

= 01.00.001 =
* Initial release.
