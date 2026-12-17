# Lane cloud-sweep-fixes-1217 (thematiq + launchpad, priority 1)

The coordinator swept cloud.conduction.nl on 17 Dec 2026 (thematiq 1.3.0-beta.7, conduction-new, Nextcloud 35.0.3) with `~/memcap-work/environments/sweep/sweep.mjs` (axe wcag2a/2aa/21a/21aa + covered/clipped controls), the ten core apps + Launchpad Today, light and dark, 1440 and 390. Reproduce each finding in an NC 35 sandbox (ENV-INSTALL recipe, build-core-c 04:48Z; install the app concerned), fix what CSS or our own code can fix, and say in the PR which findings are Nextcloud/app markup that CSS cannot fix (then open an upstream issue text in the PR body for Ruben to file; do not file it yourself).

Findings (rule, nodes, sample selector):
- **Phone 390, every app (shared layer):** the header unified search field "Apps, files, messages, and more" is clipped, and the app's own search ("Search contacts" in Contacts) is clipped and covered. "Open navigation" is clipped in Talk. Fix in header-workplace.css / workplace-layout.css so the header search collapses to its icon on phone and nothing overlaps the app's own search.
- **Contacts:** listitem 74 (`#<uid>` rows outside a list), nested-interactive 44 (`div[aria-label="Select <name>"]` checkbox inside the row link), label-content-name-mismatch 2 (`button[aria-label="Open the contacts app settings"]`).
- **Calendar:** listitem 22 (`.app-navigation-entry-new-calendar`, `#nc-vue-*`), list 2 (`.app-navigation-list`), label-content-name-mismatch 4 (`td[aria-labelledby=fc-dom-*]`).
- **Notes:** aria-required-attr 2 (`.splitpanes__splitter`), role-img-alt 4 (`.material-design-icon[aria-label=""]`), aria-input-field-name 4 (`.tiptap`).
- **Files:** aria-input-field-name 4 (`.tiptap`, the folder description editor).
- **Deck:** list 4 / listitem 6 (`.app-navigation-list`, `.app-navigation-entry__children`). **Tasks:** list 2 / listitem 4 (`.app-navigation-list`).
- **Launchpad Today (ConductionNL/launchpad, our own code):** color-contrast 2 on `.today-first__action--secondary` (light and dark). Fix in launchpad.
- Talk: 2 covered controls on desktop (Filter/sort, Join a conversation) and 10 on phone: check whether thematiq's spreed.css overlaps them.

Many list/listitem findings may come from thematiq turning navigation lists into something axe reads as broken (check whether `display: contents` or role changes in our sheets cause them before calling them upstream). One PR per repo per run, non-draft when done, `READY <repo>#<pr> <sha8>` per PR; `Refs` only, no closing keywords. Rules: accounts/WORKER.md.
