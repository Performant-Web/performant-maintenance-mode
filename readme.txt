=== Performant Maintenance Mode ===
Tags: maintenance mode, coming soon, under construction, 503, offline
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show visitors a simple maintenance or coming soon page with one switch. Tells search engines the right thing, and proves it's working.

== Description ==

Performant Maintenance Mode is in development and not yet released.

== Frequently Asked Questions ==

= How do I know visitors see the page? =

Under "What visitors see", press "Check what visitors see". The plugin asks your home page as a signed-out visitor and tells you if it gets the page, still gets your site (usually a page cache), or could not check. It also runs after each switch.

= Can I switch it from the command line? =

Yes, with WP-CLI: `wp performant-maintenance on` (add `--mode=coming-soon` for the coming soon page), `wp performant-maintenance off`, `wp performant-maintenance status` and `wp performant-maintenance check`. `on` and `off` check what visitors see afterwards. `status` exits 0 when the site is live and 1 when the page is on. `check` exits 0 when visitors get the right thing and 1 otherwise. On multisite, use `--url` to pick the site.

= How do I get help? =

Paste the block from Settings → Maintenance Mode → Diagnostics (or Tools → Site Health → Info) into the support forum. It holds no passwords, private link, page text or email addresses, and nothing is sent from your site.

== Changelog ==

= Unreleased =
* WP-CLI: `status` exits 1 only while visitors really get the page (a waiting or ended schedule exits 0) and prints the schedule; `on` and `off` say so and clear a set schedule first.

= 0.1.0 =
* When the page is on until a set time, search engines are told to come back at that time (Retry-After, at least a minute), and visitors see "Expected back" with that time in the site's time zone and format.
* Settings → Maintenance Mode: after saving with the keyboard, focus stays on the Save button instead of going back to the top of the page.
* Multisite: each site has its own switch; a site added to a network-active plugin gets its settings when it is created.
* Copy diagnostics: a block to paste into a support request, on the settings screen and in Site Health → Info.
* Settings → Maintenance Mode: problems and the 48-hour warning link to a "Learn more" guide; the diagnostics block links to the support forum.
* WP-CLI: `wp performant-maintenance on`, `off`, `status` and `check`.
* In development.
* The admin bar shows "Maintenance is on" (or "Coming soon is on") to people who can turn it off, only while the site is off.
* Settings → Maintenance Mode: the switch, the page's fields with a preview, who gets through (roles, private link, open paths) and "keep data".
* Settings → Maintenance Mode: "What visitors see" checks your home page as a signed-out visitor, by button and after each switch, and says in plain words whether the page, a cache or an error is what they get.
* Activation keeps existing settings, deactivation turns the page off, and uninstall removes the data unless "keep data" is on.
* Clears the page caches of WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and WP Fastest Cache, and an external object cache, after each switch and on deactivation (on every site of a network when it is network-deactivated).
