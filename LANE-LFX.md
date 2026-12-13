> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane LFX: a new La Frankendesk style and boards (design-system main; DESIGN work, Fable)
Ruben, 2 Dec 2026 ~11:10: "Let Fable design a new style and screens; it should be based on the current designs and
styles of La Suite and lean on the colours of the French flag." The previous La Frankendesk set (FX, 1 Dec) is the
starting point, not the target. Write "La Frankendesk" in prose; ids stay `frankendesk`.

1. Study first (log findings in log/LFX.md): La Suite numerique as it looks NOW (github.com/suitenumerique: docs, meet,
   drive, people, calendars, messages; their Cunningham design system/tokens; lasuite.numerique.gouv.fr if reachable)
   and the French state palette (DSFR: bleu France #000091, rouge Marianne #E1000F, white; check the official DSFR
   tokens for exact values, tints and accessible pairings). La Frankendesk is the joke of French La Suite stitched onto
   German openDesk: the French flag leads, a German accent may appear sparingly. Do not copy the Marianne logo or the
   République Française bloc-marque (state-only marks); do not use the Marianne font unless its licence allows; pick an
   open alternative and say why.
2. New token set (light AND dark, AA contrast): colours, type scale, spacing, radii, focus, elevation. Put it in
   design-system as the frankendesk set, versioned so the old one can be compared.
3. Header rule (Ruben, with a screenshot of the live demo): in the header the logo is the EMBLEM ONLY (no wordmark
   beside it), and the small line ABOVE the app name reads "La Frankendesk" (not "Joint Office for Shared Workplaces").
   Divider right of the label, apps button before the pins, search field, as on KvK.
4. Boards (screens-src/frankendesk, replace or v2 next to the old): Header, Sidebar, AppMenu, SignIn, SignInDark,
   LpToday, LpTeamLead, DqCases, DqCase, PqOrganisation, with the same story and users (Ines Carvalho etc.), Dutch copy
   + English i18n, sentence case, no em-dashes. The La Suite "Europe <3 open source" illustration (MIT, already in
   screens-src/frankendesk/illustrations) may stay as the background. Rebuild previews/thumbs per repo conventions.
5. Small PRs, [skip ci] on every commit and squash merge (BUILD-BRIEF), merge on local green (scripts/screens build +
   unittest). When done, write `NOTE FD2:` lines listing what thematiq's frankendesk set must change, and DONE.
