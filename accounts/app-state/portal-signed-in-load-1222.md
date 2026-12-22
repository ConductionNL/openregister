
## 2026-12-22T11:25:15Z jc-8
- READY portaliq#4906 (branch feature/portal-signed-in-first-frame): catchUpSignedIn runs beside the account; contactPromptWanted joins the account Promise.all; record rows / task count / mandates moved to loadAccountCounts (parallel) and, at boot (enterAccount({countsLater:true})), fill in after the frame. The boot is now about 2 tiers of reads (portal+session+chunks, then account+glossary+contributions); /mijn is pageless.
- status.php traced: NC core maintenance page (lib/OC.php checkMaintenanceMode -> core-maintenance.js polls /status.php); the mijn-portals Worker 302s it to cloud. Laptop-side Worker fix (NOTE in COORDINATOR-QUEUE).
- Left: release closedBootHold for a signed-in reader (needs a spec delta on closed-portal "paints once" + board) ONLY if a measured signed-in render after #4906 still exceeds ~1 s; plus the before/after timeline from a local signed-in render.
