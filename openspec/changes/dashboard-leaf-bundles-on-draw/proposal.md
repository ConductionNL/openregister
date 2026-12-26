---
kind: code
---

# Proposal: dashboard-leaf-bundles-on-draw

## Summary

A Nextcloud user whose Dashboard does not show OpenRegister's integrations tile no longer downloads and runs the leaf bundles of other apps (for example `filinq-leaves.js`, 244 KB, plus filinq's translations) on every Dashboard visit. The tile loads those bundles itself, when it is drawn.

## Why

Nextcloud calls every registered widget's `load()` on every Dashboard render, also when the user's layout does not hold the widget. `IntegrationDashboardWidget::load()` enqueued each providing app's `<app>-leaves` entry there with `Util::addScript`, which also enqueues that app's translation catalogue. Measured 23 Dec (PERF-HANDOFF, perf-K1b): filinq-leaves.js and filinq's `l10n/en.js` were initial scripts on every Dashboard although no filinq widget was drawn.

## What changes

- `IntegrationDashboardWidget::load()` enqueues only OpenRegister's own `userDashboard` entry. It hands the tile the leaf bundle URLs as lazy initial state (`dashboard-leaf-scripts`): per providing app its translation script for the user's language (`.mjs` before `.js`, as Nextcloud picks it), then its `leaves` chunks, each with a version suffix.
- `src/user-dashboard.js` reads that state (without imports, so the entry stays off the shared vendor chunk) and appends the scripts with `async = false` when the tile is drawn, so an app's translations run before its leaves. The integration registry is reactive, so a leaf that registers after the grid mounted still renders.
- Which apps qualify does not change (`leafApps()`): enabled, ships a built bundle, not OpenRegister itself.

## Out of scope

Consuming app pages: `LeafScriptListener` keeps enqueuing leaf bundles there, because those pages draw leaves in their own views.
