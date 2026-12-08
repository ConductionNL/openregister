# lp-done rerun after the nextcloud-vue dev.73 bump (cloud-lptq lane 23) 2026-12-08 ~07:05-07:35Z

Rig: NC 34.0.6 + PostgreSQL 16 + Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development ec3fef89 rebuilt on @conduction/nextcloud-vue 2.312.0-dev.73 (= launchpad#3814).
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main 1db0925; the three boards are fresh.

| row | before (05:41Z, dev.72) | after (dev.73) | left |
|---|---|---|---|
| LpEditAnnouncement | 2 | 1 | preview card: radius 12 vs 0 (square-radius question), title read as a header row (board draws <strong>) |
| LpConfigureWidget | 2 | 2 | dialog body inset 12 vs 24 + Language card width 604 vs 592 (both nv#3262), gapBelowTitle 135.5 vs 129 |
| LpConfigureWell | 2 | 2 | same as LpConfigureWidget |

The Language card's own flags (titleInsetTop 26.5 vs 23.5, gapBelowTitle) are gone on all three rows.

With nv#3262's CSS injected (LpConfigureWidget-with-nv3262.md): LpConfigureWidget 2 -> 1; only the dialog's gapBelowTitle 135.5 vs 129 is left.
