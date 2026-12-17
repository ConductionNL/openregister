
## 2026-12-14T00:40:59Z cb-7
- thematiq#3386 (cov/pw-thematiq-frankendesk-surfaces): 5 frankendesk-token-set scenarios (the-dark-scopes-use-the-dsfr-dark-surfaces, the-surfaces-reach-aa-in-light-and-dark, a-caption-follows-the-board, the-seam-sits-above-the-foot, the-foot-seam-is-inset-as-the-board). gate-19 before 937 uncovered / 42.2%, after 932 / 42.5%.
- Stack: LIVE-LANE recipe, NC34 sqlite + php -S, OR and thematiq main; Playwright with PLAYWRIGHT_BROWSERS_PATH=~/pwb (chromium-1243 symlinked as -1255), THEMATIQ_E2E_ALLOW_SHARED_INSTANCE=http://localhost:8080.
- Next: frankendesk-token-set has 64 uncovered left. The brand-bar, views and widget-title scenarios need a board-look app (CnBrandBar or CnWidget) on the stack; "the light roles" needs a page with a counter and a data grid head.
- 2026-12-14T07:53:59Z cb-2 cov-pw-thematiq: thematiq#3395 (workplace-layout-shipped-bars.spec.ts): zuiddrecht-wears-the-workplace-bar, zuiddrecht-wears-the-light-layout, the-workplace-bar-needs-the-light-layout, la-frankendesk-wears-the-hairline-bar, zuiddrecht-names-a-264px-navigation. All mutation-checked red. Spec drift: 'every other shipped set...' scenarios contradict token-sets.json; frankendesk now names rail not soft. Next: workplace-layout (76 left), frankendesk-token-set, admin-settings. Stack recipe unchanged (chromium-1243 as -1255 in ~/pwb). Gate-19 report: vendor/conduction/hydra-gates/hydra-gates/scripts/lib/check_e2e_coverage.py --mode report .

## 2026-12-15T06:14:42Z cc-3
- thematiq#3433, #3434 and one more merged into feature/test-coverage: 8 workplace-layout scenarios, all mutation-checked. Stack recipe unchanged (NC34 from /opt, composer-cloud.sh for openregister, thematiq cloned to /home/user/thematiq and symlinked, chromium-1243 as -1255 in ~/pwb). Next: workplace-layout (about 66 left; data-only ones need a Dutch user, see apps-menu-board-state.spec.ts), frankendesk-token-set, admin-settings.

## 2026-12-15T19:36:18Z jc-5
- thematiq#3468, #3470, #3469, #3471 merged into feature/test-coverage: 10 scenarios (preview switch arrow keys, apply dialog focus trap and Escape, new-tab links rel, /settings endpoints refuse a non-admin, four show-titles switch scenarios, Dutch and English fallback, locked base tokens note). All mutation-checked red. gate-19 uncovered 909 -> 899.
- Stack: download.nextcloud.com answered 200 from this sandbox today (earlier runs got 403), so NC34 tarball downloaded to /tmp, unpacked to ~/nextcloud, sqlite install, thematiq built and symlinked, no OpenRegister needed for the admin specs. Browsers: PLAYWRIGHT_BROWSERS_PATH=~/pwb with symlinks chromium-1243 as -1255 and chromium_headless_shell-1243 as -1255, ffmpeg-1011 as -1013.
- Spec drift: app-theming dropdown is now a checkbox grid (no combobox/Escape), preview tabs are Workplace/Login page, preview has no navigation list; the theming-sync dialog needs a set with theming metadata (not found here). admin-settings::settings-panel-restricted-to-admin has no mutation that can fail it from app code (core hides the panel), left uncovered.
- Next: admin-settings (about 40 left), workplace-layout, frankendesk-token-set.

