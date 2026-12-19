# conduction-boards-gap-1217 notes (rc-1, 2026-12-18)

Stack recipe that works in the cloud sandbox (no code changed this run, so nothing to push yet):
1. `dockerd > /tmp/dockerd.log 2>&1 &` (as root), wait for `docker info`.
2. Docker Hub answers 429 for redis: `docker pull mirror.gcr.io/library/redis:7.4.9-alpine && docker tag mirror.gcr.io/library/redis:7.4.9-alpine redis:7.4.9-alpine`.
3. The `local` image tag does not exist on ghcr: run `TAG=latest ./demo up conduction --wait` (about 3 minutes), then `TAG=latest ./demo measure conduction <design-system clone>` (about 5 minutes; design-system cloned with --depth 1 from main).
4. workspace-demo main already has the Shell spec on /apps/dossiq/cases and a measurable PtTicket.

Measured 18 Dec 14:35Z (high / medium): Shell 46/11, LpToday 16/5, PqCustomer 15/6, PtTicket 10/7 (now measured), PtHome 12/3, PtTickets 12/6, commonground-PtTickets 14/13, commonground-PtStart 13/3, commonground-PtOrder 13/1, SignIn 10/6, PtMessages 10/8; the rest in the 5-12 range.

Attribution in the report: the Shell nav item rows (h 40 vs 34, radius 6 vs 0, font 15 vs 14) and the pageHeader x/gap findings are attributed to nextcloud-vue (cn-app-root__nav), card border colours on LpToday/PtHome to nextcloud-vue cn-widget-wrapper (live rgb(182,194,221) vs board 229,231,235 / 220,227,240), portal page headers (live 32px, board 36/48px, colour) to the portal/thematiq CSS.
Next run: start with nextcloud-vue (cn-app-root__nav item sizing, cn-widget-wrapper border token) since it moves Shell and LpToday most, then the portal page header size/colour in portaliq/thematiq CSS, then items 2 and 3 of the prompt. Work in a clone of each repo, one PR per repo, rerun measure to prove.

## rc-4, 2026-12-18 (second run of the day)

Finding: the demo image is built from the REF pins in demos/conduction/apps.env, and those pins lag main (thematiq 1.3.0-beta.3 in the image vs beta.11 on main, launchpad beta.2 vs beta.5, portaliq beta.3 vs beta.6, pipelinq beta.2 vs beta.4, openregister beta.1 vs beta.3). So several table rows measure gaps that main already fixes.

Proof on the running demo: thematiq main copied over /usr/src/nextcloud/custom_apps/thematiq (`tar` in, `occ upgrade`), then the Shell sidebar rows measure 12,y 239x40, radius 6, 15px, as the board draws. The old image's token-overrides/conduction-new.css forced `height:34px !important`; main has the `--thematiq-nav-row` rule. Do NOT add nav CSS to thematiq: it is done on main. nextcloud-vue is not the source of the nav rows or the widget border (rc-1's attribution was the generic 'library' bucket).

Done: workspace-demo#350 (DRAFT) bumps all seven pins to main of 18 Dec. Not verified: `./demo build conduction` fails in this sandbox at the Dockerfile `apt-get/npm install -g npm@11` step (no network inside docker build), so the rebuild and the rerun table must come from CI or a laptop.
Next run: when the image is rebuilt with #350 (CI image job on main, or the laptop), rerun `TAG=latest ./demo measure conduction <design-system>` and work the remaining largest rows from the fresh table (Shell non-nav flags: Alle zaken item, captions, panel; LpToday; PqCustomer; portals), not from the stale one. Overlay shortcut for CSS-only apps (thematiq): tar main into the container's custom_apps dir and run `occ upgrade`; apps with a js build (launchpad, portaliq, dossiq, pipelinq) cannot be overlaid that way.

## rc-3, 2026-12-19
workspace-demo#350 is still a draft (READY from rc-4/rc-8), so no rebuilt image to measure; used the CI table on #350 (run 50417977574). Cause found for the portal page-title gap on ~14 boards (live 32px, boards 36 commonground / 48 conduction): the account/Mijn title `#site-account-title` used `utrecht-heading-2`. Opened DRAFTS portaliq#4703 (class -> utrecht-heading-1) and thematiq#3591 (conduction-new `--nldesign-website-heading-1-font-size: 48px`). Not rendered/measured. Title colour (commonground #262d30 vs live navy) untouched. thematiq: token-set-gate regenerates the designed dark file wholesale; restore it and only update the header sha256 (done in #3591). Composer in the sandbox: composer-local route works (gh token is a placeholder).
Next: after #350 merges and the image rebuilds, rerun measure; then these drafts can be proven and marked ready. Remaining: LpToday, PqCustomer, commonground-PtTickets, Shell non-nav flags.

