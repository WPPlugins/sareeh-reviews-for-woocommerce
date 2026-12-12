=== Sareeh Reviews for WooCommerce ===
Contributors: sareeh
Tags: reviews, woocommerce, verified reviews, customer reviews, ratings
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.1
WC tested up to: 10.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invite every buyer to leave a verified review of your store on Sareeh after their order is completed.

== Description ==

[Sareeh](https://sareehsy.com) is an independent Syrian reviews platform. This plugin connects your WooCommerce store to Sareeh:

* **Automatic invitations.** When an order is marked *Completed*, the plugin sends it to Sareeh in the background. A few days later (you choose the delay on Sareeh), Sareeh emails the buyer one invitation, on your store's behalf, to review your store, and one reminder.
* **Verified reviews.** Reviews written from an invitation carry Sareeh's verified badge. Every completed order is invited: stores do not pick who is invited, and cannot edit or remove reviews. That is what makes the reviews credible to shoppers. You can reply to every review publicly.
* **Your rating on your site.** Show your Sareeh rating and latest reviews on any page with the `[sareeh_reviews]` shortcode, in the same 10 designs as Sareeh's integration page.
* **Reliable.** Orders are sent with WooCommerce's Action Scheduler and retried if Sareeh cannot be reached. Sending the same order twice never sends two invitations.
* **Private by design.** Sareeh uses buyers' details for the invitation only and deletes them after the review, an unsubscribe, or 30 days. Every invitation has a one-click unsubscribe.

Compatible with WooCommerce's High-Performance Order Storage (HPOS).

= How it works =

1. Create your store on [Sareeh Business](https://sareehsy.com/business) (choose *online store* if you have no shop).
2. In *Purchase reviews*, create your store key.
3. Paste the key in *WooCommerce → Sareeh Reviews*, enable sending, and click *Test connection*.
4. Sareeh reviews and approves your store. No invitation is sent before that.

Developer guide: [sareehsy.com/developers/stores](https://sareehsy.com/developers/stores)

== External services ==

This plugin connects to the Sareeh API (`https://sareehsy.com/api/v1/store/`), run by Sareeh, to send your completed orders so that Sareeh can invite buyers to review your store.

* **When:** each time an order is marked *Completed* (if sending is enabled in the plugin settings), when you click *Send completed orders from the last 30 days*, and when you click *Test connection*.
* **What is sent:** your store key; for each order: the order number, the buyer's first name, email address and phone number, and the completion date. *Test connection* sends only the store key.
* **Widget:** the `[sareeh_reviews]` shortcode shows an iframe loaded from `https://sareehsy.com/businesses/embed/…`. Visitors' browsers load it from Sareeh when they view a page that contains the shortcode.

Sareeh's [terms of use](https://sareehsy.com/terms-of-use) and [privacy policy](https://sareehsy.com/privacy-policy).

The plugin adds a suggested paragraph to your site's privacy policy guide (*Settings → Privacy*) describing this.

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Go to *WooCommerce → Sareeh Reviews*.
3. Paste your store key from Sareeh Business → Purchase reviews, tick *Send completed orders*, and save.
4. Click *Test connection*.

== Frequently Asked Questions ==

= Does the plugin send emails from my site? =

No. Your site only tells Sareeh that an order was completed. Sareeh sends the invitation, from "Your store via Sareeh".

= Can I choose which buyers are invited? =

No. Every completed order is sent. Choosing would make the reviews less credible, for your shoppers and on Sareeh.

= Are reviews about products? =

Reviews are about your store as a whole: products, delivery and service.

= When is the invitation sent? =

After the delay you set in Sareeh Business (1 to 14 days after completion), and only after Sareeh approves your store. Orders completed more than 30 days ago are not invited.

= Why does the shortcode show nothing? =

Click *Test connection* once. The widgets also need a Sareeh plan that includes integration.

== Changelog ==

= 1.0.0 =
* First release.
