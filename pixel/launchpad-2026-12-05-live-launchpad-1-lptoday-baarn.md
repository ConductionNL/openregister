# live-launchpad-1 2026-12-05 20:15Z-: LpToday (zuiddrecht seed, style baarn) for the measure tasks of weather-row-layout, demo-seed-user-profile, people-birthday-sort

- Rig: NC 34.0.6 + PostgreSQL 16, APCu + Redis, php -S :8080 (8 workers, pcov off, router), bruteforce off, default_language en. OpenRegister main 0b96bd1a, launchpad development 26e4569 (+ launchpad#3578), thematiq development 6f41731 (+ thematiq#3013, #3015), nextcloud-vue development fe8f986d built and linked into launchpad (carries #2926 one-line fields and #2939 birthday day chips; latest published -dev is 2.312.0-dev.22, before both).
- Seed: `launchpad:demo:load --seed zuiddrecht-boards --lang en`; baarn as workspace-demo apply_style (restricted set confirmed, theme:set baarn --sync-core, logo + logoheader from styles/baarn, name Gemeente Baarn, demo:rename Zuiddrecht Baarn, account emails, menu.pinned [], weather_status Baarn for the board users), cron once.
- compdiff design-system 5b0aafe: `--board LpToday --url /apps/launchpad/ --lang en --ds baarn --width 1920`, login pieter.

| run | flagged components | notes |
|---|---|---|
| 1: launchpad lock (nc-vue dev.21) | 13 | Birthdays: no day chips; New colleagues: role and team on separate lines + "Starts Thursday" line; weather icon rgb(122,79,0) |
| 2: nc-vue development linked | 13 | chips and one-line fields appear; Birthdays rows 56 vs 64 (baarn 1.5 line) and no cake |
| 3: + thematiq#3015 (rows 1.5) + cake titleIcon | 13 -> Birthdays 1 flag | title inset 61 vs 45 (16px header gap + 8px icon margin) |
| 4: + launchpad#3578 (8px icon gap, weather centred) + thematiq#3013 | 11 | Birthdays 0, weather 0 (inset top 69.8/69.8, icon #E0A030) |

Left (not app bugs of these changes):
- New colleagues 4 flags, all from avatars: board draws 48px photo avatars with a white ring; the seed has no photos (live 44px initials).
- New colleagues: "Starts Thursday" ends Yasmina's line (nc-vue startsLabel, new mode); board LpToday has no start label. Needs a per-placement nc-vue option.
- Board LpToday's English translation still reads "Donderdag" for the third birthday chip (design-system i18n).
- Other cards unchanged from earlier runs (Calendar today, Find a colleague, Continue where you were, Bookmarks, page header, Woo notice, Wiki, News, secretary, Intranet menu: 1-2 flags each; Missing: two case cards and Unread mail = sandbox without dossiq/Mail).
