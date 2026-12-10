# done-launchpad (cloud) 2026-12-05 18:08Z-: pixel coverage of launchpad's 77 boards, and the two never measured

Rig: NC 34.0.6 + PostgreSQL 16, php -S, launchpad development b5600f8e, thematiq development (default Nextcloud look, no token set), no demo seed. compdiff from design-system main (shallow clone of 5 Dec), 1440 wide.

## Coverage (design-system preview/screens/boards/Lp*.html, old Dutch names via BOARD-ALIASES.json)
- 77 boards. 70 appear in an earlier pixel report on this branch (pixel/launchpad-*.md, demo-showcases-2026-11-29.md, shell/page audits of 29 Nov) or in REVIEW-LAUNCHPAD.md; that is "looked at", not "matched".
- Never measured before this run: LpFlows, LpFlow, LpReports, LpDemoDeBron1440, LpDemoDeLinden1440, LpDemoGemeenteDuin1440, LpDemoKcc1440 (the four 1440 showcases have 1920 rows in demo-showcases-2026-11-29.md: 0 of 10 showcase boards MATCH there, gaps G1-G13).
- There is no launchpad specs.tsv / REVIEW boards.json in design-system, so runall.sh cannot run the whole set; the demo setups' rows live in workspace-demo .github/compdiff/<setup>.tsv (zuiddrecht, kvk, frankendesk measured 4-5 Dec, see launchpad-2026-12-04/05 reports).

## Measured this run (both boards are stale against screens-src; --allow-stale-board)
| board | route | result | remaining difference (reason) |
|---|---|---|---|
| LpFlows | /apps/launchpad/flows | 0 paired / 3 board components | live is the shared flow list (OpenRegister/nc-vue OrFlowOverviewTable family): a Flows / Runs this week tab strip and a view switcher where the board has a page header "Flows" + subtitle with Download / Actions / New flow in the header; chips All/Active/Paused/With errors vs board Alle/Actief/Gepauzeerd/Concept; table + pager not compared (no flows on the rig). Fix belongs in the shared flow list or its launchpad page config. |
| LpReports | /apps/launchpad/reports | 2 paired, 2 flagged, 6 missing | live is a two-card gallery; the board also draws the cards' subtitle line and footer link (Rapport openen / Naar de lijst), the "Kant-en-klare rapporten" table inline (report, what it shows, source, status, Open + Save as dashboard) and a "Dashboards, in het kort" figures row (4 counters + Open report). Needs a composed page (gallery + index + figures), launchpad manifest work. |
| LpWorkspace | /apps/launchpad/ | 2 paired of 22 | not comparable on this rig: e2e residue dashboards and no token set (board draws Fira Sans + zuiddrecht chrome); measure on a seeded demo setup. |

Per-board compdiff reports: pixel/launchpad-2026-12-05-done-cloud-d/.
