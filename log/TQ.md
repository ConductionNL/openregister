# TQ log
- 2026-11-30T17:16Z run 1: cloned thematiq development (adbce9d). Item 1 cause: Application::register() include_once's vendor/autoload.php; app has no runtime composer deps, so a dev install loads require-dev files (amphp via psalm). Fix: register only OCA\Thematiq\ PSR-4, never vendor/.
