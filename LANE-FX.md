> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane FX: La Frankendesk, the best design we ever made (design-system main + thematiq development; design work, Fable)
Ruben, 1 Dec 2026 13:00: "we need to do better on the La Frankendesk designs, and for that we can use Fable. They need to
closely follow the La Suite designs, but let's make it the best design we ever made. The EDIC programme has a very cute
picture of a baguette, cheese and pretzel; I would like an SVG of that in the project and use that in the grey theme on
the background."

## 1. Study La Suite first (write findings to log/FX.md before drawing)
La Frankendesk = the French La Suite numerique look stitched onto German openDesk parts (blog conduction-website
academy/2026-08-11-la-frankendesk). Read the real thing, not memory: lasuite.numerique.gouv.fr, the suitenumerique
GitHub org (docs, meet, drive, people, and the Cunningham design system/tokens: github.com/suitenumerique/cunningham),
their live screenshots and CSS tokens (type scale, spacing, radii, colours, focus rings, buttons, inputs, nav, cards,
empty states, illustrations). Note what makes La Suite feel like La Suite. Follow it closely; where openDesk parts
show, they wear La Suite's clothes. Our existing frankendesk token set (thematiq css/tokens/frankendesk.css) is the
start; correct it where La Suite differs.

## 2. Redesign every La Frankendesk board to that standard
screens-src/frankendesk: Header (lane FH owns Header.dc.html until log/FH.md says DONE; build on its result), Sidebar,
SignIn, SignInDark, LpToday, DqCases. Add the boards a complete set needs, as KvK has: AppMenu, DqCase (case detail),
LpTeamLead (team lead start), a contact/organisation page. Real, fictional content in the La Frankendesk story (the
Joint Office for Shared Workplaces; Ines Carvalho etc. from the existing boards), Dutch copy with English i18n as the
other sets do, sentence case, no em-dashes. Quality bar: every spacing on the scale, every colour a token, AA contrast,
visible focus, light AND dark. Keep the ADR/board conventions of design-system (#1293 and the KvK set are the model);
rebuild previews/thumbs. Small PRs per board or pair of boards; merge on green.

## 3. The illustration: USE EDIC's OWN PICTURE, do not draw one (Ruben, 1 Dec 2026 13:15)
Ruben: "don't draw one, find the image and use it". The coordinator scanned all 23 pages of digital-commons-edic.eu
(sitemap) and did not find it; Ruben is asked where it is. WAIT for `IMAGE: <url or path>` in log/FX.md before doing
step 3 and 4. Do not draw, trace or generate a substitute. When the image arrives: keep the original file (record its
source URL and licence in the commit and in an adjacent SOURCE.md); if it is SVG use it as is (optimise only); if it is
a raster, use the raster as is at a sensible size, and say so. Store it in design-system screens-src/frankendesk/
illustrations/ and thematiq img/illustrations/. Licence (CORRECTED 1 Dec 13:40): the picture is La Suite numerique's "Europe <3 open source" illustration, the image of
the Docs project (France, Germany, Netherlands). Original: github.com/suitenumerique/docs documentation/assets/
europe_opensource.png (repo licence MIT; in the repo since before Jan 2025, then named europe<3opensource.png; the same
600x600 PNG is in suitenumerique/.github, hub, projects, accounts, conversations, calc). MinBZK's MijnBureau copy is a
re-use. No SVG or larger original exists publicly. Credit: "Illustration: La Suite numerique (suitenumerique/docs),
MIT" in SOURCE.md (include the MIT notice), thematiq REUSE/credits and La Frankendesk's about/legal text. Meanwhile do steps 1 and 2.

## 4. Use it on the grey ground (light theme)
Use the tone-on-tone variant as a subtle background on La Frankendesk's grey page ground: through the GENERIC page
watermark option lane TQB built in thematiq (page_watermark, --thematiq-page-watermark-*; read TQB's log for the merged
names), set for the frankendesk set only. Behind content, under every card, never reducing contrast; hidden or adapted
in dark mode and print. Show it on the boards too (LpToday, DqCases) so board and live agree.

## Hand-off
For anything thematiq/launchpad must implement, write `NOTE FD: <what, which board, which option>` in log/FD.md; FD
builds it into the frankendesk set and seed. Shared-code changes go behind options with the old default (BUILD-BRIEF).
DONE when the boards, the illustration and the background are merged and FD has the notes.
