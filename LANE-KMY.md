> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KMY: the best NL Design "Mijn" environment ever, for Mijn KVK (research + design, Fable; Ruben 5 Dec 2026)

Ruben: "In the Mijn KVK environment I also miss tiles and good NL designs for the Mijn environment. Let Fable do research and see whether it can find screenshots of the current KvK Mijn environment. And make the Mijn environment truly fantastic: the very best NL Design Mijn environment Fable has ever made."

This is design only (boards in ConductionNL/design-system). Lane KPB builds it afterwards.

## Phase 1: research (start now)
1. Find out what the real Mijn KVK (mijn.kvk.nl / kvk.nl "Mijn KVK") looks like after login and what it offers: the dashboard, tiles, the status of an application (inschrijving, wijziging, uitschrijving), messages and documents from KvK, company data, extracts, UBO, annual accounts, and authorisations (eHerkenning). Use WebSearch and WebFetch: KvK help pages and manuals with screenshots, news items, YouTube walkthroughs, and design write-ups (KvK has published on its design system). Keep the source URLs.
2. Study the best NL Design System "Mijn" environments as the bar to beat: Mijn Overheid, Mijn Amsterdam, Mijn Utrecht/Den Haag, Mijn Belastingdienst, the gemeente "Mijn omgeving" patterns, and the NL Design System community components and patterns (Utrecht, Amsterdam design system, Rijkshuisstijl community, the "Mijn omgeving" and "Overzichtspagina" patterns on nldesignsystem.nl).
3. Write `research/kvk-mijn/FINDINGS.md` on this state branch: what Mijn KVK contains (the information architecture), what the best Mijn environments do well, with source URLs. Describe screenshots and link them; never commit or reproduce copyrighted images or the real KvK trademark. Everything we draw is a mock-up in the kvk token set.

## Phase 2: design (after phase 1; read log/KPD.md for the portal frame KPD settles: header, Mijn KVK lockup, grid, square corners)
Draw a coherent set of boards (`kvk-Pt<Name>`, the same source and preview layout as `screens-src/kvk/PtStart.dc.html`). At least:
- **PtHome**: the Mijn KVK dashboard after login. Greeting with the company name and KvK number, status tiles for running applications, a tile grid for tasks (Wijziging doorgeven, Uittreksel bestellen, Jaarrekening deponeren, UBO, Machtigingen, Berichten), and a "what needs your attention" block.
- **PtStatus**: the status of an application (Fenna's inschrijving of Bakkerij De Gouden Korst), with a step indicator, what happens next, the documents, and contact.
- **PtMessages**: messages and documents from KvK (the confirmation letter as a message with the PDF).
- **PtCompany**: my company data (Handelsregister extract view, trade names, address, activities, and a change button).
Use NL Design System components and patterns throughout (cards, tiles, step indicator, data list, alerts, table, side navigation), the kvk tokens, square corners (Ruben's decision), WCAG AA, Dutch copy in the KvK voice (B1, je-vorm as kvk.nl uses), and Fenna Roelofs / Bakkerij De Gouden Korst / HR-2026-0412 as the demo data. Make it truly excellent: a clear hierarchy, generous whitespace on one grid, and a calm, trustworthy government look.
Merge on design-system main yourself ([skip ci]; NEEDS-COORDINATOR if refused). In log/KMY.md write each board's measurable spec (layout grid, sizes, components) for KPB, then `DONE`.

Rules: BUILD-BRIEF.md applies (Lease rule, [skip ci]). Design on Fable, no app code. Coordinate with KPD through the logs: KPD owns the header/frame and PtStart/PtSignIn, KMY owns the logged-in Mijn pages.
