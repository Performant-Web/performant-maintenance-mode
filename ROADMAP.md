# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Mode`, `Settings`, `Gate`, `Response`, `Page` with the defaults, and the lab (§12): F1, F2 and flows 1 to 3. Milestone 2: `Bypass`, `OpenPaths` and the routes that must keep working: F4 and flows 4 and 5. Milestone 3: `Admin\SettingsScreen` and `Rest` with the page's fields and preview, `AdminBar`: F3 and F7. Milestone 4: `VisitorCheck` and `CachePurge`: F5, F6 and flow 6, with open question 2 answered per cache plugin. Milestone 5: `Cli`, Copy diagnostics, uninstall and the multisite suite: F8 and F9. The gate and the always-open addresses come before the screen, because locking the owner out is the worst failure.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
