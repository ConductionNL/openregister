# Lane portal-signin-logo-1221: the emblem takes a hex cell, and readable help text

Repo: ConductionNL/portaliq (base `main`). Board repo: ConductionNL/design-system (amend board conduction/PtSignIn in the same round). Live: https://mijn.conduction.nl/ (cloud.conduction.nl, portaliq 0.3.0-beta.27). Reference: the workplace login https://cloud.conduction.nl/login (thematiq hex-wave sign-in).

## What Ruben said (21 Dec, looking at mijn.conduction.nl)
"The logo should replace a hex, with the same margins as on the NC login page, and black text on blue is not readable."

## Measured (headless Chrome, 1440x900, signed out)
- Workplace login: the emblem IS one cell of the hex grid: `span.cn-hw-logo` > `img` at x 69, y 48, 63x73 px, sitting exactly on a grid cell (cell polygon `cn-hw-cell-1`, points 0,-38 32.91,-19 32.91,19 0,38 -32.91,19 -32.91,-19, so 65.8x76). That cell is not drawn as a hex; the emblem takes its place. The wordmark `div.logo` follows at x 150, y 70 (160x28).
- mijn.conduction.nl: the emblem and wordmark float over the grid, not aligned to a cell; a hex outline shows behind and around the emblem.
- mijn.conduction.nl left column, "Nog geen account?" block: the h2 is white, but the paragraph "Is je organisatie klant? ..." and the link "Neem contact met ons op" are rgb(10, 23, 47) (dark navy) on the blue ground. Unreadable.

## Tasks (one PR, ready as soon as green)
1. Place the emblem the way the workplace login does: reuse the same hex-wave mechanism (cn-hw-logo, a grid cell replaced by the emblem), so position, size and margins match the workplace login exactly at every width. Do not hand-position it with fixed pixels; if the hex-wave code lives in thematiq or nc-vue, use that shared piece (grow it there if needed) rather than copying it.
2. Every text in the left column on the dark ground uses the light text token (same colour as the headline and the three points), including the "Nog geen account?" paragraph and the "Neem contact met ons op" link (underlined, light). Check contrast is at least WCAG AA (4.5:1). Check the same block on mijn.commonground.nu still reads well on its yellow panel (dark text is right there): use the portal's token for "text on panel", not a hard colour.
3. Amend the board.

## Verify
- Touched unit/node tests, `npm run lint`, `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0).
- Render both sign-ins locally (1440x900 and phone width), side by side with cloud.conduction.nl/login for the logo, and attach the screenshots to the PR.
- Write `READY <pr>` in `accounts/lastrun/portal-signin-logo-1221` and stop. The laptop coordinator merges, releases and deploys; do not deploy to cloud.

## Rules
Never rebase a pushed branch (merge origin/main). No AI trailers in commits. Kill processes by PID only. No em-dashes or Title Case in user-facing copy.
