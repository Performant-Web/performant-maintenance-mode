# Roadmap

**Now: v0.1, then v0.2.**

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Mode`, `Settings`, `Gate`, `Response`, `Page` with the defaults, and the lab (§12): F1, F2 and flows 1 to 3. Milestone 2: `Bypass`, `OpenPaths` and the routes that must keep working: F4 and flows 4 and 5. Milestone 3: `Admin\SettingsScreen` and `Rest` with the page's fields and preview, `AdminBar`: F3 and F7. Milestone 4: `VisitorCheck` and `CachePurge`: F5, F6 and flow 6, with open question 2 answered per cache plugin. Milestone 5: `Cli`, Copy diagnostics, uninstall and the multisite suite: F8 and F9. The gate and the always-open addresses come before the screen, because locking the owner out is the worst failure.

**v0.2** (SPEC §7 "v0.2 scope": F10 and F11; flows 8 and 9). v0.2 issues do not wait for a v0.1 release. **Build order, after the v0.1 milestones:** Milestone 6: `Schedule` with the window fields in `Settings` and `Settings::update()` validation (`perfmaint_bad_schedule`), `Mode` asking it, `Response` using the end time for `Retry-After`, and the "Expected back" line: F11 and flow 9 without cron. Milestone 7: the boundary cron events (schedule, replace, remove on deactivation), cache clear and `perfmaint_mode_changed` at each boundary, the cron-disabled warning, and `Cli status` following the effective state. Milestone 8: `Page\LoginForm`, its setting and the screen toggle: F10 and flow 8. Milestone 9: the schedule states on the screen, the query-budget line for a set window, and the multisite suite for both. Each milestone's tests come first (§12).

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships). Not planned, pending Mike (see the v0.2 PR): a live countdown, email signup, a network-wide switch.
