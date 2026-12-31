<?php

/**
 * OpenRegister support diagnostics
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

use OCP\App\IAppManager;
use OCP\IConfig;

/**
 * Builds the environment summary a bug report carries: the Nextcloud version and
 * the enabled apps with their versions. It holds no user data.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class DiagnosticsService {

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager Lists the enabled apps and their versions
	 * @param IConfig     $config     Holds the installed Nextcloud version
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The diagnostics payload.
	 *
	 * @param bool $isAdmin True lists every enabled app, false only the Conduction apps
	 *
	 * @return array{nextcloud: array{version: string}, apps: list<array{id: string, name: string, version: string}>, isAdmin: bool}
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function report(bool $isAdmin): array {
		return [
			'nextcloud' => ['version' => $this->config->getSystemValueString('version', '')],
			'apps'      => $this->appRows(isAdmin: $isAdmin),
			'isAdmin'   => $isAdmin,
		];
	}//end report()

	/**
	 * One row per enabled app the caller may see, sorted by id.
	 *
	 * @param bool $isAdmin True keeps every app, false only the Conduction apps
	 *
	 * @return list<array{id: string, name: string, version: string}>
	 */
	private function appRows(bool $isAdmin): array {
		$ids = $this->appManager->getEnabledApps();
		if ($isAdmin === false) {
			$ids = array_filter($ids, static fn (string $appId): bool => in_array($appId, ConductionApps::IDS, true));
		}

		sort($ids);

		return array_map($this->appRow(...), $ids);
	}//end appRows()

	/**
	 * The id, display name and version of one app.
	 *
	 * @param string $appId The app id
	 *
	 * @return array{id: string, name: string, version: string}
	 */
	private function appRow(string $appId): array {
		$name = $this->appManager->getAppInfo($appId)['name'] ?? null;
		if (is_string($name) === false) {
			$name = $appId;
		}

		return [
			'id'      => $appId,
			'name'    => $name,
			'version' => $this->appManager->getAppVersion($appId),
		];
	}//end appRow()
}//end class
