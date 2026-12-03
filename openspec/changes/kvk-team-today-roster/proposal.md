---
kind: config
depends_on: []
---

# Proposal: kvk-team-today-roster

## Why

Board kvk/LpTeamLead "Team vandaag" shows each colleague with a short line under the name ("frontoffice · balie 2",
"backoffice", "UBO-register", "handhaving", "deponeringen", "afscherming en privacy", "juridische zaken") and the name
"Thomas Akkerman". Live the people widget prints the profile role (the same field the header's role line reads, so it
cannot change without changing the header) and "mr. Thomas Akkerman". Coordinator fix list kvk 20261203-0634.

## What changes

Configuration of the `kvk` example set only, no code:
- Each staff member's `department` (written to the profile organisation field) takes the board's short wording.
  Launchpad's Team vandaag widget shows the organisation line instead of the role (launchpad kvk-boards seed).
- Thomas Akkerman's display name drops the title "mr.".
