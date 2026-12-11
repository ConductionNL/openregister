# thematiq speed rule, done-thematiq cloud, 11 Dec 2026 (01:45-02:45Z)

Stack: sandbox reference stack (nginx per the admin manual, php-fpm 8.3 static 8 children, opcache validate_timestamps 0, PostgreSQL 16, Redis distributed + locking, APCu local), NC 34.0.7, OpenRegister main f458e6de, thematiq main 34153da7, Zuiddrecht set active, 4 vCPU. Tool: the gate itself (`npx playwright test -g ADR-124`, nextcloud-vue testing/performance, PERF_PAGE_RUNS default 3, notifications chunk blocked). Floors in the same run per the 28 Nov decisions (Theming vs /settings/admin/sharing; Files vs Files without thematiq).

## Result: RED (Theming settings), Files borderline
Freshly reinstalled instance, 5 rounds, main 34153da7:
| round | Theming floor / total / over (limit +150) / first content | Files floor / total / over |
|---|---|---|
| 1 | 555 / 914 / +359 / 154 | 2007 / 2100 / +93 |
| 2 | 479 / 850 / +371 / 144 | 1836 / 2091 / +255 |
| 3 | 466 / 813 / +347 / 152 | 2019 / 1958 / -61 |
| 4 | 525 / 857 / +332 / 165 | 1901 / 1955 / +54 |
| 5 | 592 / 970 / +378 / 170 | 1725 / 1951 / +226 |
Theming median +359 (5 Dec: +53). Files median +93. With the compdiff seed state (groups, own sets, switches, 10 external apps): Theming +358..+420, Files +415..+703 (6 rounds).
First useful content is fine everywhere (Theming 144-253 ms, rule 300).

## Where Theming's time goes (CPU profile, warm load)
- DCL 1109-1249 ms vs Sharing 927. 226 resources vs 165, page HTML 118 KB vs 15 KB, about 60 separate deferred thematiq scripts.
- getPropertyValue (forced style recalculation) about 320 ms: app-menu.js namedPageHidesCurrent via pinsSignature/ensure, run by the MutationObserver on every body mutation (about 165 ms); admin-active-set-preview drawSwatches (about 53); admin-website-lettering draw (about 49).
- thematiq#3256 (MERGE PLEASE) splits the reads from the writes in the two admin cards: Theming +354 -> +295 median (3 interleaved pairs).
- Tried and NOT shipped: memoizing app-menu's style read on (page name, root style, linked sheets). Theming went to about +220 but Files got slower in 4 interleaved pairs (orig +80/+87/+262/+327, cached +213/+619/+707/+404), so the forced recalc probably only moves the cost. Needs a proper look (PERF-HANDOFF).

## API requests (rule 3)
No thematiq API request on the measured pages. Newman on the same stack: average response 49-97 ms per collection, but the first cold GET /api/token-sets took 2.5 s (audit cache fill) and the max was 2.6 s. budget.json carries an exception for GET /api/token-sets and GET /settings/app-brands (2.1-2.3 s on 7 Dec). Warm, through basic auth, both are about 230 ms, the same as /ocs/v2.php/cloud/capabilities (auth cost).
