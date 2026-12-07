# LpConfigureWell  (/apps/launchpad/demo-werkplek)

components: board 4, live 2, paired 1, flagged 1

## dialog: Configure widget: Well, Work apps  [position]  flags 4, crop mismatch 7.6%

| property | board | live | delta | flag |
|---|---|---|---|---|
| rect.w | 640 | 640 | 0 |  |
| rect.h | 799.1 | 1068 | 268.9 |  |
| props.padding.top | 22 | 0 | -22 |  |
| props.padding.bottom | 16 | 0 | -16 |  |
| props.padding.left | 24 | 0 | -24 |  |
| props.padding.right | 24 | 0 | -24 |  |
| props.margin.top | 0 | 88 | 88 |  |
| props.margin.right | 0 | 0 | 0 |  |
| props.margin.bottom | 0 | 0 | 0 |  |
| props.margin.left | 0 | 0 | 0 |  |
| props.border.top | 0 | 0 | 0 |  |
| props.border.right | 0 | 0 | 0 |  |
| props.border.bottom | 0 | 0 | 0 |  |
| props.border.left | 0 | 0 | 0 |  |
| props.borderColor | rgb(27, 28, 29) | rgb(27, 28, 29) |  |  |
| props.borderRadius | 12 | 12 | 0 |  |
| props.background | rgb(255, 255, 255) | rgb(255, 255, 255) |  |  |
| props.boxShadow | rgba(27, 28, 29, 0.28) 0px 16px 48px 0px | color(srgb 0.105882 0.109804 0.113725 / 0.28) 0px 12px 40px 0px |  |  |
| props.gap | 0 | 0 | 0 |  |
| header.fontSize | 20 | 20 | 0 |  |
| header.fontWeight | 700 | 700 | 0 |  |
| header.lineHeight | 24 | 24 | 0 |  |
| header.color | rgb(27, 28, 29) | rgb(27, 28, 29) |  |  |
| header.letterSpacing | 0 | 0 | 0 |  |
| header.textTransform | none | none |  |  |
| header.fontFamily | Fira Sans | Fira Sans |  |  |
| header.titleInsetLeft | 24 | 12 | -12 | FLAG spacing |
| header.titleInsetTop | 41 | 41.5 | 0.5 |  |
| header.rowBorderBottom | 0 | 0 | 0 |  |
| header.actions | 0 | 0 | 0 |  |
| header.separator | 0 | 0 | 0 |  |
| content.firstRowInsetLeft | 24 | 12 | -12 | FLAG spacing |
| content.minInsetLeft | 24 | 12 | -12 | FLAG spacing |
| content.gapBelowTitle | 22 | 141.5 | 119.5 | FLAG spacing |
| content.insetTop |  |  |  |  |
| buttons | 7 | 15 | 8 |  |

## Missing on live

- dialog-card: Apps from the apps menu at 424,250 592x75
- dialog-card: (untitled) at 454,471 562x50
- dialog-card: Own tiles at 424,605.1 592x75

## Extra on live

- dialog-card: Language of the texts at 412,175.5 604x99.5

## Notes (lane 10, 7 Dec ~15:20Z)
Rig: NC 34.0.6 (from github.com/nextcloud-releases; download.nextcloud.com is blocked by the cloud proxy) + PG16 + Redis, OpenRegister main, thematiq development, launchpad development 01497d79, zuiddrecht-boards seed, house style zuiddrecht --sync-core, every account en. compdiff from design-system d272e6a.
The row now reaches the state: pre-steps add a Container in edit mode (title "Work apps", "Apps from the app menu" on), close the setup dialog, then open the well's cog > Edit. Nothing is saved (compdiff refuses the write; the edit bar Save is never pressed).
Before: not measured (no well on demo-werkplek). Now: board 4, live 2, paired 1, flagged 1.
Left (none a quick launchpad fix):
1. dialog insets 12 vs board 24 (title, content): CnAddWidgetModal shell padding, nextcloud-vue.
2. gapBelowTitle 22 vs 141.5 + extra 'Language of the texts' card: the board predates the per-language switch (widget-texts-per-language); design ask to draw it.
3. Missing cards 'Apps from the apps menu', the limit row, 'Own tiles': live draws the app-list options as a plain fieldset inside Content, and has no 'Own tiles' summary card; the Content section is its own 252 px scroll box at 1440x900.
4. Live sets the setup dialog's title from the type ('Set up widget: Container') but the edit dialog reads 'Configure widget: Well, Work apps', matching the board.
