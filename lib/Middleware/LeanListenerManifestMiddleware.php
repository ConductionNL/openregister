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
use OCA\OpenRegister\Middleware\Support\LeanMinimalPlan;
use OCP\App\IAppManager;
use OCP\AppFramework\App;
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
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The Middleware signature; every controller is recorded alike.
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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LeanListenerManifest's pure helpers are static by design.
	 */
	private function record(): void {
		$counts = LeanListenerManifest::snapshot(dispatcher: $this->container->get(IEventDispatcher::class));
		if ($counts === null) {
			return;
		}

		$cache    = $this->container->get(ICacheFactory::class)->createDistributed('openregister_lean');
		$versions = $this->container->get(IAppManager::class)->getAppInstalledVersions(true);
		(new LeanListenerManifest(cache: $cache))->record(key: LeanListenerManifest::key(appVersions: $versions), counts: $counts);
		$this->recordPlan(plans: new LeanMinimalPlan(cache: $cache), key: LeanMinimalPlan::key(appVersions: $versions));
	}//end record()

	/**
	 * Write what the minimal boot (ADR-015 Rule 2a) has to register, unless the recorded plan still holds.
	 *
	 * @param LeanMinimalPlan $plans The plan store.
	 * @param string          $key   The instance-state key.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LeanMinimalPlan's pure helpers are static by design.
	 */
	private function recordPlan(LeanMinimalPlan $plans, string $key): void {
		$dispatcher = $this->container->get(IEventDispatcher::class);
		$counts     = LeanMinimalPlan::counts(dispatcher: $dispatcher);
		if ($counts === null || $plans->holds(key: $key, counts: $counts) === true) {
			return;
		}

		$plan = LeanMinimalPlan::capture(dispatcher: $dispatcher, namespaceApps: $this->namespaceApps());
		if ($plan !== null) {
			$plans->record(key: $key, plan: $plan);
		}
	}//end recordPlan()

	/**
	 * The namespace of every enabled app (the part after OCA\), to its app id.
	 *
	 * @return array<string, string> Namespace to app id.
	 */
	private function namespaceApps(): array {
		$appManager = $this->container->get(IAppManager::class);
		$apps       = [];
		foreach ($appManager->getEnabledApps() as $appId) {
			$apps[substr(self::appNamespace(appManager: $appManager, appId: $appId), strlen('OCA\\'))] = $appId;
		}

		return $apps;
	}//end namespaceApps()

	/**
	 * An app's namespace on every supported Nextcloud.
	 *
	 * IAppManager::getAppNamespace() exists from Nextcloud 34; on 32 and 33 calling it is a fatal
	 * error, so those read it through App::buildAppNamespace(), which 34 deprecates in its favour.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param string      $appId      The app id.
	 *
	 * @return string The namespace, starting with OCA\.
	 *
	 * @psalm-suppress DeprecatedMethod buildAppNamespace() is the only way on Nextcloud 32 and 33.
	 */
	private static function appNamespace(IAppManager $appManager, string $appId): string {
		if (is_callable([$appManager, 'getAppNamespace']) === true) {
			return $appManager->getAppNamespace($appId);
		}

		return App::buildAppNamespace($appId);
	}//end appNamespace()
}//end class
