<?php

/**
 * The boot-time loaders of the integration component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\AuditTrailProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\FilesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TagsProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider;
use OCA\OpenRegister\Service\Integration\Providers\BookmarksProvider;
use OCA\OpenRegister\Service\Integration\Providers\CalendarProvider;
use OCA\OpenRegister\Service\Integration\Providers\ContactsProvider;
use OCA\OpenRegister\Service\Integration\Providers\DeckProvider;
use OCA\OpenRegister\Service\Integration\Providers\EmailProvider;
use OCA\OpenRegister\Service\Integration\Providers\ExternalRegisterProvider;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider;
use OCA\OpenRegister\Service\Integration\Providers\PollsProvider;
use OCA\OpenRegister\Service\Integration\Providers\SharesProvider;
use OCA\OpenRegister\Service\Integration\Providers\TalkProvider;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCP\Federation\ICloudFederationProviderManager;

/**
 * Installs the loaders that fill the integration registry, the object source
 * registry and the leaf catalogue on first read, and registers the OCM
 * federation provider.
 *
 * IntegrationWiring delegates each of its boot entry points here.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationBoot {

	/**
	 * The built-in providers boot() adds to the registry, in this order.
	 *
	 * @var list<class-string>
	 */
	private const BUILTIN_PROVIDERS = [
		FilesProvider::class,
		NotesProvider::class,
		TasksProvider::class,
		TagsProvider::class,
		AuditTrailProvider::class,
		// Leaves: external (OpenConnector-backed).
		// @spec openspec/specs/integration-xwiki/spec.md (canonical spec).
		XwikiProvider::class,
		// @spec openspec/specs/integration-openproject/spec.md (canonical spec).
		OpenProjectProvider::class,
		// @spec openspec/specs/integration-registry/spec.md (canonical spec).
		KvkProvider::class,
		OpenCorporatesProvider::class,
		// @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
		ExternalRegisterProvider::class,
		// Leaves: NC-native, backend-shipped (wrap existing OR services).
		// @spec openspec/specs/integration-calendar/spec.md (canonical spec).
		CalendarProvider::class,
		// @spec openspec/specs/integration-contacts/spec.md (canonical spec).
		ContactsProvider::class,
		// @spec openspec/specs/integration-deck/spec.md (canonical spec).
		DeckProvider::class,
		// @spec openspec/specs/integration-email/spec.md (canonical spec).
		EmailProvider::class,
		// Leaves: NC-app-backed greenfield (registry surface only;
		// service + link table land in per-leaf follow-ups).
		// @spec openspec/specs/integration-activity/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\ActivityProvider::class,
		// @spec openspec/specs/integration-analytics/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\AnalyticsProvider::class,
		// @spec openspec/specs/integration-bookmarks/spec.md (canonical spec).
		BookmarksProvider::class,
		// @spec openspec/specs/integration-collectives/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\CollectivesProvider::class,
		// @spec openspec/specs/integration-cospend/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\CospendProvider::class,
		// @spec openspec/specs/integration-flow/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\FlowProvider::class,
		// @spec openspec/specs/integration-forms/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\FormsProvider::class,
		// @spec openspec/specs/integration-maps/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\MapsProvider::class,
		// @spec openspec/specs/integration-photos/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\PhotosProvider::class,
		// @spec openspec/specs/integration-polls/spec.md (canonical spec).
		PollsProvider::class,
		// @spec openspec/specs/integration-shares/spec.md (canonical spec).
		SharesProvider::class,
		// @spec openspec/specs/integration-talk/spec.md (canonical spec).
		TalkProvider::class,
		// @spec openspec/specs/integration-time-tracker/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\TimeProvider::class,
	];

	/**
	 * The object-source providers of this component bootObjectSources() adds to the object source registry, in order.
	 *
	 * @var list<class-string>
	 */
	private const OBJECT_SOURCE_PROVIDERS = [
		// An external register (BAG, BRK, WOZ, ...) through a configured OpenConnector source.
		OpenConnectorHttpProvider::class,
	];

	/**
	 * Install the loader that resolves every built-in provider and adds it
	 * to the shared IntegrationRegistry on the registry's first read.
	 *
	 * Kept separate from the DI registration in register() because
	 * addProvider() needs the registry instance. The providers are built
	 * lazily because boot() runs on every Nextcloud request and most of
	 * those never read the registry.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function boot($server): void {
		$integrationRegistry = $this->sharedRegistry(server: $server);
		$integrationRegistry?->setBuiltinLoader(
			function () use ($server, $integrationRegistry): void {
				$this->addBuiltinProviders(server: $server, registry: $integrationRegistry);
			}
		);
	}//end boot()

	/**
	 * The shared IntegrationRegistry, or null when its binding is not available.
	 *
	 * Null is not logged: the service would log its own warning at use-time anyway.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return IntegrationRegistry|null
	 */
	private function sharedRegistry($server): ?IntegrationRegistry {
		try {
			return $server->get(IntegrationRegistry::class);
		} catch (\Throwable $e) {
			return null;
		}
	}//end sharedRegistry()

	/**
	 * Resolve a logger up-front so a mis-wired factory closure or an absent
	 * wrapped service is visible in the logs instead of a silently-missing tab.
	 * Guarded so a logger-less build still boots.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return \Psr\Log\LoggerInterface|null
	 */
	private function bootLogger($server): ?\Psr\Log\LoggerInterface {
		try {
			return $server->get(\Psr\Log\LoggerInterface::class);
		} catch (\Throwable $e) {
			return null;
		}
	}//end bootLogger()

	/**
	 * Resolve every built-in provider and add it to the registry.
	 *
	 * Provider construction can fail if a wrapped service is missing on this
	 * NC build, or if the DI factory closure was not updated for a Tier-2
	 * constructor arg. One absent provider does not take the app down — its
	 * tab simply won't render — but it is logged so the cause is diagnosable.
	 *
	 * @param mixed               $server   Server container.
	 * @param IntegrationRegistry $registry The shared registry.
	 *
	 * @return void
	 */
	private function addBuiltinProviders($server, IntegrationRegistry $registry): void {
		$logger = $this->bootLogger(server: $server);
		foreach (self::BUILTIN_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				$logger?->warning(
					'OpenRegister: integration provider failed to construct and was dropped from the registry: {provider} — {message}',
					['provider' => $providerClass, 'message' => $e->getMessage(), 'exception' => $e]
				);
			}
		}
	}//end addBuiltinProviders()

	/**
	 * Add this component's object-source providers to the shared object-source registry.
	 *
	 * Runs in boot() after ObjectSourceRegistrar::boot(), so these providers follow
	 * the built-in ones in the registry. Like that step it installs a loader that
	 * runs on the registry's first read, so boot() builds no provider. Guarded:
	 * without a registry nothing is added, and a provider that cannot be resolved
	 * is logged and skipped.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function bootObjectSources($server): void {
		try {
			$registry = $server->get(ObjectSourceProvidersInterface::class);
		} catch (\Throwable $e) {
			return;
		}

		$registry->addLoader(
			function (ObjectSourceProvidersInterface $registry) use ($server): void {
				$this->addObjectSourceProviders(server: $server, registry: $registry);
			}
		);
	}//end bootObjectSources()

	/**
	 * Resolve this component's object-source providers and add them to the registry; one that cannot be resolved is logged and skipped.
	 *
	 * @param mixed                          $server   Server container.
	 * @param ObjectSourceProvidersInterface $registry The shared object source registry.
	 *
	 * @return void
	 */
	private function addObjectSourceProviders($server, ObjectSourceProvidersInterface $registry): void {
		foreach (self::OBJECT_SOURCE_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				$this->bootLogger(server: $server)?->warning('[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
			}
		}
	}//end addObjectSourceProviders()

	/**
	 * Install the lazy leaf loader on the shared IntegrationRegistry.
	 *
	 * The loader is a closure that reads the LeafRegistry catalogue, which
	 * dispatches `RegisterLeafProvidersEvent` once and lands any data-provider
	 * leaves on the IntegrationRegistry. Installing it here (rather than
	 * dispatching now) keeps the collect-event LAZY: it fires only when
	 * something actually reads the registry or the leaf catalogue in a request
	 * (ADR-066). Guarded so a registry-less build still boots.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
	 */
	public function bootLeafRegistry($server): void {
		// Without a registry binding the leaf catalogue simply stays empty on this build.
		$this->sharedRegistry(server: $server)?->setLeafLoader(
			static function () use ($server): void {
				// Reading the catalogue triggers LeafRegistry::ensureLoaded(),
				// which dispatches the event and calls addProvider() for each
				// data-provider leaf.
				$server->get(LeafRegistry::class)->getDescriptors();
			}
		);
	}//end bootLeafRegistry()

	/**
	 * Register OpenRegister's OCM cloud-federation provider so cross-instance
	 * shares of registers/schemas/objects ride Nextcloud's Open Cloud Mesh
	 * transport. Guarded: if the federation stack is unavailable, OpenRegister
	 * still runs (federation simply won't be offered).
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public function bootFederation($server): void {
		try {
			$manager = $server->get(ICloudFederationProviderManager::class);
			$manager->addCloudFederationProvider(
				'openregister',
				'OpenRegister',
				function () use ($server) {
					return $server->get(OpenRegisterCloudFederationProvider::class);
				}
			);
		} catch (\Throwable $e) {
			// Without a logger the failure is dropped: never take the app down over federation.
			$this->bootLogger(server: $server)?->warning('[Federation] could not register OCM provider: ' . $e->getMessage());
		}
	}//end bootFederation()
}//end class
