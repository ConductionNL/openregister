# Lane FD2: La Frankendesk chrome = the new boards (thematiq development, frankendesk set; split from FD 1 Dec 17:35)
FX redesigned the La Frankendesk boards after La Suite (design-system main: screens-src/frankendesk, #1300/#1302; FX's
La Suite study is in log/FX.md). FD2 builds the CHROME of those boards into thematiq's frankendesk set: Header (FH's
#1295 structure: divider right of the label, apps button before the pins, search field, org line, pinned apps, create
button, role), Sidebar, AppMenu, SignIn + SignInDark, and the page background illustration (the vectorised La Suite
"Europe <3 open source" image, MIT, on the grey ground via thematiq page_watermark; FX put the SVGs in design-system).
Reuse the generic options TQB/TQC/TM built for kvk (watermark, bell count, menu policy, login grid, header parts); only
frankendesk CSS/tokens/config are new. Zuiddrecht and kvk must stay unchanged. Last measured: frankendesk#20 run
46662670848 (Header 16/1). Rules: BUILD-BRIEF (NO CI, [skip ci], MEASURE-REQUEST frankendesk, options with old
defaults). Exit: 0 high, <=2 explained medium on frankendesk Header/Sidebar/SignIn/AppMenu.

## Reactivated 2 Dec 2026 ~11:10 for ONE item (Ruben, screenshot of the live La Frankendesk header)
Header of the live La Frankendesk demo (thematiq frankendesk set + workspace-demo demos/frankendesk seed): the logo is
the EMBLEM ONLY (drop the "La Frankendesk" wordmark beside it), and the small line ABOVE the app name reads
"La Frankendesk" (now "Joint Office for Shared Workplaces"). Use the same generic options KvK uses (workplace bar logo
variant, org label). Seed changes go in ConductionNL/workspace-demo ([skip ci]). Everything else stays parked until
lane LFX delivers the new style. DONE after this item.
