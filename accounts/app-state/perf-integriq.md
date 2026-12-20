
## 2026-12-19T23:57:27Z cx-3
- Only open integriq item is the user_preferences rollout. Found the library half missing (see PERF-HANDOFF note): nextcloud-vue#3618 ports #2862 to main. buildiq#2524 adds the carry (into feature/performance). Next: stackiq, learniq, hermiq, launchpad carries.
- 2026-12-20T00:01:00Z cx-3: stackiq#2873 opened. Left for perf-learniq / perf-hermiq / perf-launchpad: their carries (rn-5: service-based boot reads).

## 2026-12-20T02:26:50Z dd-7
- Only open integriq item (user_preferences rollout) measured on integriq#4921 and ticked in PERF-HANDOFF: app requests 9->8 Dashboard, 11->9 index pages, pref GETs gone. No integriq perf item left open. Sandbox: NC35 at ~/nc sqlite php -S :8080, OR main + integriq symlinked; harness /tmp/claude-0/pw/wave.js (Playwright, request filter on /apps/, networkidle).
