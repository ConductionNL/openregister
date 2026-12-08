# Movies and portaliq docs: scope, state, plan (2026-12-08 22:45Z)

Ruben's goal: every demo film on identity.conduction.nl/movies in Dutch and English, with visible mouse travel,
no URL jumps, no loading on camera, the Euro-Office ribbon shown without load notice or tips, and square corners.
Plus a Woo portal built in portaliq, filmed, and used for the portaliq docs. Work goes to the cloud where it can.

## Scope and state (each line checked against the authority, not a run's own report)

| Item | State | Evidence |
|---|---|---|
| kvk NL+EN | published | served = design-system main size (11572007 / 11384067) |
| zuiddrecht NL+EN | published | 8676522 / 9032566, Euro-Office re-take ws#265 |
| baarn NL+EN | published | 8091193 / 7772193, ribbon visible, ws#265 |
| ministry NL+EN | published | 13555470 / 13622511, ws#264 |
| frankendesk NL+EN | published | 12053369 / 12469156 |
| op-connect NL+EN (ministry design, no music) | published | 4511398 / 4755455 |
| woo-portal NL | published | run 48167154298, ws#270, ds#1456, 6433228 |
| woo-portal EN | published | run 48175035296, ds#1457, 6306785 (white flash fixed in ws#271) |
| /movies page | 7 x Nederlands, 7 x English | page grep |
| identity deploy on every push to main + served check | live | design-system identity-worker.yml |
| portaliq tutorials on the new editor | live | portaliq #4079 + #4080, docs run 48176957625, pages checked |
| Superseded movie PRs | closed | ws#157 #173 #197 #209 #211 #212 #224 #241 #269 |

## Remaining scope: none in this programme

## Plan from here (no laptop needed)
1. Daily, 03:37 (acct3) and 03:52 (acct4): LANE-MOV 'Daily watch'. Compares all 14 files with design-system main; redeploys identity on a mismatch.
2. A new or re-taken film starts with a coordinator line `FOR workspace-demo: <movie> <lang>`; the lane records it on main, reviews with review.js, and publishes or HOLDs with the reason.
3. A HOLD is fixed in workspace-demo movies/, then re-dispatched; the lane publishes it at step 0.

## Out of this programme, left to their owners
design-system #40 #57 #58 (dependabot majors), #93 (brand), #186 #195 (screens backlog), #691 (decks), #1273 (board). None are film work; merging them needs their owners' decisions.
Browser service: active, answers on :8931, browser-1 works from the session (checked 22:45Z); no reconnect needed.
