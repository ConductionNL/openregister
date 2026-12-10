# nextcloud-vue: lane work list (from triage of 2026-12-08, development @7c960647)

> **Rule (Ruben, 10 Dec): `Fixes #n` only for issues opened by rubenvdlinde. For anyone else's issue write `Refs #n` and comment when the fix lands; the author closes it. See APP-LANE.md.**


Source rows with file:line evidence: `issues/nextcloud-vue-triage.md`. Every PR goes through the coordinator merge queue, `--base development`. One batch = one PR. No other developer has an open PR on any of these issues.
Not in this list: 7 DECISION issues (wait for Ruben), 70 FIXED and 8 OTHER (close after Ruben's nod), #2810 (duplicate of #2635).

## Open lanes (most harmful first)

1. **Object list actions that do nothing or blank the page** (M): #2148 Delete row action gets no objectStore/row; #2187 users-source index blank (`row.id` before a row is selected); #2143 a filter that matches nothing hides the header so it cannot be cleared; #2141 sort on a reorderable list; #2144 move up/down question-mark icons; #2142 header filters on formatted columns. dossiq first.
2. **Saved views and search source** (M): #2195 alert refused for owner (`user:` prefix); #2196 + #2205 just-saved view not applied, quick-filter chip left out; #2197 exports card empty check; #2192 rows without register/schema link to an unrelated detail page; #2193 search results without row actions; #2203 side-panel Descending does nothing; #2204 reference facet repeats a label per object. dossiq.
3. **Detail and page renderer** (M): #1265 page-level body widgets drop header/actions/sidebar; #1281 endpointSource object-table empty on a detail page; #632 sidebar tab reset on re-published tabs. Live check #2355 at the end.
4. **Dialog contrast and dark theme** (S, shared dialog CSS, not a #3246 file: tell page-kit): #2208 destructive button looks disabled on NC34+; #2635 dark backdrop lightens (closes #2810 too); #2811 empty footer band; #2636 disabled close when `cancellable:false`; #3259 CnStatusBadge purple/teal in dark.
5. **Setup wizard** (S): #2804 summary marks colour (stepper half done in #3142); #2805 passed choice step shown as not done; #2806 descriptions clamped at 4 lines. Add #1190 once decided.
6. **Search source remainder** (M): #2194 refused term reads "No items found"; #2198 Download as an export run; #2206 createOverride cancel outcome; #2207 duplicate-warning link.
7. **Store and data correctness** (S-M): #609 flow catalogues refetched per call; #703 (FIX?, bare refetch in `liveUpdates.js:308`); #551 years as 2,022; #598 declare `page.icon`/`description` in schema; #1112 crud-store flag types; #330 `query` on row navigate.
8. **Schema labels and i18n** (M): #3250 `fetchSchemaProperties` reads schema properties, not the first object (unblocks page-kit #3222); #2843 `titles[<lang>]`; #1132 schema of dotted extend columns; #1303 remainder (locale default, untranslated labels); #2310 `@workspace.<key>` in index defaultFilters.
9. **Forms and collection rows** (M): #1384 remainder (transition dialog enum select, `formTitle`); #1420 collectionUrl foreign rows in copy/counts/export/quick edit (WilcoLouwerse's report).
10. **Files browser** (M): #2188 toolbar spread at root; #2189 empty-state hint; #2190 keyboard open; #2191 column filters; #2817 CnFilesWidget ISO dates and emoji.
11. **Admin settings** (S): #2199 register mapping overflow; #2200 inline Save alignment; #2201 "<" placeholder cut; #2202 plainNotes in dark.
12. **Small a11y and display** (S): #2136 row title on hover; #2149 swatch text ellipsis; #2186 row action names; #2802 profile link via generateUrl; #3239 markdown bullets and links; #3253 markdown editor button labels; #3224 spend widget name twice. Live check #2356, #2357, #1949, #1383 in the same session.
13. **Widget visuals** (M-L): #3220 pie palette and label contrast; #3225 one KPI card layout for Delta/Gauge/Stat/StatsBlock (L, split if it grows).
14. **Flow canvas** (M): #2833 draw the error output (9 apps via CnFlowDetail).
15. **Integration registry** (M): #630 kvk and opencorporates JS leaves.
16. **Debt sweep, not a feature lane**: #597 six `vue/no-mutating-props` suppressions.

## Page-kit lanes (widget-kit-1/2, PG)

- **PK1 CnNcWidget family** (S): #2803 uninstalled-app message, #3256 black icons in dark, #3257 duplicate initials, #3258 Display mode under nested scroll, #3260 own empty text and "more" link.
- **PK2 Form layout** (S): #2815 Title/Color label placement, #3226 Icon label, #3236 Line color, #3223 (FIX?) 4 px offset, #3242 Sort row + examples, #2814 Menu style cards.
- **PK3 Add-widget modal states** (S-M): #2812 loader while the form loads, #3234 Save-disabled reason inline, #2816 three empty states with a missing gear, #3240, #3241, #3255, #3227 theme default colour, #2813 native controls to Nc components.
- **PK4 Developer wording** (M): #3221 raw option values, #3235, #3243, #3254, #3252 + #3251 file picker for video. Spelling per #3228 once decided.
- **PK5** #3222 date fields only, after open lane 8 lands #3250.


## Ruben's decisions (8 Dec 2026)
#58 close: Nextcloud Files' own sidebar shows versions, no CnFileVersionsModal; #1050 pages[].permission is a UI gate (CnPageRenderer shows a 'no access' state; the schema says the server must still enforce); #1109 CnDependencyMissing names the missing app in its heading (new l10n string); #1131 no sort control on dotted extend columns unless OpenRegister can sort them; #1190 the setup wizard records step completion separately; #2134 board tab strips use the fitWidth 'More' menu by default; #3228 US 'color' in all UI text.
Rules: nextcloud-vue PRs go through the coordinator merge queue (MERGE PLEASE nextcloud-vue#N), one batch per PR with `Fixes #n`; lease `leases/nv-issues-<batch>.lease`; PK batches belong to widget-kit-1/2 and PG (WIDGET-KIT.md); never merge or touch another developer's PR.
