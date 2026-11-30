# Lane KD: KvK dashboards at container start + the default start page (launchpad, base development)
Ruben (30 Nov 17:00 UTC):
A. The default "Vandaag" start page (launchpad's shipped default dashboard every user lands on): make the Conduction,
   Sendent and Nextcloud tiles twice as wide and shrink the "Goedemiddag" greeting tile to make room (same row); drop the
   apps bar at the bottom of that page. This is launchpad's shipped default, used fleet-wide: coordinate with the launchpad/
   thematiq coordinator session (it ships launchpad demo seeds, zuiddrecht-boards #2843-#2847): read launchpad's recent
   history on that template before changing it, keep it small, one PR.
B. KvK dashboards available at container start, matching the KvK boards (design-system main, screens-src/kvk/:
   LpStart = registratiemedewerker start page, LpTeamLead = team lead, Dashboard = Nextcloud dashboard look): ship them as
   launchpad configuration for the kvk story, installed by the kvk example set (launchpad's fragment of
   `occ openregister:example-set:install kvk`, the way launchpad ships set fragments; or a launchpad seed command for a named
   story if that is its pattern), assigned per group from the kvk cast (registratie groups, teamleider ruud.hofstede, KCC).
   Use lane G9's merged pieces (launchpad #2852 team-lead template, nextcloud-vue #2587-#2589 widgets) where they fit. Data
   from the kvk set (Dossiq cases, Pipelinq tickets). No KVK names in code: config only.
Verify with the launchpad tests and a validator for the config; the KvK stack lane (KS) installs and smoke-tests it.
Rules: BUILD-BRIEF.md; merge on local green (authorised). Log in log/KD.md; DONE when A and B are merged.
