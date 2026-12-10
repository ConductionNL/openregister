# thematiq speed rule (REVIEW-THEMATIQ 25), cloud-lptq lane 24, 1 Dec 2026

## Stack and method
Own cloud sandbox, sandbox reference stack (nginx, php-fpm, MariaDB, Redis): NC 34.0.6 from git tag v34.0.6 + 3rdparty (download.nextcloud.com is blocked here), MariaDB 10.11, Redis (distributed + locking), APCu local, php8.3-fpm static 12 children, opcache validate_timestamps 0, nginx per the admin manual (gzip, immutable assets), plain HTTP/1.1. 4 vCPU shared by Chromium and PHP; load 0.6-2.5 during the runs. thematiq development d1664f85 (nextcloud-vue 2.274.0), production build, Zuiddrecht set active; no OpenRegister. Notifications: the git build ships no notifications app, so its chunk CSS is absent for floor and page alike (and firstrunwizard is absent too).
Tool: the gate itself, `tests/e2e/performance.spec.ts` (nextcloud-vue testing/performance definePerformanceSpec, default PERF_PAGE_RUNS=3, factor 1, trace off), `-g ADR-124`, PW_RETRIES=0, one full gate run = one round; floor and page measured in the same run (Theming vs /settings/admin/sharing; Files vs Files with thematiq switched off). 8 runs.

## Result: NOT 4 of 4 (item 25 stays open)
| run | Theming: floor / total / over floor (limit +150) / first content (limit) | Files: floor-without / total / over / first content (limit) |
|---|---|---|
| 1 | 707 / 831 / +124 / 708 (694) FAIL fc | 1305 / 952 / -353 / 684 (1138) ok |
| 2 | 666 / 778 / +112 / 688 (694) ok | 1117 / 763 / -354 / 564 (1030) ok |
| 3 | 761 / 801 / +40 / 676 (770) ok | 1156 / 824 / -332 / 624 (1026) ok |
| 4 | 641 / 823 / +182 / 724 (634) FAIL both | 1072 / 1024 / -48 / 752 (970) ok |
| 5 | 654 / 713 / +59 / 648 (690) ok | 1367 / 794 / -573 / 608 (914) ok |
| 6 | 563 / 776 / +213 / 632 (590) FAIL both | 1101 / 761 / -340 / 548 (974) ok |
| 7 | 562 / 638 / +76 / 520 (590) ok | 1037 / 716 / -321 / 488 (950) ok |
| 8 | 740 / 817 / +77 / 712 (750) ok | 1087 / 830 / -257 / 584 (1010) ok |
Files with the house style: 8/8 green (always below Files without thematiq; the floor-without load includes the app switch, so it reads slow). Theming settings: 5/8; median over floor +94 ms, median first content over the floor's ~+110 ms. The failures sit on 3-load medians against a 3-load floor: the floor itself swings 562-761 ms run to run on this box.

## Where the Theming page's extra time goes (interleaved probes, 9-10 loads each)
- Timeline, floor vs Theming: TTFB 48 vs 91, domInteractive 90 vs 187, DOMContentLoaded start 416 vs 539, LCP 528 vs 664. So: TTFB +43, HTML parse +54 (570 KB page, 374 KB of it initial state; bootReads 197 KB, of which the overrides answer's static `registry` + `internal` are 122 KB), deferred script evaluation +26, DOMContentLoaded handlers +28 (thematiq panel inits incl. ~25 ms of forced style reads: admin.js updatePreview/followTheme, admin-typography-cards, admin-active-set-preview, admin-website-lettering).
- Why the content waits for scripts at all: NC 34 renders a legacy admin section into the hidden `#original-settings-content` (left -10000 px) and settings-main.js moves it in; thematiq's ~65 deferred scripts come before settings-main.js in the page, so the intro paragraph (the LCP) paints only after them.
- Server: the 15 boot reads cost 21 ms in php-fpm (licences 5.3, overrides 4.8, stylesheets 2.3, playground components 2.1); dropping bootReads cut TTFB ~41 ms but moved neither DOMContentLoaded nor LCP.
## Experiments (installed copy only, nothing merged)
- thematiq's admin scripts after settings-main (`Util::addScript('thematiq', ..., 'settings')`, 3 interleaved rounds x 10): first content over floor median +136 -> +60, but total over floor +110 -> +174 (inits now restyle the laid-out page). A trade, not a fix.
- No bootReads: TTFB -41, LCP no earlier, total unchanged within noise.
- Without playground.js, vendor/codeEditor.js, ownTokens.js (upper bound of lazy loading): no gain above the run-to-run noise (+-50 ms).
## Verdict
No single lever clears the noise; the page is ~+90-110 ms over its floor on median and fails 3 of 8 runs at the edge. Options for the coordinator: (a) accept item 25 on medians (5/8 runs, median +94 total), (b) more page runs per gate run (PERF_PAGE_RUNS, a documented gate setting) on this stack, (c) structural work: lazy-mount the non-General panels (DOM 4,387 vs 1,224 elements, 57 thematiq scripts) and move the static token registry out of the initial state into a cached asset.

## Addendum: PERF_PAGE_RUNS=7 (4 more gate runs, same stack, load 0.6-1.5)
| run | Theming: floor / total / over (limit +150) / first content (limit) | Files: floor-without / total / over / first content (limit) |
|---|---|---|
| 9 | 594 / 744 / +150 / 600 (622) ok | 769 / 829 / +60 / 604 (742) ok |
| 10 | 563 / 718 / +155 / 580 (602) FAIL total | 687 / 840 / +153 / 572 (662) FAIL total |
| 11 | 571 / 736 / +165 / 640 (622) FAIL both | 839 / 763 / -76 / 544 (770) ok |
| 12 | 587 / 657 / +70 / 560 (614) ok | 725 / 708 / -17 / 500 (690) ok |
More loads per run do not make it pass: with 7 loads Theming sits on the +150 line (+150, +155, +165, +70), and Files missed once by 3 ms. Option (b) is off the table; it needs (c) or a decision.
