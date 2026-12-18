# Lane build-officeeu-signature-1218: Office EU signature sign-in and the label item shape in thematiq

Repository: ConductionNL/thematiq, base `main` (1.3.0-beta.10 is out with the Office EU workplace set, #3565). One PR. Write `Refs #n`, never `Closes`. Deadline: Ruben shares the Office EU demo at 13:00 CET on 18 Dec 2026; READY by 11:00Z if at all possible, a smaller correct PR beats a late complete one (do part 1 first, then part 2).

Ruben, 18 Dec: "i dont want residual conduction hexes (instead for each brand we should have a concept like the hex to use for items, avatars etc)" and every brand gets its own signature sign-in with a looping animation.

The canon is design-system main (merged in #1569, round 4 at 4774fff):
- `screens-src/officeeu/Concept.md` (the concept and the office.eu findings)
- `screens-src/officeeu/SignInSignature.buildmap.md` and boards `officeeu-SignInSignature`, `-Dark`, `-Phone`, `-PhoneDark`
- `screens-src/officeeu/ItemShape.buildmap.md` and boards `officeeu-ItemShape`, `-Dark`
Read both build maps in full first; they name the selectors, sizes, assets, tokens and copy.

## 1. Sign-in (officeeu set only)
- `body#body-login::before` full page with the animated SVG asset (light and dark pair, plus the still pair under `prefers-reduced-motion`), `::after` the EU tag with the 16 s stamp keyframes, exactly as the build map says. Assets go in the set's asset folder; text in the SVG as paths.
- Tokens: `--brand-motion-kind: label` (new kind; stripe yields to it as grid does), `--brand-motion-image`, `--brand-motion-image-still`, `--brand-motion-loop: 16s`.
- Clear `login_watermark` for this set. Set copy `login.subtitle` / `login.footer` (NL and EN) from the build map.
- Phone layout per the Phone boards.

## 2. Item shape: the label replaces the hexagon (officeeu set)
- Per-set tokens `--thematiq-item-shape` (`label` for officeeu), `--thematiq-item-shape-radius`, `--thematiq-item-shape-mask` (`border-radius: 12.5%` + `mask-image: radial-gradient(ellipse 12% 12% at 0 68%, transparent 98.5%, #000 100%)`).
- The shared rules that draw the hexagon today (calendar today marker, avatars, files tiles, list markers, notification icon ground; the build map lists every selector per app) read the token, so a set without one keeps its current look (Conduction keeps the hexagon). No hard-coded hexagon may remain reachable under the officeeu set.
- Mind the layout budget (`tests/vitest/layoutBudget.spec.js`, ~90 bytes of room on main): put officeeu-only rules in `css/token-overrides/officeeu.css`, keep shared additions minimal, never raise the budget.

## Verify
- Diff check, then the full vitest and the PHP CSS tests once. Guard specs: under officeeu no `clip-path: polygon(` hexagon applies to the listed selectors; under conduction it still does; reduced motion animates nothing.
- Live check in a Nextcloud 35 with thematiq officeeu set active: the sign-in page and the calendar today marker, light and dark, screenshots in the PR body. Compare against the boards.

## Hand back
`READY thematiq#<pr> build-officeeu-signature-1218 <one line>` in COORDINATOR-QUEUE.md, then `MEASURE PLEASE` for the laptop (officeeu-db is private). Kill processes by PID only.
