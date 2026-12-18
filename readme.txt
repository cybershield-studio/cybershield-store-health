=== CyberShield Store Health for WooCommerce ===
Contributors: dennishwu
Tags: woocommerce, store health, monitor, security headers, tls
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See your store's Store Health results in wp-admin: a grade for each area, the last and next check, and Check now. A readiness and visibility tool.

== Description ==

Store Health is a free service from CyberShield Studio that checks a WooCommerce store from outside, the way customers and attackers see it, and gives each area of it a grade: security settings, connection encryption, software updates, accessibility and consent before tracking. It checks again on a schedule and tells you what changed.

This plugin brings those results into wp-admin. After you connect it to a free CyberShield Studio account, **WooCommerce > Store Health** shows:

* each area's grade and the one line that explains it;
* under each area, **Why this grade**: what the check found, on which page, and what it looked at;
* when the store was last checked and when the next check runs;
* a **Check now** button, with the same limits as the console;
* a link to the CyberShield Studio console for history, changes and the steps to fix what it found.

There is no overall grade: each area stands on its own.

**The checks run on CyberShield Studio's servers, not in your WordPress.** The plugin is a window onto them. It adds no code to your storefront pages and does not slow them. Its one public part is a small address, used to verify your domain (see below). It is a readiness and visibility tool: it does not fix anything for you and does not change your store.

Everything the plugin does works on the free plan. Paid plans check more pages, more often; the plugin links to the plans page once.

== External services ==

This plugin connects to **CyberShield Studio** (https://cybershieldstudio.com), the service that runs Store Health. It sends nothing until you click **Connect**.

* **When you click Connect:** your browser opens cybershieldstudio.com with this store's address (its domain), the address of this wp-admin page to come back to, and a one-time value for the connection. You sign in or create an account and confirm the store there. Then this site sends the one-time code it got back, with the store's domain, to `https://cybershieldstudio.com/api/wp/v1/connect` and receives a key that reads this store only, and your domain's verification code.
* **Right after Connect:** this site sends the key to `https://cybershieldstudio.com/api/wp/v1/verify`. CyberShield Studio then reads `https://<your domain>/wp-json/cybershield-store-health/v1/pairing`, which this plugin answers with the verification code only. Finding it there verifies your domain. The address answers "not connected" before Connect and after Disconnect.
* **When you open WooCommerce > Store Health:** this site sends that key to `https://cybershieldstudio.com/api/wp/v1/store` and receives the store's results. The answer is kept for up to 10 minutes.
* **When you click Check now:** this site sends the key to `https://cybershieldstudio.com/api/wp/v1/store/check`.
* **When you click Disconnect, or delete the plugin:** this site sends the key to `https://cybershieldstudio.com/api/wp/v1/connection` so it stops working.

No visitor or customer data, no orders and no WordPress user data are sent. The checks themselves read your store's public pages from CyberShield Studio's servers, as any visitor would.

CyberShield Studio [Terms of Service](https://cybershieldstudio.com/terms) and [Privacy Policy](https://cybershieldstudio.com/privacy).

== Installation ==

1. Install the plugin from the Plugins screen, or upload it to `/wp-content/plugins/cybershield-store-health`. WooCommerce must be active.
2. Activate it, then open **WooCommerce > Store Health**.
3. Click **Connect**, sign in or create a free CyberShield Studio account, and confirm the store.
4. You are sent back to wp-admin, where the results show.

Connect needs your wp-admin on https, on the store's own domain.

== Frequently Asked Questions ==

= Do I need an account? =

Yes, a free CyberShield Studio account. Connect creates one if you do not have one.

= Does it change my store or slow it down? =

No. The plugin adds nothing to your storefront pages. The checks run from CyberShield Studio's servers and read your public pages as a visitor would.

= How is my domain verified? =

When you connect, CyberShield Studio sends this plugin your domain's verification code, the same public code the console offers as a DNS record or a meta tag. The plugin serves it at one address on your site, and CyberShield Studio reads it there. Only a site that answers on your domain can show it, which is the proof. It is checked again about once a month while you stay connected. If you disconnect and nothing else verifies the domain, the verification lapses after a warning.

= What does Check now do? =

It starts a check right away, within your plan's limits. If your store's checkout path is checked too, the check adds an item to a cart, as a shopper would; the plugin asks you to confirm that first.

= Why is there no overall score? =

Each area measures something different. A single number would hide the one that needs attention.

= What happens when I disconnect? =

The key stops working and is removed from this site. Your CyberShield Studio account, its store and its history stay; you can connect again at any time.

== Changelog ==

= 0.2.0 =
* Why this grade: under each area, what the check found and what it looked at.

= 0.1.0 =
* First version: connect to a CyberShield Studio account, see each area's grade, the last and next check, and Check now. Connecting also verifies the domain, through a pairing address the plugin serves.
