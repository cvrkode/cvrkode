=== cvrkode CVR Lookup for WooCommerce ===
Contributors: cvrkode
Tags: cvr, denmark, b2b, checkout, company lookup
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Danish B2B customers type their CVR number at checkout, and company name and address are filled in from the Danish business register.

== Description ==

Selling to Danish businesses? Let them type their CVR number, and the checkout fills in the rest.

* Adds a **CVR number** field to the WooCommerce checkout, right before the company name.
* When 8 digits are typed, company name, street address, postcode and city are filled in from the Danish Central Business Register (CVR).
* Warns the customer if the company is no longer active (ceased, bankrupt or dissolved).
* Saves the CVR number on the order and shows it in the order screen, in order emails and under the company name in the billing address.
* The field is only shown when the billing country is Denmark.

= How it works =

The lookup goes through your own server to [cvrkode](https://cvrkode.dk), a CVR data API. The API key stays on your server and never reaches the browser. The customer's browser only receives name, address and whether the company is active.

= Requirements =

* WooCommerce with the **classic checkout** (the `[woocommerce_checkout]` shortcode). The block-based checkout is not supported yet, and the plugin tells WooCommerce so.
* An API key from [cvrkode.dk](https://cvrkode.dk/tilmeld.php). The plugin is free; lookups are paid through your cvrkode subscription.

= Protection against misuse =

The checkout is open to anyone, so the plugin limits lookups: 10 per visitor per 10 minutes and 300 per hour for the whole shop. Both can be changed with the filters `cvrkode_opslag_pr_besoegende` and `cvrkode_opslag_pr_time`. The visitor's IP address is not stored, only a salted hash in a temporary record that expires by itself.

= Privacy =

Only the CVR number the customer types is sent to cvrkode. cvrkode does not store the number or the answer. A suggested text for your privacy policy is added under Settings → Privacy.

== External services ==

This plugin connects to cvrkode (https://cvrkode.dk), a CVR data API run by Rishah ApS, Denmark. It is needed to look up Danish companies in the Central Business Register (CVR).

* **When:** when a customer enters a CVR number at checkout (billing country Denmark), and when the shop owner saves an API key under Settings → cvrkode.
* **What is sent:** the 8-digit CVR number, and the shop's API key in the Authorization header. Nothing else about the customer is sent.
* **What comes back:** the company's name, address, postcode, city and whether it is active.

cvrkode does not store the CVR numbers looked up or the answers, only the number of lookups per month.

* Terms of service: https://cvrkode.dk/betingelser.php
* Privacy policy: https://cvrkode.dk/privatliv.php

== Installation ==

1. Install and activate the plugin.
2. Go to **Settings → cvrkode**, paste your API key and click **Save and test key**. The key is only saved if cvrkode accepts it, and it is stored encrypted.
3. Open your checkout with Denmark as the billing country and type a CVR number.

== Frequently Asked Questions ==

= Does it work with the block checkout? =

Not yet. Use the classic checkout (the `[woocommerce_checkout]` shortcode on the checkout page).

= What happens if cvrkode cannot be reached? =

The customer is asked to fill in company and address themselves, and the checkout works as usual. The reason is written to WooCommerce's log (WooCommerce → Status → Logs, source «cvrkode»).

= Is the CVR number required? =

No. The field is optional. If something is typed, it must be 8 digits.

= Can customers outside Denmark use it? =

The CVR register only covers Danish companies, so the field is hidden for other billing countries.

== Changelog ==

= 1.0.3 =
* Translations from WordPress.org are used when installed; the bundled Danish translation is a fallback.
* The Danish plugin name follows the WordPress.org naming rules.

= 1.0.2 =
* Plugin name and text domain match the WordPress.org slug.

= 1.0.1 =
* The company name field is shown, also when WooCommerce hides it by default, so the name from CVR has a place to go.
* Pressing Enter in the CVR field looks up the number instead of sending the order.
* The CVR number is shown in the billing address also without a company name.
* Clearer message when the key is right but the cvrkode account's email is not confirmed or the account is not active.

= 1.0.0 =
* First version.
