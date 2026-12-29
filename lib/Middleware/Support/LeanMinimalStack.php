<?php

/**
 * The checks of the lean entry's minimal boot, steps 2 and 3 (ADR-015).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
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

namespace OCA\OpenRegister\Middleware\Support;

use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;

/**
 * After LeanBoot::boot(): registers only what the request needs and says why the full stack must answer.
 *
 * Every listener of an OpenRegister event the full stack has must be there after the minimal registration,
 * else the full stack answers. A create additionally needs lean_api_create, a read on the normal v1 path
 * lean_api_default.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) LeanBoot and the lean plan helpers are static.
 */
final class LeanMinimalStack {

	/**
	 * Check the minimal boot of one request.
	 *
	 * @param LeanRoute          $route     The lean route the request matched.
	 * @param ContainerInterface $container The booted server container.
	 */
	public function __construct(private readonly LeanRoute $route, private readonly ContainerInterface $container) {
	}//end __construct()

	/**
	 * Register the minimal stack; why the full stack must answer, null when the lean path serves it.
	 *
	 * @param bool $defaultPath Whether the request came in on the normal v1 path.
	 *
	 * @return string|null
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function reason(bool $defaultPath): ?string {
		$appMgr = $this->container->get(IAppManager::class);
		$plan   = (new LeanMinimalPlan(
			cache: $this->container->get(ICacheFactory::class)->createDistributed('openregister_lean')
		))->plan(key: LeanMinimalPlan::key(appVersions: $appMgr->getAppInstalledVersions(true)));
		$reason = LeanGate::firstFailed(checks: $this->checks(plan: $plan, defaultPath: $defaultPath));
		if ($reason !== null) {
			return $reason;
		}

		return $this->register(plan: $plan);
	}//end reason()

	/**
	 * The checks before the minimal registration, in order; each is true when it passes.
	 *
	 * @param array<string, mixed>|null $plan        The recorded listener plan, null when none.
	 * @param bool                      $defaultPath Whether the request came in on the normal v1 path.
	 *
	 * @return array<string, bool>
	 */
	private function checks(?array $plan, bool $defaultPath): array {
		return [
			'listener plan not recorded' => $plan !== null,
			'upgrade pending'            => \OCP\Util::needUpgrade() === false,
			'app disabled'               => $this->container->get(IAppManager::class)->isEnabledForAnyone('openregister') === true,
			'lean_api_enabled off'       => $this->flag(name: LeanGate::FLAG_ENABLED),
			'lean_api_default off'       => $defaultPath === false || $this->flag(name: LeanGate::FLAG_DEFAULT),
			'lean_api_create off'        => $this->route->writes() === false || $this->flag(name: LeanGate::FLAG_CREATE),
		];
	}//end checks()

	/**
	 * Register the write or the read stack, load OpenRegister and compare its listeners with the plan.
	 *
	 * @param array<string, mixed> $plan The recorded listener plan.
	 *
	 * @return string|null
	 */
	private function register(array $plan): ?string {
		$this->registerStack(plan: $plan);
		$this->container->get(IAppManager::class)->loadApp('openregister');
		$counts = LeanMinimalPlan::counts(dispatcher: $this->container->get(IEventDispatcher::class));
		if ($counts === $plan['counts']) {
			return null;
		}

		return 'listener manifest';
	}//end register()

	/**
	 * Register the stack of a write, or the minimal stack of a read with the plan's apps.
	 *
	 * @param array<string, mixed> $plan The recorded listener plan.
	 *
	 * @return void
	 */
	private function registerStack(array $plan): void {
		if ($this->route->writes() === true) {
			LeanBoot::registerForWrite();
			return;
		}

		LeanBoot::registerMinimal(planApps: $plan['apps']);
	}//end registerStack()

	/**
	 * Whether an OpenRegister lean flag is on.
	 *
	 * @param string $name The app config key.
	 *
	 * @return bool
	 */
	public function flag(string $name): bool {
		return $this->container->get(IAppConfig::class)->getValueString('openregister', $name, '0') === '1';
	}//end flag()
}//end class
