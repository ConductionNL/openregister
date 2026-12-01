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

## 3. The illustration: baguette, cheese and pretzel (ORIGINAL artwork)
Draw our OWN SVG of a baguette, a piece of cheese and a pretzel together (France + Germany, the joke of the name). Do
NOT trace or copy the EDIC picture: it is their artwork; make an original illustration in La Suite's illustration
style (flat, few colours from the frankendesk tokens, friendly, clean strokes). Optimised hand-written SVG, viewBox,
no embedded raster, under ~15 KB, title/desc for accessibility, SPDX header comment (EUPL-1.2, Conduction).
Put it in design-system screens-src/frankendesk/illustrations/ and in thematiq img/illustrations/frankendesk-*.svg.
Variants: full colour, and a tone-on-tone version for backgrounds.

## 4. Use it on the grey ground (light theme)
Use the tone-on-tone variant as a subtle background on La Frankendesk's grey page ground: through the GENERIC page
watermark option lane TQB built in thematiq (page_watermark, --thematiq-page-watermark-*; read TQB's log for the merged
names), set for the frankendesk set only. Behind content, under every card, never reducing contrast; hidden or adapted
in dark mode and print. Show it on the boards too (LpToday, DqCases) so board and live agree.

## Hand-off
For anything thematiq/launchpad must implement, write `NOTE FD: <what, which board, which option>` in log/FD.md; FD
builds it into the frankendesk set and seed. Shared-code changes go behind options with the old default (BUILD-BRIEF).
DONE when the boards, the illustration and the background are merged and FD has the notes.
