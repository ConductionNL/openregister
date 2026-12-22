
## 2026-12-22T12:44:16Z jc-7
- launchpad#4608 (draft) head becdb2c5: the miniature case now awaits loadLazyComponent(getWidgetTypeEntry(type).renderer) before mounting. Root cause: CnWidgetMiniature races the renderer chunk against LOAD_TIMEOUT 10 s and goes 'fallback' when it loses, so a slow chunk on a loaded machine failed the case. Spec 68/68 three times on core 0 with two pinned yes loops on the same core (sandbox did not reproduce the original failure either).
- NEXT: the other load-dependent specs (LaunchpadMoreMenu Powered-by footer on-demand import, Views* specs, NewsWidgetForm, propDefinitions.golden): same pattern, await the lazy import/condition instead of fixed ticks. Then 5 loaded full runs (laptop if the sandbox stays green) and READY.
