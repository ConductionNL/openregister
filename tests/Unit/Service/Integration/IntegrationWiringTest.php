<?php

/**
 * How the integration registry is wired and booted: the services and
 * aliases it registers, every built-in provider added at boot with a
 * failing one dropped and logged, and the leaf loader handed to the
 * registry — each boot step skipping quietly when the registry is absent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Controller\IntegrationsController;
use OCA\OpenRegister\Controller\ObjectIntegrationsController;
use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\FilesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCA\OpenRegister\Service\Integration\PropertyReferenceTypeValidator;
use OCA\OpenRegister\Service\Integration\PropertySemanticReferenceValidator;
use OCA\OpenRegister\Service\Integration\Providers\TimeProvider;
use OCA\OpenRegister\Kernel\Contracts\Core\AbsoluteIriCheckInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Listener\CalendarObjectChangedListener;
use OCA\OpenRegister\Listener\MailMessageLinksListener;
use OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar;
use OCA\OpenRegister\Calendar\RegisterCalendarProvider;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OutboundBreakerInterface;
use OCA\OpenRegister\Service\Outbound\OutboundClientFactory;
use OCA\OpenRegister\Service\Outbound\ProxySettingsInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Federation\ICloudFederationProviderManager;
use OCP\Http\Client\IClientService;
use OCP\Calendar\Events\CalendarObjectUpdatedEvent;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * IntegrationWiring.
 */
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\PropertySemanticReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\NotificationsWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BindingMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ContractBindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationBoot::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationMailSeams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistryFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationsCapabilityFactory::class)]
class IntegrationWiringTest extends TestCase {

	/**
	 * The factories registered, by service id.
	 *
	 * @var array<string, callable>
	 */
	private array $factories = [];

	/**
	 * The aliases registered, alias => target.
	 *
	 * @var array<string, string>
	 */
	private array $aliases = [];

