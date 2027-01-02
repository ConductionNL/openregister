# Report engine: suppress small groups

## Why
A report on people can name an individual when a group is small. Apps that build reports as templates (humaniq, launchpad) need the engine to hide small groups, so each does not write its own rule.

## What changes
A grouped section that counts takes an optional `minGroupSize`. A group below it shows `< N` instead of its number and is marked `suppressed`. When exactly one group is hidden, the smallest other counted group is hidden too, so the hidden number cannot be derived by subtraction from a total.

## Out of scope
Sections that sum, average or take a minimum or maximum, and series sections: the group size is not known there, so the option is refused on them.

Story: ConductionNL/openregister#17179
