<?php

/**
 * What the lean entry's step 1 knows after OC::init() (ADR-015).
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

use OC\SystemConfig;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;

/**
 * The state LeanGate decides step 1 on: the instance, the flags and, for a write, the listener manifest.
 *
 * OpenRegister is booted on its own; its register() already ran in OC::init() with every other enabled app's.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OCP\Util and the listener manifest's key and snapshot are static.
 */
final class LeanInitState {

	/**
	 * Read the state of one request.
	 *
	 * @param LeanRoute          $route     The lean route the request matched.
	 * @param ContainerInterface $container The server container after OC::init().
	 */
	public function __construct(private readonly LeanRoute $route, private readonly ContainerInterface $container) {
	}//end __construct()

	/**
	 * Whether the instance is installed, out of maintenance, upgraded and has OpenRegister enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function available(): bool {
		$system = $this->container->get(SystemConfig::class);
		return (bool) $system->getValue('installed', false) === true
			&& (bool) $system->getValue('maintenance', false) === false
			&& \OCP\Util::needUpgrade() === false
			&& $this->container->get(IAppManager::class)->isEnabledForAnyone('openregister') === true;
	}//end available()

	/**
	 * Whether the instance is available and lean_api_enabled is on.
	 *
	 * @return bool
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function enabled(): bool {
		$flags = new LeanMinimalStack(route: $this->route, container: $this->container);
		return $this->available() === true && $flags->flag(name: LeanGate::FLAG_ENABLED) === true;
	}//end enabled()

	/**
	 * Why the lean path is off: the flag, or an instance that is not available.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function disabledReason(): string {
		if ($this->available() === true) {
			return 'lean_api_enabled off';
		}

		return 'instance unavailable';
	}//end disabledReason()

	/**
	 * Boot OpenRegister and return the state LeanGate::reason() reads; call it only when enabled().
	 *
	 * @param string $authorization The caller's Authorization header.
	 * @param bool   $defaultPath   Whether the request came in on the normal v1 path.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function state(string $authorization, bool $defaultPath): array {
		$flags = new LeanMinimalStack(route: $this->route, container: $this->container);
		$this->container->get(IAppManager::class)->loadApp('openregister');
		return [
			'authorization'     => $authorization,
			'enabled'           => true,
			'createEnabled'     => $flags->flag(name: LeanGate::FLAG_CREATE),
			'instanceAvailable' => true,
			'listenersMatch'    => $this->route->writes() === true && $this->listenersMatch(),
			'defaultPath'       => $defaultPath,
			'defaultEnabled'    => $flags->flag(name: LeanGate::FLAG_DEFAULT),
		];
	}//end state()

	/**
	 * Whether the listeners registered now match the manifest recorded for these app versions.
	 *
	 * @return bool
	 */
	private function listenersMatch(): bool {
		$manifest = new LeanListenerManifest(
			cache: $this->container->get(ICacheFactory::class)->createDistributed('openregister_lean')
		);
		return $manifest->matches(
			key: LeanListenerManifest::key(appVersions: $this->container->get(IAppManager::class)->getAppInstalledVersions(true)),
			counts: LeanListenerManifest::snapshot(dispatcher: $this->container->get(IEventDispatcher::class))
		);
	}//end listenersMatch()
}//end class
