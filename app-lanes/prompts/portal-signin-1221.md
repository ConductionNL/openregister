# Lane portal-signin-1221: Commonground sign-in like Conduction's, and a tighter card

Repo: ConductionNL/portaliq (base `main`). Board repo: ConductionNL/design-system (boards are canon: amend the board in the same round).

## Context
Ruben (21 Dec 07:30) asked for the mijn.conduction.nl sign-in to be "as neat and tidy as the workplace version": logo top left, a plain card, all explaining text in the left column. That shipped in portaliq 0.3.0-beta.24 (#4856, #4822) and is live on https://mijn.conduction.nl/ (cloud.conduction.nl, behind the mijn-portals Cloudflare Worker). The Commonground logo shipped in #4826 (beta.25). Two things are left.

## Tasks (one PR, ready as soon as green)
1. **mijn.commonground.nu card** (site file `lib/Settings/sites/mijn-commonground.json` and whatever renders the sign-in): give it the same structure as Conduction, in the Commonground look (yellow panel left, white right; keep its colours, type and logo):
   - card holds only: eyebrow, title "Inloggen op Mijn commonground.nu", ONE short subline, e-mail, password with "Wachtwoord vergeten?" on the label row, Inloggen button;
   - move the "Met je e-mailadres" heading + paragraph (who gets an account) and the "Nog geen account?" block (with "Neem contact op") OUT of the card into the left panel, under the three points;
   - nl and en.
2. **Card height, both portals**: the card ends just under the Inloggen button. Today the Conduction card has ~70 px empty under the button (at 1440x900 the card is 476 px tall, content ends ~600 of 672 px). No fixed min-height on the card.
3. Amend boards conduction/PtSignIn and commonground PtSignIn (design-system) to match, if they differ.

## Verify
- Unit/node tests of what you touch, `npm run lint`, and `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0).
- Render both sign-ins locally (signed out, 1440x900 and phone width) and attach the screenshots to the PR.
- Write `READY <pr>` in `accounts/lastrun/portal-signin-1221` and stop. The laptop coordinator merges, releases and deploys; do not deploy to cloud.

## Rules
Never rebase a pushed branch (merge origin/main). No AI trailers in commits. Kill processes by PID only. Board copy follows the Conduction writing voice (no em-dashes, no Title Case).
