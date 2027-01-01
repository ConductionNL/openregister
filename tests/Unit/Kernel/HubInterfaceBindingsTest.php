<?php

/**
 * Each hub interface resolves to the service that implements it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\ContactMatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\EmbeddingGeneratorInterface;
use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\NotificationTemplatesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\VocabularyImporterInterface;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ProcessesServiceRegistrar;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCA\OpenRegister\Kernel\Contracts\MetricsRetentionInterface;
use OCA\OpenRegister\Notifications\NotificationsRegistrar;
use OCA\OpenRegister\Search\SearchRegistrar;
use OCA\OpenRegister\Search\Service\MetricsService;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Service\Notification\NotificationTemplateRegistry;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TaskService;
use OCA\OpenRegister\Search\Service\Vectorization\VectorEmbeddings;
use OCA\OpenRegister\Service\VocabularyImportService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The container hands out the implementation's shared instance wherever the
 * interface is asked for, so a caller that type-hints the interface and one
 * that type-hints the class get the same object.
 */
#[CoversClass(\OCA\OpenRegister\Service\ContractBindings::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\ProcessesServiceRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Service\ServiceRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\NotificationsRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\NotificationsWiring::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotifierRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(DirectServiceAliases::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BindingMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationMailSeams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationRegistryFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamFactories::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationsCapabilityFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schema\SchemaServiceRegistrar::class)]
class HubInterfaceBindingsTest extends TestCase {

	/**
	 * Interface => the service it must resolve to.
	 *
	 * @return array<string, array{0: class-string, 1: class-string}>
	 */
	public static function bindings(): array {
		return [
			'settings'                   => [AppSettingsInterface::class, SettingsService::class],
			'contact matching'           => [ContactMatcherInterface::class, ContactMatchingService::class],
			'embeddings'                 => [EmbeddingGeneratorInterface::class, VectorEmbeddings::class],
			'metrics retention'          => [MetricsRetentionInterface::class, MetricsService::class],
			'notification preferences'   => [NotificationPreferencesInterface::class, NotificationPreferenceService::class],
			'notification templates'     => [NotificationTemplatesInterface::class, NotificationTemplateRegistry::class],
			'object calendar events'     => [ObjectCalendarEventsInterface::class, CalendarEventService::class],
			'object calendar tasks'      => [ObjectCalendarTasksInterface::class, TaskService::class],
			'object names'               => [ObjectNameCacheInterface::class, CacheHandler::class],
			'vocabulary import'          => [VocabularyImporterInterface::class, VocabularyImportService::class],
		];
	}//end bindings()

	/**
	 * The interface is registered as an alias of its implementation, which implements it.
	 *
	 * @param class-string $interface      The interface callers type-hint.
	 * @param class-string $implementation The service behind it.
	 *
	 * @return void
	 */
	#[DataProvider('bindings')]
	public function testTheInterfaceResolvesToItsImplementation(string $interface, string $implementation): void {
		$context = new RecordingRegistrationContext();
		ContractBindings::register(context: $context);
		IntegrationWiring::register(context: $context);
		ProcessesServiceRegistrar::register(context: $context);
		ServiceRegistrar::register(context: $context);
		NotificationsRegistrar::register(context: $context);
		SearchRegistrar::register(context: $context);

		$this->assertContains(['alias' => $interface, 'target' => $implementation], $context->aliases);
		$this->assertTrue(is_subclass_of($implementation, $interface));
	}//end testTheInterfaceResolvesToItsImplementation()

	/**
	 * The vocabulary slugs live on the interface and stay reachable through the class.
	 *
	 * @return void
	 */
	public function testTheVocabularySlugsStayOnTheClass(): void {
		$this->assertSame('vocabulary', VocabularyImportService::REGISTER);
		$this->assertSame('conceptScheme', VocabularyImporterInterface::SCHEMA_SCHEME);
		$this->assertSame('concept', VocabularyImportService::SCHEMA_CONCEPT);
	}//end testTheVocabularySlugsStayOnTheClass()
}//end class
