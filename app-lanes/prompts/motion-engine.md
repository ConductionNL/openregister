# motion-engine: brand motion on the login page, driven by tokens (stripe fill first, then Conduction's heartbeat grid)

Repo ConductionNL/thematiq, base main. Two PRs in order: feature/motion-engine-stripe, then feature/motion-conduction-grid. Non-draft only when done and green locally (`COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once, `npm run lint`).

## Decision (Ruben, 16 Dec 2026)
Every brand's login page gets a motion that fits its identity. Build order: (1) the engine with the stripe fill, (2) Conduction's heartbeat grid as the real login page. Later lanes do Common Ground, Office EU, VNG, KVK and the Launchpad Today hero on the same tokens.

## Rules (every frame)
- CSS only on Nextcloud's login page: no new DOM. Free slots: `body#body-login` background, `body#body-login::after`, the card's `::after`. Taken: `body#body-login::before` (watermark), `div[class*='login-box__wrapper']::before` (brand stripe), `.guest-box.login-box::after` (workplace-login.css).
- An SVG background image may carry its own `<style>` with @keyframes; no script, no external refs inside, under ~20 KB.
- Animate only transform, opacity, fill-opacity, stroke-dashoffset. Never layout properties or background-position on the body.
- prefers-reduced-motion: swap to a still SVG in PAGE CSS (not inside the SVG); the still must look finished. High-contrast sets force motion off.
- AA contrast in every frame (sample the animation at 0/25/50/75/100 %), at most one opacity peak per second, the form never moves or waits. Dark mode per set.

## Tokens
```
--brand-motion: on | off
--brand-motion-kind: stripe | mark | frame | grid | drop
--brand-motion-duration: 500ms
--brand-motion-easing: cubic-bezier(.2,.8,.2,1)
--brand-motion-delay: 0ms
--brand-motion-loop: none | <period>
--brand-motion-origin-x / -y
--brand-motion-image: url(...)
--brand-motion-image-still: url(...)
--brand-motion-surface: body | card | header
```

## PR 1: engine + stripe fill
Extend the brand-stripe rule (css/brand-stripe.css, tokens --nldesign-brand-stripe-color-1..3 / -ratio-1..3): the segments scale in from the left in order, once on load (Zuiddrecht: red 0-300 ms, blue 300-450 ms, red 450-500 ms, cubic-bezier(.2,.7,.2,1)). Every set with a brand stripe gets it; sets can turn it off with --brand-motion: off. Add the gates as tests: a stylelint/vitest rule that forbids animating other properties in css/, and a test that every animated rule has a reduced-motion counterpart.

## PR 2: Conduction heartbeat grid
Make design-system board conduction-SignInAnimated (design-system#1553, screens-src/conduction/HexWave.dc.html) the real conduction-new login page: hex grid as one SVG pattern background on body#body-login, a radial front that scales out from the emblem cell (transform scale + fill-opacity keyframes), 60 bpm two-beat pulse (strong, softer 0.25 s later, rest), white text 6.6:1 at the brightest cell, emblem cell on body#body-login::after positioned by origin tokens. Reduced motion: still grid, halo on the emblem. Pixel diff against the board in the PR body (render the board, screenshot the real login at the same size), differences over 2 px fixed or explained.

## Verify
Nextcloud 35 sandbox, login page on conduction-new, zuiddrecht and one municipal set, light and dark, 1440 and 390, with and without reduced motion; axe AA; a frame strip (5 screenshots over one cycle) in the PR body.
Hand back: `READY thematiq#N <sha8> motion <stripe|grid>` in COORDINATOR-QUEUE.md.

## UPDATE (coordinator, 16 Dec 19:55Z)
PR 2 (Conduction heartbeat grid) is ALREADY BUILT by lane LOGIN-HEXWAVE as thematiq#3518 (feat(login): a set may draw the hex wave behind its login page, READY). Do NOT rebuild it. Do PR 1 (engine + stripe fill) and make the hex wave of #3518 one kind of the engine (--brand-motion-kind: grid) once #3518 is on main, with its reduced-motion still and the gates, without changing how it looks.
