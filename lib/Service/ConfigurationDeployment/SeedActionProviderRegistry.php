<?php

/**
 * SeedActionProviderRegistry: the seed providers the installed apps offer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Collects the seed providers through {@see RegisterSeedActionProvidersEvent}, once.
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#task-5.1
 */
class SeedActionProviderRegistry {

	/**
	 * The providers by id.
	 *
	 * @var array<string, SeedActionProviderInterface>
	 */
	private array $providers = [];

	/**
	 * Whether the event was dispatched.
	 *
	 * @var boolean
	 */
	private bool $loaded = false;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher     $dispatcher Asks the apps for their providers.
	 * @param LoggerInterface|null $logger     Where a failing listener is reported.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * Add a provider.
	 *
	 * @param SeedActionProviderInterface $provider The provider.
	 *
	 * @return void
	 */
	public function register(SeedActionProviderInterface $provider): void {
		$this->providers[$provider->getId()] = $provider;
	}//end register()

	/**
	 * One provider by id, or null.
	 *
	 * @param string $id The provider id.
	 *
	 * @return SeedActionProviderInterface|null
	 */
	public function get(string $id): ?SeedActionProviderInterface {
		$this->load();

		return ($this->providers[$id] ?? null);
	}//end get()

	/**
	 * Every provider, by id.
	 *
	 * @return array<string, SeedActionProviderInterface>
	 */
	public function all(): array {
		$this->load();

		return $this->providers;
	}//end all()

	/**
	 * Dispatch the registration event once.
	 *
	 * @return void
	 */
	private function load(): void {
		if ($this->loaded === true) {
			return;
		}

		$this->loaded = true;
		try {
			$this->dispatcher->dispatchTyped(new RegisterSeedActionProvidersEvent(registry: $this));
		} catch (Throwable $e) {
			$this->logger?->error(
				message: '[SeedActionProviderRegistry] Failed to collect seed providers: '.$e->getMessage(),
				context: ['exception' => $e]
			);
		}
	}//end load()
}//end class
