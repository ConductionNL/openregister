# Lifecycle inputs: accepted, not offered

## Why

dossiq's case status runs on the `edges` mode, and `edges.defaults.inputs`
declares `resultType` and `moveComment` so dossiq's own move API may carry them.
The available actions published both on every edge, so the case page's stage
strip opened a dialog with two raw text fields on every click (measured 6
December 2026, `case-lifecycle-on-the-page.spec.ts`). A move list should ask for
what a person picks there, not for fields an app fills itself.

## What changes

An `inputs` entry may say `offer: false`: accepted on the move, left out of the
available actions.

## What does not change

Inputs without `offer` are listed and accepted as before; the allowlist on the
move is unchanged.
