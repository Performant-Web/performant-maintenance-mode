# Rolling back Performant Maintenance Mode

This page says how to go back to an earlier copy of the plugin, what the plugin leaves in your database, and what turning it off stops. Each claim names the code that makes it true.

## Before you start

1. **Decide whether visitors should see the site while you roll back.** The page is on for visitors until you switch it to Live or the plugin stops running. Set Live first (Settings → Maintenance Mode, or `wp performant-maintenance off`) if you want the site back at once.
2. **Keep a copy of the zip you are replacing**, so you can put it back.

Your WordPress admin, `wp-login.php` and WP-CLI keep working throughout. The plugin never locks the owner out (SPEC §6.4).

## Going back to an earlier zip

Replace the plugin files; do not delete the plugin first.

1. Plugins → Add New Plugin → Upload Plugin, choose the earlier zip, and choose **Replace current with uploaded**. (Or replace the `wp-content/plugins/performant-maintenance-mode` folder by hand.)
2. Check the Plugins screen shows the earlier version and that it is active.
3. Check the page: Settings → Maintenance Mode → "Check what visitors see".

Replacing the files keeps your settings. Deleting the plugin does not: deleting runs the uninstall, which removes the settings unless "keep data" is on (see below). `src/Lifecycle.php` `on_uninstall()`.

**Version note.** 0.1.0 is the first release, so there is no earlier version of this plugin to go back to. The steps above apply to later releases. To go back to no plugin, use the next section.

## Going back to no plugin

1. **Deactivate** the plugin (Plugins screen, or `wp plugin deactivate performant-maintenance-mode`). The site is live for visitors at once: the plugin's hooks go away, so nothing decides to show the page. `src/Lifecycle.php` `on_deactivate()`.
2. Optional: **delete** the plugin to remove its data. See "What is removed" below.

If the plugin folder is removed from the server without deactivating it, WordPress does not run any of the plugin's code, so the site is live as well. The settings stay in the database in that case.

## What the plugin stores

| Where | Name | What it holds | Removed by |
| --- | --- | --- | --- |
| Options table | `perfmaint_settings` | The chosen mode, page text, colours, roles, private link, open paths, the schedule window, and "keep data". Autoloaded; kept under 4 KB. | Uninstall, unless "keep data" is on. |
| Options table | `perfmaint_last_check` | The result of the last "What visitors see" check. Not autoloaded. | Uninstall, always. |
| Cron | `perfmaint_schedule_boundary` | One-time events at the start and end of a schedule window. Exist only while a window is set. | Deactivation and uninstall. Saving a schedule replaces them. |
| Browser cookie | `perfmaint_pass` | Set in a visitor's browser only after the private link is opened. Lasts 7 days. | Expires on its own. The server checks it against the private link token in the settings, so replacing the link ends it. |

The plugin has no custom database tables, and it stores nothing in post meta, user meta or transients. It holds no personal data and makes no outside connections (SPEC §13). The stored items are checked against `src/Settings.php`, `src/VisitorCheck.php`, `src/Schedule.php` and `src/Bypass.php`.

On multisite each site has its own options, and deleting the plugin on a network removes each site's data.

## What is removed

- **Deactivating** removes the schedule's cron events on each site (`Schedule::clear()`), and clears the page caches if the page was on. Your settings are kept. Reactivating does not change the saved mode, so if the page was on when you deactivated, it is on again when you reactivate. Turn it to Live first if that is not what you want.
- **Deleting** (uninstall) removes `perfmaint_last_check`, the cron events, and `perfmaint_settings` unless "keep data" is on. With "keep data" on, the settings stay, so a later install picks them up.

## What turning it off stops

Turning the page off (Live) stops the page at once for every request the server handles. The plugin also clears the page caches it knows about after each switch (see the readme's list); a cache it does not know about may need clearing by hand. The admin bar item "Maintenance is on" disappears with the page.

## If something is still wrong after rolling back

- A cache still holds the page: clear the cache with the caching plugin's own tools. The plugin clears the caches it knows of after each switch, and a host's own cache may need clearing by the host.
- The site still shows maintenance after deactivation: check that no other maintenance plugin is active, and that the page is not set in your theme or by your host.
- You cannot reach the admin: use `wp plugin deactivate performant-maintenance-mode` on the server, or delete the plugin folder. Either way visitors get the site.
