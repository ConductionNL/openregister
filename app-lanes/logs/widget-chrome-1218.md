
## 2026-12-18T18:50:39Z rc-8
- nextcloud-vue#3611 (draft) 1d0b2b5f: task 3.2's 160 ms leave: after the 600 ms done state the row takes cn-object-list-widget__row--leaving (opacity 0, 160 ms) via a new tableRowClass computed that both CnDataTable instances now get (it also carries the selected-row class); reduced motion: no class, no wait. Moved selectionRowClass's docblock back onto its method (rowCheckConfig had been inserted between them). jest CnObjectListWidget*+CnDataTable* 578/578, eslint 0 errors.
- Next: 1.1 rest (headerActions + createAction into the menu group on a dashboard: CnWidgetWrapper declaredHeaderActions -> resolvedMenuActions, see jc-7 18:39Z), 6.1 docs, 6.2 full jest + lint + dev build, 7.1 launchpad seeds.
