=== ParsiSMS ===
Contributors: saeedfard, wordpress-parsi
Tags: sms, woocommerce, پیامک, kavenegar, melipayamak, farazsms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce order SMS through Iranian panels. Create and manage your panel's templates right from the plugin. Free, simple and very light.

== Description ==

ParsiSMS sends WooCommerce order notifications by SMS with approved patterns (templates), the way service messages are sent in Iran. It works with Kavenegar, MeliPayamak, IPPanel, Mediana and SMS.ir, and it is completely free: no Pro version, no locked features.

= Manage your templates without leaving WordPress =

Most SMS plugins leave the hardest part to you: write a template in the panel, wait for approval, copy its code, and learn how that panel writes its variables. ParsiSMS does this inside WordPress:

* **Create templates from the plugin.** Every message comes with a ready-made text that already follows your panel's rules: variables written the way the panel wants them, and your store name and address as fixed text. Edit it if you like and submit it to the panel in one click.
* **See the review status.** Each template shows whether it is waiting for approval, approved, or rejected, with the panel's reason. While a template waits, the page checks the panel again every minute, so there is nothing to refresh.
* **Fix or remove rejected templates.** Edit a rejected template and send it for review again, or delete it, without opening the panel. Only rejected templates can be deleted here, so a template your other services rely on is never removed by mistake.
* **Your approved templates are listed for you.** Pick one, and the plugin finds its variables, suggests what goes in each one, and shows a live preview filled with your latest order.

Creating templates works on Kavenegar, IPPanel, Mediana and SMS.ir. Editing and deleting rejected templates works on Kavenegar, IPPanel and SMS.ir, as far as each panel's API allows.

= Simple =

* One settings page under WooCommerce, in Persian.
* Choose your panel, enter its key, and you are connected. Mediana and IPPanel do not even need a sender line: messages go out on the panel's shared service line.
* Turn on the messages you want, pick a template, and test it on your own phone with your latest order.

= Light by design =

Unlike many SMS plugins, ParsiSMS does not slow your store down.

* **Nothing on your storefront.** No CSS or JavaScript is loaded on the public site; the plugin's files load only on its own settings page and on the order screen.
* **Checkout never waits for an SMS.** Messages are sent in the background with Action Scheduler, which comes with WooCommerce. A slow or unreachable panel never delays an order, and failed connections are retried automatically.
* **Its own log table.** Logs are kept in a dedicated table, not in WordPress's main tables, and entries older than 90 days are removed automatically.
* **Few requests to the panel.** The template list and the balance are cached.
* **Modern, lean code.** Plain JavaScript without jQuery or other libraries, prepared database queries, and support for WooCommerce High-Performance Order Storage (HPOS).

= Messages =

* To the customer on any order status, including custom statuses.
* To the customer with the postal tracking code, from the order screen.
* To store managers (several numbers) for new orders, low stock and out of stock.
* Any message can also be sent by hand from the order screen.
* Each message is sent once per order, so the same SMS never goes out twice.
* One log of every message with the panel's raw request and response, search and filters.

= SMS panels =

* **Kavenegar**: template list, create, edit and delete rejected templates.
* **IPPanel** (Edge API): template list, create, edit and delete rejected templates. Sender line optional.
* **Mediana**: template list, create, and fetch older templates by code. Sender line optional.
* **SMS.ir**: template list, create, edit and delete rejected templates.
* **Faraz SMS**: template list, create, edit and delete rejected templates. Sender line optional.
* **MeliPayamak** (shared service line): enter the template code and paste its text.

Need another panel? Ask for it in the support forum. Developers can add panels with the `parsisms_gateways` filter.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Go to WooCommerce → ParsiSMS, choose your SMS panel and enter its connection details.
3. On the Notifications tab, turn on the messages you need. For each one, pick an approved template, or use "Create a new template in the panel" and wait for approval.
4. Use "Test with latest order" to see each message on your phone.

= External services =

ParsiSMS connects to the one SMS panel you choose, to send your messages and to manage your templates. No other service is contacted, and nothing is sent until you enter your own credentials for that panel.

**What is sent, and when**

* **Sending a message:** when an enabled event happens (an order status change, a tracking code, a new order, low or out of stock), or when you send a message by hand or as a test, the plugin sends your credentials, the recipient's mobile number, the template code and the values you chose for it (for example the customer's name, order number, total, date, status, tracking code, product name or store name).
* **Your account:** when you save the settings, open the plugin's page, or refresh the template list, the plugin sends your credentials to read your balance and your template list. No customer data is sent.
* **Templates:** when you create or edit a template from the plugin, its title or name and its text are sent to the panel, together with your site's name and address where the panel asks for them. When you fetch a template by its code (Mediana) or delete a rejected template, its code or id is sent. No customer data is sent.