	private function registerAll(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory): void {
				$this->factories[$name] = $factory;
			}
		);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[$alias] = $target;
			}
		);

		IntegrationWiring::register($context);
	}//end registerAll()

	public function testTheRegistryRouterValidatorsLeavesControllersAndProvidersAreRegistered(): void {
		$this->registerAll();

		foreach (
			[
				IntegrationRegistry::class,
				ExternalIntegrationRouter::class,
				PropertyReferenceTypeValidator::class,
				PropertySemanticReferenceValidator::class,
				LeafRegistry::class,
				IntegrationsController::class,
				ObjectIntegrationsController::class,
			] as $service
		) {
			$this->assertArrayHasKey($service, $this->factories);
		}

		foreach (array_keys(BuiltinIntegrationServices::factories()) as $provider) {
			$this->assertArrayHasKey($provider, $this->factories);
		}
	}//end testTheRegistryRouterValidatorsLeavesControllersAndProvidersAreRegistered()

	public function testEveryContractIsAliasedToItsService(): void {
		$this->registerAll();

		$this->assertSame(IntegrationWiring::bindings(), $this->aliases);
		$this->assertNotSame([], $this->aliases);
	}//end testEveryContractIsAliasedToItsService()

	/**
	 * The mail-sidebar link service is bound by Integrations, not by Notifications.
	 *
	 * @return void
	 */
	public function testTheMailLinkServiceIsBoundByIntegrationsOnly(): void {
		$this->assertSame(\OCA\OpenRegister\Notifications\Service\EmailService::class, IntegrationWiring::bindings()[\OCA\OpenRegister\Notifications\Service\EmailServiceInterface::class]);
		$this->assertArrayNotHasKey(\OCA\OpenRegister\Notifications\Service\EmailServiceInterface::class, \OCA\OpenRegister\Notifications\NotificationsWiring::bindings());
	}//end testTheMailLinkServiceIsBoundByIntegrationsOnly()

	/**
	 * The CloudEvent formatter and the webhook interception cache are bound by
	 * Integrations, the area of the webhook services that use them, not by Notifications.
	 *
	 * @return void
	 */
	public function testTheWebhookHelpersAreBoundByIntegrationsOnly(): void {
		$helpers = [
			\OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface::class      => \OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatter::class,
			\OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface::class => \OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCache::class,
		];
		foreach ($helpers as $contract => $service) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract]);
			$this->assertArrayNotHasKey($contract, \OCA\OpenRegister\Notifications\NotificationsWiring::bindings());
		}
	}//end testTheWebhookHelpersAreBoundByIntegrationsOnly()

	/**
	 * The request metrics port the middleware and the object cache type on is answered by the Integrations recorder.
	 *
	 * @return void
	 */
	public function testTheRequestMetricsPortIsAnsweredByTheRecorder(): void {
		$this->assertSame(\OCA\OpenRegister\Service\Observability\RequestMetricsRecorder::class, IntegrationWiring::bindings()[\OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface::class]);
		$this->assertTrue(is_a(\OCA\OpenRegister\Service\Observability\RequestMetricsRecorder::class, \OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface::class, true));
	}//end testTheRequestMetricsPortIsAnsweredByTheRecorder()

	public function testTheRegistryAndSemanticValidatorFactoriesBuildFromTheContainer(): void {
		$this->registerAll();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				['Psr\Log\LoggerInterface', $this->createMock(LoggerInterface::class)],
				[AbsoluteIriCheckInterface::class, new JsonLdContextService($this->createMock(IURLGenerator::class))],
			]
		);

		$this->assertInstanceOf(IntegrationRegistry::class, ($this->factories[IntegrationRegistry::class])($container));
		$this->assertInstanceOf(PropertySemanticReferenceValidator::class, ($this->factories[PropertySemanticReferenceValidator::class])($container));
	}//end testTheRegistryAndSemanticValidatorFactoriesBuildFromTheContainer()

	public function testBootSkipsQuietlyWithoutARegistry(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')->with(IntegrationRegistry::class)
			->willThrowException(new RuntimeException('not bound'));

		IntegrationWiring::boot($server);
	}//end testBootSkipsQuietlyWithoutARegistry()

	public function testBootAddsEveryBuiltinProviderAndDropsOneThatFailsToConstruct(): void {
		$registry = $this->createMock(IntegrationRegistry::class);
		$logger   = $this->createMock(LoggerInterface::class);
		$built    = [];
		$server   = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			function (string $id) use ($registry, $logger, &$built): mixed {
				if ($id === IntegrationRegistry::class) {
					return $registry;
				}

				if ($id === LoggerInterface::class) {
					return $logger;
				}

				if ($id === NotesProvider::class) {
					throw new RuntimeException('notes app missing');
				}

				$built[$id] = $this->createMock(IntegrationProvider::class);
				return $built[$id];
			}
		);

		$added = [];
		$registry->method('addProvider')->willReturnCallback(
			static function (IntegrationProvider $provider) use (&$added): bool {
				$added[] = $provider;
				return true;
			}
		);
		$loader = null;
		$registry->method('setBuiltinLoader')->willReturnCallback(
			static function (callable $installed) use (&$loader): void {
				$loader = $installed;
			}
		);
		$logger->expects($this->once())->method('warning')->with(
			'OpenRegister: integration provider failed to construct and was dropped from the registry: {provider} — {message}',
			$this->callback(
				static fn (array $context): bool => $context['provider'] === NotesProvider::class
					&& $context['message'] === 'notes app missing'
					&& $context['exception'] instanceof RuntimeException
			)
		);

		IntegrationWiring::boot($server);
		$this->assertSame([], $built, 'boot() constructs no provider.');
		$this->assertIsCallable($loader);
		$loader();

		$this->assertSame(array_values($built), $added);
		$this->assertSame(FilesProvider::class, array_key_first($built));
		$this->assertSame(TimeProvider::class, array_key_last($built));
		$this->assertArrayNotHasKey(NotesProvider::class, $built);
		$this->assertCount(26, $added);
	}//end testBootAddsEveryBuiltinProviderAndDropsOneThatFailsToConstruct()

	public function testAFailingProviderIsDroppedSilentlyWithoutALogger(): void {
		$registry = $this->createMock(IntegrationRegistry::class);
		$registry->expects($this->never())->method('addProvider');
		$loader = null;
		$registry->method('setBuiltinLoader')->willReturnCallback(
			static function (callable $installed) use (&$loader): void {
				$loader = $installed;
			}
		);
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($registry): mixed {
				if ($id === IntegrationRegistry::class) {
					return $registry;
				}

				throw new RuntimeException('unavailable: '.$id);
			}
		);

		IntegrationWiring::boot($server);
		$this->assertIsCallable($loader);
		$loader();
	}//end testAFailingProviderIsDroppedSilentlyWithoutALogger()

	public function testBootObjectSourcesAddsTheExternalRegisterProvider(): void {
		$provider = $this->createMock(ObjectSourceProvider::class);
		$registry = $this->createMock(ObjectSourceProvidersInterface::class);
		$registry->expects($this->once())->method('addProvider')->with($provider)->willReturn(true);
		$server = $this->createMock(ContainerInterface::class);
		$asked  = [];
		$server->method('get')->willReturnCallback(
			static function (string $id) use (&$asked, $registry, $provider): mixed {
				$asked[] = $id;
				return match ($id) {
					ObjectSourceProvidersInterface::class => $registry,
					default => $provider,
				};
			}
		);
		$loader = null;
		$registry->expects($this->once())->method('addLoader')->willReturnCallback(
			static function (callable $given) use (&$loader): void {
				$loader = $given;
			}
		);

		IntegrationWiring::bootObjectSources($server);
		$this->assertSame([ObjectSourceProvidersInterface::class], $asked, 'bootObjectSources() resolves no provider.');

		$loader($registry);
		$this->assertSame([ObjectSourceProvidersInterface::class, OpenConnectorHttpProvider::class], $asked);
	}//end testBootObjectSourcesAddsTheExternalRegisterProvider()

	public function testBootObjectSourcesLogsAProviderThatCannotBeResolved(): void {
		$registry = $this->createMock(ObjectSourceProvidersInterface::class);
		$registry->expects($this->never())->method('addProvider');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[ObjectSource] could not register '.OpenConnectorHttpProvider::class.': openconnector missing');
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($registry, $logger): mixed {
				return match ($id) {
					ObjectSourceProvidersInterface::class => $registry,
					LoggerInterface::class => $logger,
					default => throw new RuntimeException('openconnector missing'),
				};
			}
		);
		$registry->method('addLoader')->willReturnCallback(
			static function (callable $loader) use ($registry): void {
				$loader($registry);
			}
		);

		IntegrationWiring::bootObjectSources($server);
	}//end testBootObjectSourcesLogsAProviderThatCannotBeResolved()

	public function testBootObjectSourcesSkipsQuietlyWithoutARegistry(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')->with(ObjectSourceProvidersInterface::class)
			->willThrowException(new RuntimeException('not bound'));

		IntegrationWiring::bootObjectSources($server);
	}//end testBootObjectSourcesSkipsQuietlyWithoutARegistry()

	public function testTheLeafLoaderReadsTheLeafCatalogueWhenCalled(): void {
		$loader   = null;
		$registry = $this->createMock(IntegrationRegistry::class);
		$registry->expects($this->once())->method('setLeafLoader')->willReturnCallback(
			static function (callable $given) use (&$loader): void {
				$loader = $given;
			}
		);
		$leaves = $this->createMock(LeafRegistry::class);
		$leaves->expects($this->once())->method('getDescriptors')->willReturn([]);
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnMap([[IntegrationRegistry::class, $registry], [LeafRegistry::class, $leaves]]);

		IntegrationWiring::bootLeafRegistry($server);

		$this->assertIsCallable($loader);
		$loader();
	}//end testTheLeafLoaderReadsTheLeafCatalogueWhenCalled()

	public function testTheLeafLoaderIsSkippedWithoutARegistry(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')->willThrowException(new RuntimeException('not bound'));

		IntegrationWiring::bootLeafRegistry($server);
	}//end testTheLeafLoaderIsSkippedWithoutARegistry()
	public function testTheInboundCalendarLinkListenersAreRegistered(): void {
		$listeners = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$listeners): void {
				$listeners[] = [$event, $listener, $priority];
			}
		);

		IntegrationWiring::register($context);

		$this->assertContains(
			[CalendarObjectUpdatedEvent::class, CalendarObjectChangedListener::class, CalendarLinkListenerRegistrar::PRIORITY],
			$listeners
		);
	}//end testTheInboundCalendarLinkListenersAreRegistered()

	/**
	 * Mail's message events reach the email link listener after Mail's own listeners.
	 *
	 * @return void
	 */
	public function testTheMailMessageLinkListenerIsRegisteredAfterMail(): void {
		$listeners = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$listeners): void {
				$listeners[] = [$event, $listener, $priority];
			}
		);

		IntegrationWiring::register($context);

		foreach (MailMessageLinksListener::EVENTS as $event) {
			$this->assertContains([$event, MailMessageLinksListener::class, -1], $listeners);
		}
	}//end testTheMailMessageLinkListenerIsRegisteredAfterMail()

	public function testTheOutboundClientWrapsTheServerClientAndNeverAsksTheAppContainerForIt(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->willReturnCallback(
			function (string $name, callable $factory): void {
				$this->factories[$name] = $factory;
			}
		);

		IntegrationWiring::registerOutboundClient(context: $context);
		$this->assertSame([IClientService::class], array_keys($this->factories));

		$requested = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$requested) {
				$requested[] = $id;
				return $this->createMock($id);
			}
		);

		try {
			$client = $this->factories[IClientService::class]($container);
			$this->assertInstanceOf(OutboundClientFactory::class, $client);
		} catch (\TypeError $e) {
			// A unit run has no server IClientService; the factory got past the
			// app container lookups before the constructor refused the null.
			$this->assertStringContainsString('clientService', $e->getMessage());
		}

		$this->assertSame([ProxySettingsInterface::class, OutboundBreakerInterface::class], $requested);
	}//end testTheOutboundClientWrapsTheServerClientAndNeverAsksTheAppContainerForIt()

	public function testTheCalendarProviderIsRegistered(): void {
		$providers = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerCalendarProvider')->willReturnCallback(
			function (string $class) use (&$providers): void {
				$providers[] = $class;
			}
		);

		IntegrationWiring::register($context);

		$this->assertSame([RegisterCalendarProvider::class], $providers);
	}//end testTheCalendarProviderIsRegistered()

	public function testBootFederationAddsTheOcmProviderLazily(): void {
		$provider = $this->createMock(OpenRegisterCloudFederationProvider::class);
		$manager  = $this->createMock(ICloudFederationProviderManager::class);
		$added    = [];
		$manager->expects($this->once())->method('addCloudFederationProvider')->willReturnCallback(
			function (string $type, string $name, \Closure $factory) use (&$added): void {
				$added = [$type, $name, $factory];
			}
		);
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[ICloudFederationProviderManager::class, $manager],
				[OpenRegisterCloudFederationProvider::class, $provider],
			]
		);

		IntegrationWiring::bootFederation(server: $server);

		$this->assertSame(['openregister', 'OpenRegister'], [$added[0], $added[1]]);
		$this->assertSame($provider, ($added[2])());
	}//end testBootFederationAddsTheOcmProviderLazily()

	public function testBootFederationLogsAndContinuesWithoutAFederationStack(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[Federation] could not register OCM provider: no federation');
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			static function (string $id) use ($logger) {
				if ($id === LoggerInterface::class) {
					return $logger;
				}

				throw new RuntimeException('no federation');
			}
		);

		IntegrationWiring::bootFederation(server: $server);
	}//end testBootFederationLogsAndContinuesWithoutAFederationStack()

	public function testBootFederationStaysQuietWhenNothingCanBeResolved(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willThrowException(new RuntimeException('nothing'));

		IntegrationWiring::bootFederation(server: $server);

		$this->addToAssertionCount(1);
	}//end testBootFederationStaysQuietWhenNothingCanBeResolved()

	public function testTheFormerServiceBindingsEntriesAreIntegrationsOwn(): void {
		foreach (
			[
				\OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2InstanceHost::class,
				\OCA\OpenRegister\Kernel\Contracts\ConsumerGrantsInterface::class => \OCA\OpenRegister\Service\Consumer\ConsumerGrantListing::class,
				\OCA\OpenRegister\Kernel\Contracts\ObjectRoleOccupantsInterface::class => \OCA\OpenRegister\Service\ContactLinkRoleOccupants::class,
				\OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface::class => \OCA\OpenRegister\Service\SearchedPartyRelationshipRecords::class,
				\OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactoryInterface::class => \OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactory::class,
			] as $contract => $service
		) {
			$this->assertSame($service, IntegrationWiring::bindings()[$contract] ?? null, $contract);
			$this->assertArrayNotHasKey($contract, \OCA\OpenRegister\Service\ContractBindings::bindings(), $contract);
		}
	}//end testTheFormerServiceBindingsEntriesAreIntegrationsOwn()

	/**
	 * The map file names each interface once: json_decode would quietly keep only the last of two.
	 *
	 * @return void
	 */
	public function testTheMapFileBindsEachInterfaceOnce(): void {
		$keys = [];
		preg_match_all(
			pattern: '/^\s*"((?:[^"\\\\]|\\\\.)+)"\s*:/m',
			subject: (string) file_get_contents(filename: IntegrationWiring::MAP_FILE),
			matches: $keys
		);

		$this->assertCount(expectedCount: count(value: IntegrationWiring::bindings()), haystack: $keys[1]);
		$this->assertSame(expected: array_unique(array: $keys[1]), actual: $keys[1]);
	}//end testTheMapFileBindsEachInterfaceOnce()

	/**
	 * Every pair in the map binds an existing interface to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryBoundClassImplementsItsInterface(): void {
		foreach (IntegrationWiring::bindings() as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface), message: $interface . ' exists');
			$this->assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class . ' implements ' . $interface);
		}
	}//end testEveryBoundClassImplementsItsInterface()

	/**
	 * IntegrationRegistrar hands out the same map IntegrationWiring reads.
	 *
	 * @return void
	 */
	public function testTheRegistrarHandsOutTheWiringMap(): void {
		$this->assertSame(expected: IntegrationWiring::bindings(), actual: \OCA\OpenRegister\Service\Integration\IntegrationRegistrar::bindings());
		$this->assertCount(expectedCount: 110, haystack: IntegrationWiring::bindings());
		$this->assertSame(expected: \OCA\OpenRegister\AppHost\Service\AppHostSettingsService::class, actual: IntegrationWiring::bindings()[\OCA\OpenRegister\AppHost\Service\AppHostSettingsServiceInterface::class]);
		$this->assertSame(
			expected: \OCA\OpenRegister\Service\LinkServiceRuntime::class,
			actual: IntegrationWiring::bindings()[\OCA\OpenRegister\Service\LinkServiceRuntimeInterface::class]
		);
	}//end testTheRegistrarHandsOutTheWiringMap()
}//end class
