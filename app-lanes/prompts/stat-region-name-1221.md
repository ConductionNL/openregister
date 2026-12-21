# Lane stat-region-name-1221: every stat card is a region named "Statistic / KPI"

Repositories: ConductionNL/launchpad (base `main`) for the widget wrapper's group/region names; ConductionNL/nextcloud-vue (base `development`) if the region comes from CnStatWidget. Write `Refs #n`, never `Closes`.

## Measured on cloud.conduction.nl, 21 Dec 2026, Launchpad 1.2.0-beta.18 (Playwright ARIA snapshot of Vandaag)
Each KPI card renders as `group "Widget: Statistic / KPI"` > `region "Statistic / KPI"` > `link "Omgevingen 68, of which 8 met een storing"`. The link text is now right (nextcloud-vue#3638), but five cards are five identical landmarks named after the widget TYPE, so a screen-reader user who lists regions hears "Statistic / KPI" five times. The banner gets this right (`group "Widget: Today first"`, region named by its heading).

## Work
Name a card's group/region after its own label (the stat's `label`, or the placement's custom title), falling back to the type name only when there is none: "Omgevingen", "Uren deze week". Check the other widget types on the conduction boards for the same pattern. Unit test on the accessible names.

## Verify
vitest + lint (and Jest if nc-vue changes) with base merged in. Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> [nextcloud-vue#<pr>] stat-region-name-1221 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
