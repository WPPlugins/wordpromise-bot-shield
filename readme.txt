=== WordPromise Bot Shield for WooCommerce ===
Contributors: wordpromise
Tags: woocommerce, spam, bots, registration, security
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 3.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stops bots creating fake customer accounts on WooCommerce, with no puzzles for real customers. Dashboard, activity log and weekly report included.

== Description ==

Bots create thousands of fake customer accounts on WooCommerce stores: they clutter your customer list, skew your reports, fill your inbox with "new account" emails and use your store to flood people's phones with text messages. Bot Shield stops them, and real customers never notice.

= Sign-up protection =

* **Registration route lock:** when account sign-up on the My Account page is off, WooCommerce still accepts sign-ups sent straight to its form handler. This is how bots usually get in; Bot Shield closes it. Accounts created at checkout are not affected.
* **Invisible bot checks:** a hidden trap field, a signed form token and a minimum time to fill in the form. Works with page caching (the token refreshes itself).
* **Rate limit:** stops one visitor creating account after account. IPv6 visitors are counted per /64 network, so rotating addresses does not help a bot.
* **Throwaway and text-message emails:** a built-in list of disposable inbox services and phone text gateways, plus your own list of blocked domains. Optionally also for accounts created at checkout.

= See what is happening =

* **Overview dashboard:** blocked attempts by day and type, the busiest IP addresses, recent activity and new customer accounts.
* **Activity log** of every blocked attempt, filterable by type and IP address, with automatic clean-up. Email addresses are stored masked.
* **Weekly report by email** every Monday: what was blocked, new accounts, and anything that needs your attention.
* **Store checklist:** settings that slow every page, scheduled tasks running late, an outdated PHP version, a missing object cache on a busy store, WooCommerce order storage, easy-to-guess administrator usernames and database leftovers, each with a plain-English fix.

= Keep the store safe and tidy =

* **New administrator alert:** an email the moment a new administrator account appears, the first sign of a break-in, and a list of every administrator with when they last logged in.
* **Database clean-up:** removes expired cart sessions, expired temporary data and old background tasks left behind by bot traffic. It never touches customers, orders, products or active carts.
* **Quick setup** looks at your store (payment methods, coupons, reviews, Cloudflare, other security plugins) and suggests settings. Nothing changes until you apply them.
* **IP allowlist and blocklist** (single addresses or ranges) and one-click unblock.
* **Version check:** tells you when WordPress, WooCommerce or PHP is older than required or newer than tested.

Every setting is explained in plain English. Bot Shield never deletes or edits customers, orders or products, and it does not contact any outside service.

= Bot Shield Pro =

Bot Shield Pro is an optional paid add-on from WordPromise for stores that also want protection at checkout and beyond: card-testing lockout, checkout and coupon limits, login and password protection, review spam, suspicious order review, country rules, bot traffic limits, two-step login for staff, a hacked-file scanner and site hardening. This free plugin is complete on its own and does not need it. Details: https://www.wordpromise.com/bot-shield/

== Installation ==

1. In WordPress go to Plugins → Add New, search for "WordPromise Bot Shield", then click Install Now and Activate. WooCommerce must be active.
2. Open WooCommerce → Bot Shield. Sign-up protection is already on with safe defaults.
3. Open Quick setup to apply the settings suggested for your store, and add your own IP address to the allowlist under Settings.

== Frequently Asked Questions ==

= Will real customers notice anything? =

No. There are no puzzles or extra fields. The checks are invisible and designed around how bots behave.

= Does it work with page caching? =

Yes. The form token refreshes itself, so cached sign-up pages keep working.

= Could it block a real customer? =

The checks are built so this does not happen. If it ever does, unblock them in one click from the Overview, and add your own IP address to the allowlist so you can never lock yourself out.

= Does it delete fake accounts? =

No. Bot Shield never deletes customers, orders or products. Removing accounts is always your decision.

= Does it send data anywhere? =

No. Everything stays on your site. The only emails it sends are the ones you switch on (weekly report, new administrator alert, version check) to the address you choose.

= Do I still need my security plugin? =

Yes, keep it. Bot Shield focuses on WooCommerce sign-ups, and Quick setup recognises common security plugins so the two do not overlap.

== Screenshots ==

1. The Overview: protection status, blocked attempts and what needs your attention.
2. Sign-up protections, each explained in plain English with an on/off switch.
3. The activity log, filterable by type and IP address.
4. The weekly report email.
5. Quick setup suggests settings for your store.

== Changelog ==

= 3.0.0 =
* Bot Shield is now on WordPress.org as WordPromise Bot Shield. This free plugin contains sign-up protection, the dashboard, activity log, weekly report, new-administrator alert, database clean-up, store checklist and Quick setup. The checkout, login, review, fraud and hardening protections moved to the separate Bot Shield Pro add-on. Settings, logs and licence keys from Bot Shield 2.x are copied automatically; deactivate the old Bot Shield afterwards.

= 2.8.1 =
* The hacked-file scanner (now in Bot Shield Pro) no longer flags security plugins' data files.

= Earlier versions =
* 2.0 to 2.8 (2026): the dashboard, Quick setup, weekly report, administrator alerts, database clean-up and store health checks, plus the protections that are now in Bot Shield Pro.

== Upgrade Notice ==

= 3.0.0 =
Replaces Bot Shield 2.x (a separate plugin from wordpromise.com). Install this plugin, then deactivate the old Bot Shield: settings and logs are copied automatically. The checkout, login, review, fraud and hardening protections are now in the Bot Shield Pro add-on.
