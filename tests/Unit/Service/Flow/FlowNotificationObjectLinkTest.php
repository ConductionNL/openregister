<?php

/**
 * A flow notification about a stored object links to that object's detail page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Notification\AnnotationNotifier;
use OCA\OpenRegister\Notifications\Service\Notification\InAppNotice;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NoticeContent;
use OCA\OpenRegister\Notifications\Service\Notification\NoticeRule;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Flow\FlowSendItem;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Follows a flow item from the send step through the notification sender to
 * the notifier: the item's `@self` envelope decides whether the notification
 * opens the object.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-a-flow-notification-about-a-stored-object-links-to-it
 */
class FlowNotificationObjectLinkTest extends TestCase {

	private const BASE = 'https://cloud.example.org';

	/**
	 * The subject parameters the sender stored.
	 *
	 * @var array<string, mixed>
	 */
	private array $subjectParameters = [];

	/**
	 * The link the prepared notification got, or null.
	 *
	 * @var string|null
	 */
	private ?string $notificationLink = null;

	/**
	 * Every action link set, as [label, link].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $actionLinks = [];

	/**
	 * Start from an empty deep link registry.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		DeepLinkRegistryService::reset();
	}//end setUp()

	/**
	 * Leave an empty deep link registry behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DeepLinkRegistryService::reset();
	}//end tearDown()

	/**
	 * A case item with its envelope opens the case's detail page, with a primary "View" action.
	 *
	 * @return void
	 */
	public function testACaseTransitionNotificationOpensTheCase(): void {
		$item = new FlowSendItem(
			json: ['title' => 'Verlichting fietspad', '@self' => ['register' => 12, 'schema' => 34, 'id' => 'c-1']],
			uids: ['alice'],
			addresses: []
		);

		$this->prepare(item: $item);

		$caseLink = self::BASE . '/apps/dossiq/cases/c-1';
		$this->assertSame('12', $this->subjectParameters['registerId']);
		$this->assertSame('34', $this->subjectParameters['schemaId']);
		$this->assertSame('c-1', $this->subjectParameters['objectUuid']);
		$this->assertSame($caseLink, $this->notificationLink);
		$this->assertSame([['View', $caseLink]], $this->actionLinks);
	}//end testACaseTransitionNotificationOpensTheCase()

	/**
	 * An item without an envelope gets no object link and no "View" action.
	 *
	 * @return void
	 */
	public function testAnItemBuiltMidFlowWithoutAnEnvelopeCarriesNoObjectLink(): void {
		$item = new FlowSendItem(json: ['uuid' => 'u-1', 'title' => 'Reminder'], uids: ['alice'], addresses: []);

		$this->prepare(item: $item);

		$this->assertNull($this->subjectParameters['registerId']);
		$this->assertNull($this->subjectParameters['schemaId']);
		$this->assertNull($this->notificationLink);
		$this->assertSame([], $this->actionLinks);
	}//end testAnItemBuiltMidFlowWithoutAnEnvelopeCarriesNoObjectLink()

	/**
	 * Send the item's notification as the flow does, then prepare what was stored.
	 *
	 * @param FlowSendItem $item The item.
	 *
	 * @return void
	 */
	private function prepare(FlowSendItem $item): void {
		$sender = new NcNotificationSender($this->recordingManager(), $this->createMock(LoggerInterface::class));
		$sender->notify(
			new InAppNotice(
				uid: 'alice',
				object: $item->objectReference(),
				rule: new NoticeRule(name: 'notify-step', webPushActive: true),
				content: new NoticeContent(subjectKey: 'flow_message', subject: 'Case moved', message: 'Body')
			)
		);

		$this->notifier()->prepare($this->storedNotification(), 'en');
	}//end prepare()

	/**
	 * A notification manager that records the subject parameters the sender sets.
	 *
	 * @return INotificationManager The manager.
	 */
	private function recordingManager(): INotificationManager {
		$notification = $this->createMock(INotification::class);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters) use ($notification): INotification {
				$this->subjectParameters = $parameters;
				return $notification;
			}
		);
		foreach (['setApp', 'setUser', 'setObject', 'setDateTime'] as $method) {
			$notification->method($method)->willReturnSelf();
		}

		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturn($notification);

		return $manager;
	}//end recordingManager()

	/**
	 * The stored notification as the notifier reads it back.
	 *
	 * @return INotification The notification double.
	 */
	private function storedNotification(): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('flow_message');
		$notification->method('getSubjectParameters')->willReturn($this->subjectParameters);
		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();
		$notification->method('setLink')->willReturnCallback(
			function (string $link) use ($notification): INotification {
				$this->notificationLink = $link;
				return $notification;
			}
		);
		$notification->method('createAction')->willReturnCallback(
			function (): IAction {
				$label  = '';
				$action = $this->createMock(IAction::class);
				$action->method('setLabel')->willReturnSelf();
				$action->method('setPrimary')->willReturnSelf();
				$action->method('setParsedLabel')->willReturnCallback(
					function (string $value) use ($action, &$label): IAction {
						$label = $value;
						return $action;
					}
				);
				$action->method('setLink')->willReturnCallback(
					function (string $link) use ($action, &$label): IAction {
						$this->actionLinks[] = [$label, $link];
						return $action;
					}
				);
				return $action;
			}
		);

		return $notification;
	}//end storedNotification()

	/**
	 * The notifier, with dossiq claiming register 12 / schema 34 for its case page.
	 *
	 * @return AnnotationNotifier The notifier.
	 */
	private function notifier(): AnnotationNotifier {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('imagePath')->willReturn('/custom_apps/openregister/img/app.svg');
		$urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => self::BASE . $url);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route): string => self::BASE . '/index.php/apps/openregister/route/' . $route
		);

		$registry = $this->registry();
		$registry->add(
			registration: new DeepLinkRegistration(appId: 'dossiq', registerSlug: 'dossiq', schemaSlug: 'case', urlTemplate: '/apps/dossiq/cases/{uuid}')
		);

		return new AnnotationNotifier($factory, new ObjectDeepLinks($urlGenerator, $registry, null));
	}//end notifier()

	/**
	 * A registry whose slug lookups answer register 12 = dossiq, schema 34 = case.
	 *
	 * @return DeepLinkRegistryService The registry.
	 */
	private function registry(): DeepLinkRegistryService {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getIdToSlugMap')->willReturn([12 => 'dossiq']);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('getIdToSlugMap')->willReturn([34 => 'case']);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[RegisterMapperInterface::class, $registerMapper],
				[SchemaMapperInterface::class, $schemaMapper],
			]
		);

		return new DeepLinkRegistryService($container, $this->createMock(LoggerInterface::class));
	}//end registry()
}//end class
