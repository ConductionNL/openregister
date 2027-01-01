<?php

/**
 * Lean entry point for the objects API (ADR-015).
 *
 * A web-server rule routes `/apps/openregister/api/v2/objects/...` here. The request is rewritten to its
 * `/api/v1/objects/...` route first, so every middleware and the response see exactly the normal request.
 * Served on the lean path: list/search, show and (behind a second flag) create, for a consumer Bearer JWT,
 * while `lean_api_enabled` is on. Nextcloud's `OC::init()` runs as usual; what is skipped is
 * `OC::handleRequest()`: loading and booting every other app, the session/Basic/app-token login chain and the
 * route table. Everything else falls back to Nextcloud's `index.php` in this same process. The steps live in
 * OCA\OpenRegister\Middleware\Support\LeanEntry; this file only loads the lean classes and runs it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Entry
 * @package  OCA\OpenRegister
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

// Nothing is autoloaded before OC::init(): load the lean classes from this app's own directory.
spl_autoload_register(
	static function (string $class): void {
		$file = __DIR__ . '/lib/Middleware/Support/' . substr($class, 36) . '.php';
		if (str_starts_with($class, 'OCA\\OpenRegister\\Middleware\\Support\\Lean') === true && is_file($file) === true) {
			require_once $file;
		}
	}
);

(new OCA\OpenRegister\Middleware\Support\LeanEntry(appDir: __DIR__))->run();
