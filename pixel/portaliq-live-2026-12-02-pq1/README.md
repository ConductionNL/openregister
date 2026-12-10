# portaliq live pass, 2 Dec 2026 late (helper-portaliq-1)

Rig: Nextcloud 34 on PostgreSQL 16 (own port), OpenRegister main 2c3aaa74, portaliq development 2fc951fc, dossiq 3efb452d, opencatalogi 6d38190, integriq and thematiq development. `portaliq:example-site:install zuiddrecht` after every app is enabled, then `openregister:example-set:install zuiddrecht`, one cron run first (value lists). Sanne by the demo sign-in. Boards from identity.conduction.nl/screens at ds=zuiddrecht.

- home-*: board Home. before = development (the site installed before opencatalogi was enabled leaves out the counts and featured blocks: they carry requiresApp). after = with the Home PR: card-title heading, syllable breaks, featured list under Nieuws.
- mijn-*: board MyOverview, with the MyOverview PR ("Wat kan ik regelen" tiles).
- parkeren-*: board ThemeOverview. before = two empty task rows; after = titles and days.
- Woo publications only install with a TOOI id on the Zuiddrecht organisation (set by hand here; queued as BLOCKED for OR/opencatalogi).
- parkeren-live-2: with the action-card links and the day without the year.
- esther-mijn / sanne-mijn: a-portal-leaves-out-actions task 5 after portaliq#3367.
- notices-live: the close control after the notice PR (board Home draws the same; its Storing band is pale red, a thematiq token).
- parkeren-live-3: the running case's title as a link to its case page.
