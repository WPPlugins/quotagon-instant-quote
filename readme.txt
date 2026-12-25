=== Quotagon Instant Quote ===
Contributors: flisko
Tags: 3d printing, quote, instant quote, woocommerce, bambu lab
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Instant 3D print quotes on your WordPress site, priced by real BambuStudio slicing with your own printers, materials and prices.

== Description ==

Quotagon Instant Quote puts the Quotagon quote widget on your WordPress site. Customers upload STL, 3MF or OBJ files, choose material, colour, quality and quantity, and see a price. A filament print is sliced with your workshop's printer profile and priced by your rules, not estimated from its volume; a resin price is an estimate and says so.

You need a Quotagon workshop (the Free plan includes the widget). Set your printers and prices in the Quotagon dashboard, then add the widget here.

= Features =

* **Shortcode** `[quotagon_quote]`, with optional `slug`, `lang` and `height` attributes.
* **Block** "Quotagon quote" for the block editor, with the same options in the sidebar.
* **WooCommerce cart** (optional, with a paid Quotagon plan): an **Add to cart** button next to or instead of the quote request. The print becomes a normal cart line with its material, colour, quality, size and weight; your own checkout, shipping, taxes and payment do the rest.
* **WooCommerce product pages** (optional): show the widget in the Description tab of all products or of one product category.
* **Settings, Quotagon**: your workshop slug, the app origin, a default language and a **Test connection** button that checks the slug and whether this site is allowed to show the widget.
* The widget sizes itself to its content and fires a `quotagon:quote` browser event after each request, for your analytics.

= Where quote requests go =

Quote requests go to your Quotagon quote inbox, with the customer's files, settings and contact details. From there you adjust, send, accept or decline the quote.

With Add to cart switched on, WooCommerce orders that contain prints also show up there, with the order number, the files to print and whether the order is paid. Refunds and cancelled orders are passed on too, and so are changes you make to an order in the shop: the quote then shows the new quantities and what the shop charged. A price your workshop wants to confirm first (for example a model over your limits, or a resin estimate) is never sold directly: the customer is asked to send a quote request.

= How the cart price is made safe =

The price never comes from the visitor's browser. The browser hands your site a signed reference that works for 30 minutes; your server asks Quotagon for the price with your cart key. That key prices carts and reports orders and nothing else, so nobody who gets into your site can read your Quotagon inbox with it. Changing a quantity in the cart, or removing one of several models, fetches the price again, so quantity discounts and shared fees stay right. Checkout checks every print again with your live key. If a price changes, the customer reviews the new amount before placing the order. A pending order reserves files for 30 days. If a file is already gone, the workshop sees which file to request from the customer.

Coupons of your store do not lower the price of prints unless you allow it under Settings, Quotagon. With WooCommerce older than 8.8, a coupon for a fixed amount off the whole cart may still count them.

The store and the workshop must use the same currency. If your WooCommerce prices are entered with tax, the print goes in at its price including VAT; if they are entered without tax, at its price before VAT, and your store adds its own tax. Test connection tells you when the two VAT rates differ.

It works with High-Performance Order Storage, with the cart and checkout blocks and with the classic shortcodes, for guests and customers with an account.

= External services =

This plugin connects to Quotagon, a quote service for 3D print workshops run by 3DnaKlik (Slovenia).

* **On your public pages**, the shortcode, the block and the WooCommerce option load the script `https://quotagon.com/embed.js` (or the app origin you set). The script shows the quote widget in an iframe served from the same address. The visitor's browser loads them; the widget sends the files and details the visitor enters (3D files, chosen options, name, e-mail and the other fields your workshop asks for) to Quotagon to price them and to store the quote request for your workshop. Nothing is loaded on pages without the widget.
* **Only with Add to cart switched on**, your server sends requests to `https://api.quotagon.com/v1/store`, `/v1/store/prices` and `/v1/store/orders` with your cart key: when you save the key or test the connection, when a print is added to the cart or its price is fetched again, and when an order with prints is placed or changes. A pending reservation sends only the order ID, price IDs, status and revision. The full report includes the order revision, order number, its status, whether it is paid, the refunded amount, the currency, the quantity, amount and tax of each print, a link to the order in your admin, and the customer's name, company, e-mail address, phone number and order note, so your workshop can print and deliver. Orders without prints are never sent. Say so in your privacy policy.
* **In the admin only**, the Test connection button sends your workshop slug from your server to `https://api.quotagon.com/v1/hosted/{slug}` and `https://api.quotagon.com/v1/workshop`. That request runs only when an administrator clicks the button.

Quotagon terms of service: https://quotagon.com/legal/terms
Quotagon privacy policy: https://quotagon.com/legal/privacy

The plugin itself sets no cookies and sends nothing anywhere else.

= Security =

Found a security problem in the plugin? Write to info@quotagon.com with the subject "Security report". The rules, and what we promise in return, are at https://quotagon.com/security#disclosure. Please do not post it in the support forum.

Security fixes ship as a new version whose changelog entry starts with "Security:" and whose upgrade notice says to update now. If a vulnerability is being exploited, we also say so on https://quotagon.com/security and e-mail the owners of Quotagon workshops, with what to do until they have updated. Keep the plugin updated, or turn on auto-updates for it.

== Installation ==

