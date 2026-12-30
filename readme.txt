=== Performant Maintenance Mode ===
Contributors: performantweb
Tags: maintenance mode, coming soon, under construction, 503, offline
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show visitors a simple maintenance or coming soon page with one switch. Tells search engines the right thing, and proves it's working.

== Description ==

Performant Maintenance Mode puts up a simple maintenance or coming soon page with one switch, and checks that visitors really see it.

* **The right answer for search engines.** Maintenance sends status 503 with a Retry-After time. Coming soon sends status 200 with noindex. The settings screen warns you when maintenance has been on for 48 hours.
* **Proof it works.** "What visitors see" asks your home page as a signed-out visitor, by button and after each switch. It tells you whether visitors get the page, still get your site from a cache, or could not be checked, and how to clear the cache.
* **Your words.** Change the heading, text, logo, background image or colour and accent colour, with a preview. With nothing changed, the page shows your site's name and a default message in your site's language.
* **Who gets through.** Administrators always do. Choose other roles, a private link that you can replace, and paths to leave open.
* **A schedule.** Optionally set a time to switch the page on and a time to switch it off, in your site's time zone. Visitors get your site outside that window.
* **Sign-in.** Optionally show a "Sign in" link, or a sign-in form, on the page. The form posts to your own login page, and nothing is stored.
* **Caches.** After each switch, the plugin clears the page caches of WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and WP Fastest Cache, and an external object cache.
* **Command line.** WP-CLI commands to switch the page on and off, and to check status and what visitors see.
* **Small and private.** One settings screen. No page builder, no other plugins, no ads. Nothing is sent off your site.

== Frequently Asked Questions ==

= How do I know visitors see the page? =

Under "What visitors see", press "Check what visitors see". The plugin asks your home page as a signed-out visitor and tells you if it gets the page, still gets your site (usually a page cache), still gets the page after you have turned it off, or could not check. It also runs after each switch.

= Can I switch it from the command line? =

Yes, with WP-CLI: `wp performant-maintenance on` (add `--mode=coming-soon` for the coming soon page), `wp performant-maintenance off`, `wp performant-maintenance status` and `wp performant-maintenance check`. `on` and `off` check what visitors see afterwards. `status` exits 1 only while visitors really get the page; a schedule that is waiting or has ended exits 0. `check` exits 0 when visitors get the right thing and 1 otherwise. On multisite, use `--url` to pick the site.

= How do I get help? =

Press "Copy diagnostics" on Settings → Maintenance Mode, or copy the block under Tools → Site Health → Info, and paste it into the support forum. It holds your WordPress, server, theme and plugin versions and names, the site's address (scheme and host only), and the plugin's settings as set or default. It holds no passwords, private link, page text or email addresses, and nothing is sent from your site.

== Changelog ==

= 0.1.0 =
* One switch: Live, Maintenance or Coming soon. Maintenance sends status 503 with Retry-After; Coming soon sends status 200 with noindex.
* When the page is on until a set time, search engines are told to come back at that time (Retry-After, at least a minute), and visitors see "Expected back" with that time in the site's time zone and format.
* Schedule: optional "Page on from" and "Page on until" times, in the site's time zone. Outside the window visitors get the site. The screen says whether the page is waiting, on until a time, or ended. When the window opens or closes, WP-Cron clears the page caches; if WP-Cron is disabled, the screen warns that they will not be cleared.
* Optional sign-in form on the page, off by default, or a "Sign in" link. The form posts to your own login page; nothing is stored.
* Settings → Maintenance Mode: the switch, the page's fields with a preview, who gets through (roles, private link, open paths) and "keep data".
* Settings → Maintenance Mode: "What visitors see" checks your home page as a signed-out visitor, by button and after each switch, and says in plain words whether visitors get the page, a cache or an error.
* Settings → Maintenance Mode: problems and the 48-hour warning link to a "Learn more" guide; the diagnostics block links to the support forum.
* Settings → Maintenance Mode: after saving with the keyboard, focus stays on the Save button instead of going back to the top of the page.
* The admin bar shows "Maintenance is on" (or "Coming soon is on") to people who can turn it off, only while the site is off.
* Multisite: each site has its own switch; a site added to a network-active plugin gets its settings when it is created.
* Copy diagnostics: a block to paste into a support request, on the settings screen and in Site Health → Info.
* WP-CLI: `wp performant-maintenance on`, `off`, `status` and `check`. `status` exits 1 only while visitors really get the page.
* Clears the page caches of WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and WP Fastest Cache, and an external object cache, after each switch. On deactivation they are cleared when the page was on.
* Activation keeps existing settings. Deactivation turns the page off at once and keeps your settings, so reactivating turns the page on again if it was on.
* Uninstall always removes the saved check result, and removes the settings unless "keep data" is on.
