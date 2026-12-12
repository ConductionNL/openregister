<?php

/**
 * Records the object write listeners of the full stack for the lean entry point (ADR-015 rule 5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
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

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanListenerManifest;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Middleware;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use Throwable;

/**
 * On a full-stack OpenRegister request, while the lean entry point is switched on, writes the listener counts
 * of the object write events under the current instance state. Does nothing on the lean path itself
 * (`OPENREGISTER_LEAN` defined) and nothing while the flag is off. A failure never affects the request: the
 * lean path then simply keeps falling back for creates.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
class LeanListenerManifestMiddleware extends Middleware {

	/**
	 * Build the middleware.
	 *
	 * @param IAppConfig       $appConfig    The app configuration.
	 * @param IAppManager      $appManager   The app manager, for the enabled apps and versions.
	 * @param IEventDispatcher $dispatcher   The event dispatcher whose listeners are counted.
	 * @param ICacheFactory    $cacheFactory The cache factory.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly IEventDispatcher $dispatcher,
		private readonly ICacheFactory $cacheFactory,
	) {
	}//end __construct()

	/**
	 * Record the manifest.
	 *
	 * @param Controller|string $controller The controller.
	 * @param string            $methodName The method.
	 *
	 * @return void
	 */
	public function beforeController(Controller|string $controller, string $methodName): void {
		if (defined('OPENREGISTER_LEAN') === true) {
			return;
		}

		try {
			if ($this->appConfig->getValueString('openregister', LeanGate::FLAG_ENABLED, '0') !== '1') {
				return;
			}

			$counts = LeanListenerManifest::snapshot(dispatcher: $this->dispatcher);
			if ($counts === null) {
				return;
			}

			$manifest = new LeanListenerManifest(cache: $this->cacheFactory->createDistributed('openregister_lean'));
			$versions = $this->appManager->getAppInstalledVersions(true);
			$manifest->record(key: LeanListenerManifest::key(appVersions: $versions), counts: $counts);
			$foreign = LeanListenerManifest::foreignEvents(dispatcher: $this->dispatcher);
			if ($foreign !== null) {
				$manifest->recordForeign(key: LeanListenerManifest::foreignKey(appVersions: $versions), events: $foreign);
			}
		} catch (Throwable $exception) {
			return;
		}
	}//end beforeController()
}//end class
