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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The container hands out the implementation's shared instance wherever the
 * interface is asked for, so a caller that type-hints the interface and one
 * that type-hints the class get the same object.
 *
 * @covers \OCA\OpenRegister\Service\ContractBindings
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationListenerWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationServiceWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationSeamWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationFlowLinkWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationOutboundWiring
 * @covers \OCA\OpenRegister\Service\Integration\IntegrationBootWiring
 * @covers \OCA\OpenRegister\Service\ProcessesServiceRegistrar
 * @covers \OCA\OpenRegister\Service\ServiceRegistrar
 * @uses   \OCA\OpenRegister\Notifications\NotificationsRegistrar
 * @uses   \OCA\OpenRegister\Search\SearchRegistrar
 * @uses \OCA\OpenRegister\Notifications\NotificationsWiring
 * @uses \OCA\OpenRegister\Search\SearchWiring
 * @uses \OCA\OpenRegister\Db\DbRegistrar
 * @uses \OCA\OpenRegister\Controller\IntegrationControllersRegistrar
 * @uses \OCA\OpenRegister\Controller\IntegrationControllersWiring
 * @uses \OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar
 * @uses \OCA\OpenRegister\Notification\NotifierRegistrar
 * @uses \OCA\OpenRegister\Search\SearchProviderRegistrar
 * @uses \OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar
 * @uses \OCA\OpenRegister\Db\ServiceAliases
 */
#[UsesClass(DirectServiceAliases::class)]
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
