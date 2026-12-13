> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane TM: thematiq menu policy, the admin decides what users may change (thematiq development; generic)
Ruben, 1 Dec 2026 10:30 UTC. Today thematiq has admin defaults (`menu.<key>` app values) and per-user overrides, but the
overridable keys are hard-coded (lib/Service/AppMenuSettings.php `PERSONAL` = order, pinned, hidden, externalApps,
showCreateButton, showCreateRow, showContactsMenu). Every user can always unpin or hide what the admin set. Build:

Spec first: openspec change `apps-menu-personal-policy` in thematiq (proposal, design, tasks, spec delta with scenarios
on openspec/specs/apps-menu-settings). Requirements to spec:
1. Per personal key the admin chooses a policy: `free` (user may change, the default, so existing installs are
   unchanged) or `fixed` (admin's value applies to everyone; user value ignored).
2. `pinned` and `hidden` and `externalApps` also get `additive`: users may add their own entries but cannot remove or
   reorder the admin's (pins: admin pins first, user pins after, total MAX 5 still holds; hidden: users may hide extra
   apps but cannot unhide an app the admin hid; externalApps: users add their own, cannot remove the admin's).
3. Stored as app value `menu.personalPolicy` = {"pinned":"additive","order":"fixed",...}; unknown keys/values refused.
4. ENFORCED ON THE SERVER: AppMenuSettings resolves effective values with the policy; saveOverrides refuses a fixed key
   and strips admin entries an additive save tries to remove (or refuses: decide, spec it). The read path ignores
   stored user values for fixed keys (do not delete them: switching back to free restores them).
5. UI: in the admin menu settings, per key a choice "Gebruikers mogen dit aanpassen / alleen toevoegen / vast"; in the
   person's menu settings a fixed key is shown read-only with "ingesteld door de beheerder" (or hidden), an additive
   list shows the admin's entries locked. Dutch + English strings, sentence case.
6. Seedable: occ or config-bundle import accepts menu.personalPolicy (ConfigBundleService), and the theme sets can carry
   a default. kvk-demo: pinned=additive (Intranet, Dossiq, Pipelinq, Agenda, Mail always there), hidden=additive.
   Coordinate the kvk-demo seed line with lane KH via log/KH.md (KH owns seed.sh; append a NOTE line there).
7. Audit log the policy change like other menu settings (SetupActions/records audit).
Tests: PHPUnit for every policy x key path incl. refusals; vitest for the settings UI. Small PRs: (a) spec, (b) server
policy + API, (c) admin UI + personal UI, (d) seed/bundle support. Zuiddrecht unchanged (all free). DONE when merged and
kvk-demo builds it (THEMATIQ_REF) with the kvk policy seeded.
