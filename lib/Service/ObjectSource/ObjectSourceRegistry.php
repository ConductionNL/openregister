<?php

/**
 * ObjectSourceRegistry — discovers and resolves ObjectSourceProviderInterface
 * implementations registered at app bootstrap.
 *
 * Mirrors IntegrationRegistry's registration model: each app that ships an
 * ObjectSourceProviderInterface calls `addProvider()` from its own `Application` boot
 * hook. The registry is a single per-request shared service so every app sees
 * the same instance. Duplicate ids follow a first-wins policy and log a warning
 * (matching the integration-registry collision policy).
 *
 * Providers may also arrive through a loader (addLoader()): a callable the
 * registry runs once, on the first read or registration, so a request that
 * never reads the registry builds none of the built-in providers. boot()
 * runs on every Nextcloud request; building the thirteen built-ins there
 * cost ~20 ms of CPU on every API call of every app.
 *
 * The read path (GetObject) resolves a provider by the id declared in a schema's
 * `x-openregister-object-source.provider` and delegates find/findAll/count to it
 * when the provider is enabled.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;

/**
 * Registry of all ObjectSourceProviderInterface implementations on this NC instance.
 */
class ObjectSourceRegistry implements ObjectSourceProvidersInterface, ObjectSourceRegistryInterface {

	/**
	 * Registered providers, keyed by id.
	 *
	 * @var array<string, ObjectSourceProviderInterface>
	 */
	private array $providers = [];

	/**
	 * Loaders still to run, in the order they were added.
	 *
	 * @var array<int, callable(ObjectSourceRegistry): void>
	 */
	private array $loaders = [];

	/**
	 * True while the loaders run, so a loader's own addProvider() calls do not re-enter them.
	 *
	 * @var boolean
	 */
	private bool $loading = false;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for collision warnings.
	 *
	 * @return void
	 */
	public function __construct(
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Register a provider with the registry.
	 *
	 * Duplicate id: first registration wins, second logs a warning.
	 *
	 * @param ObjectSourceProviderInterface $provider The provider to register.
	 *
	 * @return bool True when accepted, false when rejected (duplicate id).
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	#[\Override]
	public function addProvider(ObjectSourceProviderInterface $provider): bool {
		// Pending loaders go first, so the order of registration (and with it
		// first-wins on a duplicate id) is the same as when they ran eagerly.
		$this->runLoaders();

		$id = $provider->getId();
		if (isset($this->providers[$id]) === true) {
			$this->logger->warning(
				sprintf(
					'[ObjectSourceRegistry] duplicate provider id "%s" — keeping first registration',
					$id
				)
			);
			return false;
		}

		$this->providers[$id] = $provider;
		return true;
	}//end addProvider()

	/**
	 * Replace the entire provider set in one call (test seam).
	 *
	 * @param array<int, ObjectSourceProviderInterface> $providers Provider instances.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public function withProviders(array $providers): void {
		$this->loaders   = [];
		$this->providers = [];
		foreach ($providers as $provider) {
			$this->addProvider(provider: $provider);
		}
	}//end withProviders()

	/**
	 * Look up a provider by id.
	 *
	 * @param string $id The provider id (e.g. 'caldav-vtodo').
	 *
	 * @return ObjectSourceProviderInterface|null Provider, or null when unknown.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	#[\Override]
	public function get(string $id): ?ObjectSourceProviderInterface {
		$this->runLoaders();
		return $this->providers[$id] ?? null;
	}//end get()

	/**
	 * List every registered provider, irrespective of isEnabled().
	 *
	 * @return array<int, ObjectSourceProviderInterface>
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public function list(): array {
		$this->runLoaders();
		return array_values($this->providers);
	}//end list()

	/**
	 * Return the ids of every registered provider.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	public function listIds(): array {
		$this->runLoaders();
		return array_keys($this->providers);
	}//end listIds()

	/**
	 * Add a loader: a callable that registers providers on this registry.
	 *
	 * It runs once, on the first get(), list(), listIds() or addProvider()
	 * after it was added, never at registration. A loader that throws is
	 * logged and dropped; the providers it added before throwing stay.
	 *
	 * @param callable(ObjectSourceRegistry): void $loader Receives this registry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	#[\Override]
	public function addLoader(callable $loader): void {
		$this->loaders[] = $loader;
	}//end addLoader()

	/**
	 * Run the pending loaders, in order, once each.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-object-source-provider-registry
	 */
	private function runLoaders(): void {
		if ($this->loading === true || $this->loaders === []) {
			return;
		}

		$this->loading = true;
		try {
			while ($this->loaders !== []) {
				$this->runLoader(loader: array_shift($this->loaders));
			}
		} finally {
			$this->loading = false;
		}
	}//end runLoaders()

	/**
	 * Run one loader; a loader that fails is logged and does not stop the others.
	 *
	 * @param callable $loader The loader, called with this registry.
	 *
	 * @return void
	 */
	private function runLoader(callable $loader): void {
		try {
			$loader($this);
		} catch (\Throwable $e) {
			$this->logger->warning('[ObjectSourceRegistry] a provider loader failed: ' . $e->getMessage());
		}
	}//end runLoader()
}//end class
