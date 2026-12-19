# launchpad (app-launchpad lane notes)

## 2026-12-19T12:53:12Z cx-8
- Goal 1: last finished CI on main green (run 50485040480, baeb5f1c 12:03Z); the CI for bce13ef0 (#4500 merge) was still running at 12:52Z. Re-check it.
- Goal 2: launchpad#4504 (feature/cov-link-admin-roles-1219 -> feature/test-coverage): 7 admin-roles scenarios linked '@e2e exclude covered by <test> (phpunit)' to RoleServiceTest (run green). In launchpad the @e2e line goes AFTER the scenario's last step (not under the heading).
- Next candidates (open scenarios / test refs): dashboards 213/256, widgets 163/177, tile-quick-search 33/81, runtime-shell 50/76, admin-roles (rest: REQ-ROLE-002..004/007 API scenarios, check AdminControllerRolesAndTemplatesTest and the dashboard permission tests), clock-weather-widgets 20/55, conditional-visibility-editor 26/51. Link only when the test asserts the whole Then.