## 2026-12-15T22:00:32Z jc-1
- thematiq#3472, #3473, #3476, #3477 merged into feature/test-coverage: 21 scenarios, all mutation-checked red. custom-token-sets: malformed JSON, zero-yield, dangling alias, alias cycle, skipped counts, declared and absent version, picker option without reload, format naming, upload leaves selection alone, content beats extension, display-p3 clipping, compliant upload, deleting an inactive set. admin-settings: token editor has one home (4 tests), session preview (3 scenarios).
- Stack: ENV-INSTALL.sh (its playwright step fails, ignore), NC34 sqlite, thematiq built and symlinked, no OpenRegister; PLAYWRIGHT_BROWSERS_PATH=~/pwb with symlinks to /opt/pw-browsers (chromium-1243 as -1255, headless shell the same, ffmpeg-1011 as -1013). Gate-19: /home/user/.github/hydra-gates/scripts/lib/check_e2e_coverage.py --mode report <repo>. In ~/st use git fetch --depth=20: a plain fetch of the state branch hangs.
- Spec drift: after an upload focus stays on the name field (spec says the dropdown); the panel lists alias-cycle tokens as 'Alias cycle detected' without the joined path; the deprecated-token warning is not in the result table.
- Next: custom-token-sets (about 20 UI scenarios left: edits-become-a-new-named-theme, a-name-already-in-use-is-refused, deleting-the-active-set*), admin-settings, workplace-layout, frankendesk-token-set.

## 2026-12-16T00:19:35Z cb-3
- thematiq#3483, #3484, #3485, #3487 merged into feature/test-coverage: 9 scenarios in custom-token-sets (oversize paste, catalogue refresh failure, hostile bundle origin, save edits as new theme, name in use refused, change Nextcloud theme saves overrides, no new-theme question on a set, dangerous value refused in CSS and W3C JSON), all mutation-checked red. Dropped three drafted tests (smuggled declaration, comment marker, backfill) because they stayed green under mutation.
- Stack: ENV already present, NC34 sqlite copied to ~/nextcloud, thematiq symlinked, PLAYWRIGHT_BROWSERS_PATH=~/pwb as in the jc-1 entry. Stored set file readable through GET settings/tokensets/custom/{id}/export with a requesttoken header.
- Spec drift: on a non-stock set the app asks 'Save 1 override?' where the spec says it saves without asking.
- Next: custom-token-sets rest (deleting active set with workplace top bar, new theme with another top bar reload x2, values that fit no token set), then admin-settings, workplace-layout, frankendesk-token-set.

## 2026-12-16T08:30Z jc-5
- thematiq#3498 (feature/test-apply-unsaved-work -> feature/test-coverage), NOT merged: the merge call was refused by the sandbox's auto mode, so the PR is open for the next worker or the coordinator to merge (merge commit). 4 scenarios in token-set-apply-dialog: apply dialog warns about unsaved work, typed Custom CSS asked about until Save (via the Preview button, same confirmReloadFor), a card filled on load is not unsaved work, Apply reloads without asking again. All mutation-checked red (hasUnsavedWork cardDraft, the warning, the draft clearing on Save, the warning condition). gate-19 uncovered 865 -> 862.
- Stack: ENV-INSTALL.sh, NC34 sqlite, thematiq main built, feature/test-coverage checked out, symlinks in ~/pwb as in earlier entries. Needs a stock set (conduction-new has the other top bar) and a DELETE /settings/preview in setup: a Preview started by an earlier test lives in the admin session and puts that set's top bar on the page.
- Spec drift: applying the dialog with every row ticked answers 400 ('not a valid color value' for var(--c-...) token values) so Apply with rows fails; selecting the already active set still POSTs /settings/tokenset (no dialog), left uncovered. 'asked before anything is saved' (no dialog because values match) not coverable here, no set pair matches.
- Next: token-set-apply-dialog rest (publish mode, module absent, leaving/arriving at the workplace top bar), apps-menu-settings, workplace-quick-add.

## 2026-12-17T05:50:42Z jc-4
- thematiq#3530 (feature/test-external-address -> feature/test-coverage), NOT merged: the merge call was refused by auto mode, so the PR is open for the next worker or the coordinator (merge commit). 3 scenarios in apps-menu-settings: http address refused (400 externalApps), https and loopback http kept, SVG with script not stored (422). Both mutations (allowedScheme returns true, isSafeSvg dropped) go red.
- Stack: ENV-INSTALL.sh, NC35 sqlite on php -S :8095 (8080 is refused as the shared instance by tests/e2e/shared-instance.ts), thematiq feature/test-coverage + main, symlinks in ~/pwb with chromium(-headless-shell)-1259 and ffmpeg-1011.
- Next: apps-menu-settings (about 24 left: pins policy, show titles, classic menu switches, bundle policy), workplace-layout, frankendesk-token-set.

## 2026-12-17T17:12:54Z jc-6
- thematiq#3557 open (not merged, auto mode refuses merge): 4 apps-menu-settings policy scenarios, mutation-checked. Next: apps-menu-settings rest, workplace-layout, frankendesk-token-set.
