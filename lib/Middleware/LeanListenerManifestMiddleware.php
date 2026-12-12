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
use Psr\Container\ContainerInterface;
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
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig The app config, for the flag.
	 * @param ContainerInterface $container The server container; the dispatcher, app manager and cache are
	 *                                      resolved only while the flag is on.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Record the manifest.
	 *
	 * @param Controller|string $controller The controller.
	 * @param string            $methodName The method.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function beforeController(Controller|string $controller, string $methodName): void {
		if (defined('OPENREGISTER_LEAN') === true) {
			return;
		}

		try {
			if ($this->appConfig->getValueString('openregister', LeanGate::FLAG_ENABLED, '0') === '1') {
				$this->record();
			}
		} catch (Throwable $exception) {
			return;
		}
	}//end beforeController()

	/**
	 * Write the listener counts for the installed app versions.
	 *
	 * @return void
	 */
	private function record(): void {
		$counts = LeanListenerManifest::snapshot(dispatcher: $this->container->get(IEventDispatcher::class));
		if ($counts === null) {
			return;
		}

		$cache    = $this->container->get(ICacheFactory::class)->createDistributed('openregister_lean');
		$versions = $this->container->get(IAppManager::class)->getAppInstalledVersions(true);
		(new LeanListenerManifest(cache: $cache))->record(key: LeanListenerManifest::key(appVersions: $versions), counts: $counts);
	}//end record()
}//end class
