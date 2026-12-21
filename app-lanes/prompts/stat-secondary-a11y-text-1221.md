# Lane stat-secondary-a11y-text-1221: the stat card's secondary figure reads "68 / , of which 8" to a screen reader

Repositories: ConductionNL/nextcloud-vue (base `development`, the stat widget), ConductionNL/launchpad (base `main`) if the caption is composed there. Write `Refs #n`, never `Closes`.

## Measured on cloud.conduction.nl, 21 Dec 2026, Launchpad 1.2.0-beta.17, English locale
The Omgevingen card on Vandaag shows "68 / 8" with caption "met een storing" (correct on screen). Its text content, which is what assistive technology reads, is "Omgevingen 68 / , of which 8 met een storing". The visual "/" separator is exposed, the visually hidden phrase starts with a stray comma, and the result is "68 / , of which 8". Content config: `captionFigure: true`, `captionSource` (count), `caption: '{count} met een storing'`; the card's own figure is a count of active environments.

## Work
1. One accessible sentence per card: the visual separator "/" is aria-hidden, and the hidden text reads naturally, e.g. "68, of which 8 met een storing" (NL: "68, waarvan 8 met een storing"). No stray punctuation, translated in nl and en.
2. Same for the hours card (`limitStyle: remaining`: "0.0 / 40.0") and the past-due captions on Klanttickets, Leads and Issues.
3. A unit test on the accessible text for each variant (captionFigure, limit remaining, plain).

## Verify
Jest + lint (nc-vue) and vitest + lint (launchpad) with base merged in. Do not release; the laptop releases and deploys.

## Hand back
`READY nextcloud-vue#<pr> [launchpad#<pr>] stat-secondary-a11y-text-1221 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