1. In WordPress, go to Plugins, Add New Plugin, search for Quotagon Instant Quote, install and activate it.
2. In the Quotagon dashboard, open Embed: copy your workshop slug, and add your site's address (for example `https://www.example.com`) under allowed origins. Browsers show the widget only on the addresses listed there.
3. In WordPress, open Settings, Quotagon, paste the slug and save. Click **Test connection**.
4. Add the "Quotagon quote" block or the `[quotagon_quote]` shortcode to a page, or turn on the WooCommerce product page option.

To sell prints through WooCommerce:

1. In the Quotagon dashboard, open API keys and create a cart key.
2. In WordPress, open Settings, Quotagon. Choose what the widget offers under Cart, paste the cart key and save. Click **Test connection**: it checks the key, the plan, the currency and the VAT rate. To try it first, use a test key (`cart_test_`): only shop managers see the button then. Test prices are for cart previews. Checkout requires a live key and live prices.
3. Open the hidden product "3D print" from the same page and set its tax class, shipping class and picture once.

== Frequently Asked Questions ==

= Do I need a Quotagon account? =

Yes. Create a free workshop at https://quotagon.com/signup and set your printers, materials and prices. The Free plan includes the widget; Add to cart needs a paid plan. See https://quotagon.com/pricing.

= Can customers put a print into the WooCommerce cart? =

Yes, with a paid Quotagon plan. Choose it under Settings, Quotagon, Cart. A quote request never adds anything to the cart by itself; it goes to your Quotagon inbox.

= Why does the button not show? =

Settings, Quotagon says why next to Cart: no key, another currency, another workshop's key or a plan without the store cart. With a test key only shop managers see it.

= Where is the key kept? =

In your WordPress database, like the keys of payment plugins. It is never sent to a browser and never shown again after saving. You can define `QUOTAGON_IQ_SECRET_KEY` in wp-config.php instead.

= Do I need a new key if I saved a secret key? =

A secret key (`sk_live_`) keeps working, but it opens your whole Quotagon inbox. Create a cart key, paste it here, then revoke the secret key in the Quotagon dashboard if nothing else uses it.

= An order did not reach Quotagon. =

The plugin tries again for about two and a half days. After that, or when Quotagon refuses the order, a note on the order says why; choose "Send to Quotagon again" under Order actions once it is fixed.

= Is the cost of shipping part of the price? =

No. The cart line is the print only. Your store's shipping methods work with the weight and size of the prints.

= The widget does not show. What should I check? =

Click Test connection under Settings, Quotagon. The most common cause is a site address missing from the allowed origins under Embed in the Quotagon dashboard. The widget also needs your site on https.

= Can I use a different language on one page? =

Yes: `[quotagon_quote lang="de"]`, or the Language field in the block sidebar. Without a language the widget follows the default from the settings, then the visitor's browser language.

= What does the height attribute do? =

`height="900"` keeps 900 pixels free until the widget has loaded, so the page does not jump. The widget then sets its own height.

= Can I show two workshops? =

Yes: give each shortcode or block its own `slug`.

= My caching or optimisation plugin delays JavaScript. =

That is fine: the widget appears as soon as the script runs (tested with Autoptimize combining and deferring JavaScript, and Flying Scripts delaying it until the first interaction). If a plugin moves scripts to the end of the page and the widget shows below the footer, exclude `embed.js` from that option.

= My site is behind a proxy or a CDN. =

Price requests are limited per visitor address, as your web server sees it. If your server sees the proxy's address for everybody, all visitors share one limit (60 prints added to the cart in ten minutes). Let the server restore the real address, or return it from the filter `quotagon_iq_visitor_address`.

= Is there a REST API? =

Yes, for workshops on the API, Pro and Business plans. See https://quotagon.com/docs and the OpenAPI spec at https://quotagon.com/openapi.json.

== Screenshots ==

1. The quote widget on a WordPress page: upload, options and a price.
2. Settings, Quotagon with the Test connection result.
3. The "Quotagon quote" block in the editor with its sidebar options.
4. The widget in the Description tab of a WooCommerce product.

== Changelog ==

= 1.1.3 =
* Fixed: shoppers see the cart texts in the language of your site again, in 16 languages. The plugin brings these translations along (WordPress 6.8 or later).

= 1.1.2 =
* Fixed: the "Wide width" and "Full width" options of the block now work on the published page.

= 1.1.1 =
* Security: the limit on price requests counts by the address that really called. A made-up X-Forwarded-For header no longer opens a new counter, and nothing is written once the limit is reached.
* New: the filter `quotagon_iq_visitor_address` for sites behind a proxy.
* Fixed: orders reach Quotagon from sites that run on SQLite too.

= 1.1.0 =
* New: Add to cart for WooCommerce. Priced prints go into the store's cart, and orders, payments, refunds and cancellations show up in the Quotagon inbox.
* New: a cart key is enough for it. It prices carts and reports orders, and reads nothing.
* New: an order you change in the shop shows its new quantities and amounts on the quote.
* New: a switch that lets your coupons apply to prints. It is off.
* New: Test connection also checks the key, the currency and the VAT rate.
* New: the texts a shopper sees are in 16 languages.

= 1.0.0 =
* First release: shortcode, block, settings with connection test, WooCommerce product page option.

== Upgrade Notice ==

= 1.1.3 =
Shoppers see the cart texts in the language of your site again, in 16 languages.

= 1.1.2 =
The wide and full width options of the block now work on the published page.

= 1.1.1 =
Security: the limit on price requests can no longer be avoided with a made-up address. Please update now.

= 1.1.0 =
Sell prints through your WooCommerce cart. Nothing changes until you switch it on under Settings, Quotagon.

= 1.0.0 =
First release.
