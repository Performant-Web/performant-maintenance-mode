# SPEC: Performant Maintenance Mode

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-maintenance-mode` (free on WordPress.org, checked 2026-12-17; recheck before the repo is created) |
| Status | approved 2026-12-17 |
| Category | site-health-performance |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-maintenance-mode.md` |
| Prefix | `perfmaint_` (options, hooks); namespace `Performant\MaintenanceMode`; REST `performant-maintenance/v1`; CLI `wp performant-maintenance` |

## 1. One-liner
Show visitors a simple maintenance or coming soon page with one switch. Tells search engines the right thing, and proves it's working.

## 2. The problem and who has it
Someone needs visitors out of the way for an hour, or a site hidden until it's ready. They do this a few times a year, want it done in a minute, and need to be sure of two things: that visitors see the page, and that it goes away afterwards.

| User | Job | How they judge it |
| --- | --- | --- |
| Site owner | Hide the site while something is fixed | On in under a minute; back to normal after |
| Agency or freelancer | The same on many client sites, with the client's own words | Change the text; send the client a link to look |
| Developer | Switch it from a deploy script | WP-CLI, exit codes, a real 503 |

## 3. Evidence: the pains we fix

311 low-star reviews across the top five plugins, read 2026-12-17 (newest 30 in full).

