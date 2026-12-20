# Lane hours-kpi-1220: a KPI card with the hours I booked this week and the hours still to book

Repositories:
- ConductionNL/humaniq (base `main`): time entries, contract hours, and the source the KPI reads.
- ConductionNL/launchpad (base `main`): the stat card source and period filter, and the conduction template.
- ConductionNL/design-system: the board.

Write `Refs #n`, never `Closes`.

## Ruben's question and decisions (20 Dec 2026)
"Is there a KPI-like widget available showing how many hours I have booked this week and how many hours I should still book to fill my week?"
- Today: no. The stat widget can sum a field (`metric: sum`, like "Openstaande facturen" in the commercieel template) and shows a secondary "n / m" figure (Launchpad 1.2.0-beta.13).
- Source (AskUserQuestion): **humaniq time entries**. humaniq is the home of hours; the Jira "Tijdschrijven" hours migrate there. humaniq is not installed on cloud yet.
- Week target (AskUserQuestion): **each person's contract hours**, from humaniq's employment record. If none is set, fall back to a configurable default (40).

## Work
1. **humaniq.** Confirm or add the time-entry schema (person, date, hours, project) and the contract hours on the employment record. Expose them so a Launchpad stat card can read them through OpenRegister, as the other KPIs do. No humaniq-specific code in Launchpad: configuration only.
2. **Launchpad stat card**, configured, not coded per app:
   - a period filter "this week" (ISO week, the user's time zone) and "the session user" on the person field;
   - `metric: sum` over hours;
   - the sub figure "/ n" = contract hours minus booked hours, never below 0;
   - caption "geboekt deze week" / "nog te boeken";
   - the card links to the timesheet.
   If the stat source cannot express "the session user's own contract hours as the target", add that as a generic option on the stat content: a target from a second source, with spec and tests.
3. Add the card to the conduction Vandaag template's KPI row, keeping the row at four cards or making it five as the board says. Amend the board first (design-system), then build. Ruben's rule: no repair step or migration. The laptop adds the card to cloud's live Vandaag dashboard by hand after humaniq is installed and released.
4. Seed demo data in humaniq for the demo users, so the card shows numbers on the conduction demo.

## Verify
Full PHPUnit + vitest + lint in each repo you touch, with main merged in, plus `vendor/bin/hydra-gates --scope-to-diff --base origin/main`. Live in a Nextcloud 35 with humaniq and Launchpad: a user with 32 h booked this week and 40 contract hours sees "32 / 8". Do not release; the laptop releases humaniq and Launchpad and asks Ruben before installing on cloud.

## Hand back
`READY humaniq#<pr> launchpad#<pr> [design-system#<pr>] hours-kpi-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
