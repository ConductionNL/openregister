# Feedback to build before the next movie round

Ruben, 4 Dec 2026: "first build all our feedback, then make new movies".
No movie is re-recorded or published until every open line below is done
(or Ruben drops it). Then one round records all movies on the newest pins.

| # | Feedback (Ruben) | Owner | Status |
|---|---|---|---|
| 1 | Koppelingen sidebar redesign: one 'Koppelen aan' row, '+' type menu, compact linked cards | integrator (coordinator apps-extra-fd) | DONE: openregister main 7ee61dce (#11654-#11657) |
| 2 | 'Taak toevoegen' dialog: Toegewezen aan (default me) + Takenlijst, nicer design | integrator, same spec | DONE: openregister 7ee61dce |
| 3 | Ministry header: the voorbeeld map mark at the left, per board rijkshuisstijl-Header | RHP (KvK coordinator apps-extra-d1) | routed |
| 4 | Loading state looks like the loaded dashboard (background, square blocks) with the boards' animated skeletons, every house style | KD (KvK coordinator) | routed |
| 5 | KVK: Sanne's own start page at /apps/launchpad/ (regression on dev heads) | KD2 (KvK coordinator) | bisecting |
| 6 | Sendent hero tile: logo mark only, like Conduction and Nextcloud | KD (KvK coordinator) | routed |
| 7 | No 'demo' portal on a fresh PortalIQ install | helper-portaliq-1 (apps-extra-fd) | routed |
| 8 | Only designed portals: school portal out of education | demo-school (apps-extra-fd) | routed |
| 9 | Only designed portals: Zuiddrecht citizens' portal out | workspace-demo (me), chore/portals-only-designed | test run |
| 10 | Ministry screens to the 17 rijkshuisstijl boards | RHP | in progress |
| 11 | Baarn screens to the 9 baarn boards (app menu, launchpad pages next) | BHP | in progress |
| 12 | KVK review 3 Dec: widget skeletons per layout, radius token (square corners), multiselect chips, tabs with 'Meer...' | helper-dossiq-1, helper-portaliq-1, helper-dossiq-3, demo-business-style + helper-pipelinq-1 | ask status |
| 13 | decidiq Besluiten list: title column full width, ellipsis at the end (nc-vue #2785 via decidiq on @dev) | demo-ministry | waiting nc-vue |
| 14 | Movie pacing: no dead seconds, card holds by reading time, loading off camera | workspace-demo (me), agent on feat/movie-pacing | building |
| 15 | Speed of the apps: PHP opcache A/B, then the slowest endpoints per app to the lanes | workspace-demo (me), perf/* runs | measuring |
| 16 | La Frankendesk movie in English (data + script) | demo-ministry (done) + me (script test run) | testing |

Done already: browser notification for Daan, notification icon, Daan's Mijn taken widget,
red unread bell, designed Nota/Collegeadvies/Wdto/KVK letter, one-bar header, caption card r4.
