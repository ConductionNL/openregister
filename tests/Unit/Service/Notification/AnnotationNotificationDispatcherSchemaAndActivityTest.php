<?php

/**
 * AnnotationNotificationDispatcher::dispatch() resolving the object's schema,
 * and the Activity channel when publishing fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceAndLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryRoute;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\InAppNotice;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Http\Client\IClientService;
use OCP\IServerContainer;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An object whose schema cannot be resolved notifies nobody; a failing
 * Activity publish is logged and still counts as dispatched.
 */
final class AnnotationNotificationDispatcherSchemaAndActivityTest extends TestCase {

	/**
	 * The uids the in-app channel reached.
	 *
	 * @var list<string>
	 */
	private array $sent = [];

	/**
	 * Debug lines the dispatcher logged.
	 *
	 * @var list<string>
	 */
	private array $debug = [];

	/**
	 * The schema lookup.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemas;

	/**
	 * The Activity manager.
	 *
	 * @var IActivityManager&MockObject
	 */
	private IActivityManager&MockObject $activity;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas  = $this->createMock(SchemaMapper::class);
		$this->activity = $this->createMock(IActivityManager::class);
	}

	public function testAnObjectWithoutASchemaNotifiesNobody(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->dispatcher()->dispatch($this->object(''), 'created');

		$this->assertSame([], $this->sent);
	}

	public function testAnUnresolvableSchemaNotifiesNobody(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->dispatcher()->dispatch($this->object('9'), 'created');

		$this->assertSame([], $this->sent);
	}

	public function testTheResolvedSchemasRulesFire(): void {
		$asked = [];
		$this->schemas->expects($this->once())->method('find')->willReturnCallback(
			function (mixed $ref) use (&$asked): Schema {
				$asked[] = $ref;
				return $this->schema(['nc-notification']);
			}
		);

		$this->dispatcher()->dispatch($this->object('9'), 'created');

		$this->assertSame(['9'], $asked);
		$this->assertSame(['alice'], $this->sent);
	}

	public function testAFailingActivityPublishIsLoggedAndTheOtherChannelsStillDeliver(): void {
		$this->activity->method('generateEvent')->willThrowException(new RuntimeException('activity app disabled'));

		$this->dispatcher()->dispatchWithSchema($this->object('9'), 'created', [], $this->schema(['activity', 'nc-notification']));

		$this->assertSame(['alice'], $this->sent);
		$this->assertContains('[AnnotationNotificationDispatcher] activity to "alice" failed (activity app disabled)', $this->debug);
	}

	private function object(string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setRegister('4');
		$object->setSchema($schema);
		$object->setObject(['title' => 'Demo']);

		return $object;
	}

	/**
	 * A schema with one created rule on the given channels.
	 *
	 * @param list<string> $channels The rule's channels.
	 *
	 * @return Schema
	 */
	private function schema(array $channels): Schema {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setSlug('meldingen');
		$schema->setConfiguration(
			[
				'x-openregister-notifications' => [
					'r' => ['trigger' => ['type' => 'created'], 'channels' => $channels, 'subject' => 'New'],
				],
			]
		);

		return $schema;
	}

	private function dispatcher(): AnnotationNotificationDispatcher {
		$resolver = $this->createMock(NotificationRecipientResolver::class);
		$resolver->method('resolveFromSource')->willReturn(['uids' => ['alice'], 'unresolved' => []]);

		$ncSender = $this->createMock(NcNotificationSender::class);
		$ncSender->method('notify')->willReturnCallback(
			function (InAppNotice $notice): string {
				$this->sent[] = $notice->uid;
				return 'dispatched';
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(function (string $message): void {
			$this->debug[] = $message;
		});

		return new AnnotationNotificationDispatcher(
			route: new DeliveryRoute(
				channels: new ChannelSet(
					ncSender: $ncSender,
					emailSender: new EmailSender(
						userManager: $this->createMock(IUserManager::class),
						mailer: $this->createMock(IMailer::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					talkSender: new TalkSender(
						httpClient: $this->createMock(IClientService::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					activityManager: $this->activity
				),
				gates: new DispatchGates(throttle: new DispatchThrottle(), deliveryHold: new DeliveryHold())
			),
			integrations: new AppIntegrations(
				httpClient: $this->createMock(IClientService::class),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			records: new AudienceAndLedger(
				ledger: new DeliveryLedger(logger: $logger),
				audience: new RuleAudience(schemaMapper: $this->schemas, recipientResolver: $resolver)
			),
			rendering: new MessageRendering(
				templating: new NotificationTemplating(logger: $this->createMock(LoggerInterface::class))
			)
		);
	}
}
