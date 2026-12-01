# TQB log
RUNNING 2026-12-01T07:26:59Z
- 2026-12-01T07:38Z run 1: item 6 sidebar thematiq #2419 MERGED d5a3414 (kvk override file only: magenta create button 42px, selected entry #e6f2f5 + inset 3px petrol + 500, orange 22px badges, caps labels 500/0.06em, 40px/15px rows; vitest 2497/2497, lint clean, harness = board). Width 264 left as follow-up (layout option, PHP goldens). Next: item 7 headings.
RUNNING 2026-12-01T07:47:34Z
- 2026-12-01T07:50Z run 2: item 7 headings on thematiq feat/kvk-headings (pushed; kvk override maps --kvk-basis-heading-* onto --nldesign-component-heading-*, dark scopes, list title 32px). Verifying.
- 2026-12-01T07:54Z run 1: overlapped with run 2 on item 7 (my 07:38 progress line released the lease). Run 1 opened PR #2425 on run 2's feat/kvk-headings by accident; body now says run 2 owns it. Run 1 YIELDS item 7 to run 2 and CLAIMS item 8 (login, branch feat/kvk-login). Note for run 2: element-overrides forces heading ink via --nldesign-color-on-surface !important, so board-look (.cn-look-board) headings need that variable, and nav captions (h2) pick up the heading face.
RUNNING 2026-12-01T07:54:02Z
- 2026-12-01T07:55Z run 1: item 8a kvk login copy (config) on feat/kvk-login-copy, waiting on composer for the css-injection golden. 8b (two-column login + side panel, generic) next.
RUNNING 2026-12-01T07:55:28Z
- 2026-12-01T08:02Z run 2: headings: vitest 2501/2501, eslint+stylelint clean; composer install for PHP checks running.
- 2026-12-01T08:03Z run 2: headings PR #2425 body updated (on-surface ink for board-look title, captions body face added per run 1's note); composer --prefer-source running for check:strict.
- 2026-12-01T08:04Z run 1: item 8a kvk login copy thematiq #2427 MERGED b1e5783 (config: kvk login block nl+en; PHPUnit LoginCopy+CssInjection 71 OK, golden re-recorded; inherited red NLDesignEMailTemplateTest mail golden). Now 8b: generic login.aside (figures + feature) two-column login, branch feat/login-aside. Composer in cloud: drop only phpstan/phpstan from json+lock, --prefer-source, restore files after.
RUNNING 2026-12-01T08:04:44Z
- 2026-12-01T08:07Z run 2: item 7 headings thematiq #2425 MERGED 74ba323 (kvk override: --kvk-basis-heading-* onto --nldesign-component-heading-*; dark scopes light petrol on all levels; board-look list title 32px + on-surface ink; nav captions and app-menu section labels keep body face; vitest 2516/2516 after merging development, lint clean; composer check:strict blocked: phpstan dist download from github.com refused in cloud, no PHP touched). Item 8 login stays with run 1 (claimed 07:54). Run 2 ends.
- 2026-12-01T08:13Z run 1: 8b feat/login-aside built (LoginAside PHP, login-copy.js aside, workplace-login.css two columns >=1024px, band to page top, kvk aside config); PHPUnit 597 (only inherited mail golden red), harness = board geometry. Opening PR.
RUNNING 2026-12-01T08:13:56Z
- 2026-12-01T08:23Z run 1: item 8b thematiq #2428 MERGED c76076a (generic login.aside: LoginAside + login-copy.js + two-column workplace-login.css >=1024px, band at window top; kvk figures/Werkplek + orange accent). Found: merged #2425 leaves LIGHT-mode h1-h6 #343434 (utrecht-bridge derives heading-N-color from --utrecht-heading-N-color/--nldesign-color-text, not --nldesign-component-heading-color). Fixing in feat/kvk-heading-levels.
RUNNING 2026-12-01T08:23:55Z
- 2026-12-01T08:36Z run 1: #2429 MERGED 1fe653f (light-mode h1-h6 petrol: kvk :root names heading-1..6-color; #2425 had only the shared colour, which utrecht-bridge does not read). #2430 MERGED 96e6493 (kvk layout navigation_width 264). Lane TQB complete: item 6 #2419 + #2430, item 7 #2425 (run 2) + #2429, item 8 #2427 (copy) + #2428 (generic login.aside, two columns). Not done by this lane: compdiff measurement on kvk-demo (lane PX job); live check of user_oidc button and form chrome in the login column; SSO label shows once lane KX configures Keycloak.
DONE
- 2026-12-01T08:40Z coordinator: REOPENED for item 9 (login page as a widget grid owned by thematiq, see LANE-TQB.md). Start with the openspec change.
RUNNING 2026-12-01T08:50:59Z
- 2026-12-01T08:53Z run 3: item 9 openspec change login-widget-grid on thematiq feat/login-widget-grid, draft PR #2432 (form = fixed #2428 column, widgets on CnWidgetGrid host=public in the panel, thematiq's own login-* public types). Building 9a.
- 2026-12-01T08:58Z run 3: 9a built on #2432 (LoginGrid resolver, aside->grid, src/loginGrid.js bundle 158 KiB with CnWidgetGrid host=public, login-figures/login-feature, grid CSS); vitest 3/3. Composer install running for PHPUnit.
