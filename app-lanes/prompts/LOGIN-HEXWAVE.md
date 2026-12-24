**BRANCHES (coordinator, 16 Dec 2026): every branch you push, in design-system and thematiq alike, is named `feature/<name>` (never `design/*`, `fix/*` or `chore/*`); the main rulesets refuse any other head. Three of this lane's PRs (design-system#1542, #1553, #1559) had to be redone for this.**

# Lane LOGIN-HEXWAVE: an animated hex grid with waves on the login page (Ruben, 16 Dec 2026)

Ruben, 16 Dec 2026: "can we for the background of our login page do an hex grid with waves going through it? animated".

## Decision (coordinator, on Ruben's request)
The cobalt brand panel of the login page (board `conduction/SignIn`; built by thematiq's sign-in split) already draws a hex pattern. Animate it: slow, soft waves of light run across the hexagons, cell by cell. It's the same motif as the Conduction opening film, where a current runs through a cobalt honeycomb (design-system `preview/films/opening/`, `preview/films/current-motif/`, `preview/films/BIBLE.md`). It's generic, so every thematiq theme with a hex brand panel can use it. The colours come from the theme's tokens (CSS variables), so Conduction's cobalt is configuration, not code.


## Review gate (Ruben, 16 Dec 2026: "can we do a design of the login page with the animation so that I can review a screen?")
Step 1 ends in a REVIEW, not a build:
- Draw the animated design as a board on identity.conduction.nl/screens (design-system, `screens-src/conduction/`). Name it `conduction/SignInAnimated` or `SignIn` with an animated variant. Merge it to design-system main and deploy it (identity-worker), so Ruben can open the live, moving screen at its URL. Also put a short GIF or frame strip of the animation in `log/LOGIN-HEXWAVE/`.
- Then write `- <UTC> NEEDS RUBEN review: <board URL>, <GIF path>` in log/LOGIN-HEXWAVE.md, and a QUESTION line in COORDINATOR-QUEUE.md on sig-pipeline/state. Write accounts/waiting/LOGIN-HEXWAVE, and do NOT start step 2 (thematiq) until a coordinator line says Ruben approved it (or asks for changes).
- Design quality: this is a design task. Follow the film bible and the board's visual language exactly, and check the moving board in a real browser at 1600 and 390 px before asking for review.

## Do, board first (the drawn boards are the UI canon)
1. **Design.** In design-system, add the animated background to board `conduction/SignIn` (`screens-src/conduction/SignIn.dc.html`, built to `preview/screens/boards/conduction-SignIn.html`), or as a documented variant beside it. It's live on identity.conduction.nl/screens after the merge, and the identity-worker deploy runs on push to main; after a `[skip ci]` merge, run `gh workflow run identity-worker.yml -R ConductionNL/design-system --ref main`.
   - **Waves:** brighten hex cells along a moving front, 6 to 10 s per wave, low contrast, so the copy on the panel stays readable (WCAG AA for the text on every frame).
   - **Film bible rules:** pointy-top hexes are never rotated, fronts are circles not hex rings, one orange at most (better none here).
   - **No motion for those who ask:** `prefers-reduced-motion: reduce` shows the static pattern.
   - **Never slow the login:** CSS (keyframes on per-cell custom properties) or a single small SVG/canvas script, no library. No layout shift, nothing blocking first paint. Pause when the tab is hidden.
2. **Build.** Implement it in thematiq's login theming, generic and named by what it does (for example a hex-wave background for the brand panel), with tokens for colour, speed and on/off. Add unit tests and a spec delta.
3. **Prove** in a cloud run, the workspace-demo Image workflow for demo `conduction`:
   - screenshots at 1600 and 390 px, plus a short frame strip or GIF of the animation;
   - a check that `prefers-reduced-motion` stops it;
   - the first-paint and Lighthouse or ADR-124 numbers, which must not get worse.
4. **Merge:** design-system first, then thematiq, then the workspace-demo pin. Use `gh pr merge <n> -R ConductionNL/<repo> --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`. If a change is in nextcloud-vue, open a PR there and write MERGE PLEASE in COORDINATOR-QUEUE.md; never merge it yourself.
5. **Log** in `log/LOGIN-HEXWAVE.md` on openregister branch `kvk-demo/state`. When done, end with DONE and the screenshot and GIF locations, and create accounts/done/LOGIN-HEXWAVE.

## Coordinate
Lane LOGIN-CONDUCTION is fixing the same login page's board gaps in thematiq (right column, kickers, trust row). Read its log first, build on its branch or after its merge, and don't edit the same lines in parallel.

## Rules
- No AI trailers: no Co-Authored-By, no Signed-off-by, no Assisted-by.
- Never touch ConductionNL/.github.
- Kill processes by PID only.
- Brand material only from the design-system repo, never redrawn.

## Board gaps taken over from LOGIN-CONDUCTION (coordinator, 16 Dec 2026)
LOGIN-CONDUCTION ended DONE after workspace-demo#335 (thematiq pin) with these board `conduction/SignIn` gaps still open in thematiq's sign-in split. Fix them in step 2, in the same thematiq PRs as the animation, so one lane owns the login theming:
- the form is a white right column, not a white card on grey;
- the panel is ~840 px at 1600, not ~930;
- the heading reads "Log in op je werkplek", with the "INLOGGEN" kicker above it;
- the "Werkplek · Conduction" kicker and the trust row (Nextcloud · Open source, EUPL-1.2 · Gehost in Nederland) are drawn;
- the logo shows its emblem;
- "Wachtwoord vergeten?" sits beside the password label;
- the 390 px layout follows the board, not a short bar.
LOGIN-CONDUCTION's screenshots are in `log/LOGIN-CONDUCTION/` on kvk-demo/state.

## Reusable element (Ruben, 16 Dec 2026: "the pulsing grid background should be a reusable element, for example returning in the dashboard widget welkom")
The animated hex grid is ONE shared element, not login-only code.
- **The component in nextcloud-vue** (shared components grow there): for example `CnHexWaveBackground`, named by what it does. It takes:
  - an origin cell, with an optional emblem in that hex (the Conduction logo, as on the login board);
  - colour tokens (CSS variables only);
  - wave speed and interval;
  - an on/off switch;
  - `prefers-reduced-motion` handling, and pausing when the tab is hidden.

  Its core is CSS/SVG, plus a framework-free variant (a plain CSS/SVG snippet or small module) that non-Vue pages such as thematiq's login template can use. One source, two delivery forms, no duplicated logic.
- **Users:**
  - thematiq's login, the full-width background behind the well;
  - launchpad's dashboard welcome widget ("Welkom", the welcome banner on Workspace and Today), as a background behind the greeting.

  Other apps can opt in.
- **Boards first:** the login board (SignInAnimated) AND a board for launchpad's welcome widget with the grid behind it. Find the existing welcome banner board, for example launchpad `LpToday`/the welcome banner on identity /screens, and add an animated variant. Put both in the same review round for Ruben (NEEDS RUBEN with both URLs).
- **Build after approval:**
  - nextcloud-vue component PR: base development, never merged by you; write MERGE PLEASE in COORDINATOR-QUEUE.md. It needs a release that actually reaches npm (check the registry), and no `[skip ci]` on the merge, or the release doesn't run;
  - then thematiq;
  - then launchpad's welcome widget behind a setting;
  - then the workspace-demo pin.
- **Speed:** the welcome widget sits on the Workspace page, which has an ADR-124 budget (allowance 600/700). The element must not push it red: lazy, CSS-first, no work before first paint.

## Approved design (Ruben, 16 Dec 2026): build step 2 now
Ruben approved the design after review, and it's merged to design-system main as #1553 (479eaa38). Step 1 is DONE; skip it. Build exactly these boards:
- `conduction/SignInAnimated`: the full-width hex grid behind the whole page, the login in a white well (440 px, 10 px radius), brand copy and trust row on the grid, no product hexes. The white Conduction emblem (`emblem-wit.svg`) is one grid cell, inset by the grid's own `--hw-gap`, and is the wave origin. The heartbeat: lub at 7 %, dub at 33 %, rest, a 1 s period; circular fronts with a delay of distance / `--hw-speed`; peak fill `#dce3f0` at 0.14; static under prefers-reduced-motion.
- `conduction/LpTodayAnimated`: launchpad's Today-first welcome banner, with the same grid behind the greeting and the emblem leading it.
- The shared source is `screens-src/conduction/HexWave.dc.html`. Its CSS (`.cn-hw` with `--hw-ox/--hw-oy/--hw-gap/--hw-period/--hw-speed`, and an SVG honeycomb that skips the origin cell) is the reference for the nextcloud-vue component and its framework-free variant.

Build order:
1. the nextcloud-vue component (MERGE PLEASE, a real npm release, no `[skip ci]`);
2. thematiq's login (with the board gaps listed above);
3. launchpad's welcome banner (behind a setting; the Workspace ADR-124 budget must stay green);
4. the workspace-demo pin.

Prove each in the cloud, with screenshots against the boards at 1600 and 390 px.

## Parallel thematiq lanes (coordinator, 16 Dec 2026)
`thematiq-css-consolidation` and `thematiq-inheritance` (both priority 1) also change thematiq's CSS. Before touching thematiq's login or sign-in CSS:
- read their logs or leases and their open PRs;
- build on main after their merges, or on their branch if it's still open;
- never edit the same lines in parallel.

If they move or rename the sign-in files, follow the new location.
