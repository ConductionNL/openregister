# TQ log
- 2026-11-30T17:16Z run 1: cloned thematiq development (adbce9d). Item 1 cause: Application::register() include_once's vendor/autoload.php; app has no runtime composer deps, so a dev install loads require-dev files (amphp via psalm). Fix: register only OCA\Thematiq\ PSR-4, never vendor/.
- 2026-12-01 run 2: found PR #2406 (item 1, branch fix/no-vendor-autoload-at-runtime) open from run 1; merged development in, verifying locally.
