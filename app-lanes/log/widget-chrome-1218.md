## 2026-12-18T13:00:24Z rc-8
- Step 1 done: OpenSpec change openspec/changes/widget-chrome in nextcloud-vue (proposal, design D1-D9, tasks, 9 requirements with scenarios), draft nextcloud-vue#3611 into development, branch feature/widget-chrome-spec @565d119f.
- Step 2 started on the same branch: 4.1 empty cells, 2.1 footer link default (a link with a lead and no placement stays in the header: it is header prose), 1.5 labels, 5.1/5.2 one wrapper hover. Full jest 3543/26154 green, eslint clean, check:docs green.
- Spec corrections made while building: the wrapper, not CnWidgetRenderer, decides the hover class (the wrapper is mounted by the dashboard/detail hosts); the patch action is an alias over the existing object-op op patch.
- thematiq 7.2: there is no widget section:hover rule in any repository (thematiq, launchpad, nextcloud-vue searched); the section.cn-card:hover border on cloud.conduction.nl must be instance CSS (custom CSS in the admin settings). Nothing to change in thematiq code; whoever has admin access removes it there.
- Next: 1.1-1.4 (menuActions, menu order, configure/hide), 2.2/2.3, 3.x (rowCheck first), 4.2, docs, then Launchpad seeds + repair step.
