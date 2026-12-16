# build-zeeland-set: a thematiq token set for the Province of Zeeland (example, public tokens only)

Repo ConductionNL/thematiq, base main, branch feature/zeeland-set, one PR, non-draft only when done and green locally (`COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once, `npm run lint`).

## Decision (Ruben, 16 Dec 2026)
Build a `zeeland` set from the province's PUBLIC brand guide (Beknopte huisstijlwijzer, May 2025). No NL DS theme exists for Zeeland. Permission status: colours, spacing, type scale and our own wave lines are free; the logo, the "lijnenspel" artwork, the coat of arms file and the DIN fonts are NOT to be shipped until the province says yes. Label it as an example ("Provincie Zeeland (voorbeeld)"), as the rijkshuisstijl set did.

## Facts
- Colours: zee donker #3d4853, zee licht #4f5f7a, meekrap licht #c2004b, meekrap donker #9d0318, land licht #82755a, land donker #6d6152. All pass AA on white; meekrap on zee donker FAILS (1.51:1): never pair them for text. Do not use zeeland.nl's link blue #0094f0 (fails AA); links in #4f5f7a.
- Type: DIN Next LT Pro / PF DIN Stencil are commercial: ship Barlow (OFL, fontsource) and add a `font` block asking the admin to upload DIN Next via Custom fonts (same pattern as Roobert).
- Logo: none shipped; put the set on tests/Unit/fixtures/token-set-coverage-allowlist.json with the reason "logo needs the province's permission".

## How
- Token-first and inheriting (`extends` exists now, see thematiq-inheritance): the set holds only its deltas; no app or component selectors in its override file (token-set gate).
- New-set checklist: token-sets.json entry with a licence (our own wording: public colours, no marks), css/tokens/zeeland.LICENSE.md (model it on provincie-zuid-holland.LICENSE.md), ShippedSetLicencesTest entry, docs/reference/token-set-licences.md row, goldens re-recorded (THEMATIQ_GOLDEN_RECORD=1), shell-catalogue.json regenerated.
- Dark: a dark variant on zee donker.
- The login page and Launchpad Today get their look from boards a designer is drawing now (design-system, boards zeeland-SignIn/SignInDark/SignInPhone/LpToday/LpTodayDark, plus screens-src/zeeland/ZeelandSet.buildnote.md). Build tokens, type, dark and the default page set first; when those boards are on design-system main, add the login and Today styling from them (a second PR is fine). Animation uses the motion engine from lane motion-engine if it has landed; otherwise leave motion out.
- Verify: npm run test:core-apps style check on the default page set (Files, Talk, Notes, Tables, Calendar, Deck, Contacts, Mail, settings) light and dark, axe AA; screenshots in the PR body.
- Hand back: `READY thematiq#N <sha8> zeeland set` in COORDINATOR-QUEUE.md.

Research: ~/memcap-work/brand-research/zeeland/REPORT.md on Ruben's laptop is not reachable from the cloud; the facts above are its relevant part.

## UPDATE (Ruben, 16 Dec 2026, later): WE HAVE THE PROVINCE'S PERMISSION
Ruben: "We already have Zeeland permission." So: ship the real logo (the province's own SVG from zeeland.nl, verbatim, not redrawn) and the lijnenspel tide-line motif, use the real name "Provincie Zeeland" without "(voorbeeld)", and do NOT put the set on the logo allowlist. The licence entry and zeeland.LICENSE.md record: brand used with the province's permission (restricted, like provincie-zuid-holland), colours/logo/motif reserved for the province. Fonts are unchanged: DIN is a foundry licence, so ship Barlow plus the admin upload block. This overrides the "Decision" and "Logo" lines above.

## UPDATE (coordinator, 16 Dec ~20:15Z): the Zeeland boards are on design-system main
design-system#1560 merged: zeeland-SignIn (Getij), -SignInDark (Kering), -SignInPhone, -LpToday, -LpTodayDark, all axe clean light and dark; the part screens-src/zeeland/Tide.dc.html; logos/ (the province's own logo SVG, white and dark variants); and screens-src/zeeland/ZeelandSet.buildnote.md (tokens with AA figures, dark values, Barlow plus the DIN Next upload block, layout and login copy for token-sets.json, the login and Today CSS). Build from that note. Give the footer links on the login page a 24 px line box (they are 17 px on the board, allowed by the spacing exception, but make them 24).
