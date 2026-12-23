# Lane weather-card-location-1222: the weather card works with a board location, and its empty state fits a 2x2 card

Repository: ConductionNL/launchpad (base `main`). Write `Refs #n`, never `Closes`.

## Ruben's feedback (22 Dec 2026, cloud.conduction.nl, Launchpad 1.2.0-beta.19, Vandaag, screenshot)
"Lets also fix the weather widget." The card (Vandaag, 10,2 2x2) shows "Het weer is niet ingesteld / Stel je locatie in bij de weerstatus, of geef deze widget een locatie", and the text is cut off at the card's bottom edge. Decision (AskUserQuestion): the board carries the office location (Amsterdam); a viewer's own weather status still wins when set.

## Measured
`GET /api/admin/weather-provider` on cloud: `{"providerUrl":"","apiKeyConfigured":false}`; `GET /api/weather/85` = `{"configured":false}`. In `lib/Service/WeatherService.php::hasSource()` a placement WITH a location only works when an admin provider URL is set; without a location it uses the viewer's `weather_status` lat/lon. So giving the card "Amsterdam" alone would still say not configured.

## Work
1. **Location without a provider.** A placement location resolves through the same free source Nextcloud's `weather_status` uses (its geocoding to lat/lon and the met.no forecast), so no admin provider URL or key is needed. The admin provider stays an optional override. Order: the viewer's own weather status location when set, else the placement location, else not configured.
2. **Compact states.** At 2x2 (and at any size) the not-configured, loading and error states fit inside the card with no clipping: one short line plus one action ("Locatie instellen", opening the weather status or the widget settings for an editor).
3. Template + seed: the conduction Vandaag weather placement carries `location: "Amsterdam"`. No migration (Ruben's rule): the laptop sets it on cloud's live board.
4. Tests: unit tests for the resolution order and the geocoding path (doubles for weather_status/HTTP), vitest for the compact states.

## Verify
PHPUnit (`--no-coverage`) + vitest + lint with main merged in, plus hydra-gates scope-to-diff. Live on a Nextcloud 35 with weather_status enabled and no admin provider: a card with location "Amsterdam" shows the current temperature; with a 2x2 card nothing is clipped. Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> weather-card-location-1222 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
