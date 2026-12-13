> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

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

## Round 2: the ministry (Ruben, 7 Dec ~13:30, via the movie session's AskUserQuestion: "ministry people and a ministry story")
Both op-connect versions (EN and NL) move from Northwind to the Ministerie van Voorbeeldzaken in rijkshuisstijl. The Northwind versions stay online until the ministry versions replace them.
- **Base:** demos/ministry, with rijkshuisstijl through thematiq (the ministry pin, 7875f205 or newer), the ministry's own users (see movies/ministry/movie.json: Wouter Dijkstra, Daan Mulder, Hans Koster, ...), and the ministry's login page and dashboards. Reuse the ministry image; it pushes to ghcr fine, unlike northwind, whose push was "registry: denied".
- **Story (same structure):** a mail, linked to an OpenProject work package, a Deck card from the mail, the work package in OpenProject showing the mail and the card, the card moved to Done, and the work package reflecting it.
  - Ministerial subject: the Wdto implementation (the ministry film's theme). A mail from a colleague or the Kamer liaison about a deadline in the implementation plan; the work package "Implementatieplan Wdto, fase 2".
  - Pick the cast from the ministry's people; the actor who works in OpenProject may be a project lead.
- **The /stage/ OpenProject boards in rijkshuisstijl:** Rijksoverheid colours and logo bar, square corners (buttons and fields 4px; dialogs and menus keep their radius), no tapering accent borders, ministerial data. The DESIGN of these boards is being done by a Fable design agent on design-system branch feat/op-connect-rijkshuisstijl. Wait for its board PR before you wire the stage to it; meanwhile build everything else (demo base, users, seed mail, Deck board, movie.js on the ministry flow).
- **Keep** the Nextcloud x Conduction x OpenProject intro and the Connect closing (EN, and the NL line "Mail, Deck en OpenProject in één draad").
- **Same recorder rules:** no URL jumps, nothing loading on camera, visible mouse travel. Captions in sentence case, no full stop, no em-dashes. Rewrite captions.en.json and captions.nl.json for the ministry story.
- **Deliver:** `FOR workspace-demo: op-connect EN ...` and `FOR workspace-demo: op-connect NL ...` with full SHAs and the exact dispatch flags (demo=ministry, or whatever the demo is called), then DONE as the LAST line.

## Round 3: a background music bed (Ruben, 7 Dec ~17:40, AskUserQuestion). Do this BEFORE the final EN and NL handover.
Today the demo movies have no music under the body: `movies/lib/cut.js` lays "the clicks over silence" between the opening and the closing. Only the opening, the closing and the product films have a bed, synthesised by design-system `scripts/films/score.mjs` (128 BPM; chords, bass and drum parts per bar; -14 LUFS; no licensed music, per the film bible's Sound section).

Ruben's choices:
- **Character:** CALM. A pad and a soft bass only, no drums (no kick, hats or claps). Same key and tempo as the Connect intro (read `preview/films/opening-connect` C1's music and chords in design-system), so the intro flows into the body and the bed resolves into the Connect closing.
- **Scope:** a REUSABLE option for every demo movie, switched on only for op-connect now. The published films (KvK, ministry, Zuiddrecht, Baarn, La Frankendesk) stay byte-for-byte unchanged until Ruben asks for one.
- **Timing:** music first, then the final EN and NL takes. **HOLD your FOR lines** until the takes have the bed.

Build:
1. **workspace-demo `movies/lib/cut.js`:** an optional `music` block in `movie.json`, for example `{"music": {"chords": [...], "bass": [...], "bpm": 128, "gain": -18}}`, or a named preset `"music": "connect-calm"`.
   - When present, cut.js writes a cues.json for the BODY length (after tightening): pad and bass only, a slow fade in after the opening and a fade into the closing. It renders it with score.mjs from the design-system checkout, the same way render.sh finds it, and mixes it under the body.
   - It ducks under every click, and goes about 15 dB down under any voice, per the bible.
   - Without `music`, the output is unchanged. Add a test that proves an existing movie's cut is identical.
2. **Loudness:** the whole movie is still normalised once to -14 LUFS with the true peak under -1.5 dBTP. The bed must sit well under the clicks: the viewer should notice the clicks, not the bed.
3. **op-connect `movie.json`:** switch the bed on.
4. **docs/MOVIES.md:** a short section on the music option.
5. **Record** a test take, listen to it with a loudness and spectrum check (`ebur128`; score.mjs `--spectrum`), and look at the waveform at the seams: opening to body, body to closing. No jump in level, no click at the joins. Then record the final EN and NL takes and write the FOR lines with full SHAs, then DONE as the LAST line.

Small PRs, merged by yourself ([skip ci]) after verifying. A change in design-system score.mjs, if one is needed, gets its own PR; NEEDS-COORDINATOR if refused. Check LANES.md on sig-pipeline/state before touching shared files (cut.js is shared by every movie: keep the default path identical).