| # | Pain | Source | Our answer |
| --- | --- | --- | --- |
| P1 | "The text can't be changed any more" | [1](https://wordpress.org/support/topic/i-used-to-use-this-plugin-exclusively/), [2](https://wordpress.org/support/topic/barely-usable-since-the-update/), [3](https://wordpress.org/support/topic/new-version-is-not-usable-any-more/) | Heading and text are the first two fields, free (F3) |
| P2 | A simple job became a builder spread over many screens | [1](https://wordpress.org/support/topic/new-version-4-3-does-not-respect-your-time/), [2](https://wordpress.org/support/topic/new-update-is-terrible-2/) | One screen, no builder (§6.1) |
| P3 | It says on, but the site still shows; or off, and the page stays | [1](https://wordpress.org/support/topic/doesnt-work-3273/), [2](https://wordpress.org/support/topic/not-for-the-faint-hearted-or-newbies/), [3](https://wordpress.org/support/topic/just-stopped-working-14/) | The visitor check (F5) and clearing known caches (F6) |
| P4 | Other plugins installed along with it | [1](https://wordpress.org/support/topic/installed-unwanted-plugins/), [2](https://wordpress.org/support/topic/shady-bundles-other-plugins/) | Never (§6.2) |
| P5 | A toolbar item that can only be hidden by paying | [1](https://wordpress.org/support/topic/umm-seriously/) | Shown only while the page is on (Decision 3) |
| P6 | Fonts loaded from another company | [1](https://wordpress.org/support/topic/not-gdpr-ready-google-fonts-are-external-loaded/) | System fonts, everything in one response (§6.3) |

## 4. Competitors and our angle

Figures from WordPress.org, 2026-12-17.

| Plugin | Active installs | Last updated | Rating | Falls short |
| --- | --- | --- | --- | --- |
| [Maintenance](https://wordpress.org/plugins/maintenance/) | 1,000,000+ | 2026-12-10 | 4.4 (872) | Rewritten in June 2026 as a drag-and-drop builder; its "Enable 503" option was fixed in 4.33 (2026-11-04) |
| [SeedProd](https://wordpress.org/plugins/coming-soon/) | 600,000+ | 2026-12-14 | 4.9 (4,699) | A whole website builder |
| [Under Construction](https://wordpress.org/plugins/under-construction-page/) | 500,000+ | 2026-12-10 | 4.8 (1,285) | Not read in detail |
| [LightStart](https://wordpress.org/plugins/wp-maintenance-mode/) | 400,000+ | 2026-12-09 | 4.3 (877) | Reviewers report other plugins being installed |

WooCommerce has its own [Coming soon mode](https://woocommerce.com/document/woocommerce-coming-soon-mode/), with a private link. It is for a store before launch; it is not a maintenance page.

**Our angle in one sentence:** the smallest one, and the only one that shows you what a visitor and a search engine really get. *("Only one": true of the pages read; check the four plugins installed before we say it in public, §15.1.)*

**Parity with the closest competitor's free version** (Maintenance, its WordPress.org page read 2026-12-17; not installed):

| Their free version | Ours | Where |
| --- | --- | --- |
| Title, headline, text, logo, colours | v0.1 | F3 |
| Background image | v0.1 | F3 |
| 503 status | v0.1, on by default for maintenance | F2 |
| Signed-in users see the site | v0.1, by role | F4 |
| Exclude pages | v0.1 | F4 |
| Works with caching plugins | v0.1 | F6 |
| Admin-bar status | v0.1, only while on | F7 |
| Filter to decide who sees the page | v0.1 | §9 |
| Login form on the page | later; a "Sign in" link instead | F3 |
| Google Analytics on the page | not doing | It would send visitors' data to another company |
| Drag-and-drop builder | not doing | It is the complaint (P2) |
| Login form on the page (the "later" row above) | **v0.2**, a form that posts to this site's own `wp-login.php` | F10 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head phrase (in the name) | maintenance mode |
| Tags | maintenance mode, coming soon, under construction, 503, offline |
| Other phrases | coming soon page, site offline, wordpress maintenance page |

Chosen from what the category's largest plugins are called; volumes not measured.

## 6. Must never
1. **Become a builder.** One settings screen; no templates screen, no block library.
2. **Install, recommend or advertise another plugin.** No upsell anywhere.
3. **Make a visitor's browser contact another site.** The page is one HTML response with its styles inline and images from the site itself.
4. **Lock the owner out.** The sign-in page, wp-admin and WP-CLI always work. Deactivating or deleting the plugin turns the page off.
5. **Return 503 for `robots.txt`.** Google reads that as "stop crawling everything" ([source](https://developers.google.com/search/docs/crawling-indexing/pause-online-business)).
6. **Lose a payment or a scheduled task.** WP-Cron, WooCommerce's `wc-api` and webhook addresses, and REST routes other than WordPress's own content routes keep working.
7. **Let a cache keep the page.** It is sent with `no-store` headers, and the cache-plugin constant `DONOTCACHEPAGE` is set.
8. **Do anything on a page load while it is off**, beyond reading one autoloaded option.

## 7. Scope
Free (v0.1), and there is no Pro:

- **F1 One switch:** Live, Maintenance or Coming soon.
- **F2 The right answer for search engines.** Maintenance sends 503 and `Retry-After` (default 1 hour). Coming soon sends 200 with `noindex`. The screen says in one line what each means, and warns when maintenance has been on for 48 hours: Google advises a 503 for a day or two at most. The warning and each problem result have a "Learn more" link to the matching anchor of the guide at performantweb.com (design-guidance 14).
- **F3 The page:** heading, text (bold, links, line breaks), logo, background image or colour, accent colour, an optional "Sign in" link. It follows the visitor's light or dark setting unless a colour is chosen. Good defaults: usable with nothing changed. With nothing set, the heading is the site name and the text is "We're doing some maintenance. Please check back soon." (maintenance) or "Something new is coming here soon." (coming soon), in the site's language (provisional, #10).
- **F4 Who gets through:** administrators always, other roles by choice; a private link that can be copied and replaced; a list of paths left open (one per line, `*` at the end).
- **F5 "What visitors see":** a button, and automatically after each switch. The server asks its own home page as a signed-out visitor and shows the status code and whether our page came back. Four results: working; still showing the site (a cache, with how to clear it); still showing the page after turning it off; couldn't check, with the cause and how to check by hand in a private window.
- **F6 Caches:** after a switch, clear the page cache of the plugins in §11 through their documented functions.
- **F7 Admin bar:** "Maintenance is on" for people who can change it, only while it is on, linking to the screen.
- **F8 WP-CLI:** `on [--mode=coming-soon]`, `off`, `status` (exit 0 when live, 1 when the page is on), `check`.
- **F9 Copy diagnostics** (CORE C8). Under it, "Ask on the support forum" links to the plugin's forum page.

**Not doing, and why:** a live countdown (it needs a script, §10); email signup (stores personal data); a network-wide switch on multisite (each site has its own). Schedules were left out of the first scope because a page that turns itself off at the wrong time is worse than a click; they are F11 below, and the readme's changelog lists them under 0.1.0.

### v0.2 scope
Written from the "later" lines above: the login-form row of §4 and the schedules named under "Not doing, and why". F10 and F11 were specified as v0.2 and ship in 0.1.0, as the readme's changelog says. Still free; no Pro. The "(v0.2)" tags on F10, F11 and their §8, §10 and §12 rows stay, as the record of where they came from.

- **F10 Sign-in form on the page (v0.2).** A setting, off by default: "Show a sign-in form on the page". When on, it replaces the optional "Sign in" link of F3: username, password, a "Remember me" box and a button, in a form that posts to this site's own `wp-login.php`, with `redirect_to` set to the site's home. Nothing is stored and nothing leaves the site (§6.3 holds: it is a same-site form, and the page still has no script). Empty, error and permission states are in §8 flow 8.
- **F11 Schedule (v0.2).** Two optional fields, "Page on from" and "Page on until", in the site's time zone. The chosen mode (F1) is shown only inside that window: before the start and after the end the visitor gets the site. When an end time is set, the page says "Expected back: <date and time>" (a line of text, no script) and `Retry-After` is the seconds until that time instead of the default hour (never below 60). The screen says whether the page is waiting, showing until a time, or ended. Because no page-cache plugin knows when a window opens or closes, a one-time WP-Cron event at each boundary clears the caches of F6 and fires `perfmaint_mode_changed`. Leaving both fields empty is exactly v0.1: nothing changes and nothing extra runs.

**Not in v0.2** (each is a line under "Decisions for Mike" in the PR, not written as a feature): a live ticking countdown (it needs a script, against §10); email signup (stores personal data); a network-wide switch on multisite (a network option and a change to uninstall); the 48-hour warning is unchanged and still counts from the switch, not from a window start.

## 8. User flows and acceptance criteria
1. **Turn on maintenance**
   - [ ] Given a live site, when an administrator picks Maintenance and saves, then a signed-out request for `/` and for any post gets our page, status 503, `Retry-After: 3600` and `Cache-Control: no-store`.
   - [ ] Given nothing was edited, then the page shows the site's name and the default text, in the site's language.
2. **Turn it off**
   - [ ] When Live is saved, then the next signed-out request gets the site with status 200.
3. **Coming soon**
   - [ ] A signed-out visitor gets 200 and `X-Robots-Tag: noindex`.
4. **Look at the real site**
   - [ ] An administrator sees the site. An editor sees our page unless that role is allowed.
   - [ ] The private link shows the site, and the rest of the visit stays open through one cookie holding the link's token. After the link is replaced, the old link and its cookie show our page.
5. **Things that must keep working while on**
   - [ ] `wp-login.php`, `wp-admin`, `wp-cron.php`, `robots.txt`, `/?wc-api=…` and the `wc/v3` REST routes answer as usual.
   - [ ] Signed out, `/wp-json/wp/v2/posts`, feeds and sitemaps get the page's status and no content.
6. **The check**
   - [ ] With a simulated cached home page, the result is "still showing the site" and names the cache plugin when one is active.
   - [ ] When the request to ourselves fails (timeout 10 s, no DNS), the result is "couldn't check", with the cause; the switch itself is saved.
7. **Empty, wrong, not allowed**
   - [ ] Heading and text emptied: the defaults show. A deleted logo: no broken image.
   - [ ] Without `manage_options`: no menu, no admin-bar item, and REST answers 403.
   - [ ] WooCommerce's Coming soon mode also on: our screen says so and which page wins (ours).
8. **Sign-in form on the page (v0.2)**
   - [ ] Given the setting is on and the page is showing, when a signed-out visitor loads `/`, then the HTML holds one form with `action` equal to this site's `wp-login.php` URL, fields `log`, `pwd` and `rememberme`, a `redirect_to` of the home URL, a label for each field, and no `<script>` and no request to another site.
   - [ ] Given the setting is off, then the page shows the "Sign in" link of F3 if that is on, and no form.
   - [ ] Given a wrong password is sent, then WordPress's own login screen answers with its error; our page stores nothing and keeps no count.
   - [ ] Given the page is off (Live, or the bypass applies), then the form is not rendered and no code for it runs.
   - [ ] Given the page with the form, then it is still at most 10 KB without images (§10).
   - [ ] Without `manage_options`, the setting cannot be changed: REST answers 403.
9. **Schedule (v0.2)**
   - [ ] Given Maintenance is chosen and "on from" is in the future, when a signed-out visitor loads `/`, then the site answers 200 and the screen says "Waiting: starts <time>".
   - [ ] Given the window has opened, then the page answers 503 with `Retry-After` equal to the seconds until the end (at least 60), and the page shows "Expected back: <time>" in the site's time zone and language.
   - [ ] Given the end has passed, then the site answers 200, the screen says "Ended <time>", and the admin bar item is gone.
   - [ ] Given only an end time, the page is on from the save until then; given only a start time, from then until it is switched off by hand.
   - [ ] Given an end at or before the start, then the save fails with `perfmaint_bad_schedule` (400), nothing is stored, and the screen says which field to fix.
   - [ ] Given a boundary passes, then one cron event clears the caches and fires `perfmaint_mode_changed( $new, $old )` once; saving again replaces the events rather than adding more, and deactivating the plugin removes them.
   - [ ] Given WP-Cron is disabled (`DISABLE_WP_CRON`), then the screen warns that caches will not be cleared at the boundary, with a Learn more link; the window itself still works because it is judged on each request.
   - [ ] Given Live is chosen, then the schedule is ignored and a page load reads no more than the one autoloaded option (§6.8).
   - [ ] `wp performant-maintenance status` reports the effective state (exit 1 only while the page is really on); `on` and `off` clear the schedule fields after saying so.
   - [ ] Empty: both fields blank gives v0.1 behaviour. Without `manage_options`: no fields, and REST answers 403.

## 9. Design
- **Components** (CORE C5, C7, C8 and `Lifecycle` excluded): `Mode` (the state and its option), `Gate` (decides whether this request gets the page), `Bypass` (roles, private link, cookie), `OpenPaths` (the path list), `Response` (status and headers), `Page` (the HTML), `VisitorCheck` (F5), `CachePurge` (F6), `AdminBar`, `Settings`, `Admin\SettingsScreen`, `Admin\CheckSection` (the check box on that screen), `Rest`, `Cli`.
- **When it runs:** on `template_redirect`, first; REST content routes through `rest_pre_dispatch`.
- **v0.2 components:** `Page\LoginForm` (F10: the form's HTML, called by `Page` only when the setting is on and the page is showing) and `Schedule` (F11: given the stored window and the time, says waiting, active or ended, and the seconds to the end; schedules and clears the boundary events; `Mode` asks it, `Gate` and `Response` use the answer). Both are new in this file's list; v0.1 components do not change names.

| Stored | Where | Default | Removed on uninstall |
| --- | --- | --- | --- |
| Mode, page text, colours, roles, paths, token, time switched on | one option `perfmaint_settings`, autoloaded, under 4 KB | Live | yes, unless "keep data" |
| Last check result | option `perfmaint_last_check`, not autoloaded | none | yes |
| Bypass cookie `perfmaint_pass` | the visitor's browser, 7 days | only after the private link is opened | expires |

**v0.2 additions:** inside the same `perfmaint_settings` option (still under the 4,096-byte limit above): `login_form` (bool, default off), `window_start` and `window_end` (UTC timestamps, default none). No new option, no personal data. Two single WP-Cron events (`perfmaint_schedule_boundary`) exist only while a window is set. The admin screen adds, to the v0.1 states: schedule empty, waiting, active until a time, ended, invalid (end not after start), cron disabled warning. Roles: only `manage_options`.

- **Storage budget:** `Settings::update()` refuses a save whose stored option would be over 4,096 bytes, with `perfmaint_too_large` (400), and stores nothing; the 200-character path and 50-path caps still apply.
- **REST:** `POST /mode`, `POST /check`, `POST /token`, `GET/POST /settings`; all `manage_options` with the REST nonce.
- **Hooks:** filter `perfmaint_show_page( $show, $request_path )`; filter `perfmaint_page_html( $html )`; filter `perfmaint_cron_disabled( $disabled )` (default `defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON`; decides whether the schedule's cron-disabled warning shows); action `perfmaint_mode_changed( $new, $old )`.
- **Admin:** Settings → Maintenance Mode. The switch and the check at the top, the page's fields with a preview beside them, who gets through below. States: checking, each of the four results, saved, save failed (nothing changed, try again).

| Component | Flows (§8) | Roles |
| --- | --- | --- |
| `Mode`, `Response`, `Page` | 1, 2, 3, 7 | administrator, signed out |
| `Gate`, `Bypass`, `OpenPaths` | 4, 5 | administrator, editor, signed out |
| `VisitorCheck`, `CachePurge` | 1, 2, 6 | administrator |
| `Settings`, `SettingsScreen`, `Rest`, `AdminBar` | 1, 4, 7 | administrator, editor |
| `Cli` | 1, 2, 6 | shell |
| `Page\LoginForm` (v0.2) | 8 | signed out, administrator |
| `Schedule` (v0.2) | 9 | administrator, signed out, shell |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front end while off | +0 queries, 0 bytes | PR gate |
| Our page | one response, at most 10 KB of HTML and styles without images, no script | PHPUnit and Playwright |
| Our admin screen | at most 5 queries of our own | PHPUnit |
| A switch | the check is one request to our own site, 10 s at most, after the save | PHPUnit with `pre_http_request` |
| Sign-in form (v0.2) | at most 1.5 KB added to our page, inside the 10 KB above, no script | PHPUnit and Playwright |
| Schedule, front end (v0.2) | +0 queries and 0 bytes while off or with no window; with a window, one comparison of two integers from the option already read | PR gate and PHPUnit |
| Schedule, boundary (v0.2) | one cron event per boundary, not run on a page load of ours; the cache clear is F6's | PHPUnit |

## 11. Compatibility
- WordPress oldest-supported, most common and newest; single and multisite (per site).
- A site added to a network while the plugin is network-active gets its settings when it is created (Live, like any first activation); tests in `tests/phpunit/MultisiteTest.php`.
- **Caches cleared in v0.1:** WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Fastest Cache, and the object cache. Each only if its function exists. A host's own cache can't be cleared; the check finds it.
- WooCommerce, with its Coming soon mode on and off; classic and block themes; Elementor installed.

## 12. Tests that prove it

| Pain or flow | Test | Passes when |
| --- | --- | --- |
| Flows 1–3 | `tests/phpunit/ResponseTest.php`, `tests/e2e/switch.spec.ts` | Status, headers and page are as in §8 |
| P1 | `tests/e2e/edit-page.spec.ts` | The changed heading is what a signed-out visitor reads |
| P3, flow 6 | `tests/phpunit/VisitorCheckTest.php` | Each of the four results, from simulated answers |
| P4, §6.2 | `tests/phpunit/NoAdvertsTest.php` | No code path installs a plugin; no outside link in the admin screen except Learn more and support |
| P6, §6.3 | `tests/e2e/no-third-party.spec.ts` | Every request the page makes goes to the site itself |
| Flow 4 | `tests/phpunit/BypassTest.php`, `tests/e2e/private-link.spec.ts` | Old links stop working |
| Flow 5, §6.4–6.6 | `tests/phpunit/OpenRoutesTest.php` | Each address answers as usual |
| §6.8 | the front-end query budget in `bin/check` | +0 |
| Flow 8 (v0.2) | `tests/phpunit/LoginFormTest.php`, `tests/e2e/login-form.spec.ts` | The form posts to the site's own login, has labels, no script, no outside request; absent when off |
| Flow 9 (v0.2) | `tests/phpunit/ScheduleTest.php`, `tests/e2e/schedule.spec.ts` | Waiting, active and ended give 200, 503 with the right `Retry-After`, then 200; bad window refused; events replaced and removed |
| Flow 9, §6.8 (v0.2) | the front-end query budget in `bin/check` | +0 with Live and with a window set |
| Flow 9 on the command line (v0.2) | `tests/phpunit/CliTest.php` | `status` exit code follows the effective state |

Edge cases: WordPress in a subfolder; plain permalinks; a site whose home page is excluded; a logo in SVG; right-to-left; keyboard only and axe in light and dark.

## 13. Privacy, security and outside connections
- **Outside connections: none.** The check calls the site's own address.
- No personal data stored. One cookie, only for someone who opens the private link.
- **v0.2:** still no outside connections and no new personal data. The sign-in form sends the visitor's username and password only to this site's own `wp-login.php`; our code never reads, stores or logs them. Schedule times are site settings, not personal data. Time fields are parsed as dates and refused if invalid; "Expected back" is escaped on output.
- The token is 32 random characters, compared with `hash_equals`. Text is limited to the allowed tags and escaped on output. The path list is matched as text, never as a pattern.

## 14. Install, upgrade, deactivate, uninstall
Activation changes nothing for visitors. Deactivation: the site is live at once; settings kept, so reactivating turns the page on again if it was on; boundary events removed; caches cleared if the page was on. Uninstall removes the settings option unless "keep data" is ticked, and always removes the last check result and the boundary events.

## 15. Open questions
1. "The only one that shows what visitors get": install the four plugins above and look, before it goes in public copy. (The lead, before the readme.)
2. **(v0.2)** Whether login-protection plugins (which watch `wp-login.php`) treat a form posted from our page the same as one from the login screen. Not known from this file; test with one such plugin installed before v0.2 ships.
3. **(v0.2)** Whether a site with `DISABLE_WP_CRON` and a real server cron runs our boundary events on time. Not known from this file; the screen's warning covers the doubtful case.

**Decided** (2026-12-17):
1. **All free, no Pro version.** It's small, and free is the point.
2. **Name:** Performant Maintenance Mode.
3. **The admin-bar item.** Our rule is no admin-bar items. This is the one exception: only while visitors are locked out, only for people who can turn it off. Forgetting it's on is the expensive mistake.
4. **503 is the default for maintenance**, 200 for coming soon.
5. **Cache-clearing functions** (checked against each plugin's own source on wordpress.org SVN trunk, 2026-12-25; none dropped):

| Cache | Function we call | Present only if | Arrived in |
| --- | --- | --- | --- |
| WP Super Cache 3.1.7 | `wp_cache_clear_cache()` (`wp-cache-phase2.php`) | `function_exists` | not stated |
| W3 Total Cache 2.11.1 | `w3tc_flush_all()` (`w3-total-cache-api.php`, "Purges/Flushes everything") | `function_exists` | not stated |
| WP Rocket (GitHub `develop`) | `rocket_clean_domain()` (`inc/functions/files.php`, "Remove all cache files for the domain") | `function_exists` | 1.0 (`@since 1.0`) |
| LiteSpeed Cache 7.9.5 | action `litespeed_purge_all` (`src/api.cls.php`: `add_action( 'litespeed_purge_all', Purge::purge_all )`) | `defined( 'LSCWP_V' )` | not stated |
| WP Fastest Cache 1.5.7 | `wpfc_clear_all_cache( $minified )` (`wpFastestCache.php`) | `function_exists` | not stated |
| Object cache | `wp_cache_flush()` (WordPress core) | `wp_using_ext_object_cache()` | WordPress 2.0 |

## 16. Sources
- WordPress.org plugin pages, API and reviews linked above, 2026-12-17.
- Google, "Temporarily pause or disable a website": https://developers.google.com/search/docs/crawling-indexing/pause-online-business, 2026-12-17.
- WooCommerce, Coming soon mode: https://woocommerce.com/document/woocommerce-coming-soon-mode/, 2026-12-17.
