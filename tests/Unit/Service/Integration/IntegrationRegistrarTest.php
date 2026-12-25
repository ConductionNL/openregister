<?php

/**
 * The integration registrar registers its services in a fixed order, and each factory builds its service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationRegistrar;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

class IntegrationRegistrarTest extends TestCase {

	/**
	 * register() registers the integration services, in this order.
	 *
	 * A later registration of the same name replaces an earlier one, so the
	 * order is part of what the container hands out.
	 *
	 * @return void
	 */
	public function testRegistersTheServicesInOrder(): void {
		$context = new RecordingRegistrationContext();
		IntegrationRegistrar::register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Service\Integration\IntegrationRegistry',
				'OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter',
				'OCA\OpenRegister\Service\Integration\PropertyReferenceTypeValidator',
				'OCA\OpenRegister\Service\Integration\PropertySemanticReferenceValidator',
				'OCA\OpenRegister\Service\Integration\LeafRegistry',
				'OCA\OpenRegister\Service\Integration\BuiltinProviders\FilesProvider',
				'OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider',
				'OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider',
				'OCA\OpenRegister\Service\Integration\BuiltinProviders\TagsProvider',
				'OCA\OpenRegister\Service\Integration\BuiltinProviders\AuditTrailProvider',
				'OCA\OpenRegister\Service\Integration\Providers\XwikiProvider',
				'OCA\OpenRegister\Service\XwikiLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\KvkProvider',
				'OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesProvider',
				'OCA\OpenRegister\Service\Integration\Providers\ExternalRegisterProvider',
				'OCA\OpenRegister\Service\Integration\ExternalRegisterLookup',
				'OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider',
				'OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider',
				'OCA\OpenRegister\Service\OpenProjectLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\CalendarProvider',
				'OCA\OpenRegister\Service\Integration\Providers\ContactsProvider',
				'OCA\OpenRegister\Service\Integration\Providers\DeckProvider',
				'OCA\OpenRegister\Service\Integration\Providers\EmailProvider',
				'OCA\OpenRegister\Service\Integration\Providers\ActivityProvider',
				'OCA\OpenRegister\Service\Integration\Providers\FormsProvider',
				'OCA\OpenRegister\Service\Integration\Providers\SharesProvider',
				'OCA\OpenRegister\Service\ShareLinkService',
				'OCA\OpenRegister\Service\CaseTokenService',
				'OCA\OpenRegister\Service\AnalyticsSeriesService',
				'OCA\OpenRegister\Service\Integration\Providers\BookmarksProvider',
				'OCA\OpenRegister\Service\Integration\Providers\TalkProvider',
				'OCA\OpenRegister\Service\TalkLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\PollsProvider',
				'OCA\OpenRegister\Service\Integration\Providers\FlowProvider',
				'OCA\OpenRegister\Service\ActivityFilterService',
				'OCA\OpenRegister\Service\Integration\Providers\MapsProvider',
				'OCA\OpenRegister\Service\MapLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\PhotosProvider',
				'OCA\OpenRegister\Service\PhotoLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\CollectivesProvider',
				'OCA\OpenRegister\Service\Integration\Providers\AnalyticsProvider',
				'OCA\OpenRegister\Service\Integration\Providers\CospendProvider',
				'OCA\OpenRegister\Service\CospendLinkService',
				'OCA\OpenRegister\Service\CollectiveLinkService',
				'OCA\OpenRegister\Service\AnalyticsLinkService',
				'OCA\OpenRegister\Service\Integration\Providers\TimeProvider',
				'OCA\OpenRegister\Service\TimeTrackerLinkService',
				'OCA\OpenRegister\Service\Schema\SchemaDiffService',
				'OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner',
				'OCA\OpenRegister\Service\Schema\SchemaChangelogRecorder',
				'OCA\OpenRegister\Service\Schema\SchemaVersioningService',
				'OCA\OpenRegister\Service\Schema\SchemaRevalidationService',
				'OCA\OpenRegister\Service\Schema\SchemaMigrationService',
				'OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider',
				'OCA\OpenRegister\Contract\EmailLinkReaderInterface',
				'OCA\OpenRegister\Contract\ReplyThreadResolutionInterface',
				'OCA\OpenRegister\Service\Credential\CredentialStore',
				'OCA\OpenRegister\Service\Sync\SourceFetcherRegistry',
				'OCA\OpenRegister\Service\FlowLinkService',
				'OCA\OpenRegister\Controller\IntegrationsController',
				'OCA\OpenRegister\Controller\ObjectIntegrationsController',
				'OCP\Http\Client\IClientService',
			],
			$context->services
		);
		$this->assertSame(['OCA\OpenRegister\Calendar\RegisterCalendarProvider'], $context->calendarProviders);
		$this->assertSame(
			[
				['event' => 'OCA\OpenRegister\Event\ObjectWriteRequestEvent', 'listener' => 'OCA\OpenRegister\Listener\WebhookRequestInterceptionListener'],
				['event' => 'OCA\OpenRegister\Service\Sync\RegisterSourceFetchersEvent', 'listener' => 'OCA\OpenRegister\Listener\SourceFetcherRegistrationListener'],
				['event' => 'OCP\User\Events\BeforeUserDeletedEvent', 'listener' => 'OCA\OpenRegister\Listener\OwnedWebhooksEndWithOwnerListener'],
				['event' => 'OCP\User\Events\UserChangedEvent', 'listener' => 'OCA\OpenRegister\Listener\OwnedWebhooksEndWithOwnerListener'],
				['event' => 'OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent', 'listener' => 'OCA\OpenRegister\Listener\BrokerSessionNonceListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectCreatedEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectChangedListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectUpdatedEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectChangedListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectMovedEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectChangedListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectRestoredEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectChangedListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectDeletedEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectDeletedListener'],
				['event' => 'OCP\Calendar\Events\CalendarObjectMovedToTrashEvent', 'listener' => 'OCA\OpenRegister\Listener\CalendarObjectDeletedListener'],
				['event' => 'OCA\Mail\Events\BeforeMessageDeletedEvent', 'listener' => 'OCA\OpenRegister\Listener\MailMessageLinksListener'],
				['event' => 'OCA\Mail\Events\MessageDeletedEvent', 'listener' => 'OCA\OpenRegister\Listener\MailMessageLinksListener'],
				['event' => 'OCA\Mail\Events\SynchronizationEvent', 'listener' => 'OCA\OpenRegister\Listener\MailMessageLinksListener'],
				['event' => 'OCA\OpenRegister\Service\RegisterMappingFunctionsEvent', 'listener' => 'OCA\OpenRegister\Listener\MappingUserFunctionsListener'],
			],
			$context->listeners
		);
	}//end testRegistersTheServicesInOrder()

	/**
	 * Every factory builds an instance of the class it is registered under.
	 *
	 * The container hands each factory a test double for every service it asks
	 * for; see serviceFor().
	 *
	 * @return void
	 */
	public function testEveryFactoryBuildsItsService(): void {
		$context = new RecordingRegistrationContext();
		IntegrationRegistrar::register(context: $context);

		$doubles   = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$doubles, &$container, $context) {
				if (isset($doubles[$id]) === false) {
					$doubles[$id] = $this->serviceFor(id: $id, factories: $context->factories, container: $container);
				}

				return $doubles[$id];
			}
		);

		foreach ($context->factories as $name => $factory) {
			// The outbound client wraps the SERVER container's IClientService,
			// which a unit run does not have; IntegrationWiringTest pins it.
			if ($name === \OCP\Http\Client\IClientService::class) {
				continue;
			}

			$this->assertInstanceOf($name, $factory($container), $name);
		}
	}//end testEveryFactoryBuildsItsService()

	/**
	 * boot() installs a loader that adds every built-in provider in order and logs and skips one that fails to resolve.
	 *
	 * @return void
	 */
	public function testBootAddsTheProvidersAndSkipsOneThatFails(): void {
		$registry = $this->createMock(IntegrationRegistry::class);
		$logger   = $this->createMock(LoggerInterface::class);
		$provider = $this->createMock(IntegrationProvider::class);

		$asked  = [];
		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnCallback(
			function (string $id) use (&$asked, $registry, $logger, $provider) {
				if ($id === IntegrationRegistry::class) {
					return $registry;
				}

				if ($id === LoggerInterface::class) {
					return $logger;
				}

				$asked[] = $id;
				if ($id === 'OCA\OpenRegister\Service\Integration\Providers\DeckProvider') {
					throw new RuntimeException(message: 'deck is not installed');
				}

				return $provider;
			}
		);

		$registry->expects($this->exactly(26))->method('addProvider')->with($provider);
		$logger->expects($this->once())->method('warning');
		$loader = null;
		$registry->method('setBuiltinLoader')->willReturnCallback(
			static function (callable $installed) use (&$loader): void {
				$loader = $installed;
			}
		);

		IntegrationRegistrar::boot(server: $server);
		$this->assertSame([], $asked, 'boot() resolves no provider.');
		$this->assertIsCallable($loader);
		$loader();

		$this->assertCount(27, $asked);
		$this->assertSame('OCA\OpenRegister\Service\Integration\BuiltinProviders\FilesProvider', $asked[0]);
		$this->assertSame('OCA\OpenRegister\Service\Integration\Providers\TimeProvider', $asked[26]);
	}//end testBootAddsTheProvidersAndSkipsOneThatFails()

	/**
	 * boot() does nothing when the registry cannot be resolved.
	 *
	 * @return void
	 */
	public function testBootStopsWithoutARegistry(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')
			->with(IntegrationRegistry::class)
			->willThrowException(new RuntimeException(message: 'no registry'));

		IntegrationRegistrar::boot(server: $server);
	}//end testBootStopsWithoutARegistry()

	/**
	 * bootLeafRegistry() installs a loader that reads the leaf catalogue only when it runs.
	 *
	 * @return void
	 */
	public function testBootLeafRegistryInstallsALazyLoader(): void {
		$leaves = $this->createMock(LeafRegistry::class);
		$leaves->expects($this->once())->method('getDescriptors')->willReturn([]);

		$loader   = null;
		$registry = $this->createMock(IntegrationRegistry::class);
		$registry->method('setLeafLoader')->willReturnCallback(
			function (callable $installed) use (&$loader): void {
				$loader = $installed;
			}
		);

		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[IntegrationRegistry::class, $registry],
				[LeafRegistry::class, $leaves],
			]
		);

		IntegrationRegistrar::bootLeafRegistry(server: $server);
		$this->assertIsCallable($loader);

		$loader();
	}//end testBootLeafRegistryInstallsALazyLoader()

	/**
	 * bootObjectSources() adds the external-register provider to the object source registry.
	 *
	 * @return void
	 */
	public function testBootObjectSourcesAddsTheExternalRegisterProvider(): void {
		$provider = $this->createMock(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider::class);
		$registry = $this->createMock(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class);
		$registry->expects($this->once())->method('addProvider')->with($provider)->willReturn(true);

		$server = $this->createMock(ContainerInterface::class);
		$server->method('get')->willReturnMap(
			[
				[\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class, $registry],
				[\OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider::class, $provider],
			]
		);
		// The provider is added by the loader bootObjectSources() installs, on the registry's first read.
		$registry->expects($this->once())->method('addLoader')->willReturnCallback(
			static function (callable $loader) use ($registry): void {
				$loader($registry);
			}
		);

		IntegrationRegistrar::bootObjectSources(server: $server);
	}//end testBootObjectSourcesAddsTheExternalRegisterProvider()

	/**
	 * A test double for a service, or, for a final class, a real instance.
	 *
	 * A final class registered here is built by its own factory; any other
	 * final class is created without running its constructor.
	 *
	 * @param string                  $id        The service id the factory asks for.
	 * @param array<string, callable> $factories The registered factories by name.
	 * @param IAppContainer           $container The container to hand a factory.
	 *
	 * @return object
	 */
	private function serviceFor(string $id, array $factories, IAppContainer $container): object {
		$class = new ReflectionClass(objectOrClass: $id);
		if ($class->isFinal() === false) {
			return $this->createMock($id);
		}

		if (isset($factories[$id]) === true) {
			return $factories[$id]($container);
		}

		return $class->newInstanceWithoutConstructor();
	}//end serviceFor()

	/**
	 * bootFederation() hands Nextcloud's federation manager the OCM provider.
	 *
	 * @return void
	 */
	public function testBootFederationAddsTheOcmProvider(): void {
		$manager = $this->createMock(\OCP\Federation\ICloudFederationProviderManager::class);
		$manager->expects($this->once())->method('addCloudFederationProvider')->with('openregister', 'OpenRegister', $this->isInstanceOf(\Closure::class));
		$server = $this->createMock(\Psr\Container\ContainerInterface::class);
		$server->method('get')->with(\OCP\Federation\ICloudFederationProviderManager::class)->willReturn($manager);

		IntegrationRegistrar::bootFederation(server: $server);
	}//end testBootFederationAddsTheOcmProvider()
}//end class
