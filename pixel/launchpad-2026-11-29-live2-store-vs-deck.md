# launchpad /apps/launchpad/store beside /apps/deck/upcoming (standard-navigation-on-app-pages 4.4)
live-launchpad-2, 29 Nov 2026 ~10:30Z. NC 34.0.6 + MariaDB + Redis + APCu, php -S (layout does not depend on the web server), launchpad development b69ca05 (nc-vue ^2.255.0), deck stable34 1.18.7, admin, 1440x900.
Screenshots: launchpad-store.png, deck-upcoming.png (deviceScaleFactor 2) in the folder beside this file.

| measure | launchpad /store | deck /upcoming |
|---|---|---|
| navigation box (x,y,w,h) | 8,50,263,842 | 8,50,300,842 |
| content starts at x | 272 | 308 |
| navigation surface | opaque white, content grey #f5f5f5 | translucent blurred, content white |
| entry height | 40-42 px | 34 px |
| first entry top | ~100 px (big top inset) | ~58 px |
| entry link font | 15px 500 | 15px 500 |
| list padding | 0 | 8px |
| toggle | 271,50 on the navigation edge | 316,58 inside the page header |
| footer | Documentation / Marketplace / Features & roadmap + 'Advanced' settings foldout at the bottom | 'Deck settings' at the bottom |

Same structure (main list, footer list, settings foldout at the bottom, active entry with a left accent bar). Differences all come from nextcloud-vue's board look (src/css/look-board.css `.cn-look-board .app-navigation[data-testid="cn-nav"]`, width, insets, entry height, surface), i.e. by design of the Conduction boards, not a launchpad bug. Whether LpStore follows the board look or core's 300 px navigation is task 4.1 (design agent redraws LpStore).
