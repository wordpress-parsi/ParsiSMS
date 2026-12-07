=== ParsiSMS ===
Contributors: saeedfard, wordpress-parsi
Tags: sms, woocommerce, kavenegar, پیامک, order notification
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pattern-based SMS notifications for WooCommerce orders through Iranian SMS gateways. Free, lightweight, one settings page.

== Description ==

ParsiSMS sends WooCommerce order notifications by SMS using approved patterns (templates), which is how service messages are sent in Iran.

**What it does**

* SMS to the customer on any order status, including custom statuses.
* SMS to the customer with the postal tracking code, from the order screen.
* SMS to store managers (several numbers) for new orders, low stock and out of stock.
* Send any configured message manually from the order screen.
* Test each message with real data from your latest order or product.
* One log of every message with the raw gateway request and response, search and filters.
* Shows connection status and panel balance.

**Built to stay light**

* Messages are sent in the background with Action Scheduler (bundled with WooCommerce), so checkout never waits for the SMS gateway. Failed connections are retried automatically.
* Each event is sent once per order, so hooks firing twice never send duplicates.
* No queries outside the plugin's own page. Logs older than 90 days are removed automatically.
* Compatible with High-Performance Order Storage (HPOS).

**Gateways**

* Kavenegar (verify/lookup pattern API). More gateways can be added with the `parsisms_gateways` filter.

**Kavenegar patterns**

ParsiSMS reads the approved templates from your Kavenegar account. Pick a template for each message and the plugin shows only the tokens that template uses (%token, %token2, %token3, %token10, %token20), with a live preview filled with your latest order. Kavenegar does not allow spaces in %token, %token2 and %token3, so spaces in those values (for example a customer's name) are sent as zero-width non-joiners.

== External services ==

This plugin connects to the Kavenegar SMS API (https://api.kavenegar.com) to send SMS messages. It is required for the plugin to work; nothing is sent until you enter your own Kavenegar API key.

* **What is sent and when:** when an enabled order event happens (order status change, tracking code, new order, low or out of stock) or when you send a message manually or as a test, the plugin sends your API key, the recipient's mobile number, the template name and the template values you chose (for example the customer's name, order number, order total, date, status, tracking code, product name or site name).
* **Account requests:** when you save the API key, open the plugin's settings page or refresh the template list, the plugin sends your API key to read your account balance and your template list. No customer data is sent in these requests.
* Service provider: Kavenegar — https://kavenegar.com/
* API documentation: https://kavenegar.com/rest.html
* Terms of service and privacy policy: https://kavenegar.com/ (accepted when you create your Kavenegar account)

== Privacy ==

Sent messages are logged on your site (mobile number, template, values, gateway response) and deleted automatically after 90 days. The plugin adds a suggested paragraph to your site's privacy policy page under Settings → Privacy.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to WooCommerce → ParsiSMS and save your Kavenegar API key.
3. Create the templates you need in your Kavenegar panel and wait for approval.
4. In Notifications, turn on the messages you need, pick a template for each and choose what goes in each token.
5. Use "Test with latest order" to see each message on your phone.

== Frequently Asked Questions ==

= Can I send free text instead of a pattern? =

No. Free text needs a dedicated service line, which is hard to get. Patterns work with every panel.

= Where does the customer number come from? =

The order's billing phone, then the shipping phone. Numbers are normalized to 09xxxxxxxxx.

= A status changed twice but the customer got only one SMS. =

Each event is sent once per order to prevent duplicates. Use "Send a message now" in the order screen to send it again.

== Developers ==

* `parsisms_gateways` — register gateway classes (extend `ParsiSMS_Gateway`).
* `parsisms_events` — add or change events.
* `parsisms_variables` / `parsisms_variable_values` — add variables.
* `parsisms_new_order_statuses` — statuses that trigger the admin "new order" SMS.
* `parsisms_customer_phone`, `parsisms_normalize_phone`, `parsisms_log_retention_days`.

== Changelog ==

= 1.0.0 =
* First public release: Kavenegar gateway with templates loaded from your account, customer messages for every order status, postal tracking code, manager messages for new orders and low or out-of-stock products, live preview and per-message test, background sending with retries, and a searchable SMS log.