## cx-6, 2026-12-19 08:40Z
READ THIS FIRST: compdiff's summary prints `prop board→live` (design-system scripts/screens/compdiff/summarize.mjs:79: `${fmt(r.board)}→${fmt(r.live)}`). The left value is the board. So `pageHeader header.fontSize 32→48` = board 32, live 48: the portal title was too BIG. Earlier drafts (thematiq#3591, portaliq#4703) enlarged it; closed.
Live source of the size: portaliq css/site-theme.css account title rule (`.pq-account__content > h1`, `#pq-account-title`...) = `--nldesign-website-account-title-size` else heading-1. Fix: thematiq#3600 sets account-title size/line-height (+ letter-spacing for conduction-new), portaliq#4719 makes the rule read letter-spacing. Overlay probe in the sandbox demo: conduction 32px/-0.64px, commonground 32px.
Local probe recipe: dockerd; redis via mirror.gcr.io; `TAG=latest ./demo up conduction --wait` (~2 min, :8810); Playwright sign-in steps from .github/compdiff/conduction.tsv; overlay CSS files with docker cp into /usr/src/nextcloud/custom_apps/<app>/css (latest image is still thematiq beta.3 / portaliq beta.3).
thematiq PHPUnit locally: copy the clone under /opt/nextcloud-35/apps-extra/, composer-local route, THEMATIQ_GOLDEN_RECORD=1 re-records goldens; also run scripts/generate-shell-catalogue.php and generate-token-reference.php; a new portal-read token needs a role in css/public-bridge.css and a line in tests/vitest/fixtures/portal-site-nldesign-readers.json. main baseline: vitest 4 red (layoutBudget x3, headerWorkplace divider).
Remaining on the title: titleX 136 vs 112 (conduction) / 114 (commonground) and titleY; commonground colour navy #143462 (live #262d30).

## cx-3, 2026-12-19T09:06:27Z
thematiq#3600 (READY, 5d8313dd, main merged): page column tokens (conduction-new --nldesign-website-page-max-width 1280px / -page-gutter 32px = board .cn-wrap; commonground 1260px / 24px = board 1212 content + 24) move the Mijn title x 136 -> 112 / 114; commonground --nldesign-website-heading-color: var(--commonground-color-navy) makes portal h1/h2 navy as the boards' g-h. No portaliq change needed (site-theme.css already reads the column tokens under the designed header). Measured by Playwright token injection (addStyleTag on :root) in TAG=latest demo: logo x 120 and secondary-row inset unchanged.
Header note: conduction PtHeader board inner div is content-box (max 1280 + 32 pad -> logo x 80), commonground PtHeader 1212 + 24 (logo x 114); live logo x 120 on both. Not changed: compdiff does not flag it; header-max-width/header-gutter tokens would do it (kvk: 1212px / 0px).
titleY: commonground live header is 204px (secondary tab row wraps 'Mijn omgeving' to a 2nd line, plus a 'Je gegevens' tab the board puts in the account menu); fix in mijn-commonground.json residentMenu (portaliq) would move titleY most.
Probe script recipe: log in via input[name=user]/[name=password] + button[type=submit] (passwords in workspace-demo .github/compdiff/conduction.env); first Fatima login attempt sometimes lands back on the sign-in page, retry.

## cx-6, 2026-12-19T10:56:56Z
Fresh full table (sandbox, TAG=latest, design-system#1573 branch, every signed-in portal row signed in, no sign-in failures): identical to the coordinator's 08:08Z table (Shell 43/11, commonground PtTickets 14/14, LpToday 15/5, PqCustomer 15/6 ...). So the 10:00 CET 'signed-in numbers are invalid' worry does not hold for the current image: portaliq's form posts to /login, which compdiff allows. design-system#1573 makes a failed sign-in fail the row ('not measured') instead of comparing with the sign-in page, and removes a stale <board>.json on failure.
commonground footer: thematiq#3605 + portaliq#4725 fix the 'card: Contact' header style on 7 boards. Remaining on it: the footer grid (board columns 1.4fr 1fr 1fr 1fr, gap 40 inside 1212; live title x 566 vs 501.5) in portaliq's designed footer; commonground pageHeader rows need an image with thematiq#3600 before they can be judged.
Overlay recipe: docker cp the image's own css file out, patch it, cp back + chown www-data (the image's css differs from main; do not copy main's file over).
NEXT: footer grid (portaliq), LpToday news card / Mijn taken inset / hero (cx-7's list), PqCustomer, commonground-PtTickets elements.

## rn-6, 2026-12-19T11:09:55Z
Draft portaliq#4726: designed footer grid 2fr/48px -> 1.4fr/40px (board columns 1.4fr 1fr 1fr 1fr, gap 40). Not measured (no stack started this run, short run); mark ready after a compdiff rerun shows the footer title x moving 566 -> ~501 on commonground. stylelint/prettier need npm ci in portaliq (not installed in the sandbox clone).

## rn-7, 2026-12-19T11:44:04Z
portaliq#4726 (now READY) + thematiq#3606: footer grid via set tokens. Trap: portaliq css/site-theme.css has TWO designed-footer grid rules; the one in '@media (min-width: 1025px)' near the end of the file (board Voet: 420px brand column, 32px gaps) wins on desktop, the base rule near line 1232 only matters where no media rule applies. Find the winning rule with CDP CSS.getMatchedStylesForNode before editing (probe script pattern: sign in as Sanne via input[name=user]/[name=password], then DOM.querySelector + CSS.getMatchedStylesForNode).
thematiq: the bridge role section is generated (npm run generate:denhaag-bridge rewrites hand-added roles to its format); dark file only needs its header sha updated for a non-colour token; goldens re-record with THEMATIQ_GOLDEN_RECORD=1 --filter GoldenTest. Sandbox demo up took ~1 min this time (TAG=latest, redis from mirror.gcr.io).
NEXT: LpToday (news card cn-card-t style, Mijn taken inset 31 vs 21, hero Vandaag eerst), PqCustomer, commonground-PtTickets.
launchpad overlay recipe that works (rn-7, 2026-12-19T11:55:12Z): clone launchpad, npm ci + npm run build (~3 min), docker exec rm -rf custom_apps/launchpad/js, docker cp js/ (and data/), chown www-data, occ launchpad:demo:load --seed conduction-boards; then BOARDS=conduction-LpToday ./demo measure. Main measured identical to the image on the hero card.
