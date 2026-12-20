# launchpad-conduction-dashboards-split-1220

- 2026-12-20 dd-1: boards done and open as design-system#1578 (non-draft): LpToday + LpTodayDark lean (one KPI row Klanttickets/Leads/Omgevingen/Issues, Mijn taken, Vandaag, Mail), new LpSales, LpService, LpDevelopment (light only; dark/phone twins can follow). axe clean, no target < 24 px.
- launchpad#4542 (DRAFT): template conduction 20 + new shipped templates conduction-sales/-service/-development (v1) + seed conduction-boards 18 (four dashboards, each = its template), en strings, SHIPPED_IDS, tests. Full PHPUnit: only AnalyticsCallerGuardGoldenTest (exportCsv / anonymous throws Error) red, unrelated to templates; vitest 5698 green.
- Mail card: nc-widget mail-unread; added to the test's items-API list on the strength of Mail's MailWidget implementing IAPIWidget/V2 (not measured live yet).
- Left for the next worker: live check on NC 35 with Mail configured (main board KPI row + tasks + Vandaag + Mail; the three dashboards in the switcher), then write READY design-system#1578 launchpad#4542 + MEASURE PLEASE in COORDINATOR-QUEUE.md. The sandbox could not fetch the Mail app (github release host 403).