**The panels**

Each panel's terms and privacy policy apply to your use of it; you accept them when you open an account with that panel.

* **Kavenegar**: API at https://api.kavenegar.com (sending, balance, templates). Website, terms and privacy: https://kavenegar.com/. API documentation: https://kavenegar.com/rest.html
* **MeliPayamak**: API at https://rest.payamak-panel.com (sending, balance). Website: https://www.melipayamak.com/. Terms: https://www.melipayamak.com/rules/
* **IPPanel**: API at https://edge.ippanel.com (sending, balance, templates). Website, terms and privacy: https://ippanel.com/. API documentation: https://ippanelcom.github.io/Edge-Document/
* **Mediana**: API at https://api.mediana.ir (sending and balance under /sms/v1/, template list and creation under /plugins/v1/). Website, terms and privacy: https://mediana.ir/. API documentation: https://apidoc.mediana.ir/
* **SMS.ir**: API at https://api.sms.ir (sending, balance, templates). Website, terms and privacy: https://sms.ir/. API documentation: https://sms.ir/rest-api/
* **Faraz SMS**: API at https://api.iranpayamak.com (sending, balance, patterns). Website, terms and privacy: https://farazsms.com/. API documentation: https://docs.farazsms.com/

== Frequently Asked Questions ==

= Can I send free text instead of a template? =

No. Free text needs a dedicated service line, which is hard to get. Templates (patterns) work on every panel and are how service messages are sent in Iran.

= My template was rejected. What now? =

The rejection reason is shown under the template. Choose "Edit this template", fix the text, and submit it again; or create a new one. The ready-made texts already follow the rules panels usually ask for, such as naming your store as plain text rather than as a variable.

= I can't find an older Mediana template in the list. =

Mediana returns only its newest templates. Choose "Not in the list? Enter a pattern code…" and enter the code; the template is added to the list.

= Where does the customer's number come from? =

The order's billing phone, then the shipping phone. Numbers are normalized to 09xxxxxxxxx.

= A status changed twice but the customer got only one SMS. =

Each message is sent once per order to prevent duplicates. Use "Send a message now" on the order screen to send it again.

== Screenshots ==

1. Choose your SMS panel and enter only what it needs.
2. Turn on a message, pick an approved template and see a live preview with your latest order.
3. Create a template from the plugin with a ready-made text that follows your panel's rules.
4. The template's review status updates by itself; a rejected template shows the panel's reason and can be edited or deleted.
5. Every message in one log, with the panel's raw request and response.

== Privacy ==

Sent messages are logged on your site (mobile number, template, values, the panel's response) and deleted automatically after 90 days. The plugin adds a suggested paragraph to your site's privacy policy page under Settings → Privacy.

== Developers ==

* `parsisms_gateways`: register gateway classes (extend `ParsiSMS_Gateway`).
* `parsisms_events`: add or change events.
* `parsisms_variables` / `parsisms_variable_values`: add variables.
* `parsisms_new_order_statuses`: statuses that trigger the managers' "new order" SMS.
* `parsisms_customer_phone`, `parsisms_normalize_phone`, `parsisms_log_retention_days`.

== Changelog ==

= 1.1.0 =
* New: MeliPayamak, IPPanel, Mediana and SMS.ir, next to Kavenegar. Choose your panel on the Gateway tab; each one asks only for what it needs.
* New: create templates from the plugin on Kavenegar, IPPanel, Mediana and SMS.ir, starting from a ready-made text for each message that follows the panel's rules.
* New: each template's review status (waiting, approved, or rejected with the reason) is shown and checked again every minute while a template waits.
* New: edit rejected templates and send them for review again, or delete them (Kavenegar, IPPanel and SMS.ir).
* New: Mediana and IPPanel work without a sender line, using the panel's shared service line.
* New: fetch an older Mediana template by its code.
* New: character and SMS counter in the template editor.
* Improved: variables are matched to the right value more often, including names such as {{order_status}} or %order_total%.
* Improved: settings are kept per panel, so switching panels never loses your setup.
* Improved: clearer layout of each message's settings.
* Fixed: "Test with latest order" now shows its result next to the button.
* Settings from 1.0.0 are moved over automatically.

= 1.0.0 =
* First public release: Kavenegar with templates loaded from your account, customer messages for every order status, postal tracking code, managers' messages for new orders and low or out-of-stock products, live preview and per-message test, background sending with retries, and a searchable SMS log.

== Upgrade Notice ==

= 1.1.0 =
Adds MeliPayamak, IPPanel, Mediana and SMS.ir, and lets you create and manage your panel's templates from the plugin. Your 1.0.0 settings are kept.
