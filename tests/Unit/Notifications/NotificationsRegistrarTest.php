<?php

/**
 * Unit tests for NotificationsRegistrar.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

use OCA\OpenRegister\Notifications\NotificationsRegistrar;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachLedger;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadNoticeClearingInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingServiceInterface;
use OCA\OpenRegister\Notifications\Service\WebPush\HexIconService;
use OCA\OpenRegister\Notifications\Service\ObjectTimeline;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\App\IAppManager;
use OCP\AppFramework\IAppContainer;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Notifications\NotificationsRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\WebPush\HexIconService::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\NotificationsWiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotifierRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ObjectTimeline::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class NotificationsRegistrarTest extends TestCase {

	/**
	 * The HexIconService is built on the app's own app data folder.
	 *
	 * @return void
	 */
	public function testTheHexIconServiceGetsTheAppsOwnAppData(): void {
		$context = new RecordingRegistrationContext();
		NotificationsRegistrar::register(context: $context);

		$this->assertSame([HexIconService::class, ObjectTimeline::class, RuleReachRecorder::class], $context->services);

		$appData = $this->createMock(IAppData::class);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->expects($this->once())->method('get')->with('openregister')->willReturn($appData);
		$doubles = [
			IAppManager::class => $this->createMock(IAppManager::class),
			IAppDataFactory::class => $factory,
			LoggerInterface::class => $this->createMock(LoggerInterface::class),
		];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(static fn (string $id) => $doubles[$id]);

		$service = $context->factories[HexIconService::class]($container);

		$this->assertInstanceOf(HexIconService::class, $service);
		$this->assertSame($appData, (new \ReflectionProperty($service, 'appData'))->getValue($service));
	}//end testTheHexIconServiceGetsTheAppsOwnAppData()

	/**
	 * The object timeline is built without its public half: PublicTimeline reads
	 * the note service, which is built on this timeline, so resolving it here
	 * looped until the stack ran out and every object delete answered 500.
	 *
	 * @return void
	 */
	public function testTheObjectTimelineDoesNotBuildThePublicTimeline(): void {
		$context = new RecordingRegistrationContext();
		NotificationsRegistrar::register(context: $context);

		$asked = [];
		$visibility = $this->createMock(TimelineVisibilityServiceInterface::class);
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$asked, $visibility) {
				$asked[] = $id;
				return $visibility;
			}
		);

		$timeline = $context->factories[ObjectTimeline::class]($container);

		$this->assertInstanceOf(ObjectTimeline::class, $timeline);
		$this->assertSame([TimelineVisibilityServiceInterface::class], $asked);
		$this->assertSame(
			$container,
			(new \ReflectionProperty($timeline, 'container'))->getValue($timeline),
			'the public timeline is asked of the container on first read, not built here'
		);
	}//end testTheObjectTimelineDoesNotBuildThePublicTimeline()

	/**
	 * Every interface is an alias of a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsBoundToItsImplementation(): void {
		$context = new RecordingRegistrationContext();
		NotificationsRegistrar::register(context: $context);

		$expected = [];
		foreach (NotificationsRegistrar::bindings() as $contract => $service) {
			$this->assertTrue(is_subclass_of($service, $contract), $service . ' implements ' . $contract);
			$expected[] = ['alias' => $contract, 'target' => $service];
		}

		$this->assertCount(36, $expected);
		$this->assertSame(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience::class, NotificationsRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface::class]);
		$this->assertSame($expected, $context->aliases);
	}//end testEveryInterfaceIsBoundToItsImplementation()

	/**
	 * The Core read-notice port and the Notifications clearing contract resolve to
	 * the same clearing service, so the read-state API clears exactly what it did.
	 *
	 * @return void
	 */
	public function testTheReadNoticePortIsTheClearingService(): void {
		$this->assertSame(
			NotificationClearingService::class,
			NotificationsRegistrar::bindings()[ReadNoticeClearingInterface::class]
		);
		$this->assertSame(
			NotificationsRegistrar::bindings()[NotificationClearingServiceInterface::class],
			NotificationsRegistrar::bindings()[ReadNoticeClearingInterface::class]
		);
		$this->assertTrue(is_subclass_of(NotificationClearingServiceInterface::class, ReadNoticeClearingInterface::class));
	}//end testTheReadNoticePortIsTheClearingService()

	/**
	 * The rule reach recorder is one shared service built on the container's
	 * logger, so what one dispatcher counted is what the next one reads
	 * (a-rule-that-reaches-nobody-says-so, task 3.1).
	 *
	 * @return void
	 */
	public function testTheRuleReachRecorderIsOneSharedService(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory, bool $shared = true) use (&$registered): void {
				$registered[$name] = ['factory' => $factory, 'shared' => $shared];
			}
		);

		NotificationsRegistrar::register(context: $context);

		$this->assertArrayHasKey(RuleReachRecorder::class, $registered);
		$this->assertTrue($registered[RuleReachRecorder::class]['shared']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(RuleReachRecorder::MARKER);
		$written = [];
		$ledger = $this->createMock(RuleReachLedger::class);
		$ledger->method('record')->willReturnCallback(
			static function (array $counts) use (&$written): void {
				$written[] = $counts;
			}
		);
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnMap([
			[LoggerInterface::class, $logger],
			[RuleReachLedger::class, $ledger],
		]);

		$recorder = $registered[RuleReachRecorder::class]['factory']($container);
		$recorder->reachedNobody('rule-1', 'obj-1');
		$recorder->reachedNobody('rule-1', 'obj-2');

		$this->assertSame(2, $recorder->report()['occurrences']);
		// The shared recorder writes to the persisted ledger, so another request can read it.
		$this->assertSame([['rule-1' => 1], ['rule-1' => 2]], $written);
	}//end testTheRuleReachRecorderIsOneSharedService()
	/**
	 * The two notifiers are registered by this component, annotation notifier first.
	 *
	 * @return void
	 */
	public function testTheNotifiersAreRegisteredHereInTheirOrder(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerNotifierService')->willReturnCallback(
			static function (string $class) use (&$registered): void {
				$registered[] = $class;
			}
		);

		NotificationsRegistrar::register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Notification\AnnotationNotifier',
				'OCA\OpenRegister\Notification\Notifier',
			],
			$registered
		);
	}//end testTheNotifiersAreRegisteredHereInTheirOrder()

	/**
	 * The scheduled message store is bound here, not in the Configuration contract map.
	 *
	 * @return void
	 */
	public function testTheScheduledMessageStoreIsBoundHere(): void {
		$this->assertSame(
			\OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStore::class,
			NotificationsRegistrar::bindings()[\OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStoreInterface::class]
		);
		$this->assertArrayNotHasKey(
			\OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStoreInterface::class,
			\OCA\OpenRegister\Service\ContractBindings::bindings()
		);
	}//end testTheScheduledMessageStoreIsBoundHere()
}//end class
