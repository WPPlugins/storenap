=== StoreNap – Vacation Mode, Holidays & Shipping Dates ===
Contributors: shopclosures
Tags: vacation mode, holiday, store closed, shipping date, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Vacation mode for WooCommerce: closures, days off and public holidays. Pause sales or keep selling and show when orders ship.

== Description ==

Going on holiday? Closed on Sundays? Every August? StoreNap handles all of it from one screen.

* **Vacations and closures** – any date range, with an “every year” option for closures that repeat (August, Christmas…).
* **Weekly days off** – the days you don't ship, e.g. weekends.
* **Public holidays, automatic** – pick your country and region (for example Spain → Madrid) and the holidays are added every year. Untick any holiday you work.
* **Two behaviours** – stop sales completely, or keep selling and show a “ships on…” notice.
* **Ship date everywhere** – on product pages, cart and checkout, saved on the order and included in emails.
* **Banner** – top or bottom of every page, your colours and words, with a heads-up a few days before a closure.
* **Preview** – see each message on your live shop before customers do.
* **One switch** – turn everything off in one click.

Works with the classic and the block cart/checkout, and with HPOS. Without WooCommerce, the banner still works on any WordPress site.

== External services ==

To add public holidays, the plugin uses the free [Nager.Date](https://date.nager.at) API. When you pick a country (and once a day afterwards), your site requests the list of holidays for that country and year from `https://date.nager.at/api/v3/`. Only the country code and the year are sent; no data about your shop or your customers. Nothing is requested if you don't choose a country. Nager.Date: [terms and privacy](https://date.nager.at/Home/Privacy).

== Installation ==

1. Install and activate the plugin.
2. Go to WooCommerce → StoreNap (or Settings → StoreNap without WooCommerce).
3. Add your closures, days off and country, tick “Turn on StoreNap” and save.

== Frequently Asked Questions ==

= Can customers still browse the shop while it is closed? =
Yes. Products stay visible and indexed by search engines; only buying is paused (or allowed with a delay notice, if you prefer).

= What happens to orders placed on a holiday? =
With “Keep selling, ship later”, the order goes through and the expected ship date skips weekends, holidays and closures.

== Screenshots ==

1. Sales paused: a clear banner on every page and the buy button hidden until you reopen.
2. Keep selling during a break: customers see the exact day their order will ship.
3. The ship date in the cart.
4. Checkout is blocked while sales are paused, so no order slips through.
5. Closures with an “every year” option, and weekly days off.
6. Public holidays for your country and region, added automatically. Untick the days you work.
7. Your own banner colours and messages, with a live preview.

== Changelog ==

= 1.0.0 =
* First release.

