# Lane CB: build and record the Nextcloud x OpenProject "what could be" film (build, Opus; Ruben 7 Dec 2026)

Ruben approved the design on 7 Dec (design-system #1408, merged as c5ef651d). The design is the canon:
- intro: design-system `preview/films/opening-connect/` concept C1 (`index.html?c=C1&handover`), with its README;
- closing: `preview/films/closing-connect/`;
- the film: `preview/films/op-connect/SCRIPT.md`, `movie.json`, `captions.en.json`, `storyboard.html`, `frames/`;
- boards: the `Ml*`, `Wp*` and `Op*` boards, with `MlDeckCardFromMail` and `OpWorkPackageNextcloud`, shown in the demo look (`data-sc-look="demo"`).

Ruben's decisions (do not reopen them):
- OpenProject is an agreed partner.
- The film plays as if the integration is built. No on-screen "concept" label. Never claim availability, a date, a price or a customer.
- The customer is the Ministerie van Voorbeeldzaken (Bas Hendriks, minvoorbeeldzaken.example).
- English first, then Dutch.
- The OpenProject beats are recorded on our twin boards, not on a real OpenProject instance.

Work, in order. Land each step as its own small PR. Merge your own verified PRs ([skip ci]); NEEDS-COORDINATOR if refused. The Lease rule applies.
1. **design-system: header controls.** In the demo look, OpHeader's search field takes `--sc-radius-field` and its account and icon buttons take `--sc-radius` (Ruben's rule: buttons and fields 4px). Rebuild only the touched boards (`build.py --only ...`), and check that `git diff --numstat preview/screens/screens.json` has no large deletion. After the merge, deploy with `gh workflow run pages -R ConductionNL/design-system --ref main`.
2. **workspace-demo: render the Connect pieces.** Extend `movies/assets/render.sh` so it can render:
   - `opening-connect.mp4` from `preview/films/opening-connect/index.html?c=C1&handover`;
   - `closing-connect.en.mp4` and `closing-connect.nl.mp4` from `preview/films/closing-connect/` (Dutch line: the closing page's own NL text if it has one; otherwise add a Dutch string to that page in design-system first).
   
   Same size, fps, blur and loudness as the existing assets: -14 LUFS within 0.3 LU, true peak under -1.5 dBTP, measured on the AAC. Record the design-system commit and the measurements in `movies/assets/README.md`.
3. **workspace-demo: per-movie opening and closing.** `movies/lib/cut.js` reads optional `opening` and `closing` from `movie.json`. The defaults are today's `opening.mp4` and `closing-<app>.<lang>.mp4`, so every other film is byte-for-byte unchanged. Add a test.
4. **workspace-demo: the Northwind demo** (`demos/northwind`, `./demo up northwind`). Build exactly what SCRIPT.md's REAL beats need: Nextcloud with Deck and the cast (Olivia Brandt, Tom Achterberg, Priya Raman, Jana Köhler; Bas Hendriks as the ministry contact), the seeded mail thread "Rollout plan phase 2, Voorbeeldzaken", and the Deck board "Northwind rollout Voorbeeldzaken".
   - STAGED beats: show the design-system boards in the demo look, filled with the same seed data, as a clickable prototype served by the demo. Every beat is reached by a visible click on a real control: a menu, a button or a card, never a URL jump. The viewer must not see any seam between real and staged screens (same frame size, same cursor, no reload flash).
   - Choose the cheapest faithful method. Write in SCRIPT.md's staging table how each beat is done.
5. **workspace-demo: the movie** `movies/op-connect/`: `movie.json` (with `opening: opening-connect`, `closing: closing-connect`), `movie.js`, `captions.en.json`, `prep.sh`. Follow SCRIPT.md:
   - visible mouse travel and calm pacing;
   - no loading on camera;
   - square corners (cards, panels, tabs, chips, badges and rows 0; buttons and fields 4px; dialogs and menus keep theirs);
   - every document or attachment has a designed look;
   - captions in sentence case, without a full stop or em-dashes.
   
   Record a test run on a GitHub runner the way the other demos record (see `docs/MOVIES.md` and the movie workflow), watch the result frame by frame at the beats, and fix until it is clean.
6. **Hand over** to the movie session:
   - `FOR workspace-demo: op-connect EN <WORKSPACE_DEMO_REF>=<sha> DESIGN_SYSTEM_REF=<sha> ...`, with full 40-character SHAs, the test run id and what to check;
   - then `captions.nl.json` and the Dutch closing, and a second line `FOR workspace-demo: op-connect NL ...`;
   - then `DONE` as the LAST line.

Hard rules: BUILD-BRIEF.md applies. Never add Co-Authored-By or Signed-off-by. Kill processes by PID only; never pkill by name. Generic code is named by what it does. Use real logos only from the brands' files in design-system `brand/assets/` and `screens-src/openproject/logos/`.
