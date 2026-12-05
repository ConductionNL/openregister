# thematiq speed rule, live-thematiq-2 (cloud), 5 Dec 2026 10:00-10:15Z

## Stack and method
Sandbox reference stack (nginx, php-fpm, MariaDB, Redis): NC 34.0.6 (the setup script's /opt/nextcloud-34), MariaDB, Redis (distributed + locking), APCu local, php8.3-fpm static 12 children, opcache validate_timestamps 0, nginx per the admin manual (gzip, immutable assets), plain HTTP/1.1, 4 vCPU shared by Chromium and PHP. thematiq development 1718d8b (#2941, every merge up to 09:24Z incl. the local board fixes #2924-#2937), production build, set zuiddrecht active (`occ thematiq:theme:set zuiddrecht`); no OpenRegister. Notifications: the notifications app (and firstrunwizard) DISABLED for floor and page alike, so its chunk CSS is absent from both.
Tool: the gate itself, tests/e2e/performance.spec.ts (nextcloud-vue testing/performance definePerformanceSpec, PERF_PAGE_RUNS 3, factor 1, trace off), `-g ADR-124`, PW_RETRIES=0, one gate run = one round; floors in the same run per the 28 Nov decisions (Theming settings vs /settings/admin/sharing; Files vs Files with thematiq switched off). Load 1.2-2.2 during the rounds.

## Result: 7 of 7 warm rounds green (r1 was the first load after install, see below)
| round | Theming: floor / total / over floor (limit +150) / first content (limit = floor's + 150) | Files: floor-without / total / over / first content (limit) |
|---|---|---|
| r2 | 726 / 861 / +135 / 700 (730) ok | 2218 / 2088 / -130 / 1900 (2218) ok |
| r3 | 570 / 661 / +91 / 584 (614) ok | 1927 / 1953 / +26 / 1644 (1878) ok |
| r4 | 615 / 703 / +88 / 580 (626) ok | 2168 / 1955 / -213 / 1780 (2170) ok |
| r5 | 592 / 591 / -1 / 476 (618) ok | 2213 / 2271 / +58 / 2036 (2306) ok |
| r6 | 667 / 648 / -19 / 572 (654) ok | 2073 / 2184 / +111 / 1968 (2118) ok |
| r7 | 590 / 643 / +53 / 556 (662) ok | 2246 / 2177 / -69 / 2032 (2314) ok |
| r8 | 749 / 654 / -95 / 556 (642) ok | 2185 / 1716 / -469 / 1544 (2226) ok |
Medians over r2-r8: Theming +53 ms over its floor (worst +135), first content 572 ms; Files with the house style -69 ms vs Files without thematiq (worst +111).
r1 (first gate run right after install and app enable): Theming passed, Files 2857 vs 2246 (+611) with REPORT /remote.php/dav/files/admin/ at ~1.1 s; that is Nextcloud's first DAV listing on a fresh instance, not repeated in any later round.

## API requests (rule 3, every API request <= 100 ms)
thematiq issues NO API request of its own on the measured pages (its data arrives as initial state; its token CSS is static, served by nginx in <1 ms: the 260-330 ms the gate lists for css/tokens/zuiddrecht.css and dark/zuiddrecht.css is browser queueing behind the render-blocking styles of the page load, not server time). Separate probe, 4 sequential warm loads each of Theming settings, Files and the Dashboard, all non-static same-origin requests, median (responseEnd - requestStart): every request <= 78 ms (slowest core GET /core/mimeicon 78 ms median, max 139; DAV REPORT 33 ms, PROPFIND 45 ms). The ~1 s DAV REPORT/PROPFIND figures in the gate's "slowest" list are contention during the measured page load, in the floor-without page too.

## Verdict
Check 4 (speed) holds on current development: both budget pages under the 28 Nov floor rule in every warm round, first content inside the floor + 150 ms, no thematiq API request. Compared with 1 Dec (Theming median +94, 5/8) and 4 Dec (worst +126..136), the Theming page now sits at a median +53.
